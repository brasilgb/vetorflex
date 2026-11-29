# OMNICHANNEL-13 — Consolidação e preparação da implantação

Etapa de preparação para produção, sem módulos novos, sem ampliar o escopo e sem reestruturar a arquitetura.
Documentos desta etapa:

- `PRODUCTION-DEPLOYMENT.md`: roteiro de implantação na infra-abrasil;
- `PRODUCTION-CHECKLIST.md`: checklist revisado;
- `BACKUP-RESTORE.md`: backup, restauração e a evidência do teste real.

**Nada foi implantado na VPS. Nenhum serviço existente foi alterado.** Toda a validação rodou em contêineres
descartáveis, com projeto Compose, redes e volumes próprios (`vf-o13*`), numa cópia em
`/var/tmp/vetor-scratch/omnichannel-13`.

## 1. Git

**Estado inicial:**

- checkout novo (clone de `origin`);
- `main` = `origin/main` = `origin/omnichannel-12` = `19cbd76`, árvore limpa.

A OMNICHANNEL-12.1 já estava consolidada e publicada: `a3234b1` (auditoria e limpeza) e `19cbd76` (ajuste da CI)
estão em `main`, sobre `012ce65` e `e8a862f` da etapa 12.

- O ramo `omnichannel-12` já é idêntico a `main`. Um pull request dele para `main` não teria diferença, por isso não
  foi criado (e a VPS não tem a CLI `gh`).
- Não houve force push.
- Conferência da árvore: nenhuma credencial, dump, backup, arquivo temporário ou dado de demonstração versionado.
  `.env*` e `correio.md`/`executed.md` ficam fora do Git e da imagem (`.gitignore`, `.dockerignore`).
- Colunas de 2FA mantidas, sem migration.

**Trabalho desta etapa:** ramo `omnichannel-13`, criado a partir de `19cbd76`, com um commit e sem merge em `main`.

- **Push pendente:** o clone da VPS não tem credencial do GitHub (`could not read Username`). A única chave SSH da
  VPS é de deploy do VetorOS e não vale para este repositório. O responsável publica com
  `git push -u origin omnichannel-13`, de uma máquina com acesso, ou configurando uma chave de deploy.
- Depois do push, o pull request `omnichannel-13` → `main` pode ser aberto. O merge definitivo aguarda autorização.

## 2. Infraestrutura

Análise da VPS (`srv1990862`):

- 4 vCPU, 15 GiB de RAM (3,1 GiB em uso pelas aplicações), 4 GiB de swap, 139 GB livres;
- MySQL 8.4 e Redis compartilhados;
- Nginx 1.27 em contêiner com Let's Encrypt;
- rede `infra-abrasil-network` (`172.18.0.0/16`);
- backup diário de todos os bancos (cron 02:30) e renovação de certificados (cron 03:00).

| Item                | Situação                                                                                                  |
| ------------------- | --------------------------------------------------------------------------------------------------------- |
| Compose de produção | `compose.production.yaml` (pilha própria) + **novo** `compose.infra-abrasil.yaml` (integração com a VPS)  |
| PHP e servidor web  | PHP-FPM 8.4 Alpine (`app`), Nginx próprio (`web`), usuário `www-data`, OPcache sem revalidação            |
| MySQL 8.4           | compartilhado, banco e usuário dedicados (padrão das demais); MySQL próprio opcional (perfil `database`)  |
| Redis               | próprio (AOF), nome `vetorflex-redis` na integração; **novo** `maxmemory 192mb` + `volatile-lru`          |
| Workers e agendador | `worker` (`queue:work redis`) e `scheduler` (`schedule:work`), mesma imagem do `app`                      |
| Rede interna        | rede `vetorflex`; só `app`/`worker`/`scheduler` (banco) e `web` (proxy) entram na rede da infra           |
| Persistência        | volumes `vetorflex-storage` (arquivos), `vetorflex-redis`; banco no volume do MySQL da infra              |
| Healthchecks        | todos os serviços; validados (6/6 _healthy_)                                                              |
| Reinicialização     | `restart: unless-stopped` em todos                                                                        |
| Limites de recursos | **novos**: app 1 GiB/1,5 CPU, worker 512 MiB/1, scheduler 256 MiB/0,5, web 128 MiB/0,5, redis 256 MiB/0,5 |
| Proxy reverso       | **novo** modelo de vhost `docker/infra-abrasil/nginx-vetorflex.conf.example`                              |
| Domínio e HTTPS     | domínio ainda não definido (`vetorflex.com.br` não tem DNS); certificado pelo Certbot da infra            |
| Isolamento          | projeto, imagens, Redis, volume e usuário de banco próprios; nenhum serviço existente recriado            |

### Problemas encontrados e corrigidos

1. **O proxy não alcançaria o VetorFlex.** O `compose.production.yaml` publicava o `web` em `127.0.0.1:8090` do
   host, e o Nginx da infra roda num contêiner, onde `127.0.0.1` é ele mesmo. A correção é o override
   `compose.infra-abrasil.yaml`:
    - o `web` entra na rede da infra como `vetorflex-web`, sem porta no host;
    - `app`, `worker` e `scheduler` usam o MySQL compartilhado;
    - o Redis próprio ganha o nome `vetorflex-redis`, porque na rede da infra `redis` já é o Redis compartilhado
      e o nome ficaria ambíguo.
2. **502 depois de reiniciar o `app`.** O Nginx do `web` resolvia `app:9000` uma única vez, na partida. Com o
   `app` reiniciado (inclusive pelo próprio Docker, após uma falha), o IP mudou e o site ficou fora do ar, com o
   `web` apontando para um endereço que passou a ser de outro contêiner. Reproduzido na validação.
    - Correção: `resolver 127.0.0.11` e upstream em variável, o mesmo padrão do Nginx da infra.
    - Comprovado: com outro contêiner ocupando o IP antigo, o `app` reiniciou com IP novo e o `/up` continuou 200,
      sem reiniciar o `web`.
3. **Sem limites de recursos.** Um vazamento de memória no VetorFlex poderia afetar as outras aplicações. Foram
   definidos limites com folga: o uso medido ficou entre 4 % e 15 % de cada limite.

### Recursos medidos (produção simulada, após a jornada completa)

| Serviço   | Memória | Limite  |
| --------- | ------- | ------- |
| app       | 76 MiB  | 1 GiB   |
| worker    | 47 MiB  | 512 MiB |
| scheduler | 36 MiB  | 256 MiB |
| web       | 5 MiB   | 128 MiB |
| redis     | 9 MiB   | 256 MiB |

- **Imagens:** `vetorflex-app` 258 MB e `vetorflex-web` 79 MB por versão.
- **Banco:** dump de 21 KB comprimido na base inicial.
- **CPU:** desprezível em repouso.
- **Estimativa para os primeiros clientes:** cerca de 300 MiB de RAM somados e alguns GB de disco para
  arquivos e backups. Cabe com folga na VPS atual.

## 3. Configuração de produção

`.env.production.example` revisado. Ele não traz nenhuma credencial; o real fica fora do Git, com permissão 600.
Validado na produção simulada:

| Item                    | Resultado                                                                                      |
| ----------------------- | ---------------------------------------------------------------------------------------------- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` (forçados também no compose)                                            |
| `APP_KEY`               | exclusiva por ambiente; o contêiner recusa iniciar sem ela                                     |
| Cookies                 | `secure`, `httponly`, `samesite=lax`; sessão criptografada em Redis                            |
| HTTPS e proxies         | `X-Forwarded-Proto/Host` aceitos da rede Docker; URLs, sitemap e links de e-mail em `https://` |
| Caches                  | config, rotas, eventos e views gerados na partida (`optimize`)                                 |
| Filas                   | Redis; e-mails processados pelo worker                                                         |
| Logs                    | `stderr` → `json-file` com rotação (10 MB × 5 por serviço), sem segredos                       |
| Permissões              | `www-data`; só `storage` e `bootstrap/cache` graváveis                                         |
| Arquivos privados       | `/storage/*` 404; `/.env` 403; imagens só pelo controller com autorização                      |
| Comandos destrutivos    | `migrate:fresh` recusado em produção                                                           |
| SMTP e remetente        | dependem do responsável; `vetorflex:production-check` falha enquanto não forem reais           |
| SPF/DKIM/DMARC          | `abrasilsistemas.com.br`: SPF ok, DKIM ok (`hostingermail-a`), DMARC `p=none`                  |

Nenhuma configuração fictícia foi registrada como operacional. Na produção simulada, o `production-check` aponta
exatamente as falhas esperadas: e-mail (mailer `log` e remetente `.test`) e contato comercial vazio.

## 4. Instalação a partir de banco vazio

Na imagem de produção, com MySQL 8.4.11 vazio:

- `migrate --force`: 38 migrations;
- `db:seed --class=PlatformModuleSeeder --force`:
    - 9 módulos oficiais, todos fora da venda e sem preço;
    - permissões no catálogo;
    - provedores Efí e Spedy cadastrados **indisponíveis** (Spedy em `sandbox`).
- Nenhuma empresa, cliente, produto ou movimentação.
- `db:seed` (sem classe) e `--class=SalesDemoSeeder` recusam os dados de demonstração em produção.

**Primeiro RootAdmin:** o comando `rootadmin:create` já existia e atende ao pedido:

- é interativo e a senha é sempre digitada (`secret`), nunca passada por argumento;
- guarda a senha com hash bcrypt (`$2y$12$`);
- não há senha padrão;
- recusa e-mail existente, sem elevar usuários;
- recusa senha curta;
- registra na auditoria só o e-mail.

Conferido que a senha não aparece nos logs dos contêineres.

## 5. Configuração comercial

O catálogo do RootAdmin já cobre o pedido:

- nome comercial, chamada, descrição, benefícios, categoria, ícone, ordem e preço mensal opcional
  ("sob consulta");
- disponibilidade comercial;
- ativação e desativação por empresa.

As dependências obrigatórias vêm do código e são exibidas no catálogo. A página comercial mostra só o que está à
venda.

**Corrigido:** era possível disponibilizar uma aplicação cuja dependência obrigatória estava fora da venda (o
cliente só descobriria isso ao concluir a escolha) e tirar da venda uma dependência ainda exigida. Agora as duas
operações são recusadas com mensagem explicativa. Foi acrescentado um teste.

Nenhum preço foi definido. Nas validações, os valores (R$ 10,00 e R$ 20,00) existiram só na base simulada.

## 6. Jornada do cliente (ponta a ponta)

Executada por HTTP real contra a produção simulada (imagem de produção, Nginx, worker processando e-mails), por
roteiro automatizado:

| #    | Etapa                                         | Resultado                                                                           |
| ---- | --------------------------------------------- | ----------------------------------------------------------------------------------- |
| 0    | RootAdmin configura e disponibiliza 2 módulos | ok                                                                                  |
| 1–2  | Landing e catálogo                            | ok: só as 2 aplicações à venda                                                      |
| 3–5  | Seleção, dependências, valor total            | ok: total 30,00; módulo fora da venda recusado (422)                                |
| 6    | Cadastro da empresa e do responsável          | ok: nenhuma empresa criada antes da confirmação                                     |
| 7    | Confirmação de e-mail                         | ok: link real do e-mail, assinado                                                   |
| 8    | Início do teste                               | ok: `trial`, 14 dias                                                                |
| 9–10 | Primeiro acesso e painel                      | ok: painel só com os módulos contratados; módulo não contratado 403                 |
| 11   | Uso                                           | ok: cliente cadastrado                                                              |
| 12   | RootAdmin acrescenta módulo                   | ok: Vendas liberado na hora                                                         |
| 13   | Expiração do teste                            | ok: `commercial:expire-trials` → `expired`; leitura 200, escrita bloqueada (422)    |
| 14   | Reativação                                    | ok: contratação registrada → `active`, dados preservados, escrita volta a funcionar |
| —    | Cadastro de empresa pelo RootAdmin            | ok: empresa em teste com os 2 módulos e convite ao responsável                      |
| —    | Recuperação de senha                          | ok: e-mail de redefinição                                                           |

E-mails gerados, um de cada, sem duplicidade:

- confirmação;
- boas-vindas;
- convite;
- fim do teste;
- contratação confirmada;
- redefinição de senha.

Nenhum erro nos logs.

**Observação:** nenhum dos 9 módulos oficiais declara dependência obrigatória (as relações são integrações
opcionais). A resolução automática foi validada pelos testes (`CommercialTest`) e pela nova proteção do catálogo.

Nada precisou ser reimplementado. As correções desta etapa estão nas seções 2 e 5.

## 7. Backup e recuperação

Detalhes e evidências em `BACKUP-RESTORE.md`. Resumo:

- novos scripts `backup-vetorflex.sh` e `restore-vetorflex.sh`;
- **teste real de restauração** em MySQL e volume novos:
    - contagens idênticas;
    - login válido;
    - credencial criptografada legível com a mesma `APP_KEY` e ilegível com outra;
    - SHA-256 do arquivo privado idêntico.
- Corrigida a permissão do pacote de arquivos (644 → 600).
- **Pendente:** cópia fora do servidor. Hoje todos os backups da infra ficam no mesmo disco.

## 8. Integrações Efí e Spedy

O VetorOS foi a referência. As duas integrações do VetorFlex já tinham sido adaptadas dele nas etapas 08 a 10.

| Aspecto                     | VetorOS                                                                 | VetorFlex                                                                   |
| --------------------------- | ----------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| Efí: autenticação           | OAuth2 + certificado (mTLS), arquivo temporário 0600                    | igual (`EfiProvider`)                                                       |
| Efí: webhook                | token na URL, `x-skip-mtls-checking`, confirmação pela API              | igual; URL `webhooks/payments/efi/<token>`; webhook nunca confirma sozinho  |
| Efí: idempotência           | transação pendente reutilizada                                          | única por `endToEndId`; uma cobrança aberta por origem                      |
| Spedy: webhook              | assinatura HMAC com tolerância de 300 s; `event_id` único               | assinatura verificada (`hash_equals`); eventos registrados e reprocessáveis |
| Credenciais                 | criptografadas com a `APP_KEY`                                          | criptografadas; plataforma no RootAdmin, empresa nas configurações          |
| Isolamento                  | por tenant                                                              | por empresa (`company_id`), contas Efí da própria empresa                   |
| Cobrança da assinatura SaaS | `SaasPaymentService` (Efí) + NFS-e da plataforma (`SaasInvoiceService`) | **não existe**: a contratação é registrada manualmente pelo RootAdmin       |

**Separação exigida:** no VetorFlex, o módulo Pagamentos cobra os **clientes dos assinantes** pela conta Efí de
cada empresa. A futura cobrança da **assinatura** do VetorFlex deve ser um componente da plataforma, separado
desse módulo, com conta Efí e credenciais próprias da ABrasilSistemas.

- O `SaasPaymentService` e o `SaasInvoiceService` do VetorOS são o modelo reaproveitável. Regras dele que valem
  aqui: confirmar sempre pela API, reutilizar a transação pendente e nunca recorrer a outro gateway.
- Não foi implementado: fica para uma etapa autorizada.

**Requisitos para homologação:**

- **Efí:**
    - conta da ABrasilSistemas e conta de uma empresa piloto;
    - certificados de homologação;
    - chave Pix;
    - decisão sobre mTLS no servidor e lista de IPs;
    - registro do webhook com HTTPS público;
    - cobrança e devolução de teste conciliadas.
- **Spedy:**
    - chave da plataforma em `sandbox`;
    - empresa piloto com certificado A1;
    - campos pendentes do `FISCAL.md`;
    - IBS/CBS com o contador;
    - webhook registrado e emissão e cancelamento de teste em homologação.

**Situação:** os provedores continuam indisponíveis e nenhuma emissão fiscal ou movimentação financeira real está
liberada. O e-commerce segue fora do escopo.

## 9. Revisão de experiência

Passagem automatizada com Chromium (Playwright) na produção simulada.

- **Telas cobertas:**
    - públicas: landing, cadastro, login, recuperação de senha, termos e privacidade;
    - confirmação de e-mail (usuário não verificado);
    - cliente: painel, clientes, vendas (estado vazio), aplicações da empresa e segurança;
    - RootAdmin: visão geral, empresas e catálogo.
- **Variações:** modos claro e escuro, em 1440 px e 390 px.

**Resultado: 60 capturas, 0 problemas.** Nenhuma rolagem horizontal, imagem quebrada, erro de console ou resposta
de erro.

- A galeria da landing carrega por _lazy loading_, e a miniatura de celular fica oculta abaixo de `sm`, como
  previsto.
- Não houve correção visual: nada objetivo foi encontrado, e a reformulação estava fora do escopo.
- As capturas ficaram em `/var/tmp/vetor-scratch/omnichannel-13/visual/out/`, fora do repositório.

## 10. Testes

| Verificação                       | Resultado                                               |
| --------------------------------- | ------------------------------------------------------- |
| Regressão SQLite                  | **590/590** (5117 asserções)                            |
| Regressão MySQL 8.4.11            | **590/590** (4 processos, bancos `*_test_N` conferidos) |
| Pint                              | aprovado (640 arquivos)                                 |
| PHPStan                           | 0 erros                                                 |
| TypeScript (`tsc --noEmit`)       | 0 erros                                                 |
| `vp check` (formatação e lint)    | aprovado, 0 avisos                                      |
| `npm run build`                   | aprovado                                                |
| Imagem de produção (`app`, `web`) | compilada: 258 MB / 79 MB                               |
| Instalação limpa                  | aprovada (seção 4)                                      |
| Jornada ponta a ponta             | aprovada (seção 6)                                      |
| Backup e restauração              | aprovados (seção 7)                                     |
| Revisão visual                    | 60 capturas, 0 problemas                                |

Ambiente de teste: contêiner com a base PHP da imagem de produção, mais Composer e Node.

## 11. Configurações que dependem do responsável

- Autorização do merge em `main` e da implantação.
- Domínio do VetorFlex e DNS.
- Conta de e-mail remetente (institucional ou própria) e, se for outro domínio, SPF, DKIM e DMARC.
- DMARC de `abrasilsistemas.com.br` hoje em `p=none`.
- Contato comercial (e-mail e WhatsApp).
- Preços e quais aplicações abrir para venda.
- Dados do primeiro RootAdmin.
- Cofre para a `APP_KEY` e o `.env.production`.
- Destino da cópia de backup fora do servidor.
- Contas Efí e Spedy para homologação.
- Revisão jurídica dos termos.

## 12. Parecer de prontidão

**A plataforma está pronta para implantação técnica**, assim que as configurações da seção 11 forem fornecidas e
houver autorização.

- A imagem, a instalação limpa, a jornada completa, o backup com restauração e a integração com a infra foram
  validados em produção simulada.
- Os três defeitos de infraestrutura encontrados (proxy inalcançável, 502 após reinício e ausência de limites)
  foram corrigidos e comprovados.
- **Integrações fiscais e financeiras reais permanecem bloqueadas** até a homologação.
- A OMNICHANNEL-14 não foi iniciada.
