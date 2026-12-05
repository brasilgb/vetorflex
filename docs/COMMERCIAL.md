# Estrutura comercial (`app/Modules/Commercial`)

Página pública, cardápio de aplicações, cadastro com período de teste, provisionamento e gestão comercial pelo RootAdmin. Não é um módulo contratável: é a camada de plataforma que cria e administra as empresas assinantes.

## Catálogo como fonte única

- `platform_modules` guarda os dados técnicos (dependências, permissões, situação de desenvolvimento) e os dados comerciais:
    - `name`, `tagline`, `description`, `benefits`, `icon`, `category`, `sort_order`;
    - `monthly_price`, opcional: sem valor, a aplicação aparece como "valor sob consulta".
- `ApplicationCatalog`:
    - oferece no cardápio público só aplicações **implementadas e disponibilizadas** pelo RootAdmin;
    - `quote()` resolve as dependências (transitivas, em ordem topológica, recusando ciclos) e soma os valores configurados.
    - Seleção, dependências e valores são sempre recalculados no servidor: preço ou permissão enviados pelo navegador são ignorados.
- **Seeder**: `PlatformModuleSeeder` traz textos iniciais e **nenhum valor**.
    - Não sobrescreve nome, descrição, textos, valores, ordem ou disponibilidade já editados pelo RootAdmin.
    - Só atualiza os dados técnicos.

## Cadastro público

Jornada `/cadastro`: aplicações → revisão (`POST /cadastro/revisao`) → responsável → empresa e aceite dos termos.

1. `SignupService::register` (transação) cria o usuário e o registro `signups`.
    - O registro guarda as aplicações, a empresa, a versão dos termos, o aceite e o IP.
    - Não há verificação obrigatória de e-mail (decisão de 05/12/2026): o acesso é liberado logo após o cadastro. A confirmação de e-mail só é pedida ao responsável pela emissão fiscal, antes da liberação de produção (`FISCAL.md`).
2. **Idempotência**:
    - a mesma `idempotency_key` com a mesma senha retoma a sessão sem duplicar;
    - com outra senha, vale a regra de e-mail único.
    - **Limites**: 5 cadastros por minuto por IP; 10 contatos por hora por IP; o formulário de contato tem campo-armadilha contra robôs.
3. **Provisionamento**:
    - logo após o cadastro, o `CompanyProvisioning` cria a empresa e o responsável recebe o e-mail de boas-vindas, que confirma o cadastro;
    - se falhar (por exemplo, uma aplicação saiu da venda), o cadastro fica `failed` e o painel tenta de novo a cada acesso, sem duplicar (chave `signup:<chave>`).
4. **Painel**: o responsável entra direto no painel, com as boas-vindas do primeiro acesso. A empresa recém-criada é selecionada automaticamente. Um usuário com uma só empresa também.

## Provisionamento (`CompanyProvisioning`)

O mesmo serviço atende o cadastro público e o RootAdmin, sem regras duplicadas. Em uma transação, ele cria:

- a empresa: nome, identificador único, documento, fuso, moeda, origem `public`, `admin` ou `demo`;
- o vínculo do proprietário;
- as aplicações e dependências, na ordem, via `ModuleActivationService` (com auditoria);
- o período de teste.

As permissões iniciais são implícitas: o proprietário tem todas as permissões dos módulos habilitados. As configurações de cada módulo usam padrões próprios e nascem no primeiro uso.

- **Idempotência**: `companies.provisioning_key` é única.
- **Ampliar ou reduzir**: `addApplications` e `removeApplication`. Uma dependência de aplicação ativa não sai, e os dados são preservados.

## Período de teste (`TrialService`)

- **Situação comercial** (`companies.commercial_status`): `trial`, `active` (contratada) ou `expired`. É independente de `companies.status` (ativa ou suspensa pelo RootAdmin).
- **Vigência**: definida e conferida só no servidor (`trial_started_at`, `trial_ends_at`). Empresas anteriores à etapa ficam como contratadas.
- **Vencido o teste**:
    - os dados seguem acessíveis para consulta;
    - qualquer gravação nas rotas empresariais é recusada com orientação (`ResolveTenant`, erro `subscription`);
    - a área logada mostra um aviso permanente (`tenant.blocksWrites`) com o link de contratação, e o motivo da recusa aparece como notificação em qualquer formulário (RELEASE-01);
    - `commercial:expire-trials` marca os vencidos todo dia, mas o bloqueio vale pelo vencimento mesmo antes da rotina.
- **Contratação**:
    - não há cobrança automática;
    - o RootAdmin registra a contratação com a referência (auditado);
    - o RootAdmin prorroga o teste com justificativa (auditado).
- Ativar, desativar ou reativar aplicações **não** reinicia o teste.
- A cobrança da assinatura do VetorFlex é separada do módulo Pagamentos, que trata do que as empresas recebem dos próprios clientes. Ela ainda não existe (pendência comercial).

## RootAdmin

- **Catálogo de aplicações**: editar dados comerciais e valor; disponibilizar ou retirar da venda.
- **Empresas**:
    - cadastro com proprietário (conta existente é vinculada; conta nova recebe link para definir a senha), aplicações com dependências e dias de teste, ou já contratada;
    - filtros por situação (em teste, contratadas, teste encerrado, suspensas);
    - início e vencimento do teste e composição com valor de referência;
    - prorrogação, contratação, suspensão e reativação.
- **Contatos comerciais**: pedidos enviados pela página pública.
- **Integrações por empresa**:
    - a liberação de produção fiscal continua em Documentos fiscais;
    - Pagamentos usa a conta da própria empresa no provedor.

## Páginas públicas

- `/`: página comercial com o cardápio real, imagens da interface real (geradas do ambiente de demonstração em `public/images/landing`, exibidas só se existirem), perguntas frequentes e contato.
- `/termos` e `/privacidade`: versão `config('commercial.terms_version')`. **O texto precisa de revisão jurídica antes da publicação.**

## E-mails da jornada (OMNICHANNEL-12)

Todos usam o tema `vetorflex`, que traz o logotipo, o rodapé da ABrasilSistemas e o texto em português. As notificações novas ficam em `app/Modules/Commercial/Notifications` e vão para a fila (exceto a recuperação de senha, que segue o Fortify).

| Mensagem                                                     | Quando                                                                                   | Proteção contra duplicidade                                                                    |
| ------------------------------------------------------------ | ---------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| Recuperação de senha                                         | "Esqueci minha senha" (Fortify)                                                          | Limite do broker de senhas                                                                     |
| Convite (`CompanyInvitation`)                                | RootAdmin cadastra empresa com responsável novo; link com o token de senha e `convite=1` | Um por cadastro                                                                                |
| Confirmação de empresa criada (`CompanyCreatedNotification`) | RootAdmin cadastra empresa para responsável que já tem conta                             | Um por cadastro                                                                                |
| Boas-vindas (`WelcomeNotification`)                          | Ambiente do cadastro público pronto, já confirmando a criação da empresa                 | Troca condicional de situação do `Signup` (uma só vez, mesmo com repetição do provisionamento) |
| Fim do teste próximo (`TrialEndingNotification`)             | `commercial:remind-trials` (diário, 09:00), `commercial.trial_reminder_days` antes       | `companies.trial_reminder_sent_at`                                                             |
| Teste encerrado (`TrialEndedNotification`)                   | `commercial:expire-trials` (diário, 00:10)                                               | `companies.trial_ended_notified_at`                                                            |
| Contratação confirmada (`ContractConfirmedNotification`)     | Primeira contratação registrada pelo RootAdmin                                           | Só quando `contracted_at` estava vazio                                                         |

A prorrogação do teste limpa as duas marcas de aviso, para que os avisos voltem a valer no novo prazo.

## Telas de acesso e da conta (OMNICHANNEL-12)

- `auth/select-company`: aparece quando não há empresa ativa e trata quatro casos:
    - escolha entre várias empresas;
    - empresa suspensa, com o motivo e o contato;
    - conta sem vínculo, ou acesso ao RootAdmin;
    - cadastro cujo ambiente ainda não foi criado, com nova tentativa.
- `auth/trial-ended` (`/assinatura`): período de teste encerrado. Os dados continuam preservados e consultáveis, a gravação fica bloqueada e a tela leva ao contato comercial. Com o teste ativo ou a empresa contratada, a rota volta ao painel.
- `auth/reset-password?convite=1`: o mesmo fluxo seguro de senha, com o texto de aceite de convite.
- Primeiro acesso: logo após o cadastro, o painel mostra as boas-vindas uma única vez.
- **Ajuda e suporte** (menu do usuário, RELEASE-01): abre um e-mail para `COMMERCIAL_CONTACT_EMAIL` com o nome da empresa no assunto; sem e-mail configurado, leva ao formulário de contato da página pública. O WhatsApp continua só nas páginas públicas.
- **Dias restantes do teste**: contados em dias de calendário no fuso da empresa, sem contar o dia atual (14 no dia do cadastro; "último dia" no vencimento).
