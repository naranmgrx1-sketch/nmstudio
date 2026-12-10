<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = app_require_user();
$pdo = app_db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '' || strlen($name) > 120) {
            http_response_code(422);
            exit('Playlist names must be between 1 and 120 characters.');
        }
        $statement = $pdo->prepare('INSERT INTO playlists (user_id, name, track_ids) VALUES (?, ?, ?)');
        $statement->execute([(int) $user['id'], $name, '[]']);
    } elseif ($action === 'toggle-track') {
        $playlistId = (string) ($_POST['playlist_id'] ?? '');
        $trackId = (string) ($_POST['track_id'] ?? '');
        if (!ctype_digit($playlistId) || !ctype_digit($trackId)) {
            http_response_code(422);
            exit('A valid playlist and track are required.');
        }
        $playlistQuery = $pdo->prepare('SELECT id, track_ids FROM playlists WHERE id = ? AND user_id = ? LIMIT 1');
        $playlistQuery->execute([(int) $playlistId, (int) $user['id']]);
        $playlist = $playlistQuery->fetch();
        $trackQuery = $pdo->prepare('SELECT id FROM tracks WHERE id = ? LIMIT 1');
        $trackQuery->execute([(int) $trackId]);
        if (!$playlist || !$trackQuery->fetchColumn()) {
            http_response_code(404);
            exit('The playlist or track is not available to this account.');
        }
        $trackIds = json_decode((string) $playlist['track_ids'], true);
        $trackIds = is_array($trackIds) ? array_values(array_filter($trackIds, 'is_scalar')) : [];
        $trackIds = array_map('strval', $trackIds);
        if (in_array($trackId, $trackIds, true)) {
            $trackIds = array_values(array_filter($trackIds, function ($id) use ($trackId) { return $id !== $trackId; }));
        } else {
            $trackIds[] = $trackId;
        }
        $save = $pdo->prepare('UPDATE playlists SET track_ids = ? WHERE id = ? AND user_id = ?');
        $save->execute([json_encode($trackIds, JSON_THROW_ON_ERROR), (int) $playlistId, (int) $user['id']]);
    } else {
        http_response_code(422);
        exit('That playlist action is not supported.');
    }
    app_redirect('customer/playlists.php');
}

$playlistQuery = $pdo->prepare('SELECT id, name, track_ids, created_at FROM playlists WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$playlistQuery->execute([(int) $user['id']]);
$playlists = $playlistQuery->fetchAll();
$tracks = $pdo->query('SELECT id, title, artist, album, mood, source_type, audio_url, audio_path, description, thumbnail_path, media_type FROM tracks WHERE published = 1 ORDER BY title ASC LIMIT 250')->fetchAll();

app_page_start('Your playlists', 'playlists', 'Make a collection from the tracks available in the catalog.');
?>
<section class="page-section">
  <form class="page-form-card page-create-playlist" method="post" action="<?= app_h(app_url('customer/playlists.php')) ?>">
    <?= app_csrf_field() ?><input type="hidden" name="action" value="create">
    <label for="playlist-name">New playlist name<input id="playlist-name" name="name" required maxlength="120" placeholder="A name for this mix"></label>
    <button class="button button-primary" type="submit">Create playlist</button>
  </form>
</section>
<?php if (!$playlists): ?><div class="page-card"><p>Your first playlist is ready to be made.</p></div>
<?php else: foreach ($playlists as $playlist):
    $ids = json_decode((string) $playlist['track_ids'], true);
    $ids = is_array($ids) ? array_map('strval', $ids) : [];
    $members = array_values(array_filter($tracks, function ($track) use ($ids) { return in_array((string) $track['id'], $ids, true); }));
?>
  <section class="page-section page-playlist-section">
    <div class="section-heading"><div><span class="eyebrow">YOUR MIX · <?= count($members) ?> TRACKS</span><h2><?= app_h($playlist['name']) ?></h2></div></div>
    <?php if ($members): ?><div class="page-song-list"><?php foreach ($members as $track): app_render_song($track); ?><form class="page-inline-form" method="post" action="<?= app_h(app_url('customer/playlists.php')) ?>"><?= app_csrf_field() ?><input type="hidden" name="action" value="toggle-track"><input type="hidden" name="playlist_id" value="<?= app_h($playlist['id']) ?>"><input type="hidden" name="track_id" value="<?= app_h($track['id']) ?>"><button class="button button-quiet" type="submit">Remove from this playlist</button></form><?php endforeach; ?></div>
    <?php else: ?><div class="page-card"><p>This playlist is empty. Add a track below.</p></div><?php endif; ?>
    <?php if ($tracks): ?><form class="page-inline-form page-add-track" method="post" action="<?= app_h(app_url('customer/playlists.php')) ?>"><?= app_csrf_field() ?><input type="hidden" name="action" value="toggle-track"><input type="hidden" name="playlist_id" value="<?= app_h($playlist['id']) ?>"><label class="sr-only" for="track-<?= app_h($playlist['id']) ?>">Track to add or remove</label><select id="track-<?= app_h($playlist['id']) ?>" name="track_id"><?php foreach ($tracks as $track): ?><option value="<?= app_h($track['id']) ?>"><?= app_h($track['title'] . ' · ' . $track['artist']) ?><?= in_array((string) $track['id'], $ids, true) ? ' (in playlist)' : '' ?></option><?php endforeach; ?></select><button class="button button-quiet" type="submit">Add / remove track</button></form><?php endif; ?>
  </section>
<?php endforeach; endif; ?>
<?php app_page_end(); ?>
