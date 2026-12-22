# Migration Runner Compatibility Report

**Date:** 2026-07-29  
**Component:** `SqlMigrationRunner` + `MigrationService`  
**Issue fixed:** `Call to undefined method PDO::nextRowset()` on production (cPanel shared hosting)

---

## Root cause

The previous `MigrationService::executeSqlFile()` implementation:

1. Enabled `PDO::MYSQL_ATTR_MULTI_STATEMENTS`
2. Executed the entire `.sql` file with `$pdo->exec($sql)`
3. Called `$pdo->nextRowset()` to drain result sets

**Problem:** `nextRowset()` exists on **`PDOStatement`**, not on **`PDO`**. On many cPanel / shared-hosting PHP builds this throws a fatal error and blocks all migrations.

Additionally, multi-statement `exec()` is often disabled or unreliable on restricted hosts.

---

## Fix summary

| Before | After |
|--------|-------|
| Single `PDO::exec()` on full file | One `PDO::exec()` per statement |
| `PDO::MYSQL_ATTR_MULTI_STATEMENTS` | Not used |
| `$pdo->nextRowset()` | **Removed entirely** |
| Naive `preg_split` on semicolons | String-aware statement splitter |

New class: `app/Helpers/SqlMigrationRunner.php`

---

## Execution model

1. Read migration file
2. Strip `DELIMITER` directives (mysql CLI only — not sent to server)
3. Split on `;` outside single quotes, double quotes, and backticks
4. Skip `--` line comments, `#` comments, and `/* */` block comments when detecting delimiters
5. Skip empty / comment-only statements
6. Execute each statement with `$pdo->exec($statement)`
7. On failure:
   - Log statement preview + SQLSTATE + driver error code to PHP `error_log`
   - Continue only for **idempotent** errors (duplicate column, already exists, etc.)
   - Abort migration and record failure in `migration_logs` for all other errors

---

## Safe-to-continue error codes

These MySQL/MariaDB codes are treated as idempotent skips:

| Code | Meaning |
|------|---------|
| 1050 | Table already exists |
| 1060 | Duplicate column name |
| 1061 | Duplicate key name |
| 1062 | Duplicate entry |
| 1091 | Can't DROP; column/key doesn't exist |

Message heuristics also match: `duplicate column`, `already exists`, `duplicate key`, `check that column/key exists`.

---

## Platform compatibility

| Environment | Supported | Notes |
|-------------|-----------|-------|
| MySQL 5.7 | Yes | PREPARE/EXECUTE idempotent pattern used in migrations |
| MySQL 8.x | Yes | Same runner; no 8-only APIs |
| MariaDB 10.x | Yes | Error codes aligned with MySQL-compatible subset |
| cPanel shared hosting | Yes | No multi-statement, no `nextRowset`, standard PDO mysql driver |
| phpMyAdmin manual import | N/A | Separate path; runner is for in-app Migration Manager |

---

## PDO methods used (all widely available)

| Method | Object | Purpose |
|--------|--------|---------|
| `exec()` | PDO | Execute DDL/DML statement |
| `getAttribute(PDO::ATTR_DRIVER_NAME)` | PDO | Diagnostics |
| `getAttribute(PDO::ATTR_CLIENT_VERSION)` | PDO | Diagnostics |

**Never called:**

- `PDO::nextRowset()` — does not exist
- `PDOStatement::nextRowset()` — not needed (one statement per exec)
- `PDO::MYSQL_ATTR_MULTI_STATEMENTS` — not required

---

## Migration file patterns supported

- `SET @var = ...;`
- `PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;` (including on one line)
- Multi-line `ALTER TABLE` inside double-quoted dynamic SQL
- `ENUM('a','b')` literals inside double-quoted strings
- Comment lines (`--`) and block comments
- `SET NAMES utf8mb4;`

**DELIMITER blocks:** `DELIMITER` lines are stripped. Stored procedures using custom delimiters are not present in current migrations; add dedicated support if needed later.

---

## Verification

Run on server after deploy:

```bash
php tools/migration-manager-verify.php
```

Then apply pending migrations via **Settings → Database Migrations**.

Runtime compatibility snapshot:

```php
MigrationService::runnerCompatibility();
```

---

## Production deploy checklist

1. Deploy `SqlMigrationRunner.php` and updated `MigrationService.php`
2. Backup database
3. Open **Settings → Database Migrations**
4. Apply pending migrations in order (or **Apply All**)
5. Confirm `migration_history` / `migration_logs` entries
6. Run `php tools/schema-column-verify.php`
7. Smoke-test Dashboard, Order create, Invoice Preview

---

## Files changed

| File | Change |
|------|--------|
| `app/Helpers/SqlMigrationRunner.php` | New statement-by-statement runner |
| `app/Helpers/MigrationService.php` | Uses runner; removed `executeSqlFile()` |
| `tools/migration-manager-verify.php` | Splitter + compatibility checks |
| `docs/MIGRATION_RUNNER_COMPATIBILITY_REPORT.md` | This document |
