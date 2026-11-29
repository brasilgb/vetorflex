import { Link } from '@inertiajs/react';
import { AlertOctagon, AlertTriangle, ArrowRight, Info } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { BiAlert } from './types';

const LEVELS = {
    danger: {
        icon: AlertOctagon,
        label: 'Crítico',
        className:
            'border-rose-300 bg-rose-50 text-rose-950 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-100',
    },
    warning: {
        icon: AlertTriangle,
        label: 'Atenção',
        className:
            'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100',
    },
    info: {
        icon: Info,
        label: 'Aviso',
        className:
            'border-sky-300 bg-sky-50 text-sky-950 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-100',
    },
} as const;

const ORDER = { danger: 0, warning: 1, info: 2 } as const;

/** Alertas objetivos, do mais grave ao informativo, cada um com ícone e rótulo (nunca só a cor). */
export default function AlertList({
    alerts,
    titles,
}: {
    alerts: BiAlert[];
    titles?: Record<string, string>;
}) {
    if (alerts.length === 0) {
        return null;
    }

    return (
        <ul className="grid gap-2 lg:grid-cols-2" aria-label="Alertas">
            {[...alerts]
                .sort((a, b) => ORDER[a.level] - ORDER[b.level])
                .map((alert, index) => {
                    const level = LEVELS[alert.level];
                    const Icon = level.icon;
                    const content = (
                        <>
                            <Icon
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span className="min-w-0 flex-1">
                                <span className="text-xs font-semibold uppercase">
                                    {level.label}
                                    {titles?.[alert.module] &&
                                        ` · ${titles[alert.module]}`}
                                </span>
                                <span className="block">{alert.message}</span>
                            </span>
                            {alert.href && (
                                <ArrowRight
                                    className="mt-0.5 size-4 shrink-0 opacity-60"
                                    aria-hidden="true"
                                />
                            )}
                        </>
                    );
                    const className = cn(
                        'flex items-start gap-2.5 rounded-xl border p-3 text-sm',
                        level.className,
                    );

                    return (
                        <li key={`${alert.module}-${index}`}>
                            {alert.href ? (
                                <Link
                                    href={alert.href}
                                    className={cn(
                                        className,
                                        'transition-opacity hover:opacity-90 focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none',
                                    )}
                                >
                                    {content}
                                </Link>
                            ) : (
                                <div className={className}>{content}</div>
                            )}
                        </li>
                    );
                })}
        </ul>
    );
}
