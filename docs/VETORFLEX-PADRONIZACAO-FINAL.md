# VetorFlex — Padronização final (administrativa e fiscal)

Correio: `VETORFLEX-PADRONIZACAO-FINAL` (SHA-256 `a10fad7b7c26…`). Etapa anterior: `ABRASIL-PADRAO-FISCAL-02`.
Ambiente: local (`gateway/vetorflex/`). Sem push, sem deploy, sem transmissão fiscal real, sem cobrança real, sem alteração do VetorOS, da Efí ou da integração Spedy, sem migrations novas.

Padrão administrativo aprovado para referência dos demais produtos da família Vetor: `docs/VETORFLEX-ROOTADMIN-UX.md`.

## 1. Telas alteradas

| Tela                                                                  | Mudança                                                                                                                                                                                 |
| --------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `root-admin/companies`                                                | Tabela com busca, filtros de situação comercial e de aplicação ativa, ordenação por colunas, paginação de 20 no servidor e menu de ações que abre cada categoria. Indicadores em cards. |
| `root-admin/company-show` (nova rota `rootadmin/companies/{company}`) | Administração por categoria: Dados cadastrais, Módulos, Usuários e permissões, Plano e assinatura, Pagamentos, Fiscal, Histórico. Cada aba reaproveita o que já existe.                 |
| `root-admin/administrators`                                           | Lista em `DataTable` (administrador, desde, ações). Revogação e cadastro mantidos.                                                                                                      |
| `root-admin/payments`                                                 | Provedores, integrações com falha e eventos em `DataTable`. Indicadores em cards.                                                                                                       |
| `root-admin/modules`                                                  | Catálogo em `DataTable` (aplicação, situação, desenvolvimento, valor, ações). Edição comercial mantida.                                                                                 |
| `root-admin/overview`                                                 | Ajuste pontual: "Módulos mais utilizados" e "Atividade recente" viraram tabela. Indicadores permaneceram em cards.                                                                      |
| `root-admin/fiscal`                                                   | Painel por empresa extraído para componente compartilhado (`components/fiscal/root-admin/company-fiscal-panel.tsx`), reutilizado pela página de detalhe.                                |
| `fiscal/settings` (tenant)                                            | Sem alteração nesta rodada. Validada visualmente (ver seção 5).                                                                                                                         |

Componentes compartilhados criados: `components/root-admin/company-dialogs.tsx` (diálogos de empresa, antes internos à página), `components/fiscal/root-admin/company-fiscal-panel.tsx` (painel fiscal por empresa). `components/data-table.tsx` passou a aceitar cabeçalho com conteúdo rico e `aria-sort`.

## 2. Backend

- `Company`: escopos `whereEffectiveCommercialStatus` (situação comercial calculada em SQL, equivalente a `TrialService::status()`), `withActiveModule`, `whereSearch` (LIKE com escape de `%`, `_` e `!`, portável entre SQLite e MySQL). Helper `effectiveCommercialStatusSql()` usado na ordenação.
- `RootAdmin\CompanyController::index`: busca, filtros, ordenação e paginação em uma consulta; `with` para módulos ativos e `withCount('users')`; sem carregamento integral.
- `RootAdmin\CompanyController::show`: categorias com dados já existentes (`CompanyMembership`, `PaymentProviderAccount`, `PaymentCharge` dos últimos 30 dias, `AuditLog`, `FiscalSetting` via `RootAdminFiscalPresenter`). Não expõe credenciais, CSC, certificado ou identidade fiscal do cliente.
- `Fiscal\Support\RootAdminFiscalPresenter`: mapeamento administrativo da empresa emitente, extraído do `FiscalAdminController` e reutilizado pela central fiscal e pela página de detalhe.
- `lang/pt_BR/validation.php`: nomes em português para os atributos fiscais (antes a mensagem saía como "Informe legal name.").

## 3. Contrato de equivalência e desempenho

- `RootAdminCompanyListingTest` (7 testes): equivalência entre o escopo SQL e `TrialService::status()` para todos os casos de `CommercialStatus`; contagens, filtros e paginação coerentes entre si; escape de curingas na busca; filtro por módulo; ordenação por situação comercial; número constante de consultas (sem N+1); acesso restrito a administradores.
- `RootAdminCompanyDetailTest` (6 testes): categorias abrem na aba pedida e rejeitam categorias inexistentes; módulos, membros e resumo comercial; categoria fiscal sem dados sensíveis (CNPJ, endereço, credenciais, chave do provedor); categoria fiscal vazia para empresa sem configuração; histórico de auditoria; acesso restrito.
- `FiscalAdministrationTest` e `FiscalReadinessTest`: atualização parcial por categoria sem perda de dados, estados de NFS-e para empresa só de serviços, busca/filtro/paginação da central fiscal, ausência de chaves do provedor na resposta.

## 4. Problemas encontrados e corrigidos nesta rodada

1. Ordenação com direção dinâmica em `orderByRaw` (PHPStan `argument.type`): substituída por literais `ASC`/`DESC`.
2. Acesso a `pivot` de usuários sem tipagem: a lista de membros passou a ler `CompanyMembership` diretamente.
3. Escopos com docblock de uma linha (PHPStan `missingType.generics`): reescritos em bloco.
4. Helper SQL sem tipo literal: `@return literal-string`.
5. Mensagens de validação fiscais em inglês com nome de atributo técnico: tradução dos atributos.
6. Tabela de empresas no celular (390 px): a tabela rola horizontalmente dentro do próprio contêiner (comportamento do `DataTable`); a página não rola horizontalmente. Não foi feito redesenho em cards para não criar padrão novo.

## 5. Validação visual

Ambiente: `php artisan serve` em `127.0.0.1:8000`, banco SQLite descartável com dados fictícios (24 empresas, 2 administradores, catálogo oficial de aplicações, 1 empresa com configuração fiscal em homologação). O banco MariaDB de desenvolvimento não foi tocado. Navegador: Playwright com Chromium headless shell (o Chrome do DevTools MCP não estava instalado).

- Capturas: `docs/evidencias/VETORFLEX-PADRONIZACAO-FINAL/`, em 1440 px e 390 px, tema claro e escuro, para as 13 telas do RootAdmin e a configuração fiscal do tenant (`*-desktop-light.png`, `*-mobile-dark.png` etc.).
- Dados brutos: `resultados-visuais.json` (status HTTP, rolagem horizontal, erros de console, resultado de cada interação).

Resultados verificados:

- Rolagem horizontal da página: zero em todas as capturas.
- Erros de console e de página: zero.
- Busca "Oficina": 1 resultado, URL com `search=Oficina`.
- Filtro de situação comercial "Em teste": 9 resultados (coincide com a contagem de situação trial vigente).
- Ordenação por nome: alterna direção pela URL.
- Paginação: página 1 com 20 de 24; página 2 com 4 e "Exibindo 21–24 de 24".
- Menu de ações: abre; fecha com Escape.
- Teclado: Tab a partir da busca alcança o filtro de situação comercial (ordem de foco coerente).
- Validação: e-mail duplicado no cadastro de administrador mostra "Já existe um usuário com este e-mail…"; razão social vazia no emitente mostra "Informe a razão social." (após a correção do item 5).
- Abas da empresa: Dados cadastrais, Módulos, Usuários e permissões, Plano e assinatura, Pagamentos, Fiscal, Histórico; a aba selecionada muda `aria-selected`.
- Central fiscal: painel lateral abre a partir do menu da empresa e fecha com Escape.
- Salvamento independente: alterar a razão social do emitente fecha o painel, persiste após recarregar, e as categorias "Modalidades fiscais" e "NFS-e" permanecem idênticas.

Limitações registradas:

- Não há capturas "antes" desta rodada. Não foram geradas capturas da versão anterior para comparação; a comparação é feita contra a descrição do inventário em `ABRASIL-PADRAO-FISCAL-02.md`.
- Contraste: revisado visualmente nas capturas em tema claro e escuro. Não houve medição automatizada de razão de contraste (WCAG); recomenda-se uma auditoria com ferramenta dedicada antes da publicação.
- Leitor de tela: não testado com leitor real; a semântica (`role`, `aria-sort`, `aria-selected`, rótulos) foi verificada no DOM.

## 6. Validação técnica

Ver `executed.md` para os números finais. Resumo:

- Suíte completa (`php artisan test`): ver executed.md.
- Suíte fiscal e RootAdmin de empresas: 33/33 após a correção de idioma.
- PHPStan (`vendor/bin/phpstan analyse`): 0 erros.
- Pint (`--dirty`): aplicado.
- TypeScript (`npx tsc --noEmit`): sem erros fora das rotas geradas pelo Wayfinder (regeneradas com `npm run build`).
- Build frontend (`npm run build`): concluído.
- `git diff --check`: sem problemas.

## 7. Jornada fiscal do tenant (§5 do correio)

1. A ABrasil disponibiliza a Spedy: a plataforma configura o provedor (credenciais titulares no RootAdmin, não no tenant).
2. O tenant seleciona os documentos fiscais (modalidades liberadas pelo RootAdmin).
3. Configura os dados do emitente (razão social, CNPJ, endereço, inscrições).
4. Informa parâmetros tributários (regime, confirmação pelo contador).
5. Adiciona o certificado digital (painel dedicado).
6. Registra o emitente no provedor: ação explícita, com efeito externo, nunca automática.
7. Acompanha pendências e a homologação pelo roteiro de categorias.
8. Usa as modalidades liberadas. NFS-e fica disponível para empresas prestadoras de serviços quando o RootAdmin habilita a modalidade; sem exigência de NF-e/NFC-e nesse caso.

Não há emissão fiscal própria da ABrasil nesta etapa. Não há credenciais Spedy exigidas do tenant.

## 8. Commits (locais, sem push)

Ver `executed.md` para a lista e o SHA candidato.

## 9. Pendências externas

- Homologação real da Spedy e campos ainda não confirmados (`docs/FISCAL.md`): fora do escopo, conforme o correio.
- Cadastro real no provedor: depende de ação explícita do operador em ambiente de homologação.
- Auditoria de contraste automatizada e teste com leitor de tela: recomendados antes da publicação.
- Emissão fiscal própria da ABrasil: não implementada, conforme o correio.
- Migrations: nenhuma nova nesta rodada.
