# A7 Rádios On-Line — Especificação de implementação V1

**Data:** 19/11/2026 · **Status:** briefing consolidado e pronto para implementação local; não publicado · **Classificação:** plataforma complexa (autenticação, múltiplos usuários, moderação).

## 1. Fontes de verdade, fatos e restrições

**Confirmado pelo cliente:** Marca **A7 Rádios On-Line**, slogan **“Do Brasil para o mundo”**. Portal de descoberta/reprodução de rádios; usuários proprietários cadastram emissoras e solicitam alterações; administrador aprova/rejeita via painel WordPress nativo aprimorado. Repositório `https://github.com/dborgesdev/a7radios`; hospedagem HostGator compartilhada; domínio `https://a7radios.com.br/`; WordPress já instalado em `https://a7radios.com.br/app/`. Frontend público e painel dos proprietários no domínio principal; painel administrativo em `/app/wp-admin/`. Identidade fornecida: logo A7 em vermelho, preto e branco, referência local `assets/a7-radios-logo-reference.png` (imagem recebida; arquivo-fonte vetorial/transparente não fornecido). Visual **claro, minimalista cinematográfico, vibrante, com profundidade e movimento**, nunca dark mode. Site `https://cluberadios.com.br/` e capturas fornecidas são referências **funcionais**, não de identidade visual.

**Confirmado:** em V1, não há planos pagos, publicidade comercial, assinaturas, pagamentos, apps desenvolvidos pela plataforma nem streaming próprio. O campo **download do app da rádio** é URL externa opcional fornecida pelo proprietário. Imagens das rádios em **proporção 1:1, referência de saída 512×512**, não 800×450. **Não existe campo de API de metadados.** O usuário informa apenas URL de streaming; metadados/capa só quando extraíveis de forma compatível, lícita e econômica do streaming ou de informações que ele disponibiliza. Nunca inventar música/capa.

**Decisões técnicas recomendadas para implementação (não são fatos do servidor):** React + TypeScript + Vite + Tailwind + pnpm; frontend estático gerado no `dist/` e hospedado no document root via Apache; plugin WordPress próprio versionado em `wordpress/plugins/a7-radios/`; WordPress como único backend, banco e autenticação; páginas públicas de rádios geradas em HTML no servidor (PHP do WordPress sob a mesma origem, reaproveitando componentes/design/artefatos de build React), ou **pré-renderização real na publicação** com invalidação/regeneração garantida. A opção preferida em hospedagem compartilhada e com catálogo mutável é o WordPress entregar **HTML inicial indexável das rotas de rádio, via rewrite interno da raiz para `/app/index.php` com handler do plugin**, hidratando/compondo a experiência React sem duplicar layout arbitrariamente. Validar compatibilidade Apache/WordPress real antes de fechar a solução. Não instalar SSR/Node permanente em hospedagem compartilhada. WordPress `home`/`siteurl` em `/app/` quando aplicável, sem alterar a instalação existente às cegas.

**Pendências externas:** identidade original em arquivo separado/transparente; inventário real de plugins/versões PHP e WP, disponibilidade de mod_rewrite/mod_headers e document root; credenciais/acesso HostGator/WordPress para deploy (não pedir nem versionar senhas); política jurídica e privacidade finais; URL de aplicativo e dados reais de cada rádio (cadastrados pelos usuários); confirmar mecanismo de e-mail transacional em homologação; confirmar autorização para ativar indexação pública. Nenhuma pendência impede implementar V1 local completa com dados sintéticos de teste isolados do público.

## 2. Objetivos e públicos

Visitante: buscar rádios pelo nome e categoria, descobrir novidades e sugestões, favoritar sem conta e reproduzir streams. Proprietário/responsável: criar conta, recuperar acesso, cadastrar e editar somente suas próprias rádios, acompanhar estados. Administrador: gerir usuários/categorias e aprovar novos cadastros e revisões de dados preservando a versão publicada. A proposta de valor factual é descoberta e escuta de rádios online de múltiplos estilos. Não alegar número de rádios, visitantes, audiência ou abrangência real sem dados.

## 3. Mapa de rotas

| URL pública | Função | Indexação |
| --- | --- | --- |
| `/` | Home: catálogo resumido, últimas 10 aprovadas, sugeridas aleatórias e descoberta | index, follow se conteúdo real |
| `/radios/` | Catálogo paginado com busca e filtros por categoria | index para base canônica; filtros/buscas sem páginas vazias indexáveis |
| `/radio/{slug}/` | Rádio individual aprovada com player, descrição, website, app, relacionadas | **index, follow com HTML e status reais** |
| `/login/` | Login personalizado | noindex |
| `/cadastro/` | Criação de conta | noindex |
| `/recuperar-senha/` | Recuperação de senha | noindex |
| `/painel/` | Dashboard proprietário | private + noindex + no-store |
| `/painel/radios/` | Minhas rádios | private + noindex + no-store |
| `/painel/radios/nova/` | Novo cadastro | private + noindex + no-store |
| `/painel/radios/{id}/editar/` | Proposta de edição | private + noindex + no-store |
| `/termos/`, `/privacidade/` | Páginas institucionais/jurídicas, aguardando redação validada | não publicar textos inventados |
| `/app/`, `/app/wp-admin/`, `/app/wp-json/`, `/app/wp-content/` | WordPress existente: admin/API/uploads | **nunca interceptar pelo fallback React** |

Usar slugs únicos, estáveis e reservados para rádio. Mudanças de nome não devem alterar URL automaticamente; se administrador editar o slug, gerar 301 estável. Rádio não aprovada, removida ou inexistente retorna status HTTP adequado (404/410); nunca enviar 200 com shell React genérico. SEO paginado somente se houver conteúdo real.

## 4. Home, catálogo, rádio e copy

### Navegação
Logo A7 Rádios; menu: **Início**, **Rádios**, **Categorias** (navegação/âncoras funcional conforme layout); busca “Buscar rádio ou categoria”; link **Favoritos**; **Entrar** ou menu do proprietário autenticado. Navegação móvel compacta. Header fixo com contraste adequado e sem sobreposição.

### Home

**Tutoriais e FAQ (2.8.0).** O FAQ encerra a Home. O texto em `wordpress/plugins/a7-radios/home-faq.json` alimenta o HTML inicial do WordPress e o accordion React. Distribua esse arquivo junto ao `public.php` correspondente.

Os IDs, hashes e títulos ficam em `src/tutorials.ts`. Para substituir um vídeo, atualize o ID e o hash da versão correspondente e valide a reprodução e a permissão de incorporação no domínio. O modal compartilhado em `src/components/TutorialDialog.tsx` usa a mesma proporção para ambos os tutoriais. A partir de 64 rem, usa 16:9 (56,25%). Abaixo desse breakpoint, usa 6:13 (216,67%). O iframe e o SDK só são solicitados ao abrir um tutorial. Ao cruzar o breakpoint, o player tenta restaurar a posição percentual no outro vídeo e aguarda uma nova ação de reprodução.

O tutorial de conta aparece no login, no cadastro, no Fale conosco para visitantes e no FAQ. O de rádio aparece no Fale conosco, na ação de cadastro do painel que também reúne a listagem, no formulário de nova rádio, na Central de suporte e no FAQ.

O parágrafo aprovado para a seção 7 da Política de Privacidade está no [guia incremental da versão 2.8.0](hostinger-incremental-2.8.0.md). Aplique-o sobre a versão vigente no WordPress.

Hero com marca e slogan **“Do Brasil para o mundo”**, apoio factual **“Encontre rádios online e ouça suas emissoras favoritas em um só lugar.”** e CTA **“Explorar rádios”**. Seções **“Adicionadas recentemente”** (até 10 últimas aprovadas), **“Sugestões para você”** (aprovadas embaralhadas sem alegar personalização), **“Explore por categoria”**. Seções são condicionadas a dados reais: estado vazio contextual útil; não criar rádios, audiência ou testemunhos falsos para simular catálogo vivo. Catálogo com cards de imagem quadrada, nome, categoria, localização se disponível e ação **“Ouvir rádio”**. Favoritos armazenados no navegador (localStorage, salvo consentimento necessário), sem exigir cookies de rastreamento; não transmitir a terceiros. Notificar que favoritos são locais e podem se perder com limpeza do navegador.

### Página individual
H1 = nome cadastrado da rádio, player principal e ação Play/Pause, volume, status real; imagem quadrada da rádio ou capa atual quando realmente disponível, nome/artista somente quando detectáveis. Informação **“Sobre a rádio”** com descrição informada e aprovada; categoria e país/estado verificados; links **“Visitar site da rádio”**, **“Baixar app”** (somente se URL), **“Compartilhar”**, **“Adicionar aos favoritos”**; rádios relacionadas da mesma categoria entre aprovadas, sem bloquear página se inexistentes. Contagem de visitas com definição em §8. Não exibir “Ao vivo” se stream falhou; sem números fictícios de ouvintes.

### Fluxos privados
Login: E-mail, Senha, **Entrar**, **Criar conta**, **Esqueci minha senha**. Cadastro: campos mínimos apropriados conforme WP, sem coletar dados pessoais não necessários; UX amigável. Dashboard: **“Olá, {nome}”**, **“Pendentes”**, **“Aprovadas”**, **“Rejeitadas”**, **“Cadastrar rádio”**, **“Minhas rádios”**. Listagem: nome, categoria, localização, estado, data de envio e editar/visualizar conforme permissão. Status detalhados de revisão visíveis: ex. **“Alteração em análise”** sem remover o status público aprovado.

### Cadastro da rádio — campos e microcopy obrigatória
| Campo | Obrigatório | Ajuda e exemplo |
| --- | --- | --- |
| Nome da rádio | sim | “Nome público da emissora. Ex.: Rádio A7 Sertanejo FM” |
| Categoria/gênero | sim | Lista administrável no WP; uma categoria principal na V1 |
| País | sim | Campo separado selecionável; não inventar abrangência |
| Estado/região | condicional | Estado selecionável para Brasil; outros países podem usar região/localidade estruturada/fallback orientado |
| URL do streaming | sim | “Cole o endereço direto de áudio, com https://, porta e caminho quando houver. Ex.: https://s04.svrdedicado.org:7228/stream. Não cole a página do player.” |
| Website oficial | não | “Endereço do site da rádio, começando por https://” |
| URL de download do aplicativo | não | “Cole o link público da loja de aplicativos ou da página oficial de download; não envie arquivos de aplicativo.” |
| Descrição | sim | “Apresente sua rádio, programação e estilo musical. Não inclua informações falsas.” |
| Imagem | sim, por upload OU URL | “Imagem quadrada (1:1). Recomendado: 512 × 512 pixels. PNG, JPG ou WebP.” |
| URL da imagem | alternativa | “Link direto HTTPS para uma imagem; use este campo apenas se não enviar arquivo.” |
| Termo de responsabilidade | sim | “Li e concordo com o Termo de Responsabilidade” + link para texto jurídico aprovado |

Escolher critérios de extensão/tamanho/validação em backend, documentando limites reais. Prévia com crop quadrado e processamento de cópia derivada 512×512 sem distorção; preservar qualidade. Segurança rigorosa em download de URL remota (SSRF, redirecionamento, DNS/IP privado, MIME, tamanho, dimensões, tempo, revalidação de destino); preferir upload, deixar URL remota com restrições e opção de desativação se não houver validação segura. Evitar exigir exatamente 512×512 na origem. Campo de teste de stream pode permitir **teste de reprodução no navegador**, nunca transcodificação nem acesso servidor a URLs arbitrárias. Erros em português junto aos campos; impedir envio duplicado.

## 5. Direção de arte, assets e motion

Visual light com superfícies brancas/off-white, preto da marca e vermelho vivo pontual. Sem copiar visual azul-escuro do Clube Rádios. Composição editorial/cinematográfica minimalista: hero com composição assimétrica intencional (logo aplicado sem redesenho), grid de rádios visualmente limpo, bordas/elevação delicadas, áreas de descanso e hierarquia forte; destaque imagético nas capas quadradas reais. Cor vermelha em CTA primário, estados ativos e componentes de reprodução; contraste WCAG. Paleta exata e fontes dependem de inspeção do logo; registrar tokens definitivos após V1, sem supor valores oficiais. Preferir fontes webfont licenciadas/locais e fallback robusto. Evitar fotografias de pessoas ou rádios fabricadas como se reais. Usar símbolo derivado do logo para favicon; OG editorial original com área central segura 1:1 dentro de 1200×630 (recomendação), não inventar testemunhos. Não usar a imagem do Clube Rádios como asset.

**Motion obrigatório desde V1:** transições curtas entre estados de play/pause e favoritos, entrada sutil e escalonada dos cards na mudança de filtros, microelevação/realce em hover/focus, transição suave de cabeçalho durante scroll e feedback de carregamento sem CLS. Preferir transforms/opacity; sem fades redundantes, parallax oneroso ou glow genérico. `prefers-reduced-motion` remove movimentos não essenciais. Player persistente ao navegar dentro do portal quando tecnicamente viável sem duplicar áudios; nunca reiniciar o streaming por simples navegação client-side. Não usar autoplay com som sem ação do usuário.

**Assets:** arquivo de referência disponível `assets/a7-radios-logo-reference.png` (1536×1024, imagem fornecida); recortar/remover fundo branco preservando marca visual original sem redesenho, exportar variantes adequadas e favicon reconhecível. Screenshots do Clube Rádios servem apenas como referência funcional. Logos/capas das rádios vêm do cadastro real: não substituir por logos de emissoras fictícias em produção. Em ambiente dev, dados explicitamente marcados `DEMO` podem ser usados para QA, nunca publicados/indexados como reais.

## 6. Backend, dados e moderação

**Fonte única:** WordPress já instalado em `/app/`. Plugin próprio PHP (namespace e prefixo `a7r_`), sem plugins premium exigidos. Aproveitar WP Users/Auth, WP REST, CPT `a7_radio`, taxonomia `a7_radio_category`, WP Media, capacidades específicas. Validar versões WP/PHP no ambiente antes de afirmar requisitos definitivos. Proprietário não recebe acesso administrativo para gerenciar outros recursos; manter wp-admin reservado, redirecionar interface do proprietário ao frontend sem bloquear recuperação/autenticação legítimas.

Entidades: user WP; rádio com ID interno, autor/titular WP, slug, status administrativo (`pending`, `approved`, `rejected`, `archived`), timestamps, categoria, país/região, nome, stream_url, site_url?, app_url?, descrição sanitizada, media_id e `image_url` resolvida, dados de aprovação; proposta de alteração com snapshot completo, origem versionada, autor, status, diff, data, decisão e motivo; registro de aceite (`user_id`, `radio_id`, `terms_version`, `accepted_at`, referência à versão textual). Decidir entre CPT/meta e tabela própria para revisões e aceites com base em segurança/consulta/atomicidade; documentar. **Não sobrescrever dados aprovados antes da decisão.** Aprovação deve verificar versão-base (evitar concorrência/edição perdida), e ser transacional ou oferecer consistência e recuperação explícitas. Nova rádio permanece oculta até aprovação; rejeição e histórico rastreáveis. Edição administrativa direta por admin deve ter trilha/auditoria mínima. Mudanças de upload e URLs sujeitas à mesma moderação. Os arquivos enviados para revisão não devem se tornar conteúdo descobrível publicamente antes da aprovação, sempre que possível com armazenamento/controlos apropriados.

**Permissões:** usuário autenticado só pode ler/editar seus próprios recursos privados e cadastrar novos; admin autorizado pode gerir tudo. Enforce em todos endpoints, inclusive consultas por ID, mídia, revisões e mudanças de slug, sem confiança no frontend. Respostas de endpoints privados `Cache-Control: no-store`. WP user create/recover com rate limit e proteção contra abuso/enumeration; senha nunca armazenada no React. Autenticação de mesma origem baseada preferencialmente em cookies nativos `Secure`, `HttpOnly` quando cabível, `SameSite` apropriado, bootstrap de nonce em endpoint com mesma origem/no-store; REST writes exigem nonce e checagem real de auth/capability; considerar segurança CSRF/origin, inclusive criação de conta. Não gravar token bearer persistente em localStorage. Evitar CORS indiscriminado.

**Admin `/app/wp-admin/`:** painéis nativos com lista de rádios, filtros, status, totais (cadastradas/aprovadas/pendentes/rejeitadas/usuários), fila de revisões com diff antes/depois, aprovação/rejeição e motivos, gestão de categorias, usuários e revisões. Nenhuma tabela de usuário proprietária duplicada. Implementar telas administrativas somente onde necessário. Termo jurídico final requer validação humana; oferecer infraestrutura versionada e desabilitar publicação de termo não aprovado. Não simular consentimento jurídico definitivo.

## 7. Contratos API e operações

Versão recomendada `/app/wp-json/a7-radios/v1/`; rotas concretas documentadas em `docs/architecture.md` para público (lista/detalhe/categorias), session, usuário (suas rádios/cadastro/proposta), administração (moderação) e contagem de visitas. Paginação com `page`/`per_page` limites, busca com sanitização, ordenação estável e filtragem apenas aprovadas em público. Incluir URLs de imagem resolvidas + dimensões/alt na mesma resposta para evitar N chamadas `/wp/v2/media/:id`. `Cache-Control` alinhado ao grau de privacidade; conteúdo aprovado cacheável com invalidação na aprovação/remoção; privados no-store. Não consultar WP para cada card além da lista, nem expor metadados de moderação em respostas públicas. Endpoints devem usar `permission_callback`, checagem do escopo no backend, método adequado e respostas/status HTTP coerentes.

## 8. Player, metadados e contagem de visitas

URL de streaming típica: `https://s04.svrdedicado.org:7228/stream` (apenas exemplo de formato, **não** stream autorizado de rádio cadastrada). Player HTMLAudioElement, apenas uma instância de áudio ativa, sem retransmissão ou proxy de áudio próprio. Compatibilidade varia conforme codec, origem, política de streaming e navegador; apresentar erro/fallback de forma útil. Não transmitir cookies ou headers privados aos provedores. Stream HTTPS é obrigatório para HTTPS sem mixed content.

**Antes do play:** logo e nome da rádio; zero consultas de metadados. **Após `playing` efetivo:** tentar ler metadados já acessíveis junto ao streaming ou endpoints padronizados diretamente associados ao mesmo serviço se identificáveis sem cadastrar URL de API, com CORS/HTTPS/termos compatíveis. **Não transformar uma URL de áudio em download de HTML para inferir endpoint arbitrário; não criar proxy PHP ou Worker para contornar CORS; não consultar provedores sem sinal de compatibilidade.** Capturar título/artista, capa quando realmente fornecida. Fallbacks: metadados completos => capa/música/artista; sem capa => logo da rádio + música/artista; sem música => logo + nome da rádio. Em pause, stop, troca de rádio e unload cancelar polling e in-flight; ao manter player tocando em background, manter no máximo uma consulta periódica por rádio. Frequência sugerida **30s** somente quando há fonte identificada e útil, backoff e suspensão para streams sem suporte; não fazer sondagem recorrente infrutífera. Metadados compartilham estado por todo portal. Se a forma de leitura requer requisições proibidas por CORS, **não consultar**; manter fallback. Nunca bloquear o áudio por falha de metadados. Não usar scraping de portais terceiros nem APIs externas de capas por padrão.

**Contagem de visitas:** contabilizar visita à página individual aprovada, **não ouvintes simultâneos nem reproduções**. Implementar contagem agregada aproximada, com deduplicação razoável e proteção antiabuso (sem tracking invasivo); definir método e limite antes de alegar números. Não mostrar métricas artificiais, não confundir visitas com ouvintes.

## 9. SEO — requisito crítico

**Objetivo:** cada rádio aprovada deve possuir página individual verdadeiramente indexável e descoberta pelos buscadores. Uma SPA que retorna somente o mesmo `index.html` para `/radio/{slug}/` com `<title>` atualizado pelo React **não atende** ao critério. A solução precisa devolver conteúdo **HTML inicial com H1, descrição, links internos, title, meta description, canonical absoluto, Open Graph, Twitter cards e JSON-LD apropriado somente se fatos suficientes**, mesmo para `curl` sem executar JavaScript. Pode usar template PHP no plugin + assets React compilados/manifesto para renderizar página indexável; compartilhar tokens/layout e componentes sempre que viável. Alternativa tecnicamente equivalente de HTML pré-renderizado por rádio, se invalidado/regenerado com moderação e sem depender de Node permanente. Não apresentar HTML fictício ou conteúdo duplicado divergente do React.

Metadados por rádio: `title` recomendado `{Nome da rádio} ao vivo | A7 Rádios` (ajustar tamanho quando longo); `description` derivada de descrição aprovada e factual (sanitizada, sem texto genérico fabricado), fallback `{Nome} — ouça a rádio online na A7 Rádios.`; canonical `https://a7radios.com.br/radio/{slug}/`; OG `type=website` e imagem 1:1 da emissora com URL HTTPS absoluta aprovada (ou OG da A7 quando não houver); Twitter summary_large_image se proporção adequada (senão `summary`), `hreflang` apenas se versões reais. JSON-LD `RadioStation` apenas se propriedades confirmadas e aceitas pelo validador (usar `WebPage`/`BreadcrumbList` se apropriado); não publicar audiência, avaliações, endereço, owner ou frequência inventados. Link permanente e compartilhável, HTML 200 para aprovada, 404/410 para ausente/removida, 301 para slug alterado. Noindex para pendentes/rejeitadas/privadas e busca interna onde pertinente, sem vazamento. Sitemap XML com **somente rádios aprovadas**, URLs canônicas e `lastmod` de alteração publicada, atualizando ao aprovar/rejeitar/remover; sitemap index se necessário, limite e paginação. `robots.txt` não deve bloquear `/radio/`; proteger `/app/` administrativa sem impedir assets públicos necessários ao render e sem confiar em robots para segurança. Indexação de site depende da liberação de produção. Testar request sem JS, `curl -I`, HTML cru, OG, canônica, sitemap, robots e redirects; garantir que rewrites `/app/` e API não sejam capturados pela SPA.

## 10. HostGator /app e deploy

Target: Apache/PHP/MySQL HostGator compartilhada; frontend em `public_html/` (validar document root real), WordPress existente preservado em `public_html/app/` (validar); build frontend via `pnpm build` produz `dist/`, assets estáticos portáveis; versão PHP do plugin com pasta independente e ZIP instalável para WordPress. Node só no build local/CI. `.htaccess` na raiz deve ser aditivo e conservar regras existentes: proteger rotas/admin/arquivos, `^app(?:/|$)` delega ao WP, arquivos reais antes de fallback SPA, rotas indexáveis de rádio (e sitemap, se aplicável) para handler PHP `app/index.php`, rotas frontend específicas para `index.html`, nunca fallback blanket de 200 para slug inexistente. `app/.htaccess` do WordPress permanece sob gestão do WP e não é substituído pelo build. Segurança de `/app/wp-content/uploads/` e REST deve ser revisada. Evitar redirecionamentos involuntários entre `www` e não-`www`; site e WP devem usar caminhos consistentes. Nome do domínio confirmado; verificar SSL/headers e `RewriteBase` real.

**Autenticação:** trabalhar mesma origem `https://a7radios.com.br` (React `/` ↔ WP `/app/`), mas cookies de WP podem ter escopo `/app/`; se sessão precisar do `/` implementar bootstrap de sessão no `/app/` e requests same-origin com credentials e nonce; **não alargar cookie sem avaliação de risco**. Testar login, logout, restauração e CSRF. Não ativar plugin no WP real sem autorização, backup, staging e checklist.

**Deployment:** publicar `dist/` e versão plugin, sem sobrescrever `app/`; preservar `.htaccess` da raiz existente mesclando regras, não simplesmente substituir; cache de assets com hash e index HTML sem cache agressivo; endpoints privados e autenticação `no-store`; rollback com backups de banco, plugin e arquivos/htaccess pré-publicação. Dados de desenvolvimento somente em base local/staging. Configurar variáveis públicas de base URL somente quando necessárias, nunca segredos no bundle. Publicação real requer aprovação, backup e testes. Registrar passos em `docs/deployment.md`.

## 11. Acessibilidade, desempenho e QA

Semantic HTML, labels e hints explícitos, validações acessíveis e foco visível, `aria-live` controlado no player, navegação por teclado, alvos de toque ≥44px quando possível, contraste WCAG AA, imagens com dimensões/alt, `prefers-reduced-motion`, fallback sem JS para conteúdo indexável. Mobile 320/375, tablet 768/1024, desktop 1440. Minimizar JS na página SEO; paginação do catálogo; lazy imagens abaixo da dobra, eager imagem principal; URLs resolvidas no payload, cache público só do conteúdo aprovado, ETag/revalidação ou cache com invalidação. Não adicionar Redis, Workers, proxy ou terceiros sem justificativa. Usar filtros/states para reduzir consultas duplicadas. Proteger REST contra enumeração, CSRF, XSS, SSRF via URL de logo, IDOR, upload malicioso e flood de visitas.

**Critérios V1 (todos):** Home/catálogo/página individual navegáveis e visualmente acabados; integração WP/plugin real em ambiente local/staging; fluxos auth e proprietários funcionais; moderação nova e alterações mantendo versão aprovada; URL app opcional; logo quadrado 512; player funcional/fallback e zero metadados antes de play; dados públicos somente aprovados; SEO HTML indexável sem JS para rádio; canonical, OG, sitemap, 404 real, noindex privados; mesmos recursos em desktop/mobile; `pnpm typecheck`/`lint`/`build`, testes backend e autorização, teste de deploy HostGator, revisão QA; crédito exato no Footer **“Desenvolvido por Douglas Borges - Smart Local”** apontando `https://smartlocal.com.br`, `target="_blank" rel="noopener noreferrer"`; Git sem commit/push/merge até autorização.

## 12. Fora do escopo, pendências e não alegar pronto

Fora: apps móveis, streaming/áudio hospedado, repasse, planos, banners comerciais, pagamento, analytics avançado e importação automática de portais terceiros. Pendências para produção: termo e política jurídicos finalizados, verificação de PHP/WordPress/Apache real, e-mail de recuperação testado, logo fonte real/recorte, plugin instalado e WP homologado, aprovação formal de indexação e publicação. Não chamar deployabilidade de validada apenas por build local. A V1 deve ser demonstrável por dados de teste claramente marcados no **ambiente de homologação**, sem contaminar sitemap/produção.

## V2 Broadcast Premium

A V2 aplica a identidade Broadcast Premium ao portal, à área do proprietário e às telas do plugin. A marca oficial é `public/a7-logo.webp`. A home usa arte de estúdio decorativa e dados do catálogo aprovado. O painel em `/painel/` reúne os indicadores e a lista de rádios. A rota antiga da listagem continua acessível como redirecionamento no frontend.

Cidade é um campo opcional de até 100 caracteres. Aparece no painel, na revisão administrativa e, após aprovação, na página da rádio, no catálogo e na busca. Cadastros antigos continuam válidos. Uma sugestão de categoria é enviada independentemente do cadastro da rádio. O proprietário pode escolher uma categoria existente ou aguardar a decisão antes de enviar.

A página direta da rádio pode tentar iniciar a reprodução com a instância existente de áudio. Se o navegador bloquear, o botão Ouvir Rádio continua disponível. O contador representa visitas aproximadas à página. Um pedido de remoção entra na fila privada e a rádio permanece disponível até uma decisão administrativa. O arquivamento imediato continua disponível para o moderador.

## Refinamento Broadcast Premium

A Home usa prateleiras horizontais para 10 novidades ordenadas pela primeira publicação e até 30 sugestões distintas. Os cards da Home exibem estado e país. Catálogo, favoritos e recomendações compartilham o mesmo card. O catálogo mantém 24 resultados por página, com grades de 6, 4, 3 e 2 colunas. Assim, os limites de paginação e a ordem permanecem estáveis ao redimensionar. Busca e categoria fazem parte da URL.

O player da página individual e o flutuante usam o mesmo elemento de áudio, volume, fila e estado. Um observador mede a área visível abaixo do cabeçalho fixo. O flutuante só aparece se o player principal estiver fora da área visível e houver reprodução ou conexão em andamento. A atualização 2.3.2 tenta iniciar a emissora publicada quando a rota individual é confirmada. Trocas interrompem a emissora anterior, a mesma transmissão continua sem reiniciar e as demais páginas preservam o áudio. Se a política do navegador bloquear a tentativa, a rádio fica selecionada com Play disponível. A pausa manual é respeitada enquanto a rota e a emissora permanecerem as mesmas. O contador de visitas faz parte do hero e segue a deduplicação já existente.

O formulário agrupa identidade, transmissão, apresentação e termo. A sugestão de categoria pode acompanhar o cadastro sem categoria alternativa. O moderador pode usar uma categoria existente, confirmar a sugestão ou ajustar seu nome antes de criar o termo. Pedidos de remoção de contas autenticadas usam a identidade de sessão. Na edição, o proprietário acompanha o status do pedido. O pedido fica na fila até decisão explícita.

O WordPress tem indicadores com links por fila, busca por nome, slug ou ID, seleção por página e moderação em lote com retorno por item. O arquivamento requer motivo e confirmação. Edições administrativas ficam identificadas no histórico. Em rádio publicada, a correção forma uma nova versão. Se houver revisão pendente, o moderador precisa confirmar seu encerramento antes de publicar a correção. Em rádio ainda inédita, a correção permanece na fila.

Critérios de aceite incluem as prateleiras em uma linha, grade completa antes da última página, troca de apresentação do player com áudio contínuo, formulários em desktop e mobile, moderação com sessão e nonce, HTML inicial com metadados individuais e HTTP 404 real para emissora indisponível.


## Atualização da página individual — layout do player

Título fluido acima de um card amplo em preto/vermelho, com capa ou logo quadrado, nome, categoria, metadados e equalizador. Controles, tempo de sessão e visitas ficam na faixa inferior do player. Abaixo dele, a ordem é Favoritos, Recarregar, Compartilhar e localização (cidade, estado e país disponíveis). Em telas estreitas, os três botões ocupam a primeira linha com favorito em ícone, e a localização fica centralizada na segunda.

## Refinamento visual da Home

O hero usa o título branco e itálico **“Rádios do Brasil em um só lugar”**, o subtítulo **“Ouça Rádios Online. Escolha uma rádio e ouça grátis!”** com ícone de antena e o formulário de busca. A ordem após o hero é **Novidades**, **Explore por categoria** e **Sugestões para você**.

O equalizador fica no player da página individual. As buscas do cabeçalho, da Home e do catálogo indicam o foco no contorno arredondado do campo.

Para revisar a interface no modo DEMO, execute `$env:VITE_A7_DEMO='1'; pnpm dev --port 4188` no PowerShell. Use `/` para a Home e `/radio/musica-demo/` para a página individual. O modo DEMO de desenvolvimento é usado para aprovação visual.
