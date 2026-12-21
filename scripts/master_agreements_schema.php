#!/usr/bin/env php
<?php

/*
 * Master agreements (MASTER_AGREEMENTS.md) - adds the columns a contract needs
 * to sit under a master agreement and to say which quote it was made from, that
 * a template needs to say which master, and that a round of signing needs to go
 * with others.
 * Each is added only where information_schema shows it missing, so running it
 * again changes nothing. Kept out of admin/database_updates/: ITFlow's own
 * update numbers stay upstream's. The same columns as plain SQL are in
 * master_agreements_schema.sql.
 *
 *   php master_agreements_schema.php
 */

chdir(__DIR__);

if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.\n");
}

$fileOwner = fileowner(__FILE__);
$currentUser = posix_geteuid();
if ($currentUser !== $fileOwner) {
    $ownerInfo = posix_getpwuid($fileOwner);
    $ownerName = $ownerInfo['name'] ?? 'unknown';
    fwrite(STDERR, "Error: This script must be run by the file owner ($ownerName) to proceed.\nYou could try sudo -u $ownerName php master_agreements_schema.php\n");
    exit(1);
}

require_once "../config.php";
require_once "../functions.php";

// table => column => definition
$columns = [
    'contracts' => [
        'contract_parent_id' => 'int(11) NOT NULL DEFAULT 0',
        'contract_require_parent_signed' => 'tinyint(1) NOT NULL DEFAULT 0',
        'contract_show_slas' => 'tinyint(1) NOT NULL DEFAULT 1',
        // The quote it was made from (functions/contract_quote.php)
        'contract_quote_id' => 'int(11) NOT NULL DEFAULT 0, ADD INDEX `contract_quote_id` (`contract_quote_id`)',
    ],
    'contract_templates' => [
        'contract_template_parent_template_id' => 'int(11) NOT NULL DEFAULT 0',
        'contract_template_require_parent_signed' => 'tinyint(1) NOT NULL DEFAULT 0',
        'contract_template_show_slas' => 'tinyint(1) NOT NULL DEFAULT 1',
    ],
    // Contracts sent to sign together share it (functions/contract_package.php)
    'contract_signatures' => [
        'contract_signature_package' => "varchar(32) NOT NULL DEFAULT '', ADD INDEX `contract_signature_package` (`contract_signature_package`)",
    ],
];

$added = 0;
foreach ($columns as $table => $definitions) {
    foreach ($definitions as $column => $definition) {
        $exists = mysqli_num_rows(mysqli_query($mysqli, "SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND COLUMN_NAME = '$column'"));
        if ($exists) {
            echo "$table.$column is there\n";
            continue;
        }
        if (!mysqli_query($mysqli, "ALTER TABLE `$table` ADD COLUMN `$column` $definition")) {
            fwrite(STDERR, "Error adding $table.$column: " . mysqli_error($mysqli) . "\n");
            exit(1);
        }
        echo "$table.$column added\n";
        $added++;
    }
}

echo $added ? "Master agreements are ready - $added column" . ($added === 1 ? '' : 's') . " added.\n" : "Master agreements were ready - nothing changed.\n";
