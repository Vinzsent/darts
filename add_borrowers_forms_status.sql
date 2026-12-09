SET @borrowers_status_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'borrowers_forms'
      AND column_name = 'status'
);

SET @borrowers_status_migration = IF(
    @borrowers_status_column_exists = 0,
    'ALTER TABLE borrowers_forms ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT ''Borrowed''',
    'SELECT ''borrowers_forms.status already exists'''
);

PREPARE borrowers_status_statement FROM @borrowers_status_migration;
EXECUTE borrowers_status_statement;
DEALLOCATE PREPARE borrowers_status_statement;
