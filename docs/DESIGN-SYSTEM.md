# Sistema de design do VetorFlex

Criado na OMNICHANNEL-12. Fonte única: `resources/css/app.css` (tokens) e os componentes listados abaixo. Toda tela nova usa estes tokens e componentes. Nenhuma cor é escrita direto nas telas, exceto as da própria marca em áreas de marca.

## Conceito da marca

- **Ideia:** flexibilidade e modularidade. O símbolo é um "V" em azul com degradê até o verde-água, com **vetores conectados** (nós ligados) no alto, que representam as aplicações que se somam. Arquivo-fonte: `public/images/logo-vetor-flex.png`.
- **Nome:** "Vetor" na cor do texto e "Flex" no verde da marca.
- **Assinatura institucional:** "Um produto ABrasilSistemas".

### Arquivos da marca

| Arquivo                                                                                         | Uso                                                                                                                                                                      |
| ----------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `public/images/logo-vetor-flex.png`                                                             | Arte original do símbolo (1254 × 1254, fundo transparente). Todos os arquivos abaixo derivam dela                                                                        |
| `resources/js/components/brand/vetorflex-mark.tsx`                                              | Símbolo em React. `variant="color"` (padrão, imagem oficial) ou `mono` (silhueta em `currentColor` via máscara); `tile` coloca o símbolo num quadrado branco arredondado |
| `resources/js/components/brand/vetorflex-logo.tsx`                                              | Logotipo completo. `tone="auto"` (segue o tema), `light` (fundo claro) ou `dark` (fundo escuro)                                                                          |
| `resources/js/components/brand/modules-illustration.tsx`                                        | Ilustração própria (símbolo com as aplicações em órbita), usada na autenticação                                                                                          |
| `public/brand/vetorflex-mark.webp` / `.png`                                                     | Símbolo recortado e quadrado (256 px WebP para as telas, 512 px PNG para páginas estáticas)                                                                              |
| `public/favicon.ico`, `public/favicon-32x32.png`, `public/apple-touch-icon.png`                 | Favicons (16/32/48 px no `.ico`; ícone Apple de 180 px com fundo branco)                                                                                                 |
| `public/brand/icon-192.png`, `icon-512.png`, `icon-maskable-512.png`, `public/site.webmanifest` | Ícones do aplicativo instalável (fundo branco; a versão `maskable` tem margem de segurança)                                                                              |
| `public/brand/vetorflex-logo-email.png`                                                         | Logotipo dos e-mails (símbolo + nome)                                                                                                                                    |
| `public/brand/og-image.png`                                                                     | Imagem de compartilhamento social (1200 × 630)                                                                                                                           |

O logotipo original do Laravel e o "V" anterior foram substituídos; nenhum logotipo de biblioteca é usado.

## Paleta

A paleta sugerida foi mantida e **ajustada para contraste**:

| Token                                 | Claro     | Escuro    | Observação                                                                                                     |
| ------------------------------------- | --------- | --------- | -------------------------------------------------------------------------------------------------------------- |
| `--ink` (azul profundo)               | `#101827` | `#050a14` | Texto principal, menu lateral, áreas de marca                                                                  |
| `--brand` (verde de ação)             | `#0F766E` | `#2DD4BF` | Botões e links. **Ajuste:** `#0D9488` com texto branco tem contraste 3,7:1 (abaixo do AA); `#0F766E` tem 5,5:1 |
| `--brand-vivid`                       | `#0D9488` | `#14B8A6` | Verde de referência: só em destaques gráficos e textos grandes                                                 |
| `--azure` (azul complementar)         | `#2563EB` | `#60A5FA` | Foco, ícones de benefício, gráficos                                                                            |
| `--background`                        | `#F7F9FC` | `#0B1120` | Fundo das páginas                                                                                              |
| `--muted` (fundo claro de referência) | `#F1F5F9` | `#162133` | Seções alternadas, indicadores                                                                                 |
| `--card`                              | `#FFFFFF` | `#111A2C` | Cartões, formulários                                                                                           |
| `--muted-foreground`                  | `#4F5D72` | `#A0ADC0` | Texto secundário (6,1:1 sobre `#F1F5F9`)                                                                       |
| `--input`                             | `#8A98AD` | `#52627D` | Borda de campos (≥ 3:1, WCAG 1.4.11)                                                                           |
| `--ring`                              | `#2563EB` | `#60A5FA` | Foco visível (contorno de 2 px)                                                                                |

Estados: `--success`, `--warning`, `--info` e `--destructive`, cada um com a versão `-soft` para fundos. Gráficos: `--chart-1` a `--chart-5`.

### Identidade por aplicação

Cada aplicação tem uma cor complementar. Componentes e navegação continuam iguais; só a cor muda. Para usar, aplique `class="module-tone" data-module="<identificador>"` (ou `moduleTone()` de `lib/module-theme.ts`) e as classes `bg-module`, `bg-module-soft` e `text-module`.

| Aplicação          | Claro     | Escuro    |
| ------------------ | --------- | --------- |
| Clientes           | `#6D28D9` | `#C4B5FD` |
| Produtos           | `#1D4ED8` | `#93C5FD` |
| Estoque            | `#A15C07` | `#FCD34D` |
| Compras            | `#C2410C` | `#FDBA74` |
| Vendas             | `#047857` | `#6EE7B7` |
| PDV                | `#BE123C` | `#FDA4AF` |
| Financeiro         | `#4338CA` | `#A5B4FC` |
| Pagamentos         | `#0E7490` | `#67E8F9` |
| Documentos fiscais | `#334155` | `#CBD5E1` |

O cabeçalho das telas internas (`app-sidebar-header.tsx`) mostra uma barra na cor do módulo da URL atual.

## Tipografia

- **Títulos (`font-display`, h1–h3):** Plus Jakarta Sans 600/700/800, com espaçamento de letras −0,015em.
- **Texto e interface (`font-sans`):** Inter 400/500/600/700, com as variantes `cv11` e `ss01`.
- As fontes são baixadas **no build** pelo `laravel-vite-plugin/fonts` e servidas pela própria aplicação. Não há chamada a serviços de terceiros em tempo de execução.
- Escala: títulos de página `text-2xl`/`text-3xl` bold; seções `text-lg` bold; texto `text-sm`/`text-base`; rótulos `text-sm font-medium`; números de indicadores `font-display text-xl` com `tabular-nums`.

## Espaçamento, forma e profundidade

- Base de 4 px (escala do Tailwind). Telas internas: `p-4 md:p-6`; entre blocos, `space-y-6`; dentro de cartões, `p-5`.
- Raios: `--radius` 10 px. Cartões usam `rounded-2xl`, campos e botões `rounded-md`, chips `rounded-full`.
- Sombras: `shadow-card` (repouso), `shadow-raised` (destaque/hover) e `shadow-glow` (chamada principal).
- Fundos de marca: `.brand-gradient` (azul profundo com brilhos verde e azul) e `.brand-grid` / `.brand-grid-light` (grade sutil).

## Componentes reutilizáveis

| Componente                                                                          | Função                                                                                                             |
| ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| `components/page-header.tsx`                                                        | Cabeçalho padrão de tela interna: ícone na cor do módulo, título, descrição e ações                                |
| `components/heading.tsx`                                                            | Título de seção                                                                                                    |
| `components/form-field.tsx`                                                         | Rótulo, campo, dica e erro associados                                                                              |
| `components/ui/button.tsx`, `input.tsx`, `native-select.tsx`, `native-textarea.tsx` | Controles com fundo `card`, borda `input` e foco visível                                                           |
| `components/input-error.tsx`                                                        | Erro de validação (`role="alert"`)                                                                                 |
| `components/text-link.tsx`                                                          | Link de texto na cor da marca                                                                                      |
| `components/pagination.tsx`                                                         | Paginação com página atual destacada                                                                               |
| `components/confirm-button.tsx`                                                     | Confirmação de ações sensíveis                                                                                     |
| `components/commercial/*`                                                           | Cabeçalho, rodapé, WhatsApp e moldura das páginas públicas; ícones e etapas do cadastro; aviso do período de teste |
| `layouts/auth-layout.tsx`                                                           | Layout de todas as telas de acesso (área institucional + formulário)                                               |
| `pages/errors/status.tsx`, `resources/views/errors/*.blade.php`                     | Páginas de erro (Inertia) e versões estáticas de manutenção e falha grave                                          |

### Padrões de tela

- **Estados vazios:** ícone, frase do que falta e ação principal (ex.: "Cadastrar cliente").
- **Mensagens:** confirmações por _toast_ (`Inertia::flash('toast', …)`); avisos persistentes em blocos `warning-soft`/`brand-soft` com ícone.
- **Formulários:** sempre com rótulo visível (nunca só _placeholder_), `aria-invalid` nos campos com erro e erro logo abaixo.
- **Tabelas e listas:** contêiner `rounded-2xl border bg-card shadow-card`; linhas com `hover:bg-muted/60`.
- **Menu lateral:** azul profundo, item ativo com ícone em `--sidebar-primary` (verde-água), seletor de empresa escuro.

## Acessibilidade

- Contraste AA em todos os pares de texto (ver a paleta); foco visível global (`:focus-visible`, contorno azul de 2 px).
- `prefers-reduced-motion`: animações e transições reduzidas a quase zero.
- Atalho "Ir para o conteúdo" nas páginas públicas; menus móveis com `aria-expanded`, `aria-controls` e fechamento por Esc.
- Botão de mostrar/ocultar senha acessível por teclado, com rótulo em português e `aria-pressed`.
- Cartões selecionáveis do cardápio são `label` + `checkbox` nativo (teclado e leitores de tela), com foco visível no cartão.

## E-mails

Tema `resources/views/vendor/mail/html/themes/vetorflex.css` (ativado em `config/mail.php`): cabeçalho com o logotipo PNG, faixa verde no topo, botão na cor de ação, rodapé institucional da ABrasilSistemas e textos em português (`resources/views/vendor/notifications/email.blade.php`).
