# Consolidated management review 02 — 2026-12-03 (Asia/Manila)

This package contains implementation across v0.2.469–v0.2.472 and executed isolated QA. It is a source review candidate, not an installer. Full four-milestone acceptance remains incomplete because the legacy end-to-end financial suite cannot execute with this reconstructed fixture, and the complete issued-report/export matrix has not been exercised. Do not interpret targeted passes as full release acceptance.

Branch: `develop/v0.2.469-management-workspace`. Exact base: `9d6bc9b7ca8fcf5348cac5c79d8d2dda7d86fc11`. Existing changes were inspected and preserved. Review 01 and its ZIP remain intact. No commit, push, merge, installation, image pull, dependency installation, deployment, production database access or real financial records were used.

## Implemented changes

| Milestone | Current source implementation |
|---|---|
| 469 Management Workspace | Existing Property Accountability navigation primitives and styling; Personnel & Access groups employees, account register, Link Required, reviewer accounts and custodian access. Add/edit/link/reset/deactivate native account dialogs. Manage Access is now a locked-target dialog using the same Role Functions renderer and grant/revoke handlers as the standalone panel. Context changes invalidate stale requests, clear credentials, and preserve focus return; read-only loading does not prevent Escape dismissal. |
| 470 Unified Identity | Normalized unique username plus legacy email authentication; explicit one-account/one-employee links; organization-scoped edit/link/deactivation with optimistic versioning, last-admin protection and session revocation; locked current actor/credential checks. Employee legal-name corrections synchronize the linked account while leaving historical document bytes untouched. Super Admin can reconcile existing restricted reviewer identities without granting administrator membership. |
| 471 Official Designations | Head/BAC/custodian, DV, travel and MOOE appointments use employee identities. New MOOE appointments require explicit linkage. Reviewer provisioning moved to Personnel and can precede appointment: an unassigned reviewer has no school access; the existing effective school-assignment policy still governs access on each request. Custodian receiving-access configuration moved into Personnel through the existing receiving endpoint and binding service, retaining Super Admin-only delegation and explicit office membership. Historical configurations are not rewritten. |
| 472 Reports / QA | Central Reports retains existing endpoint/query logic. Property's duplicate annex selector/modal was removed; its legacy pane routes to central COA reports with date state retained. Cash & Bank Financial Reports now links to the central report component. Existing textbook, travel, fund utilization, retained-tax and issued-document logic stays in its established services. Real Chromium/PHP/MariaDB integration, role-scope matrix, identity/database tests, rule regressions and synthetic backup/restore executed. Full transaction/export acceptance remains a gap. |

The login journey exposed a first-session CSRF race between independently initialized same-origin surfaces. Login now obtains the current session CSRF token before sending credentials. CSRF enforcement remains enabled; no retry bypass or authentication relaxation was added.

## Identity and official-source inventory

| Source | Meaning and handling |
|---|---|
| `users`, `user_organization_scopes` | Login identity and existing office authorization. Linking does not transfer memberships or roles. Super Admin recovery remains separate. |
| `employees`, `employee_assignments` | Canonical person and effective employment episodes. Legal-name edits synchronize account display name; multi-office identity corrections retain existing review restrictions. |
| `account_employee_links` (proposal) | Explicit one-to-one association, organization and linking actor/time. No automatic matching by name, email or prefix. Conflicting existing/historical bindings fail closed. |
| `bac_terms`, `bac_members` | Effective BAC appointments. Current unresolved members appear in scoped Link Required diagnostics. |
| `ORG_OFFICE_HEAD_V1`, `ORG_SUPPLY_PROPERTY_CUSTODIAN_V1` | Append-only office head/custodian configuration. New employee choices require linkage; earlier versions remain. |
| `DV_SECTION_SIGNATORIES_V1` | Appendix 32 parts A/C/D; explicit employee IDs, no rewrite of issued DV snapshots. |
| `travel_activity_request_signatories` | Division travel officials and report signatories; unresolved saved-name entries appear in diagnostics rather than being matched automatically. |
| `SCHOOL_DIVISION_MOOE_POSTING_OFFICER_V1`, `MOOE_VIEWER_USER_V1_*` | Documentary school appointment and separate, explicitly provisioned restricted login. No general administrator scope is added. |
| `PROPERTY_RECEIVING_LOGIN_V1` | Existing explicit receiving delegation tied to appointed custodian and matching scoped account. Canonical identity linkage is recorded alongside it. |
| `document_versions`, `document_registry`, document-specific signatory configuration such as `RFQ_CANVASS_SIGN_V1_*` | Historical issued-document evidence. No bulk identity backfill, renumbering, name replacement or snapshot regeneration. These are not current appointment records. |

Link Required shows unlinked employees in the selected office and unresolved current configuration/BAC references. Accounts have an independent unlinked filter and explicit link dialog. The diagnostic limits configuration scanning to 500 current keys and displays a technical-review warning on overflow. Resolving ambiguous historical bindings remains a deliberate human review, not an automatic merge operation.

## QA reconstruction and execution

Recovered from Drive `IPDAMS Development / IPDAMS-DV-Local-QA / qa`: READMEs, Compose reference, pure financial-rule script and missing continuity documents. The newer starter explicitly used incomplete historical migrations; the older comprehensive runner depends on previous Docker projects, historical synthetic fingerprints and Windows-user-bound DPAPI credentials. Those saved passes were not reused as current results. No saved `.env`, credentials, database dump, node_modules or production backup was imported.

`qa/playwright/run-integrated-management.ps1` creates its own internal Docker network and fresh MariaDB tmpfs. Web and database have no published host ports. Existing PHP, MariaDB and Playwright images run with `--pull never`. Fixtures include two Divisions, two Schools per Division, Super Admin, both Division actors, School actors, a restricted reviewer and a formally bound custodian. Source migrations/DDL and documented fixture-only list-contract additions are used; this is not a verified production-schema replica.

Executed evidence:

- 34 actual MariaDB/Domain/authenticated HTTP identity checks, including migration twice, concurrent duplicate username rejection, scope denials, conflicts, deactivation, last administrator, reset and session revocation.
- 23 source-schema/reviewer/custodian/history checks plus the scoped legacy configured-name reconciliation assertion.
- 7 real Chromium/PHP/MariaDB scenarios: desktop/mobile login, persisted account edit, locked-target access dialog and reconciliation navigation; five authenticated role-scope read/rejection cases.
- 10 actual-source JavaScript state/race checks and 2 additional desktop/mobile React scenarios with explicitly intercepted synthetic responses.
- Recovered financial rules: 32 executed passes. Additional current report/date/bank/textbook/travel rules: 21 executed passes.
- Existing PHP unit and Settings security checks, PHP syntax checks, JavaScript syntax, 6 static build tests, diff whitespace validation.
- Synthetic dump/restore: users, identity links, designation versions, audit and issued document versions have matching checksums. This is not a production rollback test.

See machine results and logs for authoritative counts. Suites overlap; do not sum them into a unique business-coverage count. Earlier failed attempts are retained separately, including test selectors, first-session CSRF, read-dismissal behavior and fixture schema corrections. Current screenshots were visually inspected at 1440×1000 and 390×844; the mobile register scrolls horizontally within its table.

## Unresolved acceptance and security issues

1. `private/tests/integration.php` was executed in the disposable synthetic environment and exited 1: `Selected workspace is unavailable`. It expects demo organization/fund/item IDs and a demo seed absent from the checkout. This is a blocked legacy-suite precondition, not a passing financial lifecycle. Its historical transaction assumptions also need review against current coordinated transaction requirements; safeguards were not weakened to make it pass.
2. Complete positive procurement-to-payment, check release/replacement, tax settlement, issued COA/travel/textbook print/export and interrupted updater/full rollback matrices are NOT TESTED here. Pure rules and an immutable snapshot fixture do not prove those workflows. Full milestone acceptance requires compatible source-controlled synthetic finance fixtures and those executed scenarios.
3. The historical recovered financial baseline itself documented blocked settlement and unobserved committed concurrency. It does not fill issue 2. No current production schema parity is claimed.
4. Existing PasswordRecovery uses a predictable identifier/office-code-derived temporary credential. Its established policy was preserved as requested. A separately reviewed random, short-lived, single-use recovery credential with verified delivery and rate limiting remains recommended.
5. Legacy VIEWER direct password reset/reactivation and ambiguous historical account conflicts remain subject to existing recovery/security policy; the new identity editor does not silently broaden them. Existing username/email collisions require preflight reconciliation.
6. The current selection UI can retain an unresolved existing appointment for historical continuity; servers reject unsupported new identities. Not every historical person or off-system signatory can be resolved without owner evidence. No inferred names or automatic privilege grants are introduced.

## Migration and rollback review

Proposed additive DDL and read-only preflight remain under `private/db/proposals/`, outside automatic migrations. Username: trim ASCII whitespace, lowercase; 3–64 ASCII alphanumeric/dot/underscore/hyphen, alphanumeric first; `@` excluded. Unique `ascii_general_ci` index enforces case-insensitive claims. Existing IDs and email login remain. No automatic backfill.

Before any separately authorized installation, review normalized login collisions, orphan memberships/links, historical binding conflicts, schema definitions and unique/FK constraints. The proposals are idempotence-aware but IF NOT EXISTS is not a substitute for validating an existing incompatible column. Source-only installation without reviewed schema would block new linked-account/appointment actions.

DDL auto-commits. A non-destructive code rollback retains all additive identity/audit data and requires an independently reviewed session-invalidation procedure: old code does not enforce identity_version. Do not drop identity links to roll back, overwrite later records, or treat a website-only backup as database rollback. The included synthetic restore validates the reviewed data tables only.

## Handoff and review package

Review `changes.patch` against exact `BASE.json`; source contains changed/new files only. Evidence, supplied patch review, recovered QA provenance, hashes, migration proposals and test scripts are included. Runtime release/cache version was not promoted and no installer manifest is supplied. Review 01 is historical; this document supersedes its statement that QA files could not be located and its listed management/MOOE/custodian implementation gaps.

Next acceptance work: reconstruct the missing current synthetic financial seed without importing operational records, adapt the legacy suite to current contracts while retaining financial controls, run the full positive and negative lifecycle/export matrix, and independently review identity/permissions and migration rollback. Until then, do not mark all four milestones accepted or deploy this candidate. Commit, push, merge, install and deploy remain prohibited without explicit owner approval.
