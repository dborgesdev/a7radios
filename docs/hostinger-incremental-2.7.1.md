# Atualização incremental de frontend 2.7.1

Os ZIPs definitivos de frontend 2.6.0 e 2.7.0 têm o mesmo conteúdo. Este incremental substitui quatro arquivos em qualquer uma dessas instalações. O plugin WordPress e as regras Apache continuam na versão já instalada.

1. Confira o SHA-256 do ZIP contra o `release.json`. Extraia localmente e confirme os arquivos com `sha256sum --strict -c SHA256SUMS.txt`.
2. Faça backup de `public_html/index.html` e `public_html/.vite/manifest.json`. Preserve os assets anteriores.
3. Copie os dois arquivos de `public_html/assets/` para a pasta `assets/` da raiz do site. Depois substitua juntos o `index.html` e o `.vite/manifest.json` nos caminhos relativos indicados. Envie somente os arquivos sob `public_html/` do ZIP, sem criar uma raiz duplicada.
4. Verifique o rodapé e abra **Fale conosco** pelo cabeçalho. Confira o rodapé também com JavaScript desativado.

Para rollback, restaure juntos o HTML e o manifesto anteriores. Os assets anteriores permanecem disponíveis nos mesmos caminhos.
