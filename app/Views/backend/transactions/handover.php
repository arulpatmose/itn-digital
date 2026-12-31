<?php

/** @var array $librarians */ ?>

<?= $this->extend('default') ?>

<?= $this->section('content') ?>
<div class="content">
    <div class="row">
        <div class="col-md-12 col-lg-6 col-xl-6">
            <form action="<?= base_url('transactions/handover') ?>" method="POST">
                <?= csrf_field() ?>
                <div class="block block-rounded">
                    <div class="block-header block-header-default">
                        <h3 class="block-title">Hand Over Chips</h3>
                        <div class="block-options">
                            <a href="<?= base_url('transactions') ?>" class="btn btn-sm btn-danger">Cancel</a>
                            <button type="submit" class="btn btn-sm btn-warning">Review Handover</button>
                        </div>
                    </div>
                    <div class="block-content">
                        <div class="row">
                            <div class="col-md-12">
                                <p class="text-muted mb-4">Hand over chips from <strong>ITN Digital</strong> to the <strong>Library</strong>, or return them to the producer they came from.</p>

                                <div class="mb-4">
                                    <label class="form-label" for="chip_ids">Chips <span class="text-danger">*</span></label>
                                    <select class="form-select select2-chips" id="chip_ids" name="chip_ids[]" multiple required>
                                    </select>
                                    <div class="form-text">
                                        Search by chip code. <span class="text-muted">Chips already in the library are excluded. Chips in an open ingest session can be handed out — the session and copy history are kept.</span>
                                    </div>
                                </div>

                                <div class="mb-4">
                                    <label class="form-label">From</label>
                                    <div class="form-control bg-light text-muted">
                                        <i class="fa fa-building fa-fw me-1"></i> ITN Digital
                                    </div>
                                </div>

                                <div class="mb-4">
                                    <label class="form-label d-block">Return To <span class="text-danger">*</span></label>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="handover_destination" id="dest-library"
                                            value="library" <?= old('handover_destination', 'library') !== 'source' ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="dest-library">
                                            <i class="fa fa-book fa-fw me-1"></i> Library
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="handover_destination" id="dest-source"
                                            value="source" <?= old('handover_destination') === 'source' ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="dest-source">
                                            <i class="fa fa-industry fa-fw me-1"></i> Original producer (source)
                                        </label>
                                    </div>
                                    <div class="form-text">
                                        Returning to the original producer uses the producer recorded on each chip's RECEIVE record.
                                        If a batch contains chips from several producers, each chip is returned to its own producer.
                                    </div>
                                </div>

                                <div class="mb-4" id="librarian-field">
                                    <label class="form-label" for="to_librarian_id">Received by <span class="text-danger">*</span></label>
                                    <select class="form-select" id="to_librarian_id" name="to_librarian_id">
                                        <option value="">— Select librarian —</option>
                                        <?php foreach ($librarians as $lib): ?>
                                            <option value="<?= $lib['id'] ?>" <?= old('to_librarian_id') == $lib['id'] ? 'selected' : '' ?>>
                                                <?= esc($lib['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-4">
                                    <label class="form-label" for="remarks">Remarks <small class="text-muted">(optional)</small></label>
                                    <textarea class="form-control" id="remarks" name="remarks" rows="2"
                                        placeholder="Any notes…"><?= old('remarks') ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('other-scripts') ?>
<script>
    $(function() {
        <?php if ($flash = session()->getFlashdata('error')): ?>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: <?= json_encode($flash) ?>,
                confirmButtonColor: '#dc3545'
            });
        <?php endif; ?>

        function syncDestination() {
            var isSource = $('input[name="handover_destination"]:checked').val() === 'source';
            $('#librarian-field').toggle(!isSource);
            $('#to_librarian_id').prop('required', !isSource);
        }

        $('input[name="handover_destination"]').on('change', syncDestination);
        syncDestination();

        $('.select2-chips').select2({
            placeholder: 'Search by chip code…',
            minimumInputLength: 1,
            dropdownParent: document.querySelector('#page-container'),
            ajax: {
                url: '<?= base_url('chips/api-list') ?>',
                dataType: 'json',
                delay: 250,
                data: function(params) {
                    return {
                        q: params.term,
                        exclude_locations: 'library,producer',
                    };
                },
                processResults: function(data) {
                    return {
                        results: data
                    };
                },
            },
        });
    });
</script>
<?= $this->endSection() ?>