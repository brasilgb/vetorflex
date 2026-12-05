# VETORFLEX-FISCAL-02 — Consolidação e preparação para homologação real da Spedy

**Data:** 05/12/2026. **Escopo:** NF-e (55), NFC-e (65) e NFS-e pela Spedy. Ambiente local; sem push, deploy, emissão em produção ou transmissão real.

O funcionamento do módulo está em `FISCAL.md`; o roteiro de homologação com empresa real está em `FISCAL-HOMOLOGACAO-SPEDY.md`.

## 1. Consolidação da FISCAL-01

- **Diff revisado** arquivo a arquivo. As mudanças do cadastro (fim da verificação obrigatória de e-mail e e-mail de confirmação após o cadastro) foram **preservadas e mantidas fora** do commit fiscal: `DashboardController`, `SignupController`, `User`, `ProvisionVerifiedSignup` (removido), `SignupService`, `AppServiceProvider`, `FortifyServiceProvider`, `config/fortify.php`, `auth/verify-email.tsx` (removida) e os testes `RegistrationTest`/`ExperienceTest` continuam sem commit.
- **Commit local separado**: branch `vetorflex-fiscal`, commit `34eed57` "VETORFLEX-FISCAL-01: auditoria fiscal Spedy, carta de correção, inutilização e BI fiscal", somente com caminhos fiscais. Sem push.
- **Migration da FISCAL-01** (`2026_12_05_100000_add_fiscal_corrections_and_disablements`):
    - ambiente conferido antes (`APP_ENV=local`, MySQL `vetorflex` em 127.0.0.1);
    - backup `../vetorflex-backups/2026-12-05-fiscal-02/vetorflex-antes-da-migration.sql.gz`;
    - aplicada (lote 4) e validada: colunas e tabela presentes, 7 documentos e 5 configurações preservados.

## 2. Operações fiscais críticas

### 2.1 Inutilização (problemas e correções)

| Problema na FISCAL-01                                                                                                                         | Correção                                                                                                                                                                                                                                                                    |
| --------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Sem resposta, o reenvio mandava a mesma faixa de novo, às cegas                                                                               | Antes de qualquer reenvio a solicitação é procurada na Spedy (`GET .../disablements/{id}` ou listagem por série, faixa e ambiente). Só reenvia se não for localizada após 15 minutos **e** com confirmação explícita do operador (diálogo + `confirm` validado no servidor) |
| Numeração podia colidir com a emissão (a Spedy atribui o número na emissão; uma faixa acima da última nota seria consumida por notas futuras) | Só números **abaixo do maior número transmitido** da série no ambiente; sem nota numerada, nada é aceito                                                                                                                                                                    |
| Escopo só por empresa, tipo e série                                                                                                           | Escopo por emitente (CNPJ), modelo, série, ano e ambiente                                                                                                                                                                                                                   |
| Sem consulta posterior nem evidência                                                                                                          | "Consultar", conciliação no `fiscal:reconcile`, protocolo, XML `procInutNFe` com SHA-256 e download auditado; tentativas contadas                                                                                                                                           |

### 2.2 Carta de correção

| Problema na FISCAL-01                                                         | Correção                                                                                                                                                                                        |
| ----------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A carta era dada como registrada pela resposta do `POST`, que só ecoa o texto | Registrada somente com evidência: evento `correctionLetter` com protocolo em `GET /product-invoices/{id}/events`                                                                                |
| Só a carta vigente ficava no documento; recusas e tentativas se perdiam       | Tabela `fiscal_document_corrections` com histórico completo (situação, sequência, protocolo, código, mensagem, XML/PDF com hash, usuário, datas); exclusão bloqueada; carta registrada imutável |
| Sem resposta, a orientação era "conferir o XML"                               | Linha gravada antes da chamada ("Sem confirmação"); conferência manual e automática; após 15/60 minutos sem evento vira "Não registrada"; nada é reenviado sozinho                              |
| Concorrência                                                                  | Trava por nota; carta em aberto é conferida antes de aceitar outra; texto idêntico recusado; até 20 registradas                                                                                 |
| Restrições legais só no texto                                                 | Quadro de restrições no formulário (valores, impostos, emitente/destinatário, datas, CFOP que muda a natureza) e aviso de que só vale após o registro                                           |

### 2.3 Documentos

| Problema                                                                            | Correção                                                                                                                                                   |
| ----------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Nada impedia alterar campos de um documento autorizado                              | Trava no modelo: identidade, itens, tributação, totais, número, chave, protocolo etc. imutáveis após Autorizado/Denegado/Cancelamento solicitado/Cancelado |
| Resposta do provedor era aplicada sem conferir se era da mesma nota                 | Antes de aplicar: referência, `integrationId`, CNPJ do emitente e ambiente; divergência vira evento `provider_mismatch` + auditoria, sem alteração         |
| Webhook localizava o documento por referência ou `integrationId` sem ordem definida | Primeiro `integrationId`, depois referência; referência diferente da gravada é ignorada                                                                    |
| Retorno tardio podia sobrescrever número/chave de nota finalizada                   | Em documentos finalizados os identificadores só são preenchidos quando vazios; a referência do provedor só é gravada uma vez                               |

Revisados sem defeito: avanço de estados por `FiscalStatus::rank`, ausência de reemissão em falha de comunicação (consulta por `integration_id` antes), integridade de XML/PDF (SHA-256 e nova busca quando diverge), exclusão só de rascunhos.

## 3. Reforma Tributária (IBS/CBS)

- **Inventário (referência Spedy)**: NF-e/NFC-e `items[].taxes.ibsCbs` (`cst`, `classification` e alíquotas/valores opcionais) e `items[].taxes.is`; NFS-e `ibsCbs` no nível da nota (`cst`, `classification`, `operationIndicatorCode`, `isPersonalUse`, `operationType`, `governmentEntityType`, `property`); configuração `general.taxReformFieldsEnabled`. A Spedy orienta enviar só o que o contador indicar.
- **Implementado**:
    - tratamento definido pelo contador na configuração (informar / não exigido / não definido), CST e `cClassTrib` padrão e campos da NFS-e;
    - CST e classificação por item (tela "Dados fiscais dos itens", gravados no produto, e formulário do documento);
    - `taxReformFieldsEnabled` só com o tratamento "informar"; `taxes.ibsCbs` por item e `ibsCbs` na NFS-e com os códigos informados;
    - bloqueios: Regime Normal sem definição; NFS-e sem os três campos; item de mercadoria sem CST/classificação vira pendência na pré-visualização;
    - mudar o tratamento desfaz a confirmação tributária; a liberação de produção exige o IBS/CBS resolvido.
- **Não inventado**: nenhuma alíquota, valor, código padrão ou tabela de `cClassTrib` embutida. `is` (Imposto Seletivo), `operationType`, `governmentEntityType` e `property` não são enviados.
- **Para o contador confirmar**: se a empresa (por regime) já deve informar IBS/CBS; CST e `cClassTrib` por operação; indicador da operação na NFS-e; se a SEFAZ/Spedy aceitam CST e classificação sem alíquotas e valores em 2026; tratamento do Simples Nacional; operações com Imposto Seletivo (fora do escopo atual).

## 4. Revisão visual

Capturas com Chromium headless (Playwright), servidor local, contas de demonstração, em `docs/evidencias/VETORFLEX-FISCAL-02/` — 19 telas × desktop (1440) e celular (390) × claro e escuro = 76 imagens:

`painel`, `configuracoes`, `documentos`, `nova-nfe`, `nfe-origem-venda`, `venda-com-nota`, `nfe-autorizada-cce`, `dialogo-cce`, `nfce-pdv`, `venda-pdv`, `nfse-autorizada`, `nfse-rejeitada`, `nfse-cancelada`, `nfse-rascunho`, `inutilizacoes`, `dialogo-reenvio-inutilizacao`, `itens-fiscais`, `bi-fiscal` (relatórios e exportação contábil), `rootadmin-fiscal`.

- Para ter carta e inutilização reais nas telas, foram criadas no banco local pelos próprios serviços com a Spedy simulada (nenhuma requisição externa): uma carta registrada, uma recusada pela SEFAZ e uma recusada pelo provedor na NF-e 1003; uma inutilização homologada (1001) e uma sem confirmação (1002).
- As empresas de demonstração do banco local receberam a inscrição estadual que o seeder agora grava (novo bloqueio da NF-e/NFC-e).
- O RootAdmin foi capturado com um usuário root temporário local, excluído em seguida.
- **Verificações automáticas**: nenhum erro de JavaScript, nenhuma resposta HTTP ≥ 400 nas telas e nenhuma rolagem horizontal da página. Os únicos erros de console foram 403 da navegação inicial do script, antes de trocar para uma empresa com o módulo fiscal.
- **Corrigido na revisão**: tabela por tipo do RootAdmin apertada no celular (virou lista responsiva); botão de conferência de identidade cortado no celular; "Resolver" da etapa tributária apontava para a confirmação quando faltava só o IBS/CBS.
- Tabelas largas (inutilizações, documentos) rolam dentro do próprio quadro no celular, como no restante do sistema.

## 5. Roteiro de preparação do cliente

Componente `FiscalChecklist` (reaproveita ícones e o padrão de cartões). Fica no topo das configurações e, resumido às pendências, no painel fiscal para quem gerencia as configurações. São 10 etapas: empresa, inscrições, credenciamento, certificado, tributação (com IBS/CBS), séries, CSC da NFC-e, município da NFS-e, integração Spedy e homologação. Cada uma tem situação, motivo e "Resolver" levando à seção. Etapas que não se aplicam aos tipos habilitados aparecem como "Não se aplica".

## 6. RootAdmin

- Habilitação do módulo continua em Empresas; em `/rootadmin/fiscal` cada empresa tem um cartão com: tipos liberados (NF-e, NFC-e, NFS-e individualmente), ambiente, diagnóstico (emissora, certificado com dias até o vencimento e alerta em 30 dias, tributação e IBS/CBS, pendentes, parados há mais de 1 h, rejeitados, autorizados em produção), bloqueio com motivo, responsável e conferência de identidade, e produção liberada **por tipo** somente após a homologação e os requisitos (lista mostrada ao lado do botão).
- **Identidade do responsável**: a empresa indica o responsável; se o e-mail dele não estiver confirmado, recebe link assinado de 60 minutos. A conferência de identidade (documento e vínculo com o CNPJ) é registrada pelo RootAdmin e é requisito da produção. A verificação de e-mail **no cadastro** continua desligada, como decidido antes.
- Contrato de liberação mudou de `released: bool` para `released_types: string[]`; a migration converte as liberações existentes (nenhuma no banco local).

## 7. Arquivos

- **Novos**: `FiscalDocumentCorrection`, `FiscalCorrectionService`, `FiscalReleaseService`, `Notifications/FiscalResponsibleVerification`, migration `2026_12_05_110000_fiscal_homologation_readiness`, `components/fiscal/fiscal-checklist.tsx`, `tests/Feature/FiscalReadinessTest.php`, `docs/FISCAL-HOMOLOGACAO-SPEDY.md`, este relatório e as evidências.
- **Alterados (fiscal)**: `FiscalStatus`, `FiscalDocument`, `FiscalNumberDisablement`, `FiscalSetting`, `FiscalProvider`, `SpedyClient`, `SpedyProvider`, `SpedyPayloadBuilder`, `FiscalDocumentService`, `FiscalDisablementService`, `FiscalSettingsService`, `FiscalWebhookService`, `FiscalFiles`, `FiscalOrigins`, `FiscalPresenter`, controllers fiscais e `RootAdmin/FiscalAdminController`, `config/fiscal.php`, `routes/fiscal.php`, `routes/web.php`, `routes/console.php`, `SimulatedSpedy`, `FiscalDemoSeeder`, telas fiscais e do RootAdmin, `types/fiscal.ts`, testes fiscais e `tests/Pest.php`, `docs/FISCAL.md`. `docs/VETORFLEX-FISCAL-01.md` só foi reformatado (tabela).
- Nada do VetorOS, Efí, assinaturas, e-commerce ou outros módulos foi alterado. Sem CT-e, MDF-e, produtor rural, ACBr ou NFePHP.

## 8. Migration

`2026_12_05_110000_fiscal_homologation_readiness`:

- nova tabela `fiscal_document_corrections` (única por documento + evento do provedor);
- `fiscal_number_disablements`: `issuer_document`, `year`, `attempts`, `sent_at`, `checked_at`, `xml_path`, `xml_sha256`;
- `fiscal_settings`: `ibs_cbs`, `readiness`, `allowed_types`, `released_types`, `issuance_blocked_at`, `issuance_block_reason`, `responsible_user_id` (FK users, nulo ao excluir), `identity_verified_at`, `identity_verified_by`;
- `products`: `ibs_cbs_cst`, `ibs_cbs_classification`;
- preenchimento: `released_types` a partir da liberação existente; cartas da FISCAL-01 viram linhas "Sem confirmação" (devem ser conferidas).

Banco local: backup `../vetorflex-backups/2026-12-05-fiscal-02/vetorflex-antes-da-migration-fiscal-02.sql.gz`, `migrate --pretend` revisado, aplicada (lote 5), estrutura validada e `migrate:rollback --pretend` conferido.

## 9. Testes e verificações

| Verificação                                    | Resultado                                                                                                            |
| ---------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| Suíte fiscal (`--filter=Fiscal`)               | 64 testes, 759 asserções, todos passando                                                                             |
| Suíte completa (`php artisan test --parallel`) | 659 testes, 6.166 asserções, todos passando                                                                          |
| PHPStan                                        | 0 erros (sem ignores)                                                                                                |
| Pint                                           | ok                                                                                                                   |
| `tsc --noEmit`                                 | ok                                                                                                                   |
| `npm run check` (`vp check`)                   | ok nos arquivos desta tarefa; único aviso de formatação em `docs/VETORFLEX-BI-01.md`, pré-existente e fora do escopo |
| `npm run build`                                | ok                                                                                                                   |
| `git diff --check`                             | ok                                                                                                                   |
| `migrate:status`                               | todas aplicadas                                                                                                      |

Novos testes (`FiscalReadinessTest`): imutabilidade, resposta de outra nota (referência, `integrationId`, CNPJ, ambiente), webhook ambíguo, carta com evidência, recusada pela SEFAZ e sem resposta, IBS/CBS no Regime Normal e nos payloads, item com código próprio e reconfirmação, roteiro, liberação com responsável e link assinado, bloqueio e acesso. `FiscalHomologationTest` reescrito para carta e inutilização (consulta antes do reenvio, timeout com registro, conciliação).

## 10. Decisões

- Inutilização só abaixo da última nota: evita colisão com a numeração da Spedy, ao custo de não permitir inutilizar "para frente" (situação rara, tratada com a Spedy e o contador).
- Carta só vale com protocolo do evento; o prazo legal da carta não é codificado (depende da SEFAZ).
- IBS/CBS: apenas CST e classificação, sempre por decisão do contador.
- Produção por tipo, não por empresa.
- Confirmação de e-mail só para o responsável fiscal, sem voltar a exigir no cadastro.
- O commit da FISCAL-02 não foi feito: o correio pedia commit separado apenas da FISCAL-01.

## 11. Bloqueios e pendências

- **Sem homologação real**: falta conta Spedy de testes com chave titular, empresa real com certificado A1, credenciamento SEFAZ/prefeitura, CSC de homologação e o contador. Nenhuma transmissão foi feita.
- A validar na homologação: caminho singular/plural da inutilização; aceitação de IBS/CBS só com CST e classificação; evento da carta com protocolo em `/events`; inutilização de número de nota rejeitada; IBS/CBS no Simples Nacional; cobertura do município da NFS-e.
- Cartas da FISCAL-01 migradas como "Sem confirmação" precisam de conferência (nenhuma no banco local antes desta tarefa).

## 12. Prontidão por modalidade

|           | Técnica                                                                                                                                                            | Operacional                                                                                        | Tributária                                                                                                                              | Comercial                                                                                           |
| --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| **NF-e**  | Pronta para homologação: emissão, consulta, rejeição, cancelamento, carta com evidência, inutilização segura, arquivos e conciliação testados com a Spedy simulada | Roteiro, painel, RootAdmin e bloqueios prontos; depende de workers e agendador em produção         | Depende do contador (CFOP, CST/CSOSN, PIS/COFINS, IBS/CBS); ICMS com destaque e PIS/COFINS com alíquota não suportados no Regime Normal | **Não vender como pronto.** Oferecer como piloto acompanhado até concluir o roteiro de homologação  |
| **NFC-e** | Pronta para homologação (sem carta, por regra; contingência offline não habilitada)                                                                                | Igual à NF-e; exige CSC de homologação e de produção                                               | Igual à NF-e                                                                                                                            | Piloto acompanhado, de preferência com PDV; não vender a lojas que dependam de contingência offline |
| **NFS-e** | Pronta para homologação no ADN e nos municípios cobertos pela Spedy                                                                                                | Depende do município (prazos de cancelamento, PDF); "Simulação" da Spedy não vale como homologação | LC 116, ISS, tributação e, desde 01/12/2026, IBS/CBS da NT 009 conforme o contador                                                      | Piloto por município, confirmando a cobertura antes da venda                                        |
