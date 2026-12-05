# Checklist de implantação — VetorFlex

> **Histórico.** Substituído por `VETORFLEX-CHECKLIST-PRODUCAO.md` (RELEASE-01, 05/12/2026), que inclui o cadastro sem verificação de e-mail, a liberação fiscal por tipo e o sinal de vida do agendador e do worker.

Criado na OMNICHANNEL-12 e revisado na OMNICHANNEL-13. Complementa `PRODUCTION-DEPLOYMENT.md` (roteiro na infra-abrasil), `BACKUP-RESTORE.md` e `DEPLOYMENT.md` (procedimentos detalhados, rollback e restauração).

> **Separação obrigatória.** Publicar a _plataforma_ (página comercial, cadastro, teste, módulos de gestão) é diferente de liberar as _integrações reais_. Emissão fiscal (Spedy) e cobrança Pix (Efí) continuam bloqueadas até a homologação descrita na seção 8, mesmo com a plataforma no ar.

Legenda: **[A]** automatizado por `php artisan vetorflex:production-check`; **[M]** conferência manual.

## 1. Autorização e versão

- [ ] [M] Autorização expressa do responsável para publicar (nenhum deploy sem ela).
- [ ] [M] Ramo consolidado e revisado no repositório oficial, sem `--force`. Tag da versão criada.
- [ ] [M] Regressão completa aprovada no SQLite **e no MySQL 8.4** (ver `OMNICHANNEL-12.md`).

## 2. Servidor e imagens

- [ ] [M] DNS do domínio do VetorFlex apontando para a VPS; portas 80/443 liberadas; demais portas fechadas.
- [ ] [M] Imagens construídas a partir da tag: `docker compose -f compose.production.yaml build` (alvos `app` e `web`).
- [ ] [M] Na VPS da infra-abrasil, subir sempre com o override `compose.infra-abrasil.yaml` (MySQL compartilhado e entrada pelo Nginx da infra, que é um contêiner e não alcança o `127.0.0.1` do host). Roteiro: `PRODUCTION-DEPLOYMENT.md`.
- [ ] [M] Vhost de `docker/infra-abrasil/nginx-vetorflex.conf.example` no Nginx da infra (proxy para `vetorflex-web:80`), `nginx -t` e certificado Let's Encrypt. Renovação automática do certificado ativa.
- [ ] [M] `.env.production` criado a partir de `.env.production.example`, fora do Git, com permissão `600`.

## 3. Segredos

- [ ] [A] `APP_ENV=production`, `APP_DEBUG=false`.
- [ ] [A] `APP_KEY` gerada **uma única vez** (`php artisan key:generate --show`).
- [ ] [M] **Cópia da `APP_KEY` em cofre separado do servidor** (gerenciador de senhas da empresa). Sem ela, certificados digitais e credenciais Efí/Spedy criptografados ficam ilegíveis, inclusive nos backups.
- [ ] [A] `APP_URL` com `https://`.
- [ ] [M] Senhas próprias do VetorFlex (banco, Redis, SMTP). Nenhuma credencial copiada de outro sistema.

## 4. Banco de dados (MySQL 8.4)

- [ ] [M] Banco e usuário dedicados (`vetorflex` / `vetorflex_user`), com privilégios só nesse banco, `utf8mb4_unicode_ci`.
- [ ] [A] Conexão com o MySQL 8.4 (o comando alerta se for MariaDB ou outra versão).
- [ ] [M] Backup antes de qualquer migration (`mysqldump --single-transaction --routines --triggers`).
- [ ] [M] `docker compose -f compose.production.yaml exec app php artisan migrate --force` (nunca automático).
- [ ] [M] `php artisan db:seed --class=PlatformModuleSeeder --force` (catálogo; os demonstrativos **não** rodam em produção).
- [ ] [A] Nenhuma migration pendente.
- [ ] [M] `php artisan rootadmin:create` (senha digitada, nunca em argumento).

## 5. Processos

- [ ] [M] Serviços `app`, `web`, `worker`, `scheduler` e `redis` com `docker compose ps` em _healthy_.
- [ ] [A] Fila em Redis (`QUEUE_CONNECTION=redis`); [M] worker ativo (e-mails, notificações fiscais e de pagamento dependem dele).
- [ ] [M] Agendador ativo (`schedule:work`): conciliação de pagamentos (15 min), fiscal (5 min), expiração e avisos do teste, recorrências, orçamentos vencidos.
- [ ] [A] Cache e sessão em Redis; [A] `storage/app` gravável (volume `vetorflex-storage`).
- [ ] [M] Logs: `docker compose logs` (rotação `json-file` 10 MB × 5). Erros 500 aparecem com contexto, sem dados sensíveis.

## 6. E-mail (SMTP da ABrasilSistemas)

- [ ] [A] `MAIL_MAILER=smtp`, `MAIL_HOST` definido e remetente real (`MAIL_FROM_ADDRESS` no domínio da ABrasilSistemas, não `.local`/`.test`).
- [ ] [M] SPF, DKIM e DMARC do domínio remetente incluem o servidor SMTP.
    - Situação em 29/11/2026 de `abrasilsistemas.com.br` (OMNICHANNEL-13): SPF `include:_spf.mail.hostinger.com ~all` ok; DKIM `hostingermail-a` publicado com chave (`-b` e `-c` com chave vazia); DMARC `p=none` (só monitora; endurecer para `quarantine` após acompanhar os relatórios). Se o remetente for outro domínio, repetir a conferência.
- [ ] [M] Testes reais: cadastro → **verificação de e-mail**; "Esqueci minha senha" → **recuperação**; RootAdmin cadastra empresa com novo responsável → **convite**; boas-vindas após a verificação.
- [ ] [M] Avisos de teste (fim próximo e encerrado) e confirmação de contratação, conferidos com uma empresa de teste.

## 7. Segurança

- [ ] [A] `SESSION_SECURE_COOKIE=true`; [A] `SESSION_ENCRYPT=true` (recomendado).
- [ ] [M] Cabeçalhos do Nginx (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`) presentes; HSTS no proxy HTTPS.
- [ ] [M] `robots.txt` em produção libera só as páginas públicas; `sitemap.xml` com o domínio correto; áreas privadas com `X-Robots-Tag: noindex`.
- [ ] [M] Limites de tentativa ativos (login 5/min, cadastro 5/min, contato 10/h) — exigem o cache compartilhado (Redis).
- [ ] [M] Webhooks: URLs `webhooks/payments/*` e `webhooks/fiscal/*` acessíveis só por HTTPS; segredos cadastrados nos provedores.
- [ ] [M] phpMyAdmin/portas de banco não expostos publicamente.

## 8. Integrações reais (liberação separada)

- [ ] [M] **Fiscal (Spedy):** homologação em _sandbox_ com empresa autorizada; campos pendentes confirmados (`FISCAL.md`); IBS/CBS definidos com o contador; só então liberar produção **por empresa** no RootAdmin.
- [ ] [M] **Pagamentos (Efí):** conta real em homologação; mTLS e lista de IPs decididos (`PAYMENTS.md`); webhook registrado; cobrança de teste conciliada.
- [ ] [M] Nenhuma emissão ou cobrança real antes desses itens.

## 9. Comercial

- [ ] [M] Valores mensais definidos no RootAdmin (ou "sob consulta" mantido conscientemente). Nada inventado.
- [ ] [M] Aplicações disponibilizadas para venda conforme o catálogo real (todas as nove estão implementadas; Pagamentos e Documentos Fiscais exigem configuração antes da operação real).
- [ ] [M] Contato comercial: `COMMERCIAL_CONTACT_EMAIL` e, se houver, `COMMERCIAL_CONTACT_WHATSAPP` (o botão de WhatsApp só aparece nas páginas públicas).
- [ ] [M] Termos de uso e política de privacidade revisados juridicamente.

## 10. Backups e recuperação

- [ ] [M] Backup diário do banco e do volume `vetorflex-storage` (XML/PDF fiscais, imagens, anexos) com `docker/infra-abrasil/backup-vetorflex.sh`, retenção de 30 dias e cópia fora do servidor (`BACKUP-RESTORE.md`).
- [ ] [M] Restauração testada em ambiente separado (banco + arquivos + `APP_KEY`).
- [ ] [M] Plano de rollback: imagem anterior marcada (`VETORFLEX_TAG`), backup pré-migration e procedimento de `DEPLOYMENT.md`.

## 11. Verificação final

```bash
docker compose -f compose.production.yaml exec app php artisan vetorflex:production-check
curl -fsS https://<domínio>/up
curl -fsSI https://<domínio>/login | grep -i x-robots-tag
```

- [ ] [A] `vetorflex:production-check` sem itens **FALHA**.
- [ ] [M] Navegação nas telas principais em desktop e celular, sem erros no console.
- [ ] [M] Monitoramento externo de disponibilidade (`/up`) configurado.
