# VETORFLEX-RELEASE-01 — Consolidação fiscal e auditoria de prontidão comercial

**Data:** 05/12/2026. **Escopo:** todo o VetorFlex (plataforma, nove aplicações, RootAdmin). Ambiente local; sem acesso à VPS, push, deploy, cobrança ou emissão fiscal real.

Esta auditoria parte das anteriores (`FINAL-AUDIT.md`, OMNICHANNEL-12.1, FISCAL-01 e FISCAL-02) e repete as verificações com o código atual. O checklist de publicação está em `VETORFLEX-CHECKLIST-PRODUCAO.md`.

## 1. Consolidação Git

| Item                               | Resultado                                                                                                                        |
| ---------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| Diff da FISCAL-02                  | Revisado; commit exclusivo `1dfbfc7` só com arquivos fiscais                                                                     |
| Cadastro sem verificação de e-mail | Preservado em commit próprio `f62d7f1`                                                                                           |
| `vetorflex-fiscal` × `main`        | `main` estava em `b436a12`, ancestral da branch fiscal: sem divergência nem conflito. Integrado por avanço rápido (fast-forward) |
| Push / deploy                      | Não realizados                                                                                                                   |
| Credenciais                        | Nenhum segredo, certificado ou `.env` nos commits; evidências sem dados sensíveis                                                |

Estado final do Git na seção 10.

## 2. Método

| Frente                        | Como                                                                                                                                                                       | Resultado                                                                                                                             |
| ----------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| Rotas e permissões (estático) | Leitura das 348 rotas: middleware de empresa, de módulo e de isolamento; controllers das rotas sem middleware de módulo                                                    | Nenhuma rota de aplicação sem autorização (seção 6)                                                                                   |
| Rastreamento no navegador     | Playwright: todas as páginas GET das aplicações habilitadas em 19 empresas de demonstração, mais rotas de registro (1º registro da empresa); 1440 px claro e 390 px escuro | 572 páginas por passada (1.144 aberturas); 0 erros 500, 0 rolagens horizontais, 0 imagens quebradas; 1 erro de JavaScript real (P-01) |
| Módulos não contratados       | Mesmo rastreamento: cada rota de aplicação **não** habilitada, por empresa                                                                                                 | 928 rotas bloqueadas (403) por passada; nenhuma rota de aplicação não contratada acessível                                            |
| Jornada do assinante          | Servidor isolado (e-mail em log, fila síncrona): página comercial → cadastro em 5 etapas → painel → teste encerrado; RootAdmin criando empresa                             | Seção 3                                                                                                                               |
| Telas principais              | 15 telas operacionais + jornada, em desktop/celular × claro/escuro                                                                                                         | `docs/evidencias/VETORFLEX-RELEASE-01/`                                                                                               |
| Regressão                     | Pest no SQLite e no **MySQL 8.4.13** (contêiner temporário, removido)                                                                                                      | Seção 9                                                                                                                               |
| Banco de produção             | MySQL 8.4 vazio em `APP_ENV=production`: migrate, seed, rollback das migrations fiscais                                                                                    | Seção 9                                                                                                                               |

## 3. Jornada do assinante

| Etapa                                 | Verificação                                                                                                                      | Situação                                                                                                                                                |
| ------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1. Página comercial                   | Capturas nas 4 variações; cardápio real, "sob consulta", 14 dias, contato                                                        | OK                                                                                                                                                      |
| 2. Cadastro da empresa                | Cadastro real no servidor isolado (Clientes, Vendas, Financeiro)                                                                 | OK                                                                                                                                                      |
| 3. Seleção dos módulos                | Dependências e valores recalculados no servidor; revisão                                                                         | OK                                                                                                                                                      |
| 4. Configuração inicial               | Painel com boas-vindas e "primeiros passos" por aplicação; roteiro fiscal nas configurações                                      | OK                                                                                                                                                      |
| 5. Teste de 14 dias                   | Faixa no painel                                                                                                                  | **Corrigido** (P-03): mostrava "restam 15 dias" no dia do cadastro                                                                                      |
| 6. Acesso ao painel                   | Direto após o cadastro, sem verificação de e-mail; e-mail de boas-vindas enviado (conferido no log)                              | OK                                                                                                                                                      |
| 7. Operação dos módulos               | Rastreamento de todas as telas + testes de integração                                                                            | OK                                                                                                                                                      |
| 8. Contratação, renovação e expiração | Teste encerrado: tela própria, dados consultáveis, gravação recusada pelo servidor; contratação e prorrogação pelo RootAdmin     | **Corrigido** (P-09): a recusa aparecia só como "Confira os campos destacados". **Lacuna** L-01: não há cobrança nem renovação automática da assinatura |
| 9. Suporte e ajuda                    | Não havia canal de ajuda na área logada                                                                                          | **Corrigido** (P-05): "Ajuda e suporte" no menu do usuário                                                                                              |
| 10. Gestão pelo RootAdmin             | Visão geral, empresas, catálogo, usuários, contatos, administradores, auditoria, pagamentos, fiscal, configurações (4 variações) | OK                                                                                                                                                      |
| Criação manual de empresa             | Formulário do RootAdmin com aplicações, responsável e teste                                                                      | OK; **melhorado** (P-06): identificador sugerido a partir do nome                                                                                       |

## 4. Inventário dos módulos

| Pedido no correio                                  | No VetorFlex                                              | Observação                                                                             |
| -------------------------------------------------- | --------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| Clientes e fornecedores                            | Clientes (`customers`); fornecedores em Compras           | Pessoa única compartilhada (`parties`)                                                 |
| Produtos e serviços                                | Produtos (`products`)                                     | Variações, categorias, marcas, unidades, importação                                    |
| Estoque e movimentações                            | Estoque (`inventory`)                                     | Depósitos, transferências, inventário, custos                                          |
| Compras                                            | Compras (`purchases`)                                     | Pedidos, recebimento, devoluções, compra rápida                                        |
| Vendas e orçamentos                                | Vendas (`sales`)                                          | Orçamentos, pedidos, entregas, devoluções                                              |
| PDV                                                | PDV (`pos`)                                               | Caixas, terminais, sessões, relatórios                                                 |
| Financeiro, contas a pagar/receber, fluxo de caixa | Financeiro (`finance`)                                    | Títulos, contas, transferências, conciliação, recorrências, fluxo de caixa, relatórios |
| Fiscal                                             | Documentos Fiscais (`fiscal`)                             | NF-e, NFC-e, NFS-e pela Spedy                                                          |
| BI modular                                         | Indicadores (`/bi/{módulo}`) e painel gerencial           | Só das aplicações habilitadas                                                          |
| Usuários e permissões                              | `/company/members`                                        | Permissões por módulo e usuário                                                        |
| Configurações                                      | Perfil, segurança, aparência; configurações por aplicação | —                                                                                      |
| RootAdmin                                          | `/rootadmin`                                              | Seção 3                                                                                |
| —                                                  | Pagamentos (`payments`)                                   | Pix pela Efí (fora da lista do correio, preservado)                                    |

Nenhum módulo foi criado. Lacunas na seção 7.

## 5. Integridade operacional

| Ponto                                    | Evidência                                                                                                                                                                                                                                                                                                                                                                                                                           |
| ---------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Venda × estoque                          | `SaleFulfillmentTest`, `StockIntegrationTest` (saída na entrega; repetição da chave não duplica)                                                                                                                                                                                                                                                                                                                                    |
| Venda × financeiro                       | `FinanceIntegrationTest`, `SalesModularityTest`                                                                                                                                                                                                                                                                                                                                                                                     |
| Cancelamento e reversão                  | 24 testes de cancelamento/estorno (vendas, compras, PDV, financeiro, estoque)                                                                                                                                                                                                                                                                                                                                                       |
| Compras × estoque                        | `PurchaseReceiptTest` ("a repeated receipt request does not duplicate stock entries")                                                                                                                                                                                                                                                                                                                                               |
| Recebimentos parciais e integrais        | 9 testes de parcial (compras, financeiro, vendas)                                                                                                                                                                                                                                                                                                                                                                                   |
| Emissão fiscal × operação                | O módulo fiscal só **lê** a venda, o atendimento do PDV ou o título (`FiscalOrigins`); nenhuma classe fiscal grava venda, estoque ou financeiro. Falha da Spedy não pode duplicar nada fora do documento fiscal                                                                                                                                                                                                                     |
| Duplicidade, concorrência e idempotência | 45 testes de idempotência/duplicidade e 13 de travas/concorrência                                                                                                                                                                                                                                                                                                                                                                   |
| Isolamento entre empresas                | `tenant.records` em todas as rotas com registro + verificação no controller (Clientes, Financeiro); 18 testes de isolamento                                                                                                                                                                                                                                                                                                         |
| Permissões no backend                    | Seção 6                                                                                                                                                                                                                                                                                                                                                                                                                             |
| BI × registros                           | 25 testes de indicadores calculados a partir dos registros                                                                                                                                                                                                                                                                                                                                                                          |
| BI × módulos ativos                      | Painel e `/bi/{módulo}` só com as aplicações habilitadas e permitidas (403 nas demais, testado em 6 composições e no rastreamento das 19 empresas). Blocos que leem outro módulo (compradores em Clientes, mais vendidos em Produtos) passam por `BiContext::integrates()`. O cache dos indicadores inclui módulos e permissões na chave. Teste novo: com vendas registradas e cache aquecido, desativar Vendas remove esses blocos |

## 6. Segurança e isolamento

- **Rotas das aplicações**: todas passam por `tenant` e pela permissão do módulo — no middleware (`module.permission`) ou no controller:
    - Financeiro: `FinanceController::authorizeFinance` (módulo habilitado + permissão), inclusive na busca e no cadastro simplificado de pessoas;
    - Clientes: `customerForCompany` (404 para pessoa que não é cliente da empresa);
    - Indicadores: seção só das aplicações acessíveis ao usuário (403 nas demais).
- **Gestão da empresa**: aplicações e membros só pelo proprietário/administrador. **RootAdmin**: todas as rotas com `root.admin`.
- **Rotas públicas**: cadastro e contato com limite; webhooks com assinatura e limite.
- **Banco de produção**: `migrate:fresh`/`rollback` bloqueados; seeders de demonstração recusados.
- **Risco aceito**: cadastro sem verificação de e-mail (decisão do responsável). Mitigado por limite por IP, e-mail de boas-vindas ao dono do endereço e verificação do responsável fiscal antes da produção fiscal.

## 7. Problemas e lacunas

Classificação: **crítico** (perda de dados, segurança ou operação parada), **alto** (função principal errada), **médio** (erro visível ou risco operacional), **baixo** (acabamento).

| ID   | Gravidade | Problema                                                                                                                                                                                                                   | Situação                                                                                                                                          |
| ---- | --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| P-01 | Médio     | PDV (tela do caixa): divergência entre o HTML do servidor e o do navegador. O selo "Online" lia `navigator.onLine`, que no Node existe sem `onLine`; o React descartava e recriava a tela inteira a cada abertura do caixa | Corrigido (`useSyncExternalStore`, servidor sempre "online")                                                                                      |
| P-02 | Médio     | Nenhum sinal de que o agendador e o worker estão rodando; sem eles, conciliação fiscal e de pagamentos, e-mails e avisos de teste param em silêncio                                                                        | Corrigido: `ProcessHeartbeat` no `production-check` e no RootAdmin fiscal                                                                         |
| P-03 | Baixo     | Teste de 14 dias aparecia como "restam 15 dias" no dia do cadastro (arredondamento de horas)                                                                                                                               | Corrigido: dias de calendário no fuso da empresa; "último dia"                                                                                    |
| P-04 | Baixo     | Documentação dizia que o cadastro exige verificação de e-mail (`COMMERCIAL.md`, `DEPLOYMENT.md`, `production-check`)                                                                                                       | Corrigido                                                                                                                                         |
| P-05 | Médio     | Área logada sem canal de ajuda                                                                                                                                                                                             | Corrigido: "Ajuda e suporte" (e-mail de contato configurado ou formulário público)                                                                |
| P-06 | Baixo     | RootAdmin: identificador da nova empresa obrigatório e em branco                                                                                                                                                           | Corrigido: sugerido a partir do nome                                                                                                              |
| P-07 | Baixo     | Documento fiscal mostrava ao assinante identificador de integração e hashes SHA-256                                                                                                                                        | Movidos para "Dados técnicos (para o suporte)", recolhido                                                                                         |
| P-08 | Baixo     | Ausência de contingência offline da NFC-e só mencionada no RootAdmin (com texto desatualizado sobre a carta de correção)                                                                                                   | Explícita nas configurações fiscais e corrigida no RootAdmin                                                                                      |
| P-09 | Médio     | Teste encerrado: ao gravar, o servidor recusava (dados protegidos), mas a tela só dizia "Confira os campos destacados", sem campo destacado nem motivo; o aviso de teste encerrado só aparecia no painel                   | Corrigido: aviso permanente em todas as telas da área logada (`tenant.blocksWrites`) e o motivo da recusa como notificação em qualquer formulário |

**Lacunas registradas (não implementadas, fora do escopo):**

| ID   | Lacuna                                                                                                                | Impacto                                            |
| ---- | --------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| L-01 | Cobrança, renovação e inadimplência da assinatura do VetorFlex: a contratação é registrada manualmente pelo RootAdmin | Processo comercial manual até existir cobrança     |
| L-02 | Central de ajuda/documentação para o assinante                                                                        | Suporte por e-mail ou formulário                   |
| L-03 | Homologação real Spedy e Efí                                                                                          | Fiscal e Pagamentos só como piloto acompanhado     |
| L-04 | Contingência offline da NFC-e                                                                                         | Sem conexão, a NFC-e não é emitida (a venda segue) |
| L-05 | Termos e privacidade sem revisão jurídica                                                                             | Bloqueia a publicação comercial                    |

## 8. UX/UI

- Rastreamento nas duas larguras e nos dois temas: nenhuma rolagem horizontal, imagem quebrada ou texto residual (`undefined`, `NaN`, _lorem ipsum_). Ocorrências esperadas: redirecionamentos de edição de documentos já finalizados para a visualização, `/assinatura` voltando ao painel fora do teste encerrado e consultas do PDV sem caixa aberto. Dois 404 vieram da seleção automática de registro (fornecedor tratado como cliente e item sem controle de estoque), comportamento correto.
- Estados vazios conferidos na empresa recém-criada (painel, clientes, vendas, financeiro): mensagem e ação para começar.
- Operações destrutivas com confirmação (exclusão de rascunho, cancelamentos, reenvio de inutilização com caixa de confirmação, bloqueio no RootAdmin com motivo).
- Nada de demonstração na área logada: as únicas menções a "demonstração" são as legendas das capturas da página comercial.
- Menus: só aplicações habilitadas e permitidas; RootAdmin separado.
- Limites: tabelas largas rolam dentro do quadro no celular (padrão do sistema); a validação nativa do navegador aparece no idioma do navegador.

## 9. Validação técnica

| Verificação                   | Resultado                                                                                                                                                                         |
| ----------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Suíte completa (SQLite)       | 665 testes, 6.225 asserções, todos aprovados (6 testes novos: dias do teste, sinal de vida (3), suporte e BI entre módulos; o teste de teste encerrado passou a conferir o aviso) |
| Suíte completa (MySQL 8.4.13) | 665 testes, 6.225 asserções, todos aprovados (código final)                                                                                                                       |
| PHPStan                       | 0 erros                                                                                                                                                                           |
| Pint                          | ok                                                                                                                                                                                |
| TypeScript (`tsc`)            | ok                                                                                                                                                                                |
| `npm run check`               | ok nos arquivos alterados; aviso de formatação em `docs/VETORFLEX-BI-01.md`, anterior e fora do escopo                                                                            |
| `npm run build`               | ok                                                                                                                                                                                |
| Migrations                    | Banco local: todas aplicadas. MySQL 8.4 vazio em produção: 41 migrations, 9 módulos, 0 usuários/empresas; migrations fiscais desfazem e refazem                                   |
| `git diff --check`            | ok                                                                                                                                                                                |

## 10. Estado final

- Branch `main` (local), 4 commits à frente de `origin/main`, **sem push**:
    - `34eed57` VETORFLEX-FISCAL-01;
    - `1dfbfc7` VETORFLEX-FISCAL-02;
    - `f62d7f1` Cadastro sem verificação obrigatória de e-mail.
- Commit local da RELEASE-01 (correções P-01 a P-09, testes, documentos e evidências) na `main`, sem push.
- Branch `vetorflex-fiscal` (aponta para `1dfbfc7`) pode ser removida; `omnichannel-12` mantida.
- Migrations novas desde a última publicação: `2026_12_05_100000_add_fiscal_corrections_and_disablements` e `2026_12_05_110000_fiscal_homologation_readiness`.

- **Banco local** (desenvolvimento): migrations da FISCAL-01/02 aplicadas (com backups em `../vetorflex-backups/2026-12-05-fiscal-02/`). Dados criados nesta etapa: "Empresa Jornada Release" (cadastro público de teste, com o teste encerrado de propósito) e "Empresa Criada Pelo RootAdmin" (convite), ambas com e-mails `@exemplo.test` e mensagens só no log. O usuário root temporário das capturas foi excluído.
- **Bloqueios para publicar**: autorização; revisão jurídica (L-05); homologações reais (L-03); `APP_KEY` em cofre; itens manuais do checklist.

## 11. Matriz de prontidão por módulo

Técnica = código, testes e integrações; Operacional = uso diário por um pequeno empresário; Visual = telas nas duas larguras e temas; Comercial = pode ser vendido hoje.

| Módulo                               | Técnica                      | Operacional                                    | Visual | Comercial                           |
| ------------------------------------ | ---------------------------- | ---------------------------------------------- | ------ | ----------------------------------- |
| Clientes                             | Pronto                       | Pronto                                         | Pronto | Pronto                              |
| Produtos                             | Pronto                       | Pronto                                         | Pronto | Pronto                              |
| Estoque                              | Pronto                       | Pronto                                         | Pronto | Pronto                              |
| Compras                              | Pronto                       | Pronto                                         | Pronto | Pronto                              |
| Vendas e orçamentos                  | Pronto                       | Pronto                                         | Pronto | Pronto                              |
| PDV                                  | Pronto (P-01 corrigido)      | Pronto; NFC-e sem contingência offline         | Pronto | Pronto (sem NFC-e)                  |
| Financeiro                           | Pronto                       | Pronto                                         | Pronto | Pronto                              |
| Pagamentos (Pix Efí)                 | Pronto com provedor simulado | Depende da homologação Efí                     | Pronto | Piloto acompanhado                  |
| Documentos Fiscais                   | Pronto para homologação      | Depende de contador, certificado e homologação | Pronto | Piloto acompanhado                  |
| Indicadores (BI)                     | Pronto                       | Pronto                                         | Pronto | Incluído nas aplicações             |
| Usuários e permissões                | Pronto                       | Pronto                                         | Pronto | Incluído                            |
| Plataforma (cadastro, teste, painel) | Pronto                       | Pronto; contratação manual (L-01)              | Pronto | Pronto após revisão jurídica (L-05) |
| RootAdmin                            | Pronto                       | Pronto                                         | Pronto | —                                   |

## 12. Parecer de prontidão comercial

**O VetorFlex está pronto para operação comercial** nas aplicações de gestão, com dois pré-requisitos que não são de código: autorização de publicação e revisão jurídica dos termos e da política de privacidade (L-05). Nenhum problema crítico ou alto ficou aberto; os nove encontrados foram corrigidos e cobertos por teste ou evidência.

**Liberáveis agora** (técnica, operação e telas validadas; sem dependência externa):

- Clientes, Produtos, Estoque, Compras, Vendas e orçamentos, Financeiro (contas a pagar/receber e fluxo de caixa);
- PDV, **sem NFC-e** (a venda funciona; o documento fiscal fica para depois da homologação);
- Indicadores (BI), Usuários e permissões, cadastro com teste de 14 dias e RootAdmin.

**Dependem de homologação externa** (vender só como piloto acompanhado, sem emissão ou cobrança real até lá):

- **Documentos Fiscais (NF-e, NFC-e, NFS-e)**: homologação real na Spedy por modalidade, certificado do cliente, tributação e IBS/CBS confirmados pelo contador (`FISCAL-HOMOLOGACAO-SPEDY.md`). A produção fica bloqueada por tipo até lá. A NFC-e não terá contingência offline.
- **Pagamentos (Pix Efí)**: conta real em homologação, mTLS e webhook (`PAYMENTS.md`).

**Ressalvas operacionais** (não bloqueiam): contratação e renovação da assinatura manuais pelo RootAdmin (L-01); ajuda por e-mail/formulário, sem central de ajuda (L-02); agendador e worker precisam aparecer como ativos no `production-check` após a publicação.
