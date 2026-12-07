# ABRASIL-PADRAO-FISCAL-02 — Padronização administrativa da configuração fiscal

Objetivo: tornar a administração fiscal do VetorFlex tão simples e organizada quanto a do VetorOS, sem alterar as regras
fiscais nem as integrações (Spedy e Efí permanecem como estavam).

## Modelo operacional

A ABrasil configura e disponibiliza o serviço de emissão. O tenant:

1. configura os dados da empresa (categoria **Dados do emitente**);
2. escolhe as modalidades (**Modalidades fiscais**, com ambiente);
3. envia o certificado digital A1 (**Certificado digital**; vai direto ao provedor);
4. informa o regime e confirma os padrões tributários (**Regime e configuração tributária**);
5. preenche os padrões de cada modalidade (**NFS-e**; **NF-e e NFC-e**; **Reforma tributária (IBS/CBS)**);
6. resolve as pendências indicadas pelo roteiro de preparação.

Não há configuração de API Spedy pelo tenant: a credencial da plataforma fica no RootAdmin.

Exigências mantidas: homologação antes da produção, liberação de produção por tipo pelo RootAdmin e conferência de
identidade do responsável.

## Configuração fiscal do tenant (`fiscal/settings`)

- A página foi dividida em categorias. Cada uma mostra situação e pendência (concluída, atenção, pendente ou não se
  aplica), calculadas no servidor (`FiscalSettingsService::categories`).
- A edição ocorre em painel lateral (sheet). Cada painel envia **somente os próprios campos**.
- Categorias que não se aplicam (por exemplo, NFS-e sem a modalidade habilitada) não exibem campos; mostram o caminho
  para habilitá-las.
- Quando a plataforma não liberou a emissão ou nenhuma modalidade, o aviso explica a dependência (RootAdmin) e a
  configuração segue disponível para preparo.
- Checklist: cada etapa aponta para a categoria que a resolve.

### Contrato de atualização parcial

Antes, `POST fiscal/settings` esperava o formulário completo e tratava campo ausente como vazio. Agora:

- as regras de validação são `sometimes` (só valida o que foi enviado); quando `address` é enviado, todos os seus campos
  são obrigatórios (`required_with:address`);
- `enabled_types` ausente é preservado (antes era zerado); enviado vazio, zera de propósito;
- `cnpj` ausente é preservado (antes era zerado);
- `series` é mesclado (uma série não apaga as outras); `nfse`, `product_defaults`, `ibs_cbs` e `readiness` são gravados
  por grupo, e cada painel envia o grupo completo;
- o `readiness` (confirmações SEFAZ e prefeitura) é enviado por inteiro: o painel de NFS-e preserva a confirmação da
  SEFAZ e vice-versa;
- alterar regime ou padrões continua invalidando a confirmação tributária.

Cobertura: `tests/Feature/FiscalAdministrationTest.php`.

## Central fiscal do RootAdmin (`rootadmin/fiscal`)

Abas: **Empresas emitentes**, **Homologação e liberação**, **Monitoramento**, **Diagnóstico**, **Configuração da Spedy**.

- A lista de empresas é uma tabela paginada no servidor (15 por página), com busca por nome e filtro por situação
  (bloqueada, não cadastrada como emissora, certificado vencido ou a vencer).
- Ações individuais por empresa (menu contextual) abrem um painel com abas: Situação, Emitente, Modalidades,
  Homologação, Responsável (inclui certificado e conferência de identidade) e Bloqueio.
- Credenciais da Spedy continuam centralizadas no RootAdmin e nunca são exibidas aos tenants.
- Privacidade: o painel de emitente mostra regime, ambiente, IBS/CBS e confirmação, mas não CNPJ, endereço, série ou
  certificado. Isso mantém a regra da central ("nenhum dado fiscal das empresas").

## Listagem de empresas do RootAdmin (`rootadmin/companies`)

- Convertida em tabela: empresa, situação e origem, comercial (teste, contratação, referência), aplicações (ativar ou
  desativar) e ações (os diálogos existentes, sem alteração de regra).
- Busca por nome ou identificador feita no navegador. A paginação no servidor depende de mover a situação comercial
  (derivada em PHP por `TrialService`) para consulta SQL; ainda não feito.

## Emissão própria da ABrasil

Inventário: não há emissão fiscal própria da ABrasil implementada no VetorFlex. A contratação de assinaturas é registrada
pelo RootAdmin, sem nota fiscal.

Padrão a aplicar quando houver cobrança: a ABrasil usa o mesmo modelo de configuração, em uma empresa interna
(emitente ABrasil) com a modalidade NFS-e, sem uma segunda integração. Separação obrigatória: a emissão dos tenants aos
próprios clientes e a emissão da ABrasil referente às assinaturas não compartilham empresa, série nem certificado.

## Empresas só de NFS-e

Coberto por teste: uma empresa com apenas NFS-e habilitada fica pronta para emitir sem inscrição estadual, sem CSC,
sem padrões de mercadorias e sem produtos, PDV ou estoque. Empresas mistas continuam podendo usar NF-e, NFC-e e NFS-e.

## Limites desta etapa

- Nenhuma emissão real, cobrança real, push ou deploy.
- O cadastro no provedor continua acionado pelo tenant (não automatizado): é uma chamada externa com efeito fiscal e
  depende de confirmação explícita.
- Evidências visuais antes e depois: não geradas nesta etapa (ver `executed.md`).
