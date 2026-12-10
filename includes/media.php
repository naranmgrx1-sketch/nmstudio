<?php
declare(strict_types=1);

function app_media_path_is_safe(string $path, string $prefix): bool
{
    $path = str_replace('\\', '/', trim($path));
    return str_starts_with($path, $prefix . '/') &&
        !str_contains($path, '..') &&
        preg_match('#^' . preg_quote($prefix, '#') . '/[A-Za-z0-9._-]+$#', $path) === 1;
}

function app_media_file_path(string $path): ?string
{
    if (!app_media_path_is_safe($path, 'uploads') &&
        !app_media_path_is_safe($path, 'uploads/audio') &&
        !app_media_path_is_safe($path, 'uploads/videos') &&
        !app_media_path_is_safe($path, 'uploads/thumbnails')) {
        return null;
    }
    $root = dirname(__DIR__);
    $file = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    return is_file($file) ? $file : null;
}

function app_delete_media_file(?string $path): void
{
    if (!$path) {
        return;
    }
    $file = app_media_file_path($path);
    if ($file && !unlink($file)) {
        error_log('NMStudio could not remove media file: ' . $path);
    }
}

function app_ffmpeg_path(): string
{
    $configured = trim((string) getenv('NM_FFMPEG_PATH'));
    if ($configured !== '') {
        return $configured;
    }
    $windowsDefault = 'C:\\Program Files\\BlueStacks_nxt\\ffmpeg.exe';
    if (PHP_OS_FAMILY === 'Windows' && is_file($windowsDefault)) {
        return $windowsDefault;
    }
    return 'ffmpeg';
}

function app_run_media_command(array $arguments): array
{
    $descriptorSpec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($arguments, $descriptorSpec, $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('The media processor could not be started.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    return [$exitCode, trim((string) $stdout), trim((string) $stderr)];
}

function app_extract_video_audio(string $videoPath, string $audioPath): void
{
    [$exitCode, , $stderr] = app_run_media_command([
        app_ffmpeg_path(),
        '-y',
        '-v',
        'error',
        '-i',
        $videoPath,
        '-vn',
        '-map',
        '0:a:0',
        '-c:a',
        'flac',
        '-b:a',
        '0',
        '-f',
        'flac',
        $audioPath,
    ]);
    if ($exitCode !== 0 || !is_file($audioPath) || filesize($audioPath) < 1) {
        throw new RuntimeException('The video has no readable audio track or audio extraction failed: ' . $stderr);
    }
}

function app_extract_video_thumbnail(string $videoPath, string $thumbnailPath): void
{
    [$exitCode, , $stderr] = app_run_media_command([
        app_ffmpeg_path(),
        '-y',
        '-v',
        'error',
        '-ss',
        '0',
        '-i',
        $videoPath,
        '-frames:v',
        '1',
        '-vf',
        'scale=640:-2',
        $thumbnailPath,
    ]);
    if ($exitCode !== 0 || !is_file($thumbnailPath) || filesize($thumbnailPath) < 1) {
        throw new RuntimeException('A video thumbnail could not be generated: ' . $stderr);
    }
}
