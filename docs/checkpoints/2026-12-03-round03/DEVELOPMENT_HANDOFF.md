# Consolidated review 03 — 2026-12-03 (Asia/Manila)

The missing synthetic financial seed is reconstructed and the fresh isolated lifecycle and print/export run passed. This review contains the consolidated v0.2.469–472 source, migration proposals and executed evidence. It supersedes review 02's missing-seed and unexecuted financial/export gaps. It is a review package, not an installer or production acceptance certificate.

Branch remains `develop/v0.2.469-management-workspace`, base `9d6bc9b7ca8fcf5348cac5c79d8d2dda7d86fc11`. Existing changes and previous ZIPs are preserved. No commit, push, merge, install, dependency/image download, deployment or production record access occurred.

## Consolidated implementation

The full milestone and identity/official-source inventory is preserved in `source/docs/MANAGEMENT_REVIEW_02_2026-12-03.md`: Management Workspace using Property Accountability primitives; explicit scoped Employee/User identity; canonical official appointments with preserved historical snapshots; centralized Reports. Its listed financial testing gaps are superseded by this report. No automatic identity matching or privilege grants were introduced. Proposed additive migrations remain under `private/db/proposals/`, outside automatic migration paths.

This continuation fixes three defects found by actual execution:

- Domain explicitly loads IAR correction and procurement-date dependencies, so direct service invocation no longer fails with missing classes.
- Property registration detail selects the item subcategory used by classification and review, eliminating an undefined-key warning.
- Withholding CSV explicitly supplies its existing escape convention to `fputcsv`, preserving behavior and avoiding PHP 8.4 deprecation output.

## Reproducible isolated QA

Run `qa/playwright/run-financial-review.ps1` from a source checkout with the already available images. It refuses existing named QA containers and completed evidence, creates an internal network with no published ports, uses a fresh MariaDB tmpfs, mounts source read-only, and removes its containers/network in finally. It never pulls images or installs dependencies. Preserve the results directory before a new run.

The existing `nonius-release-verification-web:latest` image supplies PDO, DOM, mbstring and ZipArchive. The earlier PHP image lacked ZipArchive and could not export Word; switching to this already installed image resolved that environment failure. Existing MariaDB and Playwright images are reused with `--pull never`. Fresh run evidence is under `evidence/financial-fresh/`; exploratory evidence is separate and is not acceptance evidence.

Seed code is in `financial-lifecycle.php`, `financial-extended.php`, `financial-claims.php` and `financial-controls.php`. These build on the identity/management fixture using source migrations and explicit missing list/financial contracts. All persons, offices, bank accounts, serials, documents and funds are fictional. The QA_ONLY fund, accounting classifications and policy versions are test fixtures, not approved accounting policy. No operational dump, real credential or financial record was imported. PHP guards require CLI, APP_ENV=test and the exact disposable host/database. Exploratory checkpoints are container-local; the successful final run started without any checkpoint or existing database.

## Executed results

- 153 successful lifecycle steps, including negative-control steps. These are steps, not 153 independent workflows or an assertion count.
- Full synthetic procurement: PR, RFQ, quotation, award, PO, partial IARs and overdelivery rejection; supplies/RIS and reviewed PPE/semi-expendable PAR/ICS.
- Direct, regular taxable and legacy advance-reimbursement DVs; current multi-claim employee reimbursement and travel documentary review through DV settlement. Duplicate source/reservation controls remain enforced.
- Physical check signing, release, clearing, stop/replacement and unused-leaf void; paid-DV void denial; failed-finalization rollback. Concurrent finalization with the same expected physical leaf commits exactly one winner and rejects the other with 409.
- Withholding transfer and Division receipt/JEV reconciliation without fabricated bank credit; duplicate receipt denial. Retained-tax confirmation without new allotment or remittance and duplicate confirmation denial.
- Textbook distribution/return and inter-school dispatch/receipt; no receipt stock credit before acceptance. Organization-scope write denial and independent school numbering.
- Prior-month bank close, immutable report snapshot, backdated-write rejection and audited reopening. This is an empty prior-month closure, not a current-month populated close or every bank reconciliation edge case.
- 82 authenticated report/export checks: 41 successful document/report exports and 41 cross-organization denials. PR/RFQ/PO/IAR/DV/RIS/ICS/PAR, award forms, travel, textbook, eight property annexes, six cash reports, Actual APP, monthly issuances and withholding; HTML rendered to PDF, PR XLSX, travel DOCX and withholding CSV.
- Four actual desktop/mobile UI print actions: travel Appendices 45 and 47. No mocked API responses in these tests.
- 80 artifact/integrity checks: unchanged row hashes/counts for all 77 tables across printing/export, plus XML/package validation for all three OOXML exports.
- Full synthetic database dump/restore: matching checksums for all 77 tables.
- Fresh identity database suite 34, management fixture 24, report-rule suite 21; PHP unit 9, settings security 21 policy cases and syntax checks for 19 PHP files. No PHP warning/fatal/deprecation messages in the final web-server log.

Earlier management source/browser/live and recovered financial-rule evidence remains included with its original provenance. Suites overlap; do not add counts into a unique business-coverage total. `RUN_COMPLETE.txt`, JSON results and full logs identify the authoritative fresh run. Representative Appendix 45, mobile Appendix 47, Appendix 43 and Actual APP screenshots were visually inspected. Generated PDFs are evidence of successful rendering, not owner approval of every pagination/layout variant.

## Remaining issues and acceptance boundaries

1. The original `private/tests/integration.php` remains unchanged and incompatible with the missing historical demo IDs/seed and current contracts. Its earlier failure is preserved. The new reproducible current-contract suite replaces that coverage; the legacy script is not reported as passing.
2. The synthetic schema is reconstructed from current source, not verified against production. Interrupted installer rollback, production migration preflight and production-equivalent schema acceptance remain unexecuted. No installation was authorized.
3. Appendix 43 intentionally reports classification/settlement review warnings for synthetic mixed scenarios, including stopped/replacement payments and test accounting codes. Its synthetic recap has an unreconciled difference; it is explicitly provisional and not certified. Successful report tests mean valid rendering, access rejection and no writes, not certified financial reconciliation. Actual APP similarly retains unresolved-source review rows and excludes the withholding transfer; no classifications or signatures were invented to hide warnings.
4. Prior review's security/identity issues remain: predictable legacy recovery credential policy, existing collision/recovery cases requiring review, and ambiguous historical/off-system official identities requiring owner evidence. No recovery-policy expansion was authorized or implemented.
5. Financial services were exercised directly against real MariaDB; print/export/login and selected management/travel interactions use actual HTTP/Chromium. This is not exhaustive click-through coverage of every financial screen, fund policy or historical record format.

## Handoff

Review `changes.patch` against `BASE.json`; the patch is checked against exact base bytes in a separate directory. `source/` contains actual changed/new files, including the complete reproducible seed and runner. Milestone diffs are interdependent review groups, not independently installable releases. `TEST_STATUS.json`, evidence and hashes distinguish fresh results from historical/exploratory material.

Next action is owner/source review of this consolidated candidate and independent migration/security acceptance. Preserve additive identity and audit data during any separately approved rollback; older code does not enforce identity_version. Full synthetic restore is not proof of production rollback. Do not install, commit, push, merge or deploy without explicit owner authorization.
