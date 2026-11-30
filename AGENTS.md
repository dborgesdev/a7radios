# A7 Rádios On-Line — Instruções de agente

1. Leia **integralmente** `docs/project.md`, `docs/architecture.md` e `docs/deployment.md` antes de editar. São a especificação do projeto; diferencie confirmado, recomendado e pendente. Não invente rádios, provas, audiência, identidade, textos jurídicos ou contatos.
2. Inspecione o repositório e o contexto HostGator/WordPress; trabalhe na branch `feat/v1-a7-radios` a partir da `main`. Preserve `main`; **sem commit, push, PR, merge ou deploy** sem solicitação explícita.
3. Implemente a V1 **completa e navegável**, com React + TypeScript + Tailwind + Vite, pnpm e `pnpm-lock.yaml`; PHP próprio versionado para WordPress existente em `/app/`. Nunca crie Node permanente no servidor compartilhado.
4. Arquitetura obrigatória: cada seção/tela principal em componente `.tsx` próprio; `App.tsx`/rotas compõem, não concentram JSX; separar UI, dados, autenticação, API, player, domínio, moderação e SEO quando útil. Types claros, sem `any` injustificado, duplicação, boilerplate ou abstração prematura.
5. **SEO bloqueante:** `/radio/{slug}/` aprovado deve devolver HTML inicial indexável, status correto, title/description/canonical/OG, H1/conteúdo factual, sitemap. React client-only com meta tags em `useEffect` é insuficiente. Não comprometa as rotas `/app/` do WordPress.
6. Segurança bloqueante: autenticação mesma origem, nonce + capabilities + propriedade verificadas no backend, versões publicadas imutáveis até aprovação, no-store para privados, upload/URL remota segura, rate limit e isolamento entre usuários. Consultas diretas de API externa somente se HTTPS/CORS/termos permitirem; sem proxy por hábito.
7. Player: sem consulta de metadados antes de `playing`; sem campo de API; cancelar polling ao parar; nunca bloquear streaming por metadados; fallback logo/nome. Uma instância de áudio, sem áudio próprio/relay.
8. Preservar logo fornecido em `assets/`, preparar variantes sem redesenhar. Direção **light cinematográfica**, motion intencional implementado já na V1, `prefers-reduced-motion`, responsividade/acessibilidade desde início. Dados DEMO somente em ambiente local/staging.
9. Footer em todas as páginas públicas: **Desenvolvido por Douglas Borges - Smart Local** com link `https://smartlocal.com.br`, nova aba, `rel="noopener noreferrer"`.
10. Execute typecheck, lint, build, testes reais de auth/moderação/SEO sem JS/HTTP 404/HostGator, QA visual desktop/mobile. Documente lacunas, riscos e instruções de publicação. Nunca alegue teste ou deploy não realizado.

## Versionamento e publicação da Fábrica de Sites

- Antes de qualquer manutenção, confira a branch ativa, os worktrees, as alterações pendentes e a referência remota atual. Compare a revisão e os artefatos do Git com a versão e os arquivos efetivamente publicados. Registre divergências e evidências indisponíveis.
- Preserve os trabalhos paralelos e seus arquivos locais. Use o worktree autorizado para a manutenção e mantenha mudanças de escopos diferentes separáveis.
- Identifique builds de desenvolvimento, preview, QA e validação como artefatos de trabalho. Distribuições definitivas saem apenas de `pnpm release`.
- Consolide no GitHub o código aprovado que será publicado, inclusive hotfixes. Gere os pacotes definitivos exclusivamente da `main` aprovada, igual à `main` consultada no GitHub e com a árvore limpa, inclusive arquivos não rastreados relevantes.
- Identifique a distribuição por uma versão inédita e pelo SHA completo do commit de origem. Registre a versão com uma tag no mesmo commit antes da publicação. Preserve os pacotes e seus checksums. Alterações funcionais exigem outra versão.
- Registre separadamente os marcos **implementado**, **validado**, **versionado no GitHub**, **publicado no destino** e **homologado no destino**, com suas evidências e pendências.
- Solicite uma autorização única com o escopo do fechamento completo. Após a aprovação, execute as ações autorizadas, da consolidação no GitHub à publicação e homologação, sem reconfirmações redundantes. Mudanças de escopo ou bloqueios concretos exigem uma nova decisão.
