-- NYSS #18128: record what process.php did with each archived website event.
--
-- Adds status (processed, dropped or error) and message (the reason) to the
-- archive and archive_error tables of an existing website integration
-- database. New databases get these columns from
-- civicrm/scripts/integration/create-integration-db.sql.
--
-- Run against the integration database (bluebird.cfg website.local.db.name)
-- BEFORE deploying the process.php change that writes these columns.
-- Otherwise archiving fails and events stay in the accumulator, to be
-- processed again on every run.
--
--   mysql <integration_db> < scripts/sql/18128_archive_status_message.sql
--
-- Safe to run more than once: each column is added only if it's missing.
-- (MySQL 8 has no ADD COLUMN IF NOT EXISTS, so each ALTER is built and run
-- as a prepared statement, or replaced with a no-op.)
--
-- Rows archived before this change keep NULL in both columns.

SET @status_definition = 'VARCHAR(16) DEFAULT NULL COMMENT ''What process.php did with the event: processed, dropped or error''';
SET @message_definition = 'VARCHAR(255) DEFAULT NULL COMMENT ''Reason the event was archived''';

-- archive.status
SET @table = 'archive', @column = 'status', @definition = @status_definition;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @table AND COLUMN_NAME = @column),
              'DO 0',
              CONCAT('ALTER TABLE `', @table, '` ADD COLUMN `', @column, '` ', @definition));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- archive.message
SET @table = 'archive', @column = 'message', @definition = @message_definition;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @table AND COLUMN_NAME = @column),
              'DO 0',
              CONCAT('ALTER TABLE `', @table, '` ADD COLUMN `', @column, '` ', @definition));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- archive_error.status
SET @table = 'archive_error', @column = 'status', @definition = @status_definition;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @table AND COLUMN_NAME = @column),
              'DO 0',
              CONCAT('ALTER TABLE `', @table, '` ADD COLUMN `', @column, '` ', @definition));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- archive_error.message
SET @table = 'archive_error', @column = 'message', @definition = @message_definition;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @table AND COLUMN_NAME = @column),
              'DO 0',
              CONCAT('ALTER TABLE `', @table, '` ADD COLUMN `', @column, '` ', @definition));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
