SET @column_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'topic_approvals'
      AND column_name = 'conceptual_framework'
);

SET @migration_sql = IF(
    @column_exists = 0,
    'ALTER TABLE `topic_approvals` ADD COLUMN `conceptual_framework` TEXT NULL AFTER `objectives`',
    'SELECT 1'
);

PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;