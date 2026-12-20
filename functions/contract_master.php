<?php

/*
 * Master agreements - a contract can sit under another of the same client's
 * contracts, its master agreement (an MSA, with each statement of work under
 * it). One level only: a master agreement sits under nothing, and a contract
 * under one has nothing under it.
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
 * archived, not cancelled, under nothing themselves, and not $contract_id -
 * plus $keep (its master agreement now) whatever it has become. id => row
 * (id, name, template id, status, start date), Active first, then Draft, the
 * latest start first: the order contractMasterFromTemplate() picks in.
 */
function contractMasterChoices($client_id, $contract_id = 0, $keep = 0) {
    global $mysqli;
    $choices = [];
    if (!contractMastersReady() || intval($client_id) <= 0) {
        return $choices;
    }
    $sql = mysqli_query($mysqli, "SELECT contract_id, contract_name, contract_template_id, contract_status, contract_start_date FROM contracts
        WHERE contract_client_id = " . intval($client_id) . " AND contract_id <> " . intval($contract_id) . "
            AND ((contract_archived_at IS NULL AND contract_status <> 'Cancelled' AND contract_parent_id = 0) OR contract_id = " . intval($keep) . ")
        ORDER BY contract_status = 'Active' DESC, contract_status = 'Draft' DESC, contract_start_date DESC, contract_id DESC");
    while ($row = mysqli_fetch_assoc($sql)) {
        $choices[intval($row['contract_id'])] = $row;
    }
    return $choices;
}

/*
 * The master agreement a contract from a template sits under: the client's
 * latest contract from $parent_template_id that isn't cancelled or archived -
 * Active before Draft, then the latest start. Its id, or 0.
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
 * Why $parent_id can't be the master agreement of $client_id's contract
 * $contract_id (0 when new) - '' when it can. For contractFromInput().
 */
function contractMasterError($parent_id, $client_id, $contract_id = 0) {
    global $mysqli;
    $parent_id = intval($parent_id);
    $contract_id = intval($contract_id);
    if ($parent_id <= 0) {
        return '';
    }
    $parent = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT contract_client_id, contract_parent_id FROM contracts WHERE contract_id = $parent_id"));
    if (!$parent) {
        return 'Pick a master agreement from the list.';
    }
    if (intval($parent['contract_client_id']) !== intval($client_id)) {
        return 'A master agreement is one of the same client\'s contracts.';
    }
    if ($parent_id === $contract_id) {
        return 'A contract can\'t sit under itself.';
    }
    if (intval($parent['contract_parent_id']) > 0) {
        return 'That contract sits under a master agreement itself - pick that one.';
    }
    if ($contract_id > 0 && contractMasterChildCount($contract_id)) {
        return 'It has agreements under it, so it can\'t sit under another.';
    }
    return '';
}

/** How many contracts sit under $contract_id. */
function contractMasterChildCount($contract_id) {
    global $mysqli;
    if (!contractMastersReady()) {
        return 0;
    }
    return intval(mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM contracts WHERE contract_parent_id = " . intval($contract_id)))[0] ?? 0);
}

/* The contracts under $contract_id, the latest start first - each with its latest signing round's state ('signing', or null). */
function contractMasterChildren($contract_id) {
    global $mysqli;
    $rows = [];
    if (!contractMastersReady()) {
        return $rows;
    }
    $sql = mysqli_query($mysqli, "SELECT contracts.*, client_archived_at FROM contracts LEFT JOIN clients ON contract_client_id = client_id
        WHERE contract_parent_id = " . intval($contract_id) . " ORDER BY contract_start_date DESC, contract_id DESC");
    while ($row = mysqli_fetch_assoc($sql)) {
        $rounds = contractSignatureRounds(intval($row['contract_id']));
        $row['signing'] = $rounds ? contractSignatureState($rounds[0]) : null;
        $rows[] = $row;
    }
    return $rows;
}

/* The master agreement $row sits under - id and name - or null. */
function contractMasterOf(array $row) {
    global $mysqli;
    $parent_id = intval($row['contract_parent_id'] ?? 0);
    if (!contractMastersReady() || $parent_id <= 0) {
        return null;
    }
    return mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT contract_id, contract_name, contract_status, contract_client_id FROM contracts WHERE contract_id = $parent_id")) ?: null;
}

/* Before $contract_id is deleted: what sits under it sits under nothing, as deleting a template does for contract_template_id. How many. */
function contractMasterRelease($contract_id) {
    global $mysqli;
    if (!contractMastersReady()) {
        return 0;
    }
    mysqli_query($mysqli, "UPDATE contracts SET contract_parent_id = 0 WHERE contract_parent_id = " . intval($contract_id));
    return max(0, mysqli_affected_rows($mysqli));
}

/* A master agreement as its pick lists describe it - "Active · from Dec 1, 2026". */
function contractMasterDescription(array $row) {
    return implode(' · ', array_filter([(string) $row['contract_status'], !empty($row['contract_start_date']) ? 'from ' . date('M j, Y', strtotime($row['contract_start_date'])) : '']));
}

/*
 * The placeholders a contract under a master agreement can use - what each
 * becomes. Listed under the terms editor beside CONTRACT_PLACEHOLDERS once
 * master agreements are set up (includes/contract_placeholders.php).
 */
const CONTRACT_MASTER_PLACEHOLDERS = [
    'Master Contract' => "the master agreement's name",
    'Master Date' => 'the day the master agreement was signed by both - left as written until it is',
    'Master Start Date' => 'the day the master agreement starts',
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
 * for contractPlaceholderValues(). Empty with no master agreement (nothing is
 * filled in), and [] until master agreements are set up.
 */
function contractMasterPlaceholderValues(array $row) {
    if (!contractMastersReady()) {
        return [];
    }
    $master = contractMasterOf($row);
    $master_start = $master ? (string) getFieldById('contracts', $master['contract_id'], 'contract_start_date') : '';
    $signed = $master ? contractMasterSignedAt($master['contract_id']) : '';
    // As [Start Date] has its days
    return [
        'master contract' => $master ? (string) $master['contract_name'] : '',
        'master date' => $signed !== '' ? date('M j, Y', strtotime($signed)) : '',
        'master start date' => $master_start !== '' ? date('M j, Y', strtotime($master_start)) : '',
    ];
}

/*
 * Why $row can't be sent to sign yet - its master agreement isn't signed by
 * both, and it is set to wait for that (contract_require_parent_signed) - or
 * '' when it can. Raw text. Send to Sign, its handler and the API check it.
 */
function contractMasterHold(array $row) {
    if (!contractMastersReady() || !intval($row['contract_require_parent_signed'] ?? 0)) {
        return '';
    }
    $master = contractMasterOf($row);
    if (!$master || contractMasterSignedAt($master['contract_id']) !== '') {
        return '';
    }
    return "It waits for its master agreement, {$master['contract_name']}, to be signed by both.";
}
