<?php

namespace App\Models;

use CodeIgniter\Model;

class TransactionItemModel extends Model
{
    protected $table         = 'transaction_items';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['transaction_id', 'chip_id', 'copy_status', 'copied_at', 'copied_by'];

    public function insertForTransaction(int $transactionId, array $chipIds): void
    {
        $rows = array_map(fn($chipId) => [
            'transaction_id' => $transactionId,
            'chip_id'        => (int) $chipId,
            'copy_status'    => 'pending',
            'created_at'     => date('Y-m-d H:i:s'),
            'updated_at'     => date('Y-m-d H:i:s'),
        ], $chipIds);

        $this->db->table('transaction_items')->insertBatch($rows);
    }

    public function setCopyStatus(int $itemId, string $status, int $userId): void
    {
        $this->update($itemId, [
            'copy_status' => $status,
            'copied_at'   => $status === 'done' ? date('Y-m-d H:i:s') : null,
            'copied_by'   => $status === 'done' ? $userId : null,
        ]);
    }

    /**
     * Copy progress for a session.
     *
     * Only chips still active in the session count towards progress. Chips that were
     * handed out / transferred while the session stayed open keep their copy status
     * and history, but no longer hold the session open.
     */
    public function getSessionProgress(int $sessionId): array
    {
        $row = $this->db->query("
            SELECT
                COUNT(ti.id)                 AS total,
                SUM(ti.copy_status = 'done') AS done,
                SUM(CASE WHEN latest.max_tx_id = ct.id THEN 1 ELSE 0 END) AS active_total,
                SUM(CASE WHEN latest.max_tx_id = ct.id AND ti.copy_status = 'done' THEN 1 ELSE 0 END) AS active_done
            FROM transaction_items ti
            JOIN chip_transactions ct ON ct.id = ti.transaction_id
            LEFT JOIN (
                SELECT ti2.chip_id, MAX(ct2.id) AS max_tx_id
                FROM transaction_items ti2
                JOIN chip_transactions ct2 ON ct2.id = ti2.transaction_id
                GROUP BY ti2.chip_id
            ) latest ON latest.chip_id = ti.chip_id
            WHERE ct.ingest_session_id = ?
              AND ct.transaction_type  = 'INGEST'
        ", [$sessionId])->getRowArray();

        $total      = (int) ($row['total'] ?? 0);
        $activeTotal = (int) ($row['active_total'] ?? 0);

        return [
            'total'        => $total,
            'done'         => (int) ($row['done'] ?? 0),
            'active_total' => $activeTotal,
            'active_done'  => (int) ($row['active_done'] ?? 0),
            'handed_out'   => max(0, $total - $activeTotal),
        ];
    }
}
