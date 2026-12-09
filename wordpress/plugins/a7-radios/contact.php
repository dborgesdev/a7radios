<?php
namespace A7Radios;
defined('ABSPATH') || exit;

const CONTACT_EMAIL = 'a7radios@gmail.com';

function send_contact(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return err('Método não permitido.', 405);
    if (strlen($request->get_body()) > 24576) return err('Mensagem muito longa.', 413, 'message');
    $data = $request->get_json_params();
    if (!is_array($data)) return err('Envie os dados do formulário.', 400);

    $origins = ['public' => 'Portal público', 'registration' => 'Cadastro de rádio',
        'edit' => 'Edição de rádio', 'support' => 'Central de suporte'];
    $subjects = ['general' => 'Dúvidas gerais', 'registration' => 'Cadastro de rádio',
        'edit' => 'Alteração de rádio cadastrada', 'playback' => 'Problemas na reprodução',
        'suggestion' => 'Sugestões', 'other' => 'Outros assuntos'];
    $source = $data['origin'] ?? '';
    $subject = $data['subject'] ?? '';
    if (!is_string($source) || !isset($origins[$source])) return err('Origem inválida.', 400);
    if (!is_string($subject) || !isset($subjects[$subject])) return err('Selecione o assunto.', 400, 'subject');
    $owner = $source !== 'public';
    if ($owner) {
        $permission = owner_permission($request);
        if (is_wp_error($permission)) return $permission;
    }
    if (($data['website'] ?? '') !== '') return err('Não foi possível enviar a mensagem.', 400);

    $account = $owner ? wp_get_current_user() : null;
    $name = $account ? $account->display_name : ($data['name'] ?? '');
    $email = $account ? $account->user_email : ($data['email'] ?? '');
    $message = $data['message'] ?? '';
    if (!is_string($name) || strlen($name) > 480 || preg_match('/[\x00-\x1f\x7f]/', $name) ||
        ($name = sanitize_text_field($name)) === '' || mb_strlen($name) > 120) {
        return err('Informe um nome de até 120 caracteres.', 400, 'name');
    }
    if (!is_string($email) || strlen($email) > 254 || preg_match('/[\x00-\x20\x7f]/', $email) ||
        sanitize_email($email) !== $email || !is_email($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return err('Informe um endereço de e-mail válido.', 400, 'email');
    }
    if (!is_string($message) || strlen($message) > 16000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $message) ||
        ($message = sanitize_textarea_field($message)) === '' || mb_strlen($message) > 4000) {
        return err('Escreva uma mensagem de até 4.000 caracteres.', 400, 'message');
    }

    $radio_id = $data['radioId'] ?? null;
    $radio = '';
    if ($radio_id !== null || $source === 'edit') {
        if (!in_array($source, ['edit', 'support'], true) || !is_int($radio_id) || $radio_id < 1) {
            return err('Selecione uma rádio válida.', 400, 'radioId');
        }
        $row = owner_row($radio_id);
        if (is_wp_error($row)) return err('Rádio indisponível.', 404, 'radioId');
        $radio = sanitize_text_field(state($row)['revision']['fields']['name'] ?? '') . ' (#' . $radio_id . ')';
    }

    $body = "Nome: $name\nE-mail: $email\nAssunto: {$subjects[$subject]}\nOrigem: {$origins[$source]}\n";
    if ($radio !== '') $body .= "Rádio: $radio\n";
    $body .= "\nMensagem:\n$message";
    $actor = $account ? 'owner:' . $account->ID : 'visitor:' . strtolower($email);
    $key = hash_hmac('sha256', $actor . ':' . $body, wp_salt('nonce'));
    $receipt = 'a7r_contact_' . $key;

    global $wpdb;
    $lock = hash('sha256', $wpdb->options . ':' . $receipt);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) {
        return err('O envio está em processamento. Aguarde e tente novamente.', 409);
    }
    try {
        if (get_transient($receipt)) return new \WP_REST_Response(['sent' => true]);
        // REMOTE_ADDR is set by the server. Never accept a client-supplied proxy header here.
        if (!permit('contact:ip', ip(), 8, 3600) || !permit('contact:actor', $actor, 3, 3600) ||
            !permit('contact:hour', 'global', 6, 3600) || !permit('contact:day', 'global', 20, 86400)) {
            return err('Limite de envio atingido. Aguarde ou use o e-mail de contato.', 429);
        }
        $channel = $owner ? 'Suporte' : 'Contato';
        if (!wp_mail(CONTACT_EMAIL, "[A7 Rádios] $channel — {$subjects[$subject]}", $body,
            ['Content-Type: text/plain; charset=UTF-8', 'Reply-To: ' . $email])) {
            return err('Não foi possível enviar a mensagem.', 503);
        }
        set_transient($receipt, 1, 10 * MINUTE_IN_SECONDS);
        return new \WP_REST_Response(['sent' => true]);
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}
