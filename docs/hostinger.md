# Homologação na Hostinger

## Atualização 2.7.0 — notificações de moderação

A atualização funcional está no plugin WordPress. Parta da instalação 2.6.0 e confira a versão instalada, o inventário do plugin e os checksums do pacote WordPress da nova versão. Faça backup do plugin e do banco atual. Em homologação, instale o plugin completo da 2.7.0 em `/app/wp-content/plugins/a7-radios/`. A instalação incremental usa o frontend e as regras Apache/LiteSpeed da 2.6.0. Confirme que as tabelas de rádios e de opções usam InnoDB.

Mantenha o GoSMTP/Brevo com o remetente autorizado. Use uma conta de teste com endereço acessível e confirme separadamente o aceite pelo WordPress, o evento no Brevo e a chegada à caixa de destino. Confira o Reply-To `a7radios@gmail.com` ao responder. Exercite aprovação e rejeição de cadastro e de revisão, com motivo para rejeitar. Confira a URL pública após as aprovações, o painel nas rejeições e a preservação da versão pública quando uma revisão for rejeitada. Confira a exclusão administrativa com e sem motivo e o pedido de remoção do proprietário. O arquivamento do pedido não envia e-mail.

Em homologação, simule uma falha de transporte. Confirme a decisão no catálogo ou no histórico e abra **A7 Rádios → Notificações**. Use **Tentar enviar notificação** depois de corrigir o transporte e confira que apenas um e-mail foi aceito. Para um envio de resultado indeterminado, consulte o registro do transporte antes de qualquer ação manual. Revalide o formulário público de contato e a recuperação de senha. A moderação não usa os limites do formulário de contato.

Para rollback, restaure o plugin completo da 2.6.0 e mantenha o banco corrente, as mídias, o frontend e a configuração SMTP. A versão anterior ignora os registros de envio pendentes da 2.7.0. Ao reaplicar a atualização, revise em **Notificações** apenas os registros que ficaram pendentes. Decisões tomadas na 2.6.0 não geram e-mail retroativo.

Para testar localmente, instale `scripts/local-mail-fixture.php` como mu-plugin no WordPress descartável com `WP_ENVIRONMENT_TYPE=local`. Use `A7_TEST_MODERATION_MAIL=1` na suíte `node scripts/test-local.mjs`. A captura grava destinatário, assunto, corpo e cabeçalhos em `mail/moderation.ndjson`, fora da raiz pública. Para forçar uma falha única no teste, inclua `[DEMO falha de moderação]` e um texto único no motivo da rejeição.

## Atualização 2.6.0 — contato e suporte por e-mail

O formulário aparece no cabeçalho, no rodapé, no cadastro e na edição de rádios e em `/painel/suporte/`. O frontend usa `POST /app/wp-json/a7-radios/v1/contact` somente no envio. O plugin encaminha a mensagem a `a7radios@gmail.com` via `wp_mail()` e GoSMTP/Brevo, com o remetente da configuração existente e o endereço validado do solicitante como Reply-To. Cadastro, edição e suporte usam os dados da sessão. O plugin valida o nonce, a capability e a titularidade da rádio associada.

O endpoint usa contadores atômicos de até 8 tentativas por IP e 3 por conta ou endereço de contato a cada hora. Os tetos compartilhados são 6 tentativas por hora e 20 por dia. As janelas são fixas, seguem UTC e contabilizam reservas mesmo quando o transporte falha. Em caso de HTTP 429, o formulário oferece o link de e-mail como alternativa. Chaves HMAC e contagens expiram e são limpas pelo WP-Cron. Um recibo temporário sem conteúdo evita o reenvio da mesma mensagem durante 10 minutos. O formulário tem honeypot e aceita JSON de até 24 KiB. Confira o bypass de cache para a rota REST e se GoSMTP, WordPress e a hospedagem estão configurados sem registro de conteúdo de e-mails ou corpos de requisição.

O plugin usa o `REMOTE_ADDR` que chega ao PHP. Se o valor for do proxy, visitantes podem compartilhar um contador de IP ou mudar de contador conforme a conexão passa por endereços distintos do proxy. A proteção por conta ou e-mail e os dois tetos compartilhados continuam ativos. Antes de publicar, confirme com a Hostinger ou em diagnóstico privado de leitura se duas redes controladas chegam com os endereços de visitante distintos esperados. Se houver restauração de IP na origem, confirme com a hospedagem como ela autentica o tráfego da zona e trata conexões diretas. Faça essa checagem na camada LiteSpeed/PHP. [Requisitos de confiança para cabeçalhos de IP no Cloudflare](https://developers.cloudflare.com/fundamentals/reference/http-headers/#trust-visitor-ip-headers)

### Instalação sobre a 2.5.1

1. Compare os PHP instalados do plugin com os arquivos correspondentes do ZIP WordPress definitivo da 2.5.1 usando SHA-256. Em um terminal autorizado, execute `find . -type f -name '*.php' -exec sha256sum {} + | sort` na pasta do plugin instalado e na pasta equivalente do ZIP extraído. Compare toda a saída para identificar diferenças, arquivos extras ou ausentes. Investigue qualquer divergência antes de substituir o plugin.
2. Na janela de atualização, faça backup do plugin, `index.html`, `.vite/manifest.json` e `.htaccess` da raiz. Use os ZIPs WordPress e frontend do pacote Hostinger 2.6.0 e confira os hashes dos três ZIPs no `release.json`.
3. Envie os novos assets com hash, preservando os antigos. Substitua o plugin pelo ZIP 2.6.0. Inclua `/painel/suporte/` na regra de rotas conhecidas do `.htaccess` da raiz, conforme `htaccess-raiz.txt`, e publique juntos `index.html` e `.vite/manifest.json`. Preserve `/app/.htaccess`, a configuração SMTP, o banco e as mídias. A atualização usa a tabela de limites existente.
4. Em homologação, verifique acesso direto e atualização da aba Suporte, incluindo `no-store` e `noindex`. Faça um envio controlado e registre separadamente o retorno de `wp_mail()`, o aceite do GoSMTP/Brevo, o recebimento no Gmail e o endereço que o Gmail usa ao responder.

### Rollback para a 2.5.1

Restaure como conjunto o plugin completo da 2.5.1, seu `index.html`, seu `.vite/manifest.json` e a regra de rotas anterior. Preserve os ajustes da hospedagem no `.htaccess`. Se o plugin for reposto por sobreposição manual, retire também o `contact.php` introduzido na 2.6.0. Mantenha os assets com hash, o banco corrente, as mídias e a configuração SMTP. Confira a home, uma rádio pública e o acesso ao painel. Se a política atualizada já tiver sido publicada, trate sua revisão separadamente no histórico de **Documentos aprovados**.

### Política de privacidade

A versão 1.1 aprovada acompanha ambos os pacotes Hostinger da 2.6.0 em `POLITICA-DE-PRIVACIDADE.md`. Na instalação manual, confira a base oficial `20261123-183545-7be5fd31` e publique o Markdown pelo painel **Documentos aprovados**, com histórico versionado. A redação aprovada acrescenta este parágrafo no fim da seção **4. Finalidades do tratamento**.

> Quando você usa o formulário de contato e suporte, tratamos nome, e-mail, assunto, mensagem e, quando informada, a rádio relacionada para responder à sua solicitação. Os dados são encaminhados pelo serviço de envio de e-mails Brevo à caixa de atendimento da A7 Rádios. As mensagens ficam nessa caixa de e-mail e o formulário não mantém uma cópia no banco de dados do portal.

## Atualização incremental 2.5.1

O ZIP incremental traz as instruções de instalação e rollback em `ATUALIZACAO.md`. Confira o pacote no `release.json` distribuído junto dele. O `pnpm release` compara a atualização com os ZIPs definitivos da 2.5.0. Em worktree isolado, a variável `A7_RELEASE_BASE_DIR` pode apontar para a pasta que contém esses ZIPs.

A versão 2.5.0 foi publicada na Hostinger. Nessa instalação, o WP-CLI apontou `DOCUMENT_ROOT` para `public_html/app`. A migração foi concluída com um ajuste temporário dessa variável e gerou cerca de 11 MB em WebP nas seis dimensões. A versão 2.5.1 compartilha a resolução da raiz entre o frontend e os dois armazenamentos de mídia. `A7R_FRONTEND_DIR` tem prioridade. Na ausência da constante, um document root igual ao diretório do WordPress ou vazio usa o diretório pai de `/app`. As verificações de vínculo com `wp-content`, regras Apache e proteção contra links simbólicos continuam obrigatórias.

1. Faça backup do banco, da configuração, dos dois diretórios de mídia, do plugin, das regras Apache e dos arquivos do frontend. Preserve `A7R_FRONTEND_DIR` com o caminho absoluto da raiz do site que contém `app/`, `A7R_STATIC_MEDIA` e eventuais exceções SHOUTcast.
2. Após autorização de publicação, envie primeiro os assets com hash da 2.5.1. Atualize o plugin e depois publique o `index.html` e o manifesto Vite da mesma versão. Preserve os assets antigos para rollback. As regras de mídia da 2.5.0 continuam válidas.
3. Execute `wp --path="/caminho/real/public_html/app" a7-radios migrate-images` normalmente. A verificação reaproveita os WebP já completos e gera somente as variantes ausentes. Confirme um logo existente, a aprovação e substituição de um logo novo e a revogação da versão anterior. Confira também o acesso às revisões protegidas.
4. Em uma página da rádio, inicie a reprodução e confira o endpoint de metadados no navegador. Valide ao menos uma rádio do `s02` que antes não tinha origem, a porta 7038 do `s04`, um stream Zeno e uma rádio sem estatísticas. Registre o resultado do PHP web separadamente do teste do terminal. O áudio deve seguir disponível quando não houver faixa.
5. Em rollback para 2.5.0, restaure o plugin, o index e o manifesto correspondentes e mantenha os backups, o banco e os diretórios de mídia. Os formatos e URLs dos logos são compatíveis entre as duas versões. Se precisar reconverter uma imagem ausente com a 2.5.0, o WP-CLI ainda poderá exigir o ajuste temporário de `DOCUMENT_ROOT`.

## Diagnóstico dos HTTP 500

Na revisão anterior, o catálogo e o SEO entregavam URLs REST para os logos. O wp-admin gerava uma URL com nonce em `admin-post.php` por miniatura, mesmo para logos já aprovados. O painel do proprietário buscava cada imagem em paralelo após renderizar a lista. Cada logo podia iniciar PHP, carregar WordPress e consultar novamente a rádio. O HTML administrativo já usava `loading="lazy"`. Esse padrão explica o aumento de trabalho sob concorrência, mas identificar o erro que causou os HTTP 500 requer os registros da conta afetada.

No recorte de cerca de 45 minutos fornecido pela operação, 383 de 2.610 requisições retornaram HTTP 500. Imagens responderam por 374 desses erros. Na rota pública foram 270 em 961 (28,1%), e no wp-admin, 104 em 316 (32,9%). Os endpoints de imagem também registraram 119 respostas 404. As medianas foram 3,6 ms para assets estáticos, 228,6 ms para imagens públicas e 268,2 ms para administrativas. Os PNG públicos bem-sucedidos pesaram 232 KB em média, com máximo de 561 KB.

A Hostinger informou que não detectou faults ou saturação no período. Os picos foram CPU de 13%, RAM de 59/3.072 MB, 2/60 PHP workers, 7/120 processos simultâneos, I/O de 4.663/20.480 KB/s e 1/512 IOPS. O servidor informado usa PHP 8.3.37 com GD, Imagick, cURL e extensões MySQL. A hospedagem ativou o log PHP para investigar a falha interna.

Em 04/12/2026, às 16:31:14 UTC (13:31:14 em São Paulo), um teste independente na Hostinger usou um script PHP isolado com `mysqli`, sem inicializar o WordPress. Os lotes de 1, 10 e 20 requisições não tiveram falhas. No lote de 30 requisições concorrentes, 10 conexões falharam com **MySQL 2002 — Operation not permitted**, em **0,05 a 0,22 ms**. O teste reproduz uma falha de conexão fora do WordPress. A causa específica na infraestrutura e a correspondência com os HTTP 500 originais continuam sob investigação da Hostinger.

Em 04/12/2026, uma consulta independente encontrou quatro logos REST com status 200, 715.476 bytes no total e 191–332 ms por requisição sequencial. O JavaScript e o CSS públicos coincidiram por SHA-256 com o build local da `main` em `0f543e750a01c6a642a4072ac83921153ce29025`, também verificada no GitHub. A revisão do plugin instalado e a configuração interna da conta permanecem sem confirmação.

Em homologação, guarde o HAR de uma abertura direta e de um recarregamento forçado de `/radios/` e da lista do wp-admin, com cache frio e janela de horário registrada. Correlacione as URLs com o access log, o log PHP/LiteSpeed e o estado do banco. Se houver falha REST, compare uma mídia aprovada acessada isoladamente com a mesma mídia durante a carga. Registre status, tempo, ocorrência de fila/limite de processos, mensagens de memória e erros SQL. Para deadlock, peça horário, SQL e transações participantes antes de atribuir causalidade aos transients. A correção de `$file` indefinida está no tema deste repositório. Na conta, mantenha uma única definição de `WP_DEBUG` e logue erros sem exibi-los publicamente.

Separe os 404 por rota, ID de rádio e asset solicitado. A REST pública devolve 404 para ID ausente, rádio fora de publicação, asset divergente da versão atual ou arquivo que o PHP não consegue localizar e ler mesmo quando o registro é válido. No wp-admin, compare com os assets da revisão atual e da versão publicada. Uma URL antiga após substituição, rejeição ou remoção pode retornar 404 por revogação. Se o ID e o asset forem atuais, compare o caminho real, conteúdo, proprietário, permissões e as regras de proteção. Os totais disponíveis não identificam quais dessas condições ocorreram. Correlacione os 500 com mensagens contemporâneas do PHP/LiteSpeed para distinguir, por exemplo, falha de banco, fatal PHP, limite de workers ou erro de configuração.

A entrega protegida foi ajustada para abrir a imagem primeiro e usar o mesmo descritor para medir e enviar os bytes. A implementação anterior consultava tamanho e lia o arquivo em operações independentes, o que permitia inconsistência se o arquivo desaparecesse entre as duas. Falhas explícitas de consulta ao banco, de configuração da pasta protegida ou de abertura de um arquivo ainda presente agora retornam 503 e registram a etapa no log PHP. A ausência de arquivo ou de autorização pública continua tratada como 404, conforme a rota. A lista administrativa também deixou de passar o retorno nulo de `paginate_links()` à sanitização quando havia só uma página, que gerava aviso PHP local. Essas observações ainda precisam ser correlacionadas com os logs para atribuir os HTTP 500 anteriores. Os locks da atualização protegem somente a publicação, revogação e reconciliação de uma rádio. A entrega estática não passa por locks, PHP ou banco.

## Instalação e migração

### Atualização 2.5.0 de uma instalação existente

Use `a7-radios-hostinger-2.5.0.zip` e o `release.json` distribuído junto dele. Compare o SHA-256 do ZIP com o manifesto. Extraia localmente `a7-radios-wordpress-2.5.0.zip`, `a7-radios-frontend-2.5.0.zip` e `htaccess-raiz.txt`. Confirme os hashes dos dois ZIPs internos antes de enviar.

1. Abra a janela de manutenção e suspenda ações de moderação durante a troca. Faça backup do banco, da pasta privada de imagens, de `wp-config.php`, do plugin instalado, dos arquivos do frontend e dos dois arquivos `.htaccess`. Guarde também a versão anterior do plugin e os assets com hash.
2. Envie primeiro os assets do ZIP do frontend para o document root. Preserve os assets antigos até concluir a homologação. Atualize o plugin **A7 Rádios On-Line** no WordPress em `/app/wp-admin/`, substituindo a versão existente pelo ZIP do WordPress. Preserve as tabelas, opções, categorias e contas dos usuários. Se o tema filho ativo ainda usa `!$file` no callback `smart_local_redirecionar_para_frontend`, substitua apenas a condição por `!is_admin() && !wp_doing_ajax() && !(defined('REST_REQUEST') && REST_REQUEST)`. Preserve as demais customizações do tema. O ZIP do plugin atualiza apenas o plugin.
3. Mescle `htaccess-raiz.txt` no `.htaccess` do document root e mantenha `/app/.htaccess`. Preserve regras próprias de HTTPS e do provedor e confira a ordem das regras de mídia indicada abaixo. Publique `index.html` e `.vite/manifest.json` da mesma versão. Confira o prefixo `/app/`, o manifesto e uma rota individual antes de ativar a nova entrega.
4. Adicione `define('A7R_STATIC_MEDIA', true);` ao `wp-config.php`, antes de carregar `wp-settings.php`. Execute por SSH `wp --path="/caminho/real/do/document-root/app" a7-radios migrate-images`. Resolva os erros do comando e repita até a reconciliação concluir com sucesso. Confirme a quantidade e uma amostra de logos aprovados, incluindo a imagem de uma rádio com revisão pendente.
5. Execute o roteiro de aceite abaixo e guarde HAR, cabeçalhos, horário e resultados por porta. Reabra a moderação após a aprovação dos testes de instalação. Se houver regressão bloqueante, aplique a seção de rollback.

### Requisitos e verificações da migração

1. Faça backup coordenado do banco, de `app/wp-content/a7-radios-media/`, do tema, do plugin, do frontend e dos dois `.htaccess`. Preserve o WordPress e seus URLs em `/app/`.
2. Atualize PHP, WordPress e o frontend de homologação conforme os requisitos do projeto. Mescle as regras de `public/.htaccess` na raiz, mantendo a regra privada como primeira `RewriteRule`, seguida pelas duas regras de mídia pública. Preserve `/app/.htaccess`. Confirme `mod_rewrite`, leitura do manifesto Vite e suporte às diretivas de cabeçalho e MIME no LiteSpeed. Verifique no PHP web e no CLI se o GD oferece WebP e `IMG_WEBP_LOSSLESS`. Na ausência desse suporte, a publicação usa PNG estático. [Compatibilidade do LiteSpeed na Hostinger](https://www.hostinger.com/support/which-file-transfer-and-server-access-options-are-supported-at-hostinger/)
3. Deixe a raiz e o armazenamento privado no mesmo filesystem. O PHP deve poder criar e escrever em `a7-radio-images/` na raiz, que deve estar vazia na primeira migração, sem links simbólicos ou `.htaccess` próprio. Nunca importe a pasta privada inteira para a raiz pública.
4. Em uma janela de homologação, adicione `define('A7R_STATIC_MEDIA', true);` ao `wp-config.php`. Execute `wp --path=/caminho/da/raiz/app a7-radios migrate-images`. Após corrigir qualquer erro de acesso, espaço ou imagem ausente indicado no log, execute o mesmo comando novamente. A varredura gera variantes públicas apenas de snapshots aprovados e miniaturas protegidas para revisões em exibição. O evento horário reconcilia lotes de 100, retomando pelo ID registrado. Garanta o funcionamento do WP-Cron ou do cron equivalente da conta.
5. Compare os contratos REST, o HTML inicial sem JavaScript, OG, sitemap, `/app/wp-admin/`, rotas privadas e 404 real. Teste o acesso público a uma imagem aprovada e o bloqueio dos arquivos privados e de nomes não permitidos na pasta pública. Verifique que o servidor web entrega as variantes com `Content-Type: image/webp`, `nosniff` e revalidação HTTP. O fallback PNG estático deve responder `image/png`. Ausências na migração usam temporariamente a marca do portal. Teste a revogação das variantes antigas após troca, arquivamento e exclusão.

A URL estática identifica a rádio, o asset aprovado e a dimensão. O GD gera WebP sem perdas com canal alpha durante publicação ou migração. A fonte continua sendo o PNG privado de 512 × 512. A administração e o player compacto usam 64 e 128 px. As listas de proprietários e a revisão administrativa usam até 256 px. Os cards oferecem 128, 192, 256, 384 e 512 px e usam `sizes="auto"` quando carregados sob demanda. O player principal oferece 192, 256, 384 e 512 px, com tamanhos adequados ao layout em cada largura. OG usa 512 px. As miniaturas do wp-admin mantêm lazy loading nativo. Os uploads novos e a migração também geram uma miniatura de 128 px para as revisões que precisam de acesso privado. No painel do proprietário, a busca privada aguarda a aproximação da área visível e continua exigindo sessão, nonce e titularidade. Logo privado e revisão administrativa mantêm `no-store`.

### Medição local dos arquivos

Na amostra de quatro logos públicos, o codificador do plugin gerou as seguintes somas de bytes. A comparação de pixels a 512 px manteve as cores visíveis e o canal alpha nos quatro arquivos, incluindo uma imagem com 140.941 pixels parcial ou totalmente transparentes. Os resultados medem tamanho de arquivo, sem incluir latência, headers ou compressão de transporte.

| Formato e dimensão | Bytes na amostra | Redução em relação ao PNG original |
| --- | ---: | ---: |
| PNG 512 px | 715.476 | — |
| WebP 64 px | 16.676 | 97,7% |
| WebP 128 px | 51.796 | 92,8% |
| WebP 192 px | 100.648 | 85,9% |
| WebP 256 px | 161.464 | 77,4% |
| WebP 384 px | 323.386 | 54,8% |
| WebP 512 px | 522.374 | 27,0% |

A troca e a exclusão usam o mesmo lock por rádio que a migração. Antes de confirmar uma alteração que revogue um logo, o plugin retira o arquivo público anterior. Só copia o logo novo depois de ler a versão aprovada no banco. A cópia é publicada por renomeação a partir de um temporário protegido. Uma interrupção nesse intervalo pode deixar o logo indisponível até a reconciliação. A cópia privada permanece como fonte. A rota REST pública antiga, quando ainda corresponde à versão aprovada, redireciona para a URL estática ou para a marca temporária.

## Cache e medição

Mantenha `public, no-cache, must-revalidate` nos logos estáticos. Assim o mesmo endereço pode devolver 304 com ETag/Last-Modified e precisa ser conferido no servidor após revogação. Conteúdo já salvo pelo visitante continua fora do controle do portal. Se houver cache LiteSpeed/CDN administrado na conta, exclua `/a7-radio-images/` de políticas que ignorem a revalidação, sirvam respostas antigas ou guardem erros. Exclua também páginas dinâmicas, REST e áreas autenticadas de regras genéricas de cache compartilhado.

O versionamento evita que uma substituição reutilize a URL anterior, mas um `max-age` longo com `immutable` permitiria que o navegador continuasse exibindo a URL revogada até expirar. Purgar o CDN alcança as cópias da borda. As cópias frescas nos navegadores continuam válidas até o vencimento. A revalidação obrigatória mantém a economia do 304 sem abrir essa janela de revogação. As diretivas de cache de longa duração permanecem restritas aos arquivos do build com hash. Mídia privada e respostas de erro de mídia pública usam `no-store`.

A consulta do catálogo reaproveita o total quando a primeira página está incompleta. As categorias já são compartilhadas pelo layout React enquanto ele permanece montado. Catálogo, categorias e descoberta continuam lendo os dados atuais. Um cache persistente desses resultados exigiria invalidação coordenada com aprovação, remoção, alterações de categoria e visitas. A consulta aleatória da descoberta continua a mesma até haver evidência de custo relevante. Registre as consultas SQL lentas e compare a mesma paginação, busca e volume nas duas versões.

Capture quantidade de chamadas ao PHP, tempo da navegação, bytes, status e cache frio/quente nos três contextos. Uma listagem com 24 logos aprovados visíveis pode evitar até 24 inicializações do WordPress por carga. O número efetivo depende do navegador, do viewport e da visibilidade das miniaturas. Compare bytes no cache frio por tamanho efetivamente selecionado e, no cache quente, conte respostas 304 e bytes transferidos. Compare ainda a incidência dos 404 esperados por revogação com 404 para URLs atuais.

## Metadados

Na 2.5.1, o backend infere o endpoint público `/stats?json=1` de URLs HTTPS de rádios aprovadas nos formatos `/stream`, `/stream/<SID>`, `/;`, `/;stream.mp3` e raiz com porta explícita não padrão. Um `?sid=<número>` válido é aceito. Caminhos diferentes podem ser cobertos por uma exceção exata em `A7R_SHOUTCAST_ORIGINS`. O cache e o lock identificam a origem e o SID juntos. Há cache de 30 segundos para faixa presente, 120 segundos para indisponibilidade transitória e 15 minutos para respostas incompatíveis. O player respeita o prazo de uma resposta vazia e suspende consultas fora da reprodução ou com a aba oculta.

A requisição do navegador envia somente o ID da rádio. O PHP usa o snapshot aprovado, limita o destino ao endpoint de estatísticas derivado, bloqueia portas administrativas comuns e exige IPv4 público na resolução DNS. A conexão usa os endereços verificados, com TLS, sem proxy ou redirecionamento, e corpo de até 8 KiB. O player continua usando Zeno diretamente. O fluxo SHOUTcast permanece no backend para as origens verificadas sem CORS.

Na leitura do catálogo publicado, os streams `s02.svrdedicado.org` nas portas 7102, 7522, 7526 e 7866 retornaram `metadataOrigin` vazio. A consulta externa a `/stats?json=1` retornou 200 e `songtitle` nas quatro portas, todas sem cabeçalho CORS. A Hostinger também confirmou 200 e `songtitle` no terminal e no PHP CLI para `s04.svrdedicado.org:7038`. A saída pelo PHP web da Hostinger permanece pendente de verificação.

Em teste local da 2.5.1, o próprio cliente PHP obteve títulos nas quatro portas do `s02` e manteve TLS ativo. O Edge confirmou que a consulta direta ao `s02:7866` não estava acessível à origem do portal. No preview descartável, o áudio de teste continuou após uma resposta 204 de metadados, sem consulta antes de `playing`.

Na validação da 2.5.0, as portas 7038, 8090, 7138 e 27374 também responderam 200 sem cabeçalho CORS para o portal. A Hostinger documenta portas de saída abertas, salvo 0 e 25. [Conectividade na Hostinger](https://www.hostinger.com/support/which-web-standards-and-connectivity-features-are-supported-at-hostinger/)

Para uma exceção, o operador pode informar um par de URL exata do stream e origem HTTPS dos dados no array `A7R_SHOUTCAST_ORIGINS` no `wp-config.php`, inclusive com porta diferente. Verifique o endpoint de estatísticas e a autorização do provedor antes de cadastrar o par. [Documentação do SHOUTcast sobre estatísticas e SID](https://sc-mirror.shoutca.st/docs/DNAS_Server_JSON_Responses.html)

O cURL do PHP local com OpenSSL recebeu erro 60 nas quatro portas sem as autoridades certificadoras da máquina. Com o conjunto de confiança do Windows fornecido ao PHP local, as quatro consultas responderam 200 com faixa e verificação TLS ativa. Na Hostinger, compare o conjunto de confiança do PHP web e do CLI se ocorrer o mesmo erro. O teste local de CA não altera o ambiente remoto.

## Roteiro de aceite na Hostinger

1. Aplique a atualização em homologação, confirme o bloqueio da pasta privada e execute a migração da seção de instalação. Repita o comando e confirme que as URLs aprovadas permanecem iguais. A migração também acrescenta as variantes de 192 e 384 px aos logos já convertidos.
2. Abra o catálogo, uma rádio, o wp-admin e o painel do proprietário. No navegador, confirme que logos aprovados vão para `/a7-radio-images/` e que imagens em revisão voltam do endpoint autenticado com `no-store`. Acesso direto à pasta privada deve retornar 403. Confira `currentSrc`, largura renderizada e DPR em pelo menos um desktop e um celular.
3. Registre o cabeçalho `ETag` de um WebP. Repita o GET com `If-None-Match` na origem e pelo domínio público. Espere 304 enquanto a versão estiver publicada. Substitua ou arquive um logo de homologação e repita com o mesmo ETag. Espere 404, com `no-store`, tanto na origem quanto no CDN.
4. Na Hostinger, reproduza uma rádio aprovada para cada porta e inspecione a resposta de `/app/wp-json/a7-radios/v1/radios/{id}/metadata` com a aba visível. Confira o cabeçalho `X-A7-Metadata-Source` para `s04.svrdedicado.org:7038`, `s04.svrdedicado.org:8090`, `stm1.painelaudiocast.com.br:7138` e `live9.livemus.com.br:27374`. Registre HTTP 200 com faixa quando disponível, 204 sem faixa, ou erro com horário e contexto PHP. Confirme que o áudio continua se os metadados falharem.
5. Registre ambiente, data, revisão e evidências. Correlacione falhas novas com os logs PHP/LiteSpeed e a investigação de conectividade MySQL.

## Evidências dos testes locais

A suíte integrada em WordPress, Apache e MariaDB passou em sessão, titularidade, permissões de mídia, moderação e revogação de arquivos, HTML inicial sem JS, sitemap e status 200/301/404. Exercitou 24 GETs concorrentes em variantes aprovadas e a revalidação 304. Uma checagem separada confirmou a migração de uma rádio preexistente e a repetição com os mesmos arquivos. Após desligar o MariaDB descartável, o Apache continuou servindo uma variante com HTTP 200 e 15.642 bytes.

Num ensaio local com um logo DEMO e 24 GETs concorrentes sem cache de cliente, os dois caminhos retornaram 24 respostas 200. O PNG via REST legada teve mediana de 3.273,1 ms e 31.997 bytes por resposta. O WebP estático de 256 px teve mediana de 14,7 ms e 9.922 bytes. O ensaio mede o tempo completo da requisição no Apache local para o mesmo logo, sem estimar tempos do LiteSpeed ou da página completa. A API do catálogo também devolveu itens distintos e o mesmo total em duas páginas de um item.

A Fábrica QA auditou início, catálogo e página de rádio em 375, 768, 1024 e 1440 px no Edge. As quatro falhas originais vinham dos nomes acessíveis dos links dos cards e da distinção entre as regiões de busca. Após corrigir a marcação, a auditoria completa registrou 123 aprovações e zero falhas. A sessão local confirmou a miniatura administrativa aprovada por WebP estático e a pendente por WebP autenticado. Na recarga observada, a miniatura estática foi revalidada com 304 e a privada retornou 200. O painel de proprietários carregou as duas modalidades de imagem em 375 e 1440 px.

No Edge, um card de 137 px em DPR 1 baixou a variante de 192 px. Um card de 165 px baixou 384 px em DPR 2 e 512 px em DPR 3. Um card de 191 px no desktop em DPR 1 baixou 192 px. A verificação usou a largura renderizada e `currentSrc` para identificar o arquivo efetivamente escolhido. Na revisão final de acessibilidade e layout, a Fábrica QA registrou 18 aprovações, zero falhas e seis alertas da amostra de navegação por teclado.

No fechamento da versão, as cinco primeiras paradas de Tab foram verificadas após a montagem do React na Home, no catálogo e na página individual, em 375 e 1440 px. As seis amostras tiveram foco visível. Nos campos de busca da Home e do catálogo, o indicador aparece no contêiner via `:focus-within`, o que explica a ausência de contorno no próprio campo na amostra automatizada.

## Rollback

Suspenda alterações administrativas durante a troca. Mova `a7-radio-images/` para fora da raiz pública antes de desabilitar `A7R_STATIC_MEDIA` ou restaurar o plugin antigo, para que arquivos revogados posteriormente não permaneçam acessíveis. Preserve o bloqueio de `app/wp-content/a7-radios-media/` e o snapshot atual do banco. Restaure plugin, frontend e regras compatíveis juntos. Caso volte à entrega estática, inicie com a pasta pública vazia e reconcilie a partir do banco vigente. Verifique URLs antigas, cache, SEO, sessão e moderação antes de reabrir.
