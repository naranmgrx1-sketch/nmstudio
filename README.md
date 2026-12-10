# NMStudio

NM Studio is a purple-glass listening platform with a vanilla JavaScript player and a PHP/MySQL multi-page experience for authenticated customers and studio administrators.

## Run it

Open `index.html` in a modern browser for the classic local player. To use the PHP pages, place the project under XAMPP's `htdocs` folder and open `http://localhost/nmstudio/`; Apache uses `index.php` as the entry point. Audio playback and uploaded-file persistence work best in a current Chromium, Firefox, or Safari browser.

## Create an account

Choose **Create account** on the sign-in screen to create a customer account. Sign in with either your email or account name. Admin access is reserved for an account whose database role is set to `admin`; offline admin sign-in can be configured in `js/auth.js`. NMStudio asks you to sign in each time the page is opened.

## What’s included

- Search across songs, album groupings, artists, and playlists in your local library; recently played history is available separately.
- Built-in Web Audio synth previews, local audio files, and direct audio URLs.
- Playback queue, seek, volume, shuffle, repeat, a live visualizer, and three-band EQ.
- Studio controls for publishing audio, URLs, and synth previews, plus JSON backup and restore.
- Admin database dashboard with local-only status, connection configuration, backup controls, and a filterable storage inspector.
- Sign-in on each app launch, with visible logout actions on desktop and mobile.
- Nepali artist discovery links for Sujan Chapagain, Yabesh Thapa, Sabin Rai, and Purna Rai.
- Local browser storage using `localStorage` and IndexedDB where available.
- Keyboard controls: `/` focuses search, Space toggles playback, and Alt+Left/Right skips tracks.

## Local XAMPP database

NMStudio's customer, admin, and auth pages use PHP sessions and a local MySQL database. The classic player can also use the JSON API in `api.php`; the browser never connects directly to MySQL. Keep XAMPP's Apache and MySQL services running and put the project files at:

```text
C:\xampp\htdocs\nmstudio
```

You can copy the project contents there, or create a Windows directory junction from an Administrator or developer terminal:

```text
mklink /J C:\xampp\htdocs\nmstudio "C:\path\to\NM"
```

The API and PHP pages default to `127.0.0.1:3306`, database `nmstudio_db`, user `root`, and an empty password for local XAMPP development. Configure `NM_DB_DSN`, `NM_DB_USER`, and `NM_DB_PASSWORD` in the PHP/Apache environment when using a non-default database account; never put production credentials in browser code or commit them. Ensure PHP's `pdo_mysql` and `fileinfo` extensions are enabled in XAMPP. The existing database should have `users` (`id`, `name`, `email`, `password_hash`, `role`, `created_at`), `tracks` (`id`, `title`, `artist`, `mood`, `source_type`, `audio_url`, `created_at`), and `playlists` (`id`, `user_id`, `name`, `track_ids`, `created_at`) tables. IDs should be auto-incrementing, and `track_ids` should be a JSON or text column.

Before using the multi-page app, apply the additive migration in `database/migrations/001_multi_page_platform.sql` once to the existing database. It adds album metadata and per-user likes, listening history, and preferences; it does not drop or rewrite existing tables. Keep a database backup before schema changes. The migration deliberately avoids foreign keys because the current database's concrete ID column types cannot be inspected from this workspace.

Open [http://localhost/nmstudio/](http://localhost/nmstudio/) to use the PHP multi-page app. Customer pages live under `customer/`, admin tools under `admin/`, sign-in/registration under `auth/`, and JSON endpoints under `api/`. The classic client remains available at `/nmstudio/index.html`. Check the PHP/MySQL connection directly at [http://localhost/nmstudio/api.php?action=health](http://localhost/nmstudio/api.php?action=health); a working setup returns JSON with `"success": true` and `"status": "ok"`.

The app loads server tracks and playlists when available and sends new or changed catalog entries to the API. Browser-local data remains available and is merged with the server catalog. If the API or database is unreachable, the app continues using `localStorage` and IndexedDB; local uploaded audio remains in IndexedDB and is not uploaded to MySQL. Account registration/login use the API when it responds, and use the existing device-local account store when the server is offline.

The PHP app uses HttpOnly/SameSite session cookies, CSRF tokens for mutations, prepared SQL statements, and user-scoped playlists, likes, history, and preferences. Admin catalog writes and uploads require a database account with the `admin` role; registration always creates customer accounts. Grant admin access only through a trusted database administration tool. The PHP app is a local-development integration, not a production-ready public service: public deployment additionally requires HTTPS, server hardening, operational rate limits, secure environment configuration, and a reviewed deployment setup.

Admin uploads accept a restricted set of audio formats up to 20 MB and store generated filenames under `uploads/`. The folder denies script execution through Apache; keep it non-executable in any other web server as well. No Spotify or other licensed streaming playback API is configured.

## Database & sync

The admin database dashboard includes a connection check for the local PHP API. Its optional full-backup push/pull and per-track adapter actions still require a separately installed trusted adapter:

A trusted integration can provide `window.NMStudioDbAdapter` before `js/databaseStudio.js` initializes:

```js
window.NMStudioDbAdapter = {
  async testConnection(config) {
    // Return true or { connected: true, latencyMs: 42 } only after verifying a real connection.
  },
  async pushBackup(backup, config) {
    // Return true or { success: true } only after the server confirms the write.
  },
  async pullBackup(config) {
    // Return a compatible NMStudio JSON backup (or { backup }).
  },
  async syncTrack(track, config) {
    // Optional per-track inspector action; return true or { success: true } after confirmation.
  }
};
```

The form saves non-secret connection fields in browser storage. Passwords/API tokens are not persisted; if an adapter is installed, a secret entered in the form is passed to it only when the user explicitly runs an adapter operation. Do not put real credentials or database connection code in public client-side files. Prefer a secured server-side API for production.

## Privacy and security

The classic browser-only player stores accounts and music data locally; local-only passwords are salted and hashed with PBKDF2, but browser-local accounts are not secure authentication or access control. Existing plaintext local credentials are migrated after their next successful sign-in. The pre-existing shared browser library is assigned to the first account that signs in after the account-isolation update; afterward, each browser account has separate playlists, likes, history, and preferences. The PHP app uses database-backed accounts. Backups can contain uploaded audio files, so store and share them carefully.

Direct audio URLs depend on the hosting server allowing playback. Browser security restrictions may prevent a cross-origin audio stream from being analyzed by the visualizer or EQ.

The Nepali artist links open YouTube Music or Spotify search results in a new tab. Streaming-service pages are not direct audio files, so they cannot be played by NMStudio’s in-app player. No Spotify or other licensed streaming playback API is configured; provide authorized audio files or direct, licensed audio URLs to use the in-app player.