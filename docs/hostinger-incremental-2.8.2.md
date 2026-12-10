# Atualização incremental 2.8.1 → 2.8.2

O link **Como cadastrar minha rádio?**, ao lado de **Cadastrar Rádio**, passa a ficar branco no painel do proprietário. O pacote atualiza o frontend. O plugin WordPress permanece na versão 2.8.0.

## Instalação na Hostinger

1. Confira o SHA-256 do ZIP no `release.json`. Extraia o pacote no computador. Na pasta extraída, confira o conteúdo com `sha256sum --strict -c SHA256SUMS.txt` ou use `Get-FileHash -Algorithm SHA256` no PowerShell e compare os valores.
2. No Gerenciador de Arquivos, abra a raiz `public_html` do domínio. Antes de substituir qualquer arquivo, guarde cópias de `public_html/index.html` e `public_html/.vite/manifest.json` fora da raiz pública e preserve os assets da 2.8.1.
3. Envie primeiro os novos arquivos de `public_html/assets/` do pacote para a pasta `assets/` da hospedagem. Depois substitua `public_html/.vite/manifest.json` e `public_html/index.html`, nessa ordem. O ZIP inclui a pasta `public_html` para indicar os caminhos de destino. Envie os arquivos para as pastas existentes.

## Validação em produção

Entre com uma conta de proprietário em [a7radios.com.br](https://a7radios.com.br/), abra [o painel](https://a7radios.com.br/painel/) e recarregue a página. Confira que o texto **Como cadastrar minha rádio?**, ao lado de **Cadastrar Rádio**, aparece branco em desktop e no celular. No desktop, confira a cor também ao passar o mouse. Clique no link e confirme que o tutorial abre. Se o navegador ainda exibir a versão anterior, recarregue sem cache e confira se a página carrega os novos arquivos de `assets/` incluídos no ZIP.

## Rollback

Restaure o `.vite/manifest.json` e o `index.html` da 2.8.1 que você guardou, nos caminhos originais. Mantenha os assets antigos disponíveis e recarregue o painel para confirmar o retorno à versão anterior.
