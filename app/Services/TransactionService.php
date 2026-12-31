<?php

namespace App\Services;

use App\Models\ChipModel;
use App\Models\ChipTransactionModel;
use App\Models\ParticipantModel;
use App\Models\TransactionItemModel;

class TransactionService
{
    protected ChipModel            $chipModel;
    protected ChipTransactionModel $txModel;
    protected TransactionItemModel $itemModel;
    protected ParticipantModel     $participantModel;

    public function __construct()
    {
        $this->chipModel        = new ChipModel();
        $this->txModel          = new ChipTransactionModel();
        $this->itemModel        = new TransactionItemModel();
        $this->participantModel = new ParticipantModel();
    }

    /**
     * Core method. Creates a transaction and its items.
     * Returns ['success' => bool, 'transaction_id' => int|null, 'warnings' => array].
     */
    public function createTransaction(
        string  $type,
        ?int    $fromParticipantId,
        ?int    $toParticipantId,
        array   $chipIds,
        int     $handledBy,
        ?int    $sessionId   = null,
        ?string $remarks     = null,
        ?string $toLocation  = null
    ): array {
        if (empty($chipIds)) {
            return ['success' => false, 'transaction_id' => null, 'warnings' => ['No chips selected.']];
        }

        $db = \Config\Database::connect();
        $db->transStart();

        $txId = $this->txModel->insert([
            'transaction_type'    => $type,
            'from_participant_id' => $fromParticipantId,
            'to_participant_id'   => $toParticipantId,
            'to_location'         => $toLocation,
            'ingest_session_id'   => $sessionId,
            'handled_by'          => $handledBy,
            'remarks'             => $remarks ?: null,
        ], true);

        if (!$txId) {
            $db->transRollback();
            return ['success' => false, 'transaction_id' => null, 'warnings' => ['Failed to create the transaction record. Check for database errors.']];
        }

        $this->itemModel->insertForTransaction($txId, $chipIds);

        $db->transComplete();

        if (!$db->transStatus()) {
            return ['success' => false, 'transaction_id' => null, 'warnings' => ['Database error — transaction rolled back.']];
        }

        log_activity(
            "transaction.{$type}",
            'chip_transaction',
            $txId,
            strtolower($type) . ' — ' . count($chipIds) . ' chip(s)'
        );

        return ['success' => true, 'transaction_id' => $txId, 'warnings' => []];
    }

    // ── Movement rules ───────────────────────────────────────────────────────

    /**
     * Current state for the submitted chips, keyed by chip id.
     */
    public function currentStates(array $chipIds): array
    {
        return $this->chipModel->getCurrentStates($chipIds);
    }

    /**
     * Plain staff-facing label for a chip's current holder/location.
     */
    public function describeState(array $state): string
    {
        $location = $state['to_location'] ?? null;

        if ($location === null) {
            return 'Unassigned';
        }

        return match ($location) {
            'digital_unit' => 'ITN Digital',
            'library'      => 'Library',
            'ingest'       => !empty($state['active_session_title'])
                ? 'In open session: ' . $state['active_session_title']
                : 'At Ingest',
            'producer'     => !empty($state['holder_name'])
                ? 'Producer: ' . $state['holder_name']
                : 'Producer (unassigned)',
            default        => 'Unassigned',
        };
    }

    /**
     * Validate that every submitted chip id exists.
     *
     * @return array{errors: array, states: array}
     */
    protected function loadStates(array $chipIds): array
    {
        $states = $this->currentStates($chipIds);
        $errors = [];

        foreach ($chipIds as $chipId) {
            if (!isset($states[(int) $chipId])) {
                $errors[] = "Chip ID {$chipId} does not exist.";
            }
        }

        return ['errors' => $errors, 'states' => $states];
    }

    /**
     * Validate a participant id against the expected role.
     */
    protected function participantError(?int $id, string $expectedType, string $label): ?string
    {
        if (!$id) {
            return "Please select the {$label}.";
        }

        $participant = $this->participantModel->find($id);
        if (!$participant) {
            return "The selected {$label} could not be found.";
        }
        if (($participant['type'] ?? null) !== $expectedType) {
            return "The selected {$label} is not a valid {$expectedType}.";
        }
        if (isset($participant['is_active']) && (int) $participant['is_active'] !== 1) {
            return "The selected {$label} is inactive.";
        }

        return null;
    }

    /**
     * RECEIVE — chips arriving at ITN Digital from a producer.
     *
     * A chip can only be received when it is not already at ITN Digital and is not
     * sitting in an open ingest session.
     */
    public function validateReceive(array $chipIds, ?int $fromParticipantId): array
    {
        $errors = [];

        if ($error = $this->participantError($fromParticipantId, 'producer', 'source producer')) {
            $errors[] = $error;
        }

        $loaded = $this->loadStates($chipIds);
        $errors = array_merge($errors, $loaded['errors']);

        foreach ($loaded['states'] as $state) {
            $location = $state['to_location'] ?? null;

            if (!empty($state['active_session_id'])) {
                $errors[] = "Chip {$state['chip_code']} is still active in open session \"{$state['active_session_title']}\". Hand it out or close the session first.";
                continue;
            }

            if (in_array($location, ['digital_unit', 'ingest'], true)) {
                $errors[] = "Chip {$state['chip_code']} is already at ITN Digital.";
            }
        }

        return $errors;
    }

    /**
     * TRANSFER — chips moving between two producers.
     *
     * Each chip must currently be held by the selected source producer. Chips that
     * are active in an open ingest session are allowed to leave the session; the
     * session and its copy history are preserved.
     */
    public function validateTransfer(array $chipIds, ?int $fromParticipantId, ?int $toParticipantId): array
    {
        $errors = [];

        if ($error = $this->participantError($fromParticipantId, 'producer', 'source producer')) {
            $errors[] = $error;
        }
        if ($error = $this->participantError($toParticipantId, 'producer', 'destination producer')) {
            $errors[] = $error;
        }
        if ($fromParticipantId && $toParticipantId && $fromParticipantId === $toParticipantId) {
            $errors[] = 'The source and destination producers must be different.';
        }

        $loaded = $this->loadStates($chipIds);
        $errors = array_merge($errors, $loaded['errors']);

        foreach ($loaded['states'] as $state) {
            $location = $state['to_location'] ?? null;

            if ($location === 'library') {
                $errors[] = "Chip {$state['chip_code']} is in the library. Receive it before transferring.";
                continue;
            }

            if ($location !== 'producer') {
                $errors[] = "Chip {$state['chip_code']} is currently at " . $this->describeState($state) . " and is not held by a producer.";
                continue;
            }

            if ($fromParticipantId && (int) ($state['holder_id'] ?? 0) !== (int) $fromParticipantId) {
                $holder = $state['holder_name'] ?: 'another producer';
                $errors[] = "Chip {$state['chip_code']} is held by {$holder}, not by the selected source producer.";
            }
        }

        return $errors;
    }

    /**
     * Resolve the producer a chip should be returned to, using the chip's own
     * history only.
     *
     * Priority: the latest RECEIVE from a producer, then the chip's own INGEST
     * producer association, then the producer that last held the chip (latest
     * TRANSFER destination). A session-level producer is never used, so a mixed
     * batch can never be attributed to the wrong producer.
     *
     * @return array{id: int, name: string}|null
     */
    public function resolveSourceProducer(array $state): ?array
    {
        $candidates = [
            ['source_producer_id', 'source_producer_name', 'source_producer_type'],
            ['ingest_producer_id', 'ingest_producer_name', 'ingest_producer_type'],
            ['transfer_producer_id', 'transfer_producer_name', 'transfer_producer_type'],
        ];

        foreach ($candidates as [$idKey, $nameKey, $typeKey]) {
            if (!empty($state[$idKey]) && ($state[$typeKey] ?? null) === 'producer') {
                return ['id' => (int) $state[$idKey], 'name' => (string) ($state[$nameKey] ?? '')];
            }
        }

        return null;
    }

    /**
     * True when the chip's most recent ingest item is still pending copy.
     *
     * Chips with no ingest history are never treated as pending — the rule only
     * applies to chips that actually went through an ingest session.
     */
    public function isPendingCopy(array $state): bool
    {
        $status = $state['latest_ingest_copy_status'] ?? null;

        return $status !== null && $status !== 'done';
    }

    /**
     * One staff-facing error listing the chip codes that are still pending copy
     * and therefore cannot leave ITN Digital yet.
     */
    public function pendingCopyError(array $chipCodes): ?string
    {
        $chipCodes = array_values(array_unique(array_filter($chipCodes)));
        if (empty($chipCodes)) {
            return null;
        }

        $list = implode(', ', $chipCodes);

        return "Chip(s) {$list} still have a pending copy status. Mark them as Copied before handing them out.";
    }

    /**
     * HANDOVER to the library — chips leaving ITN Digital.
     *
     * Chips active in an open ingest session are allowed to leave the session; the
     * session and its copy history are preserved. A chip with ingest history must
     * have its copy completed before it can leave ITN Digital.
     */
    public function validateHandoverToLibrary(array $chipIds, ?int $toLibrarianId): array
    {
        $errors  = [];
        $pending = [];

        if ($error = $this->participantError($toLibrarianId, 'librarian', 'receiving librarian')) {
            $errors[] = $error;
        }

        $loaded = $this->loadStates($chipIds);
        $errors = array_merge($errors, $loaded['errors']);

        foreach ($loaded['states'] as $state) {
            $location = $state['to_location'] ?? null;

            if ($location === 'library') {
                $errors[] = "Chip {$state['chip_code']} is already in the library.";
                continue;
            }

            if ($location === 'producer') {
                $errors[] = "Chip {$state['chip_code']} is held by " . $this->describeState($state) . " and is not at ITN Digital.";
                continue;
            }

            if ($location === null) {
                $errors[] = "Chip {$state['chip_code']} has no recorded location yet. Receive it first.";
                continue;
            }

            if ($this->isPendingCopy($state)) {
                $pending[] = $state['chip_code'];
            }
        }

        if ($error = $this->pendingCopyError($pending)) {
            $errors[] = $error;
        }

        return $errors;
    }

    /**
     * RETURN to the producer recorded as the chip's source when it was received.
     *
     * A batch may contain chips from several source producers. Each chip is returned
     * to its own source producer — the caller groups the batch by destination so no
     * chip is ever recorded against the wrong producer.
     *
     * @return array{errors: array, groups: array<int, array{producer_id: int, producer_name: string, chip_ids: array, chip_codes: array}>}
     */
    public function validateReturnToSource(array $chipIds): array
    {
        $errors  = [];
        $groups  = [];
        $pending = [];

        $loaded = $this->loadStates($chipIds);
        $errors = array_merge($errors, $loaded['errors']);

        foreach ($loaded['states'] as $state) {
            $location = $state['to_location'] ?? null;

            if ($location === 'library') {
                $errors[] = "Chip {$state['chip_code']} is already in the library.";
                continue;
            }

            if ($location === 'producer') {
                $errors[] = "Chip {$state['chip_code']} is already held by " . $this->describeState($state) . ".";
                continue;
            }

            if ($location === null) {
                $errors[] = "Chip {$state['chip_code']} has no recorded location yet. Receive it first.";
                continue;
            }

            if ($this->isPendingCopy($state)) {
                $pending[] = $state['chip_code'];
                continue;
            }

            $source = $this->resolveSourceProducer($state);

            if (!$source) {
                $errors[] = "Chip {$state['chip_code']} has no source producer recorded in its history, so it cannot be returned to its source. Hand it over to the library instead.";
                continue;
            }

            $sourceId   = $source['id'];
            $sourceName = $source['name'];

            if (!isset($groups[$sourceId])) {
                $groups[$sourceId] = [
                    'producer_id'   => $sourceId,
                    'producer_name' => $sourceName ?: "Producer #{$sourceId}",
                    'chip_ids'      => [],
                    'chip_codes'    => [],
                ];
            }

            $groups[$sourceId]['chip_ids'][]   = (int) $state['id'];
            $groups[$sourceId]['chip_codes'][] = $state['chip_code'];
        }

        if ($error = $this->pendingCopyError($pending)) {
            $errors[] = $error;
        }

        return ['errors' => $errors, 'groups' => array_values($groups)];
    }

    /**
     * INGEST — chips being added to an ingest/copy session.
     *
     * A chip may only belong to one open session at a time. Membership is per chip,
     * so chips handed out of an open session are free to be ingested again.
     */
    public function validateIngest(array $chipIds, ?int $sessionId): array
    {
        $errors = [];

        $loaded = $this->loadStates($chipIds);
        $errors = array_merge($errors, $loaded['errors']);

        foreach ($loaded['states'] as $state) {
            $activeId = (int) ($state['active_session_id'] ?? 0);

            if ($activeId && $activeId !== (int) $sessionId) {
                $errors[] = "Chip {$state['chip_code']} is already active in open session \"{$state['active_session_title']}\".";
                continue;
            }

            if ($activeId && $activeId === (int) $sessionId) {
                $errors[] = "Chip {$state['chip_code']} is already active in this session.";
            }
        }

        return $errors;
    }

    // ── Recording ────────────────────────────────────────────────────────────

    /** Chips arriving at ITN Digital digital_unit from a producer (optional). */
    public function receive(array $chipIds, ?int $fromParticipantId, int $handledBy, ?string $remarks = null): array
    {
        return $this->createTransaction('RECEIVE', $fromParticipantId, null, $chipIds, $handledBy, null, $remarks, 'digital_unit');
    }

    /** Chips moving between two producers. */
    public function transfer(array $chipIds, ?int $fromParticipantId, int $toParticipantId, int $handledBy, ?string $remarks = null): array
    {
        return $this->createTransaction('TRANSFER', $fromParticipantId, $toParticipantId, $chipIds, $handledBy, null, $remarks, 'producer');
    }

    /** Chips leaving the digital_unit and going to the library — cycle closes. */
    public function handover(array $chipIds, int $handledBy, ?int $toParticipantId = null, ?string $remarks = null): array
    {
        return $this->createTransaction('HANDOVER', null, $toParticipantId, $chipIds, $handledBy, null, $remarks, 'library');
    }

    /**
     * Return chips to the producer recorded as each chip's source.
     *
     * The batch is grouped by source producer and one RETURN transaction is recorded
     * per destination, so a mixed batch never records an incorrect destination.
     *
     * @param array<int, array{producer_id: int, chip_ids: array}> $groups
     * @return array{success: bool, transaction_ids: array, warnings: array}
     */
    public function returnToSource(array $groups, int $handledBy, ?string $remarks = null): array
    {
        $transactionIds = [];
        $warnings       = [];

        foreach ($groups as $group) {
            $producerId = (int) ($group['producer_id'] ?? 0);
            $chipIds    = array_values(array_filter(array_map('intval', (array) ($group['chip_ids'] ?? []))));

            if (!$producerId || empty($chipIds)) {
                continue;
            }

            $result = $this->createTransaction('RETURN', null, $producerId, $chipIds, $handledBy, null, $remarks, 'producer');

            if (!$result['success']) {
                $warnings = array_merge($warnings, $result['warnings']);
                return ['success' => false, 'transaction_ids' => $transactionIds, 'warnings' => $warnings];
            }

            $transactionIds[] = $result['transaction_id'];
        }

        if (empty($transactionIds)) {
            return ['success' => false, 'transaction_ids' => [], 'warnings' => ['No chips were returned.']];
        }

        return ['success' => true, 'transaction_ids' => $transactionIds, 'warnings' => $warnings];
    }

    /** Chips being ingested into a session at ITN Digital. */
    public function ingest(array $chipIds, ?int $fromParticipantId, int $handledBy, int $sessionId, ?string $remarks = null): array
    {
        return $this->createTransaction('INGEST', $fromParticipantId, null, $chipIds, $handledBy, $sessionId, $remarks, 'ingest');
    }
}
