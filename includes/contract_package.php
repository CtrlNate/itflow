<?php

/*
 * Agreements sent to sign together, on one page - each document with a Sign
 * here box where the client's signature goes, and beside them the name, title
 * and signature, given once, with what is signed so far. For the guest
 * signing page and the client portal. Set $contract_package before including:
 *
 *   rounds     contractPackageRounds()
 *   action     where the form is sent
 *   submit     the name of its button
 *   fields     hidden fields for it, name => value
 *   signer     name and title to start with
 *   pdf_url    a function giving a round its PDF's address
 *   image_url  a function giving a round's signature picture its address, when
 *              the page can't show data: pictures (the client portal), or null
 *
 * A Sign here box is a checkbox holding the fingerprint of the document it is
 * on - the form isn't sent until each is ticked, and contractPackageClientSign()
 * checks them all again. js/contract_package.js shows the signature in them.
 * Classes and data- attributes only - the client portal allows no inline
 * styles or scripts.
 */

isset($contract_package) || die("Direct file access is not allowed");

$package_rounds = $contract_package['rounds'];
$package_state = contractSignatureState($package_rounds[0]);
$package_waiting = in_array($package_state['key'], ['sent', 'viewed'], true);
$package_count = count($package_rounds);
$package_company = billingCompany();
$package_client = (string) $package_rounds[0]['client_name'];

?>
<link rel="stylesheet" href="<?= staticFileUrl('/css/contract_package.css') ?>">

<div class="row g-3 my-1" data-contract-package>

    <?php // On a phone the signature comes first - it is what each Sign here puts in ?>
    <div class="col-lg-4 order-lg-last d-print-none">
        <div class="card mb-3 itflow-contract-package-panel" data-contract-sign-panel>
            <div class="card-body">
                <div class="itflow-billing-stat-label"><?= $package_count ?> agreements</div>
                <div class="fs-5 fw-semibold mb-1">For <?= escapeHtml($package_client) ?></div>
                <div class="small text-body-secondary mb-2">From <?= escapeHtml($package_company['company_name'] ?? '') ?></div>

                <ul class="itflow-contract-trail mb-3">
                    <?php foreach ($package_rounds as $package_round) {
                        $package_round_id = intval($package_round['contract_signature_id']); ?>
                        <li>
                            <i class="<?= $package_waiting ? 'far fa-fw fa-circle' : 'fas fa-fw fa-check-circle' ?>" data-package-step="<?= $package_round_id ?>"></i>
                            <a class="me-auto" href="#agreement<?= $package_round_id ?>"><?= escapeHtml($package_round['contract_name']) ?></a>
                            <a href="<?= escapeHtml($contract_package['pdf_url']($package_round)) ?>" title="Download <?= escapeHtml($package_round['contract_name']) ?> as a PDF"><i class="fas fa-fw fa-file-pdf"></i></a>
                        </li>
                    <?php } ?>
                </ul>

                <?php if ($package_waiting) { ?>
                    <p class="small mb-3">Put in your name and signature, then read each agreement and sign it where it says <strong>Sign here</strong>. We countersign after, and you get a copy of each signed by both of us.</p>
                    <form action="<?= escapeHtml($contract_package['action']) ?>" method="post" autocomplete="off" id="contractPackageForm" data-contract-sign-form>
                        <?php foreach ($contract_package['fields'] as $package_field => $package_value) { ?>
                            <input type="hidden" name="<?= escapeHtml($package_field) ?>" value="<?= escapeHtml((string) $package_value) ?>">
                        <?php }
                        $signature_pad = $contract_package['signer'] + ['id' => 'package',
                            'agree' => "I have read these $package_count agreements and agree to them for $package_client, and to signing them electronically"];
                        require $_SERVER['DOCUMENT_ROOT'] . '/includes/contract_signature_pad.php'; ?>
                        <button type="submit" name="<?= escapeHtml($contract_package['submit']) ?>" value="1" class="btn btn-success btn-lg w-100 mt-3 d-none d-lg-block"><i class="fas fa-file-signature me-2"></i>Finish</button>
                    </form>
                    <div class="small text-body-secondary mt-2" data-package-progress aria-live="polite"></div>
                <?php } elseif ($package_state['key'] === 'countersign') { ?>
                    <div class="fw-semibold"><i class="fas fa-check text-success me-2"></i>Signed - thank you</div>
                    <div class="small text-body-secondary"><?= escapeHtml($package_rounds[0]['contract_signature_client_name']) ?> signed them <?= escapeHtml(date('M j, Y', strtotime($package_rounds[0]['contract_signature_client_signed_at']))) ?>. We'll countersign them and email you copies signed by both of us.</div>
                <?php } elseif ($package_state['key'] === 'signed') { ?>
                    <div class="fw-semibold"><i class="fas fa-file-signature text-success me-2"></i>Signed by both</div>
                    <div class="small text-body-secondary"><?= escapeHtml($package_state['when']) ?>. Keep the PDFs for your records.</div>
                <?php } else { ?>
                    <div class="fw-semibold"><i class="fas fa-undo text-secondary me-2"></i>This request was withdrawn</div>
                    <div class="small text-body-secondary"><?= $package_rounds[0]['contract_signature_withdrawn_reason'] === 'Replaced by a new request' ? 'A newer version was sent - sign from the latest email.' : 'It can no longer be signed. If you were expecting to sign it, ask us for a new link.' ?></div>
                <?php } ?>
            </div>
        </div>
    </div>

    <div class="col-lg-8 itflow-paper-col">
        <?php foreach ($package_rounds as $package_round) {
            $package_round_id = intval($package_round['contract_signature_id']);
            $contract_paper = [
                'row' => contractRow(intval($package_round['contract_id'])),
                'round' => $package_round,
                'document' => (string) $package_round['contract_signature_document'],
                'image_url' => $contract_package['image_url'] ? function ($side) use ($contract_package, $package_round) {
                    return $contract_package['image_url']($package_round, $side);
                } : null,
                'slot' => $package_waiting ? '<label class="itflow-contract-slot" data-package-slot="' . $package_round_id . '">'
                    . '<input class="form-check-input" type="checkbox" name="sign[' . $package_round_id . ']" value="' . escapeHtml($package_round['contract_signature_document_hash']) . '" form="contractPackageForm" required>'
                    . '<span class="itflow-contract-slot-todo">Sign here</span>'
                    . '<span class="itflow-contract-signature-mark" hidden><span class="itflow-contract-signature-typed"></span><canvas hidden></canvas></span>'
                    . '<span class="small text-body-secondary" data-package-signer hidden></span></label>' : '',
            ]; ?>
            <div class="mb-3 itflow-contract-package-paper" id="agreement<?= $package_round_id ?>">
                <?php require $_SERVER['DOCUMENT_ROOT'] . '/includes/contract_paper.php'; ?>
            </div>
        <?php } ?>
        <?php if ($package_waiting) { ?>
            <button type="submit" form="contractPackageForm" name="<?= escapeHtml($contract_package['submit']) ?>" value="1" class="btn btn-success btn-lg w-100 d-lg-none d-print-none"><i class="fas fa-file-signature me-2"></i>Finish</button>
        <?php } ?>
        <?php if (!empty($package_company['company_email']) || !empty($package_company['phone_display'])) { ?>
            <div class="small text-body-secondary px-1 mt-3 d-print-none">
                Questions about these? Contact <?= escapeHtml($package_company['company_name']) ?>
                <?php if (!empty($package_company['company_email'])) { ?> at <a href="mailto:<?= escapeHtml($package_company['company_email']) ?>"><?= escapeHtml($package_company['company_email']) ?></a><?php } ?>
                <?php if (!empty($package_company['phone_display'])) { ?> or <?= escapeHtml($package_company['phone_display']) ?><?php } ?>.
            </div>
        <?php } ?>
    </div>

</div>

<script src="<?= staticFileUrl('/js/signature_pad.js') ?>"></script>
<?php if ($package_waiting) { ?>
    <script src="<?= staticFileUrl('/js/contract_package.js') ?>"></script>
<?php } ?>
