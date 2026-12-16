# Documentos Fiscais (`fiscal`)

Central de NFS-e, NF-e e NFC-e da empresa, emitidas por um provedor fiscal liberado na plataforma. O módulo é independente: funciona sem Clientes, Produtos, Vendas, PDV e Financeiro e integra-se a eles somente quando estão contratados.

**O documento fiscal não é uma venda.** Emitir, rejeitar ou cancelar um documento não cria nem altera venda, recebimento, baixa, título, estoque ou caixa.

## Provedor

- Contrato `App\Modules\Fiscal\Providers\FiscalProvider`, com capacidades declaradas (`FiscalCapabilities`). Os módulos comerciais nunca dependem de um provedor específico.
- `FiscalProviderRegistry` reúne os provedores implementados. A disponibilidade e os tipos liberados (`fiscal_providers`) são decididos pelo RootAdmin, e o tipo também precisa estar implementado pelo provedor.
- Implementado: **Spedy** (API v1), adaptado da integração em produção do VetorOS (ver `OMNICHANNEL-10.md`).
    - Declara NFS-e, NF-e e NFC-e, consulta, cancelamento, XML, PDF, webhooks, cadastro do emitente, envio de certificado, carta de correção (NF-e) e inutilização de numeração (NF-e e NFC-e).
    - Não declara contingência. Uma nota em contingência no provedor aparece como "Processando" até a autorização.
    - A cobertura de cada município e UF é da Spedy. Quando não há cobertura, o documento volta como rejeição explícita; nada é presumido.

### Conta da plataforma e da empresa

- **Plataforma**: a chave da empresa titular da conta Spedy, informada no RootAdmin.
    - É somente escrita, fica criptografada e nunca é exibida.
    - Sandbox e produção são contas separadas: trocar de ambiente exige a chave do novo ambiente.
- **Empresa**: o cadastro como emissora (`POST /companies`) devolve a chave da emissora uma única vez.
    - Ela é gravada criptografada antes de qualquer outra chamada.
    - Se o CNPJ já existir na conta, o cadastro é bloqueado com orientação, porque a chave não pode ser recuperada.
- **Certificado A1**: enviado direto ao provedor (multipart). Só o titular e a validade ficam gravados; o arquivo e a senha nunca são persistidos nem registrados em log.
- **CSC da NFC-e**: criptografado e nunca devolvido às telas.

## Configuração fiscal (por empresa)

- **Emitente**: razão social (até 80), CNPJ, inscrições, endereço, código IBGE, regime tributário (Simples, excesso de sublimite, MEI, Regime Normal).
- **Emissão**: ambiente (homologação ou produção), tipos habilitados e série por tipo.
- **Padrões da NFS-e**: item da LC 116, alíquota de ISS (0–5%), tipo de tributação e padrão de emissão (NFS-e Nacional/ADN ou do município).
- **Padrões de mercadorias**: unidade, unidade tributável, origem, CFOP interno, CST/CSOSN do ICMS, CST de PIS e COFINS.
- **Credenciamento**: a empresa marca quando o contador concluiu o credenciamento na SEFAZ (NF-e/NFC-e) e a autorização na prefeitura ou no Emissor Nacional (NFS-e). O VetorFlex não consegue conferir isso sozinho.
- **Reforma Tributária (IBS/CBS)**: tratamento definido pelo contador (`ibs_cbs.mode`):
    - `send`: informa IBS/CBS nas notas. CST (3 dígitos) e classificação tributária `cClassTrib` (6 dígitos) padrão, que o item pode substituir; para a NFS-e, CST, classificação e indicador da operação;
    - `not_required`: o contador confirmou que a empresa ainda não precisa informar;
    - sem definição: pendência obrigatória no Regime Normal e "atenção" nos demais regimes.
    - Só CST e classificação são enviados. Alíquotas e valores não são calculados por aproximação (a Spedy só pede o que o contador indicar). Mudar o tratamento desfaz a confirmação tributária.
- **Confirmação tributária**: um responsável confirma os dados, preferencialmente o contador. Alterar regime, padrões, IBS/CBS ou município desfaz a confirmação.

### Roteiro de preparação (`FiscalSettingsService::checklist`)

Mostrado no topo das configurações e, resumido, no painel fiscal (para quem gerencia as configurações). Cada etapa tem situação (concluída, pendente, atenção ou não se aplica), o motivo e o link para a seção que resolve:

1. dados da empresa; 2. inscrições; 3. credenciamento; 4. certificado; 5. configuração tributária (inclui IBS/CBS); 6. séries e numeração; 7. CSC da NFC-e; 8. município da NFS-e; 9. integração Spedy; 10. homologação (nota autorizada em homologação por tipo habilitado).

### Pendências que bloqueiam a emissão (`FiscalSettingsService::blockers`)

- Emissão bloqueada pelo RootAdmin (mostra o motivo e encerra a lista).
- Provedor indisponível ou sem chave na plataforma.
- Tipo não liberado na plataforma ou para a empresa (RootAdmin).
- Tipo não habilitado na empresa.
- Produção com a plataforma em sandbox, ou produção não liberada pelo RootAdmin **para aquele tipo**.
- Emitente não cadastrado no provedor.
- Certificado ausente ou vencido.
- Inscrição estadual ausente (NF-e e NFC-e).
- Dados tributários não confirmados.
- IBS/CBS: Regime Normal sem tratamento definido; ou tratamento `send` com NFS-e sem CST, classificação ou indicador da operação. Item de mercadoria sem CST/classificação (nem no item, nem no padrão) é recusado na pré-visualização.
- NFS-e sem tipo de tributação.
- NFC-e sem ID e CSC.

Nenhum código fiscal é preenchido por aproximação.

- O que falta aparece como pendência em linguagem de negócio.
- As limitações herdadas do VetorOS valem aqui:
    - CST de ICMS com destaque (00, 10, 20…) não é suportado no Regime Normal; apenas 40, 41, 50 e 60;
    - PIS e COFINS com alíquota (CST 01–03) não são suportados.

### Código de benefício fiscal (cBenef)

- **Onde fica**: `products.c_benef` (sugestão do cadastro, `VARCHAR(10)`, nulo por padrão) e `items[].c_benef` no JSON de cada documento, que é o que vale na emissão. O formato é o de `BenefitCode`: 8 ou 10 letras e números, ou `SEM CBENEF`; sempre texto.
- **Envio**: `items[].taxBenefitCode` da Spedy ("Código de Benefício Fiscal [cBenef]"), na NF-e e na NFC-e. Vazio, é omitido. A NFS-e nunca o leva.
- **Conferência** (`FiscalBenefitValidator`, independente do provedor), pela UF do **emitente** e pela data da emissão:
    - bloqueia: código ausente em CST que o exige, código de outra UF, vencido, incompatível com o CST ou que não se aplica ao Simples Nacional;
    - só alerta: código da UF que não consta na versão da tabela, UF sem tabela no sistema, CSOSN 103, 300 e 400 sem código (a tabela oficial é por CST) e observações oficiais do código;
    - nunca sugere código, nem pelo CFOP ou CST. Rascunho incompleto pode ser salvo.
- **Tabelas**: `resources/fiscal/benefits/{UF}/{versão}.json`, transcritas da publicação oficial, com fonte e SHA-256. Vale a mais recente cujo `available_from` já chegou. Para atualizar ou incluir uma UF, acrescente um arquivo; não edite versões antigas.
- **SP**: versão 20260626 (Portaria SRE 70/2025: NF-e e NFC-e desde 06/04/2026). CST 00, 02, 10, 15, 60 e 61 não usam o campo, e `SEM CBENEF` foi desativado em 01/07/2026.

## Ciclo do documento

1. **Rascunho**: avulso ou a partir de uma origem. Salvar nunca transmite. A criação é idempotente (`idempotency_key`).
2. **Pré-visualização**: lista as pendências de configuração e os dados que o provedor recusaria, sem transmitir.
3. **Emissão** (`issue`): valida, muda para "Aguardando processamento" e coloca o job `TransmitFiscalDocument` na fila.
4. **Transmissão**: só quem tira o documento de "Aguardando" transmite. O `integration_id` (UUID gravado na criação) vai em todo envio.
    - Na Spedy, um reenvio atualiza a mesma nota e nunca cria outra.
    - O resumo da solicitação é gravado sem dados pessoais do destinatário.
5. **Resultado**:
    - autorizado (número, série, chave, protocolo);
    - rejeitado ou denegado (motivo "[código] mensagem");
    - falha de comunicação (sem resposta, 429 ou 5xx);
    - recusa do provedor (400), tratada como rejeição corrigível.
6. **Reenvio**: rejeitado (após correção) ou falha de comunicação.
    - Antes de reenviar após falha, o provedor é consultado pelo `integration_id`.
    - Se a nota já chegou, a situação é aplicada e nada é reenviado.
7. **Cancelamento**: somente de autorizados, com justificativa de 15 a 255 caracteres.
    - Recusado: volta a "Autorizado", com histórico.
    - Sem resposta: fica "Cancelamento solicitado" até a consulta.
8. **Arquivos**: autorizados e cancelados têm XML e PDF gravados pelo job `StoreFiscalDocumentFiles`, com 5 tentativas espaçadas.
9. **Carta de correção** (somente NF-e autorizada, permissão `fiscal.issue`): `POST /product-invoices/{id}/corrections` com `letter` (15 a 1.000 caracteres). Detalhes em "Carta de correção" abaixo.

### Estados

Rascunho, Aguardando processamento, Processando, Autorizado, Rejeitado, Denegado, Cancelamento solicitado, Cancelado e Falha de comunicação.

- A situação só avança, pela ordem em `FiscalStatus::rank`. Retornos antigos ou fora de ordem são ignorados, exceto Rejeitado → Processando (reenvio).
- Somente "Autorizado" é apresentado como documento válido.
- Homologação é sempre sinalizada como "sem validade fiscal".
- Documentos transmitidos não podem ser excluídos (trava no modelo). Só um rascunho nunca transmitido pode ser excluído.
- **Imutabilidade**: depois de Autorizado, Denegado, Cancelamento solicitado ou Cancelado, empresa, tipo, origem, ambiente, `integration_id`, destinatário, itens, tributação, totais, referência do provedor, número, série, chave, protocolo e data de emissão não mudam mais (`FiscalDocument::IMMUTABLE_AFTER_AUTHORIZATION`, `LogicException` no modelo). Só a situação, o cancelamento, a carta vigente e os arquivos evoluem.
- **Resposta de outra nota**: antes de aplicar qualquer retorno do provedor, `FiscalDocumentService` confere referência, `integrationId`, CNPJ do emitente e ambiente. Divergência não altera nada e fica no histórico ("provider_mismatch") e na auditoria.
- O histórico (`fiscal_document_events`) é imutável.

## Carta de correção

Histórico completo em `fiscal_document_corrections` (uma linha por pedido, sem exclusão; uma carta registrada não muda mais).

- **Situações**: Aguardando SEFAZ (`pending`), Registrada (`registered`), Recusada (`rejected`), Sem confirmação (`unconfirmed`) e Não registrada (`not_found`).
- **Evidência**: a resposta do `POST` só ecoa o texto. Por isso a carta só vale como registrada quando aparece em `GET /product-invoices/{id}/events` um evento `correctionLetter` com protocolo, posterior ao pedido (tolerância de 10 minutos de relógio). Evento com código e mensagem, sem protocolo, é recusa da SEFAZ.
- **Fluxo** (`FiscalCorrectionService`):
    - trava por nota; uma carta em aberto é conferida antes de aceitar outra, e enquanto continuar em aberto a nova é recusada;
    - até 20 registradas por nota; texto idêntico à carta vigente é recusado;
    - a linha é gravada como "sem confirmação" **antes** da chamada; sem resposta, continua assim e a tela orienta conferir na SEFAZ, sem reenvio cego;
    - recusa do provedor (400): Recusada, sem alterar a nota;
    - aceita: Aguardando SEFAZ e conferência imediata dos eventos.
- **Registro**: sequência = registradas + 1; o documento passa a ter texto, número e data da carta vigente; XML e PDF do evento são gravados (`{empresa}/nfe/correcoes/{ano}/{mês}/{documento}-{carta}.{xml|pdf}`, com SHA-256) e baixados por `fiscal/documents/{id}/corrections/{carta}/{xml|pdf}`.
- **Prazos**: sem evento após 60 minutos (aguardando) ou 15 minutos (sem confirmação), a carta vira "Não registrada" (`fiscal.correction_confirmation_minutes`, `fiscal.correction_unconfirmed_minutes`). O botão "Conferir carta na SEFAZ" e o `fiscal:reconcile` fazem a conferência.
- **Restrições legais** mostradas no formulário: não altera valores, quantidades, impostos, dados do emitente ou destinatário, datas, nem CFOP que mude a natureza (Convênio SINIEF s/nº de 1970, art. 7º, § 1º-A). O prazo legal não é codificado: fica a cargo da SEFAZ e do contador.

## Inutilização de numeração

Tela "Inutilizar numeração" (`/fiscal/disablements`). O histórico fica visível com `fiscal.view`; solicitar, consultar e reenviar exigem `fiscal.cancel`; o XML exige `fiscal.download`.

- **Uso**: números de NF-e ou NFC-e pulados que nunca serão usados. A NFS-e não tem inutilização.
- **Envio**: `POST /{product|consumer}-invoices/disablements` com `series`, `initialNumber`, `finalNumber` e `reason` (15 a 255 caracteres).
- **Escopo**: emitente (CNPJ gravado em `issuer_document`), modelo, série, ano e ambiente.
- **Proteções contra colisão com a emissão** (`guardRange`):
    - a numeração é atribuída pela Spedy na emissão; por isso só são aceitos números **abaixo do maior número já autorizado/transmitido** da série no ambiente. Sem nota numerada, nada é aceito;
    - recusa números já usados por documento transmitido (autorizado, cancelado, denegado). Nota rejeitada mantém o número: deve ser corrigida e reenviada;
    - recusa sobreposição com outra inutilização homologada, em processamento ou sem confirmação do mesmo emitente e ambiente;
    - faixa de no máximo 1.000 números; trava por série; `idempotency_key` no formulário.
- **Sem reenvio cego**:
    - sem resposta, a solicitação fica "Sem confirmação" com `sent_at`;
    - "Consultar" e o reenvio procuram antes a solicitação na Spedy (por id, ou na listagem pela série, faixa e ambiente, preferindo a registrada);
    - só volta a ser enviada se não for localizada após 15 minutos (`fiscal.disablement_recheck_minutes`) e com a confirmação explícita do operador (diálogo com caixa de confirmação; `confirm` aceito no servidor). Cada envio soma `attempts`.
- **Evidência**: inutilização homologada guarda protocolo e XML (`procInutNFe`) em `{empresa}/{tipo}/inutilizacoes/{ano}/{id}.xml`, com SHA-256.
- **Conciliação**: `fiscal:reconcile` consulta as em processamento e sem confirmação, e busca o XML das homologadas que ainda não têm.
- **Situações**: Homologada (`registered`, com protocolo), Em processamento (`inProcessing`), Rejeitada (`rejected`, com o motivo), Erro no provedor (`error`) e Sem confirmação.
- O registro é permanente e não altera documentos, vendas, estoque ou financeiro.

## Webhooks e conciliação

- **Rota**: `POST /webhooks/fiscal/{provider}`, sem sessão e sem CSRF, com limite de 240 por minuto.
- **Autenticação (Standard Webhooks)**:
    - assinatura HMAC-SHA256 de `{webhook-id}.{webhook-timestamp}.{corpo}` com o segredo `whsec_`;
    - tolerância de 5 minutos;
    - comparação em tempo constante;
    - assinatura inválida responde 401.
- **Gravação**:
    - cada evento é gravado uma vez por `webhook-id`;
    - o documento é localizado primeiro pelo `integrationId` e depois pela referência; referência diferente da já gravada no documento faz o evento ser ignorado;
    - um CNPJ do emitente diferente do cadastro da empresa faz o evento ser ignorado.
- **Processamento** (`ProcessFiscalWebhook`): a situação aplicada vem sempre de nova consulta ao provedor com a chave da empresa dona do documento. O conteúdo da notificação nunca é aplicado diretamente.
    - Se o provedor não responder, a notificação fica "com falha" e a fila tenta de novo (5 tentativas espaçadas). Ela não é dada como processada.
- **Registro**: o webhook (`invoice.status_changed`) e o segredo são registrados pelo RootAdmin, que guarda o segredo criptografado.
- **Conciliação**: `fiscal:reconcile`, a cada 5 minutos.
    - Consulta documentos pendentes sem atualização há mais de 2 minutos.
    - Recoloca na fila os que ficaram "Aguardando" por mais de 10 minutos.
    - Marca como falha de comunicação os envios não localizados no provedor após 30 minutos (`fiscal.unconfirmed_after_minutes`).
    - Confere cartas de correção em aberto e inutilizações em processamento ou sem confirmação.
    - Quem tem `fiscal.reprocess` também pode consultar pendentes e reprocessar notificações com falha pelo painel.

## Armazenamento e segurança

- **Disco privado** `fiscal` (`storage/app/private/fiscal`, ignorado pelo Git).
    - Caminho: `{empresa}/{tipo}/{ano}/{mês}/{documento}-{situação}.{xml|pdf}`.
    - Cada arquivo tem o SHA-256 gravado.
- **Entrega**: somente pela rota `fiscal/documents/{id}/files/{xml|pdf}`.
    - Exige o módulo, `fiscal.download` e a empresa do documento.
    - Resposta com `Cache-Control: private, no-store`.
    - O download fica auditado.
- **Integridade**: arquivo ausente ou com hash divergente é obtido de novo no provedor antes da entrega. Não há URL pública.
- **Chaves**: credenciais, CSC e certificado nunca vão às telas nem aos logs. Erros de certificado não registram o corpo da resposta.

## Integrações opcionais (somente com o módulo contratado)

- **Vendas**: "Preparar documento fiscal" na ficha da venda confirmada.
    - Sugere NF-e, ou NFS-e quando só há serviços.
    - Copia itens, rateio de desconto (`net_total`), destinatário e os dados fiscais já cadastrados no produto.
    - Frete e outras despesas não entram automaticamente; a tela avisa.
- **PDV**: NFC-e de um atendimento finalizado, distinta do comprovante não fiscal.
    - Não há emissão automática no caixa.
    - O consumidor só é identificado com CPF ou CNPJ válido.
- **Financeiro**: NFS-e a partir de uma conta a receber, sem baixa.
- **Outras origens**: Produtos, Clientes e Pessoas fornecem só dados de leitura.
- **Unicidade**: um documento ativo por origem e tipo. O rejeitado deve ser corrigido e reenviado; cancelado e denegado liberam um novo.

## Dados fiscais dos itens

- A página "Dados fiscais dos itens" edita, no catálogo compartilhado, os campos NCM, CEST, origem, CFOP, CST/CSOSN, PIS, COFINS, unidade tributável, item da LC 116 e código municipal.
- Só o formato é validado. O filtro "incompletos" ajuda a revisão.

## Classificação do destinatário na NF-e

- **Campos**: indicador de contribuinte do ICMS (1, 2 ou 9), inscrição estadual e consumidor final. O cadastro da pessoa (`parties`) sugere; a NF-e guarda a própria cópia em `fiscal_documents.receiver`.
- **Sem presunção**: ter inscrição não torna o cliente contribuinte. CNPJ sem classificação bloqueia a emissão. Única exceção: CPF sem inscrição e sem indicador segue como não contribuinte e consumidor final.
- **Regras** (`GoodsOperationRules`, independentes do provedor), antes da transmissão:
    - contribuinte exige inscrição válida para a UF (tamanho em todas; dígito verificador em CE, ES, PB, PR, RJ, RS, SC, SE e SP);
    - isento não aceita número de inscrição, e é recusado em AM, BA, CE, GO, MG, MS, MT, PE, RN e SE (em SP, só alerta);
    - não contribuinte exige consumidor final (rejeição 696);
    - CFOP 6107/6108 só com não contribuinte; nota só com CFOPs que não são de venda exige a natureza da operação (`tax_data.operation_nature`).
    - CFOP, impostos e finalidade nunca são trocados para contornar uma rejeição.
- **Spedy**: `receiver.stateTaxNumberIndicator` (`taxPayer`, `exempt`, `nonTaxPayer`), `receiver.stateTaxNumber` (só dígitos, texto) e `isFinalCustomer`. Sem o indicador, a Spedy o deduz da inscrição; por isso ele é sempre enviado.
- **Reenvio de rejeitada**: o provedor é consultado antes. Já autorizada ou em processamento lá, nada é reenviado; sem resposta, o reenvio não acontece. Cada transmissão fica no histórico (`transmitted`).

## Permissões

| Permissão                | Uso                                                  |
| ------------------------ | ---------------------------------------------------- |
| `fiscal.view`            | Painel, central e itens                              |
| `fiscal.create_draft`    | Criar rascunhos                                      |
| `fiscal.edit`            | Editar ou excluir rascunhos e dados fiscais de itens |
| `fiscal.issue`           | Transmitir e enviar carta de correção                |
| `fiscal.cancel`          | Cancelar e inutilizar numeração                      |
| `fiscal.download`        | Baixar XML e PDF                                     |
| `fiscal.export`          | CSV da central e do relatório                        |
| `fiscal.manage_settings` | Configuração, cadastro no provedor e certificado     |
| `fiscal.reprocess`       | Consultar pendentes e reprocessar notificações       |
| `fiscal.view_reports`    | Relatórios                                           |

## RootAdmin (`/rootadmin/fiscal`)

- **Provedor**: disponibilidade, tipos da plataforma, ambiente, chave titular, webhook.
- **Processos** (RELEASE-01): idade do último sinal do agendador e do worker (`ProcessHeartbeat`). Sem eles, transmissão, arquivos, notificações e conciliação param.
- **Por empresa** (o módulo em si é habilitado em Empresas):
    - documentos liberados para a empresa (NF-e, NFC-e, NFS-e individualmente; retirar um tipo retira também a produção dele);
    - bloqueio da emissão com motivo (mínimo 10 caracteres); documentos já enviados continuam sendo consultados;
    - diagnóstico: ambiente, emissora, certificado (vencido, vence em até 30 dias — `fiscal.certificate_warning_days`), tributação e IBS/CBS, pendentes, parados há mais de 1 hora, rejeitados, autorizados em produção;
    - **produção por tipo**, autorizada pelo RootAdmin para os tipos permitidos da empresa. Ao emitir, o VetorFlex valida a configuração, o ambiente, o cadastro da emissora, o certificado e a tributação. A homologação é opcional.
- Tudo fica na auditoria (`fiscal.production_release_changed`, `fiscal.issuance_blocked`, `fiscal.company_access_changed`).

## Demonstração

- `FiscalDemoSeeder` roda só em local e testing, com a Spedy simulada (`Database\Seeders\Support\SimulatedSpedy`). Nenhuma requisição sai do processo.
- Cenários:
    - somente fiscal: NFS-e autorizada, rejeitada, cancelada e um rascunho;
    - fiscal + Vendas (NF-e);
    - fiscal + PDV (NFC-e);
    - fiscal + Financeiro (NFS-e sem baixa).
- CNPJs, chaves e números são fictícios. Repetir o seed não duplica.

## Dependências de homologação real

- Conta Spedy (sandbox: "Plano Desenvolvedor"), com a chave da empresa titular de cada ambiente.
- Webhook registrado pelo RootAdmin.
- Empresa autorizada, com certificado A1 real, inscrições e credenciamento na SEFAZ (NF-e e NFC-e, com CSC) e na prefeitura (NFS-e), conforme a cobertura da Spedy.
- Códigos e alíquotas confirmados pelo contador.
- Autorização de produção pelo RootAdmin para os documentos desejados.

Nenhuma emissão real foi feita nesta etapa.

## Verificações da OMNICHANNEL-11

Documentação da Spedy relida em 28/11/2026. Nenhuma emissão real foi feita.

- **Endpoints confirmados**:
    - NFS-e: `DELETE /v1/service-invoices/{id}` (cancelamento), `POST .../{id}/check-status`, `GET .../{id}/pdf` e `GET .../{id}/xml`;
    - NFC-e: `POST /v1/consumer-invoices/{id}/check-status`;
    - webhook: `POST /v1/webhooks` com `event` (até 80 caracteres) e `url` (até 200).
    - Para o webhook há divergência na documentação: a página de criação aceita `invoice.status_changed`, `invoice.authorized`, `invoice.rejected` e `invoice.canceled`; o VetorFlex registra `invoice.status_changed`.
- **Ainda não confirmados** (validar na homologação):
    - a lista de campos obrigatórios de NF-e e NFC-e: o schema só marca `isFinalCustomer`;
    - o campo `discountAmount` do item, não visto no schema (`additionalProperties` não informado);
    - o status HTTP de criação repetida com o mesmo `integrationId`;
    - o formato do corpo de erro.
- **Formas de pagamento**: `debitCard` e `check` confirmadas e mapeadas. Vale e outras formas seguem `other`.
- **Códigos SPD transitórios**: SPD001, SPD002, SPD006, SPD998 e SPD999 mantêm o documento "Processando", sem reemissão. SPD003, SPD004 e SPD005 são definitivos.
- **Composição dos totais**:
    - NFS-e: `total.invoiceAmount` = soma de quantidade × valor dos itens; `discountUnconditionedAmount` = soma dos descontos.
    - NF-e e NFC-e: `totalAmount` por item = quantidade × valor unitário; desconto por item; um pagamento com o total do documento (itens − descontos).
    - Frete e outras despesas não entram (a tela avisa) e IPI e ICMS-ST não são calculados. O total do documento pode divergir do total da venda quando ela tem frete.
- **IBS/CBS (Reforma Tributária)**:
    - os blocos existem: `items[].taxes.ibsCbs` e `items[].taxes.is` na NF-e e NFC-e; `ibsCbs` no nível da nota na NFS-e;
    - os campos obrigatórios variam com a fase de transição;
    - na NFS-e, é preciso habilitar os campos em Configurações > Geral da Spedy;
    - as alíquotas de transição devem ser conferidas no cronograma oficial.
    - Desde a VETORFLEX-FISCAL-02 o VetorFlex envia CST e classificação quando o contador define o tratamento `send` (ver "Configuração fiscal").
- **Contingência da NFC-e**:
    - exige `consumerInvoice.allowOfflineContingency` com `tokenId` e `csc`;
    - a Spedy decide quando usar a contingência; a nota fica `inContingent` e não pode ser cancelada nesse estado.
    - O VetorFlex não habilita a contingência (não declarada) e trata `inContingent` como "Processando".
    - NF-e usa SVC (transparente); NFS-e não tem contingência.
- **Ambientes**:
    - "Simulação" (NFS-e) só exercita o fluxo, sem validação municipal real;
    - "Homologação" usa a autoridade fiscal sem validade;
    - uma nota aprovada em simulação ainda pode ser rejeitada em produção.
- **Workers e agendador**: a transmissão, os arquivos e os webhooks dependem de `queue:work`; a conciliação, de `schedule:run` (ver `DEPLOYMENT.md`).

## Verificações da VETORFLEX-FISCAL-01

Documentação da Spedy relida em 05/12/2026 (`docs.spedy.com.br`, referência da API e guias). Nenhuma emissão real foi feita. Detalhes em `VETORFLEX-FISCAL-01.md`.

- **Confirmados**:
    - filtro `integrationId` na listagem dos três modelos, e o campo `integrationId` em cada item;
    - novo `POST` com o mesmo `integrationId` atualiza a nota enquanto ela não estiver autorizada, denegada ou cancelada;
    - carta de correção (`/product-invoices/{id}/corrections`, corpo `letter`) e inutilização (`/{product|consumer}-invoices/disablements`, resposta `InvoiceDisablementResultDto`);
    - limite de 60 requisições por minuto e 5 por segundo por chave (429 com `x-rate-limit-*`);
    - `payments[].method` não tem campo de descrição: `other` segue sem `xPag`.
- **Divergências na própria documentação** (validar na homologação):
    - a inutilização aparece no singular (`/disablement`) nos guias e no plural (`/disablements`) na referência; o VetorFlex segue a referência;
    - a resposta da carta de correção, pela referência, só ecoa a carta (sem `eventId`), embora o guia diga que o `eventId` é retornado.
- **Não documentados**: corpo de erro de 400, consulta posterior de uma inutilização e obrigatoriedade de IBS/CBS na NF-e em 2026.

## Verificações da VETORFLEX-FISCAL-02

Documentação da Spedy relida em 05/12/2026. Nenhuma emissão real foi feita. Detalhes em `VETORFLEX-FISCAL-02.md`; roteiro de homologação em `FISCAL-HOMOLOGACAO-SPEDY.md`.

- **Confirmados na referência**:
    - eventos da nota: `GET /{modelo}/{id}/events` (tipo `correctionLetter`, protocolo, código, mensagem, `hasXml`) e arquivos da carta em `GET /product-invoices/{id}/corrections/{eventId}/xml|pdf`;
    - inutilização: `GET /{product|consumer}-invoices/disablements` (paginado; filtros de data e situação, sem série), `GET .../disablements/{id}` e `GET .../disablements/{id}/xml`; o DTO não tem ano;
    - IBS/CBS: `items[].taxes.ibsCbs` (`cst`, `classification`, alíquotas e valores opcionais) na NF-e/NFC-e; `ibsCbs` na NFS-e (`cst`, `classification`, `operationIndicatorCode`, `isPersonalUse`…); configuração `general.taxReformFieldsEnabled` da empresa.
- **A validar na homologação**: aceitação de CST e classificação sem alíquotas e valores; caminho singular ou plural da inutilização; IBS/CBS para o Simples Nacional; comportamento da SEFAZ ao inutilizar número de nota rejeitada.
