<?php
namespace A7Radios;
defined('ABSPATH') || exit;

add_action('admin_post_a7r_retry_moderation_mail', __NAMESPACE__ . '\retry_moderation_mail');

function moderation_mail_event(array $row, string $kind, string $reason, string $name, string $slug = ''): array {
    $id = (int) $row['id'];
    $sequence = (int) $row['sequence'];
    return [
        'key' => "a7r_moderation_mail_{$id}_{$sequence}", 'radio' => $id, 'owner' => (int) $row['owner'],
        'kind' => $kind, 'name' => $name, 'reason' => $reason, 'slug' => $slug, 'status' => 'pending',
        'created' => gmdate(DATE_ATOM),
    ];
}

function store_moderation_mail(array $event): bool {
    global $wpdb;
    return 1 === $wpdb->insert($wpdb->options, [
        'option_name' => $event['key'], 'option_value' => wp_json_encode($event), 'autoload' => 'off',
    ]);
}

function moderation_mail_content(array $event, string $owner): array {
    $name = $event['name'];
    $reason = $event['reason'];
    $panel = origin() . '/painel/';
    [$subject, $body] = match ($event['kind']) {
        'registration-submitted' => [
            'Sua rádio foi enviada para análise — A7 Rádios',
            "Recebemos o cadastro da rádio $name. Nossa equipe vai analisar o envio.\n\n"
                . partnership_banner_mail(),
        ],
        'registration-approved' => [
            'Sua rádio foi aprovada — A7 Rádios',
            "A rádio $name foi aprovada e já está disponível no portal A7 Rádios.\n\nAcesse sua rádio:\n"
                . radio_url($event['slug']) . "\n\nObrigado por fazer parte do A7 Rádios!",
        ],
        'registration-rejected' => [
            'Seu cadastro de rádio precisa de ajustes — A7 Rádios',
            "O cadastro da rádio $name foi analisado pela nossa equipe e não pôde ser aprovado.\n\nMotivo:\n$reason\n\n"
                . "Acesse seu painel para realizar as correções necessárias e enviar o cadastro novamente para análise.\n\n$panel",
        ],
        'change-approved' => [
            'As alterações da sua rádio foram aprovadas — A7 Rádios',
            "As alterações solicitadas para a rádio $name foram aprovadas e já estão disponíveis no portal.\n\n" . radio_url($event['slug']),
        ],
        'change-rejected' => [
            'As alterações da sua rádio precisam de ajustes — A7 Rádios',
            "As alterações solicitadas para a rádio $name foram analisadas pela nossa equipe e não puderam ser aprovadas.\n\nMotivo:\n$reason\n\n"
                . "Acesse seu painel para revisar as informações e enviar novamente as alterações para análise.\n\n$panel",
        ],
        'deleted' => [
            'Sua rádio foi removida do A7 Rádios',
            "A rádio $name foi removida do portal A7 Rádios pela administração.\n\n"
                . ($reason !== '' ? "Motivo da remoção:\n$reason\n\n" : '') . 'Caso tenha dúvidas, entre em contato com nossa equipe.',
        ],
    };
    $signature = "Equipe A7 Rádios On-Line\nDo Brasil para o mundo\nhttps://a7radios.com.br/\na7radios@gmail.com";
    return [$subject, "Olá, $owner!\n\n$body\n\n$signature"];
}

function partnership_banner_mail(): string {
    $banner = json_decode(file_get_contents(__DIR__ . '/partnership-banner.json'), true, 512, JSON_THROW_ON_ERROR);
    $steps = [];
    foreach ($banner['steps'] as $index => $step) {
        $steps[] = ($index + 1) . '. ' . str_replace('{portal}', $banner['portal'], $step);
    }
    return "Acompanhe o cadastro no painel:\n" . $banner['portal'] . "painel/\n\n"
        . $banner['title'] . "\n\n" . $banner['intro'] . "\n\n" . implode("\n", $steps)
        . "\n\nBaixar banner da A7 Rádios\n" . $banner['portal'] . $banner['file']
        . "\n\n" . $banner['note'];
}

function send_moderation_mail(string $key, bool $retry = false): string {
    global $wpdb;
    $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key));
    $event = json_decode((string) $raw, true);
    if (!$event || !in_array($event['status'], $retry ? ['pending', 'failed'] : ['pending'], true)) return 'unavailable';

    // Claim before contacting the transport. An interrupted send must never be repeated blindly.
    $event['status'] = 'sending';
    $claim = wp_json_encode($event);
    if (1 !== $wpdb->update($wpdb->options, ['option_value' => $claim], ['option_name' => $key, 'option_value' => $raw])) {
        return 'unavailable';
    }
    $owner = get_userdata($event['owner']);
    try {
        $sent = false;
        if ($owner && is_email($owner->user_email)) {
            [$subject, $body] = moderation_mail_content($event, $owner->display_name);
            $sent = wp_mail($owner->user_email, $subject, $body, [
                'Content-Type: text/plain; charset=UTF-8', 'Reply-To: a7radios@gmail.com',
            ]);
        }
    } catch (\Throwable) {
        // The transport may already have accepted the message.
        return 'uncertain';
    }
    if ($sent) {
        return 1 === $wpdb->delete($wpdb->options, ['option_name' => $key]) ? 'sent' : 'uncertain';
    }
    $event['status'] = 'failed';
    return 1 === $wpdb->update($wpdb->options, ['option_value' => wp_json_encode($event)], ['option_name' => $key])
        ? 'failed' : 'uncertain';
}

function moderation_mail_records(int $limit, int $offset = 0): array {
    global $wpdb;
    $prefix = $wpdb->esc_like('a7r_moderation_mail_') . '%';
    $permission = can_delete_radio() ? '' : "AND JSON_UNQUOTE(JSON_EXTRACT(option_value, '$.kind')) <> 'deleted'";
    return $wpdb->get_col($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s $permission ORDER BY option_id DESC LIMIT %d OFFSET %d",
        $prefix, $limit, $offset
    )) ?: [];
}

function moderation_mail_notice(): void {
    if (!moderation_mail_records(1)) return;
    ?>
    <div class="notice notice-warning"><p>Há notificações pendentes ou com problema de envio.
        <a href="<?= esc_url(admin_url('admin.php?page=a7r-moderation-mail')) ?>">Revisar notificações</a>.</p></div>
    <?php
}

function moderation_mail_page(): void {
    require_moderator();
    $page = max(1, min(100000, absint($_GET['paged'] ?? 1)));
    $url = admin_url('admin.php?page=a7r-moderation-mail');
    $rows = moderation_mail_records(21, ($page - 1) * 20);
    $messages = [
        'sent' => 'Envio aceito pelo WordPress.',
        'failed' => 'O envio falhou. Confira o endereço da conta e o transporte antes de tentar novamente.',
        'uncertain' => 'Aceite indeterminado. Consulte o transporte para verificar se a mensagem foi aceita.',
        'unavailable' => 'A notificação já foi processada ou está em processamento.',
    ];
    $status = $_GET['mail'] ?? '';
    ?>
    <div class="wrap"><h1>Notificações de moderação</h1>
    <?php if (is_string($status) && isset($messages[$status])): ?>
        <div class="notice <?= $status === 'sent' ? 'notice-success' : 'notice-warning' ?>"><p><?= esc_html($messages[$status]) ?></p></div>
    <?php endif; ?>
    <?php if (!$rows): ?><p>Nenhuma notificação a revisar.</p><?php endif; ?>
    <?php foreach (array_slice($rows, 0, 20) as $raw): $event = json_decode($raw, true); if (!$event) continue; ?>
        <h2><?= esc_html($event['name'] . ' · #' . $event['radio']) ?></h2>
        <p><?= esc_html(moderation_mail_content($event, '')[0] . ' · ' . $event['created']) ?></p>
        <p><?= esc_html(match ($event['status']) {
            'failed' => $messages['failed'],
            'pending' => 'Notificação ainda não enviada.',
            default => 'O envio está em andamento ou seu resultado é indeterminado. Consulte o transporte.',
        }) ?></p>
        <?php if (in_array($event['status'], ['failed', 'pending'], true)): ?>
            <form action="<?= esc_url(admin_url('admin-post.php')) ?>" method="post">
                <?php wp_nonce_field($event['key']); ?>
                <input type="hidden" name="action" value="a7r_retry_moderation_mail">
                <input type="hidden" name="record" value="<?= esc_attr($event['key']) ?>">
                <button class="button">Tentar enviar notificação</button>
            </form>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($page > 1): ?><a class="button" href="<?= esc_url(add_query_arg('paged', $page - 1, $url)) ?>">Anterior</a><?php endif; ?>
    <?php if (count($rows) > 20): ?><a class="button" href="<?= esc_url(add_query_arg('paged', $page + 1, $url)) ?>">Próxima</a><?php endif; ?>
    </div>
    <?php
}

function retry_moderation_mail(): void {
    global $wpdb;
    require_moderator();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Método inválido.', '', ['response' => 405]);
    $key = form_value('record');
    if (!preg_match('/^a7r_moderation_mail_[0-9]+_[0-9]+$/D', $key)) wp_die('Notificação inválida.', '', ['response' => 400]);
    check_admin_referer($key);
    $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key));
    $event = json_decode((string) $raw, true);
    if (($event['kind'] ?? '') === 'deleted' && !can_delete_radio()) wp_die('Acesso negado.', '', ['response' => 403]);
    $result = send_moderation_mail($key, true);
    wp_safe_redirect(admin_url('admin.php?page=a7r-moderation-mail&mail=' . $result), 303);
    exit;
}
