<?php

/** @var array $session, $chips, $progress */ ?>

<?= $this->extend('default') ?>

<?= $this->section('content') ?>
<?php
$isActive = in_array($session['status'], ['open', 'partial']);
$isOpen   = $session['status'] === 'open';
?>
<div class="content">
    <div class="row">
        <!-- Session Info -->
        <div class="col-12 col-lg-4">
            <div class="block block-rounded">
                <div class="block-header block-header-default">
                    <h3 class="block-title">Session Info</h3>
                    <div class="block-options">
                        <a href="<?= base_url('ingest-sessions') ?>" class="btn btn-sm btn-alt-secondary">Back</a>
                    </div>
                </div>
                <div class="block-content pb-3">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Title</dt>
                        <dd class="col-sm-8"><strong><?= esc($session['title']) ?></strong></dd>

                        <dt class="col-sm-4">Status</dt>
                        <dd class="col-sm-8">
                            <?php
                            $statusClass = match ($session['status']) {
                                'open'    => 'bg-success',
                                'partial' => 'bg-warning',
                                'closed'  => 'bg-secondary',
                                default   => 'bg-dark',
                            };
                            ?>
                            <span class="badge <?= $statusClass ?>" id="session-status-badge">
                                <?= ucfirst(esc($session['status'])) ?>
                            </span>
                        </dd>

                        <?php if (!empty($session['ingest_location'])): ?>
                            <dt class="col-sm-4">Ingest Path</dt>
                            <dd class="col-sm-8 text-break"><?= esc($session['ingest_location']) ?></dd>
                        <?php endif; ?>

                        <dt class="col-sm-4">Created By</dt>
                        <dd class="col-sm-8"><?= esc($session['creator_name'] ?? '—') ?></dd>

                        <dt class="col-sm-4">Created</dt>
                        <dd class="col-sm-8"><?= date('d M Y H:i', strtotime($session['created_at'])) ?></dd>

                        <?php if (!empty($session['description'])): ?>
                            <dt class="col-sm-4">Notes</dt>
                            <dd class="col-sm-8 text-muted"><?= esc($session['description']) ?></dd>
                        <?php endif; ?>
                    </dl>

                    <?php if ($progress['total'] > 0): ?>
                        <hr>
                        <div class="mb-1 d-flex justify-content-between">
                            <small class="text-muted">Copy progress (chips still in session)</small>
                            <small id="progress-label"><strong><?= $progress['active_done'] ?></strong> / <?= $progress['active_total'] ?> done</small>
                        </div>
                        <div class="progress" style="height:8px;">
                            <?php $pct = $progress['active_total'] ? round($progress['active_done'] / $progress['active_total'] * 100) : 0; ?>
                            <div class="progress-bar bg-success" id="progress-bar" role="progressbar"
                                style="width:<?= $pct ?>%"></div>
                        </div>
                        <?php if ($progress['handed_out'] > 0): ?>
                            <div class="form-text mt-2">
                                <?= $progress['handed_out'] ?> chip(s) already handed out of this session. Their copy history is kept.
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if (auth()->user()->can('ingest_sessions.close')): ?>
                        <hr>
                        <?php if ($isActive): ?>
                            <div class="d-flex gap-2 flex-wrap" id="close-buttons">
                                <button class="btn btn-sm btn-secondary btn-close-session" data-status="closed">Mark Closed</button>
                                <button class="btn btn-sm btn-warning btn-close-session" data-status="partial">Mark Partial</button>
                            </div>
                        <?php else: ?>
                            <button class="btn btn-sm btn-warning" id="btn-resume-session">
                                <i class="fa fa-rotate-right me-1"></i> Resume Session
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Chips in session + quick ingest -->
        <div class="col-12 col-lg-8">

            <?php if ($isActive && auth()->user()->can('transactions.ingest')): ?>
                <div class="block block-rounded">
                    <div class="block-header block-header-default">
                        <h3 class="block-title">
                            Quick Ingest
                            <?php if ($session['status'] === 'partial'): ?>
                                <span class="badge bg-warning ms-2 fs-xs">Resuming</span>
                            <?php endif; ?>
                        </h3>
                    </div>
                    <div class="block-content pb-3">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-12">
                                <label class="form-label mb-1">Chips</label>
                                <select class="form-select select2-chips" id="quick-chip-ids" name="chip_ids[]" multiple></select>
                                <div class="form-text"><span class="text-muted">Chips already in this session or another active session are excluded.</span></div>
                            </div>
                            <div class="col-12 col-md-10">
                                <label class="form-label mb-1">Remarks</label>
                                <input type="text" class="form-control" id="quick-remarks" placeholder="Optional">
                            </div>
                            <div class="col-12 col-md-2">
                                <button class="btn btn-primary" id="btn-quick-ingest">
                                    <i class="fa fa-layer-group me-1"></i> Ingest Selected
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php $canHandOut = $isOpen && auth()->user()->can('transactions.handover'); ?>
            <div class="block block-rounded">
                <div class="block-header block-header-default">
                    <h3 class="block-title">Chips in this Session</h3>
                    <?php if ($canHandOut): ?>
                        <div class="block-options">
                            <button class="btn btn-sm btn-warning" id="btn-hand-out-selected">
                                <i class="fa fa-hand-holding me-1"></i> Hand Out Selected
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="block-content block-content-full">
                    <?php if (empty($chips)): ?>
                        <p class="text-muted py-3">No chips ingested yet.</p>
                    <?php else: ?>
                        <?php if ($canHandOut): ?>
                            <div class="alert alert-info py-2 px-3 mb-3 small">
                                <i class="fa fa-circle-info me-1"></i>
                                Select chips to hand out while the session stays open. The remaining chips stay active in the session,
                                and the session and copy history are kept for the chips that leave.
                                <span class="d-block mt-1">
                                    <i class="fa fa-lock me-1"></i>
                                    Only chips marked <strong>Copied</strong> can be handed out. Chips still marked
                                    <strong>Pending</strong> must stay in the session until their copy is completed.
                                </span>
                            </div>
                        <?php endif; ?>
                        <div class="table-responsive">
                            <table class="table table-striped table-vcenter w-100" id="table-session-chips">
                                <thead>
                                    <tr>
                                        <?php if ($canHandOut): ?>
                                            <th class="text-center" style="width:32px;">
                                                <input class="form-check-input" type="checkbox" id="check-all-session-chips">
                                            </th>
                                        <?php endif; ?>
                                        <th>#</th>
                                        <th>Chip Code</th>
                                        <th>Type</th>
                                        <th>From</th>
                                        <th>Ingested At</th>
                                        <th>By</th>
                                        <th class="text-center">In Session</th>
                                        <th class="text-center">Copy Status</th>
                                        <th class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($chips as $i => $chip): ?>
                                        <?php
                                        $inSession    = (int) ($chip['is_active_in_session'] ?? 0) === 1;
                                        $isCopied     = $chip['copy_status'] === 'done';
                                        $canHandOutIt = $inSession && $isCopied;
                                        ?>
                                        <tr id="chip-row-<?= $chip['item_id'] ?>"
                                            data-chip-id="<?= (int) $chip['id'] ?>"
                                            data-chip-code="<?= esc($chip['chip_code']) ?>">
                                            <?php if ($canHandOut): ?>
                                                <td class="text-center">
                                                    <?php if ($canHandOutIt): ?>
                                                        <input class="form-check-input js-hand-out-chip" type="checkbox"
                                                            value="<?= (int) $chip['id'] ?>"
                                                            data-code="<?= esc($chip['chip_code']) ?>">
                                                    <?php elseif ($inSession): ?>
                                                        <span class="text-muted" data-bs-toggle="tooltip"
                                                            title="Pending copy — mark it as Copied before handing out">
                                                            <i class="fa fa-lock"></i>
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                            <?php endif; ?>
                                            <td class="text-muted"><?= $i + 1 ?></td>
                                            <td>
                                                <a href="<?= base_url('chips/detail/' . $chip['id']) ?>">
                                                    <strong><?= esc($chip['chip_code']) ?></strong>
                                                </a>
                                            </td>
                                            <td>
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
                                            </td>
                                            <td><?= $chip['from_name'] ? esc($chip['from_name']) : '<span class="text-muted">—</span>' ?></td>
                                            <td class="text-nowrap"><?= date('d M Y H:i', strtotime($chip['ingested_at'])) ?></td>
                                            <td><?= esc($chip['handler_name'] ?? '—') ?></td>
                                            <td class="text-center">
                                                <?php if ($inSession): ?>
                                                    <span class="badge bg-success">Active in session</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Handed out</span>
                                                    <div class="small text-muted mt-1">
                                                        <?php
                                                        $loc = $chip['current_location'] ?? null;
                                                        echo match ($loc) {
                                                            'library'      => 'Library',
                                                            'digital_unit' => 'ITN Digital',
                                                            'producer'     => $chip['current_holder_name'] ? esc($chip['current_holder_name']) : 'Producer',
                                                            'ingest'       => 'At Ingest',
                                                            default        => '—',
                                                        };
                                                        ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <?php if ($isCopied): ?>
                                                    <span class="badge bg-success">Copied</span>
                                                    <?php if ($inSession): ?>
                                                        <div class="small text-muted mt-1">Eligible to hand out</div>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Pending</span>
                                                    <?php if ($inSession): ?>
                                                        <div class="small text-muted mt-1">Must stay in session</div>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <?php if ($isActive && $inSession && auth()->user()->can('transactions.ingest')): ?>
                                                    <?php if ($isCopied): ?>
                                                        <button class="btn btn-sm btn-warning btn-toggle-status"
                                                            data-item="<?= $chip['item_id'] ?>" data-status="pending"
                                                            title="Mark as pending" data-bs-toggle="tooltip">
                                                            <i class="fa fa-undo"></i>
                                                        </button>
                                                    <?php else: ?>
                                                        <button class="btn btn-sm btn-success btn-toggle-status"
                                                            data-item="<?= $chip['item_id'] ?>" data-status="done"
                                                            title="Mark as copied" data-bs-toggle="tooltip">
                                                            <i class="fa fa-check"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                <?php elseif (!$inSession): ?>
                                                    <span class="text-muted small">Handed out</span>
                                                <?php endif; ?>
                                            </td>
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

<?php if ($canHandOut): ?>
    <!-- Hand out selected chips (session stays open) -->
    <div class="modal fade" id="modal-hand-out" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="block block-rounded block-themed block-transparent mb-0">
                    <div class="block-header bg-primary-dark">
                        <h3 class="block-title">Hand Out Selected Chips</h3>
                        <div class="block-options">
                            <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                                <i class="fa fa-fw fa-times"></i>
                            </button>
                        </div>
                    </div>
                    <div class="block-content">
                        <div class="mb-3">
                            <div class="form-text text-muted mb-1">Selected chips</div>
                            <div id="hand-out-chip-list" class="small"></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Send to</label>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="hand_out_destination"
                                    id="hand-out-dest-library" value="library" checked>
                                <label class="form-check-label" for="hand-out-dest-library">Library</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="hand_out_destination"
                                    id="hand-out-dest-source" value="source">
                                <label class="form-check-label" for="hand-out-dest-source">
                                    Original Producer
                                </label>
                            </div>
                            <div class="form-text mt-3">
                                Chips are grouped by the producer they were received from. The session stays open
                                for the remaining chips and copy history is kept.
                            </div>
                        </div>

                        <div class="mb-3" id="hand-out-librarian-field">
                            <label class="form-label" for="hand-out-librarian">Librarian</label>
                            <select class="form-select" id="hand-out-librarian">
                                <option value="">— Select librarian —</option>
                                <?php foreach (($librarians ?? []) as $lib): ?>
                                    <option value="<?= (int) $lib['id'] ?>"><?= esc($lib['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="hand-out-remarks">Remarks</label>
                            <input type="text" class="form-control" id="hand-out-remarks" placeholder="Optional">
                        </div>
                    </div>
                    <div class="block-content block-content-full block-content-sm bg-body-light text-end">
                        <button type="button" class="btn btn-sm btn-alt-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-sm btn-warning" id="btn-confirm-hand-out">
                            <i class="fa fa-hand-holding me-1"></i> Hand Out
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('other-scripts') ?>
<style>
    html.dark #modal-hand-out .form-label,
    html.dark #modal-hand-out .form-check-label {
        color: #9299a0;
    }
</style>
<script>
    $(function() {
        <?php if ($flash = session()->getFlashdata('success')): ?>
            toast.fire({
                icon: 'success',
                title: <?= json_encode($flash) ?>
            });
        <?php endif; ?>
        <?php if ($flash = session()->getFlashdata('error')): ?>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: <?= json_encode($flash) ?>,
                confirmButtonColor: '#dc3545'
            });
        <?php endif; ?>

        if ($('#table-session-chips').length) {
            var colOffset = <?= $canHandOut ? 1 : 0 ?>;
            var noOrderTargets = [colOffset + 7];
            if (colOffset) noOrderTargets.push(0);

            $('#table-session-chips').DataTable({
                pagingType: 'full_numbers',
                pageLength: 25,
                order: [
                    [colOffset + 4, 'desc']
                ],
                autoWidth: false,
                responsive: true,
                columnDefs: [{
                    orderable: false,
                    targets: noOrderTargets
                }],
            });
        }

        $('#quick-chip-ids').select2({
            placeholder: 'Search chips…',
            minimumInputLength: 1,
            dropdownParent: document.querySelector('#page-container'),
            ajax: {
                url: '<?= base_url('chips/api-list') ?>',
                dataType: 'json',
                delay: 250,
                data: function(params) {
                    return {
                        q: params.term,
                        exclude_open_session: 1,
                        exclude_session_id: <?= $session['id'] ?>,
                    };
                },
                processResults: function(data) {
                    return {
                        results: data
                    };
                },
            },
        });

        // ── Copy status toggle ────────────────────────────────────────────────────
        var chipStatusUrl = '<?= base_url('ingest-sessions/' . $session['id'] . '/chip-status') ?>';

        $(document).on('click', '.btn-toggle-status', function() {
            var $btn = $(this);
            var itemId = $btn.data('item');
            var status = $btn.data('status');

            $btn.prop('disabled', true);

            $.post(chipStatusUrl, {
                    item_id: itemId,
                    status: status
                })
                .done(function(res) {
                    var $row = $('#chip-row-' + itemId);
                    var isDone = res.new_status === 'done';

                    // Swap badge + button
                    var badge = isDone ?
                        '<span class="badge bg-success">Copied</span><div class="small text-muted mt-1">Eligible to hand out</div>' :
                        '<span class="badge bg-secondary">Pending</span><div class="small text-muted mt-1">Must stay in session</div>';
                    var btnHtml = isDone ?
                        '<button class="btn btn-sm btn-warning btn-toggle-status" data-item="' + itemId + '" data-status="pending" title="Mark as pending"><i class="fa fa-undo"></i></button>' :
                        '<button class="btn btn-sm btn-success btn-toggle-status" data-item="' + itemId + '" data-status="done" title="Mark as copied"><i class="fa fa-check"></i></button>';
                    $row.find('td').eq(-2).html(badge);
                    $row.find('td:last').html(btnHtml);

                    // Keep the hand-out checkbox in step with the copy status.
                    if (colOffset) {
                        var chipId = $row.data('chip-id');
                        var chipCode = $row.data('chip-code');
                        var $cell = $row.find('td').eq(0);
                        if (isDone) {
                            $cell.html(
                                '<input class="form-check-input js-hand-out-chip" type="checkbox" value="' + chipId +
                                '" data-code="' + $('<div>').text(chipCode).html() + '">'
                            );
                        } else {
                            $cell.html(
                                '<span class="text-muted" title="Pending copy — mark it as Copied before handing out">' +
                                '<i class="fa fa-lock"></i></span>'
                            );
                        }
                        $('#check-all-session-chips').prop('checked', false);
                    }

                    // Update progress (chips still active in the session)
                    var done = res.progress.active_done;
                    var total = res.progress.active_total;
                    var pct = total ? Math.round(done / total * 100) : 0;
                    $('#progress-bar').css('width', pct + '%');
                    $('#progress-label').html('<strong>' + done + '</strong> / ' + total + ' done');

                    // All done prompt
                    if (res.all_done) {
                        Swal.fire({
                            icon: 'success',
                            title: 'All chips copied!',
                            text: 'Every chip in this session has been marked as copied. Close the session now?',
                            showCancelButton: true,
                            confirmButtonText: 'Yes, close session',
                            cancelButtonText: 'Not yet',
                            confirmButtonColor: '#6c757d',
                        }).then(function(result) {
                            if (result.isConfirmed) closeSession('closed');
                        });
                    }
                })
                .fail(function() {
                    toast.fire({
                        icon: 'error',
                        title: 'Failed to update status.'
                    });
                    $btn.prop('disabled', false);
                });
        });

        // ── Quick ingest ──────────────────────────────────────────────────────────
        $('#btn-quick-ingest').on('click', function() {
            var chipIds = $('#quick-chip-ids').val();
            if (!chipIds || chipIds.length === 0) {
                toast.fire({
                    icon: 'warning',
                    title: 'Select at least one chip.'
                });
                return;
            }
            var $btn = $(this).prop('disabled', true).text('Ingesting…');

            $.ajax({
                url: '<?= base_url('ingest-sessions/' . $session['id'] . '/ingest-chips') ?>',
                type: 'POST',
                data: {
                    chip_ids: chipIds,
                    remarks: $('#quick-remarks').val(),
                },
                dataType: 'json',
                success: function(res) {
                    $btn.prop('disabled', false).html('<i class="fa fa-layer-group me-1"></i> Ingest Selected');
                    if (res.status === 'success') {
                        toast.fire({
                            icon: 'success',
                            title: res.message
                        });
                        setTimeout(function() {
                            location.reload();
                        }, 1200);
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: res.message
                        });
                    }
                    if (res.warnings && res.warnings.length) {
                        toast.fire({
                            icon: 'warning',
                            title: res.warnings.join(' ')
                        });
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).html('<i class="fa fa-layer-group me-1"></i> Ingest Selected');
                    toast.fire({
                        icon: 'error',
                        title: 'An error occurred.'
                    });
                }
            });
        });

        // ── Hand out selected chips (session stays open) ──────────────────────────
        var handOutUrl = '<?= base_url('ingest-sessions/' . $session['id'] . '/hand-out') ?>';

        $('#check-all-session-chips').on('change', function() {
            $('.js-hand-out-chip').prop('checked', $(this).prop('checked'));
        });

        $(document).on('change', '.js-hand-out-chip', function() {
            var total = $('.js-hand-out-chip').length;
            var checked = $('.js-hand-out-chip:checked').length;
            $('#check-all-session-chips').prop('checked', total > 0 && total === checked);
        });

        function selectedHandOutChips() {
            return $('.js-hand-out-chip:checked').map(function() {
                return $(this).val();
            }).get();
        }

        $('#btn-hand-out-selected').on('click', function() {
            var chipIds = selectedHandOutChips();
            if (chipIds.length === 0) {
                toast.fire({
                    icon: 'warning',
                    title: 'Select at least one chip to hand out.'
                });
                return;
            }

            var codes = $('.js-hand-out-chip:checked').map(function() {
                return $(this).data('code');
            }).get();
            $('#hand-out-chip-list').html(codes.map(function(c) {
                return '<span class="badge bg-secondary me-1 mb-1">' + $('<div>').text(c).html() + '</span>';
            }).join(''));
            $('#hand-out-remarks').val('');
            $('#hand-out-librarian').val('');
            $('#hand-out-dest-library').prop('checked', true);
            $('#hand-out-librarian-field').show();

            new bootstrap.Modal(document.getElementById('modal-hand-out')).show();
        });

        $('input[name="hand_out_destination"]').on('change', function() {
            var isSource = $('#hand-out-dest-source').is(':checked');
            $('#hand-out-librarian-field').toggle(!isSource);
        });

        $('#btn-confirm-hand-out').on('click', function() {
            var chipIds = selectedHandOutChips();
            if (chipIds.length === 0) {
                toast.fire({
                    icon: 'warning',
                    title: 'Select at least one chip to hand out.'
                });
                return;
            }

            var destination = $('#hand-out-dest-source').is(':checked') ? 'source' : 'library';
            var librarianId = $('#hand-out-librarian').val();

            if (destination === 'library' && !librarianId) {
                toast.fire({
                    icon: 'warning',
                    title: 'Select the librarian receiving the chips.'
                });
                return;
            }

            var $btn = $(this).prop('disabled', true).text('Handing out…');

            $.ajax({
                url: handOutUrl,
                type: 'POST',
                data: {
                    chip_ids: chipIds,
                    destination: destination,
                    to_librarian_id: librarianId,
                    remarks: $('#hand-out-remarks').val(),
                },
                dataType: 'json',
                success: function(res) {
                    $btn.prop('disabled', false).html('<i class="fa fa-hand-holding me-1"></i> Hand Out');
                    if (res.status === 'success') {
                        bootstrap.Modal.getInstance(document.getElementById('modal-hand-out')).hide();
                        toast.fire({
                            icon: 'success',
                            title: res.message
                        });
                        setTimeout(function() {
                            location.reload();
                        }, 1200);
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: res.message
                        });
                    }
                },
                error: function(xhr) {
                    $btn.prop('disabled', false).html('<i class="fa fa-hand-holding me-1"></i> Hand Out');
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ?
                        xhr.responseJSON.message :
                        'Could not hand out the selected chips.';
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: msg
                    });
                }
            });
        });

        // ── Resume session ────────────────────────────────────────────────────────
        $('#btn-resume-session').on('click', function() {
            Swal.fire({
                icon: 'question',
                title: 'Resume this session?',
                text: 'The session will be set back to open and you can continue ingesting.',
                showCancelButton: true,
                confirmButtonText: 'Yes, resume',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#e08500',
            }).then(function(result) {
                if (!result.isConfirmed) return;
                $.post('<?= base_url('ingest-sessions/' . $session['id'] . '/resume') ?>')
                    .done(function(res) {
                        if (res.status === 'success') {
                            toast.fire({
                                icon: 'success',
                                title: res.message
                            });
                            setTimeout(function() {
                                location.reload();
                            }, 1200);
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: res.message
                            });
                        }
                    })
                    .fail(function() {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Could not resume the session.'
                        });
                    });
            });
        });

        // ── Close session ─────────────────────────────────────────────────────────
        function closeSession(status) {
            $.ajax({
                url: '<?= base_url('ingest-sessions/' . $session['id'] . '/close') ?>',
                type: 'POST',
                data: {
                    status: status
                },
                dataType: 'json',
                success: function(res) {
                    if (res.status === 'success') {
                        toast.fire({
                            icon: 'success',
                            title: res.message
                        });
                        setTimeout(function() {
                            location.reload();
                        }, 1200);
                    } else {
                        toast.fire({
                            icon: 'error',
                            title: res.message
                        });
                    }
                },
                error: function() {
                    toast.fire({
                        icon: 'error',
                        title: 'An error occurred.'
                    });
                }
            });
        }

        $('.btn-close-session').on('click', function() {
            var status = $(this).data('status');
            var label = status === 'closed' ? 'Close' : 'Mark as Partial';
            Swal.fire({
                icon: 'question',
                title: label + ' this session?',
                showCancelButton: true,
                confirmButtonText: 'Yes, ' + label.toLowerCase(),
                confirmButtonColor: status === 'closed' ? '#6c757d' : '#e08500',
            }).then(function(result) {
                if (result.isConfirmed) closeSession(status);
            });
        });
    });
</script>
<?= $this->endSection() ?>
