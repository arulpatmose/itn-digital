<?php

namespace App\Models;

use CodeIgniter\Model;

class ChipModel extends Model
{
    protected $table            = 'chips';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $allowedFields    = ['chip_type', 'chip_code', 'notes'];

    /**
     * SQL fragment: the id of the chip's most recent transaction.
     * Used everywhere so "current state" is always derived the same way.
     */
    private function latestTxJoinSql(string $chipIdColumn = 'c.id'): string
    {
        return "
            LEFT JOIN (
                SELECT ti.chip_id, MAX(ct2.id) AS max_tx_id
                FROM transaction_items ti
                JOIN chip_transactions ct2 ON ct2.id = ti.transaction_id
                GROUP BY ti.chip_id
            ) latest ON latest.chip_id = {$chipIdColumn}
        ";
    }

    /**
     * All chips with their current holder resolved from the latest transaction.
     * Current holder = to_participant_id of the max transaction_id involving that chip.
     *
     * Active session membership is per chip: a chip is "in an open session" only when
     * its most recent transaction is an INGEST belonging to a session that is still open.
     * Once a later transaction (handover, transfer, return) is recorded for that chip it
     * leaves the session, while the session and copy history stay intact.
     */
    public function getAllWithCurrentHolder(): array
    {
        return $this->db->query("
            SELECT
                c.*,
                ct.to_location,
                p.id   AS holder_id,
                p.name AS holder_name,
                ct.transaction_type AS last_tx_type,
                ct.created_at       AS last_tx_at,
                s.id     AS ingest_session_id,
                s.title  AS ingest_session_title,
                s.status AS ingest_session_status,
                act.id     AS active_session_id,
                act.title  AS active_session_title,
                act.status AS active_session_status
            FROM chips c
            " . $this->latestTxJoinSql() . "
            LEFT JOIN chip_transactions ct ON ct.id = latest.max_tx_id
            LEFT JOIN participants p ON p.id = ct.to_participant_id
            LEFT JOIN ingest_sessions s ON s.id = ct.ingest_session_id
            LEFT JOIN ingest_sessions act
                ON act.id = ct.ingest_session_id
               AND ct.transaction_type = 'INGEST'
               AND act.status = 'open'
            ORDER BY c.chip_type, c.chip_code
        ")->getResultArray();
    }

    /**
     * Single chip with current holder and active session membership.
     */
    public function getWithCurrentHolder(int $chipId): ?array
    {
        return $this->db->query("
            SELECT
                c.*,
                ct.to_location,
                p.id   AS holder_id,
                p.name AS holder_name,
                ct.transaction_type AS last_tx_type,
                ct.created_at       AS last_tx_at,
                s.id    AS ingest_session_id,
                s.title AS ingest_session_title,
                act.id     AS active_session_id,
                act.title  AS active_session_title,
                act.status AS active_session_status
            FROM chips c
            LEFT JOIN (
                SELECT ti.chip_id, MAX(ct2.id) AS max_tx_id
                FROM transaction_items ti
                JOIN chip_transactions ct2 ON ct2.id = ti.transaction_id
                WHERE ti.chip_id = ?
                GROUP BY ti.chip_id
            ) latest ON latest.chip_id = c.id
            LEFT JOIN chip_transactions ct ON ct.id = latest.max_tx_id
            LEFT JOIN participants p ON p.id = ct.to_participant_id
            LEFT JOIN ingest_sessions s ON s.id = ct.ingest_session_id
            LEFT JOIN ingest_sessions act
                ON act.id = ct.ingest_session_id
               AND ct.transaction_type = 'INGEST'
               AND act.status = 'open'
            WHERE c.id = ?
        ", [$chipId, $chipId])->getRowArray() ?: null;
    }

    /**
     * Full transaction timeline for a chip, newest first.
     */
    public function getTimeline(int $chipId): array
    {
        return $this->db->query("
            SELECT
                ct.id,
                ct.transaction_type,
                ct.to_location,
                ct.remarks,
                ct.created_at,
                fp.name AS from_name,
                tp.name AS to_name,
                CONCAT(u.first_name, ' ', u.last_name) AS handler_name,
                s.title AS session_title,
                s.id    AS session_id
            FROM transaction_items ti
            JOIN chip_transactions ct ON ct.id = ti.transaction_id
            LEFT JOIN participants fp ON fp.id = ct.from_participant_id
            LEFT JOIN participants tp ON tp.id = ct.to_participant_id
            LEFT JOIN users u         ON u.id  = ct.handled_by
            LEFT JOIN ingest_sessions s ON s.id = ct.ingest_session_id
            WHERE ti.chip_id = ?
            ORDER BY ct.id DESC
        ", [$chipId])->getResultArray();
    }

    /**
     * Chips currently held by a specific participant.
     */
    public function getByCurrentHolder(int $participantId): array
    {
        return $this->db->query("
            SELECT c.*
            FROM chips c
            JOIN (
                SELECT ti.chip_id, MAX(ct2.id) AS max_tx_id
                FROM transaction_items ti
                JOIN chip_transactions ct2 ON ct2.id = ti.transaction_id
                GROUP BY ti.chip_id
            ) latest ON latest.chip_id = c.id
            JOIN chip_transactions ct ON ct.id = latest.max_tx_id
            WHERE ct.to_participant_id = ?
            ORDER BY c.chip_type, c.chip_code
        ", [$participantId])->getResultArray();
    }

    /**
     * Chips linked to an ingest session (via INGEST transactions).
     *
     * Includes per-chip active membership so the session page can tell which chips
     * are still in the session and which have already been handed out. Session and
     * copy history is never removed when a chip leaves.
     */
    public function getBySession(int $sessionId): array
    {
        return $this->db->query("
            SELECT c.*, ti.id AS item_id, ti.copy_status, ti.copied_at,
                ct.created_at AS ingested_at,
                CONCAT(u.first_name, ' ', u.last_name) AS handler_name,
                fp.name AS from_name,
                fp.type AS from_type,
                latest_ct.to_location AS current_location,
                latest_p.name         AS current_holder_name,
                CASE WHEN latest_ct.id = ct.id AND s.status = 'open' THEN 1 ELSE 0 END AS is_active_in_session
            FROM chips c
            JOIN transaction_items ti ON ti.chip_id = c.id
            JOIN chip_transactions ct ON ct.id = ti.transaction_id
            LEFT JOIN ingest_sessions s ON s.id = ct.ingest_session_id
            LEFT JOIN users u         ON u.id  = ct.handled_by
            LEFT JOIN participants fp ON fp.id = ct.from_participant_id
            LEFT JOIN (
                SELECT ti2.chip_id, MAX(ct2.id) AS max_tx_id
                FROM transaction_items ti2
                JOIN chip_transactions ct2 ON ct2.id = ti2.transaction_id
                GROUP BY ti2.chip_id
            ) latest ON latest.chip_id = c.id
            LEFT JOIN chip_transactions latest_ct ON latest_ct.id = latest.max_tx_id
            LEFT JOIN participants latest_p ON latest_p.id = latest_ct.to_participant_id
            WHERE ct.ingest_session_id = ?
              AND ct.transaction_type = 'INGEST'
            ORDER BY ct.id DESC
        ", [$sessionId])->getResultArray();
    }

    /**
     * From a list of chip IDs, return those currently held by a librarian (i.e. in the library).
     * Returns [['id', 'chip_code', 'holder_name'], ...]
     */
    public function getChipsHeldByLibrarian(array $chipIds): array
    {
        if (empty($chipIds)) return [];

        $ids = implode(',', array_map('intval', $chipIds));
        return $this->db->query("
            SELECT c.id, c.chip_code, 'Library' AS holder_name
            FROM chips c
            LEFT JOIN (
                SELECT ti.chip_id, MAX(ct2.id) AS max_tx_id
                FROM transaction_items ti
                JOIN chip_transactions ct2 ON ct2.id = ti.transaction_id
                GROUP BY ti.chip_id
            ) latest ON latest.chip_id = c.id
            LEFT JOIN chip_transactions ct ON ct.id = latest.max_tx_id
            WHERE c.id IN ({$ids})
              AND ct.to_location = 'library'
        ")->getResultArray();
    }

    /**
     * From a list of chip IDs, return those whose most recent transaction is an
     * INGEST belonging to a session that is still open.
     *
     * This is per-chip membership: a chip that was ingested into an open session and
     * later handed out / transferred is no longer considered to be in that session.
     * Returns [['id', 'chip_code', 'session_title', 'session_id'], ...]
     */
    public function getChipsInOpenSessions(array $chipIds): array
    {
        if (empty($chipIds)) return [];

        $ids = implode(',', array_map('intval', $chipIds));
        return $this->db->query("
            SELECT DISTINCT c.id, c.chip_code, s.title AS session_title, s.id AS session_id
            FROM chips c
            JOIN (
                SELECT ti.chip_id, MAX(ct2.id) AS max_tx_id
                FROM transaction_items ti
                JOIN chip_transactions ct2 ON ct2.id = ti.transaction_id
                WHERE ti.chip_id IN ({$ids})
                GROUP BY ti.chip_id
            ) latest ON latest.chip_id = c.id
            JOIN chip_transactions ct ON ct.id = latest.max_tx_id
            JOIN ingest_sessions s    ON s.id  = ct.ingest_session_id
            WHERE c.id IN ({$ids})
              AND ct.transaction_type = 'INGEST'
              AND s.status = 'open'
        ")->getResultArray();
    }

    /**
     * Active open-session membership for a single chip, or null when the chip is
     * not currently sitting in an open ingest session.
     */
    public function getActiveSession(int $chipId): ?array
    {
        return $this->db->query("
            SELECT s.id, s.title, s.status, ct.created_at AS ingested_at
            FROM chips c
            JOIN (
                SELECT ti.chip_id, MAX(ct2.id) AS max_tx_id
                FROM transaction_items ti
                JOIN chip_transactions ct2 ON ct2.id = ti.transaction_id
                WHERE ti.chip_id = ?
                GROUP BY ti.chip_id
            ) latest ON latest.chip_id = c.id
            JOIN chip_transactions ct ON ct.id = latest.max_tx_id
            JOIN ingest_sessions s ON s.id = ct.ingest_session_id
            WHERE c.id = ?
              AND ct.transaction_type = 'INGEST'
              AND s.status = 'open'
            LIMIT 1
        ", [$chipId, $chipId])->getRowArray() ?: null;
    }

    /**
     * Current state for a batch of chips, keyed by chip id.
     *
     * Each row carries everything the movement rules need: current location,
     * current holder, active open-session membership and the producer recorded
     * as the chip's source on its most recent RECEIVE.
     */
    public function getCurrentStates(array $chipIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $chipIds))));
        if (empty($ids)) return [];

        $idList = implode(',', $ids);

        $rows = $this->db->query("
            SELECT
                c.id,
                c.chip_code,
                c.chip_type,
                ct.to_location,
                ct.transaction_type AS last_tx_type,
                p.id   AS holder_id,
                p.name AS holder_name,
                act.id    AS active_session_id,
                act.title AS active_session_title,
                recv.from_participant_id AS source_producer_id,
                sp.name                  AS source_producer_name
            FROM chips c
            LEFT JOIN (
                SELECT ti.chip_id, MAX(ct2.id) AS max_tx_id
                FROM transaction_items ti
                JOIN chip_transactions ct2 ON ct2.id = ti.transaction_id
                WHERE ti.chip_id IN ({$idList})
                GROUP BY ti.chip_id
            ) latest ON latest.chip_id = c.id
            LEFT JOIN chip_transactions ct ON ct.id = latest.max_tx_id
            LEFT JOIN participants p ON p.id = ct.to_participant_id
            LEFT JOIN ingest_sessions act
                ON act.id = ct.ingest_session_id
               AND ct.transaction_type = 'INGEST'
               AND act.status = 'open'
            LEFT JOIN (
                SELECT ti2.chip_id, MAX(ct2.id) AS max_receive_id
                FROM transaction_items ti2
                JOIN chip_transactions ct2 ON ct2.id = ti2.transaction_id
                WHERE ct2.transaction_type = 'RECEIVE'
                  AND ti2.chip_id IN ({$idList})
                GROUP BY ti2.chip_id
            ) latest_receive ON latest_receive.chip_id = c.id
            LEFT JOIN chip_transactions recv ON recv.id = latest_receive.max_receive_id
            LEFT JOIN participants sp ON sp.id = recv.from_participant_id
            WHERE c.id IN ({$idList})
        ")->getResultArray();

        $keyed = [];
        foreach ($rows as $row) {
            $keyed[(int) $row['id']] = $row;
        }
        return $keyed;
    }

    /**
     * The producer recorded as the chip's source on its most recent RECEIVE.
     * Returns ['id', 'name'] or null when the chip was never received.
     */
    public function getSourceProducer(int $chipId): ?array
    {
        $row = $this->db->query("
            SELECT recv.from_participant_id AS id, sp.name
            FROM transaction_items ti
            JOIN chip_transactions recv ON recv.id = ti.transaction_id
            LEFT JOIN participants sp ON sp.id = recv.from_participant_id
            WHERE ti.chip_id = ?
              AND recv.transaction_type = 'RECEIVE'
            ORDER BY recv.id DESC
            LIMIT 1
        ", [$chipId])->getRowArray();

        if (!$row || empty($row['id'])) return null;

        return ['id' => (int) $row['id'], 'name' => $row['name']];
    }
}
