import { useEffect, useRef, useState } from 'react';
import { formatBi } from './format';
import type { BiSeries } from './types';

const HEIGHT = 180;
const GAP = 2;

/**
 * Evolução no período em barras finas, com o período anterior como referência tracejada. Uma segunda série (por
 * exemplo, saídas ou despesas) vira barras lado a lado, com legenda. Passar o mouse ou focar uma barra mostra os
 * valores; a tabela de dados fica disponível abaixo do gráfico.
 */
export default function BarChart({
    series,
    module,
    compact = false,
}: {
    series: BiSeries;
    module: string;
    compact?: boolean;
}) {
    const [active, setActive] = useState<number | null>(null);
    const container = useRef<HTMLElement>(null);
    const [width, setWidth] = useState(640);

    useEffect(() => {
        const element = container.current;

        if (!element || typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(([entry]) =>
            setWidth(Math.max(200, Math.round(entry.contentRect.width))),
        );
        observer.observe(element);

        return () => observer.disconnect();
    }, []);
    const points = series.points;
    const secondary = series.secondary?.points ?? null;
    const hasPrevious = points.some((point) => point.previous !== null);
    const values = points.flatMap((point, index) => [
        Number(point.value),
        Number(point.previous ?? 0),
        Number(secondary?.[index]?.value ?? 0),
    ]);
    const max = Math.max(...values, 0);
    const slot = width / Math.max(points.length, 1);
    // Barras finas: no máximo 28px cada, centralizadas no intervalo.
    const barWidth = Math.min(
        28,
        secondary ? (slot - GAP * 3) / 2 : slot * 0.6,
    );
    const groupWidth = secondary ? barWidth * 2 + GAP : barWidth;
    const height = compact ? 110 : HEIGHT;
    const scale = (value: string | null | undefined) =>
        max === 0 ? 0 : (Number(value ?? 0) / max) * (height - 8);
    const labelEvery = Math.max(1, Math.ceil((points.length * 44) / width));
    const isEmpty = max === 0;
    const hovered = active === null ? null : points[active];

    return (
        <figure
            ref={container}
            data-module={module}
            className="bi-chart module-tone min-w-0 space-y-2"
        >
            <figcaption className="flex flex-wrap items-center justify-between gap-2 text-sm">
                <span className="font-medium">{series.label}</span>
                <span className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                    {(secondary || hasPrevious) && (
                        <span className="inline-flex items-center gap-1.5">
                            <span
                                aria-hidden="true"
                                className="size-2.5 rounded-sm bg-[var(--series-1)]"
                            />
                            {series.secondary
                                ? series.secondary.primary
                                : 'Período atual'}
                        </span>
                    )}
                    {secondary && series.secondary && (
                        <span className="inline-flex items-center gap-1.5">
                            <span
                                aria-hidden="true"
                                className="size-2.5 rounded-sm bg-[var(--series-2)]"
                            />
                            {series.secondary.label}
                        </span>
                    )}
                    {hasPrevious && !secondary && (
                        <span className="inline-flex items-center gap-1.5">
                            <span
                                aria-hidden="true"
                                className="size-2.5 rounded-sm border border-dashed border-[var(--series-reference)]"
                            />
                            Período anterior
                        </span>
                    )}
                </span>
            </figcaption>
            {isEmpty ? (
                <p className="flex items-center justify-center rounded-lg border border-dashed py-8 text-sm text-muted-foreground">
                    Sem movimento no período.
                </p>
            ) : (
                <div className="relative">
                    <svg
                        width={width}
                        height={height + 18}
                        viewBox={`0 0 ${width} ${height + 18}`}
                        className="block max-w-full overflow-visible"
                        role="img"
                        aria-label={`${series.label}: gráfico de barras com ${points.length} intervalos. Os valores estão na tabela de dados.`}
                        onMouseLeave={() => setActive(null)}
                    >
                        <line
                            x1={0}
                            x2={width}
                            y1={height}
                            y2={height}
                            className="stroke-border"
                            strokeWidth={1}
                        />
                        {points.map((point, index) => {
                            const x = index * slot + (slot - groupWidth) / 2;
                            const current = scale(point.value);
                            const previous = scale(point.previous);
                            const other = secondary
                                ? scale(secondary[index]?.value)
                                : 0;

                            return (
                                <g
                                    key={point.key}
                                    tabIndex={0}
                                    role="presentation"
                                    onMouseEnter={() => setActive(index)}
                                    onFocus={() => setActive(index)}
                                    onBlur={() => setActive(null)}
                                    className="outline-none"
                                >
                                    <rect
                                        x={index * slot}
                                        y={0}
                                        width={slot}
                                        height={height}
                                        className={
                                            active === index
                                                ? 'fill-muted/70'
                                                : 'fill-transparent'
                                        }
                                    />
                                    {!secondary &&
                                        point.previous !== null &&
                                        previous > 0 && (
                                            <rect
                                                x={x}
                                                y={height - previous}
                                                width={barWidth}
                                                height={previous}
                                                rx={3}
                                                fill="none"
                                                stroke="var(--series-reference)"
                                                strokeDasharray="3 2"
                                                strokeWidth={1}
                                            />
                                        )}
                                    {current > 0 && (
                                        <path
                                            d={roundedTop(
                                                x,
                                                height - current,
                                                barWidth,
                                                current,
                                            )}
                                            fill="var(--series-1)"
                                        />
                                    )}
                                    {secondary && other > 0 && (
                                        <path
                                            d={roundedTop(
                                                x + barWidth + GAP,
                                                height - other,
                                                barWidth,
                                                other,
                                            )}
                                            fill="var(--series-2)"
                                        />
                                    )}
                                    {index % labelEvery === 0 && (
                                        <text
                                            x={index * slot + slot / 2}
                                            y={height + 13}
                                            textAnchor="middle"
                                            className="fill-muted-foreground text-[10px]"
                                        >
                                            {point.label}
                                        </text>
                                    )}
                                </g>
                            );
                        })}
                    </svg>
                    {hovered && active !== null && (
                        <div
                            role="status"
                            className="pointer-events-none absolute top-0 z-10 min-w-40 rounded-lg border bg-popover px-3 py-2 text-xs text-popover-foreground shadow-raised"
                            style={{
                                left: `${Math.min(Math.max(((active + 0.5) / points.length) * 100, 12), 88)}%`,
                                transform: 'translateX(-50%)',
                            }}
                        >
                            <p className="font-semibold">{hovered.label}</p>
                            <p className="tabular-nums">
                                {series.secondary
                                    ? series.secondary.primary
                                    : 'Atual'}
                                : {formatBi(hovered.value, series.format)}
                            </p>
                            {secondary && series.secondary && (
                                <p className="tabular-nums">
                                    {series.secondary.label}:{' '}
                                    {formatBi(
                                        secondary[active]?.value,
                                        series.format,
                                    )}
                                </p>
                            )}
                            {!secondary && hovered.previous !== null && (
                                <p className="text-muted-foreground tabular-nums">
                                    Anterior:{' '}
                                    {formatBi(hovered.previous, series.format)}
                                </p>
                            )}
                        </div>
                    )}
                </div>
            )}
            {!isEmpty && (
                <details className="text-xs">
                    <summary className="cursor-pointer text-muted-foreground hover:text-foreground">
                        Ver dados em tabela
                    </summary>
                    <div className="mt-2 max-h-60 overflow-auto rounded-lg border">
                        <table className="w-full text-left">
                            <thead className="bg-muted/50">
                                <tr>
                                    <th className="px-3 py-1.5">Intervalo</th>
                                    <th className="px-3 py-1.5 text-right">
                                        {series.secondary
                                            ? series.secondary.primary
                                            : 'Atual'}
                                    </th>
                                    {secondary && series.secondary && (
                                        <th className="px-3 py-1.5 text-right">
                                            {series.secondary.label}
                                        </th>
                                    )}
                                    {!secondary && hasPrevious && (
                                        <th className="px-3 py-1.5 text-right">
                                            Anterior
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {points.map((point, index) => (
                                    <tr key={point.key}>
                                        <td className="px-3 py-1">
                                            {point.label}
                                        </td>
                                        <td className="px-3 py-1 text-right tabular-nums">
                                            {formatBi(
                                                point.value,
                                                series.format,
                                            )}
                                        </td>
                                        {secondary && (
                                            <td className="px-3 py-1 text-right tabular-nums">
                                                {formatBi(
                                                    secondary[index]?.value,
                                                    series.format,
                                                )}
                                            </td>
                                        )}
                                        {!secondary && hasPrevious && (
                                            <td className="px-3 py-1 text-right text-muted-foreground tabular-nums">
                                                {formatBi(
                                                    point.previous,
                                                    series.format,
                                                )}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </details>
            )}
        </figure>
    );
}

/** Barra ancorada na base com o topo arredondado (4px), como pede a especificação das marcas. */
function roundedTop(
    x: number,
    y: number,
    width: number,
    height: number,
): string {
    const radius = Math.min(4, width / 2, height);

    return `M${x},${y + height} V${y + radius} Q${x},${y} ${x + radius},${y} H${x + width - radius} Q${x + width},${y} ${x + width},${y + radius} V${y + height} Z`;
}
