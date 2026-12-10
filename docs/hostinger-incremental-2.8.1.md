# Atualização incremental 2.8.0 → 2.8.1

A correção padroniza ambos os tutoriais em 16:9 no desktop e 6:13 no mobile. A atualização contém somente o frontend. O plugin WordPress instalado continua na versão 2.8.0.

## Instalação

1. Confira o SHA-256 do ZIP em `release.json`. Extraia o pacote localmente e confira os arquivos com `sha256sum --strict -c SHA256SUMS.txt`.
2. Guarde `public_html/index.html` e `public_html/.vite/manifest.json` fora da raiz pública. Preserve os assets com hash da versão 2.8.0.
3. Envie os novos arquivos de `public_html/assets/` primeiro. Depois substitua `.vite/manifest.json` e `index.html` nos caminhos correspondentes da raiz.
4. Confira na Home a reprodução dos dois tutoriais em desktop e mobile. Verifique o HTML inicial do FAQ e a indexação pública.

## Rollback

Restaure o manifesto e o HTML guardados da 2.8.0. Como os assets antigos continuam disponíveis, essas páginas voltam a apontar para o frontend anterior.
