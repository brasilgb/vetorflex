# Auditoria final — VetorFlex (OMNICHANNEL-12.1)

Auditoria realizada em 28/11/2026, antes da implantação em produção. Cada item indica **como** foi verificado. O que não pôde ser verificado está declarado como tal.

## 1. Escopo e método

| Frente          | Método                                                                                       | Evidência                                                                                                                                                                                         |
| --------------- | -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Regressão       | Pest no SQLite e no MySQL 8.4.11                                                             | **589/589 aprovados** nos dois, 5107 asserções, **0 ignorados**                                                                                                                                   |
| N+1             | Suíte inteira com `Model::preventLazyLoading(true)`                                          | 1 caso encontrado e corrigido; depois, 589/589                                                                                                                                                    |
| Modularidade    | `ModularityAuditTest`: 10 composições + desativação e reativação                             | 15 testes, 236 asserções, aprovados                                                                                                                                                               |
| Telas quebradas | Rastreamento de todas as rotas GET sem parâmetro                                             | Teste: módulos (todas as aplicações), RootAdmin e páginas públicas sem erros. Banco local com dados: 424 requisições em 4 empresas, 149 páginas 200, 275 respostas 403 esperadas, **0 erros 500** |
| Produção vazia  | Imagem de produção + MySQL 8.4 novo + usuário dedicado: `migrate --force`, `db:seed --force` | 9 módulos, 0 usuários, 0 empresas, 0 registros comerciais; seeder de demonstração recusado                                                                                                        |
| Visual          | Playwright em 1440 × 900 e 390 × 844 nas telas alteradas                                     | Nenhuma rolagem horizontal, imagem quebrada ou erro de console                                                                                                                                    |
| Código morto    | Grafo de importações (frontend) e referências de classes (backend)                           | Ver `CLEANUP-INVENTORY.md`                                                                                                                                                                        |
| Banco           | Tabelas × modelos; índices redundantes pelo `information_schema`                             | Nenhuma tabela sem uso; nenhum índice redundante                                                                                                                                                  |

## 2. Catálogo de módulos

- **Oficiais e presentes:** Clientes, Produtos, Estoque, Compras, Vendas, PDV, Financeiro, Pagamentos e Documentos Fiscais.
    - Todos implementados 1.0.0, sem dependências declaradas; cada um funciona sozinho.
    - As integrações são opcionais e só atuam quando o outro módulo está habilitado.
- **Itens fora da lista oficial:** nenhum módulo fictício, de teste, duplicado ou abandonado, no código ou nos bancos (local e produção simulada).
    - Módulos fictícios existem só dentro dos testes.
    - Nenhuma dependência inexistente, nenhum vínculo órfão e nenhuma permissão de módulo removido.
- **Funções fictícias encontradas:**
    - as origens de venda "Loja virtual" e "Integração" apareciam no filtro de vendas sem existirem no produto. Foram removidas;
    - não há integração de e-commerce.
- **Pagamentos e Documentos Fiscais** foram preservados, com a liberação real dependente de homologação.

## 3. Separação entre ambientes

- Em produção, `db:seed` cria só o catálogo e os provedores (indisponíveis). Isso foi verificado na base vazia: nenhuma empresa, cliente, produto, venda, título, documento fiscal ou usuário.
- Os nove seeders de demonstração recusam execução fora de `local`/`testing`. Verificado com `--class=CustomerDemoSeeder --force` em produção: a execução foi ignorada.
- Não há RootAdmin com senha padrão: o único caminho é `rootadmin:create`, com senha digitada.
- As ferramentas de desenvolvimento (Boost, Pail, Sail, Faker, Pint, PHPStan e Pest) ficam fora da imagem de produção (`--no-dev`).

## 4. Auditoria funcional por aplicação

Base de evidência:

- testes de cada módulo (cadastro, consulta, edição, inativação ou cancelamento, filtros, pesquisa, paginação, relatórios, exportação, permissões, validações e isolamento entre empresas);
- rastreamento das páginas;
- jornadas no navegador: cadastro público completo, PDV com abertura de caixa e venda em andamento, e ficha de cliente.

| Aplicação          | Cobertura automatizada (arquivos)                                                                                                 | Jornada no navegador                     | Situação                                         |
| ------------------ | --------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------- | ------------------------------------------------ |
| Clientes           | `CustomerManagementTest` (permissões sensíveis e de crédito, endereços, contatos, importação e exportação, isolamento)            | Lista e ficha (12, 12.1)                 | OK                                               |
| Produtos           | `ProductCatalogTest`, `ProductManagementTest`, `ProductVariantTest`, `ProductImageTest`, `ProductImportTest`, `ProductExportTest` | Páginas rastreadas                       | OK                                               |
| Estoque            | `StockModuleTest`, `StockCountTest`, `StockIntegrationTest`, `InventoryMovementTest`, `StockDemoSeederTest`                       | Páginas rastreadas                       | OK                                               |
| Compras            | `PurchaseOrderTest`, `PurchaseReceiptTest`, `PurchaseCostingTest`, `PurchaseIndicatorsTest`, `SupplierManagementTest`             | Páginas rastreadas                       | OK; N+1 na integração com o Financeiro corrigido |
| Vendas             | `SaleOrderTest`, `SaleQuoteTest`, `SaleFulfillmentTest`, `SalesIndicatorsTest`, `SalesModularityTest`, `SalesPagesTest`           | Filtro de pedidos (12.1)                 | OK; origens fictícias removidas                  |
| PDV                | `PosCheckoutTest`, `PosCashSessionTest`, `PosIntegrationTest`, `PosPagesTest`                                                     | Abertura de caixa e carrinho com 3 itens | OK                                               |
| Financeiro         | `FinanceTitleTest`, `FinanceCashTest`, `FinanceIntegrationTest`, `FinancePagesTest`                                               | Páginas rastreadas                       | OK                                               |
| Pagamentos         | `PaymentChargeTest`, `PaymentIntegrationTest`, `PaymentsDemoSeederTest`                                                           | Páginas rastreadas                       | OK (provedor simulado; sem cobrança real)        |
| Documentos fiscais | `FiscalDocumentTest`, `FiscalDemoSeederTest`                                                                                      | Páginas rastreadas                       | OK (provedor simulado; sem emissão real)         |

**Limites declarados:**

- Botões sem ação e "telas que não persistem" foram verificados pelos testes de gravação de cada módulo e pelas jornadas acima. Não houve teste manual clique a clique de todos os botões de todas as telas.
- O comportamento em celular foi verificado visualmente nas telas da página comercial, do acesso, do painel e do PDV (12 e 12.1) e no rastreamento de rolagem horizontal da etapa 12. As tabelas extensas dos relatórios não foram inspecionadas uma a uma no celular.

## 5. Arquitetura modular

Matriz (`ModularityAuditTest`). Para cada composição: o menu (`tenant.modules`) e o painel listam só as aplicações contratadas; a página inicial das contratadas abre (< 400); as demais respondem **403** por URL direta.

| Composição                                            | Resultado                                     |
| ----------------------------------------------------- | --------------------------------------------- |
| Somente Clientes                                      | OK                                            |
| Somente Produtos                                      | OK                                            |
| Produtos + Estoque                                    | OK                                            |
| Produtos + Compras                                    | OK                                            |
| Clientes + Produtos + Vendas                          | OK                                            |
| PDV (composição mínima: não há dependência declarada) | OK                                            |
| Somente Financeiro                                    | OK                                            |
| Somente Pagamentos                                    | OK                                            |
| Somente Documentos Fiscais                            | OK                                            |
| Todas                                                 | OK, e todas as páginas GET abrem sem erro 500 |

Verificações adicionais:

- Desativar Clientes bloqueia `/customers`, tira o módulo do menu e mantém Vendas; os dados permanecem. Ao reativar, o mesmo cliente volta sem duplicar papéis.
- Todas as rotas GET de 8 módulos ficam bloqueadas (403) para uma empresa só com Clientes.
- **Sem duplicação de estoque ou financeiro:** coberto pelos testes de integração existentes (idempotência das movimentações e dos títulos: `StockIntegrationTest`, `FinanceIntegrationTest`, `PosIntegrationTest`, `PaymentIntegrationTest`).
- O monólito modular Laravel foi preservado.

## 6. Página comercial

- **Removido ou corrigido nesta etapa:**
    - Na base de produção vazia (nenhuma aplicação à venda), o hero e a chamada final ofereciam "14 dias grátis" e o cadastro, que ainda não está aberto. Agora levam ao contato comercial.
    - A captura do PDV mostrava só dois terminais; foi substituída por uma venda real em andamento.
- **Conferido:** logotipo, favicon, menu responsivo, imagens (nenhuma quebrada), cardápio vindo do catálogo, dependências, valores ("sob consulta" quando não configurados), 14 dias, perguntas frequentes, contato, WhatsApp (só com número configurado), rodapé, termos, privacidade e SEO.
- Não há _lorem ipsum_, links `#`, depoimentos ou números inventados, nem resíduos do Laravel (busca no código e capturas).
- **Limite:** o link "Começar grátis" do cabeçalho continua visível sem aplicações à venda. Ele leva ao cadastro, que mostra "disponível assim que as aplicações forem liberadas".

## 7. Autenticação e cadastro

- **Corrigido:** `GET /user/confirm-password` respondia **500** (rota do Fortify sem tela). Recebeu a tela `auth/confirm-password` com a identidade da marca.
- **Conferido** (testes das etapas 11, 12 e 12.1):
    - validações em português;
    - etapa correta ao voltar com erro;
    - idempotência do cadastro (mesma chave não duplica);
    - provisionamento transacional, com nova tentativa segura e sem empresa órfã (`RegistrationTest`);
    - seleção preservada até o cadastro;
    - convite;
    - telas de empresa suspensa e de teste encerrado.
- **Sessões:** em produção, `SESSION_SECURE_COOKIE` e `SESSION_ENCRYPT`, conferidos pelo `production-check`; proxies confiáveis para HTTPS.

## 8. Painel do assinante

- Indicadores calculados a partir do banco (`SubscriberOverview`) e só das aplicações habilitadas: nada fictício.
- Menus e cartões fiscais e financeiros só aparecem com o módulo habilitado (matriz da seção 5).
- Não há WhatsApp na área privada: o componente só é usado em `welcome` e `public-shell`.
- **Tela de segurança:** os resíduos da autenticação em duas etapas foram removidos e a mensagem de confirmação está em português.

## 9. RootAdmin

- A visão geral mostra só contagens reais e declara que os indicadores de faturamento não existem.
- O valor mensal das empresas aparece como **"referência"** (soma dos preços configurados), nunca como receita.
- Configurações da plataforma em modo consulta, sem exibir segredos.
- Todas as páginas GET do RootAdmin abrem sem erro (rastreamento).
- **Usuário comum:** recebe sempre 403, sem enumerar identificadores (corrigido na etapa 12 e testado no MySQL 8.4).

## 10. Segurança

| Tema                                     | Verificação                                                                                                                                             | Resultado |
| ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- |
| Acesso entre empresas                    | Middleware `tenant.records` (todo modelo da rota pertence à empresa ativa) + testes de isolamento                                                       | OK        |
| Escalada de privilégios                  | `module.permission`, `root.admin` antes do vínculo de modelos, testes de permissões por membro                                                          | OK        |
| Manipulação de identificadores e valores | Preços e totais recalculados no servidor (`ApplicationCatalog::quote`, testes)                                                                          | OK        |
| Módulos não contratados                  | Matriz de modularidade (403 em todas as rotas)                                                                                                          | OK        |
| Upload e download                        | Anexos do Financeiro, imagens de produto e XML/PDF fiscais só pelos controladores com escopo de empresa; **rota genérica `/storage/{path}` desativada** | Corrigido |
| XSS                                      | Nenhum `dangerouslySetInnerHTML`; o único `{!! !!}` é o JSON-LD com `JSON_HEX_TAG`                                                                      | OK        |
| SQL Injection                            | Trechos `Raw` revisados: só expressões fixas ou nomes de coluna internos, sem entrada do usuário                                                        | OK        |
| CSRF                                     | Middleware padrão; exceções só nos webhooks, autenticados por token ou assinatura                                                                       | OK        |
| Rate limiting                            | Login 5/min, cadastro 5/min, revisão 60/min, contato 10/h, webhooks com limite                                                                          | OK        |
| Senha e links assinados                  | Fortify; proxies confiáveis para HTTPS (teste com origem pública ignorada)                                                                              | OK        |
| Credenciais                              | `encrypted` / `encrypted:array` (Efí, Spedy, CSC); nunca exibidas                                                                                       | OK        |
| Logs e erros                             | Nenhum `Log::debug`/`info` com dados; páginas de erro sem detalhes com `APP_DEBUG=false`                                                                | OK        |
| `APP_KEY`                                | O entrypoint recusa iniciar sem ela; o checklist exige cópia em cofre                                                                                   | OK        |

## 11. Infraestrutura e dependências

- **npm como único gerenciador:**
    - a causa das reinstalações com pnpm era o `pnpm-workspace.yaml` do starter kit, detectado pelo `vp`, e foi removido;
    - `packageManager: npm@11.18.0`;
    - 5 dependências Radix sem uso removidas.
- **Docker:**
    - imagens `app` (262 MB) e `web` (79 MB) reconstruídas;
    - pilha app, web, worker, scheduler e redis _healthy_;
    - primeira implantação simulada numa base vazia de MySQL 8.4, com usuário dedicado de privilégios restritos.
- **`production-check` na simulação:** passaram ambiente, depuração, `APP_KEY`, MySQL 8.4, migrations, Redis, fila, cache, sessão criptografada e armazenamento. Falharam só os itens que dependem da implantação real (HTTPS, SMTP, remetente e cookie seguro), como esperado num ambiente local.

## 12. Fiscal e pagamentos

- Spedy e Efí preservadas: disponibilidade por empresa, credenciais criptografadas, permissões, idempotência, webhooks, processamento assíncrono e conciliação, cobertos pelos testes das etapas 9 e 10, todos aprovados.
- Bloqueios de produção mantidos:
    - a emissão real exige liberação por empresa no RootAdmin;
    - os provedores começam indisponíveis.
- Nenhuma emissão ou cobrança real foi feita.
- A **cobrança das assinaturas do VetorFlex** (contratação registrada manualmente pelo RootAdmin, sem cobrança automática) é separada dos **recebimentos dos assinantes** pelo módulo Pagamentos, que usa a conta Efí de cada empresa.

## 13. Parecer

**Plataforma: pronta para implantação**, condicionada aos itens de infraestrutura do `PRODUCTION-CHECKLIST.md`:

- domínio e HTTPS;
- SMTP real;
- `APP_KEY` guardada em cofre;
- backups;
- `production-check` sem falhas;
- autorização expressa.

A auditoria não encontrou resíduos de desenvolvimento expostos ao cliente nem funcionalidades fictícias apresentadas como operacionais.

**Integrações fiscais e financeiras reais: não liberadas.** Dependem de homologação com contas reais e de liberação por empresa.
