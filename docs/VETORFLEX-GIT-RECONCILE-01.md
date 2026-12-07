# VETORFLEX-GIT-RECONCILE-01 — Reconciliação entre desenvolvimento e produção

Data: 05/12/2026. Executado na VPS (`/opt/infra-abrasil/gateway/vetorflex`), onde estão a produção e todos os commits
envolvidos.

**Resultado:** `main` e `omnichannel-13` reconciliados em **`132c21b`**, que é o SHA que já roda em produção. Nenhum
commit novo de código foi necessário. Push e deploy não foram feitos e aguardam aprovação.

## 1. Verificação

- Checkout limpo, na branch `omnichannel-13`. `git fetch origin` executado.
- O estado real diverge das referências do correio:
    - `origin/main` já está em `7e25790`, e não mais em `b436a12`;
    - a produção roda `132c21b`, implantado na DEPLOY-01, e não mais `9a57804`.
- Commits presentes:
    - RELEASE-01: `34eed57`, `1dfbfc7`, `f62d7f1`, `7e25790`;
    - exclusivos da produção: `bf0628a`, `72dd688`, `b7e643d`;
    - merges: `c815f19`, `2d101aa`, `5ec198a`, `16552a4`, `8372b1b`, `9a57804`, `132c21b`.
- Referências de segurança criadas antes de qualquer integração:
    - `backup/pre-reconcile-main` → `7e25790`;
    - `backup/pre-reconcile-omnichannel-13` → `132c21b`;
    - `recovery/producao` → `132c21b`.

## 2. Recuperação da produção

O Git Bundle não foi necessário: a reconciliação rodou na própria VPS, onde a `omnichannel-13` é a branch de
produção. A referência `recovery/producao` aponta para `132c21b`, o mesmo SHA de `VETORFLEX_TAG` no
`.env.production` e das imagens `app`, `worker`, `scheduler` e `web` em execução.

Nenhum diretório, banco, volume ou arquivo de ambiente foi copiado.

## 3. Reconciliação

- **Ancestral comum** de `main` (`7e25790`) e `omnichannel-13` (`132c21b`): o próprio `7e25790`. A produção já
  continha toda a RELEASE-01, então o `main` estava apenas atrás.
- **Diferença efetiva** `main..omnichannel-13`: 14 arquivos (+975/−10), que vêm todos dos 3 commits exclusivos.

### Commits exclusivos recuperados

| Commit    | Conteúdo                                                                                                                                                                                                                      |
| --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `bf0628a` | `compose.infra-abrasil.yaml`; limites de memória e CPU; Redis `maxmemory 192mb volatile-lru`; upstream PHP resolvido dinamicamente no Nginx do `web`; scripts de backup e restauração; validação de dependências no catálogo do RootAdmin, com teste; documentos OMNICHANNEL-13, PRODUCTION-DEPLOYMENT e BACKUP-RESTORE |
| `72dd688` | SMTP institucional e domínio `vetorflex.com.br` no `.env.production.example` e nos documentos                                                                                                                                 |
| `b7e643d` | `MAIL_EHLO_DOMAIN` vazio tratado como ausente em `config/mail.php`; buffers de cabeçalho no modelo de vhost                                                                                                                   |

Todos são legítimos e necessários: sem eles, o código do GitHub desfaria correções operacionais que já estão em
produção.

### Alterações equivalentes

Nenhuma. A RELEASE-01 não reimplementa nenhuma dessas mudanças. Desde o fork, só o `7e25790` tocou arquivos em
comum com a produção, e em trechos diferentes:

- `tests/Feature/CommercialTest.php`: os testes dos dois lados foram mantidos;
- `docs/PRODUCTION-CHECKLIST.md`: veja o conflito abaixo.

### Conflitos encontrados e resolvidos

- Houve um único conflito, no merge `132c21b` (DEPLOY-01), e era só de documentação: o cabeçalho do
  `docs/PRODUCTION-CHECKLIST.md`. A resolução mantém a nota "Histórico" da RELEASE-01 e a linha "revisado na
  OMNICHANNEL-13". Ela foi conferida com `git show --remerge-diff`.
- Os seis merges `Push` anteriores (`c815f19`…`9a57804`) não têm conflito nem alteração escondida: o
  `--remerge-diff` sai vazio.

### Integração

- `main` foi avançado por **fast-forward** de `7e25790` para `132c21b` (`git fetch . omnichannel-13:main`, que recusa
  qualquer avanço que não seja fast-forward).
- Não houve merge cego, reset, rebase nem force push.

### Preservação confirmada

- Entregas fiscais: FISCAL-01 e FISCAL-02.
- RELEASE-01.
- Cadastro sem verificação de e-mail (`f62d7f1`).
- Correções operacionais e visuais da produção.

## 4. Migrations e compatibilidade com produção

- Nenhuma migration diverge entre as branches: `git diff main omnichannel-13 -- database/` sai vazio.
- O repositório tem 41 migrations. A produção (`migrate:status`) tem as 41 aplicadas e 0 pendentes.
- As duas migrations da RELEASE-01 já foram aplicadas na DEPLOY-01 e são aditivas:
    - `2026_12_05_100000`;
    - `2026_12_05_110000`.

## 5. Validação

Árvore exportada com `git archive 132c21b` para `/var/tmp/vetor-scratch/git-reconcile-01`, isolada da produção.

| Verificação                           | Resultado                                                                                                                                    |
| ------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| Suíte completa (Pest, SQLite)         | **666/666**, 6235 asserções                                                                                                                  |
| PHPStan                               | 0 erros                                                                                                                                      |
| Pint                                  | aprovado                                                                                                                                     |
| TypeScript (`tsc --noEmit`)           | 0 erros                                                                                                                                      |
| Build frontend (`vp build`)           | aprovado                                                                                                                                     |
| `vp check`                            | 1 aviso de formatação em `docs/VETORFLEX-BI-01.md`. O arquivo é idêntico no `main` anterior, então o aviso já existia e não veio desta reconciliação. Não foi alterado. |
| Migrations                            | 41/41 em produção, 0 pendentes, sem divergência                                                                                              |
| `git diff --check` (`main..132c21b`)  | limpo                                                                                                                                        |

Na primeira execução, 58 testes falharam com `ViteManifestNotFoundException`, porque o frontend ainda não tinha sido
compilado. Depois do build, todos passaram. Não há regressão.

### Rota de cadastro

O 404 em `/register` é esperado. Desde `f3b4d3f`, o cadastro público fica em **`/cadastro`** (a rota nomeada
`register` aponta para ele). Nenhum link da aplicação usa `/register`.

Em produção: `/cadastro` 200, `/login` 200, `/up` 200, `/register` 404.

## 6. Entrega

- **SHA final candidato ao deploy:** `132c21b`. Ele já está em produção, então não há nada a reimplantar.
- **Estado final do `main` local:** `132c21b`, 10 commits à frente de `origin/main` (`7e25790`) e 0 atrás. É igual à
  `omnichannel-13`.
- **Pendente, após aprovação:**
    - `git push origin main` e `git push -u origin omnichannel-13`, sem force. Os dois são fast-forward sobre o GitHub.
    - A VPS não tem credencial do GitHub para o `vetorflex`.
- Este documento não foi commitado, para não gerar um SHA diferente do implantado antes da aprovação.
