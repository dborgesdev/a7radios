<?php
// php scripts/seed-commercial-local.php <caminho-do-wp-load.php>
if (PHP_SAPI !== 'cli' || empty($argv[1]) || basename($argv[1]) !== 'wp-load.php') exit(1);
require $argv[1];

if (wp_get_environment_type() !== 'local' || !in_array(wp_parse_url(home_url(), PHP_URL_HOST), ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "Use somente uma instalação WordPress local descartável.\n");
    exit(1);
}
\A7Radios\migrate_commercial();
$table = \A7Radios\commercial_table('plans');
$examples = [['Mensal', 2990, 1], ['Trimestral', 7990, 3], ['Anual', 24990, 12]];
foreach ($examples as $position => [$name, $cents, $duration]) {
    if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE name=%s LIMIT 1", $name))) continue;
    if (!$wpdb->insert($table, [
        'name' => $name, 'description' => 'Plano fictício para avaliação local.', 'cents' => $cents,
        'duration' => $duration, 'unit' => 'months', 'benefits' => 'Presença na seção de rádios sugeridas.',
        'priority' => $position, 'active' => 1, 'recommended' => (int) ($position === 1),
    ])) exit(1);
}
echo "Planos fictícios disponíveis no ambiente local.\n";

