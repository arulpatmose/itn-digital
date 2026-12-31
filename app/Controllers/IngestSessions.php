<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use App\Models\IngestSessionModel;
use App\Models\ChipModel;
use App\Models\ParticipantModel;
use App\Models\TransactionItemModel;
use App\Services\IngestSessionService;
use App\Services\TransactionService;

class IngestSessions extends BaseController
{
    protected IngestSessionModel   $sessionModel;
    protected ChipModel            $chipModel;
    protected ParticipantModel     $participantModel;
    protected TransactionItemModel $itemModel;
    protected IngestSessionService $sessionService;
    protected TransactionService   $txService;

    protected $db;

    public function __construct()
    {
        $this->db               = \Config\Database::connect();
        $this->sessionModel     = new IngestSessionModel();
        $this->chipModel        = new ChipModel();
        $this->participantModel = new ParticipantModel();
        $this->itemModel        = new TransactionItemModel();
        $this->sessionService   = new IngestSessionService();
        $this->txService        = new TransactionService();
    }

    public function index()
    {
        if (!auth()->user()->can('ingest_sessions.view')) {
            return redirect()->back()->with('error', 'Permission denied.');
        }

        return view('backend/ingest_sessions/index', [
            'pageTitle'       => 'Ingest Sessions',
            'pageDescription' => 'Manage ingest sessions and associated chips.',
            'sessions'         => $this->sessionModel->getAllWithCreator(),
        ]);
    }

    public function view(int $id)
    {
        if (!auth()->user()->can('ingest_sessions.view')) {
            return redirect()->back()->with('error', 'Permission denied.');
        }

        $session = $this->sessionModel->getWithCreator($id);
        if (!$session) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        return view('backend/ingest_sessions/view', [
            'pageTitle'       => "Session — {$session['title']}",
            'pageDescription' => 'Ingest session detail and chip log.',
            'session'          => $session,
            'chips'            => $this->chipModel->getBySession($id),
            'progress'         => $this->itemModel->getSessionProgress($id),
            'librarians'       => $this->participantModel->getLibrarians(),
        ]);
    }

    /** Toggle copy_status on a single transaction item (AJAX). */
    public function updateChipStatus(int $sessionId)
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error', 'message' => 'Invalid request.']);
        }
        if (!auth()->user()->can('transactions.ingest')) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Permission denied.']);
        }

        $itemId    = (int) $this->request->getPost('item_id');
        $newStatus = $this->request->getPost('status') === 'done' ? 'done' : 'pending';

        // Verify the item belongs to this session and that the chip is still
        // active in it. Once a chip has been handed out its copy history is
        // frozen, so a later status change cannot rewrite it.
        $item = $this->db->query("
            SELECT ti.id, ti.chip_id, ti.transaction_id,
                   (
                       SELECT MAX(ct2.id)
                       FROM transaction_items ti2
                       JOIN chip_transactions ct2 ON ct2.id = ti2.transaction_id
                       WHERE ti2.chip_id = ti.chip_id
                   ) AS latest_tx_id
            FROM transaction_items ti
            JOIN chip_transactions ct ON ct.id = ti.transaction_id
            WHERE ti.id = ? AND ct.ingest_session_id = ? AND ct.transaction_type = 'INGEST'
        ", [$itemId, $sessionId])->getRowArray();

        if (!$item) {
            return $this->response->setStatusCode(404)->setJSON(['status' => 'error', 'message' => 'Item not found.']);
        }

        if ((int) $item['latest_tx_id'] !== (int) $item['transaction_id']) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'This chip has already been handed out of the session, so its copy status can no longer be changed.',
            ]);
        }

        $this->itemModel->setCopyStatus($itemId, $newStatus, auth()->id());

        $progress = $this->itemModel->getSessionProgress($sessionId);
        $allDone  = $progress['total'] > 0 && $progress['done'] === $progress['total'];

        return $this->response->setJSON([
            'status'   => 'success',
            'new_status' => $newStatus,
            'progress' => $progress,
            'all_done' => $allDone,
        ]);
    }

    /** Quick ingest chips into this session (AJAX). */
    public function ingestChips(int $id)
    {
        if (!$this->request->isAjax()) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error', 'message' => 'Invalid request.']);
        }
        if (!auth()->user()->can('transactions.ingest')) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Permission denied.']);
        }

        $session = $this->sessionModel->find($id);
        if (!$session || $session['status'] === 'closed') {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'Session not found or already closed.']);
        }

        $chipIds = array_values(array_unique(array_filter(array_map('intval', (array) $this->request->getPost('chip_ids')))));
        if (empty($chipIds)) {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'No chips selected.']);
        }

        // Server-side movement rules: a chip may only be active in one open session.
        $errors = $this->txService->validateIngest($chipIds, $id);
        if (!empty($errors)) {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => implode(' ', $errors)]);
        }

        $remarks = trim($this->request->getPost('remarks') ?? '');
        $result  = $this->txService->ingest($chipIds, null, auth()->id(), $id, $remarks);

        if (!$result['success']) {
            return $this->response->setStatusCode(500)->setJSON(['status' => 'error', 'message' => implode(' ', $result['warnings'])]);
        }

        return $this->response->setJSON([
            'status'   => 'success',
            'message'  => count($chipIds) . ' chip(s) ingested.',
            'warnings' => $result['warnings'],
        ]);
    }

    /**
     * Hand out selected chips from an open session without closing it (AJAX).
     *
     * Only chips that are still active in this session can be handed out. The
     * remaining chips stay active, and the session plus copy history is preserved
     * for the chips that leave.
     */
    public function handOut(int $id)
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error', 'message' => 'Invalid request.']);
        }
        if (!auth()->user()->can('transactions.handover')) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Permission denied.']);
        }

        $session = $this->sessionModel->find($id);
        if (!$session || $session['status'] !== 'open') {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'Session not found or not open.']);
        }

        $chipIds = array_values(array_unique(array_filter(array_map('intval', (array) $this->request->getPost('chip_ids')))));
        if (empty($chipIds)) {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'No chips selected.']);
        }

        // Every selected chip must still be active in this session, and any chip
        // with ingest history must have its copy completed before it can leave.
        $states  = $this->txService->currentStates($chipIds);
        $errors  = [];
        $pending = [];
        foreach ($chipIds as $chipId) {
            $state = $states[(int) $chipId] ?? null;
            if (!$state) {
                $errors[] = "Chip ID {$chipId} does not exist.";
                continue;
            }
            if ((int) ($state['active_session_id'] ?? 0) !== $id) {
                $errors[] = "Chip {$state['chip_code']} is no longer active in this session.";
                continue;
            }
            if ($this->txService->isPendingCopy($state)) {
                $pending[] = $state['chip_code'];
            }
        }
        if (!empty($errors)) {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => implode(' ', $errors)]);
        }
        if ($error = $this->txService->pendingCopyError($pending)) {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => $error]);
        }

        $destination = $this->request->getPost('destination') === 'source' ? 'source' : 'library';
        $remarks     = trim($this->request->getPost('remarks') ?? '');
        $handledBy   = auth()->id();

        if ($destination === 'source') {
            $validated = $this->txService->validateReturnToSource($chipIds);
            if (!empty($validated['errors'])) {
                return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => implode(' ', $validated['errors'])]);
            }

            $groups = [];
            foreach ($validated['groups'] as $group) {
                $groups[] = ['producer_id' => $group['producer_id'], 'chip_ids' => $group['chip_ids']];
            }
            $result = $this->txService->returnToSource($groups, $handledBy, $remarks);
        } else {
            $toLibrarianId = (int) $this->request->getPost('to_librarian_id') ?: null;
            $errors        = $this->txService->validateHandoverToLibrary($chipIds, $toLibrarianId);
            if (!empty($errors)) {
                return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => implode(' ', $errors)]);
            }
            $result = $this->txService->handover($chipIds, $handledBy, $toLibrarianId, $remarks);
        }

        if (!$result['success']) {
            return $this->response->setStatusCode(500)->setJSON(['status' => 'error', 'message' => implode(' ', $result['warnings'])]);
        }

        return $this->response->setJSON([
            'status'  => 'success',
            'message' => count($chipIds) . ' chip(s) handed out. The session stays open for the remaining chips.',
        ]);
    }

    /** Reopen a closed or partial session (AJAX). */
    public function resume(int $id)
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error', 'message' => 'Invalid request.']);
        }
        if (!auth()->user()->can('ingest_sessions.close')) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Permission denied.']);
        }

        $session = $this->sessionModel->find($id);
        if (!$session || $session['status'] === 'open') {
            return $this->response->setStatusCode(422)->setJSON(['status' => 'error', 'message' => 'Session is already open or not found.']);
        }

        $this->sessionModel->update($id, ['status' => 'open', 'closed_at' => null]);
        log_activity('ingest_session.resumed', 'ingest_session', $id, 'Session reopened');

        return $this->response->setJSON(['status' => 'success', 'message' => 'Session resumed and set back to open.']);
    }

    /** Close or mark partial (AJAX). */
    public function close(int $id)
    {
        if (!$this->request->isAjax()) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error', 'message' => 'Invalid request.']);
        }
        if (!auth()->user()->can('ingest_sessions.close')) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Permission denied.']);
        }

        $status = $this->request->getPost('status') === 'partial' ? 'partial' : 'closed';
        $this->sessionService->close($id, $status);

        return $this->response->setJSON(['status' => 'success', 'message' => "Session marked as {$status}."]);
    }
}
