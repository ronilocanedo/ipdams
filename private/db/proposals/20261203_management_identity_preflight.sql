-- Read-only counts. Resolve all conflicts explicitly; never infer identity by name.
SELECT COUNT(*) AS normalized_email_collision_groups FROM (
 SELECT LOWER(TRIM(email)) identifier FROM users GROUP BY LOWER(TRIM(email)) HAVING COUNT(*)>1
) collisions;
SELECT COUNT(*) AS legacy_non_email_identifiers FROM users WHERE email NOT LIKE '%@%';
SELECT COUNT(*) AS orphan_memberships FROM user_organization_scopes s
 LEFT JOIN users u ON u.id=s.user_id LEFT JOIN organizations o ON o.id=s.organization_id
 WHERE u.id IS NULL OR o.id IS NULL;
SELECT COUNT(*) AS orphan_employee_assignments FROM employee_assignments a
 LEFT JOIN employees e ON e.id=a.employee_id LEFT JOIN organizations o ON o.id=a.organization_id
 WHERE e.id IS NULL OR o.id IS NULL;
SELECT COUNT(*) AS duplicate_employee_name_groups FROM (
 SELECT full_name FROM employees GROUP BY full_name HAVING COUNT(*)>1
) ambiguous_names;
SELECT COUNT(*) AS legacy_explicit_binding_versions FROM configuration_versions
 WHERE config_key='PROPERTY_RECEIVING_LOGIN_V1' OR config_key LIKE 'MOOE_VIEWER_USER_V1_%';
WITH bindings AS (
 SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(config_json,'$.user_id')) AS UNSIGNED) uid,
        CAST(JSON_UNQUOTE(JSON_EXTRACT(config_json,'$.employee_id')) AS UNSIGNED) eid
 FROM configuration_versions WHERE config_key='PROPERTY_RECEIVING_LOGIN_V1' OR config_key LIKE 'MOOE_VIEWER_USER_V1_%'
) SELECT COUNT(*) AS legacy_binding_orphans FROM bindings b LEFT JOIN users u ON u.id=b.uid
 LEFT JOIN employees e ON e.id=b.eid WHERE u.id IS NULL OR e.id IS NULL;
WITH bindings AS (
 SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(config_json,'$.user_id')) AS UNSIGNED) uid,
        CAST(JSON_UNQUOTE(JSON_EXTRACT(config_json,'$.employee_id')) AS UNSIGNED) eid
 FROM configuration_versions WHERE config_key='PROPERTY_RECEIVING_LOGIN_V1' OR config_key LIKE 'MOOE_VIEWER_USER_V1_%'
) SELECT COUNT(*) AS employees_with_multiple_legacy_accounts FROM (
 SELECT eid FROM bindings GROUP BY eid HAVING COUNT(DISTINCT uid)>1
) conflicts;
WITH bindings AS (
 SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(config_json,'$.user_id')) AS UNSIGNED) uid,
        CAST(JSON_UNQUOTE(JSON_EXTRACT(config_json,'$.employee_id')) AS UNSIGNED) eid
 FROM configuration_versions WHERE config_key='PROPERTY_RECEIVING_LOGIN_V1' OR config_key LIKE 'MOOE_VIEWER_USER_V1_%'
) SELECT COUNT(*) AS accounts_with_multiple_legacy_employees FROM (
 SELECT uid FROM bindings GROUP BY uid HAVING COUNT(DISTINCT eid)>1
) conflicts;
-- Inspect existing metadata before accepting IF NOT EXISTS as idempotence evidence.
SELECT table_name,column_name,column_type,is_nullable,collation_name FROM information_schema.columns
 WHERE table_schema=DATABASE() AND (table_name='account_employee_links' OR
 (table_name='users' AND column_name IN ('username','identity_version')));
SELECT table_name,index_name,non_unique,column_name FROM information_schema.statistics
 WHERE table_schema=DATABASE() AND table_name IN ('users','account_employee_links');
