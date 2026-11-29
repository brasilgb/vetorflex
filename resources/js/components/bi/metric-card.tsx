import { Link } from '@inertiajs/react';
import { ArrowDownRight, ArrowUpRight, Minus } from 'lucide-react';
import { cn } from '@/lib/utils';
import { formatBi, variation } from './format';
import type { BiMetric } from './types';

/**
 * Indicador com a variação em relação ao período anterior. A cor da variação segue o significado comercial
 * (`direction`): para despesas e atrasos, cair é bom. Sem dados, mostra "—" e "Sem dados", nunca um zero.
 */
export default function MetricCard({ metric }: { metric: BiMetric }) {
    const change = variation(metric.value, metric.previous);
    const isGood =
        change === null || metric.direction === 'neutral'
            ? null
            : metric.direction === 'up'
              ? change > 0
              : change < 0;
    const Icon =
        change === null || Math.abs(change) < 0.05
            ? Minus
            : change > 0
              ? ArrowUpRight
              : ArrowDownRight;
    const body = (
        <>
            <span className="text-xs font-medium text-muted-foreground">
                {metric.label}
            </span>
            <span className="mt-1 block text-2xl font-bold tracking-tight tabular-nums">
                {formatBi(metric.value, metric.format)}
            </span>
            {metric.value === null && (
                <span className="text-xs text-muted-foreground">
                    Sem dados para calcular
                </span>
            )}
            {metric.previous !== null && (
                <span className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs">
                    {change !== null && (
                        <span
                            className={cn(
                                'inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 font-semibold tabular-nums',
                                isGood === null &&
                                    'bg-muted text-muted-foreground',
                                isGood === true &&
                                    'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
                                isGood === false &&
                                    'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300',
                            )}
                        >
                            <Icon className="size-3" aria-hidden="true" />
                            {change > 0 ? '+' : ''}
                            {change.toLocaleString('pt-BR', {
                                maximumFractionDigits: 1,
                            })}
                            %
                            <span className="sr-only">
                                {isGood === null
                                    ? ''
                                    : isGood
                                      ? ' (melhora)'
                                      : ' (piora)'}
                            </span>
                        </span>
                    )}
                    <span className="text-muted-foreground">
                        antes: {formatBi(metric.previous, metric.format)}
                    </span>
                </span>
            )}
            {metric.hint && (
                <span className="mt-1.5 block text-xs leading-snug text-muted-foreground">
                    {metric.hint}
                </span>
            )}
        </>
    );
    const className =
        'block h-full rounded-xl border bg-card p-4 shadow-card transition-colors';

    return metric.href ? (
        <Link
            href={metric.href}
            className={cn(
                className,
                'hover:border-module/50 hover:bg-module-soft/40 focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none',
            )}
        >
            {body}
        </Link>
    ) : (
        <div className={className}>{body}</div>
    );
}
