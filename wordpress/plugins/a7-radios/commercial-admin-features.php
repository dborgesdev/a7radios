<?php
namespace A7Radios;
defined('ABSPATH') || exit;

function commercial_features_page(string $page): void {
    global $wpdb;
    $features = commercial_table('features');
    $catalog = table();
    $plans = commercial_table('plans');
    $id = absint($_GET['id'] ?? 0);
    $renew = absint($_GET['renew'] ?? 0);
    $now = time();
    $until = commercial_notice_until($now);
    if ($id || $renew) {
        $item = $wpdb->get_row($wpdb->prepare("SELECT * FROM $features WHERE id=%d", $id ?: $renew), ARRAY_A);
        if (!$item) { echo '<p>Destaque indisponível.</p>'; return; }
        if ($renew) commercial_feature_form($item);
        else commercial_feature_details($item, $now);
        return;
    }
    if (isset($_GET['new'])) { commercial_feature_form(); return; }
    $status = [
        'active' => $wpdb->prepare('f.closed IS NULL AND f.starts<=%d AND (f.ends IS NULL OR f.ends>%d)', $now, $now),
        'notice' => $wpdb->prepare('f.closed IS NULL AND f.starts<=%d AND f.ends>%d AND f.ends<=%d', $now, $now, $until),
        'scheduled' => $wpdb->prepare('f.closed IS NULL AND f.starts>%d', $now),
        'expired' => $wpdb->prepare('f.closed IS NULL AND f.ends<=%d', $now),
        'closed' => 'f.closed IS NOT NULL',
    ];
    $operational = $page === 'a7r-features';
    if ($operational) {
        $values = $wpdb->get_row('SELECT ' . implode(',', array_map(static fn($key, $condition) => "SUM($condition) AS $key", array_keys($status), $status)) .
            ",SUM(({$status['active']}) AND f.plan_id IS NULL) AS courtesy FROM $features f", ARRAY_A);
        echo '<div class="a7-commerce-metrics">';
        foreach (['active' => 'Ativos', 'notice' => 'Próximos do vencimento', 'scheduled' => 'Agendados', 'expired' => 'Vencidos', 'courtesy' => 'Cortesias ativas'] as $key => $label) {
            $icons = ['active' => 'yes-alt', 'notice' => 'clock', 'scheduled' => 'calendar-alt', 'expired' => 'warning', 'courtesy' => 'star-filled'];
            $filter = $key === 'courtesy' ? ['state' => 'active', 'kind' => 'courtesy'] : ['state' => $key];
            echo '<a data-tone="' . esc_attr($key) . '" href="' . esc_url(commercial_admin_link($page, $filter)) . '"><span class="dashicons dashicons-' . esc_attr($icons[$key]) . '" aria-hidden="true"></span><strong>' . esc_html(number_format_i18n((int) ($values[$key] ?? 0))) . '</strong><span>' . esc_html($label) . '</span></a>';
        }
        echo '</div>';
    }

    $q = sanitize_text_field($_GET['q'] ?? '');
    $state = sanitize_key($_GET['state'] ?? '');
    $kind = sanitize_key($_GET['kind'] ?? '');
    $from = sanitize_text_field($_GET['from'] ?? '');
    $to = sanitize_text_field($_GET['to'] ?? '');
    $plan_id = absint($_GET['plan_id'] ?? 0);
    $radio = absint($_GET['radio'] ?? 0);
    $labels = ['active' => 'Ativo', 'notice' => 'Próximo do vencimento', 'scheduled' => 'Agendado', 'expired' => 'Vencido', 'closed' => 'Encerrado'];
    $where = $status[$state] ?? ($operational ? 'f.closed IS NULL' : '1=1');
    if ($kind === 'courtesy') $where .= ' AND f.plan_id IS NULL';
    if ($kind === 'commercial') $where .= ' AND f.plan_id IS NOT NULL';
    if ($plan_id) $where .= $wpdb->prepare(' AND f.plan_id=%d', $plan_id);
    if ($radio) $where .= $wpdb->prepare(' AND f.radio_id=%d', $radio);
    if ($date = commercial_date($from)) $where .= $wpdb->prepare(' AND f.ends>%d', $date->getTimestamp());
    if ($date = commercial_date($to)) $where .= $wpdb->prepare(' AND f.ends<=%d', commercial_end($date, ['duration' => 1, 'unit' => 'days'])->getTimestamp());
    if ($q !== '') {
        $like = '%' . $wpdb->esc_like($q) . '%';
        $where .= $wpdb->prepare(' AND (f.radio_name LIKE %s OR u.display_name LIKE %s OR u.user_email LIKE %s)', $like, $like, $like);
    }
    echo '<form class="a7-commerce-form" method="get"><input type="hidden" name="page" value="' . esc_attr($page) . '"><input type="hidden" name="radio" value="' . esc_attr($radio) . '"><h2>Filtrar contratações</h2><div class="a7-commerce-fields">';
    commercial_field('Rádio ou proprietário', 'q', $q, 'search');
    echo '<label>Status<select name="state"><option value="">Todos</option>';
    foreach ($labels as $key => $label) echo '<option value="' . esc_attr($key) . '" ' . selected($state, $key, false) . '>' . esc_html($label) . '</option>';
    echo '</select></label><label>Tipo<select name="kind"><option value="">Todos</option><option value="commercial" ' .
        selected($kind, 'commercial', false) . '>Comercial</option><option value="courtesy" ' . selected($kind, 'courtesy', false) . '>Cortesia</option></select></label>';
    echo '<label>Plano<select name="plan_id"><option value="">Todos</option>';
    foreach ($wpdb->get_results("SELECT id,name FROM $plans ORDER BY priority,id", ARRAY_A) as $plan) {
        echo '<option value="' . esc_attr($plan['id']) . '" ' . selected($plan_id, $plan['id'], false) . '>' . esc_html($plan['name']) . '</option>';
    }
    echo '</select></label>';
    commercial_field('Vencimento de', 'from', $from, 'date');
    commercial_field('Vencimento até', 'to', $to, 'date');
    echo '</div><p><button class="button">Filtrar</button> <a href="' . esc_url(commercial_admin_link($page)) . '">Limpar filtros</a></p></form>';

    $current = max(1, min(100000, absint($_GET['paged'] ?? 1)));
    $join = "FROM $features f LEFT JOIN {$wpdb->users} u ON u.ID=f.owner_id";
    $total = (int) $wpdb->get_var("SELECT COUNT(*) $join WHERE $where");
    $order = $operational
        ? "CASE WHEN {$status['notice']} THEN 0 WHEN {$status['active']} THEN 1 WHEN {$status['scheduled']} THEN 2 ELSE 3 END,
           CASE WHEN {$status['notice']} THEN f.ends END, CASE WHEN {$status['scheduled']} THEN f.starts END, f.id DESC"
        : "f.id DESC";
    $rows = $wpdb->get_results($wpdb->prepare("SELECT f.*,u.display_name,r.visits,r.slug,r.status AS radio_status,r.state AS radio_state
        $join LEFT JOIN $catalog r ON r.id=f.radio_id WHERE $where ORDER BY $order LIMIT 25 OFFSET %d", ($current - 1) * 25), ARRAY_A);
    echo '<div class="a7-commerce-table"><table class="widefat striped"><thead><tr><th>Rádio</th><th>Proprietário</th><th>Plano</th><th>Valor</th><th>Início</th><th>Último dia</th><th>Status</th><th>Visualizações no período</th><th>Ações</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $metric = commercial_metric($row, $now);
        $state_label = commercial_status($row, $now);
        $link = commercial_admin_link($page, ['id' => $row['id']]);
        $tone = array_search($state_label, $labels, true) ?: 'closed';
        $logo = $row['radio_status'] === 'approved' ? state(['state' => $row['radio_state']])['published']['asset'] : '';
        $image_url = $logo ? rest_url(REST . '/images/' . $row['radio_id'] . '/' . $logo) : '';
        echo '<tr><td><div class="a7-commerce-station">' . ($image_url ? '<img class="a7-commerce-logo" loading="lazy" src="' . esc_url($image_url) . '" width="36" height="36" alt=""> ' : '') . '<div><strong>' . esc_html($row['radio_name']) . '</strong>' . ($row['radio_status'] !== 'approved' ? '<br><small>Fora do catálogo público</small>' : '') .
            '</div></div></td><td>' . esc_html($row['display_name'] ?? 'Conta indisponível') . '</td><td>' .
            esc_html(json_decode($row['plan_snapshot'], true)['name'] ?? 'Cortesia') . '</td><td>' .
            esc_html($row['plan_id'] ? commercial_price($row['cents']) : '—') . '</td><td>' .
            esc_html(wp_date('d/m/Y', (int) $row['starts'])) . '</td><td>' . esc_html(commercial_expiry($row) ?? 'Sem prazo') .
            '</td><td><span class="a7-commerce-status" data-tone="' . esc_attr($tone) . '">' . esc_html($state_label) . '</span></td><td>' .
            esc_html($metric ? number_format_i18n($metric['views']) . ($metric['partial'] ? ' (parcial)' : '') : 'Indisponível') .
            '</td><td><div class="a7-commerce-actions"><a class="button" href="' . esc_url($link) . '">Detalhes</a>';
        if ($operational && $row['plan_id'] && $state_label !== 'Agendado' && $row['radio_status'] === 'approved') {
            echo '<a class="button" href="' . esc_url(commercial_admin_link($page, ['renew' => $row['id']])) . '">Renovar</a>';
        }
        echo '</div></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="9">Nenhum destaque nesta consulta.</td></tr>';
    echo '</tbody></table></div>';
    if ($total > 25) echo wp_kses_post(paginate_links(['current' => $current, 'total' => (int) ceil($total / 25), 'type' => 'list']));
}

function commercial_feature_form(?array $item = null): void {
    global $wpdb;
    $catalog = table();
    $plans = commercial_table('plans');
    $radio_id = (int) ($item['radio_id'] ?? absint($_GET['radio'] ?? 0));
    $radio = $radio_id ? row_by_id($radio_id) : null;
    $q = sanitize_text_field($_GET['station'] ?? '');
    if (!$item && !$radio) {
        echo '<form method="get" class="a7-commerce-form"><input type="hidden" name="page" value="a7r-features"><input type="hidden" name="new" value="1"><h2>Selecionar rádio publicada</h2>';
        commercial_field('Buscar pelo nome da rádio', 'station', $q, 'search', true);
        echo '<p><button class="button">Buscar rádios</button></p></form>';
        if ($q !== '') {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT id,published_name FROM $catalog WHERE status='approved' AND published_name LIKE %s ORDER BY published_name LIMIT 25",
                '%' . $wpdb->esc_like($q) . '%'), ARRAY_A);
            echo '<ul class="a7-commerce-results">';
            foreach ($rows as $result) echo '<li><a class="button" href="' .
                esc_url(commercial_admin_link('a7r-features', ['new' => 1, 'radio' => $result['id']])) . '">' . esc_html($result['published_name']) . '</a></li>';
            if (!$rows) echo '<li>Nenhuma rádio encontrada.</li>';
            echo '</ul>';
        }
        return;
    }
    if (!$radio || $radio['status'] !== 'approved' || ($item && !$item['plan_id'])) { echo '<p>Rádio indisponível para esta operação.</p>'; return; }
    commercial_form($item ? 'renew' : 'create', (int) ($item['id'] ?? 0));
    echo '<h2>' . ($item ? 'Renovar destaque' : 'Novo destaque') . '</h2><input type="hidden" name="radio_id" value="' . esc_attr($radio_id) . '">';
    $owner = get_userdata((int) $radio['owner']);
    $phone = $owner ? get_user_meta($owner->ID, 'a7r_whatsapp', true) : '';
    $image = public_radio($radio)['image'];
    echo '<fieldset class="a7-commerce-block"><legend>Identificação da emissora</legend><div class="a7-commerce-station"><img class="a7-commerce-logo" src="' .
        esc_url($image['url']) . '" width="56" height="56" alt=""><div><strong data-a7-radio>' . esc_html($radio['published_name']) .
        '</strong><p>' . esc_html($owner->display_name ?? 'Conta indisponível') . '</p><p>' . esc_html($owner->user_email ?? '') . '</p>';
    if ($phone && phone_number($phone)) echo '<a target="_blank" rel="noopener noreferrer" href="' .
        esc_url(commercial_whatsapp('Olá! Gostaria de falar sobre o destaque da sua rádio no A7 Rádios.', $phone)) .
        '">WhatsApp · ' . esc_html($phone) . '</a>';
    echo '</div></div></fieldset><fieldset class="a7-commerce-block"><legend>Condições comerciais</legend><div class="a7-commerce-fields">';
    if (!$item) echo '<label>Tipo<select name="kind"><option value="commercial">Contratação comercial</option><option value="courtesy">Cortesia</option></select></label>';
    echo '<label>Plano<select name="plan_id"><option value="">Selecione</option>';
    foreach ($wpdb->get_results("SELECT * FROM $plans WHERE active=1 ORDER BY priority,id", ARRAY_A) as $plan) {
        echo '<option value="' . esc_attr($plan['id']) . '" data-price="' . esc_attr(number_format($plan['cents'] / 100, 2, '.', '')) .
            '" data-duration="' . esc_attr($plan['duration']) . '" data-unit="' . esc_attr($plan['unit']) . '" ' .
            selected($item['plan_id'] ?? 0, $plan['id'], false) . '>' . esc_html($plan['name'] . ' · ' . commercial_duration($plan)) . '</option>';
    }
    echo '</select></label>';
    commercial_field('Valor negociado em reais', 'price', $item ? number_format($item['cents'] / 100, 2, '.', '') : '', 'text', false, 'inputmode="decimal"');
    echo '</div></fieldset><fieldset class="a7-commerce-block"><legend>Período de vigência</legend><div class="a7-commerce-fields">';
    $fixed = $item && $item['closed'] === null && $item['ends'] > time();
    commercial_field('Início', 'starts', wp_date('Y-m-d', $fixed ? (int) $item['ends'] : time()), 'date', true, $fixed ? 'readonly' : '');
    commercial_field('Último dia de exibição', 'ends', '', 'date');
    echo '</div><p>A vigência inclui o último dia informado. Escolha uma data futura para agendar. Em branco, o vencimento comercial segue o plano e a cortesia fica sem prazo.</p></fieldset>';
    echo '<fieldset class="a7-commerce-block"><legend>Observações administrativas</legend>';
    commercial_field('Observações', 'notes', '', 'textarea');
    echo '</fieldset><section class="a7-commerce-summary" hidden><h3>Resumo da contratação</h3><dl aria-live="polite">';
    foreach (['radio' => 'Rádio', 'kind' => 'Tipo', 'plan' => 'Plano', 'price' => 'Valor negociado', 'starts' => 'Início', 'ends' => 'Último dia de exibição', 'duration' => 'Duração'] as $key => $label) {
        echo '<div><dt>' . esc_html($label) . '</dt><dd data-a7-summary="' . esc_attr($key) . '">—</dd></div>';
    }
    echo '</dl></section>';
    submit_button($item ? 'Confirmar renovação' : 'Registrar destaque');
    echo '</form>';
}

function commercial_feature_details(array $item, int $now): void {
    global $wpdb;
    $id = (int) $item['id'];
    $radio = row_by_id((int) $item['radio_id']);
    $owner = get_userdata((int) $item['owner_id']);
    $phone = $owner ? get_user_meta($owner->ID, 'a7r_whatsapp', true) : '';
    $metric = commercial_metric($item + ['visits' => $radio['visits'] ?? null], $now);
    echo '<section class="a7-commerce-form"><h2>' . esc_html($item['radio_name']) . '</h2><p>' . esc_html(implode(' · ', array_filter([
        commercial_status($item, $now), json_decode($item['plan_snapshot'], true)['name'] ?? 'Cortesia',
        $item['plan_id'] ? commercial_price($item['cents']) : '',
        wp_date('d/m/Y', (int) $item['starts']), commercial_expiry($item) ?? 'Sem vencimento',
    ]))) . '</p><p>' . esc_html(implode(' · ', array_filter([$owner->display_name ?? 'Conta indisponível', $owner->user_email ?? '', $phone]))) . '</p>';
    if ($item['previous_id']) echo '<p><a href="' . esc_url(commercial_admin_link('a7r-features', ['id' => $item['previous_id']])) . '">Ver contratação anterior</a></p>';
    $administrator = get_userdata((int) $item['administrator']);
    echo '<p>Registrado em ' . esc_html(wp_date('d/m/Y H:i', (int) $item['created'])) . ' por ' . esc_html($administrator->display_name ?? 'conta indisponível') . '.</p>';
    if ($metric) echo '<p>Visualizações da página durante o destaque: ' . esc_html(number_format_i18n($metric['views']) . ($metric['partial'] ? ' (parcial)' : '')) . '</p>';
    echo '<p><a class="button" href="' . esc_url(commercial_admin_link('a7r-commercial-history', ['radio' => $item['radio_id']])) . '">Histórico da rádio</a> ';
    if ($item['plan_id'] && $item['starts'] <= $now && ($radio['status'] ?? '') === 'approved') echo '<a class="button button-primary" href="' .
        esc_url(commercial_admin_link('a7r-features', ['renew' => $id])) . '">Renovar</a> ';
    if ($phone) echo '<a class="button" target="_blank" rel="noopener noreferrer" href="' .
        esc_url(commercial_whatsapp('Olá! Podemos conversar sobre o destaque da rádio ' . $item['radio_name'] . '?', $phone)) . '">Contatar proprietário</a>';
    echo '</p>';
    if ($item['closed'] === null && ($item['ends'] === null || $item['ends'] > $now)) {
        echo '</section>';
        commercial_form('close', $id);
        echo '<button class="button" data-a7-confirm="Encerrar a exibição deste período?">Encerrar destaque</button></form><section class="a7-commerce-form">';
    }
    $queue = commercial_table('feature_mail');
    $events = $wpdb->get_results($wpdb->prepare("SELECT event,recipient,attempts,status FROM $queue WHERE feature_id=%d ORDER BY event,recipient", $id), ARRAY_A);
    $labels = ['activation' => 'Ativação', 'renewal' => 'Renovação', 'notice' => 'Aviso', 'expired' => 'Vencimento'];
    $statuses = ['sent' => 'Aceito pelo transporte', 'sending' => 'Envio sem confirmação', 'failed' => 'Falhou', 'pending' => 'Pendente', 'cancelled' => 'Cancelado'];
    echo '<h3>Notificações</h3><ul>';
    foreach ($events as $event) echo '<li>' . esc_html($labels[$event['event']] . ' · ' . ($event['recipient'] === 'admin' ? 'Administração' : 'Proprietário') .
        ' · ' . $statuses[$event['status']] . ' · Tentativas: ' . $event['attempts']) . '</li>';
    if (!$events) echo '<li>Nenhum evento registrado.</li>';
    echo '</ul></section>';
    commercial_form('notes', $id);
    commercial_field('Observações administrativas', 'notes', $item['notes'], 'textarea');
    submit_button('Salvar observações');
    echo '</form>';
}
