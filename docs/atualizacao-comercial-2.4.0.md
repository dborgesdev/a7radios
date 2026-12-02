# Atualização comercial 2.4.0 na HostGator

## Preparação e arquivos

1. Em **cPanel → Domínios**, confirme a raiz do domínio. Faça backup do banco, da pasta do plugin, do frontend, dos dois arquivos .htaccess, do wp-config.php e da mídia protegida. Guarde os backups fora da raiz pública.
2. Envie do **a7-radios-frontend-2.4.0.zip** somente os novos arquivos com hash em `assets/`. Conserve os assets anteriores, o `index.html` e o manifesto ativo. Habilite a visualização de arquivos ocultos no cPanel.
3. Em **WordPress → Plugins → Adicionar plugin → Enviar plugin**, selecione **a7-radios-wordpress-2.4.0.zip** e substitua o plugin atual. A pasta continua em `app/wp-content/plugins/a7-radios/`. Os endpoints anteriores mantêm os campos existentes e os campos novos do painel são aditivos. O plugin carrega o frontend anterior enquanto o manifesto permanecer ativo. O bundle comercial anterior foi verificado localmente com o novo plugin nas telas de planos e descoberta.
4. Abra **A7 Rádios → Configurações comerciais**. O primeiro carregamento executa a migração 1 quando necessária. Confira Planos e Destaques, o catálogo, a REST e a mídia protegida. Uma instalação com a migração 1 aplicada mantém os períodos existentes.
5. Mescle a regra abaixo no **.htaccess da raiz**. Substitua apenas a regra que lista as rotas do portal. Mantenha a condição de método imediatamente acima, o bloqueio da mídia protegida, a exclusão de `/app/` e todas as regras existentes para WordPress.

~~~apache
RewriteCond %{REQUEST_METHOD} ^(?:GET|HEAD)$
RewriteRule ^(?:radio/[a-z0-9-]{1,180}/?|sitemap(?:-[0-9]+)?\.xml|robots\.txt|radios/?|destaque-sua-radio/?|favoritos/?|login/?|cadastro/?|confirmar-email/?|recuperar-senha/?|termos/?|privacidade/?|painel(?:/dados|/destaques|/radios(?:/nova|/[0-9]+/editar)?)?/?)$ app/index.php [L]
~~~

6. Envie as imagens públicas do ZIP e troque `.vite/manifest.json` e `index.html` com os novos assets já presentes. O frontend usa a API de mesma origem em `/app/wp-json/a7-radios/v1`.
7. Limpe os caches de HTML e API pertinentes. Home e `/discovery` precisam respeitar revalidação. Revise regras forçadas de cache e exclua sessões, mídia privada e endpoints privados do cache compartilhado.
8. Valide o portal, as rotas comerciais, o painel, a API e o WordPress em `/app/`. Preserve a configuração PHP, o SMTP, o `wp-config.php`, os uploads, a mídia protegida e a recuperação de senha.
9. Verifique o Cron existente e homologue SMTP com destinatários controlados. Cadastre os planos comerciais definitivos após as verificações abaixo.

## Cron e SMTP

A tarefa a7r_commercial_tick é registrada pelo WordPress a cada 15 minutos. Confira primeiro em **cPanel → Tarefas Cron** se já existe um disparo de /app/wp-cron.php. Reutilize-o quando cobrir a frequência desejada. Se não houver e a execução por visitas for insuficiente, configure */15 * * * * com o binário PHP da versão selecionada para o site e o caminho absoluto de RAIZ/app/wp-cron.php. Confirme ambos os caminhos no cPanel. Exemplo de estrutura do comando: /CAMINHO/PHP /RAIZ/app/wp-cron.php. Verifique a execução antes de considerar desligar o disparo por visitas.

Confira o e-mail administrativo em **Configurações → Geral** e valide o SMTP em homologação com destinatários controlados. No detalhe do destaque, confira a seção Notificações. O rótulo **Aceito pelo transporte** corresponde ao retorno de wp_mail. **Falhou** indica que as três tentativas retornaram falha. **Envio sem confirmação** indica uma tentativa interrompida sem resposta conclusiva e requer conferência do log do transporte.

## Primeira contratação

1. Em **A7 Rádios → Configurações comerciais**, confirme o WhatsApp, o limite simultâneo, os avisos e as preferências independentes de métricas.
2. Em **Planos**, cadastre os valores e as condições definitivos, marque os planos publicados como ativos e confira /destaque-sua-radio/ com e sem JavaScript.
3. Em **Destaques → Novo destaque**, busque a rádio publicada e confira a titularidade. Para negociação já acertada, selecione o plano, ajuste valor e período e confirme. Para cortesia, use o tipo correspondente e informe o vencimento somente quando houver.
4. Confira a Home, o painel do proprietário, o histórico e o detalhe do destaque. Aguarde a passagem do Cron e confira o evento de ativação. Valide também catálogo, /app/wp-admin/, /app/wp-json/, confirmação de e-mail, recuperação e HTTP 404 para um slug inexistente.
5. Publique pelo editor de **Documentos aprovados** uma revisão da política de privacidade que informe a coleta do WhatsApp e seu uso para contato administrativo e comercial relacionado à plataforma. Preserve o texto vigente e revise a prévia antes da publicação, conforme o fluxo já existente. Texto da inclusão sugerida: “Coletamos o número de WhatsApp informado no cadastro ou na edição dos dados da conta para contato administrativo e comercial relacionado à plataforma A7 Rádios.”

## Persistência e vigência

A migração 1 acrescenta três tabelas InnoDB ao prefixo WordPress. a7r_plans contém o catálogo comercial, a7r_features contém os períodos e snapshots contratados, e a7r_feature_mail mantém a fila com chave única por período, evento e papel do destinatário. Opções do WordPress armazenam as configurações e a versão do esquema. O WhatsApp do proprietário fica no metadado a7r_whatsapp. A publicação do catálogo de rádios permanece na tabela original.

O início é inclusivo e o término é exclusivo. As datas são interpretadas no fuso WordPress e os instantes permanecem armazenados em segundos UTC. Em um plano em dias, o término ocorre no começo da data local de início mais a quantidade de dias contratados, mesmo em um dia de 23 ou 25 horas. Em meses, o término ocorre no início da data do aniversário de calendário. Se o dia não existir no mês de destino, o aniversário cai no último dia válido daquele mês. O **último dia de exibição** é o dia civil anterior ao término exclusivo. Uma contratação iniciada em 31/01/2027 por um mês termina em 28/02 e tem último dia de exibição em 27/02. Em 2028, o mesmo período termina em 29/02 e tem último dia de exibição em 28/02.

Para início em 27/11/2026, os últimos dias são **26/12/2026** no mensal, **26/02/2027** no trimestral e **26/11/2027** no anual. Uma data final informada manualmente continua inclusiva. A cortesia pode ficar sem prazo. A renovação antecipada começa no instante de término armazenado do período anterior. As gravações continuam serializadas e os períodos já registrados preservam seus instantes e snapshots. O refinamento mantém a migração 1 e dispensa regravação de dados.

A Home sorteia somente IDs elegíveis e carrega os dados dos selecionados em lote. Não existe limite de contratos ativos. O limite controla apenas a grade. A retirada por vencimento, arquivamento ou exclusão é feita na consulta pública. A coleta das métricas usa o contador existente e registra o instante observado. Observações tardias e amostras finais anteriores ao encerramento aparecem como parciais. Se o contador cair ou faltar uma referência válida, a métrica fica indisponível.

## Rollback

Restaure juntos o plugin, as regras Apache, index.html e o manifesto da versão anterior. Preserve os assets antigos e o banco atual. As novas tabelas podem permanecer no banco durante o rollback e conservam contratações registradas desde a publicação. A versão anterior não processa as notificações comerciais. Se avaliar restaurar o banco inteiro, reconcilie primeiro contratos, rádios, usuários e revisões criados após o backup. Depois de reinstalar a versão comercial, revise os eventos pendentes antes de retomar o processamento.

## E-mails e mídia em avaliação

As capturas antigas abriam HTML isolado sem declaração de charset, que o Chromium interpretava como Windows-1252. O template comercial agora declara UTF-8 no HTML e em `wp_mail`. A verificação local decodifica o assunto e o corpo MIME gerados por PHPMailer antes do transporte. Ao inspecionar capturas de página inteira, aguarde a decodificação dos logos, inclusive os carregados sob demanda abaixo da área visível. A entrega SMTP e a apresentação final nos clientes usados pela operação devem ser conferidas na homologação.

## Dados de avaliação

Em uma instalação WordPress local descartável, execute php scripts/seed-commercial-local.php CAMINHO/wp-load.php para cadastrar os três exemplos fictícios. O script fica fora dos pacotes de distribuição.


## Validação em homologação

Use o mesmo arranjo de URLs da produção com banco e mídia separados. `node scripts/test-local.mjs` verifica autenticação, permissões, moderação, respostas HTTP e o fluxo comercial administrativo. `php scripts/test-commercial-local.php CAMINHO/wp-load.php` verifica a grade com até 50 rádios, datas, métricas e notificações com transporte interceptado. Execute os dois somente em uma instalação local descartável. O teste PHP usa uma transação e reverte os registros comerciais de avaliação.
