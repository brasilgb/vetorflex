import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, BarChart3, Inbox, Info } from 'lucide-react';
import AlertList from '@/components/bi/alert-list';
import BarChart from '@/components/bi/bar-chart';
import MetricCard from '@/components/bi/metric-card';
import PeriodFilter from '@/components/bi/period-filter';
import Ranking from '@/components/bi/ranking';
import type { BiPeriod, BiSection } from '@/components/bi/types';
import PageHeader from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

/** Visão gerencial completa de um módulo, com os mesmos filtros de período do painel. */
export default function BiModule({
    section,
    period,
    presets,
    modules,
}: {
    section: BiSection;
    period: BiPeriod;
    presets: Record<string, string>;
    modules: { module: string; title: string }[];
}) {
    return (
        <>
            <Head title={`Indicadores · ${section.title}`} />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    module={section.module}
                    icon={BarChart3}
                    title={`Indicadores de ${section.title}`}
                    description="Números do período escolhido, comparados com o período anterior de mesma duração."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={dashboard()}>
                                    <ArrowLeft aria-hidden="true" />
                                    Painel
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={section.href}>
                                    Abrir {section.title}
                                    <ArrowRight aria-hidden="true" />
                                </Link>
                            </Button>
                        </>
                    }
                />
                {modules.length > 1 && (
                    <nav
                        aria-label="Indicadores por aplicação"
                        className="-mx-1 flex gap-1 overflow-x-auto px-1 pb-1"
                    >
                        {modules.map((item) => (
                            <Link
                                key={item.module}
                                href={`/bi/${item.module}`}
                                data={{
                                    period: period.preset,
                                    ...(period.preset === 'custom'
                                        ? {
                                              from: period.from,
                                              until: period.until,
                                          }
                                        : {}),
                                }}
                                aria-current={
                                    item.module === section.module
                                        ? 'page'
                                        : undefined
                                }
                                className={`shrink-0 rounded-full border px-3 py-1.5 text-sm transition-colors ${item.module === section.module ? 'border-transparent bg-primary font-semibold text-primary-foreground' : 'bg-card hover:bg-muted'}`}
                            >
                                {item.title}
                            </Link>
                        ))}
                    </nav>
                )}
                <PeriodFilter
                    url={`/bi/${section.module}`}
                    period={period}
                    presets={presets}
                />
                {!section.has_data ? (
                    <div className="flex flex-col items-center gap-3 rounded-2xl border border-dashed bg-card p-10 text-center">
                        <Inbox
                            className="size-8 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p className="font-semibold">
                            Ainda não há registros em {section.title}.
                        </p>
                        <p className="text-sm text-muted-foreground">
                            Os indicadores aparecem depois dos primeiros
                            lançamentos.
                        </p>
                        <Button asChild>
                            <Link href={section.href}>
                                Abrir {section.title}
                            </Link>
                        </Button>
                    </div>
                ) : (
                    <>
                        <AlertList alerts={section.alerts} />
                        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            {section.metrics.map((metric) => (
                                <MetricCard key={metric.key} metric={metric} />
                            ))}
                        </div>
                        {section.series.map((series) => (
                            <div
                                key={series.key}
                                className="rounded-2xl border bg-card p-4 shadow-card"
                            >
                                <BarChart
                                    series={series}
                                    module={section.module}
                                />
                            </div>
                        ))}
                        {section.rankings.length > 0 && (
                            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                {section.rankings.map((ranking) => (
                                    <Ranking
                                        key={ranking.key}
                                        ranking={ranking}
                                        module={section.module}
                                    />
                                ))}
                            </div>
                        )}
                        {section.notes.map((note) => (
                            <p
                                key={note}
                                className="flex items-start gap-2 text-sm text-muted-foreground"
                            >
                                <Info
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {note}
                            </p>
                        ))}
                    </>
                )}
            </div>
        </>
    );
}

BiModule.layout = {
    breadcrumbs: [
        { title: 'Painel', href: dashboard() },
        { title: 'Indicadores', href: '#' },
    ],
};
