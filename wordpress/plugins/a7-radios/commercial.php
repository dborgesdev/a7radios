<?php
namespace A7Radios;
defined('ABSPATH') || exit;

function commercial_table(string $kind): string {
    global $wpdb;
    return $wpdb->prefix . 'a7r_' . $kind;
}

function migrate_commercial(): void {
    if ((string) get_option('a7r_commercial_schema') === '1') return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $plans = commercial_table('plans');
    $features = commercial_table('features');
    $mail = commercial_table('feature_mail');
    dbDelta("CREATE TABLE $plans (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        name varchar(120) NOT NULL,
        description text NOT NULL,
        cents bigint unsigned NOT NULL,
        duration int unsigned NOT NULL,
        unit varchar(6) NOT NULL,
        benefits text NOT NULL,
        priority int unsigned NOT NULL DEFAULT 0,
        active tinyint NOT NULL DEFAULT 0,
        recommended tinyint NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY listing (active,priority,id)
    ) ENGINE=InnoDB $charset;");
    dbDelta("CREATE TABLE $features (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        radio_id bigint unsigned NOT NULL,
        radio_name varchar(120) NOT NULL,
        owner_id bigint unsigned NOT NULL,
        plan_id bigint unsigned DEFAULT NULL,
        plan_snapshot text NOT NULL,
        cents bigint unsigned DEFAULT NULL,
        starts bigint unsigned NOT NULL,
        ends bigint unsigned DEFAULT NULL,
        closed bigint unsigned DEFAULT NULL,
        previous_id bigint unsigned DEFAULT NULL,
        created bigint unsigned NOT NULL,
        administrator bigint unsigned NOT NULL,
        notes text NOT NULL,
        baseline bigint unsigned DEFAULT NULL,
        observed bigint unsigned DEFAULT NULL,
        last_count bigint unsigned DEFAULT NULL,
        last_observed bigint unsigned DEFAULT NULL,
        metric_invalid tinyint NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY station (radio_id,closed,starts,ends),
        KEY owner (owner_id,radio_id,id),
        KEY plan (plan_id),
        KEY starts (closed,starts,id),
        KEY ends (closed,ends,id),
        KEY renewal (previous_id,closed,starts)
    ) ENGINE=InnoDB $charset;");
    dbDelta("CREATE TABLE $mail (
        feature_id bigint unsigned NOT NULL,
        event varchar(16) NOT NULL,
        recipient varchar(12) NOT NULL,
        attempts tinyint unsigned NOT NULL DEFAULT 0,
        next_attempt bigint unsigned NOT NULL,
        status varchar(12) NOT NULL DEFAULT 'pending',
        PRIMARY KEY  (feature_id,event,recipient),
        KEY queue (status,next_attempt)
    ) ENGINE=InnoDB $charset;");
    foreach ([$plans, $features, $mail] as $name) {
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($name))) !== $name) return;
    }
    update_option('a7r_commercial_schema', '1', false);
}

function phone_number(string $input): ?string {
    if (!preg_match('/^\+?[0-9 ().-]{8,32}$/D', trim($input))) return null;
    $digits = preg_replace('/\D/', '', $input);
    return preg_match('/^[1-9][0-9]{7,14}$/D', $digits) ? '+' . $digits : null;
}

function commercial_settings(): array {
    return (array) get_option('a7r_commercial', []) + [
        'phone' => '+5543998461977', 'limit' => 30, 'notice' => 5,
        'banner' => true, 'owner_metrics' => false, 'mail_metrics' => false,
    ];
}

function commercial_public(): array {
    global $wpdb;
    $settings = commercial_settings();
    $table = commercial_table('plans');
    $rows = $wpdb->get_results("SELECT id,name,description,cents,duration,unit,benefits,recommended FROM $table WHERE active=1 ORDER BY priority,id", ARRAY_A);
    return ['banner' => (bool) $settings['banner'], 'phone' => ltrim($settings['phone'], '+'),
        'plans' => array_map(static fn($p) => [
            'id' => (int) $p['id'], 'name' => $p['name'], 'description' => $p['description'],
            'price' => commercial_price($p['cents']), 'duration' => commercial_duration($p),
            'benefits' => array_values(array_filter(explode("\n", $p['benefits']))), 'recommended' => (bool) $p['recommended'],
        ], $rows)];
}

function commercial_price($cents): string {
    return 'R$ ' . number_format((int) $cents / 100, 2, ',', '.');
}

function commercial_duration(array $plan): string {
    $duration = (int) $plan['duration'];
    return $duration . ' ' . ($plan['unit'] === 'months' ? ($duration === 1 ? 'mês' : 'meses') : ($duration === 1 ? 'dia' : 'dias'));
}

function commercial_whatsapp(string $message, ?string $phone = null): string {
    return 'https://wa.me/' . ltrim($phone ?? commercial_settings()['phone'], '+') . '?text=' . rawurlencode($message);
}

function commercial_date(string $value): ?\DateTimeImmutable {
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, wp_timezone());
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

function commercial_end(\DateTimeImmutable $start, array $plan): \DateTimeImmutable {
    // Calendar arithmetic starts from a date, independent of DST offsets.
    $start = new \DateTimeImmutable($start->format('Y-m-d'), new \DateTimeZone('UTC'));
    $n = (int) $plan['duration'];
    if ($plan['unit'] === 'days') return new \DateTimeImmutable($start->modify("+$n days")->format('Y-m-d'), wp_timezone());
    $month = $start->modify('first day of this month')->modify("+$n months");
    $anniversary = $month->setDate((int) $month->format('Y'), (int) $month->format('m'), min((int) $start->format('j'), (int) $month->format('t')));
    return new \DateTimeImmutable($anniversary->format('Y-m-d'), wp_timezone());
}

function commercial_days_left(int $now, int $end): int {
    $today = new \DateTimeImmutable(wp_date('Y-m-d', $now), new \DateTimeZone('UTC'));
    $last = new \DateTimeImmutable(wp_date('Y-m-d', $end - 1), new \DateTimeZone('UTC'));
    return (int) $today->diff($last)->days;
}

function commercial_expiry(array $item): ?string {
    return $item['ends'] ? wp_date('d/m/Y', (int) $item['ends'] - 1) : null;
}

function commercial_status(array $item, int $now): string {
    if ($item['closed'] !== null) return 'Encerrado';
    if ($item['starts'] > $now) return 'Agendado';
    if ($item['ends'] !== null && $item['ends'] <= $now) return 'Vencido';
    if ($item['ends'] !== null && $item['ends'] <= commercial_notice_until($now)) return 'Próximo do vencimento';
    return 'Ativo';
}

function commercial_notice_until(int $now): int {
    $days = (int) commercial_settings()['notice'];
    $today = commercial_date(wp_date('Y-m-d', $now));
    return commercial_end($today, ['duration' => $days + 1, 'unit' => 'days'])->getTimestamp();
}

function featured_radios(): array {
    global $wpdb;
    $features = commercial_table('features');
    $catalog = table();
    $now = time();
    $ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT r.id FROM $features f
        JOIN $catalog r ON r.id=f.radio_id AND r.status='approved'
        WHERE f.closed IS NULL AND f.starts<=%d AND (f.ends IS NULL OR f.ends>%d)", $now, $now));
    if (!$ids) return [];
    shuffle($ids);
    $ids = array_slice($ids, 0, commercial_settings()['limit']);
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    $now = time();
    $rows = $wpdb->get_results($wpdb->prepare("SELECT r.* FROM $catalog r WHERE r.status='approved' AND r.id IN ($placeholders)
        AND EXISTS (SELECT 1 FROM $features f WHERE f.radio_id=r.id AND f.closed IS NULL AND f.starts<=%d AND (f.ends IS NULL OR f.ends>%d))",
        ...[...$ids, $now, $now]), OBJECT_K);
    $result = [];
    foreach ($ids as $id) {
        if (isset($rows[$id])) $result[] = public_radio((array) $rows[$id]);
    }
    return $result;
}

function commercial_catalog_status(array $ids): array {
    if (!$ids) return [];
    global $wpdb;
    $table = commercial_table('features');
    $now = time();
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    $rows = $wpdb->get_results($wpdb->prepare("SELECT radio_id,id,starts,ends,closed,plan_id FROM $table
        WHERE radio_id IN ($placeholders) AND closed IS NULL AND (ends IS NULL OR ends>%d)
        ORDER BY starts,id", ...[...$ids, $now]), OBJECT_K);
    return array_map(static fn($row) => (array) $row, $rows);
}

function owner_features(): array {
    global $wpdb;
    $catalog = table();
    $features = commercial_table('features');
    $owner = get_current_user_id();
    $now = time();
    $rows = $wpdb->get_results($wpdb->prepare("SELECT r.*, f.id AS feature_id,f.starts,f.ends,f.closed,f.plan_id,
        f.plan_snapshot,f.baseline,f.observed,f.last_count,f.last_observed,f.metric_invalid FROM $catalog r
        LEFT JOIN $features f ON f.id=(SELECT x.id FROM $features x WHERE x.radio_id=r.id AND x.owner_id=r.owner
            ORDER BY CASE WHEN x.closed IS NULL AND x.starts<=%d AND (x.ends IS NULL OR x.ends>%d) THEN 0
                WHEN x.closed IS NULL AND x.starts>%d THEN 1 ELSE 2 END,
            CASE WHEN x.closed IS NULL AND x.starts>%d THEN x.starts END ASC,
            LEAST(x.starts,COALESCE(x.closed,x.starts)) DESC,x.id DESC LIMIT 1)
        WHERE r.owner=%d ORDER BY r.id DESC", $now, $now, $now, $now, $owner), ARRAY_A);
    $settings = commercial_settings();
    return array_map(static function ($row) use ($now, $settings) {
        $radio = own_radio($row) + ['publishedName' => $row['published_name'] ?: null];
        $active = $row['feature_id'] && $row['closed'] === null && $row['starts'] <= $now && ($row['ends'] === null || $row['ends'] > $now);
        $bounded = $active && $row['ends'] !== null;
        $remaining = $bounded ? commercial_days_left($now, (int) $row['ends']) : null;
        return ['radio' => $radio, 'feature' => !$row['feature_id'] ? null : [
            'status' => $active && !$row['plan_id'] ? 'Cortesia ativa' : commercial_status($row, $now),
            'plan' => json_decode($row['plan_snapshot'], true)['name'] ?? 'Cortesia',
            'starts' => wp_date('d/m/Y', (int) $row['starts']), 'ends' => commercial_expiry($row),
            'metric' => $settings['owner_metrics'] ? commercial_metric($row, $now) : null,
            'renewable' => $active && (bool) $row['plan_id'],
            'closedOn' => $row['closed'] !== null ? wp_date('d/m/Y', (int) $row['closed']) : null,
            'daysRemaining' => $remaining,
            'progress' => $bounded ? (int) floor(100 * ($now - $row['starts']) / ($row['ends'] - $row['starts'])) : null,
            'metricsEnabled' => (bool) $settings['owner_metrics'],
        ]];
    }, $rows);
}

