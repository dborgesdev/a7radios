<?php
namespace A7Radios;
defined('ABSPATH') || exit;

function shoutcast_origin(string $stream): ?string {
    return shoutcast_source($stream)['origin'] ?? null;
}

function shoutcast_source(string $stream): ?array {
    if (!external_url($stream)) return null;
    $parts = wp_parse_url($stream);
    if (isset($parts['fragment'])) return null;
    $host = strtolower($parts['host']);
    if ($host === 'stream.zeno.fm') return null;
    $origin = 'https://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
    $path = $parts['path'] ?? '/';
    $query = $parts['query'] ?? '';
    $configured = defined('A7R_SHOUTCAST_ORIGINS') && is_array(A7R_SHOUTCAST_ORIGINS) ? A7R_SHOUTCAST_ORIGINS : [];
    $override = $configured[$origin . ($parts['path'] ?? '') . ($query !== '' ? '?' . $query : '')] ?? null;

    // Infer only from conventional audio routes. Other mounts may use an explicit mapping.
    $known = preg_match('~^/(?:stream(?:/([1-9][0-9]{0,5}))?/?|;(?:stream\.mp3)?)$~Di', $path, $mount)
        || ($path === '/' && isset($parts['port']) && $parts['port'] !== 443);
    if (!$known && $override === null) return null;
    $sid = $mount[1] ?? '';
    if ($query !== '') {
        if (!preg_match('/^sid=([1-9][0-9]{0,5})$/D', $query, $match) || ($sid !== '' && $sid !== $match[1])) return null;
        $sid = $match[1];
    }

    $origin = $override ?? $origin;
    if (!is_string($origin) || !safe_shoutcast_origin($origin)) return null;
    return [
        'origin' => $origin,
        'endpoint' => $origin . '/stats?json=1' . ($sid !== '' ? '&sid=' . $sid : ''),
    ];
}

function safe_shoutcast_origin(string $origin): bool {
    if (!external_url($origin)
        || !preg_match('~^https://(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}(?::[0-9]{1,5})?$~D', $origin)) return false;
    $port = wp_parse_url($origin, PHP_URL_PORT) ?? 443;
    return $port === 443 || ($port >= 1024 && $port <= 65535
        && !in_array($port, [1433, 1521, 2049, 2375, 2376, 2483, 2484, 3306, 3389, 4369, 5432, 5672, 6379, 6443, 9200, 9300, 11211, 27017, 27018, 27019], true)
        && ($port < 5900 || $port > 5999));
}

function public_shoutcast_addresses(array $addresses): bool {
    foreach ($addresses as $address) {
        if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)
            || (int) strtok($address, '.') >= 224) return false;
    }
    return $addresses !== [];
}

function shoutcast_result(int $status, string $body): array {
    if (($status >= 300 && $status < 400) || in_array($status, [401, 403, 404, 405, 410], true)) {
        return ['title' => null, 'ttl' => 900];
    }
    if ($status !== 200) return ['title' => null, 'ttl' => 120];
    // Some SHOUTcast servers emit legacy bytes in otherwise valid JSON statistics.
    $payload = json_decode($body, true, 8, JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_array($payload) || !array_key_exists('songtitle', $payload)) return ['title' => null, 'ttl' => 900];
    $title = $payload['songtitle'];
    $title = is_string($title) ? trim(wp_html_excerpt(sanitize_text_field($title), 180)) : '';
    return ['title' => $title !== '' ? $title : null, 'ttl' => $title !== '' ? 30 : 120];
}

function fetch_shoutcast_stats(array $source): array {
    $origin = $source['origin'];
    if (!function_exists('curl_init') || !safe_shoutcast_origin($origin)
        || !preg_match('~^' . preg_quote($origin, '~') . '/stats\?json=1(?:&sid=[1-9][0-9]{0,5})?$~D', $source['endpoint'])) {
        return ['title' => null, 'ttl' => 900];
    }
    $host = wp_parse_url($origin, PHP_URL_HOST);
    $port = wp_parse_url($origin, PHP_URL_PORT) ?? 443;
    // Use IPv4 only and pin all addresses accepted from this lookup.
    $addresses = @gethostbynamel($host);
    if (!$addresses || !public_shoutcast_addresses($addresses)) return ['title' => null, 'ttl' => 900];

    $curl = curl_init($source['endpoint']);
    if (!$curl) return ['title' => null, 'ttl' => 120];
    $body = '';
    $options = [
        CURLOPT_RESOLVE => ["$host:$port:" . implode(',', $addresses)],
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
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
    if (!curl_setopt_array($curl, $options) || !curl_exec($curl)) {
        $oversized = in_array(curl_errno($curl), [CURLE_FILESIZE_EXCEEDED, CURLE_WRITE_ERROR], true);
        return ['title' => null, 'ttl' => $oversized ? 900 : 120];
    }
    return shoutcast_result((int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body);
}

function radio_metadata(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
    global $wpdb;
    if (!permit('metadata', ip(), 60, 60)) return err('Limite de consultas atingido.', 429);
    $row = row_by_id((int) $request->get_url_params()['id']);
    if (!$row || $row['status'] !== 'approved') return err('Rádio indisponível.', 404);
    $source = shoutcast_source(state($row)['published']['streamUrl'] ?? '');
    if (!$source) return new \WP_REST_Response(null, 204);

    $key = 'a7r_md_' . md5($source['endpoint']);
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
                $result = fetch_shoutcast_stats($source);
                $cached = ['title' => $result['title'], 'retryAt' => time() + $result['ttl']];
                set_transient($key, $cached, $result['ttl']);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
    $response = $cached['title'] === null ? new \WP_REST_Response(null, 204) : new \WP_REST_Response(['title' => $cached['title']]);
    $response->header('X-A7-Metadata-Source', $source['origin']);
    if ($cached['title'] === null) $response->header('Retry-After', (string) max(1, $cached['retryAt'] - time()));
    return $response;
}
