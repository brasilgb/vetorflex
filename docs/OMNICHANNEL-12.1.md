# OMNICHANNEL-12.1 — Auditoria funcional, limpeza e refinamento final

Etapa de consolidação, sem expansão funcional. Detalhes:

- `FINAL-AUDIT.md`: métodos, evidências e parecer;
- `CLEANUP-INVENTORY.md`: cada recurso analisado e a decisão tomada.

## Verificação inicial e consolidação

- **Repositório:** `main` = `origin/main` = `2099ae7`.
- **OMNICHANNEL-12 consolidada no ramo local `omnichannel-12`**, sem push:
    - `012ce65` `feat: add brand identity, premium onboarding experience and production readiness`;
    - `e8a862f` `chore: update locked composer dependency versions`.
- **`composer.lock`:** a alteração era preexistente (`composer update`). O `content-hash` não mudou, `composer install --dry-run` não indica mudanças e a regressão passa. Por isso ficou num commit próprio.
- **Backup** em `../vetorflex-backups/2026-11-28-omnichannel-12.1/` (700/600, `SHA256SUMS`): `git bundle --all` verificado, árvore de trabalho e `mysqldump` do banco local.

## 1. Problemas encontrados

1. `GET /user/confirm-password` respondia **500**: o Fortify registra a rota, mas não havia tela.
2. O filtro de vendas oferecia as origens "Loja virtual" e "Integração", que não existem no produto.
3. Consulta **N+1** na importação de compras para o Financeiro (cronogramas, recebimentos e devoluções por pedido).
4. A rota genérica `/storage/{path}` (GET e PUT por URL assinada) estava publicada para os arquivos privados, sem nenhum uso.
5. Na base de produção vazia, a página comercial oferecia "14 dias grátis" e o cadastro sem nenhuma aplicação à venda.
6. A captura do PDV na galeria mostrava pouco conteúdo.
7. Reinstalação acidental com pnpm, causada pelo `pnpm-workspace.yaml` herdado do starter kit e detectado pelo `vp`.
8. Resíduos do starter kit:
    - 11 componentes e layouts sem uso, mais 5 dependências Radix;
    - `TwoFactorAuthenticationRequest`;
    - dois testes de 2FA ignorados, um deles justamente na configuração real do produto;
    - mensagem "Password updated." em inglês.
9. 5 avisos de lint em `pos-cart.ts`.
10. O `DatabaseSeeder` chamava os seeders de demonstração em qualquer ambiente; a proteção estava só dentro de cada seeder.
11. Comentários desatualizados ("futuro módulo Financeiro").

## 2. Correções realizadas

Todas estão listadas, com a justificativa, em `CLEANUP-INVENTORY.md`.

- **Confirmação de senha:** tela `auth/confirm-password` criada.
- **Vendas:** origens fictícias removidas de `SaleOrigin`.
- **Desempenho:**
    - carregamento antecipado em `PurchaseObligations`;
    - `Model::preventLazyLoading()` ativo fora de produção, para impedir novos N+1.
- **Arquivos privados:** `serve => false` no disco `local`.
- **Página comercial:** sem aplicações à venda, as chamadas levam ao contato; nova captura real do PDV.
- **Gerenciador de pacotes:** npm como único (`packageManager`, `pnpm-workspace.yaml` removido, lockfiles pnpm e yarn apagados do disco).
- **Resíduos:** removidos; os testes de segurança foram reescritos e agora há **0 testes ignorados**.
- **Lint:** `pos-cart.ts` tipado, com 0 avisos.
- **Seeders:** o `DatabaseSeeder` só cria demonstração em `local`/`testing`.

## 3. Módulos e registros fictícios

- **Catálogo:** só os 9 módulos oficiais, no código, no banco local e na base de produção.
- **Nada fictício em produção:** nenhum módulo de teste, duplicado ou abandonado; nenhuma dependência inexistente, vínculo órfão ou permissão de módulo removido.
- **Ficção encontrada:** as origens de venda "Loja virtual" e "Integração", removidas.

## 4. Arquivos e componentes removidos

`app-header-layout`, `app-header`, `ui/navigation-menu`, `nav-footer`, `alert-error`, `ui/select`, `ui/collapsible`, `ui/icon`, `ui/placeholder-pattern`, `ui/toggle-group`, `ui/toggle`, `TwoFactorAuthenticationRequest`, `pnpm-workspace.yaml`, as dependências `@radix-ui/react-{collapsible,navigation-menu,select,toggle,toggle-group}`, e os arquivos locais ignorados `pnpm-lock.yaml` e `yarn.lock`.

## 5. Recursos exclusivos de testes e demonstração preservados

- **Testes:** factories, provedores simulados de pagamento e fiscal, e módulos fictícios criados só dentro dos testes.
- **Demonstração:** os nove seeders `*DemoSeeder`, com as contas `demo@vetornew.test` e `operador.pdv@vetornew.test` em `local`/`testing`. Recusam outros ambientes, inclusive com `--class`; isso foi testado em produção simulada.

## 6. Ajustes visuais

- Página comercial: chamadas sem aplicações à venda e captura do PDV com uma venda em andamento.
- Nova tela de confirmação de senha.
- Tela de segurança sem os resíduos da 2FA.
- **Evidências** em `../vetorflex-backups/2026-11-28-omnichannel-12.1/evidencias/`:
    - página comercial na base de demonstração e na de produção vazia;
    - confirmação de senha, segurança e pedidos de venda;
    - PDV em 1440 e 390 px.
    - Tudo sem rolagem horizontal, imagem quebrada ou erro de console.
- As 171 capturas da etapa 12 não foram repetidas, conforme o correio.

## 7. Ajustes de segurança

- Rota `/storage/{path}` desativada.
- Erro 500 da confirmação de senha eliminado.
- Revisão dirigida (isolamento, privilégios, valores, arquivos, XSS, SQL, CSRF, limites, sessões, links assinados, webhooks, credenciais e logs) **sem novas vulnerabilidades**. Tabela em `FINAL-AUDIT.md`.

## 8. Ajustes de desempenho

- N+1 em `PurchaseObligations` corrigido.
- Proteção contra _lazy loading_ fora de produção.
- Nenhum índice redundante no MySQL 8.4.
- Imagem do PDV em WebP (32 kB).

## 9. Alterações no banco

Nenhuma migration nova; nenhuma tabela, coluna ou dado removido. Itens que **aguardam autorização**:

- colunas de 2FA em `users`, vazias e herdadas do starter kit. Recomendo mantê-las até decidir se a 2FA será oferecida.

## 10. Testes executados

| Verificação                    | Resultado                                                                        |
| ------------------------------ | -------------------------------------------------------------------------------- |
| Regressão SQLite               | **589/589**, 5107 asserções, 0 ignorados                                         |
| Regressão MySQL 8.4.11         | **589/589**, 0 ignorados                                                         |
| Suíte com `preventLazyLoading` | 589/589 (após a correção)                                                        |
| `ModularityAuditTest`          | 15 testes, 236 asserções                                                         |
| PHPStan / Pint                 | 0 erros / aprovado                                                               |
| TypeScript / `vp check`        | sem erros / **0 avisos**                                                         |
| `npm run build`                | aprovado                                                                         |
| Build Docker (`app`, `web`)    | aprovado (262 MB / 79 MB)                                                        |
| Migrations                     | 39 aplicadas na base vazia de MySQL 8.4; nenhuma pendente no banco local         |
| Seeders                        | Produção: só o catálogo; local: os 10 seeders, repetíveis                        |
| Produção vazia                 | 9 módulos, 0 registros de negócio, páginas 200                                   |
| `production-check`             | Só falham os itens que dependem da implantação real (HTTPS, SMTP, cookie seguro) |
| Rastreamento local             | 424 requisições, 149 páginas com dados, 0 erros 500                              |

## 11. Estado do Git

- `main` = `origin/main` = `2099ae7`, sem alterações.
- Ramo local `omnichannel-12` com 2 commits, sem push.
- A OMNICHANNEL-12.1 está no diretório de trabalho, sem commit, para ser consolidada na próxima etapa.

## 12. Pendências reais

- **Implantação:**
    - domínio e HTTPS;
    - conta SMTP própria, com SPF, DKIM e DMARC;
    - `.env.production` e `APP_KEY` guardada em cofre;
    - backups com teste de restauração;
    - monitoramento de `/up`;
    - autorização expressa.
- **Comercial:**
    - valores mensais;
    - disponibilizar as aplicações para venda no RootAdmin (em produção começam fora da venda);
    - contato comercial e WhatsApp;
    - revisão jurídica dos termos.
- **Homologação:** Spedy (campos pendentes, IBS/CBS) e Efí (conta real, mTLS).
- **Decisão:** remover ou não as colunas de 2FA (aguardando autorização).
- **Ambiente local:** reiniciar o `vp dev` em execução, que ainda usa os arquivos pnpm antigos.

## 13. Parecer definitivo

**A plataforma está pronta para implantação** depois dos itens de infraestrutura do `PRODUCTION-CHECKLIST.md` e com autorização expressa. A auditoria não deixou resíduos de desenvolvimento expostos ao cliente nem funcionalidades fictícias apresentadas como operacionais. Nenhum módulo oficial foi removido, nenhum dado real foi excluído e nenhum teste útil foi eliminado.

**As integrações fiscais (Spedy) e financeiras (Efí) reais não estão liberadas.** A publicação da plataforma não as habilita: dependem de homologação com contas reais e de liberação por empresa.

O VetorFlex está preparado para a OMNICHANNEL-13, que não foi iniciada.
