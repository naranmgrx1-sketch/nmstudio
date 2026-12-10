-- Add canonical server-relative paths for uploaded audio without changing existing records.
SET @nm_schema = DATABASE();
SET @nm_audio_path_sql = IF(
  EXISTS(
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @nm_schema AND TABLE_NAME = 'tracks' AND COLUMN_NAME = 'audio_path'
  ),
  'SELECT 1',
  'ALTER TABLE tracks ADD COLUMN audio_path VARCHAR(2048) NULL AFTER audio_url'
);
PREPARE nm_audio_path_stmt FROM @nm_audio_path_sql;
EXECUTE nm_audio_path_stmt;
DEALLOCATE PREPARE nm_audio_path_stmt;
