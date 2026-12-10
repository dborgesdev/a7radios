<?php
namespace A7Radios;
defined('ABSPATH') || exit;

function radio_url(string $slug): string {
    return origin() . '/radio/' . $slug . '/';
}

function frontend_dir(): string {
    if (defined('A7R_FRONTEND_DIR')) return rtrim(A7R_FRONTEND_DIR, '/\\');
    $wordpress = rtrim(ABSPATH, '/\\');
    $root = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\');
    // WP-CLI can report the WordPress directory as the document root.
    return $root === '' || realpath($root) === realpath($wordpress) ? dirname($wordpress) : $root;
}

function render_route(): void {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) return;
    $path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (!is_string($path) || str_starts_with($path, '/app/')) return;

    if ($path === '/robots.txt') robots();
    if (preg_match('#^/sitemap(?:-([1-9][0-9]{0,5}))?\.xml$#D', $path, $matches)) sitemap((int) ($matches[1] ?? 0));

    if (preg_match('#^/radio/([a-z0-9-]{1,180})/?$#D', $path, $matches)) {
        redirect_portal_origin($path);
        $radio = public_by_slug($matches[1]);
        if (!$radio) {
            html_page('Rádio indisponível', 'Esta rádio não está disponível.', null, false, 404);
        }
        if (!str_ends_with($path, '/')) {
            no_store();
            wp_redirect(radio_url($radio['slug']), 301, 'A7 Rádios');
            exit;
        }
        $description = wp_html_excerpt(preg_replace('/\s+/', ' ', $radio['description']), 155, '…');
        html_page($radio['name'] . ' | A7 Rádios', $description, radio_url($radio['slug']), index_enabled(), 200, $radio);
    }

    $routes = [
        '/' => 'A7 Rádios On-Line | Do Brasil para o mundo',
        '/radios' => 'Rádios | A7 Rádios',
        '/favoritos' => 'Favoritos | A7 Rádios',
        '/login' => 'Entrar | A7 Rádios',
        '/cadastro' => 'Criar conta | A7 Rádios',
        '/confirmar-email' => 'Confirmar e-mail | A7 Rádios',
        '/recuperar-senha' => 'Recuperar senha | A7 Rádios',
        '/termos' => 'Termo de Responsabilidade | A7 Rádios',
        '/privacidade' => 'Privacidade | A7 Rádios',
    ];
    $route = $path === '/' ? '/' : rtrim($path, '/');
    $is_owner = preg_match('#^/painel(?:/dados|/suporte|/radios(?:/nova|/[0-9]+/editar)?)?$#D', $route);
    if (!isset($routes[$route]) && !$is_owner) return;
    redirect_portal_origin($path);
    $is_catalog = in_array($route, ['/', '/radios'], true);
    $index = $is_catalog && empty($_SERVER['QUERY_STRING']) && index_enabled() && has_published();
    $canonical = $is_owner ? null : origin() . ($route === '/' ? '/' : $route . '/');
    $descriptions = [
        '/' => 'Encontre rádios online e ouça suas emissoras favoritas em um só lugar.',
        '/radios' => 'Consulte o catálogo da A7 Rádios e encontre emissoras por nome, categoria ou cidade.',
        '/favoritos' => 'Acesse as Rádios que você marcou como favoritas neste navegador.',
        '/login' => 'Entre na sua conta para cadastrar e acompanhar suas Rádios.',
        '/cadastro' => 'Crie uma conta de proprietário na A7 Rádios On-Line.',
        '/recuperar-senha' => 'Solicite um link para redefinir a senha da sua conta A7 Rádios.',
        '/termos' => 'Consulte o Termo de Responsabilidade vigente na A7 Rádios On-Line.',
        '/privacidade' => 'Consulte a Política de Privacidade vigente na A7 Rádios On-Line.',
    ];
    html_page($routes[$route] ?? 'Painel | A7 Rádios',
        $descriptions[$route] ?? 'Gerencie suas Rádios e acompanhe os envios para análise.', $canonical, $index, 200, null, $route);
}

function redirect_portal_origin(string $path): void {
    $request_origin = (is_ssl() ? 'https://' : 'http://') . strtolower($_SERVER['HTTP_HOST'] ?? '');
    if ($request_origin === origin()) return;
    $query = $_SERVER['QUERY_STRING'] ?? '';
    no_store();
    wp_redirect(origin() . $path . ($query === '' ? '' : '?' . $query), 302, 'A7 Rádios');
    exit;
}

function has_published(): bool {
    global $wpdb;
    $table = table();
    return (bool) $wpdb->get_var("SELECT 1 FROM $table WHERE status = 'approved' LIMIT 1");
}

function front_assets(): array {
    $root = frontend_dir();
    $asset = static function ($path, string $extension) use ($root): ?string {
        if (!is_string($path)) return null;
        $path = ltrim($path, '/');
        if (!preg_match('#^assets/[a-zA-Z0-9_.-]+\.' . $extension . '$#D', $path)) return null;
        return is_file($root . '/' . $path) ? $path : null;
    };

    $path = $root . '/.vite/manifest.json';
    $manifest = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    $entry = $manifest['index.html'] ?? [];
    $file = $asset($entry['file'] ?? null, 'js');
    $declared_css = is_array($entry['css'] ?? null) ? $entry['css'] : [];
    $css = array_values(array_filter(array_map(static fn($path) => $asset($path, 'css'), $declared_css)));
    if ($file && $css && count($css) === count($declared_css)) return ['file' => $file, 'css' => $css];

    // The generated entry contains the same hashed references when a hidden manifest was omitted.
    $path = $root . '/index.html';
    if (!is_file($path)) return [];
    $html = (string) @file_get_contents($path);
    preg_match('~<script\s+type="module"\s+(?:crossorigin\s+)?src="([^"]+)"~', $html, $module);
    preg_match_all('~<link\s+rel="stylesheet"\s+(?:crossorigin\s+)?href="([^"]+)"~', $html, $stylesheets);
    $css = array_map(static fn($path) => $asset($path, 'css'), $stylesheets[1]);
    if (!$css || in_array(null, $css, true)) return [];
    return ['file' => $asset($module[1] ?? null, 'js'), 'css' => array_values(array_unique($css))];
}

function html_page(string $title, string $description, ?string $canonical, bool $index, int $status, ?array $radio = null, string $route = ''): never {
    status_header($status);
    if (!$index) no_store();
    else header('Cache-Control: public, max-age=0, must-revalidate');
    header('Content-Type: text/html; charset=UTF-8');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if (in_array($route, ['/recuperar-senha', '/confirmar-email'], true)) header('Referrer-Policy: no-referrer');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
    $image = $radio ? $radio['image']['url'] : origin() . '/a7-og.jpg';
    $image_srcset = media_srcset($radio['image']['variants'] ?? [], [192, 256, 384, 512]);
    $assets = front_assets();
    $body_title = explode(' | ', $title, 2)[0];
    ?>
<!doctype html>
<html lang="pt-BR"><head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#111013">
<title><?= esc_html($title) ?></title>
<meta name="description" content="<?= esc_attr($description) ?>">
<meta name="robots" content="<?= $index ? 'index, follow' : 'noindex, nofollow' ?>">
<link rel="icon" href="/a7-icon.png">
<?php if ($canonical): ?>
<link rel="canonical" href="<?= esc_url($canonical) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="A7 Rádios On-Line">
<meta property="og:title" content="<?= esc_attr($title) ?>">
<meta property="og:description" content="<?= esc_attr($description) ?>">
<meta property="og:url" content="<?= esc_url($canonical) ?>">
<meta property="og:image" content="<?= esc_url($image) ?>">
<meta name="twitter:card" content="<?= $radio ? 'summary' : 'summary_large_image' ?>">
<meta name="twitter:title" content="<?= esc_attr($title) ?>">
<meta name="twitter:description" content="<?= esc_attr($description) ?>">
<meta name="twitter:image" content="<?= esc_url($image) ?>">
<?php if ($radio): ?>
<script type="application/ld+json"><?= script_json([
    '@context' => 'https://schema.org', '@type' => 'WebPage', 'url' => $canonical, 'name' => $radio['name'],
    'description' => $radio['description'], 'image' => $image, 'inLanguage' => 'pt-BR',
]) ?></script>
<?php endif; endif; ?>
<?php if (!empty($assets['css'])): ?>
<?php foreach ($assets['css'] as $css): ?><link rel="stylesheet" href="/<?= esc_attr($css) ?>">
<?php endforeach; ?>
<?php else: ?>
<style>html{color:#231a21;background:#f8f5f6;font:1rem/1.55 system-ui,sans-serif}body{margin:0}img{max-width:100%;height:auto}.shell{max-width:75rem;margin:auto;padding:1rem}.site-header,.site-footer,.station-hero,.hero{background:#111013;color:#fff}a{color:inherit}.header-inner,.footer-inner,.station-links{display:flex;flex-wrap:wrap;gap:1rem;align-items:center}.navigation{display:flex;flex-wrap:wrap;gap:.75rem}.skip:not(:focus){position:absolute;clip-path:inset(50%)}.station-art{max-width:20rem}.button{display:inline-block;padding:.55rem 1rem;border:1px solid currentColor;border-radius:1rem}input{max-width:100%}</style>
<?php endif; ?>
</head><body><div id="root">
<a class="skip" href="#conteudo">Ir para o conteúdo</a>
<header class="site-header"><div class="shell header-inner">
    <a class="brand" href="/"><img src="/a7-logo.webp" width="212" height="45" alt="A7 Rádios On-Line"></a>
    <nav class="navigation static-nav" aria-label="Navegação principal"><a href="/">Início</a><a href="/radios/">Rádios</a><a href="/#categorias">Categorias</a></nav>
    <a class="account" href="/login/">Entrar</a>
</div></header>
<main id="conteudo" class="main">
<?php if ($radio): ?>
    <header class="station-hero"><div class="shell station-shell">
        <nav class="breadcrumb" aria-label="Você está em"><a href="/">Início</a> / <a href="/radios/">Rádios</a></nav>
        <div class="station-identity">
            <div class="station-art"><img class="cover" width="512" height="512" src="<?= esc_url($image) ?>"<?php if ($image_srcset): ?> srcset="<?= esc_attr($image_srcset) ?>" sizes="(max-width: 639px) 180px, (max-width: 1023px) 240px, min(calc(25vw - 85px), 240px)"<?php endif; ?> alt="<?= esc_attr($radio['image']['alt']) ?>"></div>
            <div class="station-copy"><p class="station-category"><a href="<?= esc_url(add_query_arg('category', $radio['category']['slug'], '/radios/')) ?>"><?= esc_html($radio['category']['name']) ?></a></p>
            <h1><?= esc_html($radio['name']) ?></h1>
            <p class="station-location"><?= esc_html(implode(', ', array_filter([$radio['city'] ?? '', $radio['region'], $radio['country']]))) ?></p>
            <noscript><div class="integrated-player"><audio class="native-player" controls preload="none" src="<?= esc_url($radio['streamUrl']) ?>" aria-label="Ouvir Rádio"></audio>
                <p class="station-visits"><?= esc_html(number_format_i18n($radio['visitCount'])) ?> <?= $radio['visitCount'] === 1 ? 'visita à página' : 'visitas à página' ?></p>
            </div></noscript></div>
        </div>
    </div></header>
    <div class="shell page station-body">
        <section class="station-editorial content-section"><div><h2>Sobre a rádio</h2><p><?= esc_html($radio['description']) ?></p></div>
            <?php
            $app = radio_app_fields($radio);
            $downloads = $app['appLinkMode'] === 'platforms'
                ? ['Android' => $app['androidAppUrl'], 'iPhone' => $app['iphoneAppUrl']]
                : ['Baixar App' => $app['appDownloadUrl']];
            $downloads = array_filter($downloads);
            ?>
            <?php if ($radio['websiteUrl'] || $downloads): ?><div class="station-links">
                <?php if ($radio['websiteUrl']): ?><a class="button secondary" href="<?= esc_url($radio['websiteUrl']) ?>" target="_blank" rel="noopener noreferrer">Visitar site da Rádio</a><?php endif; ?>
                <?php foreach ($downloads as $label => $url): ?><a class="button secondary" href="<?= esc_url($url) ?>" target="_blank" rel="noopener noreferrer"><?= esc_html($label) ?></a><?php endforeach; ?>
            </div><?php endif; ?>
        </section>
        <?php radio_links($radio); ?>
    </div>
<?php elseif ($route === '/'): ?>
    <section class="hero"><div class="shell hero-inner">
        <div class="hero-copy">
            <p class="hero-label">A7 Rádios On-Line</p>
            <h1>Rádios do Brasil<br>em um só <em>lugar</em></h1>
            <p>Encontre emissoras por categoria, região e estilo. Do Brasil para o mundo.</p>
        </div>
        <form class="hero-search" role="search" aria-label="Busca de rádios na página inicial" action="/radios/" method="get">
            <label><input type="search" name="search" aria-label="Buscar rádio, categoria ou cidade" placeholder="Rádio, categoria ou cidade"></label>
            <button class="button primary">Buscar</button>
        </form>
        <div class="hero-categories"><a href="/radios/">Todas as categorias</a></div>
    </div></section>
    <div class="shell page"><?php radio_links(); ?></div>
    <?php home_faq(); ?>
<?php else: ?>
    <div class="shell page"><h1><?= esc_html($route === '/' ? 'Do Brasil para o mundo' : $body_title) ?></h1>
    <?php if ($status === 404 || in_array($route, ['/', '/radios'], true)): ?>
        <p><?= esc_html($description) ?></p>
    <?php else: ?>
        <?php if (in_array($route, ['/termos', '/privacidade'], true)): ?>
            <?php $entry = legal($route === '/termos' ? 'terms' : 'privacy'); ?>
            <?php if ($entry): ?><div class="document-body"><?= document_html($entry) ?></div><?php else: ?><p>O documento aguarda publicação.</p><?php endif; ?>
        <?php else: ?><noscript><p>Ative o JavaScript para usar esta página.</p></noscript><?php endif; ?>
    <?php endif; ?>
    <?php if ($route === '/' || $route === '/radios'): radio_links(); endif; ?>
    <?php if ($route !== '/radios'): ?><p><a href="/radios/">Explorar rádios</a></p><?php endif; ?></div>
<?php endif; ?>
</main>
<footer class="site-footer"><div class="shell footer-inner">
    <a href="/"><img src="/a7-logo.webp" width="212" height="45" alt="A7 Rádios On-Line"></a>
    <div><a href="/termos/">Termo de Responsabilidade</a><a href="/privacidade/">Política de Privacidade</a></div>
    <div><strong>Fale conosco</strong> <a href="mailto:<?= esc_attr(CONTACT_EMAIL) ?>"><?= esc_html(CONTACT_EMAIL) ?></a></div>
    <small>© <?= esc_html(wp_date('Y')) ?> A7 Rádios On-Line</small>
    <a href="https://smartlocal.com.br" target="_blank" rel="noopener noreferrer">Desenvolvido por Douglas Borges - Smart Local</a>
</div></footer>
</div>
<?php if ($radio): ?><script type="application/json" id="a7-initial"><?= script_json($radio) ?></script><?php endif; ?>
<?php if (!empty($assets['file']) && $status === 200): ?><script type="module" src="/<?= esc_attr($assets['file']) ?>"></script><?php endif; ?>
</body></html>
    <?php
    exit;
}

function home_faq(): void {
    $faq = json_decode(file_get_contents(__DIR__ . '/home-faq.json') ?: '', true);
    if (!$faq) return;
    ?>
    <section class="home-faq" aria-labelledby="faq-title"><div class="shell">
        <header class="text-center">
            <p class="eyebrow justify-center"><?= esc_html($faq['eyebrow']) ?></p>
            <h2 id="faq-title"><?= esc_html($faq['title']) ?></h2>
            <p class="muted"><?= esc_html($faq['intro']) ?></p>
        </header>
        <div class="faq-list mx-auto max-w-3xl">
            <?php foreach ($faq['items'] as $item): ?>
            <details>
                <summary><?= esc_html($item['question']) ?><span class="faq-expand" aria-hidden="true">+</span><span class="faq-collapse" aria-hidden="true">−</span></summary>
                <div class="faq-answer"><p><?= esc_html($item['answer']) ?></p></div>
            </details>
            <?php endforeach; ?>
        </div>
    </div></section>
    <?php
}

function script_json(array $data): string {
    return wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

function radio_links(?array $radio = null): void {
    global $wpdb;
    $table = table();
    $where = $radio ? $wpdb->prepare('AND category = %d AND id <> %d', $radio['category']['id'], $radio['id']) : '';
    $limit = $radio ? 4 : 10;
    $rows = $wpdb->get_results("SELECT slug, published_name FROM $table WHERE status = 'approved' $where ORDER BY approved_at DESC, id DESC LIMIT $limit", ARRAY_A);
    if (!$rows) return;
    echo '<section><h2>' . ($radio ? 'Você também pode gostar' : 'Novidades') . '</h2><ul>';
    foreach ($rows as $row) {
        echo '<li><a href="' . esc_url(radio_url($row['slug'])) . '">' . esc_html($row['published_name']) . '</a></li>';
    }
    echo '</ul></section>';
}

function robots(): never {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-cache');
    echo "User-agent: *\nDisallow: /app/wp-admin/\nDisallow: /app/wp-login.php\n";
    if (index_enabled()) echo 'Sitemap: ' . origin() . "/sitemap.xml\n";
    exit;
}

function sitemap(int $page): never {
    global $wpdb;
    $table = table();
    $batch = 5000;
    $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'approved'");
    $pages = max(1, (int) ceil($count / $batch));
    if ($page > $pages) {
        status_header(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Sitemap indisponível.';
        exit;
    }
    header('Content-Type: application/xml; charset=UTF-8');
    if (!index_enabled()) no_store();
    else header('Cache-Control: no-cache');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    if (!$page && $pages > 1) {
        echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        for ($i = 1; $i <= $pages; ++$i) {
            echo '<sitemap><loc>' . esc_xml(origin() . '/sitemap-' . $i . '.xml') . '</loc></sitemap>';
        }
        echo '</sitemapindex>';
    } else {
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT slug, updated_at FROM $table WHERE status = 'approved' ORDER BY id LIMIT %d OFFSET %d",
            $batch, (max(1, $page) - 1) * $batch
        ), ARRAY_A);
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($rows as $row) {
            echo '<url><loc>' . esc_xml(radio_url($row['slug'])) . '</loc><lastmod>' .
                esc_xml(published_time($row['updated_at'])) . '</lastmod></url>';
        }
        echo '</urlset>';
    }
    exit;
}
