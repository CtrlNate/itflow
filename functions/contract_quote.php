<?php

/*
 * A statement of work from an accepted quote - Make SOW on the quote opens
 * New Contract for its client, under the client's master agreement, and the
 * quote's services, quantities and prices go in the terms as a table. The
 * table is a copy: changing the quote later changes nothing that was signed.
 *
 * contracts.contract_quote_id says which quote a contract was made from. The
 * column comes from scripts/master_agreements_schema.php; until it is there
 * contractQuotesReady() is false and nothing here shows. See
 * MASTER_AGREEMENTS.md.
 */

/** Where the table goes in the terms - on a line of its own. */
const CONTRACT_QUOTE_PLACEHOLDERS = ['Services' => 'on a line of its own, the table of services, quantities and prices of the quote a contract is made from (Make SOW)'];

/** Whether contracts can be made from quotes - checked once a request. */
function contractQuotesReady() {
    global $mysqli;
    static $ready = null;
    if ($ready === null) {
        $result = mysqli_query($mysqli, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contracts' AND COLUMN_NAME = 'contract_quote_id'");
        $ready = $result && mysqli_num_rows($result) > 0 && contractMastersReady();
    }
    return $ready;
}

/** The contracts made from a quote, the latest first - id, name, status, type and dates, as contractState() reads them. */
function contractQuoteContracts($quote_id) {
    global $mysqli;
    $contracts = [];
    if (!contractQuotesReady() || intval($quote_id) <= 0) {
        return $contracts;
    }
    $sql = mysqli_query($mysqli, "SELECT * FROM contracts WHERE contract_quote_id = " . intval($quote_id) . " ORDER BY contract_id DESC");
    while ($row = mysqli_fetch_assoc($sql)) {
        $contracts[] = $row;
    }
    return $contracts;
}

/*
 * Why a contract can't be made from $quote (a billingRow()) - '' when it can.
 * The client has to have accepted it, and it makes one contract at a time:
 * another only once the last is cancelled, archived or deleted.
 */
function contractQuoteError($quote) {
    if (!contractQuotesReady()) {
        return 'Making a contract from a quote is not set up.';
    }
    if (!$quote) {
        return 'That quote no longer exists.';
    }
    $number = billingNumber('quote', $quote);
    if (!in_array($quote['quote_status'], ['Accepted', 'Invoiced'], true)) {
        return "$number has to be accepted before a contract is made from it.";
    }
    foreach (contractQuoteContracts($quote['quote_id']) as $contract) {
        if ($contract['contract_status'] !== 'Cancelled' && !$contract['contract_archived_at']) {
            return "$number already has a contract - {$contract['contract_name']}.";
        }
    }
    return '';
}

/** The quote a contract was made from, or null - it may have been deleted since. */
function contractQuoteOf(array $contract) {
    return intval($contract['contract_quote_id'] ?? 0) ? billingRow('quote', intval($contract['contract_quote_id'])) : null;
}

/*
 * The client's master agreement, for a new contract to sit under: of its
 * contracts that sit under nothing, the first (Active, then the latest start)
 * that others sit under or whose template is another template's parent - or
 * the only one there is. Its id, or 0 when that doesn't settle it.
 */
function contractQuoteMaster($client_id) {
    global $mysqli;
    $sql = mysqli_query($mysqli, "SELECT c.contract_id,
            (EXISTS (SELECT 1 FROM contracts u WHERE u.contract_parent_id = c.contract_id)
                OR EXISTS (SELECT 1 FROM contract_templates t WHERE t.contract_template_parent_template_id = c.contract_template_id AND c.contract_template_id > 0)) AS is_master
        FROM contracts c
        WHERE c.contract_client_id = " . intval($client_id) . " AND c.contract_parent_id = 0 AND c.contract_type <> 'document'
            AND c.contract_status <> 'Cancelled' AND c.contract_archived_at IS NULL
        ORDER BY is_master DESC, c.contract_status = 'Active' DESC, c.contract_start_date DESC, c.contract_id DESC");
    $rows = mysqli_fetch_all($sql, MYSQLI_ASSOC);
    return $rows && ($rows[0]['is_master'] || count($rows) === 1) ? intval($rows[0]['contract_id']) : 0;
}

/** What New Contract starts with for a quote - contract_form.php's $form_start. */
function contractQuoteStart(array $quote) {
    $scope = trim((string) $quote['quote_scope']);
    $recurring = quoteHasRecurring(quoteGroups($quote));
    return [
        'contract_name' => $scope !== '' ? "SOW - $scope" : '',
        'contract_type' => $recurring ? 'managed' : 'project',
        'contract_auto_renew' => $recurring ? 1 : 0,
        'contract_parent_id' => contractQuoteMaster($quote['quote_client_id']),
        'contract_status' => 'Draft',
        'contract_details' => '<h3>Services</h3><p>[Services]</p>',
    ];
}

/*
 * A quote's lines as a table for a contract's terms - what is billed once,
 * then each month, quarter and year, each part with its discount, taxes and
 * total - and the quote it is from under it.
 */
function contractQuoteTableHtml(array $quote) {
    $money = function ($amount) use ($quote) {
        return escapeHtml(billingMoney($amount, (string) $quote['quote_currency_code']));
    };
    $groups = array_filter(quoteGroups($quote), function ($group) {
        return $group['items'] || $group['discount'] != 0;
    });
    $sum = function ($label, $amount, $bold = false) {
        return '<tr><td colspan="3" class="text-end" align="right">' . ($bold ? "<strong>$label</strong>" : $label) . '</td><td width="20%" class="text-end" align="right">' . ($bold ? "<strong>$amount</strong>" : $amount) . '</td></tr>';
    };
    $html = '<table class="itflow-contract-doc-table" width="100%" cellpadding="5" cellspacing="0"><thead><tr>'
        . '<th width="50%">Service</th><th width="10%" class="text-end" align="right">Qty</th><th width="20%" class="text-end" align="right">Price</th><th width="20%" class="text-end" align="right">Amount</th></tr></thead><tbody>';
    foreach ($groups as $frequency => $group) {
        $when = count($groups) === 1 && $frequency === '' ? '' : ($frequency === '' ? 'up front' : strtolower($group['label']));
        if ($when !== '') {
            $html .= '<tr><td colspan="4"><strong>' . ucfirst($when) . '</strong></td></tr>';
        }
        foreach ($group['items'] as $item) {
            $about = trim((string) $item['item_description']);
            $html .= '<tr><td width="50%">' . escapeHtml($item['item_name']) . ($about !== '' ? '<br><span class="itflow-contract-doc-muted">' . nl2br(escapeHtml($about)) . '</span>' : '') . '</td>'
                . '<td width="10%" class="text-end" align="right">' . billingQuantity($item['item_quantity']) . '</td><td width="20%" class="text-end" align="right">' . $money($item['item_price']) . '</td>'
                . '<td width="20%" class="text-end" align="right">' . $money($item['item_subtotal']) . '</td></tr>';
        }
        if ($group['discount'] != 0 || $group['taxes']) {
            $html .= $sum('Subtotal', $money($group['subtotal']));
        }
        if ($group['discount'] != 0) {
            $html .= $sum('Discount', '-' . $money($group['discount']));
        }
        foreach ($group['taxes'] as $tax => $amount) {
            $html .= $sum(escapeHtml($tax), $money($amount));
        }
        $html .= $sum(trim("Total $when"), $money($group['total']), true);
    }
    return $html . '</tbody></table><p>As accepted in quote ' . escapeHtml(billingNumber('quote', $quote)) . '.</p>';
}

/** Terms with the quote's table where [Services] is on a line of its own - at the end when it is nowhere. */
function contractQuoteFillTerms($html, array $quote) {
    $space = '(?:\s|&nbsp;|\x{00A0})';
    $table = contractQuoteTableHtml($quote);
    $filled = preg_replace_callback('/<(p|div|h[1-6])\b[^>]*>' . $space . '*\[Services\]' . $space . '*<\/\1>/iu', function () use ($table) {
        return $table;
    }, (string) $html, 1, $count);
    return $count ? $filled : $html . '<h3>Services</h3>' . $table;
}
