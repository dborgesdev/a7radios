# Atualização incremental 2.8.2 → 2.9.0

O pacote parte do frontend 2.8.2 e do plugin WordPress 2.8.0. A atualização disponibiliza o banner de parceria no cadastro e no suporte, além da confirmação por e-mail de novos cadastros. A análise da inclusão do banner permanece manual.

## Ordem de atualização manual na Hostinger

1. Compare o SHA-256 do ZIP com o valor em `release.json`. Extraia o pacote localmente e confira os arquivos em `SHA256SUMS.txt`. Antes de substituir arquivos, salve cópias do plugin, de `public_html/index.html` e de `public_html/.vite/manifest.json` fora da raiz pública. Preserve os assets antigos.
2. Envie `public_html/a7-radios-banner.webp` para a raiz `public_html/` e os novos arquivos de `public_html/assets/` para `public_html/assets/`. Confira que o banner responde HTTP 200 com `Content-Type: image/webp` e carrega a partir de outro domínio. Se a CDN devolver um 404 armazenado, limpe o cache dessa URL.
3. Em `public_html/app/wp-content/plugins/a7-radios/`, envie primeiro `partnership-banner.json`. Substitua `moderation-mail.php`, depois `store.php`, e por último `a7-radios.php`. Mantenha as demais configurações e arquivos do plugin.
4. Substitua `public_html/.vite/manifest.json` e, em seguida, `public_html/index.html`. Confira que as páginas carregam o novo JS e CSS. Preserve as regras de rewrite da raiz e de `/app/`.

## Homologação e rollback

- Abra as instruções pelo formulário e pelo suporte. Teste download e cópia em desktop e celular.
- Envie uma nova rádio de teste para análise. Confirme o modal automático, o status pendente e a entrega de um único e-mail pelo transporte da hospedagem. Abra o link direto do banner no e-mail e confira o código HTML em um site externo.
- Para reverter, restaure o manifesto e o HTML juntos e recoloque os arquivos anteriores do plugin. Mantenha o WebP publicado para preservar os links de e-mails emitidos e as incorporações externas. Preserve os cadastros e o histórico do WordPress.
