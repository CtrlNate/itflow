-- Master agreements (MASTER_AGREEMENTS.md) - the columns scripts/master_agreements_schema.php adds,
-- as plain SQL. Kept out of admin/database_updates/ and db.sql, so ITFlow's own updates stay upstream's.
-- Run once; the PHP script is the one to rerun, as it adds only what is missing.

ALTER TABLE `contracts`
  ADD COLUMN `contract_parent_id` int(11) NOT NULL DEFAULT 0,
  ADD COLUMN `contract_require_parent_signed` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `contract_show_slas` tinyint(1) NOT NULL DEFAULT 1,
  ADD COLUMN `contract_quote_id` int(11) NOT NULL DEFAULT 0,
  ADD INDEX `contract_quote_id` (`contract_quote_id`);

ALTER TABLE `contract_templates`
  ADD COLUMN `contract_template_parent_template_id` int(11) NOT NULL DEFAULT 0,
  ADD COLUMN `contract_template_require_parent_signed` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `contract_template_show_slas` tinyint(1) NOT NULL DEFAULT 1;

ALTER TABLE `contract_signatures`
  ADD COLUMN `contract_signature_package` varchar(32) NOT NULL DEFAULT '',
  ADD INDEX `contract_signature_package` (`contract_signature_package`);
