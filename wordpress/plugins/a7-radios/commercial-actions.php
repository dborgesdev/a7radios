<?php
namespace A7Radios;
defined('ABSPATH') || exit;

function commercial_lock(callable $work): mixed {
    global $wpdb;
    $key = hash('sha256', $wpdb->options . ':a7r-commerce');
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,4)', $key)) !== 1) {
        return err('Há outra operação em andamento. Tente novamente.', 409);
    }
    try { return $work(); }
    finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key)); }
}

function commercial_cents(string $value): ?int {
    if (!preg_match('/^[0-9]{1,9}(?:[.,][0-9]{1,2})?$/D', $value)) return null;
    $parts = explode('.', str_replace(',', '.', $value));
    return 100 * (int) $parts[0] + (int) str_pad($parts[1] ?? '', 2, '0');
}

function commercial_post(): void {
    if (!current_user_can('manage_options')) wp_die('Acesso negado.', '', ['response' => 403]);
    check_admin_referer('a7r_commercial');
    $input = static fn($key) => is_string($_POST[$key] ?? null) ? trim(wp_unslash($_POST[$key])) : '';
    $operation = $input('operation');
    $page = match ($operation) {
        'settings' => 'a7r-commercial-settings',
        'plan', 'delete-plan' => 'a7r-plans',
        default => 'a7r-features',
    };
    $result = commercial_lock(static function () use ($input, $operation) {
        global $wpdb;
        $plans = commercial_table('plans');
        $features = commercial_table('features');
        $id = absint($input('id'));
        switch ($operation) {
            case 'settings':
                $phone = phone_number($input('phone'));
                $limit = filter_var($input('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
                $notice = filter_var($input('notice'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
                if (!$phone || !$limit || !$notice) return err('Revise o telefone, o limite e a antecedência.', 422);
                update_option('a7r_commercial', compact('phone', 'limit', 'notice') + [
                    'banner' => $input('banner') === '1', 'owner_metrics' => $input('owner_metrics') === '1',
                    'mail_metrics' => $input('mail_metrics') === '1',
                ], false);
                return true;
            case 'delete-plan':
                if ($wpdb->get_var($wpdb->prepare("SELECT 1 FROM $features WHERE plan_id=%d LIMIT 1", $id))) {
                    return err('O plano tem histórico. Desative-o para retirá-lo da página pública.', 409);
                }
                return $wpdb->delete($plans, ['id' => $id]);
            case 'plan':
                $name = sanitize_text_field($input('name'));
                $cents = commercial_cents($input('price'));
                $duration = filter_var($input('duration'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3650]]);
                $unit = $input('unit');
                if (!$name || mb_strlen($name) > 120 || $cents === null || !$duration || !in_array($unit, ['days', 'months'], true)) {
                    return err('Revise o nome, o valor e a duração.', 422);
                }
                $data = compact('name', 'cents', 'duration', 'unit') + [
                    'description' => sanitize_textarea_field($input('description')),
                    'benefits' => sanitize_textarea_field($input('benefits')),
                    'priority' => min(999999, absint($input('priority'))),
                    'active' => (int) ($input('active') === '1'), 'recommended' => (int) ($input('recommended') === '1'),
                ];
                return $id ? $wpdb->update($plans, $data, ['id' => $id]) : $wpdb->insert($plans, $data);
            case 'create':
            case 'renew':
                return commercial_record($input, $operation === 'renew' ? $id : 0);
            case 'notes':
                return $wpdb->update($features, ['notes' => sanitize_textarea_field($input('notes'))], ['id' => $id]);
            case 'close':
                $item = $wpdb->get_row($wpdb->prepare("SELECT * FROM $features WHERE id=%d", $id), ARRAY_A);
                $now = time();
                if (!$item || $item['closed'] !== null || ($item['ends'] !== null && $item['ends'] <= $now)) return err('Destaque indisponível para encerramento.', 409);
                $snapshot = commercial_observation($item, row_by_id((int) $item['radio_id'])['visits'] ?? null, $now);
                return $wpdb->update($features, $snapshot + ['closed' => $now], ['id' => $id]);
            default:
                return err('Operação inválida.', 400);
        }
    });
    if (is_wp_error($result) || $result === false) {
        wp_die(esc_html(is_wp_error($result) ? $result->get_error_message() : 'Não foi possível salvar.'), 'Destaques', ['response' => 400, 'back_link' => true]);
    }
    wp_safe_redirect(admin_url('admin.php?page=' . $page . '&saved=1'), 303);
    exit;
}
add_action('admin_post_a7r_commercial', __NAMESPACE__ . '\commercial_post');

function commercial_record(callable $input, int $previous): int|false|\WP_Error {
    global $wpdb;
    $table = commercial_table('features');
    $plans = commercial_table('plans');
    $parent = $previous ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d", $previous), ARRAY_A) : null;
    if ($previous && (!$parent || !$parent['plan_id'] || $parent['starts'] > time())) return err('Contratação indisponível para renovação.', 404);
    $radio = row_by_id($parent ? (int) $parent['radio_id'] : absint($input('radio_id')));
    if (!$radio || $radio['status'] !== 'approved') return err('Selecione uma rádio publicada.', 422);
    $now = time();
    $plan_id = $parent || $input('kind') !== 'courtesy' ? absint($input('plan_id')) : null;
    $plan = $plan_id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $plans WHERE id=%d AND active=1", $plan_id), ARRAY_A) : null;
    if ($plan_id !== null && !$plan) return err('Selecione um plano ativo.', 422);
    $start = commercial_date($input('starts'));
    if ($parent && $parent['closed'] === null && $parent['ends'] > $now) {
        $start = (new \DateTimeImmutable('@' . $parent['ends']))->setTimezone(wp_timezone());
    }
    $end_input = $input('ends');
    $last = $end_input === '' ? null : commercial_date($end_input);
    $end = $last ? commercial_end($last, ['duration' => 1, 'unit' => 'days']) : null;
    if (!$start || ($end_input !== '' && !$end)) return err('Revise as datas do período.', 422);
    if (!$end && $plan) $end = commercial_end($start, $plan);
    if ($end && ($end <= $start || $end->getTimestamp() <= $now)) return err('O vencimento deve incluir o início e estar no futuro.', 422);
    $cents = !$plan ? null : ($input('price') === '' ? (int) ($parent['cents'] ?? $plan['cents']) : commercial_cents($input('price')));
    if ($plan && $cents === null) return err('Informe um valor válido em reais.', 422);
    $starts = $start->getTimestamp();
    $ends = $end?->getTimestamp();
    $radio_id = (int) $radio['id'];
    $overlap = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE radio_id=%d AND starts<%d
        AND (closed IS NULL OR (closed>starts AND closed>%d)) AND (ends IS NULL OR ends>%d) LIMIT 1",
        $radio_id, $ends ?? PHP_INT_MAX, $starts, $starts));
    if ($wpdb->last_error) return false;
    if ($overlap) return err('A rádio já possui um destaque que coincide com este período.', 409);
    return $wpdb->insert($table, compact('radio_id', 'plan_id', 'cents', 'starts', 'ends') + [
        'radio_name' => $radio['published_name'], 'owner_id' => (int) $radio['owner'],
        'plan_snapshot' => wp_json_encode($plan ?? []), 'previous_id' => $previous ?: null,
        'created' => $now, 'administrator' => get_current_user_id(), 'notes' => sanitize_textarea_field($input('notes')),
    ] + commercial_observation(['starts' => $starts, 'ends' => $ends, 'baseline' => null, 'last_count' => null], $radio['visits'], $now));
}

