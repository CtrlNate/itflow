# Master agreements

This branch (`feature/master-agreements`) gives ITFlow contracts a parent. A client signs one Master Services Agreement (MSA), and each Statement of Work (SOW) sits under it. Upstream takes no PRs, so the branch is carried on a fork and rebased onto every upstream release. It was written against 26.12.13, database 4.8.7, and last rebased onto 26.12.14, database 4.9.1.

## What it adds

- **Parent link.** A contract can sit under another contract of the same client, its master agreement. There is one level only: a master agreement sits under nothing, and a contract under one has nothing under it. The contract form has an "Under master agreement" select. The contract page shows "Under ‹MSA›" and, on the MSA, an "Agreements under it" card. The contracts list marks contracts that have a parent.
- **Template parent.** A template can name another template its contracts sit under ("Contracts from it sit under"). When a contract is made from it, it sits under the client's latest contract from that template, Active before Draft and then the latest start date. This works through New Contract (picking the template preselects the MSA), New Client and client onboarding.
- **Placeholders.** `[Master Contract]`, `[Master Date]` and `[Master Start Date]`. `[Master Date]` is the day the MSA was signed by both sides. Until then it stays as written, so Send to Sign lists it as unfilled.
- **Hold.** "Sent to sign once that is signed" holds a contract until its MSA has a round signed by both sides. Send to Sign says why and disables Send, the send handler and `api/v1/contracts/send.php` refuse, and onboarding starts the contract as a draft without sending it.
- **Response times switch.** "Show response times on the document", on the Cover tab of contracts and templates. When it is off, the document leaves out its Response times section. Tickets still get the contract's SLAs, and `[SLA]` in the terms is still filled in.
- **API.** The contracts API reads, creates and updates `contract_parent_id`, `contract_require_parent_signed` and `contract_show_slas`, through the same checks as the form.
- **Delete and cancel.** Deleting a master agreement leaves the contracts under it in place, with no parent, and the delete confirmation says so. Upstream still refuses to delete a contract signed by both. Cancelling, ending or archiving a master agreement leaves the contracts under it as they are, and its Cancel window lists the ones that stay active.

## Setting it up

The columns come from a script of its own, not from ITFlow's database updates. That keeps `admin/database_updates/` and `db.sql` exactly as upstream has them, so upstream's next update number is still free for upstream.

```sh
cd scripts
sudo -u <the owner of the ITFlow files> php master_agreements_schema.php
```

The script adds each column only when `information_schema` shows it missing, so you can run it again at any time. `scripts/master_agreements_schema.sql` has the same columns as plain SQL.

Until the script has run, `contractMastersReady()` is false and the feature is dormant: pages, documents and the API behave as upstream does.

## Guarantees

- **Signed documents still verify.** New columns default to upstream's output: `contract_show_slas` is 1, and a contract with no parent fills no master placeholders. Every existing contract renders byte-identical, so its signed SHA-256 still matches in `contractDocumentIs()`.
- **`[Master Date]` is part of a SOW's signed document.** If the MSA is later signed again, the SOW's date changes and its signed copy shows as outdated. Upstream treats any edit that changes a document the same way.

## Rebasing

Most of the work is in new files, which never conflict:

- `functions/contract_master.php`
- `scripts/master_agreements_schema.php`, `scripts/master_agreements_schema.sql`
- `MASTER_AGREEMENTS.md`

The hooks into upstream files are small. Watch these most closely, because upstream changes them often:

| File | What the branch touches |
| --- | --- |
| `functions/contract.php` | `contractFromInput()` (fields and checks), `contractTermsSetSql()`, `contractSetSql()`, `contractFromTemplateAdd()`, `contractUpdate()` (audit), `contractDeleteWarning()` |
| `functions/contract_signature.php` | `contractPlaceholderValues()` (merges the master values), and the Response times section in `contractDocumentHtml()` |
| `agent/modals/contract/contract_form.php` | Template data, the parent select and hold switch, and the response-times switch |
| `admin/modals/contract_template/contract_template_form.php` | The parent template select, the hold switch and the response-times switch |
| `js/contract_form.js` | `pickParent()`, `loadMasters()`, and the two switches in the template fill list |
| `agent/contract.php` | The "Under" link in the header and the "Agreements under it" card |
| `agent/post/contract.php` | Hold check in `send_contract_signature`, release on `delete_contract` |
| `agent/post/client_onboarding.php` | Hold check before the agreement step sends |
| `agent/contracts.php`, `agent/modals/contract/contract_send.php`, `agent/modals/contract/contract_cancel.php` | The list icon, the hold alert, and the children that stay active |
| `admin/post/contract_template.php` | Copy columns, and the parent template cleared when a template is deleted |
| `agent/ajax.php` | `get_contract_masters`, for New Contract opened without a client |
| `api/v1/contracts/` | `contract_map.php`, `update.php` (`contract_id` for the checks), `send.php` (hold), `delete.php` (release), `create.php` (docs) |
| `functions.php`, `includes/contract_placeholders.php` | One line each |

After a rebase, check that the signed-document guarantee still holds: sign a contract on plain upstream, apply the branch and the script, and confirm the contract's signed copy still verifies.
