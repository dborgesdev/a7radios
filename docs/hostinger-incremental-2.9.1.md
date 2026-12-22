# Atualização manual do frontend A7 Rádios 2.9.0 → 2.9.1

Este pacote adiciona o diagnóstico temporário de reprodução. Aplique-o sobre o frontend 2.9.0 com o plugin A7 Rádios 2.9.0 instalado. A atualização usa apenas os arquivos em `public_html/` no ZIP. Preserve o WordPress em `/app/`, banco, uploads e regras `.htaccess`.

## Aplicação

1. Confira o SHA-256 do ZIP com o valor em `release.json`. No PowerShell, use `Get-FileHash -Algorithm SHA256 <caminho-do-ZIP>`. Extraia localmente e confira os hashes em `SHA256SUMS.txt`.
2. No Gerenciador de Arquivos da Hostinger, mostre os arquivos ocultos. Salve cópias do `public_html/index.html` e do `public_html/.vite/manifest.json` vigentes fora da pasta pública. Mantenha no servidor os arquivos antigos em `public_html/assets/`.
3. Envie os arquivos do ZIP em `public_html/assets/` para a mesma pasta no servidor. Confirme HTTP 200 para os novos arquivos antes de trocar o HTML ou o manifesto.
4. Substitua primeiro `public_html/.vite/manifest.json` e depois `public_html/index.html`. Se houver cache do portal ou da CDN, limpe o HTML da Home, do catálogo e das páginas de rádio afetadas.
5. Em uma aba nova sem o parâmetro, abra uma rádio publicada e confirme que o painel de diagnóstico está ausente e que é possível iniciar e pausar a reprodução. Depois, abra a mesma rádio com `?diagnostico=1`. Reproduza, marque um travamento, navegue pelo portal, recarregue, exporte o JSON e encerre. Confira que o relatório informa a versão 2.9.1 e que o painel desaparece ao encerrar.

## Rollback para 2.9.0

1. Restaure as duas cópias feitas antes da troca, primeiro `public_html/.vite/manifest.json` e depois `public_html/index.html`. Preserve os assets antigos e novos para atender páginas ainda em cache.
2. Limpe o cache de HTML nas mesmas rotas. Confira que o portal voltou a carregar `assets/index-BitKKwlh.js` e `assets/index-aCTeB-JZ.css` e que uma rádio publicada toca normalmente.
3. Use **Encerrar diagnóstico** antes do rollback se a aba de teste ainda estiver aberta. Isso apaga os dados dessa aba depois da exportação. A reversão no servidor se limita aos dois arquivos de frontend.
