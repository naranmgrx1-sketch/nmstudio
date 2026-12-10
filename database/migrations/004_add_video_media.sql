-- Add additive media fields and video metadata without changing existing rows.
SET @nm_schema = DATABASE();

SET @nm_published_sql = IF(
  EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@nm_schema AND TABLE_NAME='tracks' AND COLUMN_NAME='published'),
  'SELECT 1',
  'ALTER TABLE tracks ADD COLUMN published TINYINT(1) NOT NULL DEFAULT 1 AFTER audio_path'
);
PREPARE nm_published_stmt FROM @nm_published_sql;
EXECUTE nm_published_stmt;
DEALLOCATE PREPARE nm_published_stmt;

SET @nm_description_sql = IF(
  EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@nm_schema AND TABLE_NAME='tracks' AND COLUMN_NAME='description'),
  'SELECT 1',
  'ALTER TABLE tracks ADD COLUMN description TEXT NULL AFTER published'
);
PREPARE nm_description_stmt FROM @nm_description_sql;
EXECUTE nm_description_stmt;
DEALLOCATE PREPARE nm_description_stmt;

SET @nm_thumbnail_sql = IF(
  EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@nm_schema AND TABLE_NAME='tracks' AND COLUMN_NAME='thumbnail_path'),
  'SELECT 1',
  'ALTER TABLE tracks ADD COLUMN thumbnail_path VARCHAR(2048) NULL AFTER description'
);
PREPARE nm_thumbnail_stmt FROM @nm_thumbnail_sql;
EXECUTE nm_thumbnail_stmt;
DEALLOCATE PREPARE nm_thumbnail_stmt;

SET @nm_media_type_sql = IF(
  EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@nm_schema AND TABLE_NAME='tracks' AND COLUMN_NAME='media_type'),
  'SELECT 1',
  'ALTER TABLE tracks ADD COLUMN media_type VARCHAR(20) NOT NULL DEFAULT ''audio'' AFTER thumbnail_path'
);
PREPARE nm_media_type_stmt FROM @nm_media_type_sql;
EXECUTE nm_media_type_stmt;
DEALLOCATE PREPARE nm_media_type_stmt;

CREATE TABLE IF NOT EXISTS media_videos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  track_id INT NOT NULL,
  title VARCHAR(150) NOT NULL,
  artist VARCHAR(120) NOT NULL,
  description TEXT NULL,
  video_path VARCHAR(2048) NOT NULL,
  audio_path VARCHAR(2048) NOT NULL,
  thumbnail_path VARCHAR(2048) NULL,
  uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  published TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_media_videos_track (track_id),
  KEY idx_media_videos_published (published, uploaded_at),
  CONSTRAINT fk_media_videos_track FOREIGN KEY (track_id) REFERENCES tracks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
