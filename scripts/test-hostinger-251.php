<?php
// Point this regression test at a disposable WordPress configured for static media.
if (PHP_SAPI !== 'cli' || count($argv) !== 2) exit("Usage: php scripts/test-hostinger-251.php <path-to-local-wordpress>\n");
require rtrim($argv[1], '/\\') . '/wp-load.php';
if (wp_get_environment_type() !== 'local') exit(2);

function expect_value(mixed $expected, mixed $actual, string $label): void {
    if ($expected !== $actual) throw new RuntimeException($label . ' expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

$app = rtrim(ABSPATH, '/\\');
$root = dirname($app);
foreach ([$root, $app, null] as $document_root) {
    if ($document_root === null) unset($_SERVER['DOCUMENT_ROOT']);
    else $_SERVER['DOCUMENT_ROOT'] = $document_root;
    expect_value(realpath($root), realpath(A7Radios\frontend_dir()), 'Frontend root');
    $private = A7Radios\private_dir(true);
    expect_value(realpath(WP_CONTENT_DIR) . DIRECTORY_SEPARATOR . 'a7-radios-media', $private ? realpath($private) : null, 'Private media');
    $public = A7Radios\public_media_dir();
    expect_value(true, $public !== null && is_dir($public), 'Public media');
}
if (!defined('A7R_SHOUTCAST_ORIGINS')) {
    define('A7R_SHOUTCAST_ORIGINS', ['https://radio.example.org/custom' => 'https://stats.example.org:8443']);
}

foreach ([
    'https://s02.svrdedicado.org:7866/stream' => 'https://s02.svrdedicado.org:7866/stats?json=1',
    'https://s04.svrdedicado.org:7038/stream' => 'https://s04.svrdedicado.org:7038/stats?json=1',
    'https://radio.example.org/stream/2' => 'https://radio.example.org/stats?json=1&sid=2',
    'https://radio.example.org:9001/;stream.mp3' => 'https://radio.example.org:9001/stats?json=1',
    'https://radio.example.org:18443/?sid=3' => 'https://radio.example.org:18443/stats?json=1&sid=3',
    'https://radio.example.org/custom' => 'https://stats.example.org:8443/stats?json=1',
] as $stream => $endpoint) {
    expect_value($endpoint, A7Radios\shoutcast_source($stream)['endpoint'] ?? null, $stream);
}
foreach ([
    'http://radio.example.org/stream', 'https://radio.example.org:22/stream',
    'https://radio.example.org:3306/stream', 'https://127.0.0.1:8000/stream',
    'https://[::1]:8000/stream', 'https://user@radio.example.org/stream',
    'https://radio.internal/stream', 'https://stream.zeno.fm/abc123',
    'https://radio.example.org/stream/2?sid=3', 'https://radio.example.org/stream?url=https://radio.example.org',
    'https://radio.example.org/audio', 'https://radio.example.org/stream#fragment',
] as $stream) {
    expect_value(null, A7Radios\shoutcast_source($stream), $stream);
}
expect_value(true, A7Radios\public_shoutcast_addresses(['8.8.8.8', '1.1.1.1']), 'Global IPv4');
foreach (['127.0.0.1', '10.0.0.1', '100.64.0.1', '169.254.169.254', '192.0.2.1', '224.0.0.1', '::ffff:127.0.0.1'] as $address) {
    expect_value(false, A7Radios\public_shoutcast_addresses(['8.8.8.8', $address]), 'Mixed DNS answer ' . $address);
}
expect_value(['title' => null, 'ttl' => 900], A7Radios\fetch_shoutcast_stats([
    'origin' => 'https://radio.example.org',
    'endpoint' => 'https://radio.example.org/admin.cgi',
]), 'Unexpected stats path');
expect_value(['title' => 'Artista - Música', 'ttl' => 30], A7Radios\shoutcast_result(200, '{"songtitle":"Artista - Música"}'), 'Valid JSON');
expect_value(['title' => null, 'ttl' => 900], A7Radios\shoutcast_result(200, '<html>'), 'Incompatible service');
expect_value(['title' => null, 'ttl' => 900], A7Radios\shoutcast_result(302, ''), 'Redirect');
expect_value(['title' => null, 'ttl' => 120], A7Radios\shoutcast_result(503, ''), 'Temporary failure');
echo 'OK: raízes web/CLI, origens, portas, SID, destinos bloqueados e cache negativo.' . PHP_EOL;
