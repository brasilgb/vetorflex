# VetorFlex — UX do RootAdmin (inventário e padrão aprovado)

Complemento de `ABRASIL-PADRAO-FISCAL-02.md` e `VETORFLEX-PADRONIZACAO-FINAL.md`. Referência de implementação: o VetorOS (não modificado).

## Padrão aprovado

### Listagens

- Registros administrativos em tabela (`components/data-table.tsx`: `DataTable`, `Td`, `TablePagination`). Cabeçalho cinza, estado vazio explicativo, rolagem horizontal confinada ao contêiner no celular.
- Busca, filtros e ordenação no servidor, na mesma consulta da paginação. Nunca paginar antes de aplicar filtros que alteram o conjunto.
- Ordenação por cabeçalho com `aria-sort` e alternância de direção pela URL.
- Ações por linha em menu (`components/ui/dropdown-menu.tsx`), com a categoria de destino como item.
- Cards somente para indicadores e resumos (contagens no topo da página).
- Situação com texto, não só cor (`Badge` com rótulo).
- Mensagens de erro de campo com `aria-invalid` e `role="alert"` (`InputError`); sucesso pelo toast existente.

### Administração individual

- Uma página por empresa (`rootadmin/companies/{company}`) com abas por categoria; a aba é uma URL (`?tab=`), para link direto a partir da tabela.
- Categorias somente quando há funcionalidade existente: Dados cadastrais, Módulos, Usuários e permissões, Plano e assinatura, Pagamentos, Fiscal, Histórico.
- Ações reaproveitam os diálogos existentes (`components/root-admin/company-dialogs.tsx`) e o painel fiscal compartilhado (`components/fiscal/root-admin/company-fiscal-panel.tsx`). Não há formulário duplicado.

### Componentes reutilizados

`components/data-table.tsx`, `components/pagination.tsx`, `components/tabs.tsx` (aceita `initialKey`), `components/ui/dropdown-menu.tsx`, `components/ui/sheet.tsx`, `components/ui/dialog.tsx`, `components/ui/badge.tsx`, `components/form-field.tsx`, `components/checkbox-field.tsx`, `components/native-select.tsx`, `components/confirm-button.tsx`.

## Telas do RootAdmin (estado atual)

| Tela                        | Padrão                                                       | Observação                                             |
| --------------------------- | ------------------------------------------------------------ | ------------------------------------------------------ |
| `root-admin/companies`      | Tabela com busca, filtros, ordenação, paginação e menu       | Indicadores em cards no topo                           |
| `root-admin/company-show`   | Abas por categoria                                           | Novo nesta etapa                                       |
| `root-admin/fiscal`         | Abas; tabela paginada; menu; painel em abas                  | Painel compartilhado com a página de empresa           |
| `root-admin/administrators` | Tabela                                                       | Lista pequena: sem busca, por decisão de escopo        |
| `root-admin/payments`       | Indicadores em cards; provedores, falhas e eventos em tabela |                                                        |
| `root-admin/modules`        | Tabela; edição comercial em diálogo                          |                                                        |
| `root-admin/overview`       | Indicadores em cards; ranking e atividade em tabela          | Resumo "módulos ativos por empresa" permanece em texto |
| `fiscal/settings` (tenant)  | Lista de categorias com situação; edição em painel           | Validada visualmente                                   |

## Estados e validações

- Selects com opções vazias sempre explicadas (modalidades não liberadas, plataforma indisponível), indicando a dependência: "depende do RootAdmin" ou "você pode resolver aqui" (link para a categoria).
- Mensagens de validação do Laravel em português, com nomes de atributos traduzidos (`lang/pt_BR/validation.php`).
- Painéis fecham ao salvar; falha mantém o painel aberto com o erro no campo.

## Validação

Evidências em `docs/evidencias/VETORFLEX-PADRONIZACAO-FINAL/` (1440 px e 390 px, claro e escuro). Ver `VETORFLEX-PADRONIZACAO-FINAL.md` seção 5 para limitações (sem capturas "antes", contraste sem medição automatizada, leitor de tela não testado).

## Pendências de UX

- Auditoria automatizada de contraste (WCAG) antes da publicação.
- Teste com leitor de tela real.
- Busca em `administrators` se a lista crescer (hoje é pequena).
