# Checklist de produção — VetorFlex (RELEASE-01)

Atualizado na VETORFLEX-RELEASE-01 (05/12/2026). Substitui `PRODUCTION-CHECKLIST.md` (OMNICHANNEL-12), que fica como histórico. Procedimentos detalhados, rollback e restauração em `DEPLOYMENT.md`.

> **Duas liberações separadas.** Publicar a _plataforma_ (página comercial, cadastro, teste de 14 dias, módulos de gestão) não libera as _integrações reais_. Emissão fiscal (Spedy) e cobrança Pix (Efí) continuam bloqueadas até a homologação (seção 8), mesmo com a plataforma no ar.

Legenda: **[A]** conferido por `php artisan vetorflex:production-check`; **[M]** conferência manual; **[R]** já verificado nesta release em ambiente local (repetir no servidor).

## 1. Autorização e versão

- [ ] [M] Autorização expressa do responsável para publicar. Nenhum push ou deploy sem ela.
- [ ] [M] `main` local revisado (commits da FISCAL-01, FISCAL-02, cadastro sem verificação e RELEASE-01) enviado ao repositório oficial, sem `--force`. Tag da versão criada.
- [x] [R] Regressão completa no SQLite e no **MySQL 8.4.13** (contêiner temporário): todos os testes aprovados (ver `VETORFLEX-RELEASE-01.md`).

## 2. Servidor e imagens

- [ ] [M] DNS apontando para a VPS; portas 80/443 liberadas; demais fechadas.
- [ ] [M] Imagens construídas a partir da tag: `docker compose -f compose.production.yaml build` (alvos `app` e `web`).
- [ ] [M] Proxy HTTPS da `infra-abrasil` (Nginx + Certbot) encaminhando para `VETORFLEX_HTTP_BIND` (padrão `127.0.0.1:8090`); renovação automática ativa.
- [ ] [M] `.env.production` a partir de `.env.production.example`, fora do Git, permissão `600`.

## 3. Segredos

- [ ] [A] `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` definida, `APP_URL` com `https://`.
- [ ] [M] **Cópia da `APP_KEY` em cofre separado do servidor.** Sem ela, certificados digitais, CSC, chaves Spedy/Efí e backups ficam ilegíveis.
- [ ] [M] Senhas próprias do VetorFlex (banco, Redis, SMTP), sem reaproveitar credenciais de outros sistemas.
- [ ] [M] Nenhum certificado, senha, CSC ou chave em arquivo versionado, log, captura ou evidência.

## 4. Banco de dados (MySQL 8.4)

- [ ] [M] Banco e usuário dedicados, privilégios só nesse banco, `utf8mb4_unicode_ci`.
- [ ] [A] MySQL 8.4 (o comando alerta se for MariaDB ou outra versão).
- [ ] [M] Backup antes de qualquer migration (`mysqldump --single-transaction --routines --triggers`).
- [ ] [M] `php artisan migrate --force` (manual, nunca automático). Novas nesta versão: `2026_12_05_100000_add_fiscal_corrections_and_disablements` e `2026_12_05_110000_fiscal_homologation_readiness`.
- [x] [R] Base vazia em modo produção no MySQL 8.4: 41 migrations, catálogo com 9 módulos, nenhum usuário/empresa; seeders de demonstração recusados; as duas migrations fiscais desfazem e refazem sem erro. `migrate:fresh` e `rollback` são bloqueados em produção.
- [ ] [M] `php artisan db:seed --force` (só catálogo e provedores, indisponíveis).
- [ ] [A] Nenhuma migration pendente.
- [ ] [M] `php artisan rootadmin:create` (senha digitada, nunca em argumento).

## 5. Processos

- [ ] [M] Serviços `app`, `web`, `worker`, `scheduler` e `redis` _healthy_ (`docker compose ps`).
- [ ] [A] Fila em Redis; cache e sessão em Redis; `storage/app` gravável.
- [ ] [A] **Agendador e worker ativos**: sinais de vida gravados pelo agendador (a cada minuto) e pelo worker (job a cada 5 minutos). O `production-check` mostra a idade de cada sinal; o RootAdmin → Documentos fiscais também. Logo após a primeira subida, aguarde 5 minutos.
- [ ] [M] Rotinas do agendador: conciliação fiscal (5 min), pagamentos (15 min), expiração (00:10) e aviso (09:00) do teste, recorrências financeiras, orçamentos vencidos.
- [ ] [M] Logs com rotação (`json-file` 10 MB × 5), sem dados sensíveis.

## 6. E-mail

- [ ] [A] `MAIL_MAILER=smtp`, host definido, remetente no domínio da ABrasilSistemas.
- [ ] [M] SPF, DKIM e DMARC do domínio remetente.
- [ ] [M] Testes reais com uma empresa de teste:
    - cadastro público → **boas-vindas** (confirma o cadastro; não há verificação obrigatória de e-mail);
    - "Esqueci minha senha" → recuperação;
    - RootAdmin cadastra empresa com responsável novo → **convite**;
    - responsável fiscal → **link de confirmação de e-mail** (Configurações fiscais → Responsável pela emissão);
    - avisos de fim de teste e de teste encerrado; confirmação de contratação.

## 7. Segurança

- [ ] [A] `SESSION_SECURE_COOKIE=true`; `SESSION_ENCRYPT=true` (recomendado).
- [ ] [M] Cabeçalhos do Nginx (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`) e HSTS.
- [ ] [M] `robots.txt` libera só páginas públicas; áreas privadas com `X-Robots-Tag: noindex`.
- [ ] [M] Limites ativos (login 5/min, cadastro 5/min, contato 10/h, responsável fiscal 6/min) com o cache em Redis.
- [ ] [M] Webhooks `webhooks/payments/*` e `webhooks/fiscal/*` só por HTTPS; segredos cadastrados nos provedores.
- [ ] [M] Banco, Redis e phpMyAdmin não expostos publicamente.
- [x] [R] Revisão de rotas: todas as rotas das aplicações exigem empresa ativa e permissão do módulo (no middleware ou no controller); registros de outra empresa respondem 404; o RootAdmin exige `root.admin`; a gestão da empresa exige o proprietário.
- [ ] [M] **Risco aceito**: sem verificação de e-mail no cadastro, alguém pode criar conta com e-mail de terceiros. Mitigações: limite de 5 cadastros/min por IP, e-mail de boas-vindas ao dono do endereço, verificação obrigatória do responsável fiscal antes da produção fiscal. Reavaliar se houver abuso.

## 8. Integrações reais (liberação separada)

- [ ] [M] **Fiscal (Spedy)**: seguir `FISCAL-HOMOLOGACAO-SPEDY.md` por modalidade (NF-e, NFC-e, NFS-e). Produção liberada **por tipo** no RootAdmin somente após nota autorizada em homologação, certificado vigente, tributação e IBS/CBS confirmados pelo contador, responsável com e-mail confirmado e identidade conferida.
- [ ] [M] **NFC-e sem contingência offline**: a emissão depende de conexão com a Spedy/SEFAZ. Informar ao cliente antes da venda.
- [ ] [M] Certificados: o RootAdmin mostra vencidos e a vencer em 30 dias; a emissão bloqueia certificado vencido.
- [ ] [M] **Pagamentos (Efí)**: conta real em homologação; mTLS e IPs decididos (`PAYMENTS.md`); webhook registrado; cobrança de teste conciliada.
- [ ] [M] Nenhuma emissão ou cobrança real antes desses itens.

## 9. Comercial

- [ ] [M] Valores mensais definidos no RootAdmin (ou "sob consulta" mantido conscientemente).
- [ ] [M] Aplicações à venda conforme o catálogo real. Documentos Fiscais e Pagamentos só como piloto acompanhado até a homologação.
- [ ] [M] Contato comercial (`COMMERCIAL_CONTACT_EMAIL`, WhatsApp opcional).
- [ ] [M] Termos de uso e política de privacidade revisados juridicamente.
- [ ] [M] Cobrança da assinatura do VetorFlex: ainda manual (RootAdmin registra a contratação). Definir o processo comercial antes da primeira renovação.

## 10. Backups e recuperação

- [ ] [M] Backup diário do banco e do volume `vetorflex-storage` (XML/PDF fiscais, cartas, inutilizações, imagens, anexos), com retenção e cópia fora do servidor.
- [ ] [M] Restauração testada em ambiente separado (banco + arquivos + `APP_KEY`).
- [ ] [M] Rollback: imagem anterior (`VETORFLEX_TAG`), backup pré-migration e procedimento de `DEPLOYMENT.md`.

## 11. Verificação final

```bash
docker compose -f compose.production.yaml exec app php artisan vetorflex:production-check
curl -fsS https://<domínio>/up
curl -fsSI https://<domínio>/login | grep -i x-robots-tag
```

- [ ] [A] `production-check` sem **FALHA** e com agendador e worker em OK.
- [ ] [M] Jornada no navegador (desktop e celular): página comercial → cadastro → painel → uma operação em cada aplicação contratada → teste encerrado (empresa de teste) → RootAdmin.
- [ ] [M] Monitoramento externo de `/up`.
