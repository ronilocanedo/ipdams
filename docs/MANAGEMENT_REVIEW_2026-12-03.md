# Consolidated management development review — incomplete draft

Date: 2026-12-03, Asia/Manila. Owner request covers v0.2.469–v0.2.472. This draft contains actual source changes and executed tests, but does not complete all four milestones or authorize installation.

## Source and working-tree preservation

The original task workspace was empty. The older Windows checkout at `C:/Users/Loy/Projects/ipdams` was clean on main at `466d766`; it was not switched or modified. Two WSL checkouts were also older unrelated branches. Following the supplied GitHub URL, the existing development branch was cloned into `C:/Users/Loy/Documents/ChatGPT/IPDAMS/source`. Initial status was clean, base HEAD `9d6bc9b7ca8fcf5348cac5c79d8d2dda7d86fc11`; remote main was `6532cc6f2cc99025a687abf33e3915933d678df7`. No owner changes were overwritten. No commits, pushes, merges, package installations, deployment, or production access occurred.

Read the supplied README and repository README, SECURITY, AGENTS, continuity protocol, decision register, current state, release safety and Actions policy. The two referenced local-only November continuity/QA files were absent. The owner confirmed the established QA files are likely on another computer. Existing local Docker images were reused with `--pull never`; no images or dependencies were installed. Only fresh synthetic databases were written.

## JavaScript hardening review

`git apply --check` passed against the actual exact-base checkout before applying the supplied patch. Its 11 supplied mock tests passed. Four added negative tests reproduced limitations in the supplied excerpt: expired session, organization round trip, same-account logout/login, and role revocation could still accept an old hierarchy response. These failures are retained as evidence and are not claims of demonstrated server authorization flaws.

The revised actual source adds a context epoch, session/role rechecks, exact dialog/target checks before writes, stale-success/error suppression, sensitive-draft clearing and focus restoration. Ten tests evaluating the full actual app.js with mocked React state/DOM pass. Actual React Chromium desktop/mobile UI checks also pass with intercepted synthetic API responses. The browser suite is not an authenticated database browser test.

## Milestone implementation and remaining scope

| Milestone | Implemented in this draft | Remaining before completion |
|---|---|---|
| 469 Management | Property Accountability navigation classes; Organization Directory, Personnel & Access, Official Designations, Document Configuration; searchable account register with office, username/email, status and linkage; create/edit/link/deactivate/reset dialogs; existing Role Functions reused; legacy reference navigation redirected | Manage Access remains a shortcut to the existing Role Functions panel, not a row dialog. Reviewer/custodian provisioning is not fully moved into Personnel. Link Required is a filter, not the complete scoped reconciliation workspace. |
| 470 Identity | Explicit username normalization, unique case-insensitive DB constraint, legacy email login, additive one-account/one-employee links, scoped transactions, optimistic identity versions, audited edits, no role/scope transfer, last-administrator guard, session revocation, inactive documentary accounts | Legacy VIEWER identity editing/link reconciliation and all configured-name sources need a complete inventory. Conflict resolution is deliberately blocked rather than guessed. Existing employee/account display-name synchronization is not complete. Concurrent credential changes during administrator requests require further integrated review. |
| 471 Designations | Existing employee, head/BAC/custodian/DV/travel/MOOE/letterhead components hosted in Organization; head/BAC/custodian/DV/travel changes require explicit links; property receiving binding also records canonical identity; inactive linked accounts accepted as documentary identity | MOOE appointments retain existing ordering because viewer provisioning requires an appointment first. The two-step MOOE flow must be unified without duplicate personal accounts or permission changes. Technical/off-system officials and all legacy unresolved designations are not fully inventoried. Existing selection controls may list unlinked employees; server rejects new unsupported assignments. |
| 472 Reports / QA | Existing central Reports component retained; property shortcut and legacy property report pane route to it; property dates carried to the same existing report endpoint; targeted Docker/MariaDB/HTTP/Chromium tests and backup/restore | Full duplicate report UI inventory/removal, operational shortcut consolidation, authenticated browser+database workflows, complete financial/date/tax/COA/textbook/travel export regressions, all role combinations and rollback acceptance remain incomplete. |

## Move and preservation map

- Reference Data Employees → Organization / Personnel & Access / Employees; same directory service and IDs.
- Reference Data BAC & Heads → Organization / Official Designations / BAC, Heads & Custodians; same appointment services and configuration history.
- Division Signatories and MOOE Assignments → Official Designations; existing services retained.
- Document Letterhead → Document Configuration; existing school/Division fallback implementation retained.
- Legacy Reference Data entry points redirect to the canonical Organization section. Reference catalog, departments/requesting units, classification, tax and property registry stay available.
- Property Reports shortcut and legacy property reports navigation → Reports / COA Property Reports; original endpoint, scope and selected dates retained. Legacy unreachable property report implementation remains in source pending the complete duplicate-UI review.
- My Account, My Special Functions, Organization BIR profiles, Action Center recovery and existing 12+/16+ provisioning/reset policies remain. No historical documents or financial postings were migrated.

## Migration proposal and rollback

`private/db/proposals/20261203_management_identity.sql` is deliberately outside the automatic migration directory. It adds nullable username and identity_version columns plus account_employee_links. User IDs, employee IDs, organization memberships, appointments and privileges remain separate. No automatic backfill or identity guessing occurs.

Normalize username by trimming ASCII whitespace, lowercasing, requiring 3–64 ASCII letters/digits/dot/underscore/hyphen and an alphanumeric first character. `@` is excluded, making newly validated email and username namespaces disjoint. The database unique index uses ascii_general_ci; concurrent case variants cannot both succeed. The lookup rejects ambiguous legacy matches rather than selecting the first row. Legacy malformed email identifiers and normalized collisions require reconciliation before acceptance.

Before any separately approved application: execute the read-only preflight on an isolated synthetic/sanitized database, review collision/orphan counts and existing column/index/FK definitions, and resolve conflicting historical explicit bindings manually. IF NOT EXISTS alone does not validate a pre-existing schema. Stop on incompatible column/index definitions, orphan links or identifier conflicts. Test migration twice and verify constraints and FKs. Never run against production under this request.

MariaDB DDL auto-commits. The non-destructive code rollback strategy retains the additive columns/table and all new identity/audit records; email login remains available. Do not drop identity links or overwrite newer data. A complete rollback requires reviewed maintenance/session invalidation because older code does not enforce identity_version. Independently verify a full website/database backup and session-revocation procedure before any owner-approved deployment/rollback. The executed synthetic backup/restore compares accounts, identity links, designation history and audit table checksums. Production rollback and full schema rollback were not executed.

## Security findings and unresolved issues

1. Existing PasswordRecovery derives a temporary password from the full login identifier and office code. It is predictable. This pre-existing policy was left unchanged as instructed. Propose a separately approved cryptographically random, short-lived single-use recovery credential with verified delivery, expiry and rate limiting; do not silently replace the existing workflow.
2. MOOE viewer and property receiving permissions remain separate from identity linkage. Canonical identity does not grant either permission. Conflicting historical bindings stop linkage and need authorized reconciliation. The unified MOOE bootstrap workflow is unfinished; do not declare milestone 471 complete.
3. Account administration prevents direct Division password reset, privilege transfer, editing Division/Super Admin accounts, and modification of shared accounts spanning another Division. VIEWER edit/reactivation remains outside this draft's new account service.
4. New account creation and new official assignments require the proposed schema and reviewed linkage. Shipping source alone before migration would block those actions. This ZIP is not an installer.
5. Financial workflow safety is not established by unchanged finance files, syntax checks or these focused tests. The full existing synthetic QA environment and up-to-date fixture/schema are required before accepting this package.
6. Existing `private/tests/integration.php` requires a demo seed absent from this checkout and uses historical transaction assumptions. It was not run against the identity-only fixture or against any production data. It needs the established isolated baseline and review for current coordinated transactions; do not weaken safeguards merely to make it pass.
7. The API and browser tests are separate: actual authenticated HTTP was tested against MariaDB; desktop/mobile UI used intercepted synthetic responses. A complete authenticated Playwright journey across the same live synthetic backend remains NOT TESTED.

## Executed evidence

See `qa/playwright/results/` for actual results and screenshots. Test files declare their scope. Earlier corrected failures are retained in `*-before-*-fix.json`; original supplied-patch gap failures are separate. No historical release test counts were reused as current passes. Financial report totals, check/DV dates, signed/issued document output, viewer/custodian positive workflows, full report exports and production migration are NOT TESTED. The package manifest records hashes and exact base.

## Development handoff

Continue on the same existing development branch, preserve the dirty tree, and inspect this draft before changes. Finish the missing MOOE/reviewer/custodian and Link Required workflows, inventory remaining configured officials and report duplicates, bring over the owner's established synthetic QA environment, and execute the full approved matrix with two Divisions and two Schools each. Retain the successful focused tests as targeted evidence. Revalidate all new changes, produce distinct accepted milestone checkpoint diffs, and only then label the consolidated package complete. Obtain explicit owner approval before commit, push, merge, installation or deployment.
