# Master agreements

This branch (`feature/master-agreements`) gives ITFlow contracts a parent. A client signs one Master Services Agreement (MSA), each Statement of Work (SOW) sits under it, and add-ons sit under a SOW. Upstream takes no PRs, so the branch is carried on a fork and rebased onto every upstream release. It was written against 26.12.13, database 4.8.7, and last rebased onto 26.12.14, database 4.9.1.

## What it adds

- **Parent link.** A contract can sit under any other contract of the same client, as deep as it goes (MSA > SOW > add-on), but never in a circle. The contract form has a "Sits under" select. The contract page shows the whole path above it ("Under MSA › SOW") and, in an "Agreements under it" card, the whole tree below it. The contracts list marks contracts that have a parent.
- **Document type.** A contract type for something to sign that has no rates, hours or SLAs, such as a risk the client accepts or rules of engagement. The form drops the Cover tab, and the signed document is only its words. It is never the contract a ticket's rate, SLA or hours come from, or an invoice's net terms, even when it is the latest to start.
- **Template parent.** A template can name another template its contracts sit under ("Contracts from it sit under"). When a contract is made from it, it sits under the client's latest contract from that template, Active before Draft and then the latest start date. This works through New Contract (picking the template preselects the MSA), New Client and client onboarding.
- **Placeholders.** `[Master Contract]`, `[Master Date]` and `[Master Start Date]` come from the top of the path. `[Parent Contract]`, `[Parent Date]` and `[Parent Start Date]` come from the contract directly above. For a SOW directly under its MSA they are the same. The dates are the day that contract was signed by both sides. Until then they stay as written, so Send to Sign lists them as unfilled.
- **Hold.** "Sent to sign once that is signed" holds a contract until the one directly above it has a round signed by both sides. Send to Sign says why and disables Send, the send handler and `api/v1/contracts/send.php` refuse, and onboarding starts the contract as a draft without sending it.
- **Signing package.** Send to Sign lists the draft and active agreements under a contract, to go with it. The client gets one email and one link, reads every agreement on one page, gives a name and signature once, and ticks Sign here on each. It works from the link and in the client portal. You countersign them together, and the client gets one email with a PDF of each.
  - Each agreement keeps its own round, document and fingerprint, so a SOW can be replaced later without the MSA.
  - It is all or nothing. When one is withdrawn, changed, cancelled or deleted while they are out, the rest are withdrawn too.
  - A hold is met when the contract above goes in the same package.
  - `[Master Date]` and `[Parent Date]` read "the day it is signed by both" for a contract in the same package, because there is no date yet.
  - Rates, net terms and SLAs a contract leaves empty come from the ones above it in the package, even while those are drafts.
  - The API's `send.php` sends one contract at a time.
- **SOW from a quote.** An accepted (or already invoiced) quote has a Make SOW button. It opens New Contract for the quote's client as a draft, under the client's MSA, named after the quote. Any template can be picked.
  - The quote's services, quantities, prices, discount, taxes and totals go in the terms as a table, split into up front, each month, each quarter and each year. The table goes where the terms say `[Services]` on a line of its own, or at the end when they don't.
  - The table is a copy. Changing the quote later changes nothing in the contract or its signed document.
  - The quote's status stays as it is, so Start Billing and Make Invoice still work, before or after.
  - The quote page links to the contract and the contract page links back. A quote makes one contract at a time: the button comes back when that one is cancelled, archived or deleted.
- **Response times switch.** "Show response times on the document", on the Cover tab of contracts and templates. When it is off, the document leaves out its Response times section. Tickets still get the contract's SLAs, and `[SLA]` in the terms is still filled in.
- **API.** The contracts API reads, creates and updates `contract_parent_id`, `contract_require_parent_signed` and `contract_show_slas`, through the same checks as the form.
- **Delete and cancel.** Deleting a contract leaves the ones directly under it in place, with no parent, and the delete confirmation says so. Upstream still refuses to delete a contract signed by both. The Cancel window lists the active contracts under it and can cancel them too, on the same last day or sooner where one ends sooner. That is off by default. Ending or archiving a contract leaves the ones under it as they are.

## Setting it up

The columns come from a script of its own, not from ITFlow's database updates. That keeps `admin/database_updates/` and `db.sql` exactly as upstream has them, so upstream's next update number is still free for upstream.

```sh
cd scripts
sudo -u <the owner of the ITFlow files> php master_agreements_schema.php
```

Run it again after updating the branch. Two columns came later than the others: `contract_signatures.contract_signature_package`, for signing packages, and `contracts.contract_quote_id`, for Make SOW. Without one of them, everything but its own feature works.

The script adds each column only when `information_schema` shows it missing, so you can run it again at any time. `scripts/master_agreements_schema.sql` has the same columns as plain SQL.

Until the script has run, `contractMastersReady()` is false and the feature is dormant: pages, documents and the API behave as upstream does.

## Guarantees

- **Signed documents still verify.** New columns default to upstream's output: `contract_show_slas` is 1, and a contract with no parent fills no master placeholders. Every existing contract renders byte-identical, so its signed SHA-256 still matches in `contractDocumentIs()`.
- **`[Master Date]` is part of a SOW's signed document.** If the MSA is later signed again, the SOW's date changes and its signed copy shows as outdated. Upstream treats any edit that changes a document the same way.

## Rebasing

Most of the work is in new files, which never conflict:

- `functions/contract_master.php`, `functions/contract_package.php`, `functions/contract_quote.php`
- `includes/contract_package.php`, `css/contract_package.css`, `js/contract_package.js`, `js/contract_together.js`
- `scripts/master_agreements_schema.php`, `scripts/master_agreements_schema.sql`
- `MASTER_AGREEMENTS.md`

The hooks into upstream files are small. Watch these most closely, because upstream changes them often:

| File | What the branch touches |
| --- | --- |
| `functions/contract.php` | `CONTRACT_TYPES` (Document), `contractClientActive()`, `contractFromInput()` (fields and checks), `contractTermsSetSql()`, `contractSetSql()`, `contractFromTemplateAdd()`, `contractUpdate()` (audit), `contractDeleteWarning()` |
| `functions/contract_signature.php` | `contractPlaceholderValues()` (merges the master values), and in `contractDocumentHtml()` the Response times section and what a Document leaves out. For packages: `contractSignatureSend()`, the request and signed emails, `contractSignatureClientSign()`, the two withdraw functions, `contractSignatureViewed()`, `contractSignatureCheckChanged()`, `contractSignatureOutdated()` and `contractSignatureBlockHtml()` |
| `functions/contract_billing.php` | `contractTermsContracts()` and `contractInForceSql()` leave out Documents, and `contractUsualTerms()` asks a package's contracts first |
| `agent/modals/contract/contract_form.php` | Template data, the parent select and hold switch, the response-times switch, and `$form_start` (what it starts with for a quote) |
| `agent/modals/contract/contract_add.php`, `agent/quote.php` | Make SOW: `?quote_id=` in the window, and the button and Contract card on the quote |
| `admin/modals/contract_template/contract_template_form.php` | The parent template select, the hold switch and the response-times switch |
| `js/contract_form.js` | `pickParent()`, `loadMasters()`, hiding the Cover tab for a Document, and the two switches in the template fill list |
| `agent/contract.php` | The "Under" and "From quote" links in the header and the "Agreements under it" card |
| `agent/post/contract.php` | The quote's table and link in `add_contract`, cancelling the contracts under it in `cancel_contract`, sending a package and the hold check in `send_contract_signature`, countersigning one in `countersign_contract`, release on `delete_contract`, no prepaid hours on a Document |
| `agent/post/client_onboarding.php` | Hold check before the agreement step sends |
| `agent/contracts.php`, `agent/modals/contract/contract_send.php`, `agent/modals/contract/contract_cancel.php` | The list icon and type filter, the hold alert, and the contracts under it |
| `admin/post/contract_template.php` | Copy columns, and the parent template cleared when a template is deleted |
| `guest/guest_view_contract.php`, `guest/guest_post.php`, `client/contract.php`, `client/post.php`, `includes/contract_paper.php` | Showing and signing a package |
| `agent/modals/contract/contract_countersign.php` | Countersigning a package |
| `agent/ajax.php` | `get_contract_masters`, for New Contract opened without a client |
| `api/v1/contracts/` | `contract_map.php`, `update.php` (`contract_id` for the checks), `send.php` (hold), `delete.php` (release), `create.php` (docs) |
| `functions.php` (three lines), `includes/contract_placeholders.php`, `agent/modals/contract/contract_hours_add.php`, `api/v1/contract_hours/create.php` | One line each |

After a rebase, check that the signed-document guarantee still holds: sign a contract on plain upstream, apply the branch and the script, and confirm the contract's signed copy still verifies.
