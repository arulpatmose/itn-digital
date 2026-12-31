<?php

/** @var array $chip, $timeline */ ?>

<?= $this->extend('default') ?>

<?= $this->section('content') ?>
<div class="content">
    <div class="row">
        <!-- Chip Summary -->
        <div class="col-12 col-lg-4">
            <div class="block block-rounded">
                <div class="block-header block-header-default">
                    <h3 class="block-title">Chip Details</h3>
                    <div class="block-options">
                        <a href="<?= base_url('chips') ?>" class="btn btn-sm btn-alt-secondary">Back</a>
                        <?php if (auth()->user()->can('chips.edit')): ?>
                            <a href="<?= base_url('chips/edit/' . $chip['id']) ?>" class="btn btn-sm btn-success">Edit</a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="block-content">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Code</dt>
                        <dd class="col-sm-8"><strong><?= esc($chip['chip_code']) ?></strong></dd>

                        <dt class="col-sm-4">Type</dt>
                        <dd class="col-sm-8">
                            <?php
                            $typeClass = match ($chip['chip_type']) {
                                'SXS'     => 'bg-primary',
                                'SD'      => 'bg-info',
                                'MicroSD' => 'bg-warning',
                                'Other'   => 'bg-success',
                                default   => 'bg-secondary',
                            };
                            ?>
                            <span class="badge <?= $typeClass ?>"><?= esc($chip['chip_type']) ?></span>
                        </dd>

                        <dt class="col-sm-4">Location</dt>
                        <dd class="col-sm-8">
                            <?php if ($chip['to_location'] === 'digital_unit'): ?>
                                <i class="fa fa-building fa-fw text-muted"></i> ITN Digital
                            <?php elseif ($chip['to_location'] === 'library'): ?>
                                <i class="fa fa-book fa-fw text-muted"></i> Library
                            <?php elseif ($chip['to_location'] === 'producer' && $chip['holder_name']): ?>
                                <?= esc($chip['holder_name']) ?> <span class="badge bg-secondary">Producer</span>
                            <?php elseif ($chip['to_location'] === 'ingest' && !empty($chip['ingest_session_title'])): ?>
                                <span class="text-warning"><i class="fa fa-download fa-fw"></i> At Ingest: <?= esc($chip['ingest_session_title']) ?></span>
                            <?php else: ?>
                                <span class="text-muted">Unassigned</span>
                            <?php endif; ?>
                        </dd>

                        <dt class="col-sm-4">Session</dt>
                        <dd class="col-sm-8">
                            <?php if (!empty($chip['active_session_id'])): ?>
                                <a href="<?= base_url('ingest-sessions/view/' . $chip['active_session_id']) ?>"
                                    class="badge bg-success text-white">
                                    Active in open session: <?= esc($chip['active_session_title']) ?>
                                </a>
                            <?php elseif (!empty($chip['ingest_session_title'])): ?>
                                <span class="text-muted">Last session: <?= esc($chip['ingest_session_title']) ?></span>
                            <?php else: ?>
                                <span class="text-muted">Not in a session</span>
                            <?php endif; ?>
                        </dd>

                        <?php if (!empty($chip['notes'])): ?>
                            <dt class="col-sm-4">Notes</dt>
                            <dd class="col-sm-8 text-muted"><?= esc($chip['notes']) ?></dd>
                        <?php endif; ?>
                    </dl>
                </div>
            </div>
        </div>

        <!-- Timeline -->
        <div class="col-12 col-lg-8">
            <div class="block block-rounded">
                <div class="block-header block-header-default">
                    <h3 class="block-title">Transaction History</h3>
                </div>
                <div class="block-content block-content-full">
                    <?php if (empty($timeline)): ?>
                        <p class="text-muted py-3">No transactions recorded for this chip.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-striped table-vcenter w-100" id="table-timeline">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Date</th>
                                        <th>Type</th>
                                        <th>From</th>
                                        <th>To</th>
                                        <th>Session</th>
                                        <th>Handled By</th>
                                        <th>Remarks</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($timeline as $i => $tx): ?>
                                        <tr>
                                            <td class="text-muted"><?= $i + 1 ?></td>
                                            <td class="text-nowrap"><?= date('d M Y H:i', strtotime($tx['created_at'])) ?></td>
                                            <td>
                                                <?php
                                                $txClass = match ($tx['transaction_type']) {
                                                    'RECEIVE'  => 'bg-success',
                                                    'TRANSFER' => 'bg-info',
                                                    'HANDOVER' => 'bg-warning',
                                                    'INGEST'   => 'bg-primary',
                                                    'RETURN'   => 'bg-secondary',
                                                    default    => 'bg-dark',
                                                };
                                                ?>
                                                <span class="badge <?= $txClass ?>"><?= esc($tx['transaction_type']) ?></span>
                                            </td>
                                            <td><?= $tx['from_name'] ? esc($tx['from_name']) : '<span class="text-muted">—</span>' ?></td>
                                            <td><?php
                                                echo match ($tx['to_location'] ?? null) {
                                                    'digital_unit' => '<i class="fa fa-building fa-fw text-muted"></i> ITN Digital',
                                                    'library'  => '<i class="fa fa-book fa-fw text-muted"></i> Library',
                                                    'ingest'   => '<span class="text-primary"><i class="fa fa-layer-group fa-fw"></i> Ingest</span>',
                                                    'producer' => $tx['to_name'] ? esc($tx['to_name']) : '<span class="text-muted">—</span>',
                                                    default    => '<span class="text-muted">—</span>',
                                                };
                                                ?></td>
                                            <td><?= $tx['session_title'] ? esc($tx['session_title']) : '<span class="text-muted">—</span>' ?></td>
                                            <td><?= esc($tx['handler_name'] ?? '—') ?></td>
                                            <td class="text-muted small"><?= esc($tx['remarks'] ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('other-scripts') ?>
<script>
    $(function() {
        if ($('#table-timeline').length) {
            $('#table-timeline').DataTable({
                pagingType: 'full_numbers',
                pageLength: 25,
                order: [
                    [1, 'desc']
                ],
                autoWidth: false,
                responsive: true,
            });
        }
    });
</script>
<?= $this->endSection() ?>
