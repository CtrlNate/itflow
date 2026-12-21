<?php

/*
 * Cancel a contract - its last day (it stays in force until then, and won't
 * renew) and why. It is kept, under Ended. The active agreements under it
 * are listed - cancelled with it when switched on, else left as they are.
 */

require_once '../../../includes/modal_header.php';

enforceUserPermission('module_sales', 2);

$contract = contractRow(intval($_GET['id'] ?? 0));
if ($contract) {
    $client_id = intval($contract['contract_client_id']);
    enforceClientAccess();
}

ob_start();

if (!$contract || $contract['contract_status'] !== 'Active') {
    modalRefuse($contract ? 'Only an active contract can be cancelled.' : 'That contract is gone - it may have been deleted.');
} else {
    $notice = contractNoticeDate($contract);
    $last_day = date('Y-m-d');
    if ($contract['contract_end_date'] && $notice !== '' && $notice >= date('Y-m-d')) {
        $last_day = (string) $contract['contract_end_date'];
    } ?>

<div class="modal-header bg-dark">
    <h5 class="modal-title"><i class="fas fa-fw fa-ban me-2"></i>Cancel Contract <span class="fw-normal text-white-50 ms-1"><?= escapeHtml($contract['contract_name']) ?></span></h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<form action="post.php" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <input type="hidden" name="contract_id" value="<?= intval($contract['contract_id']) ?>">
    <div class="modal-body">
        <?php if ($notice !== '') { ?>
            <p class="small <?= $notice >= date('Y-m-d') ? 'text-secondary' : 'text-warning-emphasis' ?>">
                <i class="fas fa-fw fa-bell me-1"></i><?= intval($contract['contract_notice_days']) ?> days notice - <?= $notice >= date('Y-m-d') ? 'given by ' . escapeHtml(date('M j, Y', strtotime($notice))) . ', it ends on ' . escapeHtml(date('M j, Y', strtotime($contract['contract_end_date']))) . '.' : 'the notice date, ' . escapeHtml(date('M j, Y', strtotime($notice))) . ', has passed.' ?>
            </p>
        <?php } ?>
        <div class="mb-3">
            <label class="form-label">Last day in force <strong class="text-danger">*</strong></label>
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-fw fa-calendar-times"></i></span>
                <input type="date" class="form-control" name="last_day" value="<?= escapeHtml($last_day) ?>" required>
            </div>
        </div>
        <?php // Master agreements - what is active under it is cancelled with it, or carries on as it is
        $under = array_filter(contractMasterChildren(intval($contract['contract_id'])), function ($child) { return $child['contract_status'] === 'Active'; });
        if ($under) { ?>
            <div class="mb-3" data-contract-children-cancel>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" name="cancel_children" value="1" id="cancelChildren<?= intval($contract['contract_id']) ?>">
                    <label class="form-check-label" for="cancelChildren<?= intval($contract['contract_id']) ?>">Cancel the agreements under it too</label>
                </div>
                <ul class="small text-secondary mb-1 mt-1">
                    <?php foreach ($under as $child) { ?>
                        <li><?= escapeHtml($child['contract_name']) ?><?= $child['contract_end_date'] ? ' - until ' . escapeHtml(date('M j, Y', strtotime($child['contract_end_date']))) : '' ?></li>
                    <?php } ?>
                </ul>
                <div class="form-text">On the same last day, or sooner where one ends sooner. Off, they stay active.</div>
            </div>
        <?php } ?>
        <div class="mb-1">
            <label class="form-label">Why</label>
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-fw fa-sticky-note"></i></span>
                <input type="text" class="form-control" name="reason" maxlength="255" placeholder="Moving to another provider, bought out, closing down">
            </div>
        </div>
    </div>
    <div class="modal-footer">
        <button type="submit" name="cancel_contract" class="btn btn-danger fw-bold"><i class="fas fa-ban me-2"></i>Cancel Contract</button>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>Keep It</button>
    </div>
</form>

<?php }
require_once '../../../includes/modal_footer.php';
