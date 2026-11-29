import { Link } from '@inertiajs/react';
import { ArrowRight, Inbox } from 'lucide-react';
import { Button } from '@/components/ui/button';
import BarChart from './bar-chart';
import MetricCard from './metric-card';
import type { BiSection } from './types';

/** Resumo de um módulo no painel: indicadores principais, a evolução no período e o acesso à análise completa. */
export default function SectionSummary({ section }: { section: BiSection }) {
    const highlights = section.metrics.filter((metric) => metric.highlight);
    const metrics = (
        highlights.length >= 2 ? highlights : section.metrics
    ).slice(0, 4);

    return (
        <section
            data-module={section.module}
            className="module-tone space-y-4 rounded-2xl border bg-card/60 p-4 shadow-card md:p-5"
            aria-labelledby={`bi-${section.module}`}
        >
            <header className="flex flex-wrap items-center justify-between gap-2">
                <h3
                    id={`bi-${section.module}`}
                    className="flex items-center gap-2 text-base font-bold"
                >
                    <span
                        aria-hidden="true"
                        className="h-5 w-1 rounded-full bg-module"
                    />
                    {section.title}
                </h3>
                {section.has_data && (
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={section.bi_href}>
                            Análise completa
                            <ArrowRight aria-hidden="true" />
                        </Link>
                    </Button>
                )}
            </header>
            {!section.has_data ? (
                <div className="flex flex-col items-center gap-2 rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                    <Inbox className="size-6" aria-hidden="true" />
                    <p>Ainda não há registros em {section.title}.</p>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={section.href}>Abrir {section.title}</Link>
                    </Button>
                </div>
            ) : (
                <>
                    <div className="grid grid-cols-2 gap-3">
                        {metrics.map((metric) => (
                            <MetricCard key={metric.key} metric={metric} />
                        ))}
                    </div>
                    {section.series[0] && (
                        <BarChart
                            series={section.series[0]}
                            module={section.module}
                            compact
                        />
                    )}
                </>
            )}
        </section>
    );
}
