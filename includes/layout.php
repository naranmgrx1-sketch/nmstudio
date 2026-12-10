<?php
declare(strict_types=1);

function app_page_start(string $title, string $active, string $description = ''): array
{
    $user = app_require_user();
    $customerLinks = [
        ['home', 'Home', 'customer/home.php'],
        ['explore', 'Explore', 'customer/explore.php'],
        ['library', 'Library', 'customer/library.php'],
        ['playlists', 'Playlists', 'customer/playlists.php'],
        ['profile', 'Profile', 'customer/profile.php'],
    ];
    $ownerLinks = [
        ['dashboard', 'Owner settings', 'admin/dashboard.php'],
        ['songs', 'Songs', 'admin/songs.php'],
        ['upload', 'Upload', 'admin/upload.php'],
        ['albums', 'Albums', 'admin/albums.php'],
        ['artists', 'Artists', 'admin/artists.php'],
        ['playlists', 'Playlists', 'customer/playlists.php'],
        ['settings', 'Settings', 'admin/settings.php'],
    ];
    $links = $user['role'] === 'owner' ? $ownerLinks : $customerLinks;
    $csrf = app_h(app_csrf_token());

    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="theme-color" content="#090512"><meta name="csrf-token" content="' . $csrf . '">';
    echo '<meta name="history-endpoint" content="' . app_h(app_url('api/history.php')) . '">';
    echo '<title>' . app_h($title) . ' · NM Studio</title>';
    echo '<link rel="stylesheet" href="' . app_h(app_url('css/tokens.css')) . '">';
    echo '<link rel="stylesheet" href="' . app_h(app_url('css/layout.css')) . '">';
    echo '<link rel="stylesheet" href="' . app_h(app_url('css/studio.css')) . '">';
    echo '<link rel="stylesheet" href="' . app_h(app_url('css/pages.css')) . '"></head><body>';
    echo '<div class="app-shell page-app-shell"><aside class="sidebar panel">';
    echo '<a class="brand" href="' . app_h(app_url($user['role'] === 'owner' ? 'admin/dashboard.php' : 'customer/home.php')) . '">';
    echo '<span class="brand-mark">n<span>m</span></span><span>NM<span class="brand-light">Studio</span><small>YOUR LISTENING ROOM</small></span></a>';
    echo '<nav class="primary-nav" aria-label="Studio navigation">';
    foreach ($links as $link) {
        echo '<a class="nav-link' . ($active === $link[0] ? ' active' : '') . '" href="' . app_h(app_url($link[2])) . '"><span class="nav-icon">♪</span>' . app_h($link[1]) . '</a>';
    }
    if ($user['role'] === 'owner') {
        echo '<div class="sidebar-rule"></div><a class="nav-link" href="' . app_h(app_url('customer/home.php')) . '"><span class="nav-icon">↗</span>Listener view</a>';
    }
    echo '</nav><div class="sidebar-bottom"><div class="account-card"><div class="avatar">' . app_h(strtoupper(substr($user['name'], 0, 1))) . '</div>';
    echo '<div class="account-copy"><strong>' . app_h($user['name']) . '</strong><small>' . app_h(strtoupper($user['role'])) . '</small></div>';
    echo '<form method="post" action="' . app_h(app_url('auth/logout.php')) . '">' . app_csrf_field();
    echo '<button class="logout-button" type="submit">Log out</button></form></div></div></aside>';
    echo '<main class="main-panel panel"><header class="topbar"><a class="mobile-brand" href="' . app_h(app_url($user['role'] === 'owner' ? 'admin/dashboard.php' : 'customer/home.php')) . '">NM Studio</a>';
    echo '<span class="page-context">' . app_h($title) . '</span><a class="button button-quiet" href="' . app_h(app_url('index.html')) . '">Classic player</a></header>';
    echo '<div class="stage-scroll"><section class="view page-content"><div class="page-heading"><span class="eyebrow">NM STUDIO · YOUR LISTENING ROOM</span>';
    echo '<h1>' . app_h($title) . '</h1>';
    if ($description !== '') {
        echo '<p>' . app_h($description) . '</p>';
    }
    echo '</div><div id="appNotice" class="page-notice" role="status" aria-live="polite"></div>';
    return $user;
}

function app_page_end(string $extraScript = ''): void
{
    echo '</section></div></main></div><script src="' . app_h(app_url('js/php-app.js')) . '"></script>';
    if ($extraScript !== '') {
        echo '<script src="' . app_h(app_url($extraScript)) . '"></script>';
    }
    echo '</body></html>';
}

function app_render_song(array $track, bool $liked = false): void
{
    $audioUrl = app_audio_url($track);
    $thumbnailUrl = app_thumbnail_url($track);
    $cover = $thumbnailUrl !== ''
        ? '<img src="' . app_h($thumbnailUrl) . '" alt="">'
        : '♫';
    echo '<article class="page-song-card"><div class="page-song-cover" aria-hidden="true">' . $cover . '</div><div class="page-song-copy">';
    echo '<strong>' . app_h($track['title'] ?? 'Untitled') . '</strong><span>' . app_h($track['artist'] ?? 'Unknown artist') . '</span>';
    echo '<small>' . app_h($track['album'] ?: 'Single') . '</small></div>';
    if ($audioUrl !== '') {
        echo '<audio controls preload="none" data-track-id="' . app_h($track['id']) . '" src="' . app_h($audioUrl) . '">Your browser does not support audio playback.</audio>';
    } else {
        echo '<span class="unavailable-audio">No playable audio source</span>';
    }
    echo '<form method="post" action="' . app_h(app_url('customer/library.php')) . '">' . app_csrf_field();
    echo '<input type="hidden" name="action" value="toggle-like"><input type="hidden" name="track_id" value="' . app_h($track['id']) . '">';
    echo '<button class="row-action' . ($liked ? ' liked' : '') . '" type="submit" aria-label="' . ($liked ? 'Unlike' : 'Like') . ' ' . app_h($track['title']) . '">' . ($liked ? '♥' : '♡') . '</button></form>';
    echo '</article>';
}
