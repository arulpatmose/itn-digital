<?php

namespace App\Services;

use App\Models\ChipModel;

class ChipService
{
    protected ChipModel $chipModel;

    public function __construct()
    {
        $this->chipModel = new ChipModel();
    }

    /**
     * Get the current location/holder of a chip.
     */
    public function getCurrentHolder(int $chipId): ?array
    {
        $chip = $this->chipModel->getWithCurrentHolder($chipId);
        if (!$chip) return null;

        if (!empty($chip['active_session_id'])) {
            return [
                'id'   => (int) $chip['active_session_id'],
                'name' => 'In open session: ' . $chip['active_session_title'],
                'type' => 'ingest',
            ];
        }

        return match($chip['to_location'] ?? null) {
            'producer' => $chip['holder_id'] ? ['id' => $chip['holder_id'], 'name' => $chip['holder_name'], 'type' => 'producer'] : null,
            'digital_unit' => ['id' => null, 'name' => 'ITN Digital', 'type' => 'digital_unit'],
            'library'  => ['id' => null, 'name' => 'Library',     'type' => 'library'],
            'ingest'   => ['id' => null, 'name' => 'At Ingest',   'type' => 'ingest'],
            default    => null,
        };
    }

    /**
     * Validate chip IDs — ensure they all exist.
     */
    public function validateChipIds(array $chipIds): array
    {
        $errors = [];
        foreach ($chipIds as $id) {
            if (!$this->chipModel->find((int) $id)) {
                $errors[] = "Chip ID {$id} does not exist.";
            }
        }
        return $errors;
    }

    /**
     * Plain staff-facing label for a chip's current location.
     */
    public function locationLabel(array $chip): string
    {
        if (!empty($chip['active_session_id'])) {
            return 'In open session: ' . $chip['active_session_title'];
        }

        return match($chip['to_location'] ?? null) {
            'digital_unit' => 'ITN Digital',
            'library'      => 'Library',
            'ingest'       => 'At Ingest',
            'producer'     => $chip['holder_name'] ? $chip['holder_name'] : 'Unassigned',
            default        => 'Unassigned',
        };
    }

    /**
     * Get chip Select2 data: chip_code + type + current location.
     *
     * $excludeOpenSession: skip chips whose most recent transaction leaves them
     *                      active in an open ingest session.
     * $excludeLocation:    skip chips whose to_location matches (e.g. 'library').
     * $excludeLocations:   skip chips whose to_location is in this list.
     * $excludeSessionId:   skip chips already in this ingest session.
     * $onlyLocation:       only chips whose to_location matches.
     */
    public function getSelect2Data(
        ?string $search = null,
        bool $excludeOpenSession = false,
        ?string $excludeLocation = null,
        ?int $excludeSessionId = null,
        ?string $onlyLocation = null,
        array $excludeLocations = []
    ): array {
        $all = $this->chipModel->getAllWithCurrentHolder();

        if ($excludeOpenSession) {
            $all = array_filter($all, fn($c) => empty($c['active_session_id']));
        }

        if ($excludeLocation !== null) {
            $all = array_filter($all, fn($c) => ($c['to_location'] ?? null) !== $excludeLocation);
        }

        if (!empty($excludeLocations)) {
            $all = array_filter($all, fn($c) => !in_array($c['to_location'] ?? null, $excludeLocations, true));
        }

        if ($excludeSessionId !== null) {
            $all = array_filter($all, fn($c) => ($c['ingest_session_id'] ?? null) != $excludeSessionId);
        }

        if ($onlyLocation !== null) {
            // null to_location = no transactions yet; treat as library-held when filtering for library
            $all = array_filter($all, fn($c) => ($c['to_location'] ?? null) === $onlyLocation || ($onlyLocation === 'library' && ($c['to_location'] ?? null) === null));
        }

        if ($search) {
            $search = strtolower($search);
            $all = array_filter($all, fn($c) =>
                str_contains(strtolower($c['chip_code']), $search) ||
                str_contains(strtolower($c['chip_type']), $search)
            );
        }

        return array_values(array_map(fn($c) => [
            'id'   => $c['id'],
            'text' => "[{$c['chip_type']}] {$c['chip_code']} — " . $this->locationLabel($c),
        ], $all));
    }
}
