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
    if (!preg_match('/^ \* Version: ([\d.]+)\s*$/m', $header, $match) || $match[1] !== $version) {
        throw new RuntimeException('Versão do ZIP diverge do cabeçalho do plugin.');
    }
    archive("$output/$wordpress", $files);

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
    ]);

    $manifest['sha256'] = [];
    foreach ([$wordpress, $frontend, $hostinger] as $name) {
        $manifest['sha256'][$name] = hash_file('sha256', "$output/$name");
    }
    if (file_put_contents("$output/release.json", json_encode(
        $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    ) . "\n") === false) throw new RuntimeException('Falha ao gravar manifesto.');
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
