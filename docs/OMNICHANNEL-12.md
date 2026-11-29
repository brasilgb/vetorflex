# OMNICHANNEL-12 — Identidade visual, experiência comercial e preparação para produção

Entrega: identidade própria e sistema de design, página comercial refinada com cardápio interativo, todas as telas de acesso personalizadas, cadastro em cinco etapas, e-mails da marca, painel padronizado, módulo Clientes concluído, SEO, imagem Docker de produção, validação real no MySQL 8.4 e checklist de implantação.

Documentos relacionados:

- `DESIGN-SYSTEM.md`: marca, tokens e componentes.
- `PRODUCTION-CHECKLIST.md`: roteiro de implantação.
- `DEPLOYMENT.md`: Docker, MySQL 8.4 e rollback.
- `COMMERCIAL.md`: e-mails e telas de acesso.

## Consolidação da etapa anterior

- A OMNICHANNEL-11 já estava consolidada no repositório oficial:
    - `main` = `origin/main` = `2099ae7` (`chore: consolidate omnichannel stages 01-11 from local history`), com o histórico completo das etapas 01 a 11;
    - não há mais `.git-local` neste clone;
    - não houve _force push_.
- Backup verificado em `../vetorflex-backups/2026-11-28-omnichannel-12/` (diretório 700, arquivos 600, `SHA256SUMS`):
    - `git bundle` de todas as referências, conferido com `git bundle verify`;
    - cópia do correio, do relatório anterior e do `.env` local.
- Alterações encontradas no clone, que não são desta etapa:
    - `composer.lock` modificado por um `composer update` anterior (Laravel 13.44.1 e outros), que foi preservado;
    - o `node_modules` havia sido instalado com yarn, sem React nem Vite, e não havia `public/build`, o que causava o erro "Vite manifest not found";
    - foi reinstalado (npm; em seguida o próprio ambiente instalou com pnpm), e `npm run build` voltou a funcionar.

## Identidade visual

- **Marca nova:** um "V" de dois vetores independentes mais um bloco modular, representando flexibilidade e modularidade.
    - Inclui: símbolo, logotipo claro e escuro (SVG com o texto em curvas), favicon SVG e ICO, ícones de 180, 192 e 512 px, manifesto, logotipo PNG para os e-mails e imagem Open Graph de 1200 × 630.
    - O logotipo do Laravel e o "V" anterior foram removidos.
- **Paleta:** a sugerida foi mantida, com um ajuste de contraste, porque o verde `#0D9488` com texto branco fica em 3,7:1.
    - A ação passou a `#0F766E` (5,5:1).
    - O `#0D9488` segue como destaque gráfico.
- **Tipografia:** Plus Jakarta Sans nos títulos e Inter no texto, servidas pela própria aplicação (baixadas no build).
- **Tokens centralizados** em `app.css`:
    - cores, estados, sombras, raios e modo escuro;
    - fundos de marca;
    - redução de movimento;
    - foco visível;
    - cor complementar por aplicação (`module-tone`), com ajuste para `@theme inline`: sem ele, a cor era resolvida uma vez na raiz e todas as aplicações ficavam verdes.
- **Componentes:**
    - novos: `PageHeader`, `VetorflexLogo`, `VetorflexMark`, `ModulesIllustration`, `PublicHeader`, `PublicFooter`, `WhatsappButton` e `SignupSteps`;
    - revisados: `Button`, `Input`, selects, textarea, `InputError` (`role="alert"`), `TextLink`, `Pagination`, `Heading`, avatar, menu lateral escuro e cabeçalho com a barra da cor do módulo.

## Página comercial

- **Cabeçalho:** Início, Aplicações, Como funciona, Benefícios, Perguntas frequentes, Entrar e Começar grátis. Menu móvel com `aria-expanded` e fechamento por Esc. Atalho "Ir para o conteúdo".
- **Hero:** mensagem e botões pedidos ("Monte seu VetorFlex" e "Conheça as aplicações").
    - Composição com capturas **reais** em WebP (painel em moldura de navegador e celular sobreposto), feitas no ambiente de demonstração e identificadas como tal.
    - Chips das aplicações e grade e símbolo próprios em SVG/CSS.
- **Aplicações:** cartões vindos do catálogo real (somente implementadas e à venda), com cor e ícone de cada aplicação. Pagamentos e Documentos Fiscais avisam que exigem configuração antes da operação real.
- **Cardápio interativo:**
    - cartões selecionáveis (`checkbox` nativo) agrupados por categoria em duas colunas, com dependências identificadas e incluídas;
    - valores configurados pelo RootAdmin ou "sob consulta";
    - resumo fixo com total mensal, destaque dos 14 dias e "Continuar cadastro".
    - A seleção é preservada no `sessionStorage` e na URL até o cadastro. Disponibilidade, dependências e valores continuam calculados **só no servidor**.
- **Demais seções:**
    - como funciona (3 passos), benefícios da contratação modular e combinações por tipo de negócio (exibidas só se todas as aplicações citadas estiverem à venda);
    - telas reais (galeria), segurança e organização dos dados e perguntas frequentes;
    - chamada final, contato comercial e rodapé institucional da ABrasilSistemas.
- **WhatsApp:** botão flutuante só nas páginas públicas e só com `COMMERCIAL_CONTACT_WHATSAPP` configurado; nunca na área administrativa.
- Nenhum preço, depoimento ou indicador inventado.

## Autenticação e telas de acesso

Novo `layouts/auth-layout.tsx`, comum a todas as telas. No desktop, área institucional (marca, ilustração própria e mensagem) e formulário. No celular, o formulário vem primeiro. Sempre com o link "Voltar ao site".

| Tela                                            | Situação                                                                                                                                                                                                |
| ----------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Login                                           | E-mail, senha com visualização acessível por teclado (rótulo em português e `aria-pressed`), "Lembrar meu acesso", recuperação, Entrar, cadastro, voltar ao site; erros em português com `aria-invalid` |
| Cadastro                                        | 5 etapas, descritas abaixo                                                                                                                                                                              |
| Recuperação e redefinição de senha              | Novo visual, status destacado                                                                                                                                                                           |
| Verificação de e-mail                           | É a etapa 5 do cadastro (tela de conclusão personalizada)                                                                                                                                               |
| Aceite de convite                               | `reset-password?convite=1`, mesmo fluxo seguro de token, com texto de convite                                                                                                                           |
| Seleção de empresa                              | Nova página `auth/select-company`                                                                                                                                                                       |
| Empresa suspensa                                | Mesma página: motivo, dados preservados e contato (antes o usuário via uma lista vazia)                                                                                                                 |
| Período de teste encerrado                      | Nova rota `/assinatura` (`auth/trial-ended`)                                                                                                                                                            |
| Acesso não autorizado, 404, 419, 429, 500 e 503 | Página `errors/status`; versões Blade estáticas para manutenção e falha grave (`resources/views/errors`)                                                                                                |

As regras de autenticação não mudaram. A ordem do middleware de RootAdmin foi ajustada por segurança (ver "Segurança").

## Cadastro

- **Etapas:**
    1. aplicações, agrupadas por categoria, com resumo lateral;
    2. revisão, com valores e dependências calculados pelo servidor;
    3. responsável, com os requisitos de senha exibidos;
    4. empresa e aceite dos termos;
    5. confirmação do e-mail.
- Indicador de progresso, navegação entre etapas, destaque do período de teste e estados de processamento.
- Idempotência e provisionamento automático preservados (mesmos testes da OMNICHANNEL-11, todos aprovados).
- **Bug encontrado na validação visual e corrigido:** quando o servidor recusava a senha (em produção exige 12 caracteres, maiúsculas, números e símbolos), a tela calculava a etapa do erro com os erros do render anterior. Ficava então na etapa "Empresa", sem mostrar o problema. Agora volta à etapa "Responsável" com a mensagem, e a dica de senha é montada a partir das regras do servidor.

## E-mails

- Tema `vetorflex`:
    - logotipo, faixa da marca, botão verde e rodapé da ABrasilSistemas;
    - textos em português, inclusive no template das notificações e no link alternativo.
- Mensagens:
    - verificação de e-mail e redefinição de senha (Fortify personalizado);
    - convite;
    - confirmação de empresa criada;
    - boas-vindas (cadastro público, já confirmando a criação da empresa);
    - aviso de fim de teste e teste encerrado;
    - contratação confirmada.
- Cada uma tem proteção contra envio duplicado (tabela em `COMMERCIAL.md`).
- **Nova migration** `2026_12_03_100000_add_trial_notifications_to_companies`, aditiva: `trial_reminder_sent_at` e `trial_ended_notified_at`.
- **Novo comando** `commercial:remind-trials`, executado diariamente às 09:00.
- O convite do RootAdmin deixou de ser o e-mail genérico de redefinição de senha.

## Painel do assinante e RootAdmin

- **Painel:** faixa de boas-vindas com a empresa e os atalhos (Equipe, Gerenciar aplicações); boas-vindas de primeiro acesso após a verificação.
- **Cartões por aplicação:** cor complementar, indicadores reais, "Primeiros passos" e "Requer configuração".
- **Padronização geral:**
    - menu lateral azul profundo com seletor de empresa escuro;
    - cabeçalho com a cor do módulo e o nome da empresa ativa;
    - botões, campos, paginação, estados vazios e mensagens pelos tokens.
- O RootAdmin herda a padronização (menu, cabeçalho e componentes).
- Os módulos funcionais **não foram reescritos**. Só Clientes, cuja interface tinha lacunas funcionais, teve as telas refeitas.

## Módulo Clientes

**Investigação.** Ele continuava "em desenvolvimento" porque as pendências registradas na OMNICHANNEL-02 nunca tinham sido fechadas: a OMNICHANNEL-08 só levou a gravação ao `PartyService`. Lacunas confirmadas no código:

1. As páginas envolviam o conteúdo em `AppLayout`, que já é o layout padrão, e o menu lateral era renderizado em duplicidade.
2. As confirmações usavam `with('success')`, que o front-end não lê; nenhuma mensagem aparecia.
3. `customers.view_sensitive` e `customers.manage_credit` existiam no catálogo, mas não tinham efeito: qualquer pessoa com `customers.view` via e alterava documento, nascimento e limite de crédito.
4. O formulário aceitava os tipos de endereço `shipping` e `other`, que não existem em `AddressType`; a leitura do endereço quebrava.
5. A edição descartava os identificadores e regravava endereços e contatos por completo.
6. Um documento já cadastrado como fornecedor impedia cadastrar a mesma pessoa como cliente.
7. A interface usava _placeholders_ como rótulos, não tinha campos de cidade, bairro, UF, celular ou WhatsApp e não verificava permissões.

**Correções:**

- Controlador refeito sobre os mesmos serviços:
    - permissões aplicadas no servidor, na exibição, na busca por documento, na gravação e na exportação;
    - confirmações por _toast_;
    - auditoria de criação, edição, inativação, reativação e exportação;
    - endereços e contatos preservados por identificador;
    - reaproveitamento da pessoa de mesmo documento.
- Telas de lista e ficha refeitas com os componentes padronizados.
- Migration `2026_12_03_100100_normalize_party_address_types` (`shipping` → `delivery`, `other` → `main`).

**Classificação:** com as lacunas fechadas e testadas, `customers` passou a **implementado 1.0.0** no seeder. Continua **fora da venda** até decisão do RootAdmin: a disponibilidade comercial não foi alterada.

## SEO, desempenho e acessibilidade

- Metadados **renderizados no servidor** (`app.blade.php`) só nas páginas públicas: título, descrição, `canonical`, Open Graph e Twitter Card com a imagem própria, e JSON-LD (`Organization` + `SoftwareApplication`, sem avaliações, preços ou números).
- Todo o resto recebe `meta robots noindex` e o cabeçalho `X-Robots-Tag: noindex, nofollow` (middleware `AddRobotsHeader`).
- `robots.txt` e `sitemap.xml` dinâmicos (`SeoController`): fora de produção, `Disallow: /`; em produção, apenas as páginas públicas.
- Imagens WebP (de 17 a 72 kB, contra PNGs de até ~250 kB), `width`/`height` declarados, `loading="lazy"` na galeria e `fetchpriority="high"` no hero. Fontes locais e nenhuma dependência externa em tempo de execução.
- Contraste AA, foco visível, `prefers-reduced-motion`, navegação por teclado no cardápio e nos menus e layout responsivo validado em 4 tamanhos.

## Infraestrutura de produção

- **MySQL 8.4.11** em contêiner temporário:
    - migrations completas, `migrate:reset` e reaplicação, seeders;
    - regressão completa;
    - conferência de colações, JSON, índices, chaves estrangeiras e transações (números em `DEPLOYMENT.md`).
    - Resultado: **570 aprovados, 2 ignorados e 1 falha**. A falha revelou o problema de ordem de middleware descrito em "Segurança" e foi corrigida; depois disso, o teste passa no MySQL 8.4 e no SQLite.
    - Regressão final no MySQL 8.4: **573 aprovados e 2 ignorados (575 testes, 4858 asserções), sem falhas**.
- **Docker:**
    - `Dockerfile` (alvos `app` e `web`), `compose.production.yaml`, `docker/` (PHP, FPM, Nginx, entrypoint), `.dockerignore` e `.env.production.example`;
    - o worker de desenvolvimento do `compose.yaml` foi corrigido para usar a base com extensões.
- **Imagens construídas e testadas:** `vetorflex-app` (261 MB) e `vetorflex-web` (78 MB).
    - Pilha completa (app, web, worker, scheduler e redis) _healthy_ contra o MySQL 8.4.
    - `/up`, páginas públicas, login, `robots.txt`, `sitemap.xml` e 404 respondendo.
    - Configuração e rotas em cache; extensões conferidas.
    - Notificação real processada pelo worker no Redis.
    - Agendador listando as rotinas.
- **Padrões do VetorOS reaproveitados**, sem dependência entre as aplicações: PHP-FPM, worker e agendador na mesma imagem, logs com rotação e proxy HTTPS da `infra-abrasil`.
- **SMTP:**
    - variáveis próprias (`MAIL_*`, `MAIL_EHLO_DOMAIN`, `MAIL_REPLY_TO_ADDRESS`) e `config/mail.php`;
    - nenhuma credencial copiada;
    - um remetente vazio não derruba mais a fila: a falha ("An email must have a From") foi encontrada no teste de fumaça e corrigida.
- **Novo comando** `php artisan vetorflex:production-check`: confere ambiente, depuração, `APP_KEY`, HTTPS, MySQL 8.4, migrations, Redis, fila, cache, SMTP, remetente, cookies, sessão, armazenamento e contato. Não exibe segredos.

## Segurança

Revisados: isolamento entre empresas, permissões, acesso aos módulos, provisionamento, período de teste, manipulação de preço, duplicidade, limites de tentativa, sessões, CSRF, credenciais criptografadas (`encrypted`/`encrypted:array` em Efí e Spedy), webhooks (token e assinatura, sem CSRF) e preservação fiscal. Os testes existentes cobrem esses pontos e continuam aprovados.

Correções desta etapa:

1. **Enumeração no RootAdmin:** o vínculo de modelo da rota rodava antes de `EnsureRootAdmin`. Um usuário comum recebia 404 ou 403 conforme o identificador de um administrador existisse ou não. Agora a autorização vem antes (prioridade de middleware) e a resposta é sempre 403.
2. **Proxy HTTPS:** sem proxies confiáveis, a aplicação atrás do Nginx da infraestrutura veria HTTP, gerando links `http://` e **recusando os links assinados de verificação de e-mail**.
    - `config/proxies.php` (`TRUSTED_PROXIES`, padrão: redes privadas) é aplicado no `AppServiceProvider`.
    - Testado: cabeçalhos vindos de origem pública são ignorados.
3. **Clientes:** dados sensíveis e crédito protegidos no servidor (descrito acima).
4. **Nginx:** cabeçalhos `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` e `Permissions-Policy`, e `server_tokens off`.
5. **APP_KEY:** o entrypoint recusa iniciar sem ela; o checklist exige cópia em cofre.

A emissão fiscal real e a cobrança real continuam bloqueadas até a homologação. A integração Efí foi preservada.

## Testes

- **Novos:**
    - `tests/Feature/ExperienceTest.php`, com 13 testes:
        - SEO no servidor, noindex, `robots.txt` e sitemap;
        - páginas de erro e resposta JSON preservada;
        - seleção de empresa, empresa suspensa e conta sem vínculo;
        - teste encerrado;
        - verificação de e-mail e boas-vindas únicas;
        - primeiro acesso;
        - e-mails de senha e convite;
        - avisos de teste únicos e reabertos na prorrogação;
        - contratação única;
        - tema dos e-mails;
        - proxies confiáveis e não confiáveis.
    - `CustomerManagementTest`, com 5 testes: dados sensíveis e crédito sem e com permissão, edição preservando identificadores e tipos de endereço com _toast_ e auditoria, fornecedor que vira cliente, e catálogo implementado.
- **Ajustados:**
    - `CommercialTest`: convite e confirmação no lugar do e-mail de senha;
    - `CompanyModuleTest`: o exemplo de módulo em desenvolvimento passou a ser um módulo fictício.
- **Resultados:**
    - regressão completa (SQLite): **573 aprovados e 2 ignorados (575 testes, 4858 asserções)**;
    - MySQL 8.4: descrito acima;
    - PHPStan 0 erros, Pint, `tsc` sem erros, `vp check` 0 erros (5 avisos antigos em `pos-cart.ts`), `npm run build` concluído.

## Validação visual

Playwright (Chromium já presente na máquina) contra a **imagem de produção** com o MySQL 8.4 e os dados de demonstração, em 1920 × 1080, 1440 × 900, 768 × 1024 e 390 × 844. As capturas e o relatório (`relatorio.json`, com rolagem horizontal, campos sem rótulo e erros de console por tela) estão em `../vetorflex-backups/2026-11-28-omnichannel-12/validacao-visual/`. O resultado consolidado: 171 capturas, nenhuma rolagem horizontal, nenhum campo sem rótulo e nenhum erro de console além dos 403/404 esperados. Na primeira rodada, duas telas tinham rolagem horizontal (seleção de empresa no celular e confirmação de e-mail no desktop); foram corrigidas e recapturadas.

## Pendências

- Comerciais:
    - valores mensais;
    - disponibilização de Clientes para venda (decisão do RootAdmin);
    - contato comercial e WhatsApp;
    - revisão jurídica dos termos.
- Produção:
    - domínio, HTTPS, SMTP real (com SPF, DKIM e DMARC);
    - backups automáticos e teste de restauração;
    - monitoramento externo.
- Homologações: Spedy (campos pendentes, IBS/CBS) e Efí (conta real, mTLS).
- A tela de PDV da galeria mostra pouco conteúdo nos dados de demonstração (dois terminais). É real, mas pode ser recapturada com uma operação em andamento.
