<?php

/**
 * @var string $type
 * @var array  $review
 * @var string $remarks
 * @var string $formAction
 * @var array  $hidden
 */
?>

<?= $this->extend('default') ?>

<?= $this->section('content') ?>
<div class="content">
    <div class="row">
        <div class="col-12 col-lg-8">
            <div class="block block-rounded">
                <div class="block-header block-header-default">
                    <h3 class="block-title">Review & Confirm</h3>
                    <div class="block-options">
                        <a href="<?= base_url('transactions/' . $type) ?>" class="btn btn-sm btn-danger">Back</a>
                    </div>
                </div>
                <div class="block-content">
                    <p class="text-muted mb-4">
                        Check the details below. Nothing has been recorded yet — the transaction is saved only when you confirm.
                    </p>

                    <dl class="row mb-4">
                        <dt class="col-sm-3">Action</dt>
                        <dd class="col-sm-9"><strong><?= esc($review['title']) ?></strong></dd>

                        <dt class="col-sm-3">From</dt>
                        <dd class="col-sm-9"><?= esc($review['from']) ?></dd>

                        <dt class="col-sm-3">Destination</dt>
                        <dd class="col-sm-9"><?= esc($review['destination']) ?></dd>

                        <?php if (!empty($remarks)): ?>
                            <dt class="col-sm-3">Remarks</dt>
                            <dd class="col-sm-9 text-muted"><?= esc($remarks) ?></dd>
                        <?php endif; ?>
                    </dl>

                    <?php if (count($review['groups'] ?? []) > 1): ?>
                        <div class="alert alert-info py-2 px-3 mb-4">
                            <i class="fa fa-circle-info me-1"></i>
                            This batch contains chips from more than one source producer. Each chip will be returned to its own source producer.
                        </div>
                    <?php endif; ?>

                    <div class="table-responsive">
                        <table class="table table-striped table-vcenter w-100">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Chip Code</th>
                                    <th>Type</th>
                                    <th>Current Location</th>
                                    <th>Destination</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($review['rows'] as $i => $row): ?>
                                    <tr>
                                        <td class="text-muted"><?= $i + 1 ?></td>
                                        <td><strong><?= esc($row['chip_code']) ?></strong></td>
                                        <td><?= esc($row['chip_type']) ?></td>
                                        <td><?= esc($row['current_state']) ?></td>
                                        <td><?= esc($row['destination']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <form action="<?= esc($formAction) ?>" method="POST" class="my-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="confirmed" value="1">

                        <?php foreach ($hidden['chip_ids'] as $chipId): ?>
                            <input type="hidden" name="chip_ids[]" value="<?= (int) $chipId ?>">
                        <?php endforeach; ?>

                        <input type="hidden" name="remarks" value="<?= esc($hidden['remarks'] ?? '') ?>">

                        <?php if (array_key_exists('from_participant_id', $hidden)): ?>
                            <input type="hidden" name="from_participant_id" value="<?= (int) $hidden['from_participant_id'] ?>">
                        <?php endif; ?>
                        <?php if (array_key_exists('to_participant_id', $hidden)): ?>
                            <input type="hidden" name="to_participant_id" value="<?= (int) $hidden['to_participant_id'] ?>">
                        <?php endif; ?>
                        <?php if (array_key_exists('handover_destination', $hidden)): ?>
                            <input type="hidden" name="handover_destination" value="<?= esc($hidden['handover_destination']) ?>">
                        <?php endif; ?>
                        <?php if (array_key_exists('to_librarian_id', $hidden)): ?>
                            <input type="hidden" name="to_librarian_id" value="<?= (int) $hidden['to_librarian_id'] ?>">
                        <?php endif; ?>
                        <?php if (array_key_exists('session_title', $hidden)): ?>
                            <input type="hidden" name="session_title" value="<?= esc($hidden['session_title']) ?>">
                        <?php endif; ?>
                        <?php if (array_key_exists('ingest_location', $hidden)): ?>
                            <input type="hidden" name="ingest_location" value="<?= esc($hidden['ingest_location']) ?>">
                        <?php endif; ?>

                        <div class="d-flex gap-2">
                            <a href="<?= base_url('transactions/' . $type) ?>" class="btn btn-alt-secondary">Cancel</a>
                            <button type="submit" class="btn btn-success">
                                <i class="fa fa-check me-1"></i> Confirm & Record
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>