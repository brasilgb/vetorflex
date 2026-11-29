import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Blocks,
    CalendarClock,
    Check,
    CircleCheck,
    DatabaseBackup,
    Fingerprint,
    Layers,
    LockKeyhole,
    Mail,
    MessageCircle,
    MousePointerClick,
    Plus,
    Puzzle,
    Rocket,
    ShieldCheck,
    Sparkles,
    TrendingUp,
    UsersRound,
} from 'lucide-react';
import { useMemo } from 'react';
import VetorflexMark from '@/components/brand/vetorflex-mark';
import ApplicationIcon from '@/components/commercial/application-icon';
import PublicFooter from '@/components/commercial/public-footer';
import PublicHeader from '@/components/commercial/public-header';
import WhatsappButton from '@/components/commercial/whatsapp-button';
import FormField from '@/components/form-field';
import NativeTextarea from '@/components/native-textarea';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    resolveDependencies,
    useApplicationSelection,
} from '@/hooks/use-application-selection';
import { formatMoney } from '@/lib/decimal';
import { moduleTone } from '@/lib/module-theme';
import { cn } from '@/lib/utils';
import { register } from '@/routes';
import { store as storeContact } from '@/routes/contact';
import type { CatalogApplication, CommercialContact } from '@/types';

type Screenshot = { key: string; src: string; alt: string };

const BENEFITS = [
    {
        icon: Puzzle,
        title: 'Pague pelo que usa',
        text: 'Comece só com as aplicações de que precisa hoje. Nada de pacote fechado com telas que ninguém usa.',
    },
    {
        icon: TrendingUp,
        title: 'Cresce com a empresa',
        text: 'Inclua novas aplicações quando o negócio pedir. O que já foi registrado continua no lugar.',
    },
    {
        icon: Blocks,
        title: 'Tudo conversa entre si',
        text: 'Com as aplicações certas, uma venda baixa o estoque, gera a conta a receber e a cobrança Pix.',
    },
    {
        icon: MousePointerClick,
        title: 'Feito para o dia a dia',
        text: 'Telas diretas, em português claro, para quem atende, vende e cuida das contas ao mesmo tempo.',
    },
];

/** Exemplos de combinação. Só aparecem se todas as aplicações citadas estiverem à venda no catálogo. */
const COMBINATIONS = [
    {
        title: 'Comércio de balcão',
        text: 'Caixa rápido, produtos com código de barras, estoque sempre certo e recebimento por Pix.',
        modules: ['pos', 'products', 'inventory', 'payments'],
    },
    {
        title: 'Prestador de serviços',
        text: 'Cadastro de clientes, orçamentos que viram venda, contas a receber e nota de serviço.',
        modules: ['customers', 'sales', 'finance', 'fiscal'],
    },
    {
        title: 'Revenda e distribuição',
        text: 'Compras com custo médio, estoque por depósito, pedidos de venda e financeiro integrado.',
        modules: ['purchases', 'inventory', 'sales', 'finance'],
    },
    {
        title: 'Começando agora',
        text: 'Registre as vendas e acompanhe o caixa. Amplie o sistema quando o movimento crescer.',
        modules: ['sales', 'finance'],
    },
];

const SECURITY = [
    {
        icon: Fingerprint,
        title: 'Cada empresa no seu espaço',
        text: 'Os dados de uma empresa nunca aparecem para outra. Isolamento verificado em cada acesso.',
    },
    {
        icon: UsersRound,
        title: 'Permissões por pessoa',
        text: 'O responsável decide quem vê e quem altera cada área: vendas, caixa, financeiro, estoque.',
    },
    {
        icon: LockKeyhole,
        title: 'Credenciais protegidas',
        text: 'Certificados digitais e chaves dos provedores ficam criptografados e nunca são exibidos.',
    },
    {
        icon: DatabaseBackup,
        title: 'Histórico preservado',
        text: 'Operações importantes ficam registradas. Remover uma aplicação não apaga o que já foi feito.',
    },
];

const FAQ = [
    {
        question: 'Como funciona o período de teste?',
        answer: (days: number) =>
            `Você usa as aplicações escolhidas por ${days} dias, sem cartão de crédito. Ao final, os dados continuam guardados e disponíveis para consulta; para voltar a registrar operações, basta contratar.`,
    },
    {
        question: 'Preciso contratar todas as aplicações?',
        answer: () =>
            'Não. Cada aplicação funciona sozinha. Quando uma depende de outra, o sistema mostra e inclui a dependência automaticamente.',
    },
    {
        question: 'Posso incluir ou remover aplicações depois?',
        answer: () =>
            'Sim. O responsável pela empresa gerencia as aplicações no painel. Remover uma aplicação preserva os dados já registrados.',
    },
    {
        question: 'O sistema emite nota fiscal e recebe Pix?',
        answer: () =>
            'As aplicações Documentos Fiscais e Pagamentos usam a conta da própria empresa nos provedores integrados. Elas exigem configuração (certificado digital, credenciais) e só liberam a operação real depois de prontas e homologadas.',
    },
    {
        question: 'É cobrado algo automaticamente?',
        answer: () =>
            'Não. Nenhuma cobrança é feita sem contratação expressa com a nossa equipe.',
    },
    {
        question: 'Posso usar no celular?',
        answer: () =>
            'Sim. O VetorFlex funciona no navegador do computador, do tablet e do celular, sem instalar nada.',
    },
];

function SectionHeading({
    id,
    eyebrow,
    title,
    text,
    align = 'left',
}: {
    id: string;
    eyebrow: string;
    title: string;
    text?: string;
    align?: 'left' | 'center';
}) {
    return (
        <div
            className={cn(
                'mb-10 max-w-2xl space-y-3',
                align === 'center' && 'mx-auto text-center',
            )}
        >
            <p className="text-sm font-semibold tracking-wide text-brand uppercase">
                {eyebrow}
            </p>
            <h2
                id={id}
                className="text-3xl font-bold text-balance text-foreground md:text-4xl"
            >
                {title}
            </h2>
            {text && (
                <p className="text-lg text-pretty text-muted-foreground">
                    {text}
                </p>
            )}
        </div>
    );
}

function priceLabel(price: string | null): string {
    return price ? `${formatMoney(price)}/mês` : 'Valor sob consulta';
}

function HeroVisual({
    applications,
    shots,
}: {
    applications: CatalogApplication[];
    shots: Record<string, Screenshot>;
}) {
    const main = shots.painel ?? Object.values(shots)[0];
    const mobile = shots.mobile;
    const chips = applications.slice(0, 4);

    return (
        <div className="relative mx-auto w-full max-w-2xl lg:max-w-none">
            <div
                aria-hidden="true"
                className="absolute -inset-6 rounded-[2rem] bg-gradient-to-tr from-teal-500/30 via-blue-500/20 to-transparent blur-2xl"
            />
            {main ? (
                <figure className="relative">
                    <div className="overflow-hidden rounded-xl border border-white/15 bg-slate-900 shadow-2xl ring-1 ring-black/20">
                        <div className="flex items-center gap-1.5 border-b border-white/10 bg-slate-800/80 px-3 py-2">
                            <span className="size-2.5 rounded-full bg-rose-400/80" />
                            <span className="size-2.5 rounded-full bg-amber-300/80" />
                            <span className="size-2.5 rounded-full bg-emerald-400/80" />
                            <span className="ml-3 hidden truncate rounded bg-slate-900/70 px-2 py-0.5 text-[11px] text-slate-400 sm:block">
                                app.vetorflex · Painel
                            </span>
                        </div>
                        <img
                            src={main.src}
                            alt={main.alt}
                            width={1440}
                            height={900}
                            className="block w-full"
                            fetchPriority="high"
                        />
                    </div>
                    {mobile && (
                        <div className="absolute -bottom-8 -left-4 hidden w-[24%] overflow-hidden rounded-[1.4rem] border-4 border-slate-900 bg-slate-900 shadow-2xl sm:block lg:-left-10">
                            <img
                                src={mobile.src}
                                alt={mobile.alt}
                                width={390}
                                height={844}
                                className="block w-full"
                                loading="lazy"
                            />
                        </div>
                    )}
                    <figcaption className="sr-only">
                        Interface real do VetorFlex com dados de demonstração.
                    </figcaption>
                </figure>
            ) : (
                <div className="relative grid gap-3 rounded-2xl border border-white/10 bg-white/5 p-6 sm:grid-cols-2">
                    {applications.slice(0, 4).map((app) => (
                        <div
                            key={app.identifier}
                            className="rounded-xl bg-white/10 p-4 text-white"
                        >
                            <ApplicationIcon
                                name={app.icon}
                                className="mb-2 size-6 text-teal-300"
                            />
                            <p className="font-semibold">{app.name}</p>
                            <p className="text-sm text-slate-300">
                                {app.tagline}
                            </p>
                        </div>
                    ))}
                </div>
            )}
            {chips.length > 0 && (
                <ul
                    aria-hidden="true"
                    className="absolute -top-5 -right-2 hidden flex-col gap-2 md:flex lg:-right-6"
                >
                    {chips.map((app, index) => (
                        <li
                            key={app.identifier}
                            {...moduleTone(app.identifier)}
                            className={cn(
                                'module-tone flex items-center gap-2 rounded-full border border-white/40 bg-white/95 py-1.5 pr-3 pl-1.5 text-xs font-semibold text-slate-800 shadow-raised dark:bg-slate-900/95 dark:text-slate-100',
                                index % 2 === 1 && 'translate-x-6',
                            )}
                        >
                            <span className="flex size-6 items-center justify-center rounded-full bg-module-soft text-module">
                                <ApplicationIcon
                                    name={app.icon}
                                    className="size-3.5"
                                />
                            </span>
                            {app.name}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function ContactForm({ applications }: { applications: string[] }) {
    const form = useForm({
        name: '',
        email: '',
        phone: '',
        company_name: '',
        message: '',
        website: '',
    });

    return (
        <form
            className="grid gap-4 sm:grid-cols-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({ ...data, modules: applications }));
                form.post(storeContact.url(), {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <FormField id="contact-name" label="Nome" error={form.errors.name}>
                <Input
                    id="contact-name"
                    required
                    autoComplete="name"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                />
            </FormField>
            <FormField
                id="contact-email"
                label="E-mail"
                error={form.errors.email}
            >
                <Input
                    id="contact-email"
                    type="email"
                    required
                    autoComplete="email"
                    value={form.data.email}
                    onChange={(event) =>
                        form.setData('email', event.target.value)
                    }
                />
            </FormField>
            <FormField
                id="contact-phone"
                label="Telefone (opcional)"
                error={form.errors.phone}
            >
                <Input
                    id="contact-phone"
                    type="tel"
                    autoComplete="tel"
                    value={form.data.phone}
                    onChange={(event) =>
                        form.setData('phone', event.target.value)
                    }
                />
            </FormField>
            <FormField
                id="contact-company"
                label="Empresa (opcional)"
                error={form.errors.company_name}
            >
                <Input
                    id="contact-company"
                    autoComplete="organization"
                    value={form.data.company_name}
                    onChange={(event) =>
                        form.setData('company_name', event.target.value)
                    }
                />
            </FormField>
            <FormField
                id="contact-message"
                label="Como podemos ajudar?"
                error={form.errors.message}
                className="sm:col-span-2"
            >
                <NativeTextarea
                    id="contact-message"
                    required
                    rows={4}
                    maxLength={2000}
                    value={form.data.message}
                    onChange={(event) =>
                        form.setData('message', event.target.value)
                    }
                />
            </FormField>
            <input
                type="text"
                name="website"
                tabIndex={-1}
                autoComplete="off"
                className="hidden"
                aria-hidden="true"
                value={form.data.website}
                onChange={(event) =>
                    form.setData('website', event.target.value)
                }
            />
            <div className="flex flex-wrap items-center gap-3 sm:col-span-2">
                <Button size="lg" disabled={form.processing}>
                    {form.processing ? 'Enviando…' : 'Enviar mensagem'}
                </Button>
                {applications.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        As aplicações que você marcou no cardápio seguem junto
                        com a mensagem.
                    </p>
                )}
            </div>
        </form>
    );
}

export default function Welcome({
    applications,
    trialDays,
    contact,
    screenshots,
}: {
    applications: CatalogApplication[];
    trialDays: number;
    contact: CommercialContact;
    screenshots: Screenshot[];
}) {
    const available = useMemo(
        () => applications.map((app) => app.identifier),
        [applications],
    );
    const { selected, toggle, setSelected } =
        useApplicationSelection(available);
    const resolved = useMemo(
        () => resolveDependencies(selected, applications),
        [selected, applications],
    );
    const byId = useMemo(
        () => new Map(applications.map((app) => [app.identifier, app])),
        [applications],
    );
    const nameOf = (identifier: string) =>
        byId.get(identifier)?.name ?? identifier;
    const priced = resolved
        .map((identifier) => byId.get(identifier)?.monthly_price ?? null)
        .filter((price): price is string => price !== null);
    const totalCents = priced.reduce(
        (sum, price) => sum + Math.round(Number(price) * 100),
        0,
    );
    const categories = useMemo(() => {
        const groups = new Map<string, CatalogApplication[]>();
        applications.forEach((app) =>
            groups.set(app.category, [
                ...(groups.get(app.category) ?? []),
                app,
            ]),
        );

        return [...groups.entries()];
    }, [applications]);
    const combinations = COMBINATIONS.filter((combo) =>
        combo.modules.every((identifier) => available.includes(identifier)),
    );
    const shots = Object.fromEntries(
        screenshots.map((shot) => [shot.key, shot]),
    );
    const gallery = screenshots.filter(
        (shot) => shot.key !== 'painel' && shot.key !== 'mobile',
    );
    // Sem aplicações à venda (ex.: primeiro dia de produção), nada de "comece grátis": as chamadas levam ao contato.
    const isOpenForSignup = applications.length > 0;
    const signupHref = register({
        query: selected.length > 0 ? { apps: selected.join(',') } : {},
    });

    return (
        <>
            <Head title="Gestão modular para pequenos negócios" />
            <div className="min-h-screen bg-background text-foreground">
                <PublicHeader onHome />

                <main id="conteudo">
                    {/* Hero */}
                    <section
                        id="inicio"
                        aria-labelledby="titulo-hero"
                        className="brand-gradient relative overflow-hidden text-white"
                    >
                        <div
                            aria-hidden="true"
                            className="brand-grid absolute inset-0 [mask-image:radial-gradient(80%_70%_at_50%_40%,black,transparent)]"
                        />
                        <VetorflexMark
                            variant="mono"
                            aria-hidden="true"
                            className="pointer-events-none absolute -right-24 -bottom-24 size-[28rem] text-white/[0.04]"
                        />
                        <div className="relative mx-auto grid max-w-7xl items-center gap-14 px-4 pt-14 pb-24 sm:px-6 md:pt-20 lg:grid-cols-[1fr_1.1fr] lg:pb-32">
                            <div className="space-y-7">
                                <p className="inline-flex items-center gap-2 rounded-full border border-teal-300/30 bg-teal-300/10 px-3 py-1 text-sm font-medium text-teal-200">
                                    <CalendarClock
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {isOpenForSignup
                                        ? `${trialDays} dias grátis · sem cartão de crédito`
                                        : 'Em breve · fale com a nossa equipe'}
                                </p>
                                <h1
                                    id="titulo-hero"
                                    className="text-4xl leading-[1.08] font-extrabold tracking-tight text-balance sm:text-5xl xl:text-6xl"
                                >
                                    Sua empresa.{' '}
                                    <span className="text-teal-300">
                                        Suas aplicações.
                                    </span>{' '}
                                    Seu jeito de trabalhar.
                                </h1>
                                <p className="max-w-xl text-lg leading-relaxed text-pretty text-slate-300">
                                    Monte seu sistema de gestão com as
                                    ferramentas que seu negócio realmente
                                    precisa. Comece gratuitamente e evolua
                                    conforme sua empresa cresce.
                                </p>
                                <div className="flex flex-col gap-3 sm:flex-row">
                                    <Button
                                        size="lg"
                                        asChild
                                        className="h-12 bg-teal-400 px-6 text-base text-slate-950 shadow-glow hover:bg-teal-300"
                                    >
                                        <a
                                            href={
                                                isOpenForSignup
                                                    ? '#monte'
                                                    : '#contato'
                                            }
                                        >
                                            {isOpenForSignup
                                                ? 'Monte seu VetorFlex'
                                                : 'Fale com a nossa equipe'}
                                            <ArrowRight
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </a>
                                    </Button>
                                    <Button
                                        size="lg"
                                        variant="outline"
                                        asChild
                                        className="h-12 border-white/25 bg-white/5 px-6 text-base text-white hover:bg-white/10 hover:text-white"
                                    >
                                        <a href="#aplicacoes">
                                            Conheça as aplicações
                                        </a>
                                    </Button>
                                </div>
                                <ul className="flex flex-wrap gap-x-6 gap-y-2 text-sm text-slate-300">
                                    {[
                                        'Contrate só o que usa',
                                        'Funciona no celular',
                                        'Dados de cada empresa isolados',
                                    ].map((item) => (
                                        <li
                                            key={item}
                                            className="flex items-center gap-2"
                                        >
                                            <CircleCheck
                                                className="size-4 text-teal-300"
                                                aria-hidden="true"
                                            />
                                            {item}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                            <HeroVisual
                                applications={applications}
                                shots={shots}
                            />
                        </div>
                        {Object.keys(shots).length > 0 && (
                            <p className="relative mx-auto max-w-7xl px-4 pb-6 text-right text-xs text-slate-400 sm:px-6">
                                Telas reais do VetorFlex com dados de
                                demonstração.
                            </p>
                        )}
                    </section>

                    {/* Aplicações */}
                    <section
                        id="aplicacoes"
                        aria-labelledby="titulo-aplicacoes"
                        className="scroll-mt-20 py-20 md:py-28"
                    >
                        <div className="mx-auto max-w-7xl px-4 sm:px-6">
                            <SectionHeading
                                id="titulo-aplicacoes"
                                eyebrow="Aplicações"
                                title="Ferramentas que se encaixam no seu negócio"
                                text="Cada aplicação resolve uma parte da rotina e funciona sozinha. Juntas, trocam informações sem retrabalho."
                            />
                            {applications.length === 0 ? (
                                <p className="rounded-2xl border border-dashed p-10 text-center text-muted-foreground">
                                    As aplicações estão sendo preparadas para
                                    venda. Fale com a nossa equipe pelo contato
                                    abaixo.
                                </p>
                            ) : (
                                <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                                    {applications.map((app) => (
                                        <li
                                            key={app.identifier}
                                            {...moduleTone(app.identifier)}
                                            className="module-tone group relative flex flex-col overflow-hidden rounded-2xl border bg-card p-6 shadow-card transition-shadow hover:shadow-raised"
                                        >
                                            <span
                                                aria-hidden="true"
                                                className="absolute inset-x-0 top-0 h-1 bg-module"
                                            />
                                            <div className="mb-4 flex items-center justify-between gap-3">
                                                <span className="flex size-12 items-center justify-center rounded-xl bg-module-soft text-module">
                                                    <ApplicationIcon
                                                        name={app.icon}
                                                        className="size-6"
                                                    />
                                                </span>
                                                <span className="rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground">
                                                    {app.category}
                                                </span>
                                            </div>
                                            <h3 className="text-lg font-bold">
                                                {app.name}
                                            </h3>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {app.tagline ?? app.description}
                                            </p>
                                            <ul className="mt-4 space-y-2 text-sm">
                                                {app.benefits.map((benefit) => (
                                                    <li
                                                        key={benefit}
                                                        className="flex gap-2"
                                                    >
                                                        <Check
                                                            className="mt-0.5 size-4 shrink-0 text-module"
                                                            aria-hidden="true"
                                                        />
                                                        {benefit}
                                                    </li>
                                                ))}
                                            </ul>
                                            {(app.identifier === 'payments' ||
                                                app.identifier ===
                                                    'fiscal') && (
                                                <p className="mt-4 rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground">
                                                    Exige configuração da conta
                                                    da sua empresa no provedor
                                                    antes da operação real.
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </section>

                    {/* Como funciona */}
                    <section
                        id="como-funciona"
                        aria-labelledby="titulo-como"
                        className="scroll-mt-20 border-y bg-card py-20 md:py-28"
                    >
                        <div className="mx-auto max-w-7xl px-4 sm:px-6">
                            <SectionHeading
                                id="titulo-como"
                                eyebrow="Como funciona"
                                title="Seu sistema pronto em três passos"
                                align="center"
                            />
                            <ol className="relative grid gap-6 md:grid-cols-3">
                                <span
                                    aria-hidden="true"
                                    className="absolute top-8 right-[16%] left-[16%] hidden h-px bg-gradient-to-r from-brand-vivid via-azure to-brand-vivid md:block"
                                />
                                {[
                                    {
                                        icon: Layers,
                                        title: 'Escolha as aplicações',
                                        text: 'Monte o sistema com o que sua empresa usa. As dependências entram automaticamente.',
                                    },
                                    {
                                        icon: Sparkles,
                                        title: 'Cadastre a empresa',
                                        text: 'Informe seus dados e confirme o e-mail. O ambiente fica pronto na hora.',
                                    },
                                    {
                                        icon: Rocket,
                                        title: `Use por ${trialDays} dias grátis`,
                                        text: 'Trabalhe de verdade. Ao final, contrate para continuar; seus dados ficam guardados.',
                                    },
                                ].map((step, index) => (
                                    <li
                                        key={step.title}
                                        className="relative flex flex-col items-center text-center"
                                    >
                                        <span className="relative mb-5 flex size-16 items-center justify-center rounded-2xl bg-ink text-white shadow-raised">
                                            <step.icon
                                                className="size-7 text-teal-300"
                                                aria-hidden="true"
                                            />
                                            <span className="absolute -top-2 -right-2 flex size-7 items-center justify-center rounded-full bg-brand text-xs font-bold text-brand-foreground ring-4 ring-card">
                                                {index + 1}
                                            </span>
                                        </span>
                                        <h3 className="text-lg font-bold">
                                            {step.title}
                                        </h3>
                                        <p className="mt-2 max-w-xs text-sm text-muted-foreground">
                                            {step.text}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>

                    {/* Cardápio interativo */}
                    <section
                        id="monte"
                        aria-labelledby="titulo-monte"
                        className="brand-grid-light scroll-mt-20 py-20 md:py-28"
                    >
                        <div className="mx-auto max-w-7xl px-4 sm:px-6">
                            <SectionHeading
                                id="titulo-monte"
                                eyebrow="Monte seu VetorFlex"
                                title="Escolha as aplicações e veja o resumo"
                                text="Marque o que interessa. Se uma aplicação precisar de outra, ela entra junto e aparece no resumo."
                            />
                            {applications.length === 0 ? (
                                <p className="rounded-2xl border border-dashed bg-card p-10 text-center text-muted-foreground">
                                    O cardápio será aberto assim que as
                                    aplicações forem liberadas para venda.
                                </p>
                            ) : (
                                <div className="grid gap-8 lg:grid-cols-[1fr_22rem]">
                                    <div className="grid content-start gap-x-6 gap-y-8 md:grid-cols-2">
                                        {categories.map(([category, apps]) => (
                                            <fieldset
                                                key={category}
                                                className="space-y-3"
                                            >
                                                <legend className="mb-3 font-display text-sm font-bold tracking-wide text-muted-foreground uppercase">
                                                    {category}
                                                </legend>
                                                <div className="grid gap-3">
                                                    {apps.map((app) => {
                                                        const isSelected =
                                                            selected.includes(
                                                                app.identifier,
                                                            );
                                                        const isRequired =
                                                            !isSelected &&
                                                            resolved.includes(
                                                                app.identifier,
                                                            );
                                                        const active =
                                                            isSelected ||
                                                            isRequired;

                                                        return (
                                                            <label
                                                                key={
                                                                    app.identifier
                                                                }
                                                                {...moduleTone(
                                                                    app.identifier,
                                                                )}
                                                                className={cn(
                                                                    'module-tone relative flex cursor-pointer gap-3 rounded-xl border-2 bg-card p-4 shadow-card transition-all has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ring',
                                                                    active
                                                                        ? 'border-module'
                                                                        : 'border-transparent ring-1 ring-border hover:ring-input',
                                                                    isRequired &&
                                                                        'cursor-default',
                                                                )}
                                                            >
                                                                <input
                                                                    type="checkbox"
                                                                    className="sr-only"
                                                                    checked={
                                                                        active
                                                                    }
                                                                    disabled={
                                                                        isRequired
                                                                    }
                                                                    onChange={() =>
                                                                        toggle(
                                                                            app.identifier,
                                                                        )
                                                                    }
                                                                />
                                                                <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-module-soft text-module">
                                                                    <ApplicationIcon
                                                                        name={
                                                                            app.icon
                                                                        }
                                                                        className="size-5"
                                                                    />
                                                                </span>
                                                                <span className="min-w-0 flex-1">
                                                                    <span className="block font-semibold">
                                                                        {
                                                                            app.name
                                                                        }
                                                                    </span>
                                                                    <span className="block text-sm text-muted-foreground">
                                                                        {app.tagline ??
                                                                            app.description}
                                                                    </span>
                                                                    <span className="mt-2 block text-xs font-medium">
                                                                        {priceLabel(
                                                                            app.monthly_price,
                                                                        )}
                                                                    </span>
                                                                    {app
                                                                        .dependencies
                                                                        .length >
                                                                        0 && (
                                                                        <span className="mt-1 block text-xs text-muted-foreground">
                                                                            Requer{' '}
                                                                            {app.dependencies
                                                                                .map(
                                                                                    nameOf,
                                                                                )
                                                                                .join(
                                                                                    ', ',
                                                                                )}
                                                                        </span>
                                                                    )}
                                                                    {isRequired && (
                                                                        <span className="mt-1 block text-xs font-medium text-module">
                                                                            Incluída
                                                                            por
                                                                            ser
                                                                            necessária
                                                                        </span>
                                                                    )}
                                                                </span>
                                                                <span
                                                                    aria-hidden="true"
                                                                    className={cn(
                                                                        'flex size-6 shrink-0 items-center justify-center rounded-full border-2 transition-colors',
                                                                        active
                                                                            ? 'border-module bg-module text-white dark:text-slate-950'
                                                                            : 'border-input',
                                                                    )}
                                                                >
                                                                    {active ? (
                                                                        <Check className="size-3.5" />
                                                                    ) : (
                                                                        <Plus className="size-3.5 text-muted-foreground" />
                                                                    )}
                                                                </span>
                                                            </label>
                                                        );
                                                    })}
                                                </div>
                                            </fieldset>
                                        ))}
                                    </div>
                                    <aside
                                        aria-label="Resumo da seleção"
                                        className="lg:sticky lg:top-24 lg:self-start"
                                    >
                                        <div className="overflow-hidden rounded-2xl border bg-card shadow-raised">
                                            <div className="bg-ink p-5 text-white">
                                                <p className="font-display text-lg font-bold">
                                                    Seu VetorFlex
                                                </p>
                                                <p
                                                    className="text-sm text-slate-300"
                                                    aria-live="polite"
                                                >
                                                    {resolved.length === 0
                                                        ? 'Nenhuma aplicação escolhida ainda.'
                                                        : `${resolved.length} ${resolved.length === 1 ? 'aplicação' : 'aplicações'}`}
                                                </p>
                                            </div>
                                            <div className="space-y-4 p-5">
                                                {resolved.length > 0 && (
                                                    <ul className="space-y-2 text-sm">
                                                        {resolved.map(
                                                            (identifier) => (
                                                                <li
                                                                    key={
                                                                        identifier
                                                                    }
                                                                    className="flex items-start justify-between gap-3"
                                                                >
                                                                    <span>
                                                                        {nameOf(
                                                                            identifier,
                                                                        )}
                                                                        {!selected.includes(
                                                                            identifier,
                                                                        ) && (
                                                                            <span className="block text-xs text-muted-foreground">
                                                                                dependência
                                                                            </span>
                                                                        )}
                                                                    </span>
                                                                    <span className="shrink-0 text-muted-foreground">
                                                                        {byId.get(
                                                                            identifier,
                                                                        )
                                                                            ?.monthly_price
                                                                            ? formatMoney(
                                                                                  byId.get(
                                                                                      identifier,
                                                                                  )
                                                                                      ?.monthly_price ??
                                                                                      '0',
                                                                              )
                                                                            : 'Sob consulta'}
                                                                    </span>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                )}
                                                {resolved.length > 0 && (
                                                    <div className="border-t pt-4">
                                                        <p className="flex items-baseline justify-between gap-3">
                                                            <span className="text-sm text-muted-foreground">
                                                                Após o teste
                                                            </span>
                                                            <span className="font-display text-xl font-bold">
                                                                {priced.length >
                                                                0
                                                                    ? `${formatMoney((totalCents / 100).toFixed(2))}/mês`
                                                                    : 'Sob consulta'}
                                                            </span>
                                                        </p>
                                                        {priced.length > 0 &&
                                                            priced.length <
                                                                resolved.length && (
                                                                <p className="text-right text-xs text-muted-foreground">
                                                                    + itens sob
                                                                    consulta
                                                                </p>
                                                            )}
                                                    </div>
                                                )}
                                                <p className="flex items-start gap-2 rounded-lg bg-brand-soft p-3 text-sm text-brand">
                                                    <BadgeCheck
                                                        className="mt-0.5 size-4 shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                    <span>
                                                        <strong>
                                                            {trialDays} dias
                                                            grátis
                                                        </strong>
                                                        . Nenhuma cobrança
                                                        automática; o valor é
                                                        confirmado no cadastro.
                                                    </span>
                                                </p>
                                                <Button
                                                    asChild
                                                    size="lg"
                                                    className="w-full"
                                                >
                                                    <Link href={signupHref}>
                                                        {selected.length > 0
                                                            ? 'Continuar cadastro'
                                                            : 'Começar grátis'}
                                                        <ArrowRight
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                    </Link>
                                                </Button>
                                                {selected.length > 0 && (
                                                    <button
                                                        type="button"
                                                        className="w-full text-center text-xs text-muted-foreground underline-offset-4 hover:underline"
                                                        onClick={() =>
                                                            setSelected([])
                                                        }
                                                    >
                                                        Limpar seleção
                                                    </button>
                                                )}
                                            </div>
                                        </div>
                                    </aside>
                                </div>
                            )}
                        </div>
                    </section>

                    {/* Benefícios */}
                    <section
                        id="beneficios"
                        aria-labelledby="titulo-beneficios"
                        className="scroll-mt-20 py-20 md:py-28"
                    >
                        <div className="mx-auto max-w-7xl px-4 sm:px-6">
                            <SectionHeading
                                id="titulo-beneficios"
                                eyebrow="Benefícios"
                                title="Contratação modular, do tamanho da sua empresa"
                                text="Você não paga por um sistema inteiro para usar uma parte dele."
                            />
                            <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                                {BENEFITS.map((benefit) => (
                                    <li
                                        key={benefit.title}
                                        className="rounded-2xl border bg-card p-6 shadow-card"
                                    >
                                        <span className="mb-4 flex size-11 items-center justify-center rounded-xl bg-azure-soft text-azure">
                                            <benefit.icon
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <h3 className="font-bold">
                                            {benefit.title}
                                        </h3>
                                        <p className="mt-2 text-sm text-muted-foreground">
                                            {benefit.text}
                                        </p>
                                    </li>
                                ))}
                            </ul>

                            {combinations.length > 0 && (
                                <div className="mt-16">
                                    <h3 className="mb-6 text-2xl font-bold">
                                        Combinações para diferentes negócios
                                    </h3>
                                    <ul className="grid gap-5 md:grid-cols-2">
                                        {combinations.map((combo) => (
                                            <li
                                                key={combo.title}
                                                className="flex flex-col rounded-2xl border bg-card p-6 shadow-card"
                                            >
                                                <h4 className="font-display text-lg font-bold">
                                                    {combo.title}
                                                </h4>
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    {combo.text}
                                                </p>
                                                <ul className="mt-4 flex flex-wrap gap-2">
                                                    {combo.modules.map(
                                                        (identifier) => (
                                                            <li
                                                                key={identifier}
                                                                {...moduleTone(
                                                                    identifier,
                                                                )}
                                                                className="module-tone inline-flex items-center gap-1.5 rounded-full bg-module-soft px-2.5 py-1 text-xs font-semibold text-module"
                                                            >
                                                                <ApplicationIcon
                                                                    name={
                                                                        byId.get(
                                                                            identifier,
                                                                        )
                                                                            ?.icon ??
                                                                        null
                                                                    }
                                                                    className="size-3.5"
                                                                />
                                                                {nameOf(
                                                                    identifier,
                                                                )}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                                <Button
                                                    variant="outline"
                                                    className="mt-5 self-start"
                                                    onClick={() => {
                                                        setSelected(
                                                            combo.modules,
                                                        );
                                                        document
                                                            .getElementById(
                                                                'monte',
                                                            )
                                                            ?.scrollIntoView();
                                                    }}
                                                >
                                                    Usar esta combinação
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </div>
                    </section>

                    {/* Demonstrações */}
                    {gallery.length > 0 && (
                        <section
                            aria-labelledby="titulo-telas"
                            className="border-y bg-card py-20 md:py-28"
                        >
                            <div className="mx-auto max-w-7xl px-4 sm:px-6">
                                <SectionHeading
                                    id="titulo-telas"
                                    eyebrow="Por dentro"
                                    title="Telas reais, pensadas para a rotina"
                                    text="Capturas do VetorFlex com dados de demonstração."
                                />
                                <div className="grid gap-6 md:grid-cols-2">
                                    {gallery.map((image) => (
                                        <figure
                                            key={image.src}
                                            className="overflow-hidden rounded-2xl border bg-background shadow-card"
                                        >
                                            <img
                                                src={image.src}
                                                alt={image.alt}
                                                width={1440}
                                                height={900}
                                                className="block w-full border-b"
                                                loading="lazy"
                                                decoding="async"
                                            />
                                            <figcaption className="px-4 py-3 text-sm text-muted-foreground">
                                                {image.alt}
                                            </figcaption>
                                        </figure>
                                    ))}
                                </div>
                            </div>
                        </section>
                    )}

                    {/* Segurança */}
                    <section
                        aria-labelledby="titulo-seguranca"
                        className="py-20 md:py-28"
                    >
                        <div className="mx-auto grid max-w-7xl gap-12 px-4 sm:px-6 lg:grid-cols-[0.9fr_1.1fr] lg:items-center">
                            <div>
                                <SectionHeading
                                    id="titulo-seguranca"
                                    eyebrow="Segurança"
                                    title="Seus dados organizados e protegidos"
                                    text="A plataforma foi construída para várias empresas desde o início, com separação e controle de acesso em cada operação."
                                />
                                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                    <ShieldCheck
                                        className="size-5 text-brand"
                                        aria-hidden="true"
                                    />
                                    Conexão protegida e senhas guardadas com
                                    criptografia.
                                </p>
                            </div>
                            <ul className="grid gap-4 sm:grid-cols-2">
                                {SECURITY.map((item) => (
                                    <li
                                        key={item.title}
                                        className="rounded-2xl border bg-card p-5 shadow-card"
                                    >
                                        <item.icon
                                            className="mb-3 size-6 text-brand"
                                            aria-hidden="true"
                                        />
                                        <h3 className="font-bold">
                                            {item.title}
                                        </h3>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {item.text}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </section>

                    {/* Perguntas */}
                    <section
                        id="perguntas"
                        aria-labelledby="titulo-perguntas"
                        className="scroll-mt-20 border-t bg-card py-20 md:py-28"
                    >
                        <div className="mx-auto max-w-3xl px-4 sm:px-6">
                            <SectionHeading
                                id="titulo-perguntas"
                                eyebrow="Perguntas frequentes"
                                title="Tire suas dúvidas"
                                align="center"
                            />
                            <div className="space-y-3">
                                {FAQ.map((item) => (
                                    <details
                                        key={item.question}
                                        className="group rounded-xl border bg-background p-5 open:shadow-card"
                                    >
                                        <summary className="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold marker:hidden">
                                            {item.question}
                                            <Plus
                                                aria-hidden="true"
                                                className="size-5 shrink-0 text-brand transition-transform group-open:rotate-45"
                                            />
                                        </summary>
                                        <p className="mt-3 text-muted-foreground">
                                            {item.answer(trialDays)}
                                        </p>
                                    </details>
                                ))}
                            </div>
                        </div>
                    </section>

                    {/* Chamada final */}
                    <section
                        aria-labelledby="titulo-cta"
                        className="px-4 py-20 sm:px-6"
                    >
                        <div className="brand-gradient relative mx-auto max-w-7xl overflow-hidden rounded-3xl px-6 py-14 text-center text-white sm:px-12 md:py-20">
                            <div
                                aria-hidden="true"
                                className="brand-grid absolute inset-0 [mask-image:radial-gradient(70%_70%_at_50%_50%,black,transparent)]"
                            />
                            <div className="relative mx-auto max-w-2xl space-y-6">
                                <h2
                                    id="titulo-cta"
                                    className="text-3xl font-extrabold text-balance md:text-4xl"
                                >
                                    Monte o sistema da sua empresa hoje
                                </h2>
                                <p className="text-lg text-slate-300">
                                    {isOpenForSignup
                                        ? `${trialDays} dias para experimentar, sem cartão e sem cobrança automática.`
                                        : 'As aplicações estão sendo preparadas. Fale com a nossa equipe para conhecer o VetorFlex.'}
                                </p>
                                <div className="flex flex-col justify-center gap-3 sm:flex-row">
                                    {isOpenForSignup && (
                                        <Button
                                            size="lg"
                                            asChild
                                            className="h-12 bg-teal-400 px-6 text-base text-slate-950 hover:bg-teal-300"
                                        >
                                            <Link href={signupHref}>
                                                Começar grátis
                                                <ArrowRight
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                            </Link>
                                        </Button>
                                    )}
                                    <Button
                                        size="lg"
                                        variant="outline"
                                        asChild
                                        className="h-12 border-white/25 bg-white/5 px-6 text-base text-white hover:bg-white/10 hover:text-white"
                                    >
                                        <a href="#contato">
                                            Falar com a equipe
                                        </a>
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* Contato */}
                    <section
                        id="contato"
                        aria-labelledby="titulo-contato"
                        className="scroll-mt-20 pb-24"
                    >
                        <div className="mx-auto grid max-w-7xl gap-10 px-4 sm:px-6 lg:grid-cols-[0.8fr_1.2fr]">
                            <div className="space-y-5">
                                <SectionHeading
                                    id="titulo-contato"
                                    eyebrow="Contato comercial"
                                    title="Fale com a nossa equipe"
                                    text="Tire dúvidas sobre as aplicações, valores e implantação."
                                />
                                <ul className="space-y-3">
                                    {contact.email && (
                                        <li>
                                            <a
                                                className="inline-flex items-center gap-3 font-medium text-brand underline-offset-4 hover:underline"
                                                href={`mailto:${contact.email}`}
                                            >
                                                <Mail
                                                    className="size-5"
                                                    aria-hidden="true"
                                                />
                                                {contact.email}
                                            </a>
                                        </li>
                                    )}
                                    {contact.whatsapp && (
                                        <li>
                                            <a
                                                className="inline-flex items-center gap-3 font-medium text-brand underline-offset-4 hover:underline"
                                                href={`https://wa.me/${contact.whatsapp.replace(/\D/g, '')}`}
                                                rel="noopener noreferrer"
                                                target="_blank"
                                            >
                                                <MessageCircle
                                                    className="size-5"
                                                    aria-hidden="true"
                                                />
                                                WhatsApp {contact.whatsapp}
                                            </a>
                                        </li>
                                    )}
                                </ul>
                            </div>
                            <div className="rounded-2xl border bg-card p-6 shadow-card sm:p-8">
                                <ContactForm applications={selected} />
                            </div>
                        </div>
                    </section>
                </main>

                <PublicFooter contact={contact} />
                <WhatsappButton number={contact.whatsapp} />
            </div>
        </>
    );
}
