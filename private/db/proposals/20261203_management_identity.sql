-- REVIEW ONLY. Run preflight and take a verified isolated backup first.
-- MariaDB DDL auto-commits. Never use a file-only rollback after applying this.
ALTER TABLE users ADD COLUMN IF NOT EXISTS username VARCHAR(64) CHARACTER SET ascii COLLATE ascii_general_ci NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS identity_version BIGINT UNSIGNED NOT NULL DEFAULT 0;
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_username ON users(username);
CREATE TABLE IF NOT EXISTS account_employee_links (
  user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  employee_id BIGINT UNSIGNED NOT NULL UNIQUE,
  organization_id BIGINT UNSIGNED NOT NULL,
  linked_by BIGINT UNSIGNED NOT NULL,
  linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_identity_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_identity_employee FOREIGN KEY (employee_id) REFERENCES employees(id),
  CONSTRAINT fk_identity_org FOREIGN KEY (organization_id) REFERENCES organizations(id),
  CONSTRAINT fk_identity_actor FOREIGN KEY (linked_by) REFERENCES users(id)
) ENGINE=InnoDB;
-- No backfill: explicit, reviewed linkage only. Existing accounts keep email login.
