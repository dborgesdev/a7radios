<?php
/**
 * Plugin Name: A7 — captura de recuperação local
 */
if (!defined('ABSPATH') || wp_get_environment_type() !== 'local') return;
add_filter('pre_wp_mail', static function ($send, array $message) {
    $to = $message['to'];
    if (is_array($to)) $to = reset($to);
    $path = dirname(rtrim(ABSPATH, '/\\'), 2) . '/mail';
    if (defined('A7Radios\\CONTACT_EMAIL') && $to === \A7Radios\CONTACT_EMAIL) {
        if (str_contains($message['message'], '[DEMO falha do transporte]')) return false;
        if (!is_dir($path) && !wp_mkdir_p($path)) return false;
        return file_put_contents($path . '/contact.ndjson', wp_json_encode($message) . "\n", FILE_APPEND | LOCK_EX) !== false;
    }
    if (!is_string($to) || !str_ends_with($to, '@example.test')) return false;
    if (!is_dir($path) && !wp_mkdir_p($path)) return false;
    if (in_array('Reply-To: a7radios@gmail.com', (array) $message['headers'], true)) {
        if (str_contains($message['message'], '[DEMO falha de moderação]')) {
            $marker = $path . '/failed-' . hash('sha256', $message['message']);
            $first = @fopen($marker, 'x');
            if ($first) {
                fclose($first);
                return false;
            }
        }
        return file_put_contents($path . '/moderation.ndjson', wp_json_encode($message) . "\n", FILE_APPEND | LOCK_EX) !== false;
    }
    return file_put_contents($path . '/' . hash('sha256', strtolower($to)) . '.txt', $message['message'], LOCK_EX) !== false;
}, 10, 2);
