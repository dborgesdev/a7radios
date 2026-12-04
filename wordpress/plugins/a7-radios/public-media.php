<?php
namespace A7Radios;
defined('ABSPATH') || exit;

const PUBLIC_MEDIA_PATH = '/a7-radio-images';
const PUBLIC_MEDIA_RULE = 'RewriteRule ^a7-radio-images/[1-9][0-9]*-[a-f0-9]{48}(?:\.png|-(?:64|128|192|256|384|512)\.webp)$ - [L]';
const PUBLIC_MEDIA_SIZES = [64, 128, 192, 256, 384, 512];

function static_media_enabled(): bool {
    return defined('A7R_STATIC_MEDIA') && A7R_STATIC_MEDIA === true;
}

function lossless_webp_available(): bool {
    return function_exists('imagewebp') && defined('IMG_WEBP_LOSSLESS');
}

function public_media_dir(): ?string {
    static $directory;
    if ($directory !== null) return $directory ?: null;
    $directory = '';
    $root = realpath(frontend_dir());
    $private = private_dir();
    if (!$root || !$private) return null;
    if (wp_normalize_path($private) !== wp_normalize_path($root) . '/app/wp-content/a7-radios-media') return null;
    $rules = @file_get_contents($root . '/.htaccess');
    $lines = is_string($rules) ? array_map('trim', explode("\n", $rules)) : [];
    if (!in_array(PUBLIC_MEDIA_RULE, $lines, true)
        || !in_array('RewriteRule ^a7-radio-images(?:/|$) - [F,NC]', $lines, true)) return null;
    $path = wp_normalize_path($root) . PUBLIC_MEDIA_PATH;
    if (!is_dir($path) && !is_link($path)) @mkdir($path, 0755);
    $real = realpath($path);
    if (!$real || is_link($path) || wp_normalize_path($real) !== $path || !is_dir($path)
        || file_exists($path . '/.htaccess') || is_link($path . '/.htaccess')) return null;
    return $directory = $path;
}

function published_asset(?array $row): ?string {
    if (($row['status'] ?? '') !== 'approved') return null;
    $asset = state($row)['published']['asset'] ?? '';
    return is_string($asset) && preg_match('/^[a-f0-9]{48}$/D', $asset) ? $asset : null;
}

function public_media_url(int $id, string $asset, int $size = 512): string {
    if (!preg_match('/^[a-f0-9]{48}$/D', $asset)) return origin() . '/a7-logo.webp';
    if (!static_media_enabled()) return origin() . '/app/wp-json/a7-radios/v1/images/' . $id . '/' . $asset;
    $variants = public_media_variants($id, $asset);
    if ($variants) return $variants[$size] ?? $variants[512];
    $name = "/$id-$asset.png";
    $dir = public_media_dir();
    return origin() . ($dir && is_file($dir . $name) && !is_link($dir . $name) ? PUBLIC_MEDIA_PATH . $name : '/a7-logo.webp');
}

function media_srcset(array $variants, array $sizes): string {
    $candidates = [];
    foreach ($sizes as $size) {
        if (isset($variants[$size])) $candidates[] = $variants[$size] . " {$size}w";
    }
    return implode(', ', $candidates);
}

function public_media_variants(int $id, string $asset): array {
    if (!static_media_enabled() || !preg_match('/^[a-f0-9]{48}$/D', $asset)) return [];
    $dir = public_media_dir();
    if (!$dir || !is_file("$dir/$id-$asset-512.webp") || is_link("$dir/$id-$asset-512.webp")) return [];
    $urls = [];
    foreach (PUBLIC_MEDIA_SIZES as $size) {
        $name = "/$id-$asset-$size.webp";
        if (is_file($dir . $name) && !is_link($dir . $name)) $urls[$size] = origin() . PUBLIC_MEDIA_PATH . $name;
    }
    return $urls;
}

function with_public_media_lock(int $id, callable $operation): mixed {
    global $wpdb;
    $lock = md5(table() . ':public-media:' . $id);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) return false;
    try {
        return $operation();
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function revoke_public_media(string $directory, int $id): bool {
    $files = glob("$directory/$id-*", GLOB_ERR);
    if ($files === false) return false;
    foreach ($files as $file) {
        if (preg_match('/^[1-9][0-9]*-[a-f0-9]{48}(?:\.png|-(?:64|128|192|256|384|512)\.webp)$/D', basename($file))
            && !@unlink($file)) return false;
    }
    return true;
}

function publish_media_copy(string $directory, int $id, ?string $asset): bool {
    if ($asset === null) return true;
    $private = private_dir();
    $source = "$private/$asset.png";
    if (!$private || is_link($source) || !is_file($source)
        || (@stat($private)['dev'] ?? null) !== (@stat($directory)['dev'] ?? null)) return false;
    $prefix = "$directory/$id-$asset";
    $webp = lossless_webp_available();
    if ($webp) {
        $missing = array_filter(PUBLIC_MEDIA_SIZES, static fn($size) => !is_file("$prefix-$size.webp") || is_link("$prefix-$size.webp"));
        if (!$missing) return true;
    } elseif (is_file("$prefix.png") && !is_link("$prefix.png")) {
        return true;
    }
    [$width, $height, $type] = @getimagesize($source) ?: [0, 0, 0];
    if ($type !== IMAGETYPE_PNG || $width !== 512 || $height !== 512) return false;

    if ($webp && publish_webp_variants($source, $private, $prefix, $missing)) return true;

    $fallback = is_file("$prefix.png") && !is_link("$prefix.png")
        || write_public_media($private, "$prefix.png", static fn($file) => @copy($source, $file));
    // Report an encoding failure even when the approved PNG remains available.
    return $fallback && !$webp;
}

function publish_webp_variants(string $source, string $private, string $prefix, array $sizes, int $mode = 0644): bool {
    [$width, $height, $type] = @getimagesize($source) ?: [0, 0, 0];
    if ($width !== 512 || $height !== 512 || $type !== IMAGETYPE_PNG) return false;
    $original = @imagecreatefrompng($source);
    if (!$original || !imagepalettetotruecolor($original)) return false;
    imagealphablending($original, false);
    imagesavealpha($original, true);
    foreach ($sizes as $size) {
        $variant = $original;
        if ($size !== 512) {
            $variant = imagecreatetruecolor($size, $size);
            imagealphablending($variant, false);
            imagesavealpha($variant, true);
            if (!imagecopyresampled($variant, $original, 0, 0, 0, 0, $size, $size, 512, 512)) return false;
        }
        if (!write_public_media($private, "$prefix-$size.webp", static function ($file) use ($variant, $size) {
            if (!@imagewebp($variant, $file, IMG_WEBP_LOSSLESS)) return false;
            [$width, $height, $type] = @getimagesize($file) ?: [0, 0, 0];
            return $width === $size && $height === $size && $type === IMAGETYPE_WEBP;
        }, $mode)) return false;
    }
    return true;
}

function write_public_media(string $private, string $destination, callable $write, int $mode = 0644): bool {
    $temporary = "$private/" . bin2hex(random_bytes(24)) . '.tmp';
    try {
        return $write($temporary) && @chmod($temporary, $mode) && @rename($temporary, $destination);
    } finally {
        if (is_file($temporary)) @unlink($temporary);
    }
}

function reconcile_public_media(int $after, int $limit): array {
    global $wpdb;
    $table = table();
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT id FROM $table WHERE id > %d ORDER BY id LIMIT %d", $after, $limit
    ));
    if ($wpdb->last_error) return ['cursor' => $after, 'failed' => 1, 'queryFailed' => true];
    $failed = 0;
    foreach ($ids as $id) {
        $id = (int) $id;
        $ok = with_public_media_lock($id, static function () use ($id) {
            global $wpdb;
            $row = row_by_id($id);
            if ($wpdb->last_error) return false;
            if (!$row) return true;
            $published = published_asset($row);
            $draft = state($row)['revision']['fields']['asset'] ?? '';
            $public_ok = !$published || (($directory = public_media_dir()) && publish_media_copy($directory, $id, $published));
            $private_ok = !$draft || $draft === $published || prepare_private_thumbnail($draft);
            return $public_ok && $private_ok;
        });
        if (!$ok) {
            $failed++;
            error_log("A7 Radios: static image reconciliation failed for radio $id");
        }
    }
    return ['cursor' => count($ids) === $limit ? (int) end($ids) : 0, 'failed' => $failed, 'queryFailed' => false];
}

add_action('a7r_cleanup_limits', static function () {
    if (!static_media_enabled()) return;
    $batch = reconcile_public_media((int) get_option('a7r_media_cursor'), 100);
    update_option('a7r_media_cursor', $batch['cursor'], false);
});

if (defined('WP_CLI') && WP_CLI) {
    \WP_CLI::add_command('a7-radios migrate-images', static function () {
        if (!static_media_enabled()) \WP_CLI::error('Habilite A7R_STATIC_MEDIA antes da migração.');
        if (!public_media_dir()) \WP_CLI::error('Confira a pasta de mídia e as regras da raiz.');
        $cursor = 0;
        $failed = 0;
        do {
            $batch = reconcile_public_media($cursor, 100);
            if ($batch['queryFailed']) \WP_CLI::error('Falha na consulta de mídias aprovadas. Execute novamente após verificar o banco.');
            $cursor = $batch['cursor'];
            $failed += $batch['failed'];
        } while ($cursor);
        if ($failed) \WP_CLI::error("Falhas em $failed rádios. Confira os IDs no log PHP e execute novamente.");
        \WP_CLI::success('Imagens aprovadas reconciliadas.');
    });
}
