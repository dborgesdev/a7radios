# A7 Rádios On-Line · Atualização incremental 2.5.1 → 2.6.0

Use este ZIP sobre a instalação definitiva 2.5.1. A pasta `public_html/` representa a raiz existente. Os demais arquivos do ZIP são materiais de conferência e operação.

## Instalação

1. Compare o SHA-256 do ZIP com o `release.json` da 2.6.0. Extraia localmente e execute `sha256sum --strict -c SHA256SUMS.txt` na raiz extraída. Confira os PHP da instalação 2.5.1 pelo comando SSH abaixo e esclareça divergências antes de substituir arquivos.
2. Na janela de manutenção, guarde cópias dos quatro PHP que serão sobrescritos, de `index.html`, de `.vite/manifest.json` e do `.htaccess` da raiz. Garanta que o diretório do WordPress, as imagens, os arquivos de configuração e o banco estejam cobertos por backup.
3. Envie primeiro o JS e o CSS novos de `public_html/assets/`. Preserve os assets antigos. Copie os cinco PHP ao plugin `app/wp-content/plugins/a7-radios/`, de preferência enviando o novo `contact.php` antes de atualizar `a7-radios.php`.
4. Na expressão da regra de rotas conhecidas do `.htaccess` da raiz, troque apenas `painel(?:/dados|/radios` por `painel(?:/dados|/suporte|/radios`. Preserve as outras regras e `app/.htaccess`. Envie `index.html` e `.vite/manifest.json` em conjunto. Este incremental usa a tabela de limites e os diretórios de mídia existentes.
5. Confira a home, uma rádio, o painel e o acesso direto a `/painel/suporte/` com `no-store` e `noindex`. No WordPress, abra **A7 Rádios → Documentos aprovados**, confira a política-base `20261123-183545-7be5fd31` e publique o Markdown aprovado em `POLITICA-DE-PRIVACIDADE.md` no campo da Política de Privacidade. Confirme o novo registro no histórico e a redação em `/privacidade/`. Se a versão-base divergir, preserve a alteração mais recente e reconcilie o texto antes de publicar.
6. Faça um envio controlado. Registre o retorno do formulário, o aceite do transporte GoSMTP/Brevo, o recebimento no Gmail e o endereço preenchido ao clicar em **Responder**.

## Rollback

Na janela de manutenção, restaure os quatro PHP anteriores, retire `contact.php`, restaure `index.html` e `.vite/manifest.json` da 2.5.1 e reverta a inclusão de `/suporte` na regra da raiz. Preserve as demais regras, os assets com hash, o banco corrente, as mídias e as configurações. Confira a home, uma rádio, o login e o painel. Se a política já tiver sido publicada e for necessário revertê-la, use uma nova publicação com a redação anterior pelo painel de documentos. Preserve o histórico.

## Conferência dos 14 PHP da 2.5.1

Em Bash ou Git Bash, preencha `PORTA`, `USUARIO@HOST` e o caminho de domínio confirmado no hPanel. Execute com o manifesto de referência `a7radios-2.5.1-php-sha256.txt` ao lado. O SSH usa a chave de host já verificada e apenas lê os arquivos informados.

```bash
ssh -p PORTA USUARIO@HOST 'cd "$HOME/domains/a7radios.com.br/public_html/app/wp-content/plugins/a7-radios" && sha256sum --strict -c -' < a7radios-2.5.1-php-sha256.txt
```

## Verificação privada de REMOTE_ADDR

Prefira solicitar à Hostinger uma verificação entre duas redes controladas que informe o valor visto no **PHP web**, a configuração de confiança do proxy e o tratamento de acessos diretos. Os cabeçalhos da resposta pública e o PHP CLI sozinhos não demonstram o valor visto pelo PHP web.

Se for necessário medir na conta, use um MU plugin temporário em uma janela curta. O exemplo abaixo observa somente a rota pública de privacidade que já existe, exige um segredo aleatório e grava apenas `igual` ou `diferente` em um arquivo privado fora de `public_html`. Gere um segredo de 256 bits na conta com `umask 077; openssl rand -hex 32 > "$HOME/.a7-ip-probe-key"`. No código, substitua os dois caminhos absolutos pelos da conta e instale temporariamente em `app/wp-content/mu-plugins/a7-ip-probe.php`.

```php
<?php
add_action('init', static function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' ||
        parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) !== '/app/wp-json/a7-radios/v1/privacy') return;
    $key = trim((string) @file_get_contents('/CAMINHO/PRIVADO/.a7-ip-probe-key'));
    if (strlen($key) !== 64 || !hash_equals($key, $_SERVER['HTTP_X_A7_PROBE'] ?? '')) return;
    $expected = $_SERVER['HTTP_X_A7_EXPECTED_IP'] ?? '';
    if (!filter_var($expected, FILTER_VALIDATE_IP)) return;
    $received = $_SERVER['REMOTE_ADDR'] ?? '';
    $match = filter_var($received, FILTER_VALIDATE_IP) && inet_pton($received) === inet_pton($expected);
    file_put_contents('/CAMINHO/PRIVADO/.a7-ip-probe-result', $match ? "igual\n" : "diferente\n", FILE_APPEND | LOCK_EX);
});
```

Crie previamente o arquivo de resultados com permissão 600 para o usuário PHP. De cada rede, use o próprio endereço público na mesma família escolhida para o curl (`-4` ou `-6`). Leia o segredo em variável local sem imprimi-lo. Envie uma solicitação autenticada pelo segredo e consulte o arquivo privado após cada solicitação.

```bash
curl -4 -fsS -o /dev/null -H 'Cache-Control: no-cache' -H "X-A7-Probe: $SEGREDO" -H "X-A7-Expected-IP: $MEU_IP" "https://a7radios.com.br/app/wp-json/a7-radios/v1/privacy?a7_probe=$(date +%s)"
```

Ao concluir, retire o MU plugin, o segredo e o arquivo privado. Confirme a remoção pelo SSH. Um resultado divergente ou ausente exige confirmação com a Hostinger antes de considerar a limitação por IP individual homologada.
