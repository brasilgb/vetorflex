import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    PartyPopper,
    Settings2,
    UsersRound,
    Wrench,
} from 'lucide-react';
import AlertList from '@/components/bi/alert-list';
import PeriodFilter from '@/components/bi/period-filter';
import SectionSummary from '@/components/bi/section-summary';
import type { BiPeriod, BiSection } from '@/components/bi/types';
import ApplicationIcon from '@/components/commercial/application-icon';
import SubscriptionNotice from '@/components/commercial/subscription-notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { moduleTone } from '@/lib/module-theme';
import { dashboard } from '@/routes';
import { index as applicationsRoute } from '@/routes/company/applications';
import { index as membersRoute } from '@/routes/company/members';
import type { SubscriptionSummary } from '@/types';

type Overview = {
    company: { id: number; name: string };
    subscription: SubscriptionSummary;
    applications: {
        identifier: string;
        name: string;
        tagline: string | null;
        icon: string | null;
        href: string | null;
        steps: string[];
        needs_setup: boolean;
        indicators: { label: string; value: number | string }[];
    }[];
};

function greeting(): string {
    const hour = new Date().getHours();

    if (hour < 12) {
        return 'Bom dia';
    }

    return hour < 18 ? 'Boa tarde' : 'Boa noite';
}

export default function Dashboard({
    overview,
    bi,
    firstAccess = false,
}: {
    overview: Overview;
    bi: {
        period: BiPeriod;
        presets: Record<string, string>;
        sections: BiSection[];
    };
    firstAccess?: boolean;
}) {
    const tenant = useTenant();
    const isNew =
        bi.sections.every((section) => !section.has_data) &&
        overview.applications.every((app) =>
            app.indicators.every((indicator) => indicator.value === 0),
        );
    const alerts = bi.sections.flatMap((section) => section.alerts);
    const titles = Object.fromEntries(
        bi.sections.map((section) => [section.module, section.title]),
    );

    return (
        <>
            <Head title="Painel" />
            <div className="space-y-6 p-4 md:p-6">
                <section
                    aria-labelledby="titulo-painel"
                    className="brand-gradient relative overflow-hidden rounded-2xl p-6 text-white shadow-raised md:p-8"
                >
                    <div
                        aria-hidden="true"
                        className="brand-grid absolute inset-0 [mask-image:radial-gradient(60%_80%_at_80%_20%,black,transparent)]"
                    />
                    <div className="relative flex flex-wrap items-end justify-between gap-5">
                        <div className="space-y-2">
                            <p className="text-sm text-teal-200">
                                {greeting()}! Você está em
                            </p>
                            <h1
                                id="titulo-painel"
                                className="text-2xl font-extrabold tracking-tight md:text-3xl"
                            >
                                {overview.company.name}
                            </h1>
                            <p className="max-w-xl text-sm text-slate-300">
                                {isNew
                                    ? 'Seu VetorFlex está pronto. Abra uma aplicação e siga os primeiros passos.'
                                    : 'Suas aplicações, os números do mês e atalhos para o dia a dia.'}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {tenant.canManageTeam && (
                                <Button
                                    variant="outline"
                                    asChild
                                    className="border-white/25 bg-white/5 text-white hover:bg-white/10 hover:text-white"
                                >
                                    <Link href={membersRoute()}>
                                        <UsersRound aria-hidden="true" />
                                        Equipe
                                    </Link>
                                </Button>
                            )}
                            <Button
                                asChild
                                className="bg-teal-400 text-slate-950 hover:bg-teal-300"
                            >
                                <Link href={applicationsRoute()}>
                                    <Settings2 aria-hidden="true" />
                                    Gerenciar aplicações
                                </Link>
                            </Button>
                        </div>
                    </div>
                </section>

                {firstAccess && (
                    <div
                        role="status"
                        className="flex items-start gap-3 rounded-2xl border border-brand/20 bg-brand-soft p-4 text-sm text-brand"
                    >
                        <PartyPopper
                            className="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <p>
                            <strong className="block font-semibold">
                                Tudo pronto! Boas-vindas ao VetorFlex.
                            </strong>
                            A empresa foi criada com as aplicações escolhidas.
                            Comece pelos primeiros passos de cada uma e convide
                            sua equipe quando quiser.
                        </p>
                    </div>
                )}

                <SubscriptionNotice subscription={overview.subscription} />
                {bi.sections.length > 0 && (
                    <section
                        aria-labelledby="titulo-indicadores"
                        className="space-y-4"
                    >
                        <div className="flex flex-wrap items-end justify-between gap-2">
                            <div>
                                <h2
                                    id="titulo-indicadores"
                                    className="text-lg font-bold"
                                >
                                    Visão gerencial
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Indicadores das aplicações que você acessa.
                                    Clique em um número para ver os registros.
                                </p>
                            </div>
                        </div>
                        <PeriodFilter
                            url={dashboard.url()}
                            period={bi.period}
                            presets={bi.presets}
                        />
                        {alerts.length > 0 && (
                            <div className="space-y-2">
                                <h3 className="text-sm font-semibold">
                                    Pontos de atenção ({alerts.length})
                                </h3>
                                <AlertList alerts={alerts} titles={titles} />
                            </div>
                        )}
                        <div className="grid gap-4 xl:grid-cols-2">
                            {bi.sections.map((section) => (
                                <SectionSummary
                                    key={section.module}
                                    section={section}
                                />
                            ))}
                        </div>
                    </section>
                )}

                {overview.applications.length === 0 ? (
                    <div className="space-y-4 rounded-2xl border border-dashed bg-card p-10 text-center">
                        <p className="font-semibold">
                            Nenhuma aplicação habilitada para esta empresa.
                        </p>
                        <p className="text-sm text-muted-foreground">
                            Escolha as aplicações que a empresa vai usar.
                        </p>
                        <Button asChild>
                            <Link href={applicationsRoute()}>
                                Escolher aplicações
                            </Link>
                        </Button>
                    </div>
                ) : (
                    <section aria-labelledby="titulo-aplicacoes">
                        <h2
                            id="titulo-aplicacoes"
                            className="mb-3 text-lg font-bold"
                        >
                            Suas aplicações
                        </h2>
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {overview.applications.map((app) => (
                                <article
                                    key={app.identifier}
                                    {...moduleTone(app.identifier)}
                                    className="module-tone relative flex flex-col overflow-hidden rounded-2xl border bg-card p-5 shadow-card transition-shadow hover:shadow-raised"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="absolute inset-x-0 top-0 h-1 bg-module"
                                    />
                                    <div className="mb-4 flex items-start justify-between gap-2">
                                        <span className="flex items-center gap-3">
                                            <span className="flex size-11 items-center justify-center rounded-xl bg-module-soft text-module">
                                                <ApplicationIcon
                                                    name={app.icon}
                                                    className="size-5"
                                                />
                                            </span>
                                            <span>
                                                <span className="block font-display font-bold">
                                                    {app.name}
                                                </span>
                                                {app.tagline && (
                                                    <span className="block text-xs text-muted-foreground">
                                                        {app.tagline}
                                                    </span>
                                                )}
                                            </span>
                                        </span>
                                        {app.needs_setup && (
                                            <Badge
                                                variant="outline"
                                                className="gap-1 border-warning/40 bg-warning-soft text-warning"
                                            >
                                                <Wrench
                                                    className="size-3"
                                                    aria-hidden="true"
                                                />
                                                Requer configuração
                                            </Badge>
                                        )}
                                    </div>
                                    {app.indicators.length > 0 && (
                                        <dl className="mb-4 grid grid-cols-2 gap-2">
                                            {app.indicators.map((indicator) => (
                                                <div
                                                    key={indicator.label}
                                                    className="rounded-xl bg-muted p-3"
                                                >
                                                    <dt className="text-xs text-muted-foreground">
                                                        {indicator.label}
                                                    </dt>
                                                    <dd className="font-display text-xl font-bold tabular-nums">
                                                        {indicator.value}
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    )}
                                    <details
                                        className="group mb-4 rounded-xl border p-3 text-sm"
                                        open={app.indicators.every(
                                            (indicator) =>
                                                indicator.value === 0,
                                        )}
                                    >
                                        <summary className="cursor-pointer font-semibold text-module">
                                            Primeiros passos
                                        </summary>
                                        <ol className="mt-2 list-decimal space-y-1 pl-5 text-muted-foreground">
                                            {app.steps.map((step) => (
                                                <li key={step}>{step}</li>
                                            ))}
                                        </ol>
                                    </details>
                                    {app.href && (
                                        <Button
                                            variant="outline"
                                            asChild
                                            className="mt-auto justify-between"
                                        >
                                            <Link href={app.href}>
                                                Abrir {app.name}
                                                <ArrowRight
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                            </Link>
                                        </Button>
                                    )}
                                </article>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Painel', href: dashboard() }],
};
