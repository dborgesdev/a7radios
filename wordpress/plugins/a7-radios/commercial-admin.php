<?php
namespace A7Radios;
defined('ABSPATH') || exit;

function commercial_pages(): array {
    return ['a7r-features' => 'Destaques', 'a7r-plans' => 'Planos', 'a7r-commercial-history' => 'Histórico comercial', 'a7r-commercial-settings' => 'Configurações comerciais'];
}

add_action('admin_menu', static function () {
    foreach (commercial_pages() as $page => $title) add_submenu_page('a7r', $title, $title, 'manage_options', $page, __NAMESPACE__ . '\commercial_admin');
}, 20);

add_action('admin_enqueue_scripts', static function () {
    $page = sanitize_key($_GET['page'] ?? '');
    if (!isset(commercial_pages()[$page])) return;
    wp_enqueue_style('a7r-commercial-admin', plugins_url('admin.css', __FILE__), [], '2.4.0');
    wp_enqueue_script('a7r-commercial-admin', plugins_url('commercial-admin.js', __FILE__), [], '2.4.0', true);
});

function commercial_admin_link(string $page = 'a7r-features', array $args = []): string {
    return admin_url('admin.php?' . http_build_query(['page' => $page] + $args));
}

function commercial_form(string $operation, int $id = 0): void {
    echo '<form method="post" class="a7-commerce-form" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('a7r_commercial');
    echo '<input type="hidden" name="action" value="a7r_commercial"><input type="hidden" name="operation" value="' .
        esc_attr($operation) . '"><input type="hidden" name="id" value="' . esc_attr($id) . '">';
}

function commercial_field(string $label, string $name, mixed $value = '', string $type = 'text', bool $required = false, string $attributes = ''): void {
    echo '<label>' . esc_html($label);
    if ($type === 'textarea') {
        echo '<textarea name="' . esc_attr($name) . '" rows="3">' . esc_textarea($value) . '</textarea>';
    } else {
        echo '<input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" ' . ($required ? 'required ' : '') . $attributes . '>';
    }
    echo '</label>';
}

function commercial_checkbox(string $label, string $name, bool $checked): void {
    echo '<label class="a7-commerce-check"><input name="' . esc_attr($name) . '" type="checkbox" value="1" ' .
        checked($checked, true, false) . '> ' . esc_html($label) . '</label>';
}

function commercial_admin(): void {
    if (!current_user_can('manage_options')) wp_die('Acesso negado.', '', ['response' => 403]);
    $page = sanitize_key($_GET['page'] ?? '');
    $titles = commercial_pages();
    echo '<div class="wrap a7-commerce"><header class="a7-commerce-header"><p>A7 Rádios · Comercial</p><h1>' .
        esc_html($page === 'a7r-features' ? 'Gestão de destaques' : $titles[$page]) . '</h1>';
    if ($page === 'a7r-features') echo '<p>Gerencie contratações, cortesias e renovações.</p><a class="button button-primary" href="' . esc_url(commercial_admin_link($page, ['new' => 1])) . '">Novo destaque</a>';
    echo '</header>';
    if ($page === 'a7r-commercial-history') echo '<p>Consulte todos os períodos, renovações, cortesias e encerramentos. As condições exibidas são as do registro original.</p>';
    if (isset($_GET['saved'])) echo '<div class="notice notice-success"><p>Alterações salvas.</p></div>';
    match ($page) {
        'a7r-commercial-settings' => commercial_settings_page(),
        'a7r-plans' => commercial_plans_page(),
        default => commercial_features_page($page),
    };
    echo '</div>';
}

function commercial_settings_page(): void {
    $settings = commercial_settings();
    commercial_form('settings');
    echo '<h2>Contato, Home e notificações</h2><div class="a7-commerce-fields">';
    commercial_field('WhatsApp comercial com código do país', 'phone', $settings['phone'], 'tel', true);
    commercial_field('Rádios exibidas simultaneamente', 'limit', $settings['limit'], 'number', true, 'min="1" max="500"');
    commercial_field('Antecedência do aviso em dias', 'notice', $settings['notice'], 'number', true, 'min="1" max="365"');
    echo '</div><p>E-mail administrativo do WordPress: ' . esc_html(get_option('admin_email')) . '</p>';
    commercial_checkbox('Exibir banner comercial', 'banner', $settings['banner']);
    commercial_checkbox('Exibir visualizações no painel do proprietário', 'owner_metrics', $settings['owner_metrics']);
    commercial_checkbox('Incluir visualizações nos e-mails de renovação', 'mail_metrics', $settings['mail_metrics']);
    submit_button('Salvar configurações');
    echo '</form>';
}

function commercial_plans_page(): void {
    global $wpdb;
    $table = commercial_table('plans');
    $plans = $wpdb->get_results("SELECT * FROM $table ORDER BY priority,id", ARRAY_A);
    $plan = [];
    $edit = absint($_GET['id'] ?? 0);
    foreach ($plans as $entry) if ((int) $entry['id'] === $edit) $plan = $entry;
    commercial_form('plan', (int) ($plan['id'] ?? 0));
    echo '<h2>' . ($plan ? 'Editar plano' : 'Novo plano') . '</h2><fieldset class="a7-commerce-block"><legend>Identificação e descrição</legend>';
    commercial_field('Nome', 'name', $plan['name'] ?? '', 'text', true, 'maxlength="120"');
    commercial_field('Descrição comercial', 'description', $plan['description'] ?? '', 'textarea');
    echo '</fieldset><fieldset class="a7-commerce-block"><legend>Valor e duração</legend><div class="a7-commerce-fields">';
    commercial_field('Valor em reais', 'price', isset($plan['cents']) ? number_format($plan['cents'] / 100, 2, '.', '') : '', 'text', true, 'inputmode="decimal"');
    commercial_field('Duração', 'duration', $plan['duration'] ?? 1, 'number', true, 'min="1" max="3650"');
    echo '<label>Unidade<select name="unit"><option value="months">Meses</option><option value="days" ' .
        selected($plan['unit'] ?? '', 'days', false) . '>Dias</option></select></label>';
    echo '</div></fieldset><fieldset class="a7-commerce-block"><legend>Benefícios</legend>';
    commercial_field('Benefícios (um por linha)', 'benefits', $plan['benefits'] ?? '', 'textarea');
    echo '</fieldset><fieldset class="a7-commerce-block"><legend>Ordem e publicação</legend>';
    commercial_field('Ordem de apresentação', 'priority', $plan['priority'] ?? 0, 'number', true, 'min="0"');
    commercial_checkbox('Ativo e visível na página pública', 'active', (bool) ($plan['active'] ?? false));
    commercial_checkbox('Identificar como recomendado', 'recommended', (bool) ($plan['recommended'] ?? false));
    echo '</fieldset>';
    submit_button($plan ? 'Salvar plano' : 'Criar plano');
    echo '</form>';
    echo '<div class="a7-commerce-table"><table class="widefat striped"><thead><tr><th>Plano</th><th>Valor</th><th>Duração</th><th>Ordem</th><th>Status</th><th>Ações</th></tr></thead><tbody>';
    foreach ($plans as $entry) {
        $id = (int) $entry['id'];
        echo '<tr><td><strong>' . esc_html($entry['name']) . '</strong></td><td>' . esc_html(commercial_price($entry['cents'])) .
            '</td><td>' . esc_html(commercial_duration($entry)) . '</td><td>' . esc_html($entry['priority']) .
            '</td><td><span class="a7-commerce-status" data-tone="' . ($entry['active'] ? 'active">Ativo' : 'closed">Inativo') . '</span></td><td><a class="button" href="' .
            esc_url(commercial_admin_link('a7r-plans', ['id' => $id])) . '">Editar</a> ';
        commercial_form('delete-plan', $id);
        echo '<button class="button" data-a7-confirm="Excluir este plano?">Excluir</button></form></td></tr>';
    }
    if (!$plans) echo '<tr><td colspan="6">Nenhum plano cadastrado.</td></tr>';
    echo '</tbody></table></div>';
}

add_action('show_user_profile', __NAMESPACE__ . '\commercial_user_contact');
add_action('edit_user_profile', __NAMESPACE__ . '\commercial_user_contact');
function commercial_user_contact(\WP_User $user): void {
    if (!current_user_can('edit_user', $user->ID)) return;
    $phone = get_user_meta($user->ID, 'a7r_whatsapp', true);
    if ($phone) echo '<h2>A7 Rádios</h2><p><strong>WhatsApp:</strong> ' . esc_html($phone) . '</p>';
}

