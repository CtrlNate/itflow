<?php

/*
 * New contract - ?client_id= starts it for that client (without one, the
 * client is picked here), ?copy= starts it as a copy of another contract,
 * and ?quote_id= makes it from an accepted quote (functions/contract_quote.php). The fields are contract_form.php.
 */

require_once '../../../includes/modal_header.php';

enforceUserPermission('module_sales', 2);

$form_contract = null;
$form_copy = null;
$form_client_id = intval($_GET['client_id'] ?? 0);
$form_quote = $form_start = null;
if (!empty($_GET['quote_id'])) {
    $form_quote = billingRow('quote', intval($_GET['quote_id']));
    if (($quote_error = contractQuoteError($form_quote)) !== '') {
        exit(json_encode(['error' => $quote_error]));
    }
    $form_client_id = intval($form_quote['quote_client_id']);
}
if (!empty($_GET['copy'])) {
    $form_copy = contractRow(intval($_GET['copy']));
    if ($form_copy) {
        $form_client_id = intval($form_copy['contract_client_id']);
    }
}
if ($form_client_id) {
    $client_id = $form_client_id;
    enforceClientAccess();
}
if ($form_quote) {
    $form_start = contractQuoteStart($form_quote);
}

ob_start();

?>
<div class="modal-header bg-dark">
    <h5 class="modal-title"><i class="fas fa-fw fa-file-contract me-2"></i><?= $form_copy ? 'Copy Contract' : ($form_quote ? 'Make SOW' : 'New Contract') ?><?php if ($form_client_id) { ?> <span class="fw-normal text-white-50 ms-1"><?= escapeHtml(getFieldById('clients', $form_client_id, 'client_name')) ?></span><?php } ?></h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<form action="post.php" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <div class="modal-body">
        <?php if ($form_quote) { ?>
            <input type="hidden" name="quote_id" value="<?= intval($form_quote['quote_id']) ?>">
            <div class="d-flex align-items-center gap-3 mb-3 p-3 rounded bg-body-tertiary" data-contract-quote="<?= intval($form_start['contract_parent_id']) ?>">
                <?= billingTile('quote') ?>
                <div class="small text-body-secondary">
                    From <?= escapeHtml(billingNumber('quote', $form_quote)) ?>, <?= escapeHtml(quoteAmountText(quoteGroups($form_quote), (string) $form_quote['quote_currency_code'])) ?>.
                    Its services, quantities and prices go in the terms as a table, where they say [Services] or at the end. The quote stays as it is.
                </div>
            </div>
        <?php } ?>
        <?php require __DIR__ . '/contract_form.php'; ?>
    </div>
    <div class="modal-footer">
        <button type="submit" name="add_contract" class="btn btn-primary fw-bold"><i class="fas fa-check me-2"></i>Create</button>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>Cancel</button>
    </div>
</form>

<?php if ($form_quote) { ?>
    <script>
    // A template whose contracts sit under nothing leaves it under the client's master agreement
    (function () {
        const from = document.querySelector('[data-contract-quote]');
        const form = from.closest('form');
        form.addEventListener('change', function (e) {
            const parent = form.querySelector('[data-contract-parent]');
            if (e.target.matches('[data-contract-template]') && parent.value === '0') {
                parent.value = from.dataset.contractQuote;
                parent.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    })();
    </script>
<?php } ?>

<?php
require_once '../../../includes/modal_footer.php';
