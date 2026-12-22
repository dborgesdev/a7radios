<?php
declare(strict_types=1);

// Internal packager. The release command promotes the complete, verified directory.
function archive(string $path, array $files): void
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        throw new RuntimeException("Não foi possível criar " . basename($path));
    }
    foreach ($files as $entry => $file) {
        if (is_link($file) || !is_file($file) || !$zip->addFile($file, $entry)) {
            throw new RuntimeException("Entrada inválida: $entry");
        }
    }
    if (!$zip->close() || $zip->open($path, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) {
        throw new RuntimeException("Falha de integridade em " . basename($path));
    }
    try {
        if ($zip->numFiles !== count($files)) throw new RuntimeException('Inventário do ZIP divergente.');
        foreach ($files as $entry => $file) {
            $stream = $zip->getStream($entry);
            if ($stream === false) throw new RuntimeException("Entrada ausente: $entry");
            $hash = hash_init('sha256');
            hash_update_stream($hash, $stream);
            fclose($stream);
            if (!hash_equals(hash_file('sha256', $file), hash_final($hash))) {
                throw new RuntimeException("Hash divergente: $entry");
            }
        }
    } finally {
        $zip->close();
    }
}

function changed_files(array $files, string $baseline, string $expected_hash, bool $normalize_text = false): array
{
    if (!is_file($baseline) || !hash_equals($expected_hash, hash_file('sha256', $baseline))) {
        throw new RuntimeException('Pacote-base ausente ou com SHA-256 divergente: ' . basename($baseline));
    }
    $zip = new ZipArchive();
    if ($zip->open($baseline, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) {
        throw new RuntimeException('ZIP-base inválido: ' . basename($baseline));
    }
    try {
        return array_filter($files, static function (string $file, string $entry) use ($zip, $normalize_text): bool {
            $stream = $zip->getStream($entry);
            if ($stream === false) return true;
            try {
                // Exclude checkout-only line ending changes in plugin source files.
                if ($normalize_text && preg_match('/\.(?:php|js|css)$/D', $entry)) {
                    $current = file_get_contents($file);
                    $previous = stream_get_contents($stream);
                    if ($current === false || $previous === false) throw new RuntimeException('Falha ao comparar ' . $entry);
                    return str_replace("\r\n", "\n", $current) !== str_replace("\r\n", "\n", $previous);
                }
                $hash = hash_init('sha256');
                hash_update_stream($hash, $stream);
                return !hash_equals(hash_file('sha256', $file), hash_final($hash));
            } finally {
                fclose($stream);
            }
        }, ARRAY_FILTER_USE_BOTH);
    } finally {
        $zip->close();
    }
}

function incremental_251(string $staging, string $output, array $plugin, array $frontend): string
{
    $base = getenv('A7_RELEASE_BASE_DIR') ?: 'release/definitivos/2.5.0';
    $plugin = changed_files($plugin, "$base/a7-radios-wordpress-2.5.0.zip", '2a61cf89c6131c66099f09ac294de72b36a9236eb43f1cfcadac8791cf1e22dd', true);
    $frontend = changed_files($frontend, "$base/a7-radios-frontend-2.5.0.zip", '93edc5c868e20a2b19288cacf85e5f87bea1a31c9ada5de03526f693e4b8ce98');
    $allowed_plugin = ['a7-radios/a7-radios.php', 'a7-radios/media.php', 'a7-radios/metadata.php', 'a7-radios/public.php'];
    if (array_diff(array_keys($plugin), $allowed_plugin) || array_diff($allowed_plugin, array_keys($plugin))) {
        throw new RuntimeException('Inventário incremental do plugin inesperado: ' . implode(', ', array_keys($plugin)));
    }
    if (!isset($frontend['index.html'], $frontend['.vite/manifest.json'])) {
        throw new RuntimeException('Build incremental sem HTML ou manifesto atualizado.');
    }
    $payload = [];
    foreach ($frontend as $entry => $file) {
        if (!in_array($entry, ['index.html', '.vite/manifest.json'], true) && !preg_match('#^assets/[\w.-]+\.(?:js|css)$#D', $entry)) {
            throw new RuntimeException('Arquivo inesperado no frontend incremental: ' . $entry);
        }
        $payload['public_html/' . $entry] = $file;
    }
    foreach ($plugin as $entry => $file) $payload['public_html/app/wp-content/plugins/' . $entry] = $file;
    ksort($payload);
    $checksums = '';
    foreach ($payload as $entry => $file) $checksums .= hash_file('sha256', $file) . "  $entry\n";
    if (file_put_contents("$staging/SHA256SUMS.txt", $checksums) === false) throw new RuntimeException('Falha ao gravar checksums incrementais.');
    $name = 'a7-radios-hostinger-incremental-2.5.0-para-2.5.1.zip';
    archive("$output/$name", $payload + [
        'ATUALIZACAO.md' => 'docs/hostinger-incremental-2.5.1.md',
        'SHA256SUMS.txt' => "$staging/SHA256SUMS.txt",
    ]);
    return $name;
}

function incremental_260(string $staging, string $output, array $plugin, array $frontend): string
{
    $base = getenv('A7_RELEASE_BASE_DIR') ?: 'release/definitivos/2.5.1';
    $plugin = changed_files($plugin, "$base/a7-radios-wordpress-2.5.1.zip", '1b7277190859784d45a382e025a6b21d8aa42b842f310ccd72f25dcb2b1f814d', true);
    $frontend = changed_files($frontend, "$base/a7-radios-frontend-2.5.1.zip", '966f44f07293c414bde7a7615bab8c3c1c703ad2e05125f698aa42d2960b589d');
    $expected = array_map(static fn($name) => "a7-radios/$name.php", ['a7-radios', 'api', 'auth', 'contact', 'public']);
    if (array_diff(array_keys($plugin), $expected) || array_diff($expected, array_keys($plugin))) {
        throw new RuntimeException('Inventário PHP da atualização 2.6.0 divergente.');
    }
    if (!isset($frontend['index.html'], $frontend['.vite/manifest.json'])) {
        throw new RuntimeException('Build incremental sem HTML ou manifesto atualizado.');
    }
    $payload = [];
    foreach ($frontend as $entry => $file) {
        if (!in_array($entry, ['index.html', '.vite/manifest.json'], true) && !preg_match('#^assets/[\w.-]+\.(?:js|css)$#D', $entry)) {
            throw new RuntimeException("Arquivo inesperado no frontend incremental: $entry");
        }
        $payload['public_html/' . $entry] = $file;
    }
    foreach ($plugin as $entry => $file) $payload['public_html/app/wp-content/plugins/' . $entry] = $file;
    $payload['ATUALIZACAO.md'] = 'docs/hostinger-incremental-2.6.0.md';
    $payload['POLITICA-DE-PRIVACIDADE.md'] = 'docs/politica-de-privacidade.md';
    $payload['a7radios-2.5.1-php-sha256.txt'] = 'docs/a7radios-2.5.1-php-sha256.txt';
    ksort($payload);
    $checksums = '';
    foreach ($payload as $entry => $file) $checksums .= hash_file('sha256', $file) . "  $entry\n";
    if (file_put_contents("$staging/SHA256SUMS.txt", $checksums) === false) throw new RuntimeException('Falha ao gravar checksums incrementais.');
    $name = 'a7-radios-hostinger-incremental-2.5.1-para-2.6.0.zip';
    archive("$output/$name", $payload + ['SHA256SUMS.txt' => "$staging/SHA256SUMS.txt"]);
    return $name;
}

function incremental_280(string $staging, string $output, array $plugin, array $frontend): string
{
    // Version 2.7.1 changed only the frontend entrypoint and its hashed assets.
    $base = getenv('A7_RELEASE_BASE_DIR') ?: 'release/definitivos/2.7.0';
    $plugin = changed_files($plugin, "$base/a7-radios-wordpress-2.7.0.zip",
        '55309f118082992595d0668b799f4a653c25cbe5a4422b855d01f8976203033a', true);
    $changed = changed_files($frontend, "$base/a7-radios-frontend-2.7.0.zip",
        '729fc4a3e7efd56b035032b2ed2b9e76f51170f09250296ee4bbef72302724ec');
    $entry = json_decode(file_get_contents($frontend['.vite/manifest.json']), true, 512, JSON_THROW_ON_ERROR)['index.html'];
    $expectedFrontend = ['index.html', '.vite/manifest.json', $entry['file'], ...$entry['css']];
    $expectedPlugin = ['a7-radios/a7-radios.php', 'a7-radios/public.php', 'a7-radios/home-faq.json'];
    if (array_diff(array_keys($changed), $expectedFrontend) || array_diff($expectedFrontend, array_keys($changed))
        || array_diff(array_keys($plugin), $expectedPlugin) || array_diff($expectedPlugin, array_keys($plugin))) {
        throw new RuntimeException('Inventário incremental da atualização 2.8.0 divergente.');
    }
    $payload = ['ATUALIZACAO.md' => 'docs/hostinger-incremental-2.8.0.md'];
    foreach ($changed as $path => $file) $payload['public_html/' . $path] = $file;
    foreach ($plugin as $path => $file) $payload['public_html/app/wp-content/plugins/' . $path] = $file;
    ksort($payload);
    $checksums = '';
    foreach ($payload as $path => $file) $checksums .= hash_file('sha256', $file) . "  $path\n";
    if (file_put_contents("$staging/SHA256SUMS.txt", $checksums) === false) {
        throw new RuntimeException('Falha ao gravar checksums incrementais.');
    }
    $name = 'a7-radios-hostinger-incremental-2.7.1-para-2.8.0.zip';
    archive("$output/$name", $payload + ['SHA256SUMS.txt' => "$staging/SHA256SUMS.txt"]);
    return $name;
}

function incremental_290(string $staging, string $output, array $plugin, array $frontend): string
{
    // Releases 2.8.1 and 2.8.2 replaced only the frontend entrypoint and its hashed assets.
    $base = getenv('A7_RELEASE_BASE_DIR') ?: 'release/definitivos/2.8.0';
    $plugin = changed_files($plugin, "$base/a7-radios-wordpress-2.8.0.zip",
        '54d7adfd72863ee7aeaa134fc9f3b252c34bfa951ce25266ef3a3f0040990564', true);
    $changed = changed_files($frontend, "$base/a7-radios-frontend-2.8.0.zip",
        '215ecedf85aaf7f63dfb4bcafcdfe973b476e7109274e1f6018c6b44777e76b1');
    $entry = json_decode(file_get_contents($frontend['.vite/manifest.json']), true, 512, JSON_THROW_ON_ERROR)['index.html'];
    $expectedFrontend = ['index.html', '.vite/manifest.json', $entry['file'], ...$entry['css'], 'a7-radios-banner.webp'];
    $expectedPlugin = ['a7-radios/a7-radios.php', 'a7-radios/moderation-mail.php',
        'a7-radios/partnership-banner.json', 'a7-radios/store.php'];
    if (array_diff(array_keys($changed), $expectedFrontend) || array_diff($expectedFrontend, array_keys($changed))
        || array_diff(array_keys($plugin), $expectedPlugin) || array_diff($expectedPlugin, array_keys($plugin))) {
        throw new RuntimeException('Inventário incremental da atualização 2.9.0 divergente.');
    }
    $payload = ['ATUALIZACAO.md' => 'docs/hostinger-incremental-2.9.0.md'];
    foreach ($changed as $path => $file) $payload['public_html/' . $path] = $file;
    foreach ($plugin as $path => $file) $payload['public_html/app/wp-content/plugins/' . $path] = $file;
    ksort($payload);
    $checksums = '';
    foreach ($payload as $path => $file) $checksums .= hash_file('sha256', $file) . "  $path\n";
    if (file_put_contents("$staging/SHA256SUMS.txt", $checksums) === false) {
        throw new RuntimeException('Falha ao gravar checksums incrementais.');
    }
    $name = 'a7-radios-hostinger-incremental-2.8.2-para-2.9.0.zip';
    archive("$output/$name", $payload + ['SHA256SUMS.txt' => "$staging/SHA256SUMS.txt"]);
    return $name;
}

try {
    $staging = realpath($argv[1] ?? '');
    $local = realpath('.local');
    if (!$staging || !$local || dirname($staging) !== $local || !str_starts_with(basename($staging), 'release-')) {
        throw new RuntimeException('Use a área temporária criada pelo comando pnpm release.');
    }
    $input = json_decode(file_get_contents("$staging/inputs.json"), true, 512, JSON_THROW_ON_ERROR);
    $manifest = $input['manifest'];
    $version = $manifest['version'];
    if (!preg_match('/^\d+\.\d+\.\d+$/D', $version)) throw new RuntimeException('Versão inválida.');
    $output = "$staging/output";
    if (!mkdir($output)) throw new RuntimeException('Falha ao criar área de saída.');

    $wordpress = "a7-radios-wordpress-$version.zip";
    $frontend = "a7-radios-frontend-$version.zip";
    $hostinger = "a7-radios-hostinger-$version.zip";
    $prefix = 'wordpress/plugins/';
    $files = [];
    foreach ($input['pluginFiles'] as $file) {
        if (!preg_match('#^wordpress/plugins/a7-radios/(?:[\w.-]+/)*[\w.-]+$#D', $file)
            || array_intersect(explode('/', $file), ['.', '..'])) {
            throw new RuntimeException('Caminho de plugin inválido.');
        }
        $files[substr($file, strlen($prefix))] = $file;
    }
    $header = file_get_contents($files['a7-radios/a7-radios.php']);
    $frontendBase = [
        '2.7.1' => ['2.7.0', '729fc4a3e7efd56b035032b2ed2b9e76f51170f09250296ee4bbef72302724ec'],
        '2.8.1' => ['2.8.0', '215ecedf85aaf7f63dfb4bcafcdfe973b476e7109274e1f6018c6b44777e76b1'],
        // The 2.8.1 incremental replaced only the entrypoint and its hashed assets.
        '2.8.2' => ['2.8.0', '215ecedf85aaf7f63dfb4bcafcdfe973b476e7109274e1f6018c6b44777e76b1'],
        '2.9.1' => ['2.9.0', '7ef5ba57373a86d72b69ba61c2ef2c2a669aca15d550354fd4dab357f74d7b44'],
    ][$version] ?? null;
    if (!preg_match('/^ \* Version: ([\d.]+)\s*$/m', $header, $match) || $match[1] !== ($frontendBase[0] ?? $version)) {
        throw new RuntimeException('Versão do ZIP diverge do cabeçalho do plugin.');
    }
    if (!$frontendBase) archive("$output/$wordpress", $files);
    $plugin = $files;

    $files = [];
    $dist = new RecursiveDirectoryIterator('dist', FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($dist, RecursiveIteratorIterator::SELF_FIRST) as $file) {
        if ($file->isLink()) throw new RuntimeException('O build contém um link simbólico.');
        if ($file->isDir()) continue;
        $entry = str_replace('\\', '/', substr($file->getPathname(), strlen('dist/')));
        if ($entry !== '.htaccess') $files[$entry] = $file->getPathname();
    }
    if (!isset($files['index.html'], $files['.vite/manifest.json'])) {
        throw new RuntimeException('Frontend sem HTML ou manifesto.');
    }
    if ($frontendBase) {
        [$baseVersion, $baseHash] = $frontendBase;
        $base = getenv('A7_RELEASE_BASE_DIR') ?: "release/definitivos/$baseVersion";
        $changed = changed_files($files, "$base/a7-radios-frontend-$baseVersion.zip", $baseHash);
        $entry = json_decode(file_get_contents($files['.vite/manifest.json']), true, 512, JSON_THROW_ON_ERROR)['index.html'];
        $expected = ['index.html', '.vite/manifest.json', $entry['file'], ...$entry['css']];
        if (array_diff(array_keys($changed), $expected) || array_diff($expected, array_keys($changed))) {
            throw new RuntimeException("Inventário incremental do frontend $version divergente.");
        }
        $name = "a7-radios-hostinger-incremental-frontend-$version.zip";
        $payload = ['ATUALIZACAO.md' => "docs/hostinger-incremental-$version.md"];
        foreach ($changed as $path => $file) $payload['public_html/' . $path] = $file;
        ksort($payload);
        $checksums = '';
        foreach ($payload as $path => $file) $checksums .= hash_file('sha256', $file) . "  $path\n";
        if (file_put_contents("$staging/SHA256SUMS.txt", $checksums) === false) throw new RuntimeException('Falha ao gravar checksums incrementais.');
        archive("$output/$name", $payload + ['SHA256SUMS.txt' => "$staging/SHA256SUMS.txt"]);
        $packages = [$name];
    } else {
        archive("$output/$frontend", $files);

        $instructions = "A7 Rádios On-Line $version\nCommit: {$manifest['commit']}\n\n"
            . "Siga a ordem de instalação, migração e rollback em HOSTINGER.md.\n"
            . "Mescle as regras de htaccess-raiz.txt na raiz. Preserve /app/.htaccess.\n"
            . "Use os dois pacotes internos da mesma versão. Confira release.json distribuído com este ZIP.\n";
        if (file_put_contents("$staging/ATUALIZACAO.txt", $instructions) === false) {
            throw new RuntimeException('Falha ao gravar instruções.');
        }
        archive("$output/$hostinger", [
            $wordpress => "$output/$wordpress",
            $frontend => "$output/$frontend",
            'ATUALIZACAO.txt' => "$staging/ATUALIZACAO.txt",
            'HOSTINGER.md' => 'docs/hostinger.md',
            'htaccess-raiz.txt' => 'dist/.htaccess',
        ] + ($version === '2.6.0' ? ['POLITICA-DE-PRIVACIDADE.md' => 'docs/politica-de-privacidade.md'] : []));

        $packages = [$wordpress, $frontend, $hostinger];
        if ($version === '2.5.1') $packages[] = incremental_251($staging, $output, $plugin, $files);
        if ($version === '2.6.0') $packages[] = incremental_260($staging, $output, $plugin, $files);
        if ($version === '2.8.0') $packages[] = incremental_280($staging, $output, $plugin, $files);
        if ($version === '2.9.0') $packages[] = incremental_290($staging, $output, $plugin, $files);
    }
    $manifest['sha256'] = [];
    foreach ($packages as $name) {
        $manifest['sha256'][$name] = hash_file('sha256', "$output/$name");
    }
    if (file_put_contents("$output/release.json", json_encode(
        $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    ) . "\n") === false) throw new RuntimeException('Falha ao gravar manifesto.');
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
