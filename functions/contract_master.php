<?php

/*
 * Master agreements - a contract can sit under another of the same client's
 * contracts: a statement of work under its master agreement (MSA), an add-on
 * under the statement of work, as deep as it goes, never in a circle. The
 * one directly above is its parent; the one at the top, under nothing, is
 * its master agreement.
 *
 * The columns come from scripts/master_agreements_schema.php, not from
 * ITFlow's own database updates. Until it has run, contractMastersReady() is
 * false and everything here is dormant - pages and documents are as upstream
 * has them. See MASTER_AGREEMENTS.md.
 */

/** Whether scripts/master_agreements_schema.php has run - checked once a request. */
function contractMastersReady() {
    global $mysqli;
    static $ready = null;
    if ($ready === null) {
        $result = mysqli_query($mysqli, "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND (
            (TABLE_NAME = 'contracts' AND COLUMN_NAME IN ('contract_parent_id', 'contract_require_parent_signed', 'contract_show_slas'))
            OR (TABLE_NAME = 'contract_templates' AND COLUMN_NAME IN ('contract_template_parent_template_id', 'contract_template_require_parent_signed', 'contract_template_show_slas')))");
        $ready = $result && intval(mysqli_fetch_row($result)[0] ?? 0) === 6;
    }
    return $ready;
}

/*
 * The contracts $client_id's contract $contract_id can sit under - not
 * archived, not cancelled, not $contract_id nor under it - plus $keep (what
 * it sits under now) whatever that has become. id => row (id, name, template
 * id, status, start date, the name of what it sits under), Active first, then
 * Draft, the latest start first: the order contractMasterFromTemplate() picks in.
 */
function contractMasterChoices($client_id, $contract_id = 0, $keep = 0) {
    global $mysqli;
    $choices = [];
    if (!contractMastersReady() || intval($client_id) <= 0) {
        return $choices;
    }
    $not = implode(',', array_merge([intval($contract_id)], array_keys(contractMasterChildren($contract_id))));
    $sql = mysqli_query($mysqli, "SELECT c.contract_id, c.contract_name, c.contract_template_id, c.contract_status, c.contract_start_date, p.contract_name AS parent_name
        FROM contracts c LEFT JOIN contracts p ON p.contract_id = c.contract_parent_id
        WHERE c.contract_client_id = " . intval($client_id) . " AND c.contract_id NOT IN ($not)
            AND ((c.contract_archived_at IS NULL AND c.contract_status <> 'Cancelled') OR c.contract_id = " . intval($keep) . ")
        ORDER BY c.contract_status = 'Active' DESC, c.contract_status = 'Draft' DESC, c.contract_start_date DESC, c.contract_id DESC");
    while ($row = mysqli_fetch_assoc($sql)) {
        $choices[intval($row['contract_id'])] = $row;
    }
    return $choices;
}

/*
 * The contract one from a template sits under: the client's latest contract
 * from $parent_template_id that isn't cancelled or archived - Active before
 * Draft, then the latest start. Its id, or 0.
 */
function contractMasterFromTemplate($client_id, $parent_template_id) {
    if (intval($parent_template_id) <= 0) {
        return 0;
    }
    foreach (contractMasterChoices($client_id) as $id => $row) {
        if (intval($row['contract_template_id']) === intval($parent_template_id)) {
            return $id;
        }
    }
    return 0;
}

/*
 * Why $client_id's contract $contract_id (0 when new) can't sit under
 * $parent_id - '' when it can. For contractFromInput().
 */
function contractMasterError($parent_id, $client_id, $contract_id = 0) {
    global $mysqli;
    $parent_id = intval($parent_id);
    $contract_id = intval($contract_id);
    if ($parent_id <= 0) {
        return '';
    }
    $parent = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT contract_client_id FROM contracts WHERE contract_id = $parent_id"));
    if (!$parent) {
        return 'Pick a contract for it to sit under from the list.';
    }
    if (intval($parent['contract_client_id']) !== intval($client_id)) {
        return 'A contract sits under one of the same client\'s contracts.';
    }
    if ($parent_id === $contract_id) {
        return 'A contract can\'t sit under itself.';
    }
    if ($contract_id > 0 && isset(contractMasterChildren($contract_id)[$parent_id])) {
        return 'That contract sits under this one, so this one can\'t sit under it.';
    }
    return '';
}

/** How many contracts sit directly under $contract_id. */
function contractMasterChildCount($contract_id) {
    global $mysqli;
    if (!contractMastersReady()) {
        return 0;
    }
    return intval(mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM contracts WHERE contract_parent_id = " . intval($contract_id)))[0] ?? 0);
}

/*
 * Every contract under $contract_id - each followed by the ones under it,
 * 'depth' 0 for those directly under, the latest start first - id => row.
 */
function contractMasterChildren($contract_id, $depth = 0, array $above = []) {
    global $mysqli;
    $rows = [];
    $contract_id = intval($contract_id);
    if (!contractMastersReady() || $contract_id <= 0) {
        return $rows;
    }
    $above[] = $contract_id;
    $sql = mysqli_query($mysqli, "SELECT contracts.*, client_archived_at FROM contracts LEFT JOIN clients ON contract_client_id = client_id
        WHERE contract_parent_id = $contract_id AND contract_id NOT IN (" . implode(',', $above) . ") ORDER BY contract_start_date DESC, contract_id DESC");
    while ($row = mysqli_fetch_assoc($sql)) {
        $id = intval($row['contract_id']);
        $rows[$id] = $row + ['depth' => $depth];
        $rows += contractMasterChildren($id, $depth + 1, $above);
    }
    return $rows;
}

/*
 * What $row sits under, the top first - its master agreement - and the one
 * directly above it last. Rows of id, name, start date and parent id; [] when
 * it sits under nothing.
 */
function contractMasterChain(array $row) {
    global $mysqli;
    $chain = [];
    $parent_id = contractMastersReady() ? intval($row['contract_parent_id'] ?? 0) : 0;
    while ($parent_id > 0 && !isset($chain[$parent_id])) {
        $parent = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT contract_id, contract_name, contract_start_date, contract_parent_id FROM contracts WHERE contract_id = $parent_id"));
        if (!$parent) {
            break;
        }
        $chain[$parent_id] = $parent;
        $parent_id = intval($parent['contract_parent_id']);
    }
    return array_reverse(array_values($chain));
}

/*
 * Cancel the active contracts under $row with it - the same last day, but not
 * before one starts nor after it ends anyway - as cancel_contract does each.
 * How many. $by is a name, raw.
 */
function contractMasterCancelChildren(array $row, $last_day, $reason, $by) {
    $cancelled = 0;
    foreach (contractMasterChildren($row['contract_id']) as $id => $child) {
        if ($child['contract_status'] !== 'Active') {
            continue;
        }
        $child_last = max((string) $child['contract_start_date'], min($child['contract_end_date'] ?: $last_day, $last_day));
        contractCancel($child, $child_last, $reason);
        contractRecurringFollow($id, $by);
        $withdrawn = contractSignatureWithdrawStale(0, $id);
        logAudit("Contract", "Edit", escapeSql("$by cancelled contract {$child['contract_name']} with {$row['contract_name']}, which it is under, last day $child_last" . ($reason !== '' ? " - $reason" : '')
            . ($withdrawn ? ' - its signing request was withdrawn' : '')), intval($child['contract_client_id']), $id);
        $cancelled++;
    }
    return $cancelled;
}

/* Before $contract_id is deleted: what sits under it sits under nothing, as deleting a template does for contract_template_id. How many. */
function contractMasterRelease($contract_id) {
    global $mysqli;
    if (!contractMastersReady()) {
        return 0;
    }
    // What it was sent to sign with goes no further without it (functions/contract_package.php)
    $pending = contractSignaturePendingFor($contract_id);
    if ($pending && !empty($pending['contract_signature_package'])) {
        contractSignatureWithdraw($pending, 'An agreement it was sent with was deleted');
    }
    mysqli_query($mysqli, "UPDATE contracts SET contract_parent_id = 0 WHERE contract_parent_id = " . intval($contract_id));
    return max(0, mysqli_affected_rows($mysqli));
}

/* A contract to sit under as its pick lists describe it - "Active · from Dec 1, 2026 · under Master Services Agreement". */
function contractMasterDescription(array $row) {
    return implode(' · ', array_filter([(string) $row['contract_status'], !empty($row['contract_start_date']) ? 'from ' . date('M j, Y', strtotime($row['contract_start_date'])) : '',
        !empty($row['parent_name']) ? "under {$row['parent_name']}" : '']));
}

/*
 * The placeholders a contract under another can use - what each becomes.
 * Master is the top of what it sits under, Parent the one directly above - the
 * same one, for a statement of work directly under its master agreement.
 * Listed under the terms editor beside CONTRACT_PLACEHOLDERS once master
 * agreements are set up (includes/contract_placeholders.php).
 */
const CONTRACT_MASTER_PLACEHOLDERS = [
    'Master Contract' => "the master agreement's name - the one at the top",
    'Master Date' => 'the day the master agreement was signed by both - left as written until it is',
    'Master Start Date' => 'the day the master agreement starts',
    'Parent Contract' => 'the name of the contract directly above it',
    'Parent Date' => 'the day the contract directly above it was signed by both - left as written until it is',
    'Parent Start Date' => 'the day the contract directly above it starts',
];

/*
 * When the latest round of $contract_id signed by both was signed by both -
 * 'Y-m-d H:i:s', the later of the two signatures - or '' while none is.
 */
function contractMasterSignedAt($contract_id) {
    $round = contractSignaturesReady() ? contractSignatureSigned(contractSignatureRounds($contract_id)) : null;
    return $round ? (string) max($round['contract_signature_client_signed_at'], $round['contract_signature_agent_signed_at']) : '';
}

/*
 * What CONTRACT_MASTER_PLACEHOLDERS become for $row - lowercase name => value,
 * for contractPlaceholderValues(). Empty when it sits under nothing (nothing
 * is filled in), and [] until master agreements are set up.
 */
function contractMasterPlaceholderValues(array $row) {
    if (!contractMastersReady()) {
        return [];
    }
    $chain = contractMasterChain($row);
    // As [Start Date] has its days
    $day = function ($date) {
        return $date ? date('M j, Y', strtotime($date)) : '';
    };
    $values = [];
    foreach (['master' => $chain[0] ?? null, 'parent' => $chain ? end($chain) : null] as $which => $above) {
        $values += [
            "$which contract" => (string) ($above['contract_name'] ?? ''),
            // One sent to sign together with it has no date yet (functions/contract_package.php)
            "$which date" => $above && in_array(intval($above['contract_id']), $row['contract_package_ids'] ?? [], true) ? CONTRACT_PACKAGE_DATE
                : $day($above ? contractMasterSignedAt($above['contract_id']) : ''),
            "$which start date" => $day($above['contract_start_date'] ?? ''),
        ];
    }
    return $values;
}

/*
 * Why $row can't be sent to sign yet - the contract directly above it isn't
 * signed by both, and it is set to wait for that
 * (contract_require_parent_signed) - or '' when it can. Raw text. Send to
 * Sign, its handler and the API check it.
 */
function contractMasterHold(array $row) {
    if (!contractMastersReady() || !intval($row['contract_require_parent_signed'] ?? 0)) {
        return '';
    }
    $chain = contractMasterChain($row);
    $parent = $chain ? end($chain) : null;
    if (!$parent || contractMasterSignedAt($parent['contract_id']) !== '') {
        return '';
    }
    return "It waits for {$parent['contract_name']}, which it sits under, to be signed by both.";
}

/*
 * The kinds of contract to pick from - CONTRACT_TYPES, with Document once
 * master agreements are set up. A Document is something to sign with no
 * rates, hours or SLAs - a risk the client accepts, rules of engagement. It
 * is never the contract a ticket's rate or SLA, or an invoice's net terms,
 * come from (contractTermsContracts()), and its document is its words alone.
 */
function contractTypes() {
    return contractMastersReady() ? CONTRACT_TYPES : array_diff_key(CONTRACT_TYPES, ['document' => true]);
}

/* A Document's fields from contractFromInput() - whatever was sent for rates, net terms, hours and SLAs left out. */
function contractDocumentFields(array $f) {
    return array_merge($f, ['rate_standard' => null, 'rate_after_hours' => null, 'net_terms' => null, 'support_hours' => '', 'monthly_hours' => 0.0, 'unlimited_hours' => 0,
        'hours_alert' => 0.0, 'sla' => array_fill_keys(CONTRACT_SLA_PRIORITIES, 0)]);
}

/* Why contract $contract_id can't be a Document - '' when it can, as a new one (0) always can. */
function contractDocumentError($contract_id) {
    global $mysqli;
    $row = contractRow($contract_id);
    if (!$row || $row['contract_type'] === 'document') {
        return '';
    }
    if (contractHoursReady() && contractBlocks($contract_id)) {
        return 'It has prepaid hours, so it can\'t be a Document.';
    }
    if (contractBillingReady() && contractRecurringRow($row)) {
        return 'A recurring invoice bills it, so it can\'t be a Document - unlink that first.';
    }
    return '';
}
