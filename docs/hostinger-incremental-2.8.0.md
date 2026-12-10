# Atualização incremental 2.7.1 → 2.8.0

Base da atualização: frontend 2.7.1 e plugin 2.7.0. O pacote contém os assets com hash, `index.html`, `.vite/manifest.json`, e três arquivos do plugin (`a7-radios.php`, `public.php` e `home-faq.json`). Confira o SHA-256 do ZIP no `release.json` e valide `SHA256SUMS.txt` após extrair o pacote localmente.

## Instalação

1. Antes da troca, guarde cópias do `public_html/index.html`, `public_html/.vite/manifest.json` e dos arquivos `a7-radios.php` e `public.php` do plugin ativo. Confirme se já existe um `home-faq.json` e guarde-o nesse caso. Registre a versão vigente da Política de Privacidade. Preserve os assets da versão anterior e guarde os backups fora do diretório público.
2. Na seção 7 da Política de Privacidade vigente em **WordPress → A7 Rádios → Documentos aprovados**, acrescente apenas o parágrafo abaixo, preservando o restante do texto e registrando uma nova versão no histórico.

   > Ao abrir um tutorial em vídeo, seu navegador se conecta ao Vimeo, que hospeda e reproduz o vídeo. O Vimeo pode receber informações técnicas da conexão, como endereço IP, navegador e origem da página, e utilizar cookies ou armazenamento conforme suas próprias práticas de privacidade.

3. Envie os assets com hash para `public_html/assets/`. Envie `home-faq.json`, `public.php` e `a7-radios.php`, nessa ordem, para `public_html/app/wp-content/plugins/a7-radios/`. Por fim, substitua juntos `.vite/manifest.json` e `index.html` nos caminhos correspondentes da raiz. Nenhuma migração de banco, alteração do `wp-config.php` ou mesclagem de regras Apache é necessária para esta versão.
4. Confira em produção o FAQ no HTML inicial, a política publicada, o estado `index, follow` da Home e de uma rádio aprovada e `noindex` no painel. Verifique contato, rotas autenticadas e reprodução dos quatro vídeos no domínio principal. Se a hospedagem servir HTML antigo, invalide apenas o cache das páginas afetadas.

## Rollback

Restaure o manifesto e o HTML do frontend 2.7.1 e os dois PHP anteriores do plugin ativo. Restaure o `home-faq.json` anterior, se existia. A versão anterior ignora o arquivo novo, que pode ser removido após a restauração do PHP. Mantenha os assets com hash das duas versões até confirmar a recuperação. Se o tutorial sair de produção, publique novamente o texto anterior da Política a partir do histórico, preservando a trilha de versões.
