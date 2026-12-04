# A7 Rádios On-Line · Atualização incremental 2.5.0 → 2.5.1

Use o ZIP em uma instalação íntegra da 2.5.0. A pasta `public_html/` representa a raiz existente.

## Instalação

1. Compare o SHA-256 do ZIP com o `release.json` distribuído junto aos pacotes. Extraia localmente e verifique os arquivos com `sha256sum -c SHA256SUMS.txt` ou uma ferramenta equivalente.
2. Faça backup do banco, da configuração, dos dois diretórios de mídia, dos quatro PHP do plugin, do `index.html` e de `.vite/manifest.json`. Preserve os assets com hash da 2.5.0.
3. Envie primeiro os arquivos de `public_html/assets/`. Substitua os quatro PHP nos caminhos correspondentes dentro do plugin. Publique por último o `index.html` e o manifesto Vite do ZIP. Mescle o conteúdo na raiz existente, sem criar `public_html/public_html`.
4. Preserve `wp-config.php`, os dois `.htaccess`, as mídias e os valores de `A7R_FRONTEND_DIR`, `A7R_STATIC_MEDIA` e eventuais exceções SHOUTcast. Em `public_html/app/`, execute `wp a7-radios migrate-images`.
5. Homologue um logo aprovado, uma revisão privada, substituição com revogação e reprodução com uma rádio do `s02`, a porta 7038 do `s04` e uma rádio sem metadados. Registre o resultado do PHP web separadamente do CLI.

## Rollback

Restaure os quatro PHP, o `index.html` e o manifesto Vite da 2.5.0 como conjunto. Mantenha os assets antigos, os WebP, a configuração e o banco atual. Confira uma página de rádio, as imagens e o acesso ao painel. A investigação da conexão MySQL permanece com a Hostinger.
