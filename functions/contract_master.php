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

