<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use App\Models\ChipTransactionModel;
use App\Models\ChipModel;
use App\Models\ParticipantModel;
use App\Services\TransactionService;
use App\Services\ChipService;
use App\Services\IngestSessionService;

class Transactions extends BaseController
{
    protected ChipTransactionModel  $txModel;
    protected ChipModel             $chipModel;
    protected ParticipantModel      $participantModel;
    protected TransactionService    $txService;
    protected ChipService           $chipService;
    protected IngestSessionService  $sessionService;

    public function __construct()
    {
        $this->txModel          = new ChipTransactionModel();
        $this->chipModel        = new ChipModel();
        $this->participantModel = new ParticipantModel();
        $this->txService        = new TransactionService();
        $this->chipService      = new ChipService();
        $this->sessionService   = new IngestSessionService();
    }

    /** Transaction log — all transactions. */
    public function index()
    {
        if (!auth()->user()->can('transactions.view')) {
            return redirect()->back()->with('error', 'Permission denied.');
        }

        return view('backend/transactions/index', [
            'pageTitle'       => 'Transaction Log',
            'pageDescription' => 'All chip transactions.',
            'transactions'     => $this->txModel->getAllWithDetails(),
        ]);
    }

    // ── RECEIVE ──────────────────────────────────────────────────────────────

    public function receive()
    {
        if (!auth()->user()->can('transactions.receive')) {
            return redirect()->back()->with('error', 'Permission denied.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->processTransaction('receive');
        }

        return view('backend/transactions/receive', [
            'pageTitle'       => 'Receive Chips',
            'pageDescription' => 'Record chips arriving at ITN Digital from a producer.',
            'producers'        => $this->participantModel->getProducers(),
        ]);
    }

    // ── TRANSFER ─────────────────────────────────────────────────────────────

    public function transfer()
    {
        if (!auth()->user()->can('transactions.transfer')) {
            return redirect()->back()->with('error', 'Permission denied.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->processTransaction('transfer');
        }

        return view('backend/transactions/transfer', [
            'pageTitle'       => 'Transfer Chips',
            'pageDescription' => 'Transfer chips between producers.',
            'producers'        => $this->participantModel->getProducers(),
        ]);
    }

    // ── HANDOVER / RETURN ────────────────────────────────────────────────────

    public function handover()
    {
        if (!auth()->user()->can('transactions.handover')) {
            return redirect()->back()->with('error', 'Permission denied.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->processTransaction('handover');
        }

        return view('backend/transactions/handover', [
            'pageTitle'       => 'Hand Over Chips',
            'pageDescription' => 'Return chips to the library, or back to the producer they came from.',
            'librarians'       => $this->participantModel->getLibrarians(),
        ]);
    }

    // ── INGEST ────────────────────────────────────────────────────────────────

    public function ingest()
    {
        if (!auth()->user()->can('transactions.ingest')) {
            return redirect()->back()->with('error', 'Permission denied.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->processTransaction('ingest');
        }

        $preloadIds       = (array) session()->getFlashdata('ingest_chip_ids');
        $preloadChips     = !empty($preloadIds)
            ? array_filter($this->chipService->getSelect2Data(), fn($c) => in_array($c['id'], $preloadIds))
            : [];

        return view('backend/transactions/ingest', [
            'pageTitle'       => 'Ingest Chips',
            'pageDescription' => 'Log chips as ingested into a new session.',
            'preloadChips'     => array_values($preloadChips),
        ]);
    }

    // ── Shared process logic ──────────────────────────────────────────────────

    /**
     * Validate the submitted batch, show a review screen, then record on confirmation.
     *
     * Validation always runs on the server, both before the review screen and again
     * when the confirmed submission arrives.
     */
    protected function processTransaction(string $type): \CodeIgniter\HTTP\ResponseInterface|string
    {
        $chipIds   = array_values(array_unique(array_filter(array_map('intval', (array) $this->request->getPost('chip_ids')))));
        $remarks   = trim($this->request->getPost('remarks') ?? '');
        $handledBy = auth()->id();
        $confirmed = (bool) $this->request->getPost('confirmed');

        if (empty($chipIds)) {
            return redirect()->back()->withInput()->with('error', 'Please select at least one chip.');
        }

        $errors = [];
        $review = null;

        switch ($type) {
            case 'receive':
                $fromId = (int) $this->request->getPost('from_participant_id') ?: null;
                $errors = $this->txService->validateReceive($chipIds, $fromId);
                if (empty($errors)) {
                    $review = $this->buildReview($type, $chipIds, [
                        'from'        => $this->participantName($fromId),
                        'destination' => 'ITN Digital',
                    ]);
                }
                break;

            case 'transfer':
                $fromId = (int) $this->request->getPost('from_participant_id') ?: null;
                $toId   = (int) $this->request->getPost('to_participant_id') ?: null;
                $errors = $this->txService->validateTransfer($chipIds, $fromId, $toId);
                if (empty($errors)) {
                    $review = $this->buildReview($type, $chipIds, [
                        'from'        => $this->participantName($fromId),
                        'destination' => $this->participantName($toId),
                    ]);
                }
                break;

            case 'handover':
                $destination = $this->request->getPost('handover_destination') === 'source' ? 'source' : 'library';

                if ($destination === 'source') {
                    $result = $this->txService->validateReturnToSource($chipIds);
                    $errors = $result['errors'];
                    if (empty($errors)) {
                        $review = $this->buildReturnReview($chipIds, $result['groups']);
                    }
                } else {
                    $toLibrarianId = (int) $this->request->getPost('to_librarian_id') ?: null;
                    $errors        = $this->txService->validateHandoverToLibrary($chipIds, $toLibrarianId);
                    if (empty($errors)) {
                        $review = $this->buildReview($type, $chipIds, [
                            'from'        => 'ITN Digital',
                            'destination' => 'Library — received by ' . $this->participantName($toLibrarianId),
                        ]);
                    }
                }
                break;

            case 'ingest':
                $sessionTitle = trim($this->request->getPost('session_title') ?? '');
                $location     = trim($this->request->getPost('ingest_location') ?? '');

                if (!$sessionTitle) {
                    $errors[] = 'A session title is required for ingest.';
                }
                if (!$location) {
                    $errors[] = 'Ingest path is required.';
                }
                if (empty($errors)) {
                    $errors = $this->txService->validateIngest($chipIds, null);
                }
                if (empty($errors)) {
                    $review = $this->buildReview($type, $chipIds, [
                        'from'        => 'ITN Digital',
                        'destination' => "New ingest session — {$sessionTitle}",
                    ]);
                }
                break;

            default:
                return redirect()->back()->with('error', 'Unknown transaction type.');
        }

        if (!empty($errors)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $errors));
        }

        // Show the review screen until the staff member confirms.
        if (!$confirmed) {
            return view('backend/transactions/review', [
                'pageTitle'       => 'Review ' . ucfirst($type),
                'pageDescription' => 'Check the details below before recording this batch.',
                'type'            => $type,
                'review'          => $review,
                'remarks'         => $remarks,
                'formAction'      => base_url('transactions/' . $type),
                'hidden'          => $this->reviewHiddenFields($type),
            ]);
        }

        // ── Record ────────────────────────────────────────────────────────────
        $ingestSessionId = null;
        $result          = null;

        switch ($type) {
            case 'receive':
                $fromId = (int) $this->request->getPost('from_participant_id') ?: null;
                $result = $this->txService->receive($chipIds, $fromId, $handledBy, $remarks);
                break;

            case 'transfer':
                $fromId = (int) $this->request->getPost('from_participant_id') ?: null;
                $toId   = (int) $this->request->getPost('to_participant_id') ?: null;
                $result = $this->txService->transfer($chipIds, $fromId, $toId, $handledBy, $remarks);
                break;

            case 'handover':
                $destination = $this->request->getPost('handover_destination') === 'source' ? 'source' : 'library';

                if ($destination === 'source') {
                    $validated = $this->txService->validateReturnToSource($chipIds);
                    if (!empty($validated['errors'])) {
                        return redirect()->back()->withInput()->with('error', implode(' ', $validated['errors']));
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
                        return redirect()->back()->withInput()->with('error', implode(' ', $errors));
                    }
                    $result = $this->txService->handover($chipIds, $handledBy, $toLibrarianId, $remarks);
                }
                break;

            case 'ingest':
                $sessionTitle = trim($this->request->getPost('session_title') ?? '');
                $location     = trim($this->request->getPost('ingest_location') ?? '');
                $ingestSessionId = $this->sessionService->create($sessionTitle, $handledBy, $location, $remarks ?: null);
                $result          = $this->txService->ingest($chipIds, null, $handledBy, $ingestSessionId, null);
                break;
        }

        if (!$result || !$result['success']) {
            $warnings = $result['warnings'] ?? ['The transaction could not be recorded.'];
            return redirect()->back()->withInput()->with('error', implode(' ', $warnings));
        }

        $msg = ucfirst($type) . ' recorded for ' . count($chipIds) . ' chip(s).';
        if (!empty($result['warnings'])) {
            $msg .= ' Warning: ' . implode(' ', $result['warnings']);
        }

        if ($type === 'receive') {
            return redirect()->to('/transactions/ingest')
                ->with('success', $msg)
                ->with('ingest_chip_ids', $chipIds);
        }

        if ($type === 'ingest' && $ingestSessionId) {
            return redirect()->to("/ingest-sessions/{$ingestSessionId}")->with('success', $msg);
        }

        return redirect()->to('/transactions')->with('success', $msg);
    }

    // ── Review helpers ────────────────────────────────────────────────────────

    protected function participantName(?int $id): string
    {
        if (!$id) return '—';
        $participant = $this->participantModel->find($id);
        return $participant['name'] ?? "Participant #{$id}";
    }

    /**
     * Build a plain-language review summary for a batch.
     */
    protected function buildReview(string $type, array $chipIds, array $route): array
    {
        $states = $this->txService->currentStates($chipIds);
        $rows   = [];

        foreach ($chipIds as $chipId) {
            $state = $states[(int) $chipId] ?? null;
            if (!$state) continue;

            $rows[] = [
                'chip_code'     => $state['chip_code'],
                'chip_type'     => $state['chip_type'],
                'current_state' => $this->txService->describeState($state),
                'destination'   => $route['destination'],
            ];
        }

        return [
            'title'       => ucfirst($type) . ' ' . count($rows) . ' chip(s)',
            'from'        => $route['from'],
            'destination' => $route['destination'],
            'rows'        => $rows,
            'groups'      => [],
        ];
    }

    /**
     * Review summary for a return-to-source batch, grouped by destination producer.
     */
    protected function buildReturnReview(array $chipIds, array $groups): array
    {
        $states = $this->txService->currentStates($chipIds);
        $rows   = [];

        foreach ($groups as $group) {
            foreach ($group['chip_ids'] as $chipId) {
                $state = $states[(int) $chipId] ?? null;
                if (!$state) continue;

                $rows[] = [
                    'chip_code'     => $state['chip_code'],
                    'chip_type'     => $state['chip_type'],
                    'current_state' => $this->txService->describeState($state),
                    'destination'   => $group['producer_name'],
                ];
            }
        }

        $destinations = array_map(fn($g) => $g['producer_name'], $groups);

        return [
            'title'       => 'Return ' . count($rows) . ' chip(s) to source producer(s)',
            'from'        => 'ITN Digital',
            'destination' => implode(', ', $destinations),
            'rows'        => $rows,
            'groups'      => $groups,
        ];
    }

    /**
     * Hidden fields carried from the form through the review screen.
     */
    protected function reviewHiddenFields(string $type): array
    {
        $hidden = [
            'chip_ids' => array_values(array_filter(array_map('intval', (array) $this->request->getPost('chip_ids')))),
            'remarks'  => trim($this->request->getPost('remarks') ?? ''),
        ];

        switch ($type) {
            case 'receive':
                $hidden['from_participant_id'] = (int) $this->request->getPost('from_participant_id');
                break;

            case 'transfer':
                $hidden['from_participant_id'] = (int) $this->request->getPost('from_participant_id');
                $hidden['to_participant_id']   = (int) $this->request->getPost('to_participant_id');
                break;

            case 'handover':
                $hidden['handover_destination'] = $this->request->getPost('handover_destination') === 'source' ? 'source' : 'library';
                $hidden['to_librarian_id']      = (int) $this->request->getPost('to_librarian_id');
                break;

            case 'ingest':
                $hidden['session_title']   = trim($this->request->getPost('session_title') ?? '');
                $hidden['ingest_location'] = trim($this->request->getPost('ingest_location') ?? '');
                break;
        }

        return $hidden;
    }
}
