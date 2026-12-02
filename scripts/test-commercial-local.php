<?php
// php scripts/test-commercial-local.php <caminho-do-wp-load.php>
if (PHP_SAPI !== 'cli' || empty($argv[1]) || basename($argv[1]) !== 'wp-load.php') exit(1);
require $argv[1];
if (wp_get_environment_type() !== 'local' || !in_array(wp_parse_url(home_url(), PHP_URL_HOST), ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "Use somente uma instalação WordPress local descartável.\n");
    exit(1);
}
use function A7Radios\{commercial_date, commercial_end, commercial_expiry, commercial_metric, commercial_observation,
    commercial_record, commercial_settings, commercial_table, commercial_tick, featured_radios, owner_features, table};
function commercial_check(bool $pass, string $message): void {
    if (!$pass) throw new RuntimeException($message);
}

$emails = [];
remove_all_filters('pre_wp_mail');
add_filter('pre_wp_mail', static function ($ignored, array $message) use (&$emails) {
    $emails[] = $message;
    return !str_starts_with((string) $message['to'], 'a7-admin-');
}, 10, 2);

$catalog = table();
$plans = commercial_table('plans');
$features = commercial_table('features');
$queue = commercial_table('feature_mail');
$template = $wpdb->get_row("SELECT * FROM $catalog WHERE status='approved' LIMIT 1", ARRAY_A);
commercial_check((bool) $template, 'Cadastre uma rádio aprovada local antes do teste.');
unset($template['id']);

$wpdb->query('START TRANSACTION');
try {
    $wpdb->query("DELETE FROM $queue");
    $wpdb->query("DELETE FROM $features");
    update_option('a7r_commercial', ['owner_metrics' => true, 'mail_metrics' => false] + commercial_settings(), false);
    $now = time();
    $today = wp_date('Y-m-d', $now);
    $suffix = bin2hex(random_bytes(6));
    $cases = [
        ['2026-11-27', 1, 'months', '2026-12-27'], ['2026-11-27', 3, 'months', '2027-02-27'],
        ['2026-11-27', 12, 'months', '2027-11-27'], ['2026-12-31', 1, 'days', '2027-01-01'],
        ['2027-01-31', 1, 'months', '2027-02-28'], ['2028-01-31', 1, 'months', '2028-02-29'],
        ['2027-03-31', 1, 'months', '2027-04-30'], ['2027-04-30', 1, 'months', '2027-05-30'],
    ];
    foreach ($cases as [$start, $duration, $unit, $end]) {
        commercial_check(commercial_end(commercial_date($start), compact('duration', 'unit'))->format('Y-m-d') === $end, "Término exclusivo para $start.");
    }
    $dst = static fn() => 'America/Sao_Paulo';
    add_filter('pre_option_timezone_string', $dst);
    $spring = commercial_date('2018-11-04');
    $following = commercial_end($spring, ['duration' => 1, 'unit' => 'days']);
    commercial_check($following->format('Y-m-d H:i') === '2018-11-05 00:00' && $following->getTimestamp() - $spring->getTimestamp() === 23 * HOUR_IN_SECONDS, 'Dia civil de 23 horas.');
    remove_filter('pre_option_timezone_string', $dst);
    $owner = wp_insert_user(['user_login' => "a7r-qa-$suffix", 'user_email' => "qa-$suffix@example.test", 'user_pass' => wp_generate_password()]);
    commercial_check(!is_wp_error($owner), 'Criar proprietário de teste.');
    update_option('admin_email', "a7-admin-$suffix@example.test");
    $selection = [];
    for ($i = 0; $i < 50; ++$i) {
        $station = array_merge($template, ['owner' => $owner, 'slug' => "qa-$i-$suffix", 'submission_key' => wp_generate_uuid4(), 'visits' => 55]);
        commercial_check((bool) $wpdb->insert($catalog, $station), 'Criar estação local sintética.');
        $selection[] = (int) $wpdb->insert_id;
    }
    $record = static fn($id, $from, $end = null) => [
        'radio_id' => $id, 'radio_name' => "Rádio QA $id", 'owner_id' => $owner, 'plan_snapshot' => '[]',
        'starts' => $from, 'ends' => $end, 'created' => $now, 'administrator' => $owner, 'notes' => '',
    ];
    commercial_check(featured_radios() === [], 'Home sem destaques.');
    foreach ($selection as $i => $id) {
        commercial_check((bool) $wpdb->insert($features, $record($id, $now - 60)), 'Criar cortesia.');
        if (in_array($i + 1, [1, 10, 30, 50], true)) {
            commercial_check(count(featured_radios()) === min($i + 1, 30), 'Respeitar total elegível e limite simultâneo.');
        }
    }
    $first = array_column(featured_radios(), 'id');
    commercial_check(count(array_unique($first)) === 30, 'Seleção sem duplicatas.');
    commercial_check(array_diff($first, $selection) === [], 'Seleção sem rádios comuns.');
    commercial_check($first !== array_column(featured_radios(), 'id'), 'Seleção rotativa.');
    update_option('a7r_commercial', ['limit' => 60] + commercial_settings(), false);
    commercial_check(count(featured_radios()) === 50, 'Novo limite aplicado sem restringir contratos.');
    $wpdb->update($features, ['ends' => $now - 1], ['radio_id' => $selection[0]]);
    $wpdb->update($features, ['starts' => $now + 3600], ['radio_id' => $selection[1]]);
    $wpdb->update($catalog, ['status' => 'archived'], ['id' => $selection[2]]);
    $wpdb->delete($catalog, ['id' => $selection[3]]);
    commercial_check(count(featured_radios()) === 46, 'Expiração, início futuro, arquivamento e remoção sem Cron.');
    commercial_check((bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM $features WHERE radio_id=%d", $selection[3])), 'Preservação de histórico sem rádio.');
    echo "OK elegibilidade e seleção comercial de 0, 1, 10, 30 e 50 rádios\n";

    $wpdb->query("DELETE FROM $features");
    $wpdb->insert($plans, ['name' => "QA $suffix", 'cents' => 2990, 'duration' => 1, 'unit' => 'months', 'description' => '', 'benefits' => '', 'active' => 1]);
    $plan_id = (int) $wpdb->insert_id;
    $id = $selection[4];
    $wpdb->update($catalog, ['published_name' => 'Emissora de avaliação'], ['id' => $id]);
    $data = ['kind' => 'commercial', 'radio_id' => $id, 'plan_id' => $plan_id, 'price' => '24,90', 'starts' => $today, 'ends' => $today, 'notes' => 'QA'];
    $input = static fn($key) => (string) ($data[$key] ?? '');
    commercial_check(commercial_record($input, 0) === 1, 'Criar contratação.');
    $original = (int) $wpdb->insert_id;
    commercial_check(is_wp_error(commercial_record($input, 0)), 'Impedir sobreposição.');
    $renewal = static fn($key) => $key === 'ends' ? '' : $input($key);
    commercial_check(commercial_record($renewal, $original) === 1, 'Renovar antecipadamente.');
    $renewal_id = (int) $wpdb->insert_id;
    $first_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $features WHERE id=%d", $original), ARRAY_A);
    $next_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $features WHERE id=%d", $renewal_id), ARRAY_A);
    commercial_check($first_row['ends'] === $next_row['starts'] && $next_row['baseline'] === null, 'Renovar sem intervalo e sem capturar métrica antes do início.');
    commercial_check((int) $first_row['cents'] === 2490 && commercial_expiry($first_row) === wp_date('d/m/Y'), 'Preservar o valor negociado e a data inclusiva.');

    $wpdb->update($catalog, ['visits' => 60], ['id' => $id]);
    wp_set_current_user($owner);
    $features_for_owner = owner_features();
    $match = array_values(array_filter($features_for_owner, static fn($entry) => $entry['radio']['id'] === $id))[0];
    commercial_check($match['feature']['metric']['views'] === 5, 'Métrica no painel usa contador existente.');
    commercial_check(commercial_observation($first_row, 3, $now + 1)['metric_invalid'] === 1, 'Detectar diminuição do contador.');
    commercial_check(commercial_metric(array_replace($first_row, ['visits' => 3]), $now) === null, 'Métrica negativa indisponível.');

    $courtesy = $selection[5];
    $wpdb->insert($features, $record($courtesy, $now - 86400, $now + 1800));
    $courtesy_id = (int) $wpdb->insert_id;
    $emails = [];
    commercial_tick();
    $find = static fn($id, $event, $recipient) => $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM $queue WHERE feature_id=%d AND event=%s AND recipient=%s", $id, $event, $recipient
    ), ARRAY_A);
    commercial_check($find($original, 'activation', 'owner')['status'] === 'sent', 'Enviar ativação ao proprietário.');
    commercial_check($find($renewal_id, 'renewal', 'owner')['status'] === 'sent', 'Enviar confirmação de renovação.');
    commercial_check($find($original, 'notice', 'owner')['status'] === 'cancelled', 'Suprimir aviso após a renovação confirmada.');
    commercial_check($find($courtesy_id, 'notice', 'owner')['status'] === 'sent', 'Avisar cortesia com prazo.');
    commercial_check($find($courtesy_id, 'notice', 'admin')['status'] === 'pending', 'Falha administrativa preservada para nova tentativa.');
    $activation = array_values(array_filter($emails, static fn($message) => $message['subject'] === 'Sua rádio está em destaque no A7 Rádios!'))[0];
    commercial_check(str_contains($activation['message'], '<meta charset="UTF-8">') && str_contains($activation['message'], 'Último dia de exibição'), 'HTML UTF-8 autodescritivo.');
    $sent = count($emails);
    commercial_tick();
    commercial_check(count($emails) === $sent, 'Execução repetida sem duplicidade de e-mail.');
    for ($i = 0; $i < 2; ++$i) {
        $wpdb->update($queue, ['next_attempt' => $now - 1], ['feature_id' => $courtesy_id, 'event' => 'notice', 'recipient' => 'admin']);
        commercial_tick();
    }
    $failed = $find($courtesy_id, 'notice', 'admin');
    commercial_check($failed['status'] === 'failed' && (int) $failed['attempts'] === 3, 'Limitar envios malsucedidos a três tentativas.');
    $renewal_message = array_values(array_filter($emails, static fn($message) => $message['subject'] === 'Destaque da sua rádio renovado com sucesso'))[0];
    commercial_check(!str_contains($renewal_message['message'], 'Visualizações da página'), 'Métrica do e-mail começa desabilitada mesmo quando o painel exibe métricas.');
    update_option('a7r_commercial', ['owner_metrics' => false, 'mail_metrics' => true] + commercial_settings(), false);
    $wpdb->update($queue, ['status' => 'pending', 'next_attempt' => $now - 1], ['feature_id' => $renewal_id, 'event' => 'renewal', 'recipient' => 'owner']);
    commercial_tick();
    commercial_check(str_contains(end($emails)['message'], 'Visualizações da página durante o destaque anterior: 5'), 'A renovação usa a métrica válida do período anterior quando habilitada.');
    $match = array_values(array_filter(owner_features(), static fn($entry) => $entry['radio']['id'] === $id))[0];
    commercial_check($match['feature']['metric'] === null, 'A preferência do e-mail é independente da preferência do painel.');
    $wpdb->update($features, ['ends' => $now - 1], ['id' => $courtesy_id]);
    commercial_tick();
    commercial_check($find($courtesy_id, 'expired', 'owner')['status'] === 'sent', 'Avisar o encerramento natural.');
    commercial_check(!str_contains(end($emails)['message'], 'Renovar pelo WhatsApp'), 'Cortesia sem cobrança.');
    echo "OK datas, sobreposição, histórico, métricas, ativação, renovação, cortesia, expiração, deduplicação e tentativas de e-mail\n";
} finally {
    $wpdb->query('ROLLBACK');
}

// Execute the actual wp_mail MIME composer and intercept before any transport.
remove_all_filters('pre_wp_mail');
$mime = '';
add_action('phpmailer_init', static function ($mailer) use (&$mime) {
    $mailer->preSend();
    $mime = $mailer->getSentMIMEMessage();
    throw new \PHPMailer\PHPMailer\Exception('Captura local antes do transporte.');
}, PHP_INT_MAX);
$subject = $renewal_message['subject'];
$body = $renewal_message['message'];
try {
    wp_mail('mime@example.test', $subject, $body, ['Content-Type: text/html; charset=UTF-8']);
} catch (\PHPMailer\PHPMailer\Exception $error) {
    if (!$mime) throw $error;
}
commercial_check((bool) preg_match('/Content-Type: text\/html;\s*charset=UTF-8/i', $mime), 'Charset efetivo do MIME.');
[$headers, $payload] = preg_split("/\r?\n\r?\n/", $mime, 2);
commercial_check(str_contains(mb_decode_mimeheader($headers), $subject), 'Assunto acentuado decodificável.');
if (stripos($headers, 'quoted-printable') !== false) $payload = quoted_printable_decode($payload);
if (stripos($headers, 'base64') !== false) $payload = base64_decode($payload);
commercial_check(str_contains($payload, 'Emissora de avaliação') && str_contains($payload, 'R$ 24,90') && str_contains($payload, 'Último dia de exibição'), 'Corpo MIME preserva bytes UTF-8 e símbolo monetário.');
echo "OK codificação UTF-8 efetiva em wp_mail e PHPMailer\n";

