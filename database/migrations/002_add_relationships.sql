-- Add referential integrity after verifying that existing rows are valid.
-- Run once against the existing NM Studio database; no rows or tables are removed.
ALTER TABLE user_likes
  MODIFY user_id INT NOT NULL,
  MODIFY track_id INT NOT NULL,
  ADD CONSTRAINT fk_user_likes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  ADD CONSTRAINT fk_user_likes_track FOREIGN KEY (track_id) REFERENCES tracks(id) ON DELETE CASCADE;

ALTER TABLE listening_history
  MODIFY user_id INT NOT NULL,
  MODIFY track_id INT NOT NULL,
  ADD CONSTRAINT fk_listening_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  ADD CONSTRAINT fk_listening_history_track FOREIGN KEY (track_id) REFERENCES tracks(id) ON DELETE CASCADE;

ALTER TABLE user_settings
  MODIFY user_id INT NOT NULL,
  ADD CONSTRAINT fk_user_settings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE playlists
  ADD CONSTRAINT fk_playlists_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;
