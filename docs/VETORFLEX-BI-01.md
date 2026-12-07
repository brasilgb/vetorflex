# VETORFLEX-BI-01 — Business Intelligence modular

**Data:** 29/11/2026. **Ambiente:** desenvolvimento local (`gateway/vetorflex/`). Sem deploy e sem push.

## 1. Diagnóstico inicial

**Git**

- `main` limpo em `bb44c23`.
- Os ajustes posteriores à implantação já estavam commitados (`df4eadb`, `c51eead`, `bb44c23`) e foram preservados:
    - cadastro de administradores pelo painel;
    - política de senha de 8 caracteres;
    - e-mail com ícone;
    - submenus e menu da conta no topo;
    - cadastro de usuários da empresa;
    - cadastro completo de clientes;
    - listagens em tabela com paginação.

**Correio**

- Mudou de OMNICHANNEL-12.1 (`0db7f2184dbe…`) para VETORFLEX-BI-01 (`f1681cc5b2da…`).

**Módulos implementados**

- Os 9 do catálogo: Clientes, Produtos, Estoque, Compras, Vendas, PDV, Financeiro, Pagamentos e Fiscal.
- Nenhum módulo foi criado para atender ao BI.

**O que já existia e foi reaproveitado**

| Recurso                         | Uso no BI                                                                    |
| ------------------------------- | ---------------------------------------------------------------------------- |
| `SaleIndicators` (Vendas)       | Valor vendido, ticket, conversão, rankings, margem                           |
| `PurchaseIndicators` (Compras)  | Pedidos, valores, fornecedores, produtos, variação de custo                  |
| `ProductIndicators` (Produtos)  | Ativos, reposição, sem estoque, valor pelo custo cadastrado                  |
| `StockReports` (Estoque)        | Saldo, abaixo do mínimo, sem movimentação, valor pelo custo médio, depósitos |
| `PosReports` (PDV)              | Resumo de vendas, cancelamentos, devoluções, divergência                     |
| `FinanceDashboard` (Financeiro) | Realizado, previsto, vencidos, projeção, categorias, vencimentos             |
| `ChargeQueries` (Pagamentos)    | Recebido, emitidas, pagas, taxa, vencidas, formas, origens                   |
| `FiscalQueries` (Fiscal)        | Autorizados, pendentes, rejeitados, situação                                 |

**Lacunas encontradas**

- O painel inicial mostrava só contagens do mês.
- Clientes e Produtos não tinham visão gerencial.
- Não havia filtro de período, comparação com o período anterior nem alertas consolidados.
- **Defeito corrigido:** o resumo das aplicações no painel mostrava números de módulos (por exemplo, "contas a receber em aberto") a qualquer membro da empresa, sem conferir a permissão individual. Agora cada aplicação só mostra números a quem pode ver os indicadores dela.
- Não havia biblioteca de gráficos. Os gráficos foram feitos em SVG próprio, sem nova dependência.

## 2. Arquitetura adotada

```
app/Modules/Core/Bi/              infraestrutura central (não conhece nenhum módulo)
  BiProvider     contrato: módulo, título, permissão exigida, página do módulo, section(BiContext)
  BiContext      empresa + período + módulos habilitados + permissões efetivas do usuário
  BiPeriod       atalhos, período personalizado, período anterior de mesma extensão, intervalos do gráfico
  BiSection      formato da seção: indicadores, séries, rankings, alertas, notas, estado vazio
  BiSeries       agregação por intervalo no banco (data ou data e hora em UTC → dia/mês no fuso da empresa)
  BiRegistry     providers registrados (tag `bi.providers` no AppServiceProvider)
  BiService      filtra por módulo habilitado + permissão, ordena pelo catálogo, cache por seção

app/Modules/<Módulo>/Bi/<Módulo>BiProvider.php   um provider por módulo, dono dos seus indicadores
app/Http/Controllers/Bi/BiController.php         /bi/{módulo} (visão completa) e /bi/refresh
app/Http/Controllers/DashboardController.php     painel: seções resumidas + período
```

**Regras de modularidade**

- Um provider só é chamado quando o módulo está habilitado para a empresa e o usuário tem a permissão de leitura dos indicadores dele.
- Assim, nenhuma tabela de módulo indisponível é consultada.
- Indicadores que cruzam módulos usam `BiContext::integrates(módulo, permissão)`, que exige o outro módulo habilitado e a permissão do usuário nele. Exemplos:
    - Clientes usa Vendas para recorrência, ranking e clientes sem comprar;
    - Produtos usa Vendas para os mais vendidos;
    - Vendas usa Clientes para os links dos clientes.
- Sem o outro módulo, o provider mostra uma nota explicando o que aparece quando ele estiver disponível. Não há acoplamento obrigatório.

**Acesso**

- `/bi/{módulo}` responde 403 para módulo desabilitado ou sem permissão, inclusive por URL direta, e 404 para módulo inexistente.
- O menu ganhou **Indicadores**, com submenu das aplicações que o usuário pode ver.

**Cache**

- A chave de cada seção combina:
    - versão do formato;
    - empresa;
    - versão da empresa;
    - módulo;
    - período;
    - _hash_ dos módulos habilitados e das permissões do usuário.
- Por isso, nenhum resultado é reaproveitado entre empresas ou entre usuários com acessos diferentes.
- Habilitar ou desabilitar um módulo muda a chave.
- O TTL é de 5 minutos.
- **Atualizar dados** (`POST /bi/refresh`, limitado a 20 por minuto) troca a versão da empresa e recalcula na hora.
- Usa o store padrão: Redis em produção (`compose.production.yaml`) e banco no ambiente local.

**Período**

| Atalho              | Período           | Comparado com                                                      |
| ------------------- | ----------------- | ------------------------------------------------------------------ |
| Hoje                | o dia             | ontem                                                              |
| Ontem               | o dia             | anteontem                                                          |
| Últimos 7 / 30 dias | a janela até hoje | a janela anterior de mesmo tamanho                                 |
| Mês atual           | dia 1 até hoje    | o mesmo intervalo de dias do mês anterior (limitado ao fim do mês) |
| Mês anterior        | o mês inteiro     | o mês que o antecede                                               |
| Ano atual           | 1º/jan até hoje   | o mesmo intervalo do ano anterior                                  |
| Personalizado       | até 3 anos        | a janela imediatamente anterior de mesmo tamanho                   |

- Até 62 dias, o gráfico é diário; acima disso, mensal.
- As datas seguem o fuso da empresa. Colunas de data e hora (gravadas em UTC) são convertidas antes do agrupamento.

## 3. Indicadores por módulo

Notação usada nas tabelas:

- **(ant.)**: comparado com o período anterior.
- **(perm.)**: exige uma permissão adicional.

### Clientes (`customers.view`)

| Indicador                                 | Fórmula e fonte                                                     |
| ----------------------------------------- | ------------------------------------------------------------------- |
| Clientes na carteira (ant.)               | Vínculos `party_roles.role = customer` criados até o fim do período |
| Novos clientes (ant.)                     | Vínculos de cliente criados no período (`party_roles.created_at`)   |
| Ativos / inativos                         | `parties.is_active` dos clientes                                    |
| Gráfico                                   | Novos clientes por dia/mês                                          |
| Com Vendas: clientes que compraram (ant.) | Clientes distintos em vendas efetivas do período                    |
| Com Vendas: recorrência (ant.)            | Clientes com mais de uma venda ÷ clientes que compraram             |
| Com Vendas: ranking                       | Clientes por valor vendido                                          |
| Alerta                                    | Compraram no último ano, mas não compram há mais de 90 dias         |

### Produtos (`products.view`)

| Indicador                                                        | Fórmula e fonte                                                       |
| ---------------------------------------------------------------- | --------------------------------------------------------------------- |
| Ativos / inativos                                                | `products.is_active`                                                  |
| Novos no período (ant.)                                          | `products.created_at`                                                 |
| Composição do catálogo                                           | Ativos por tipo (simples, com variações, serviço)                     |
| Por categoria                                                    | Ativos por categoria (top 8, inclui "Sem categoria")                  |
| Abaixo do mínimo / sem estoque (perm. `products.view_inventory`) | Escopos existentes do catálogo                                        |
| Valor em estoque (perm. `products.view_cost`)                    | Saldo × custo cadastrado. Itens sem custo ficam fora e são informados |
| Com Vendas: mais vendidos                                        | Itens de vendas efetivas por valor                                    |
| Alerta                                                           | Produtos abaixo do estoque mínimo                                     |

### Estoque (`inventory.view`)

Transferências entre depósitos ficam fora de entradas e saídas.

| Indicador                                        | Fórmula e fonte                                                                                 |
| ------------------------------------------------ | ----------------------------------------------------------------------------------------------- |
| Itens com saldo / sem estoque / abaixo do mínimo | `StockReports::dashboard`                                                                       |
| Sem movimentação há 90 dias                      | Itens com saldo cuja última movimentação é mais antiga que 90 dias                              |
| Entradas / saídas (ant.)                         | Soma das quantidades positivas / negativas de `inventory_movements`                             |
| Giro no período                                  | Saídas do período ÷ saldo atual em estoque. Nulo sem saldo ou sem saídas                        |
| Valor em estoque (perm. `inventory.view_cost`)   | Saldo × custo médio. Itens sem custo ficam fora e são informados                                |
| Gráfico                                          | Entradas e saídas por intervalo                                                                 |
| Por depósito                                     | Itens com saldo em cada depósito                                                                |
| Maiores saídas                                   | Por valor de custo (com permissão de custo) ou por quantidade                                   |
| Curva ABC                                        | Saídas ordenadas: A até 80% do acumulado, B até 95%, C o restante. Aparece com 10 itens ou mais |
| Alertas                                          | Abaixo do mínimo; sem movimentação                                                              |

### Compras (`purchases.view`)

| Indicador                                           | Fórmula e fonte                                                               |
| --------------------------------------------------- | ----------------------------------------------------------------------------- |
| Pedidos de compra (ant.)                            | Pedidos efetivos (confirmado, recebido parcial, recebido) pela data do pedido |
| Em aberto / atrasados                               | Escopos `pending` e `late` existentes                                         |
| Total comprado (ant.) (perm. `purchases.view_cost`) | Soma dos pedidos efetivos                                                     |
| Recebido / devolvido (perm. `purchases.view_cost`)  | Recebimentos confirmados / devoluções no período                              |
| Gráfico                                             | Valor comprado (com permissão de custo) ou quantidade de pedidos              |
| Rankings                                            | Fornecedores e produtos mais comprados                                        |
| Variação de custo                                   | Último custo de aquisição do período comparado ao anterior                    |
| Alertas                                             | Pedidos atrasados; aumento de custo de 10% ou mais                            |

### Vendas (`sales.view_indicators`)

| Indicador                                | Fórmula e fonte                                                                                                          |
| ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Valor vendido (ant.)                     | Soma das vendas efetivas (confirmada em diante; sem rascunho e canceladas) pela data da venda. **Não é valor recebido**  |
| Vendas (ant.) / ticket médio (ant.)      | Quantidade / valor ÷ quantidade                                                                                          |
| Devoluções                               | `sale_returns.total_value` no período                                                                                    |
| Cancelamentos (ant.)                     | Vendas canceladas pela data da venda                                                                                     |
| A atender                                | Vendas confirmadas ou parcialmente atendidas                                                                             |
| Conversão de orçamentos                  | Convertidos ÷ emitidos no período                                                                                        |
| Margem bruta (perm. `sales.view_margin`) | Receita dos atendimentos menos o custo histórico, descontadas as devoluções. Itens sem custo ficam fora e são informados |
| Rankings                                 | Produtos, clientes e vendedores (este quando houver mais de um)                                                          |
| Alerta                                   | Queda de 20% ou mais em relação ao período anterior                                                                      |

### PDV (`pos.view_reports`)

| Indicador                                 | Fórmula e fonte                                                             |
| ----------------------------------------- | --------------------------------------------------------------------------- |
| Vendido no caixa / vendas / ticket (ant.) | Vendas concluídas pela data de conclusão (`PosReports::summary`)            |
| Cancelamentos / devolvido (ant.)          | Do mesmo resumo                                                             |
| Divergência de caixa                      | Soma das diferenças entre o contado e o esperado nos fechamentos            |
| Caixas abertos agora                      | Sessões abertas                                                             |
| Rankings                                  | Por operador; formas de pagamento; horários de maior movimento (hora local) |

### Financeiro (`finance.view_dashboard`)

Realizado, previsto e vencido nunca são somados entre si nem com o faturamento de Vendas.

| Indicador                  | Fórmula e fonte                                                                 |
| -------------------------- | ------------------------------------------------------------------------------- |
| Recebido / pago (ant.)     | Baixas efetivas no período, descontados os estornos                             |
| Resultado realizado (ant.) | Recebido − pago                                                                 |
| Saldo disponível           | Saldo das contas ativas                                                         |
| A receber / a pagar        | Saldo aberto dos títulos pendentes ou parciais                                  |
| Vencidos                   | Aberto com vencimento passado                                                   |
| Inadimplência              | Recebíveis vencidos ÷ total a receber em aberto                                 |
| Gráfico                    | Recebido e pago por intervalo                                                   |
| Rankings                   | Despesas pagas por categoria; projeção semanal de 30 dias; próximos vencimentos |
| Alertas                    | Vencidos a receber e a pagar; vencimentos nos próximos 7 dias                   |

Os links para títulos só aparecem a quem tem permissão de vê-los.

### Pagamentos (`payments.view`)

| Indicador                                   | Fórmula e fonte                                                                                        |
| ------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| Recebido por cobranças (ant.)               | Transações confirmadas pelo provedor, descontados os estornos. Não inclui baixas manuais do Financeiro |
| Emitidas / pagas (ant.) / taxa de pagamento | `ChargeQueries::dashboard`                                                                             |
| Em aberto / vencidas / tarifas              | Do mesmo serviço                                                                                       |
| Rankings                                    | Recebido por forma de pagamento e por origem                                                           |
| Alertas                                     | Cobranças vencidas; falhas de cobrança ou de notificação                                               |

### Fiscal (`fiscal.view`)

| Indicador                                  | Fórmula e fonte                                                     |
| ------------------------------------------ | ------------------------------------------------------------------- |
| Documentos e valor autorizados (ant.)      | Autorizados pela data de emissão                                    |
| Em processamento / rejeitados ou denegados | Situação atual, sem filtro de período                               |
| Por situação                               | Contagem de todos os documentos por situação                        |
| Alertas                                    | Rejeitados ou denegados; aguardando retorno da SEFAZ ou do provedor |

**Vendas e PDV:** as vendas do PDV também geram vendas em Vendas (`pos_sales.sale_order_id`). Por isso os dois aparecem em seções separadas e nunca são somados.

### RootAdmin (plataforma)

Novo bloco **Assinaturas da plataforma**, separado dos números operacionais dos assinantes:

| Indicador                                              | Fórmula e fonte                                                                                                                                            |
| ------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Em período de teste                                    | Situação `trial` com o fim do teste no futuro                                                                                                              |
| Assinaturas contratadas                                | Situação `active`                                                                                                                                          |
| Conversão de testes                                    | Empresas que contrataram depois do teste ÷ testes concluídos (contratados + expirados)                                                                     |
| Receita recorrente estimada                            | Soma dos preços mensais do catálogo dos módulos ativos das empresas contratadas. Só aparece com preços configurados; contratações sem preço são informadas |
| Testes encerrados sem contratação / empresas suspensas | —                                                                                                                                                          |
| Módulos mais utilizados                                | Lista ordenada por empresas que usam cada módulo                                                                                                           |
| Módulos ativos por empresa                             | Distribuição                                                                                                                                               |

O modelo atual **não registra cancelamento de contrato**. Por isso o painel diz isso explicitamente e mostra os testes encerrados sem contratação, em vez de inventar um número.

## 4. Telas (UX/UI)

**Painel**

- Saudação e aviso da assinatura mantidos.
- Novo bloco **Visão gerencial**, com:
    - filtro de período em uma linha (atalhos, personalizado e "Atualizar dados"), mostrando o período anterior usado na comparação;
    - **pontos de atenção** de todos os módulos, do crítico ao informativo, com ícone e rótulo (nunca só a cor);
    - um cartão por módulo, com os indicadores principais e o gráfico do período;
    - link para a análise completa.
- Os atalhos das aplicações continuam abaixo.

**Página `/bi/{módulo}`**

- Todos os indicadores, gráficos, rankings, distribuições, alertas e notas.
- Navegação entre os módulos visíveis.

**Indicadores**

- Variação percentual com a cor pelo significado comercial: para despesas e atrasos, cair é bom.
- Mostram o valor anterior.
- Cada número leva aos registros correspondentes.

**Estados vazios**

- Módulo sem registros mostra "Ainda não há registros", sem zeros.
- Indicador sem base mostra "—" com "Sem dados para calcular". Isso difere de zero.

**Gráficos**

- Desenhados conforme o guia de visualização:
    - barras finas, ancoradas na base, com topo arredondado de 4px;
    - período anterior como referência neutra tracejada;
    - legenda quando há duas séries;
    - dica ao passar o mouse ou focar uma barra;
    - tabela de dados ("Ver dados em tabela") em todos.
- Desenhados na largura real do contêiner (ResizeObserver): o texto não se deforma.

**Paleta validada com o script do guia** (`validate_palette.js`)

- Série principal na cor do módulo.
- No modo escuro, tons próprios dentro da faixa de luminosidade (por exemplo, Vendas `#10b981` e Financeiro `#818cf8`).
- Segunda série: laranja `#f47230`/`#e76624` no Financeiro e azul `#257de0`/`#338ced` no Estoque. Os dois pares passam em separação para daltonismo e visão normal.
- O cinza do período anterior não é série: é referência, acompanhada de legenda, dica e tabela.

**Formatação**

- Brasileira: R$, separador de milhar, datas dd/mm/aaaa, horas no fuso da empresa.

## 5. Arquivos

**Novos**

- `app/Modules/Core/Bi/`: `BiPeriod`, `BiContext`, `BiProvider`, `BiSection`, `BiSeries`, `BiRegistry`, `BiService`.
- `app/Modules/{Customers,Products,Inventory,Purchases,Sales,Pos,Finance,Fiscal,Payments}/Bi/*BiProvider.php`
- `app/Http/Controllers/Bi/BiController.php`
- `database/migrations/2026_12_04_100000_add_business_intelligence_indexes.php`
- `resources/js/components/bi/`: `types`, `format`, `metric-card`, `bar-chart`, `ranking`, `alert-list`, `period-filter`, `section-summary`.
- `resources/js/pages/bi/module.tsx`
- `tests/Feature/BusinessIntelligenceTest.php`
- `docs/evidencias/VETORFLEX-BI-01/`: 7 capturas.

**Alterados**

- `app/Http/Controllers/DashboardController.php`: período e seções de BI.
- `app/Modules/Commercial/Services/SubscriberOverview.php`: números das aplicações por permissão.
- `app/Http/Controllers/RootAdmin/PlatformOverviewController.php` e `resources/js/pages/root-admin/overview.tsx`: assinaturas da plataforma.
- `app/Providers/AppServiceProvider.php`: registro dos providers.
- `routes/web.php`: `GET /bi/{module}` e `POST /bi/refresh`.
- `resources/js/pages/dashboard.tsx`: visão gerencial.
- `resources/js/components/app-sidebar.tsx`: menu Indicadores.
- `resources/css/app.css`: cores dos gráficos, claro e escuro.

Nenhuma regra comercial, integração (Efí, Spedy) ou autenticação foi alterada.

## 6. Migrations

`2026_12_04_100000_add_business_intelligence_indexes` cria **somente índices**, sem alterar colunas ou dados:

| Tabela                 | Índice                                | Consulta atendida                     |
| ---------------------- | ------------------------------------- | ------------------------------------- |
| `party_roles`          | (`company_id`, `role`, `created_at`)  | Novos clientes e carteira por período |
| `products`             | (`company_id`, `created_at`)          | Produtos cadastrados por período      |
| `payment_transactions` | (`company_id`, `paid_at`)             | Recebido por cobranças por período    |
| `fiscal_documents`     | (`company_id`, `status`, `issued_at`) | Autorizados por data de emissão       |

As demais consultas já tinham índice adequado, por exemplo:

- `sale_orders` (`company_id`, `status`, `order_date`);
- `pos_sales` (`company_id`, `status`, `completed_at`);
- `inventory_movements` (`company_id`, `occurred_at`, `id`);
- `finance_movements` (`company_id`, `is_operational`, `occurred_at`);
- `purchase_orders` (`company_id`, `order_date`).

Aplicada no banco local (MySQL).

## 7. Testes

**`tests/Feature/BusinessIntelligenceTest.php`: 27 testes, todos aprovados**

| Item do correio                     | Cobertura                                                                                                                                                                                                                                        |
| ----------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Combinações de módulos              | Somente Clientes; Produtos e Estoque; Clientes, Produtos e Vendas; Produtos, Estoque e Compras; somente Financeiro; todos. Painel e `/bi/*` (200 nos habilitados, 403 nos demais, 404 inexistente)                                               |
| Empresa sem movimentações           | Estados vazios, sem indicadores nem alertas                                                                                                                                                                                                      |
| Usuário com permissões limitadas    | Só as seções permitidas; sem integração com Vendas sem a permissão; números do resumo das aplicações ocultos; 403 por URL                                                                                                                        |
| Isolamento entre empresas           | Inclusive no cache                                                                                                                                                                                                                               |
| Desativação e reativação de módulos | A seção some, 403, e volta com os dados                                                                                                                                                                                                          |
| Alteração de período                | Todos os atalhos, período anterior, fim de mês, personalizado, agrupamento mensal, validação de datas                                                                                                                                            |
| Precisão dos cálculos               | Vendas (valor, quantidade, ticket, comparação, série por dia); Clientes (compradores, recorrência, ranking); Financeiro (recebido, vencido, inadimplência, separado do faturamento); Estoque (entradas, saídas, abaixo do mínimo, giro sem base) |
| Cancelamentos e devoluções          | Venda cancelada fora do faturamento e contada nos cancelamentos                                                                                                                                                                                  |
| Alertas                             | Queda de vendas, vencidos                                                                                                                                                                                                                        |
| Cache                               | Reaproveitado até "Atualizar dados", que reflete o novo lançamento; leitura em cache com menos de 30 consultas                                                                                                                                   |
| Teste de fumaça                     | Os dados de demonstração de todas as empresas, em 5 atalhos: os 9 providers calculados sobre dados reais                                                                                                                                         |
| RootAdmin                           | Teste, contratadas, expiradas, conversão, receita sem preços                                                                                                                                                                                     |

**Suíte completa:** 631 testes aprovados. Também passam PHPStan, Pint, `vp check` (formatação e lint), `tsc` e `npm run build`.

**MySQL local** (o mesmo banco de produção; os testes usam SQLite):

- todos os 9 providers calculados com dados nas 19 empresas de demonstração, sem erro;
- nenhuma consulta depende de função específica de um banco.

## 8. Evidências de validação visual

Capturas em `docs/evidencias/VETORFLEX-BI-01/`, feitas no navegador headless (Chromium) sobre o ambiente local, com a conta de demonstração:

| Arquivo                            | Tela                                                               |
| ---------------------------------- | ------------------------------------------------------------------ |
| `dashboard-desktop-claro.png`      | Painel, ano atual, 1440px                                          |
| `dashboard-desktop-escuro.png`     | Painel, modo escuro                                                |
| `dashboard-celular-claro.png`      | Painel, 390px                                                      |
| `bi-vendas-desktop-claro.png`      | Vendas: indicadores, margem, gráfico, rankings                     |
| `bi-financeiro-desktop-escuro.png` | Financeiro: alertas, gráfico de duas séries, projeção, vencimentos |
| `bi-estoque-celular-escuro.png`    | Estoque no celular, escuro: giro, valor, depósitos, maiores saídas |
| `bi-clientes-desktop-claro.png`    | Clientes com recorrência e ranking                                 |

Em todas:

- **nenhum erro de console**;
- **nenhuma rolagem horizontal**, inclusive no celular.

Defeitos encontrados na validação visual e corrigidos:

1. A legenda da série principal repetia o título nos gráficos de duas séries. Agora mostra "Recebido"/"Pago" e "Entradas"/"Saídas".
2. Seções em cache com o formato anterior apareciam sem o rótulo novo. A chave do cache passou a incluir a versão do formato. Isso também evita o problema logo depois de um deploy.

## 9. Performance

**Sem cache, MySQL local**

- Pior caso: 108 ms e 124 consultas, na "Empresa Demonstração", mês atual, 6 módulos.
- Típico: 70 a 90 ms.
- O número de consultas é praticamente constante entre períodos (114 a 127). São agregações (`sum`, `count`, `group by`) com limite nos rankings (5 a 8 linhas); não há N+1 que cresça com o volume.

**Com cache**

- As leituras seguintes não consultam o banco para os indicadores. O teste garante menos de 30 consultas no painel inteiro.

**Memória**

- Nenhuma consulta nova carrega registros em massa.
- As exceções herdadas dos módulos são:
    - `StockReports::valuation` e `noMovementRows`, que já limitam a 2.000 itens;
    - a curva ABC, limitada a 5.000 linhas agregadas.

**Gráficos por data e hora**

- Agrupam por hora UTC no banco (no máximo 24 linhas por dia) e convertem para o fuso da empresa no PHP.
- Isso fica correto no MySQL e no SQLite sem funções de fuso do banco.

## 10. Pendências reais

- **Volume de produção:** a performance foi medida com dados de demonstração. Com volume real, convém acompanhar o tempo das seções de Vendas e Estoque e, se preciso, aumentar o TTL (`BiService::TTL`).
- **Cancelamento de assinatura:** não existe no modelo comercial; o RootAdmin informa isso. Quando houver, entra como indicador.
- **Receita recorrente:** depende de o RootAdmin configurar os preços mensais no catálogo.
- **Faturamento da plataforma:** não há cobrança automática na plataforma, então não há receita realizada a mostrar.
- **Validação visual de PDV, Pagamentos e Fiscal:** os três foram calculados e testados com dados de demonstração (SQLite e MySQL), mas as capturas cobrem a "Empresa Demonstração", que não usa esses módulos.

## 11. Publicação e rollback

**Publicação** (depois de autorização):

1. Revisar e commitar no ramo de trabalho. Nada foi commitado nesta etapa.
2. `git pull` no servidor e `composer install --no-dev --optimize-autoloader`.
3. `npm ci && npm run build`.
4. `php artisan migrate --force` (só índices; nas tabelas atuais é rápido, mas em tabelas grandes o MySQL cria o índice com a tabela disponível para leitura).
5. `php artisan optimize`.
6. Opcional: `php artisan cache:clear`. As chaves do BI já são versionadas, então não é obrigatório.
7. Conferir:
    - `/dashboard` com um usuário proprietário e com um operador;
    - `/bi/<módulo>` de um módulo habilitado (200) e de um desabilitado (403).

**Rollback:**

1. Voltar o código ao commit anterior e refazer o build.
2. `php artisan migrate:rollback --step=1`, que remove só os quatro índices.
3. Os dados não são afetados: o BI só lê.
4. O cache do BI expira sozinho em 5 minutos.
