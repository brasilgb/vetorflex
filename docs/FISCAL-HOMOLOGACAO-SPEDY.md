# Roteiro de homologação real — Spedy (NF-e, NFC-e e NFS-e)

Roteiro para acompanhar, com uma empresa real e o contador, a homologação de cada modalidade antes da liberação de produção pelo RootAdmin. Escrito na VETORFLEX-FISCAL-02 (05/12/2026). Nada deste roteiro foi executado contra a Spedy real: depende de conta, credenciais e autorização.

**Regras gerais**

- Sempre em **homologação** (ambiente da empresa "Homologação (sem validade fiscal)") e com a conta Spedy de testes. Nunca em produção.
- Dados de destinatário fictícios ou da própria empresa; nenhum dado de cliente real.
- Cada passo registra: data e hora, usuário, `integration_id`, referência Spedy, número/série, protocolo, captura da tela e, quando houver, o XML baixado com o SHA-256 mostrado na tela.
- Um passo que falhar é anotado com a mensagem exata ("[código] mensagem") e corrigido antes de seguir. Não pular etapas.
- Evidências em `docs/evidencias/HOMOLOGACAO-<CNPJ-raiz>-<data>/`, sem certificado, senha, CSC ou chave de API.

## 0. Pré-requisitos comuns

| Item                                                                                    | Quem                     | Como conferir no VetorFlex                                          |
| --------------------------------------------------------------------------------------- | ------------------------ | ------------------------------------------------------------------- |
| Conta Spedy da plataforma (chave titular) e webhook `invoice.status_changed` registrado | RootAdmin                | `/rootadmin/fiscal`: provedor disponível, "Webhook registrado em …" |
| Módulo Documentos Fiscais habilitado para a empresa                                     | RootAdmin                | Empresas → aplicações                                               |
| Tipo liberado para a empresa                                                            | RootAdmin                | `/rootadmin/fiscal`, cartão da empresa, "Liberado para a empresa"   |
| Workers ativos (`queue:work`) e agendador (`schedule:run`)                              | Operação                 | Painel fiscal sem documentos "parados há mais de 1 h"               |
| Usuário com permissões fiscais (emitir, cancelar, baixar, gerenciar configurações)      | Administrador da empresa | Usuários e permissões                                               |
| Responsável pela emissão indicado e com e-mail confirmado                               | Empresa                  | Configurações → "Responsável pela emissão"                          |

**Dados que o contador precisa entregar por escrito** (guardar junto das evidências):

- regime tributário; inscrição estadual e municipal;
- NF-e/NFC-e: CFOP de venda interna (e interestadual, se houver), CST/CSOSN do ICMS, CST de PIS e COFINS, origem, unidade, NCM de cada item;
- NFS-e: item da LC 116, alíquota de ISS, tipo de tributação, padrão (Nacional ou do município), código de tributação municipal se exigido;
- IBS/CBS: se a empresa já deve informar; se sim, CST e `cClassTrib` padrão (mercadorias) e, para NFS-e, CST, classificação e indicador da operação;
- próximo número de cada série, se a empresa já emitia em outro sistema (a numeração é atribuída pela Spedy; divergência precisa ser ajustada na Spedy antes da primeira emissão).

**Configuração no VetorFlex** (`/fiscal/settings`, seguir o roteiro "Preparação para emitir" até restar só "Homologação"):

1. Emitente completo; inscrições.
2. Credenciamento marcado (somente depois de o contador confirmar).
3. Padrões tributários e IBS/CBS conforme o contador; "Confirmar dados tributários".
4. Salvar e "Cadastrar empresa no provedor"; enviar o certificado A1 (.pfx) e conferir a validade mostrada.
5. Ambiente = Homologação; tipos e séries.

## 1. NF-e (modelo 55)

### 1.1 Pré-requisitos específicos

- Credenciamento na SEFAZ do estado como emissor de NF-e em homologação.
- Item com NCM válido; CFOP e CST/CSOSN conforme o contador.
- Destinatário de teste com CNPJ válido e endereço completo (a SEFAZ de homologação exige; usar o da própria empresa se o contador preferir).

### 1.2 Emissão em homologação

1. Novo documento → NF-e avulsa com 1 item. Pré-visualizar: nenhuma pendência.
2. Emitir. Esperado: "Aguardando processamento" → "Processando" → "Autorizado", com número, série, chave de 44 dígitos e protocolo.
3. Repetir a partir de uma **venda** (Vendas → pedido → "Emitir NF-e"): conferir itens, destinatário e origem "Venda" no documento.
4. Conferir no histórico a sequência de eventos e o aviso "Homologação (sem validade fiscal)".

### 1.3 Consulta

- "Consultar situação" no documento autorizado: nada muda, nenhum evento duplicado.
- Conferir na Spedy (painel) que a nota tem o mesmo `integrationId` mostrado em "Dados técnicos (para o suporte)" → "Identificador de integração".

### 1.4 Rejeição e correção

1. Criar NF-e com um dado inválido combinado com o contador (ex.: NCM inexistente).
2. Esperado: "Rejeitado" com "[código] mensagem" da SEFAZ ou da Spedy. Nenhum número consumido como autorizado.
3. Corrigir o rascunho e reenviar: o **mesmo** documento (mesmo `integration_id`) é autorizado. Na Spedy deve existir uma única nota.

### 1.5 Carta de correção

1. Na NF-e autorizada, "Carta de correção" com texto de 15+ caracteres que só altere informação acessória (ex.: descrição do item).
2. Esperado: "Aguardando SEFAZ" e, após a conferência automática ou "Conferir carta na SEFAZ", "Registrada" com nº 1 e protocolo; links XML e PDF.
3. Segunda carta reunindo a anterior + nova correção: nº 2. Conferir que a vigente é a nº 2.
4. Tentar carta com texto idêntico: deve ser recusada pelo VetorFlex, sem chamada ao provedor.
5. **Ponto a validar**: a Spedy aceita a carta e o evento aparece em `/events` com protocolo. Se o evento não aparecer em 60 minutos, a carta vira "Não registrada"; anotar e abrir chamado na Spedy.

### 1.6 Cancelamento

1. Emitir nova NF-e; cancelar com justificativa de 15+ caracteres dentro do prazo.
2. Esperado: "Cancelamento solicitado" → "Cancelado", com XML e PDF de cancelamento.
3. Tentar cancelar nota com carta registrada (permitido pela SEFAZ): anotar o resultado.

### 1.7 Inutilização

1. Só é possível inutilizar números **abaixo** do último número da série. Para criar um "buraco" legítimo em homologação, combinar com a Spedy/contador o ajuste do próximo número (ex.: pular 2 números) e emitir uma nota.
2. Inutilizar a faixa pulada com justificativa. Esperado: "Homologada", protocolo, "Ano", link XML.
3. Tentar inutilizar o número de uma nota autorizada: deve ser recusado pelo VetorFlex.
4. Tentar inutilizar acima do último número: deve ser recusado ("abaixo da última nota").
5. **Ponto a validar**: caminho `/disablements` (plural) aceito pela Spedy; número de nota rejeitada (a SEFAZ costuma exigir que seja reenviada ou inutilizada — confirmar com o contador).

### 1.8 XML e PDF

- Baixar XML e PDF da autorizada, da cancelada, da carta e da inutilização.
- Conferir que o SHA-256 mostrado em "Dados técnicos (para o suporte)" é o do arquivo baixado (`sha256sum`).
- Validar o XML da autorizada no validador da SEFAZ (ou com o contador) e conferir DANFE: emitente, destinatário, itens, totais, "SEM VALOR FISCAL" de homologação.
- A partir de 01/12/2026 o DANFE segue o layout da Reforma (changelog Spedy): conferir que os campos de IBS/CBS aparecem quando enviados.

### 1.9 Webhooks

- Com o webhook registrado, a autorização deve chegar sem clicar em "Consultar". Conferir em Painel → notificações com falha: nenhuma.
- Simular indisponibilidade **do VetorFlex** (parar o servidor por 2 minutos durante uma emissão): ao voltar, a conciliação (`fiscal:reconcile`, 5 minutos) aplica a situação.

### 1.10 Conciliação

- Rodar `php artisan fiscal:reconcile` manualmente após cada cenário pendente e conferir que nada é duplicado.

### 1.11 Falha de comunicação (simulação segura)

Nunca derrubar a rede da Spedy ou forçar erro no ambiente dela. Simular só do lado do VetorFlex:

1. Com o worker parado, emitir: o documento fica "Aguardando processamento". Subir o worker: transmite uma única vez.
2. Bloquear temporariamente a saída para `api.spedy.com.br` no servidor de homologação do VetorFlex (firewall local) e emitir: "Falha de comunicação".
3. Liberar a saída e "Reenviar": o VetorFlex consulta pelo `integration_id` antes; se a nota chegou à Spedy, aplica a situação sem nova nota. Conferir na Spedy: **uma** nota.
4. Repetir com carta de correção: fica "Sem confirmação"; "Conferir carta na SEFAZ" localiza o evento ou, após 15 minutos, marca "Não registrada" — sem reenvio automático.
5. Repetir com inutilização: "Sem confirmação"; "Consultar" localiza na Spedy; o reenvio só é permitido após 15 minutos e com confirmação.

### 1.12 Critérios de aceite (NF-e)

- [ ] Autorizada avulsa e a partir de venda, com número, chave e protocolo.
- [ ] Rejeição mostrada com código e mensagem; correção e reenvio sem nota duplicada na Spedy.
- [ ] Carta registrada com protocolo, XML e PDF; segunda carta com sequência 2.
- [ ] Cancelamento com XML/PDF.
- [ ] Inutilização homologada com protocolo e XML; recusas de faixa inválida.
- [ ] Hashes conferidos; XML validado; DANFE revisado pelo contador.
- [ ] Webhook e conciliação sem duplicidade; falha de comunicação recuperada sem segunda nota.
- [ ] Contador assina a conferência tributária (CFOP, CST/CSOSN, PIS/COFINS, IBS/CBS).

## 2. NFC-e (modelo 65)

### 2.1 Pré-requisitos específicos

- Credenciamento da NFC-e na SEFAZ; **ID do CSC e CSC de homologação** (diferentes dos de produção) informados nas configurações.
- PDV habilitado se for testar a origem PDV.

### 2.2 Emissão em homologação

1. Venda no PDV → "Emitir NFC-e" (origem PDV) e uma NFC-e avulsa.
2. Esperado: "Autorizado", chave e protocolo; DANFE NFC-e com QR Code.
3. Consumidor sem CPF e com CPF: as duas devem ser aceitas.

### 2.3 Consulta, rejeição e correção

- Como em 1.3 e 1.4 (ex.: rejeição por CSC incorreto — trocar o CSC por um inválido, emitir, restaurar e reenviar).

### 2.4 Carta de correção

- **Não existe para NFC-e.** Conferir que o botão não aparece no documento.

### 2.5 Cancelamento

- Cancelar dentro do prazo curto da NFC-e (definido pela SEFAZ do estado; confirmar com o contador). Esperado: "Cancelado" com XML.
- Nota em contingência (`inContingent`) não pode ser cancelada; o VetorFlex não habilita contingência.

### 2.6 Inutilização

- Como em 1.7, escolhendo "NFC-e" e a série da NFC-e.

### 2.7 XML e PDF, webhooks, conciliação e falha de comunicação

- Como em 1.8 a 1.11. Na conferência do DANFE NFC-e, validar a leitura do QR Code (consulta pública de homologação da SEFAZ).

### 2.8 Critérios de aceite (NFC-e)

- [ ] Autorizada a partir do PDV e avulsa; QR Code consultável.
- [ ] Rejeição por CSC tratada e corrigida sem duplicidade.
- [ ] Cancelamento dentro do prazo; carta de correção indisponível.
- [ ] Inutilização homologada com XML.
- [ ] Hashes, webhook, conciliação e falha de comunicação como na NF-e.
- [ ] Contador confere CSOSN/CST, PIS/COFINS e IBS/CBS.

## 3. NFS-e

### 3.1 Pré-requisitos específicos

- Município coberto pela Spedy (confirmar na lista da Spedy) ou NFS-e Nacional (ADN).
- Autorização da prefeitura ou adesão ao Emissor Nacional; inscrição municipal.
- Item da LC 116, alíquota de ISS e tipo de tributação conforme o contador.
- **Atenção ao ambiente "Simulação" da Spedy**: só exercita o fluxo, sem validação municipal real. A homologação vale apenas com o ambiente de homologação do município/ADN.

### 3.2 Emissão em homologação

1. NFS-e avulsa e a partir de um recebimento do Financeiro (origem Financeiro), se contratado.
2. Esperado: "Autorizado" com número e código de verificação/protocolo.
3. Se IBS/CBS = "Informar nas notas": conferir que `ibsCbs` foi aceito (NT 009 da NFS-e Nacional vale em produção desde 01/12/2026). Se rejeitar, anotar a mensagem para o contador.

### 3.3 Consulta, rejeição e correção

- Como em 1.3 e 1.4 (ex.: item da LC 116 incompatível com o município).

### 3.4 Carta de correção e inutilização

- **Não existem para NFS-e.** Conferir que a tela não oferece as ações (a inutilização recusa o tipo NFS-e).

### 3.5 Cancelamento

- Cancelar com justificativa. Alguns municípios exigem prazo ou processo próprio: anotar o comportamento.

### 3.6 XML e PDF, webhooks, conciliação e falha de comunicação

- Como em 1.8 a 1.11. O PDF depende do município; anotar se o município não fornece PDF.

### 3.7 Critérios de aceite (NFS-e)

- [ ] Autorizada no ambiente de homologação do município ou do ADN (não só em "Simulação").
- [ ] Rejeição tratada e corrigida sem duplicidade.
- [ ] Cancelamento com o comportamento do município registrado.
- [ ] XML (e PDF, se houver) com hash conferido.
- [ ] Webhook, conciliação e falha de comunicação como na NF-e.
- [ ] Contador confere LC 116, ISS, tipo de tributação e IBS/CBS.

## 4. Liberação de produção (RootAdmin)

Para **cada tipo** homologado:

1. Responsável pela emissão com e-mail confirmado (link assinado enviado pelo VetorFlex).
2. RootAdmin confere identidade (documento oficial e vínculo com o CNPJ: contrato social, procuração ou cartão CNPJ) fora do sistema e clica "Conferi documento e vínculo com o CNPJ".
3. O cartão da empresa mostra "Pronta para liberar a produção"; "Liberar produção" só fica disponível quando todos os requisitos estão cumpridos.
4. A empresa muda o ambiente para Produção, envia certificado e CSC **de produção** e confirma de novo os dados tributários.
5. Primeira nota de produção acompanhada pelo contador. Em caso de inconsistência: "Bloquear" com motivo.

## 5. Registro final

Para cada modalidade, preencher: data, responsável da empresa, contador, RootAdmin, critérios marcados, pendências e decisão (liberar, liberar com ressalva, não liberar).
