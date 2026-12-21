<?php

/*
 * Signing packages - a contract sent to sign together with agreements under
 * it: an MSA, its statement of work and its add-ons, read and signed from one
 * link. Each keeps a round of signing of its own (contract_signatures), with
 * its own document and fingerprint, so one can be replaced later without the
 * others. The rounds sent together share contract_signature_package.
 *
 * All or nothing: they are signed together, countersigned together, and when
 * one is withdrawn - its contract changed, cancelled or deleted - so are the
 * rest. The page the client signs on is includes/contract_package.php.
 *
 * The column comes from scripts/master_agreements_schema.php. Until it is
 * there contractPackagesReady() is false, nothing is offered to go together,
 * and a round is a package of one. See MASTER_AGREEMENTS.md.
 */

/** What a date placeholder says of a contract in the same package - it is signed when this one is, so there is no date yet. */
const CONTRACT_PACKAGE_DATE = 'the day it is signed by both';

/** Whether contracts can be sent to sign together - checked once a request. */
function contractPackagesReady() {
    global $mysqli;
    static $ready = null;
    if ($ready === null) {
        $ready = contractMastersReady() && contractSignaturesReady()
            && mysqli_num_rows(mysqli_query($mysqli, "SHOW COLUMNS FROM contract_signatures LIKE 'contract_signature_package'")) === 1;
    }
    return $ready;
}

/** The rounds sent together with $round, itself too, in the order they were sent - just $round when it was sent alone. */
function contractPackageRounds(array $round) {
    global $mysqli;
    if (empty($round['contract_signature_package'])) {
        return [$round];
    }
    $rounds = [];
    $sql = mysqli_query($mysqli, contractSignatureSelectSql() . " WHERE contract_signature_package = '" . escapeSql($round['contract_signature_package']) . "' ORDER BY contract_signature_id ASC");
    while ($row = mysqli_fetch_assoc($sql)) {
        $rounds[] = $row;
    }
    return $rounds;
}

/** What to call what $round was sent with - "Master Services Agreement and 2 more", or its contract's name when alone. Raw. */
function contractPackageName(array $round) {
    $rounds = contractPackageRounds($round);
    return $rounds[0]['contract_name'] . (count($rounds) > 1 ? ' and ' . (count($rounds) - 1) . ' more' : '');
}

/** The names of the agreements sent together with $round, or '' when alone. Raw. */
function contractPackageNames(array $round) {
    $rounds = contractPackageRounds($round);
    return count($rounds) > 1 ? implode(', ', array_column($rounds, 'contract_name')) : '';
}

/*
 * $row as it was when $round was sent - with contract_package_ids, the
 * contracts sent together. Its document reads differently then: the date of
 * one of them is CONTRACT_PACKAGE_DATE, and what it leaves empty comes from
 * the ones above it (contractPackageTermsContracts()).
 */
function contractPackageRow(array $row, array $round) {
    return empty($round['contract_signature_package']) ? $row : ['contract_package_ids' => array_map('intval', array_column(contractPackageRounds($round), 'contract_id'))] + $row;
}

/*
 * The contracts $row takes what it leaves empty from, for contractUsualTerms():
 * $others (the client's, contractTermsContracts()) as they are - or, in a
 * package, the ones above it that are in the package first, the closest first,
 * in force or not, as they will be in force when it is; and none of the others
 * in the package, so the document stays the same once they are active.
 */
function contractPackageTermsContracts(array $row, array $others) {
    $ids = $row['contract_package_ids'] ?? [];
    if (!$ids) {
        return $others;
    }
    $above = [];
    foreach (array_reverse(contractMasterChain($row)) as $parent) {
        if (in_array(intval($parent['contract_id']), $ids, true)) {
            $above[] = ['in_package' => true] + contractRow($parent['contract_id']);
        }
    }
    return array_merge($above, array_filter($others, function ($other) use ($ids) {
        return !in_array(intval($other['contract_id']), $ids, true);
    }));
}

/*
 * The agreements under $row that can be sent with it - drafts and active
 * ones - id => row, as contractMasterChildren() has them, each with 'signed'
 * (it has a copy signed by both), 'out' (a request for it is waiting) and
 * 'pick' (it starts ticked: neither, and what it is under is picked or signed).
 */
function contractPackageChoices(array $row) {
    $choices = [];
    if (!contractPackagesReady()) {
        return $choices;
    }
    $top = intval($row['contract_id']);
    foreach (contractMasterChildren($top) as $id => $child) {
        if (!in_array($child['contract_status'], ['Draft', 'Active'], true) || $child['contract_archived_at']) {
            continue;
        }
        $rounds = contractSignatureRounds($id);
        $child['signed'] = contractSignatureSigned($rounds) !== null;
        $child['out'] = $rounds && contractSignaturePending($rounds[0]);
        $parent = intval($child['contract_parent_id']);
        $child['pick'] = !$child['signed'] && !$child['out'] && ($parent === $top || !empty($choices[$parent]['pick']) || !empty($choices[$parent]['signed']));
        $choices[$id] = $child;
    }
    return $choices;
}

/*
 * The rows of $row and the $ids under it to send together, the top first -
 * [rows, error]. One that waits for what it sits under is fine when that goes
 * with it.
 */
function contractPackagePick(array $row, array $ids) {
    $choices = contractPackageChoices($row);
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (array_diff($ids, array_keys($choices))) {
        return [[], 'One of the agreements picked can\'t be sent with it any more - open Send to Sign again.'];
    }
    $rows = [$row];
    $all = array_merge([intval($row['contract_id'])], $ids);
    foreach (array_keys($choices) as $id) {
        if (!in_array($id, $ids, true)) {
            continue;
        }
        $child = contractRow($id);
        $held = in_array(intval($child['contract_parent_id']), $all, true) ? '' : contractMasterHold($child);
        if ($held !== '') {
            return [[], "{$child['contract_name']} can't go with it. $held"];
        }
        $rows[] = $child;
    }
    return [$rows, ''];
}

/*
 * Send contracts to sign together - $rows from contractPackagePick() - with
 * one email. [the first's round id, whether the email was queued], as
 * contractSignatureSend() has it, which sends one alone.
 */
function contractPackageSend(array $rows, $to_name, $to_email, $contact_id, $note, $user_id) {
    global $mysqli;
    if (count($rows) < 2) {
        return contractSignatureSend($rows[0], $to_name, $to_email, $contact_id, $note, $user_id);
    }
    $package = bin2hex(random_bytes(16));
    $ids = array_map('intval', array_column($rows, 'contract_id'));
    $first = 0;
    mysqli_begin_transaction($mysqli);
    foreach ($rows as $row) {
        [$round_id] = contractSignatureSend(['contract_package_ids' => $ids] + $row, $to_name, $to_email, $contact_id, $note, $user_id, $package);
        $first = $first ?: $round_id;
    }
    mysqli_commit($mysqli);
    return [$first, contractSignatureRequestEmail(contractSignatureRow($first), $note)];
}

/*
 * The client signs a package - every round in it, or none. $f, $via and
 * $contact_id as for contractSignatureClientSign(); $signed is round id =>
 * the fingerprint of the document as it was read, from the page's Sign here
 * boxes. '' once signed, else why not.
 */
function contractPackageClientSign(array $round, array $f, array $signed, $via, $contact_id = 0) {
    global $mysqli;
    $rounds = contractPackageRounds($round);
    foreach ($rounds as $one) {
        $hash = $signed[intval($one['contract_signature_id'])] ?? '';
        if (!is_string($hash) || $hash === '') {
            return "Sign each agreement where it is marked - {$one['contract_name']} isn't signed yet.";
        }
        if (!hash_equals((string) $one['contract_signature_document_hash'], $hash)) {
            return 'An agreement changed while you had it open - read it again before signing.';
        }
    }
    mysqli_begin_transaction($mysqli);
    foreach ($rounds as $i => $one) {
        // Told and emailed once, with the last
        if (!contractSignatureClientSign($one, $f, $via, $contact_id, $i === count($rounds) - 1)) {
            mysqli_rollback($mysqli);
            return 'It couldn\'t be signed - it may have just been withdrawn.';
        }
    }
    mysqli_commit($mysqli);
    return '';
}

/*
 * An agent countersigns a package - every round in it, or none - and the
 * client gets one email with each PDF. A round sent alone is a package of
 * one. The rounds countersigned, as they were before, or [].
 */
function contractPackageAgentSign(array $round, array $f, $user_id) {
    global $mysqli;
    $rounds = contractPackageRounds($round);
    mysqli_begin_transaction($mysqli);
    foreach ($rounds as $one) {
        if (!contractSignatureAgentSign($one, $f, $user_id, false)) {
            mysqli_rollback($mysqli);
            return [];
        }
    }
    mysqli_commit($mysqli);
    contractSignatureSignedEmail(contractSignatureRow($rounds[0]['contract_signature_id']));
    return $rounds;
}

/*
 * Withdraw what is left of a package once one of it was withdrawn, for the
 * same reason. Run whenever a round is withdrawn (contractSignatureWithdraw(),
 * contractSignatureWithdrawStale()).
 */
function contractPackageWithdrawRest() {
    global $mysqli;
    if (!contractPackagesReady()) {
        return;
    }
    mysqli_query($mysqli, "UPDATE contract_signatures rest
        JOIN contract_signatures gone ON gone.contract_signature_package = rest.contract_signature_package AND gone.contract_signature_withdrawn_at IS NOT NULL
        SET rest.contract_signature_withdrawn_at = gone.contract_signature_withdrawn_at, rest.contract_signature_withdrawn_reason = gone.contract_signature_withdrawn_reason
        WHERE rest.contract_signature_package <> '' AND rest.contract_signature_withdrawn_at IS NULL AND rest.contract_signature_agent_signed_at IS NULL");
}

/** Every round of a package was opened when one was - they are on one page. */
function contractPackageViewed(array $round) {
    global $mysqli;
    if (!empty($round['contract_signature_package'])) {
        mysqli_query($mysqli, "UPDATE contract_signatures SET contract_signature_viewed_at = NOW()
            WHERE contract_signature_package = '" . escapeSql($round['contract_signature_package']) . "' AND contract_signature_viewed_at IS NULL");
    }
}
