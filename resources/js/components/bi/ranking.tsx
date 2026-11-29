import { Link } from '@inertiajs/react';
import { formatBi } from './format';
import type { BiRanking } from './types';

/**
 * Ranking (lista ordenada) ou distribuição (barras horizontais proporcionais ao maior valor). O valor e o rótulo
 * ficam sempre em texto; a barra só reforça a proporção.
 */
export default function Ranking({
    ranking,
    module,
}: {
    ranking: BiRanking;
    module: string;
}) {
    const max = Math.max(
        ...ranking.rows.map((row) => Number(row.value) || 0),
        0,
    );

    return (
        <section
            data-module={module}
            className="bi-chart module-tone space-y-3 rounded-xl border bg-card p-4 shadow-card"
            aria-label={ranking.label}
        >
            <header>
                <h3 className="text-sm font-semibold">{ranking.label}</h3>
                {ranking.hint && (
                    <p className="text-xs text-muted-foreground">
                        {ranking.hint}
                    </p>
                )}
            </header>
            {ranking.rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">{ranking.empty}</p>
            ) : (
                <ol className="space-y-2.5">
                    {ranking.rows.map((row, index) => {
                        const label = (
                            <span className="truncate font-medium">
                                {row.label}
                            </span>
                        );

                        return (
                            <li
                                key={`${row.label}-${index}`}
                                className="text-sm"
                            >
                                <div className="flex items-baseline justify-between gap-3">
                                    <span className="flex min-w-0 items-baseline gap-2">
                                        {ranking.style === 'list' && (
                                            <span className="w-4 shrink-0 text-xs text-muted-foreground tabular-nums">
                                                {index + 1}
                                            </span>
                                        )}
                                        {row.href ? (
                                            <Link
                                                href={row.href}
                                                className="min-w-0 truncate underline-offset-4 hover:underline"
                                            >
                                                {label}
                                            </Link>
                                        ) : (
                                            label
                                        )}
                                    </span>
                                    <span className="shrink-0 font-semibold tabular-nums">
                                        {formatBi(row.value, ranking.format)}
                                    </span>
                                </div>
                                {row.detail && (
                                    <p
                                        className={`truncate text-xs text-muted-foreground ${ranking.style === 'list' ? 'pl-6' : ''}`}
                                    >
                                        {row.detail}
                                    </p>
                                )}
                                {ranking.style === 'bars' && max > 0 && (
                                    <span
                                        aria-hidden="true"
                                        className="mt-1 block h-1.5 rounded-full bg-muted"
                                    >
                                        <span
                                            className="block h-1.5 rounded-full bg-[var(--series-1)]"
                                            style={{
                                                width: `${Math.max((Number(row.value) / max) * 100, 2)}%`,
                                            }}
                                        />
                                    </span>
                                )}
                            </li>
                        );
                    })}
                </ol>
            )}
        </section>
    );
}
