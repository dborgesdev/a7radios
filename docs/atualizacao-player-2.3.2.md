# Atualização do player 2.3.2

Na rota individual, a API pública confirma a rádio antes de o player global selecionar a transmissão. A entrada por link direto, navegação interna ou histórico usa a mesma lógica. O player preserva uma transmissão já em andamento da mesma rádio. Ao abrir outra rádio, ele encerra a anterior e tenta iniciar a nova. Se o navegador exigir interação, a nova estação fica selecionada com Play disponível. Páginas de rádio indisponíveis e as demais rotas do portal mantêm o player como estava.

## Fontes de metadados

| Emissora compatível | Formato HTTPS | Integração |
| --- | --- | --- |
| SVR Dedicado | `s04.svrdedicado.org:8090/stream` | SHOUTcast via WordPress |
| LiveMus | `live9.livemus.com.br:27374/stream` | SHOUTcast via WordPress |
| Painel AudioCast | `stm1.painelaudiocast.com.br:7138/stream` | SHOUTcast via WordPress |
| Zeno FM | `stream.zeno.fm/{mount}` | EventSource direto em `api.zeno.fm`, porta 443 |

As três respostas SHOUTcast de `/stats?json=1` forneceram HTTP 200 sem permitir a origem do portal via CORS. A resposta Zeno forneceu HTTP 200, `text/event-stream` e `Access-Control-Allow-Origin: *`. O navegador recebe o campo `streamTitle` em mensagens SSE, ignora heartbeats e aplica a política nativa de reconexão. A disponibilidade de faixas depende da estação.

O WordPress expõe `GET /app/wp-json/a7-radios/v1/radios/{id}/metadata`. Ele lê o snapshot publicado identificado pelo caminho e retorna `{title}` ou HTTP 204 quando não houver metadados. Registros indisponíveis retornam 404. As respostas são `no-store` para preservar a validação do estado publicado. O cache interno compartilhado dura 30 s por origem e inclui falhas. Um lock MySQL/MariaDB sem espera limita a uma consulta externa por origem, com 503 para concorrentes que ainda não tenham cache. O limite por IP é de 60 requisições por minuto em janela fixa. O adaptador usa somente os pares host e porta da tabela, caminho `/stream` e requisição derivada para `/stats?json=1`. cURL usa IPv4 público fixado após DNS, verifica TLS e bloqueia proxies e redirecionamentos, com 2 s para conectar, 3,5 s no total e limite de 8 KiB. A resolução DNS usa o resolvedor do servidor.

Os leitores começam após `playing`. A pausa, interrupção, troca e descarregamento do documento encerram as fontes associadas. A aba oculta suspende o tráfego de metadados enquanto o stream pode continuar. O polling respeita pelo menos 30 s por origem mesmo após pausar e retomar. Áudio sai diretamente do provedor. Se houver erro externo ou conteúdo vazio, o player pode usar a trilha nativa ou exibir a identidade da rádio.

A implementação consultou a referência do Geração Vinil FM para cache de 30 s e suspensão da consulta por visibilidade. [getStats.ts](https://github.com/dborgesdev/geracaovinilfm/blob/main/src/lib/getStats.ts) · [PlayerProvider.tsx](https://github.com/dborgesdev/geracaovinilfm/blob/main/src/components/player/PlayerProvider.tsx)

## Composição do release

- **Hotfix de autenticação 2.3.1.** `auth.php` e `public.php` foram recuperados diretamente do ZIP WordPress anterior. `src/api.ts` e `src/auth.tsx` vieram do fonte preservado no worktree comercial, selecionados pelo diff com a base. O bundle consolidado contém os mesmos marcadores de recuperação CSRF e Web Locks identificados no bundle 2.3.1. O PHP usa o código `a7r_invalid_csrf` exclusivamente para o token inválido antes da operação, e o frontend renova a sessão e repete o POST uma vez. Os testes e o procedimento histórico do hotfix foram recuperados separadamente das regras comerciais.
- **Player e distribuição 2.3.2.** Preserva a implementação do player e integra o plugin e o build frontend com o hotfix. O cabeçalho do plugin declara 2.3.2. O `package.json` conserva a versão independente 1.0.0. O comercial 2.4.0 permanece no worktree original.

Para os commits futuros, registre primeiro `src/api.ts`, `src/auth.tsx`, `auth.php`, `public.php`, o guia histórico de instalação e os trechos de autenticação de `scripts/test-local.mjs`. Registre no segundo commit os demais arquivos do player, o registro REST, o carregamento de `metadata.php`, a versão 2.3.2 e os trechos de metadados no teste de integração. A seleção da rádio por ID no teste de moderação permite executar a suíte em uma base local já populada.


## Empacotamento definitivo

Os ZIPs existentes diretamente em `release/` neste worktree, incluindo os candidatos 2.3.1 e 2.3.2 do player, são **artefatos de validação** do worktree de desenvolvimento. Aguarde a autorização de fechamento da versão antes de consolidar o código aprovado no GitHub e gerar o conjunto definitivo.

1. Confirme se o plugin, o HTML, o manifesto e os assets da instalação correspondem à base esperada. Preserve uma cópia para rollback.
2. Depois da consolidação autorizada no GitHub, use a `main` aprovada e limpa. Confira o cabeçalho do plugin e a disponibilidade de `v2.3.2`. A versão do `package.json` continua independente.
3. Use Node.js, pnpm e PHP CLI 8.2+ com a extensão Zip. Configure `A7_PHP` se o PHP tiver um caminho específico. Prepare o [WordPress local descartável](../README.md#wordpress-local-com-a-topologia-da-produção) com o plugin da mesma árvore em `.local/www/app/wp-content/plugins/a7-radios/`, a credencial de QA e a captura local de e-mail. Sirva os assets do build e configure o WordPress para ler seu manifesto. Defina `A7_TEST_ORIGIN` com a URL loopback do ambiente. Desative as variáveis de preview `VITE_*` na sessão.
4. Execute `pnpm release`. O comando consulta o GitHub no início e no fim, recusa versão já usada localmente ou reservada por tag, instala pelo lockfile, executa os checks e recompila o frontend. A saída fica em `release/definitivos/2.3.2/` com os três ZIPs e `release.json`, que registra versão, SHA, branch, data, árvore limpa e SHA-256. Falhas anteriores à conclusão não geram um conjunto definitivo.
5. Registre a tag `v2.3.2` no SHA do manifesto e preserve o conjunto verificado antes de publicar. Uma vez reservada a versão, reutilize o conjunto arquivado desse SHA para distribuir a mesma revisão. Alterações funcionais exigem nova versão.

Os builds de desenvolvimento, preview e QA seguem com `pnpm dev`, `pnpm preview` e `pnpm build`. O manifesto comprova a origem do empacotamento local. A homologação na hospedagem tem registro próprio.

### Ordem de publicação para uma instalação 2.3.1 ativa

1. Preserve cópias da pasta ativa do plugin e do frontend publicado, incluindo `index.html` e `.vite/manifest.json`. Conserve a configuração, os uploads e o banco em uso. Prepare rollback em conjunto.
2. Envie primeiro os arquivos com hash de `assets/` do ZIP do frontend. Mantenha os antigos durante a janela de troca. Compare recursos estáticos com os já publicados antes de substituir itens personalizados.
3. No WordPress em `/app/`, substitua o plugin pela distribuição `a7-radios-wordpress-2.3.2.zip`. Publique na mesma janela o `index.html` e o `.vite/manifest.json` correspondentes.
4. O ZIP do frontend conserva a pasta oculta `.vite/` e deixa as regras Apache existentes no lugar. A instalação 2.3.1 ativa usa as mesmas rotas e configuração. Se houver cache de HTML ou CDN, invalide as páginas do portal após a troca e mantenha o bypass de `/app/wp-admin/admin-ajax.php`.
5. Confira login em duas abas, logout, player, HTML sem JavaScript, sitemap e 404. Se precisar reverter, restaure juntos a pasta antiga do plugin e o HTML e manifesto antigos. Os assets com hash anteriores continuam disponíveis para essa reversão.

A conectividade SHOUTcast na HostGator permanece pendente nas portas 8090, 27374 e 7138, com erro cURL 7 já observado. O player usa a identidade da rádio se a consulta falhar, mantendo a transmissão direta. A validação da saída do PHP da conta fica para depois da tratativa com o suporte.

## Validação do 2.3.2

- TypeScript, ESLint, build Vite e sintaxe de todos os PHP passaram. O manifesto e o HTML apontam para os mesmos assets. Cada entrada dos três ZIPs foi comparada por SHA-256 com sua origem. A distribuição ficou sem arquivos ou rotas do comercial.
- A atualização local carregou primeiro os pacotes antigos e depois substituiu o plugin e o frontend sobre o mesmo WordPress, Apache e MariaDB. A comparação antes e depois preservou usuários, snapshots de rádios e as opções verificadas. O teste usou uma base local existente, sem recriá-la.
- O Edge confirmou inicialização em duas abas, senha incorreta sem repetição, CSRF antigo com um 403 seguido de uma nova consulta de sessão e de um POST bem-sucedido, logout e novo login.
- A suíte `scripts/test-local.mjs` passou com WordPress real. Cobriu redirecionamento de host alternativo, cookie inválido, erro de origem, cadastro com confirmação, recuperação e redefinição de senha, isolamento de titulares, moderação, HTML sem JS, sitemap e HTTP 404.
- No Edge em 1440 e 375 px passaram entrada direta, troca de emissora, retorno pelo histórico, continuidade ao navegar, pausa, fallback e suspensão de metadados. O bloqueio de autoplay foi simulado com `NotAllowedError`, e a largura mobile foi emulada. O polling foi verificado com relógio controlado e respostas de teste. O diagnóstico de conectividade real não foi repetido.


## Estado do fechamento 2.3.2

| Marco | Estado |
| --- | --- |
| Implementado | Código consolidado e comando de release no worktree do player. |
| Validado | Build normal, testes do gate e três ZIPs verificados em área temporária. A suíte de integração do 2.3.2 foi executada na rodada de consolidação e será exigida novamente por `pnpm release`. |
| Versionado | Pendente da autorização e da consolidação na main do GitHub. |
| Publicado | Pendente. Os ZIPs locais são de validação. |
| Homologado | Validação na hospedagem pendente. A liberação das portas SHOUTcast segue com o suporte da HostGator. |
