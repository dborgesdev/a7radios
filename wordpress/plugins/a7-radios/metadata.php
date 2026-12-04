<?php
namespace A7Radios;
defined('ABSPATH') || exit;

function shoutcast_origin(string $stream): ?string {
    if (!external_url($stream)) return null;
    $parts = wp_parse_url($stream);
    if (isset($parts['query']) || isset($parts['fragment'])) return null;
    $origins = [
        'https://s04.svrdedicado.org:7038/stream' => 'https://s04.svrdedicado.org:7038',
        'https://s04.svrdedicado.org:8090/stream' => 'https://s04.svrdedicado.org:8090',
        'https://live9.livemus.com.br:27374/stream' => 'https://live9.livemus.com.br:27374',
        'https://stm1.painelaudiocast.com.br:7138/stream' => 'https://stm1.painelaudiocast.com.br:7138',
    ];
    $configured = defined('A7R_SHOUTCAST_ORIGINS') && is_array(A7R_SHOUTCAST_ORIGINS) ? A7R_SHOUTCAST_ORIGINS : [];
    $key = 'https://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '') . ($parts['path'] ?? '');
    $origin = ($configured + $origins)[$key] ?? null;
    if (!is_string($origin) || !external_url($origin)
        || !preg_match('~^https://[a-z][a-z0-9.-]+(?::[0-9]{1,5})?$~D', $origin)) return null;
    return $origin;
}

function fetch_shoutcast_title(string $origin): ?string {
    if (!function_exists('curl_init')) return null;
    $host = wp_parse_url($origin, PHP_URL_HOST);
    $port = wp_parse_url($origin, PHP_URL_PORT) ?: 443;
    $addresses = @gethostbynamel($host);
    if (!$addresses || array_filter($addresses, static fn($ip) => !public_ip($ip))) return null;

    $curl = curl_init($origin . '/stats?json=1');
    if (!$curl) return null;
    $body = '';
    $options = [
        CURLOPT_RESOLVE => ["$host:$port:" . implode(',', $addresses)],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROXY => '',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT_MS => 2000,
        CURLOPT_TIMEOUT_MS => 3500,
        CURLOPT_MAXFILESIZE => 8192,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 8192) return 0;
            $body .= $chunk;
            return strlen($chunk);
        },
    ];
    if (!curl_setopt_array($curl, $options) || !curl_exec($curl)
        || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) return null;
    // Some SHOUTcast servers emit legacy bytes in otherwise valid JSON statistics.
    $payload = json_decode($body, true, 8, JSON_INVALID_UTF8_SUBSTITUTE);
    $title = $payload['songtitle'] ?? null;
    if (!is_string($title)) return null;
    $title = trim(wp_html_excerpt(sanitize_text_field($title), 180));
    return $title === '' ? null : $title;
}

function radio_metadata(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
    global $wpdb;
    if (!permit('metadata', ip(), 60, 60)) return err('Limite de consultas atingido.', 429);
    $row = row_by_id((int) $request->get_url_params()['id']);
    if (!$row || $row['status'] !== 'approved') return err('Rádio indisponível.', 404);
    $origin = shoutcast_origin(state($row)['published']['streamUrl'] ?? '');
    if (!$origin) return new \WP_REST_Response(null, 204);

    $key = 'a7r_md_' . md5($origin);
    $cached = get_transient($key);
    if ($cached === false) {
        // A cache miss never queues multiple PHP workers behind an upstream request.
        $lock = md5($wpdb->options . ':' . $key);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) {
            return err('Metadados em atualização.', 503);
        }
        try {
            // Bypass this request's local options cache when another worker may have populated it.
            if (!wp_using_ext_object_cache()) {
                wp_cache_delete('_transient_' . $key, 'options');
                wp_cache_delete('_transient_timeout_' . $key, 'options');
                wp_cache_delete('notoptions', 'options');
            }
            $cached = get_transient($key);
            if ($cached === false) {
                $cached = ['title' => fetch_shoutcast_title($origin)];
                set_transient($key, $cached, $cached['title'] === null ? 120 : 30);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
    $response = $cached['title'] === null ? new \WP_REST_Response(null, 204) : new \WP_REST_Response($cached);
    $response->header('X-A7-Metadata-Source', $origin);
    return $response;
}
