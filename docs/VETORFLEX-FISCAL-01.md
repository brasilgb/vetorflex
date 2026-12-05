# VETORFLEX-FISCAL-01 — Auditoria e homologação da integração Spedy

**Data:** 05/12/2026. **Escopo:** NF-e (55), NFC-e (65) e NFS-e pela Spedy. Ambiente local; sem push, deploy ou emissão real.

O funcionamento do módulo está em `FISCAL.md`. Este relatório registra a auditoria, as correções e o que falta para a homologação real.

## 1. Método

- Leitura do código do módulo: controllers, serviços, provedor Spedy (cliente, payload e mapa de estados), jobs, webhooks, migrations, rotas, telas e testes.
- Conferência com a documentação vigente da Spedy (`docs.spedy.com.br`: referência OpenAPI por endpoint e guias de emissão, idempotência, ciclo de vida, cancelamento/correção/inutilização e assinatura de webhooks).
- Consulta ao VetorOS (`gateway/vetoros`) como referência, sem alteração. Ele não tem carta de correção nem inutilização para reaproveitar.

## 2. Inventário funcional

| Área                                                                                   | Situação antes                                              | Situação agora                            |
| -------------------------------------------------------------------------------------- | ----------------------------------------------------------- | ----------------------------------------- |
| Configuração por empresa (emitente, regime, séries, NFS-e, padrões de mercadoria, CSC) | Completa                                                    | Sem mudança                               |
| Cadastro do emitente e certificado A1 direto no provedor                               | Completo                                                    | Sem mudança                               |
| Credenciais criptografadas e isoladas por empresa                                      | Completo                                                    | Sem mudança                               |
| Rascunho avulso ou de origem (venda, PDV, conta a receber)                             | Completo, idempotente                                       | Sem mudança                               |
| Pré-visualização com pendências, sem transmitir                                        | Completo                                                    | Sem mudança                               |
| Transmissão assíncrona com `integrationId` estável                                     | Completo                                                    | Sem mudança                               |
| Consulta por `integrationId` após falha                                                | **Parcial**: aceitava outra nota                            | Corrigida                                 |
| Autorização, rejeição, denegação, códigos SPD transitórios                             | Completo                                                    | Sem mudança                               |
| Cancelamento                                                                           | Completo                                                    | Sem mudança                               |
| Carta de correção (NF-e)                                                               | **Ausente**                                                 | Implementada                              |
| Inutilização de numeração (NF-e e NFC-e)                                               | **Ausente**                                                 | Implementada                              |
| XML e PDF em disco privado com SHA-256                                                 | Completo                                                    | Buscados de novo após a carta de correção |
| Histórico imutável e auditoria                                                         | Completo                                                    | Novos eventos de correção e inutilização  |
| Webhooks assinados (Standard Webhooks) e deduplicados                                  | **Parcial**: perdia a notificação com o provedor fora do ar | Corrigido                                 |
| Conciliação a cada 5 minutos                                                           | Completo                                                    | Sem mudança                               |
| Exportação CSV e relatório por tipo e situação                                         | Completo                                                    | Sem mudança                               |
| BI fiscal                                                                              | **Parcial**                                                 | Complementado                             |
| RootAdmin (provedor, chave, webhook, liberação de produção, pendentes, falhas)         | Completo                                                    | Sem mudança                               |
| Contingência                                                                           | Não declarada (decisão anterior)                            | Sem mudança                               |
| IBS/CBS (Reforma Tributária)                                                           | Não enviado                                                 | Pendência de homologação                  |

Nenhuma tela de produção usa dados simulados. A Spedy simulada só existe nos seeders de demonstração (local e testing) e nos testes.

## 3. Problemas encontrados e correções

### 3.1 Consulta por identificador podia aplicar a nota errada (crítico)

- **Onde:** `SpedyClient::findInvoiceByIntegrationId`.
- **Problema:** depois de uma falha de comunicação, o documento é procurado pelo `integrationId`. O código aceitava o primeiro item da lista quando ele **não trazia** o campo `integrationId` (`?? $integrationId`). Se a API devolvesse um item sem o campo ou ignorasse o filtro, a situação, o número e a chave de outra nota seriam gravados no documento.
- **Correção:** só aceita o item cujo `integrationId` é exatamente o do documento. A documentação confirma o filtro e o campo nos três modelos.
- **Teste:** `the integration id lookup never takes another invoice from the provider list`.

### 3.2 Webhook perdido com o provedor indisponível

- **Onde:** `FiscalWebhookService::process` → `FiscalDocumentService::refresh`.
- **Problema:** sem usuário, a consulta engolia a falha do provedor. A notificação era marcada como "processada" sem ter sido aplicada, e as 5 tentativas da fila nunca aconteciam. A conciliação acabava corrigindo em até 5 minutos, mas o registro ficava errado e o painel de reprocessamento não a mostrava.
- **Correção:** `refresh(..., strict: true)` relança a falha no processamento do webhook. A notificação fica "com falha" e a fila tenta de novo.
- **Teste:** `a webhook is retried while the provider is down instead of being marked as processed`.

### 3.3 Carta de correção ausente

- **Implementação:**
    - `FiscalDocumentService::correct`, `SpedyProvider::correct`, `SpedyClient::correctInvoice`;
    - rota `POST /fiscal/documents/{id}/correction`, permissão `fiscal.issue`;
    - diálogo na ficha do documento.
- **Regras:**
    - só NF-e autorizada; de 15 a 1.000 caracteres; até 20 por nota;
    - trava por nota, para não haver duas cartas simultâneas;
    - recusa ou falta de resposta registradas no histórico, sem alterar a nota;
    - após o aceite, XML e PDF são buscados de novo.
- **Testes:** carta aceita e substituída, recusa e tempo esgotado, só NF-e autorizada, permissão.

### 3.4 Inutilização de numeração ausente

- **Implementação:**
    - tabela `fiscal_number_disablements`, `FiscalDisablementService`, `SpedyProvider::disableNumbers`;
    - tela `/fiscal/disablements`, botão no painel fiscal;
    - permissão `fiscal.cancel` para solicitar e reenviar.
- **Proteções:**
    - faixa de até 1.000 números;
    - recusa números já usados por documentos da empresa e sobreposição com outra inutilização;
    - trava por série;
    - `idempotency_key`, e a solicitação é gravada antes do envio;
    - sem resposta, fica "Sem confirmação" e pode ser reenviada com a mesma faixa.
- **Testes:** homologação e idempotência, NF-e e NFC-e separadas, sobreposição, número já usado, NFS-e, validações, reenvio após tempo esgotado e rejeição, permissão e isolamento entre empresas.

### 3.5 BI fiscal incompleto

- **Faltavam:** documentos transmitidos e cancelados no período e a distribuição por tipo.
- **Correção:** `FiscalQueries::indicators` ganhou `submitted_count`, `cancelled_count` e `authorized_by_type`. O `FiscalBiProvider` mostra as duas métricas e o ranking "Valor autorizado por tipo". Os dados são sempre da empresa e só aparecem com o módulo e a permissão `fiscal.view`.
- **Teste:** `the fiscal indicators count the period movement and split the authorized value by type`.

### 3.6 Verificados sem defeito

- **Idempotência da transmissão:** só quem tira o documento de "Aguardando" transmite. A transmissão executada duas vezes envia uma vez só (teste novo `running the transmission twice sends the document only once`).
- **Numeração:**
    - a numeração fiscal (número por série) é da Spedy;
    - a numeração interna usa `SequenceService`, com unicidade por empresa (teste novo `internal numbers are sequential per company and never repeated`).
- **Timeout:** vira "Falha de comunicação", e o reenvio consulta o provedor antes (teste existente).
- **Isolamento:**
    - registros de outra empresa respondem 404 (middleware `tenant.records`);
    - a empresa vem sempre da sessão;
    - webhook com CNPJ de outro emitente é ignorado.
- **Credenciais:** chaves, CSC e certificado nunca vão às telas nem aos logs. Erros de certificado não registram o corpo da resposta.
- **Integração com outros módulos:** documento fiscal não altera venda, estoque, caixa ou financeiro (testes existentes). O módulo funciona sem os demais.

## 4. Arquivos modificados

**Novos**

- `app/Http/Controllers/Fiscal/FiscalDisablementController.php`
- `app/Modules/Fiscal/Models/FiscalNumberDisablement.php`
- `app/Modules/Fiscal/Services/FiscalDisablementService.php`
- `database/migrations/2026_12_05_100000_add_fiscal_corrections_and_disablements.php`
- `resources/js/components/fiscal/correction-letter-dialog.tsx`
- `resources/js/pages/fiscal/disablements.tsx`
- `tests/Feature/FiscalHomologationTest.php`
- `docs/VETORFLEX-FISCAL-01.md`

**Alterados**

- `app/Http/Controllers/Fiscal/FiscalDashboardController.php`, `FiscalDocumentController.php`
- `app/Modules/Fiscal/Bi/FiscalBiProvider.php`
- `app/Modules/Fiscal/Data/FiscalCapabilities.php`
- `app/Modules/Fiscal/Enums/FiscalPermission.php` (rótulos)
- `app/Modules/Fiscal/Models/FiscalDocument.php`
- `app/Modules/Fiscal/Providers/FiscalProvider.php`, `Spedy/SpedyClient.php`, `Spedy/SpedyProvider.php`
- `app/Modules/Fiscal/Services/FiscalDocumentService.php`, `FiscalQueries.php`, `FiscalWebhookService.php`
- `app/Modules/Fiscal/Support/FiscalPresenter.php`
- `database/seeders/Support/SimulatedSpedy.php` (carta de correção, inutilização e provedor fora do ar)
- `resources/js/pages/fiscal/dashboard.tsx`, `documents/show.tsx`, `resources/js/types/fiscal.ts`
- `routes/fiscal.php`
- `docs/FISCAL.md`

## 5. Migration

`2026_12_05_100000_add_fiscal_corrections_and_disablements` é aditiva e reversível:

- `fiscal_documents`: `correction_letter`, `correction_count` e `corrected_at`;
- nova tabela `fiscal_number_disablements`, com unicidade `(company_id, idempotency_key)` e índice por série.

Ela **não foi aplicada** ao banco local de desenvolvimento; só foi conferida com `--pretend`. Aplicar com `php artisan migrate`.

## 6. Resultados dos testes

- `php artisan test`: **644 testes aprovados** (5.900 asserções), sendo 49 do módulo fiscal (13 novos em `FiscalHomologationTest`).
- `phpstan`: sem erros. `tsc --noEmit`: sem erros. `pint`: aplicado.
- Todos os testes usam a Spedy simulada. **Isso não homologa o módulo.**

## 7. Pendências de homologação real

1. **Conta Spedy sandbox** ("Plano Desenvolvedor") com a chave da empresa titular. Registrar o webhook pelo RootAdmin e confirmar a entrega assinada.
2. **Empresa de teste real**: CNPJ, certificado A1, inscrição estadual (NF-e e NFC-e com CSC) e municipal (NFS-e), conforme a cobertura da Spedy.
3. **Roteiro mínimo em homologação**, por tipo:
    - emitir, rejeitar (dado inválido), corrigir e reenviar com o mesmo `integrationId` (confirmar que **não** duplica);
    - cancelar dentro do prazo;
    - carta de correção da NF-e (confirmar o protocolo no XML; a resposta documentada não traz `eventId`);
    - inutilizar uma faixa (confirmar o caminho `/disablements` no plural e se `inProcessing` precisa de consulta posterior; a consulta não está documentada);
    - derrubar a rede durante o envio e confirmar a conciliação.
4. **IBS/CBS**: definir com o contador os campos `ibsCbs` (CST, classificação) e habilitar "campos da Reforma Tributária" na Spedy. O VetorFlex ainda não envia esses blocos. Necessário antes da produção, conforme a fase de transição.
5. **Contador**: confirmar regime, CFOP, CST/CSOSN, PIS/COFINS, item da LC 116 e alíquota de ISS da empresa.
6. **Limitações herdadas**: o Regime Normal só aceita CST de ICMS sem destaque (40, 41, 50, 60) e não aceita PIS/COFINS com alíquota (CST 01–03). Frete, outras despesas, IPI e ICMS-ST não entram no documento.
7. **Revisão visual**: as telas novas seguem os componentes e as classes de modo escuro existentes, mas a revisão em navegador (celular, desktop, claro e escuro) das telas fiscais **não foi feita** nesta etapa.

## 8. Parecer sobre a prontidão comercial

**O módulo não está pronto para o primeiro cliente comercial em produção.**

- **Pronto em código:** com as correções desta etapa, o ciclo completo (configuração, emissão, consulta, cancelamento, carta de correção, inutilização, arquivos, webhooks e conciliação) está implementado, isolado por empresa e coberto por testes, com proteção contra emissão duplicada.
- **O que falta:** a validação real.
    - nenhum documento foi transmitido à Spedy;
    - a reforma tributária (IBS/CBS) ainda não é enviada;
    - os códigos tributários precisam da confirmação do contador.
- **Recomendação:**
    - homologação acompanhada com uma empresa piloto em sandbox, seguindo o roteiro da seção 7;
    - em seguida, liberação de produção pelo RootAdmin só para essa empresa;
    - nesse período, oferecer a NFS-e primeiro, que tem menos variáveis tributárias que a NF-e e a NFC-e.
