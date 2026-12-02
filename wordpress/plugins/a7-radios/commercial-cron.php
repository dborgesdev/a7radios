<?php
namespace A7Radios;
defined('ABSPATH') || exit;

add_filter('cron_schedules', static function (array $schedules): array {
    $schedules['a7r_quarter_hour'] = ['interval' => 900, 'display' => 'A7 Rádios a cada 15 minutos'];
    return $schedules;
});
add_action('init', static function (): void {
    if ((string) get_option('a7r_commercial_schema') === '1' && wp_next_scheduled('a7r_commercial_tick')) return;
    commercial_lock(static function (): void {
        migrate_commercial();
        if ((string) get_option('a7r_commercial_schema') === '1' && !wp_next_scheduled('a7r_commercial_tick')) {
            wp_schedule_event(time() + 60, 'a7r_quarter_hour', 'a7r_commercial_tick');
        }
    });
});
add_action('a7r_commercial_tick', static fn() => commercial_lock(__NAMESPACE__ . '\commercial_tick'));

function commercial_observation(array $item, mixed $count, int $now): array {
    if ($count === null || $item['starts'] > $now || ($item['ends'] !== null && $item['ends'] <= $now)) return [];
    $count = (int) $count;
    if ($item['baseline'] === null) {
        return ['baseline' => $count, 'observed' => $now, 'last_count' => $count, 'last_observed' => $now];
    }
    if ($count < (int) $item['last_count']) return ['metric_invalid' => 1];
    return ['last_count' => $count, 'last_observed' => $now];
}

function commercial_metric(array $item, int $now): ?array {
    if ($item['baseline'] === null || $item['metric_invalid']) return null;
    $live = $item['closed'] === null && ($item['ends'] === null || $item['ends'] > $now) && isset($item['visits']);
    $count = $live ? (int) $item['visits'] : (int) $item['last_count'];
    if ($count < (int) $item['last_count'] || $count < (int) $item['baseline']) return null;
    return [
        'views' => $count - (int) $item['baseline'],
        'partial' => (int) $item['observed'] > (int) $item['starts'] || (!$live && (int) $item['last_observed'] < (int) ($item['closed'] ?? $item['ends'] ?? $now)),
    ];
}

function commercial_tick(): void {
    global $wpdb;
    $features = commercial_table('features');
    $queue = commercial_table('feature_mail');
    $catalog = table();
    $now = time();
    $until = commercial_notice_until($now);
    $wpdb->query($wpdb->prepare("UPDATE $features f JOIN $catalog r ON r.id=f.radio_id
        SET f.observed=COALESCE(f.observed,%d),f.baseline=COALESCE(f.baseline,r.visits),
        f.metric_invalid=IF(r.visits<f.last_count,1,f.metric_invalid),f.last_count=r.visits,f.last_observed=%d
        WHERE f.closed IS NULL AND f.starts<=%d AND (f.ends IS NULL OR f.ends>%d)", $now, $now, $now, $now));

    $events = [
        'activation' => $wpdb->prepare("f.previous_id IS NULL AND f.closed IS NULL AND f.starts<=%d AND (f.ends IS NULL OR f.ends>%d)", $now, $now),
        'renewal' => 'f.previous_id IS NOT NULL AND f.closed IS NULL',
        'notice' => $wpdb->prepare("f.closed IS NULL AND f.starts<=%d AND f.ends>%d AND f.ends<=%d", $now, $now, $until),
        'expired' => $wpdb->prepare("f.closed IS NULL AND f.ends<=%d", $now),
    ];
    foreach ($events as $event => $where) {
        foreach (in_array($event, ['notice', 'expired'], true) ? ['owner', 'admin'] : ['owner'] as $recipient) {
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $queue (feature_id,event,recipient,next_attempt)
                SELECT f.id,%s,%s,%d FROM $features f
                WHERE $where AND NOT EXISTS (SELECT 1 FROM $queue q WHERE q.feature_id=f.id AND q.event=%s AND q.recipient=%s)
                ORDER BY f.id LIMIT 100", $event, $recipient, $now, $event, $recipient));
        }
    }
    $pending = $wpdb->get_results($wpdb->prepare("SELECT q.*,f.*,r.slug,r.status AS radio_status,r.visits,
        EXISTS (SELECT 1 FROM $features x WHERE x.previous_id=f.id AND x.starts=f.ends AND x.closed IS NULL) AS renewed
        FROM $queue q JOIN $features f ON f.id=q.feature_id LEFT JOIN $catalog r ON r.id=f.radio_id
        WHERE q.status='pending' AND q.next_attempt<=%d ORDER BY q.next_attempt,q.feature_id LIMIT 30", $now), ARRAY_A);
    cache_users(array_values(array_unique(array_column($pending, 'owner_id'))));
    $include_metrics = (bool) commercial_settings()['mail_metrics'];
    $previous = [];
    if ($include_metrics) {
        $previous_ids = array_values(array_unique(array_filter(array_map(
            static fn($row) => $row['event'] === 'renewal' ? $row['previous_id'] : null, $pending
        ))));
        if ($previous_ids) {
            $ids = implode(',', array_fill(0, count($previous_ids), '%d'));
            $previous = $wpdb->get_results($wpdb->prepare("SELECT * FROM $features WHERE id IN ($ids)", ...$previous_ids), OBJECT_K);
        }
    }
    foreach ($pending as $item) {
        $key = ['feature_id' => $item['feature_id'], 'event' => $item['event'], 'recipient' => $item['recipient']];
        $event = $item['event'];
        $renewed = in_array($event, ['notice', 'expired'], true) && $item['renewed'];
        $owner = get_userdata((int) $item['owner_id']);
        $address = $item['recipient'] === 'admin' ? get_option('admin_email') : ($owner->user_email ?? '');
        $stale = ($event === 'notice' || $event === 'activation') && $item['ends'] !== null && $item['ends'] <= $now;
        if (!$address || $renewed || $stale || $item['closed'] !== null || ($event !== 'expired' && $item['radio_status'] !== 'approved')) {
            $wpdb->update($queue, ['status' => 'cancelled'], $key);
            continue;
        }
        $attempt = (int) $item['attempts'] + 1;
        // Reserve the attempt before SMTP. An interrupted attempt is visible for manual review.
        if (!$wpdb->update($queue, ['status' => 'sending', 'attempts' => $attempt], $key)) continue;
        $parent = (array) ($previous[$item['previous_id']] ?? []);
        $metric_from_previous = $parent && $parent['owner_id'] === $item['owner_id']
            ? commercial_metric($parent + ['visits' => $item['visits']], $now) : null;
        [$subject, $body] = commercial_email($item, $owner, $now, $metric_from_previous);
        $ok = wp_mail($address, $subject, $body, ['Content-Type: text/html; charset=UTF-8']);
        $wpdb->update($queue, [
            'status' => $ok ? 'sent' : ($attempt < 3 ? 'pending' : 'failed'),
            'next_attempt' => $now + HOUR_IN_SECONDS * $attempt,
        ], $key);
    }
}

function commercial_email(array $item, \WP_User|false $owner, int $now, ?array $previous_metric = null): array {
    $radio = $item['radio_name'];
    $expiry = commercial_expiry($item);
    $plan = json_decode($item['plan_snapshot'], true)['name'] ?? 'Cortesia';
    $start = wp_date('d/m/Y', (int) $item['starts']);
    $logo = origin() . '/a7-logo.png';
    $button = static function (string $url, string $label, bool $primary = true): string {
        $color = $primary ? '#a81f38' : '#352734';
        return '<p style="margin:12px 0"><a target="_blank" rel="noopener noreferrer" style="display:inline-block;background:' .
            $color . ';color:#ffffff;padding:12px 18px;border-radius:6px;font-weight:bold;text-decoration:none" href="' .
            esc_url($url) . '">' . esc_html($label) . '</a></p>';
    };
    $event = $item['event'];
    $admin = $item['recipient'] === 'admin';
    $subject = match ($event) {
        'activation' => 'Sua rádio está em destaque no A7 Rádios!',
        'renewal' => 'Destaque da sua rádio renovado com sucesso',
        'notice' => $admin ? "Destaque próximo do vencimento — $radio" : 'O destaque da sua rádio vence em breve',
        default => "O período de destaque terminou — $radio",
    };
    $intro = match ($event) {
        'activation' => 'Sua emissora está elegível para a seção de rádios sugeridas. A exibição é rotativa quando há mais emissoras do que posições disponíveis.',
        'renewal' => (int) $item['starts'] > $now ? 'A renovação foi registrada. O novo período começa na data indicada abaixo.' : 'A renovação foi registrada para o período indicado abaixo.',
        'notice' => 'A vigência atual termina no último dia de exibição indicado abaixo.',
        default => 'O período de destaque terminou. A rádio permanece disponível no catálogo enquanto estiver publicada.',
    };
    $body = '<p>' . esc_html($intro) . '</p>';
    $details = ['Emissora' => $radio, 'Plano' => $plan, 'Início' => $start, 'Último dia de exibição' => $expiry ?? 'Sem prazo'];
    if ($event === 'renewal' && $item['plan_id']) $details['Valor registrado'] = commercial_price($item['cents']);
    $body .= '<table role="presentation" width="100%" cellpadding="15" cellspacing="0" style="background:#f8f1f3;border-left:3px solid #b52b43"><tr><td>';
    foreach ($details as $label => $value) $body .= '<p style="margin:0 0 6px"><strong>' . esc_html($label) . '</strong> · ' . esc_html($value) . '</p>';
    $body .= '</td></tr></table>';
    if ($event === 'notice') {
        $days = commercial_days_left($now, (int) $item['ends']);
        $body .= '<p>' . esc_html($days === 0 ? 'Vence hoje.' : ($days === 1 ? 'Falta 1 dia.' : "Faltam $days dias.")) . '</p>';
    }
    if ($admin) {
        $phone = $owner ? get_user_meta($owner->ID, 'a7r_whatsapp', true) : '';
        $body .= '<p>' . esc_html(implode(' · ', array_filter([$owner->display_name ?? '', $owner->user_email ?? '', $phone,
            $item['plan_id'] ? commercial_price($item['cents']) : '']))) . '</p>';
        if ($phone) $body .= $button(commercial_whatsapp("Olá! Podemos conversar sobre o destaque da rádio $radio?", $phone), 'Contatar proprietário');
        $body .= $button(admin_url('admin.php?page=a7r-features&id=' . $item['id']), 'Gerenciar destaque');
    } else {
        $can_renew = $item['plan_id'] && in_array($event, ['notice', 'expired'], true);
        if ($can_renew) {
            $body .= $button(commercial_whatsapp("Olá! Sou responsável pela rádio $radio, cadastrada no A7 Rádios. Gostaria de renovar o destaque da minha emissora. Plano atual: $plan. Último dia de exibição: $expiry."), 'Renovar pelo WhatsApp');
        }
        $show_radio = $event === 'activation' && $item['slug'];
        if ($show_radio) $body .= $button(radio_url($item['slug']), 'Ver minha rádio');
        $body .= $button(origin() . '/painel/destaques/', 'Abrir painel', !$can_renew && !$show_radio);
        if (commercial_settings()['mail_metrics']) {
            $metric = match ($event) {
                'renewal' => $previous_metric,
                'notice', 'expired' => commercial_metric($item, $now),
                default => null,
            };
            if ($metric) {
                $body .= '<p>Visualizações da página durante o destaque' . ($event === 'renewal' ? ' anterior' : '') .
                    ': ' . esc_html(number_format_i18n($metric['views'])) . ($metric['partial'] ? ' (parcial)' : '') . '</p>';
            }
        }
    }
    $safe_logo = esc_url($logo);
    $title = esc_html($subject);
    $html = <<<HTML
<!doctype html>
<html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>$title</title></head>
<body style="margin:0;background:#f2eff0;color:#231a21;font:16px/1.55 Arial,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f2eff0"><tr><td align="center" style="padding:18px 10px">
<!--[if mso]><table role="presentation" width="600"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:600px">
<tr><td bgcolor="#151218" style="padding:22px;color:#ffffff;border-bottom:3px solid #bb2845">
<img src="$safe_logo" width="196" alt="A7 Rádios On-Line" style="display:block;max-width:100%;height:auto;color:#ffffff">
</td></tr>
<tr><td style="padding:24px"><h1 style="font: bold 25px/1.2 Arial,sans-serif;margin:0 0 14px">$title</h1>$body</td></tr>
<tr><td bgcolor="#f8f1f3" style="padding:18px 24px;color:#53434c;font-size:13px"><strong>A7 Rádios On-Line</strong><br>Notificação automática do módulo de destaques.</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table></body></html>
HTML;
    return [$subject, $html];
}

