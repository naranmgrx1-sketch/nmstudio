# NMStudio

NM Studio is a purple-glass music catalog and player with public guest listening and PHP/MySQL owner-only catalog management.

## Run it

Keep XAMPP Apache and MySQL running and open `http://localhost/nmstudio/` or `http://localhost/`. Apache uses this repository as its document root, so the project does not need a second copy under `C:\xampp\htdocs`. The public player does not require an account. Use a current Chromium, Firefox, or Safari browser for audio playback.

## Public quick tunnel

After Apache and MySQL are running, start a temporary Cloudflare HTTPS tunnel with:

```powershell
& "C:\Program Files (x86)\cloudflared\cloudflared.exe" tunnel --url http://localhost/ --no-autoupdate
```

Cloudflare prints a `trycloudflare.com` URL. Quick-tunnel URLs are temporary and may change when the tunnel restarts. The tunnel forwards only the NM Studio HTTP origin; MySQL port 3306 and phpMyAdmin are not published.

## Listener and owner access

Public listeners can create a customer account from the main player or `auth/public.php`. Listener accounts can manage their own profile, likes, listening history, and playlists. Private management remains available at `auth/login.php` and accepts only the single database account with role `admin`; owner access is denied if the database contains more than one such account. Passwords remain database hashes and are never embedded in JavaScript.

## What’s included

- Public search across songs, albums, artists, and playlists in the catalog.
- Authorized audio files and direct audio URLs.
- Playback queue, seek, volume, shuffle, repeat, a live visualizer, and three-band EQ.
- Owner-only PHP tools for catalog editing, licensed audio upload, albums, artists, and settings.
- Device-local likes, playlists, recently played tracks, and playback preferences.
- Keyboard controls: `/` focuses search, Space toggles playback, and Alt+Left/Right skips tracks.

## Local XAMPP database

NMStudio's owner pages and JSON API use PHP sessions and local MySQL. The browser never connects directly to MySQL. The Apache document root must point to this project folder:

```text
C:\xampp\htdocs\nmstudio
```

The API and PHP pages connect to `127.0.0.1:3306` and database `nmstudio_db`. The current XAMPP setup supplies a dedicated `nmstudio_app` account through the administrator-restricted `C:\xampp\apache\conf\extra\httpd-nmstudio.conf`; the password is never stored in this repository or browser code. Configure `NM_DB_DSN`, `NM_DB_USER`, and `NM_DB_PASSWORD` in the PHP/Apache environment when using a different database account. Ensure PHP's `pdo_mysql` and `fileinfo` extensions are enabled in XAMPP. The existing database should have `users` (`id`, `name`, `email`, `password_hash`, `role`, `created_at`), `tracks` (`id`, `title`, `artist`, `mood`, `source_type`, `audio_url`, `created_at`), and `playlists` (`id`, `user_id`, `name`, `track_ids`, `created_at`) tables. IDs should be auto-incrementing, and `track_ids` should be a JSON or text column.

Apply `database/migrations/001_multi_page_platform.sql` once to an existing database before using album metadata, likes, listening history, preferences, or authentication rate limits. It only adds a column and tables; it does not drop tables or rewrite existing rows. Keep a database backup before schema changes.

After confirming that the existing users and tracks have no orphaned related rows, apply `database/migrations/002_add_relationships.sql` once. It aligns related ID types and adds cascading foreign keys; it does not remove or rewrite catalog data.

Open [http://localhost/nmstudio/](http://localhost/nmstudio/) to browse and listen to published tracks. Owner tools are under `admin/`, owner sign-in is under `auth/login.php`, and JSON endpoints are under `api/`. Check the PHP/MySQL connection at [http://localhost/nmstudio/api.php?action=health](http://localhost/nmstudio/api.php?action=health); a working setup returns JSON with `"success": true` and `"status": "ok"`.

The PHP app uses Secure/HttpOnly/SameSite session cookies, CSRF tokens for mutations, prepared SQL statements, and server-side role checks. Login and registration attempts are limited per client and identity. Owner access requires exactly one row with the legacy database role `admin`; listener accounts use the `customer` role and cannot access owner tools. Do not create additional `admin` rows. HTTPS requests fail closed unless `NM_DB_USER` and `NM_DB_PASSWORD` identify a non-root database account. Public deployment additionally requires HTTPS, server hardening, secure environment configuration, and a reviewed deployment setup.

Owner uploads accept a restricted set of audio formats up to 20 MB and store generated filenames under `uploads/`. Video uploads accept MP4, WebM, and MOV up to 200 MB, generate a thumbnail, and extract browser-playable FLAC audio with FFmpeg. Set `NM_FFMPEG_PATH` in the Apache environment when FFmpeg is not on the system path. The folder denies script execution through Apache; keep it non-executable in any other web server as well. No Spotify or other licensed streaming playback API is configured.

Apply `database/migrations/003_add_audio_paths.sql` and `database/migrations/004_add_video_media.sql` once to add canonical audio paths, publication fields, thumbnails, and video metadata. Both migrations are additive and preserve existing tracks.

The owner dashboard lists uploaded songs and videos and requires confirmation before deleting a track. Deletion removes the database record, playlist references, likes/history references, and associated audio/video/thumbnail files. Customers cannot invoke deletion and only receive published tracks from the catalog API.

The delete confirmation modal shows the song title and artist and requires an explicit **Delete Permanently** action. Media paths are validated against `uploads/`, shared files are preserved, missing files are tolerated, and database changes are committed only after the associated files are staged safely.

## Privacy and security

The public player keeps guest preferences in browser storage. Signed-in listener accounts store their profile, likes, playlists, listening history, and preferences on the server. This account data is not owner access control. Server catalog changes and uploads are protected by PHP session validation and CSRF tokens. Database backups can contain private account and music data, so store and share them carefully.

Direct audio URLs depend on the hosting server allowing playback. Browser security restrictions may prevent a cross-origin audio stream from being analyzed by the visualizer or EQ.

No Spotify or other licensed streaming playback API is configured; provide authorized audio files or direct, licensed audio URLs to use the in-app player.