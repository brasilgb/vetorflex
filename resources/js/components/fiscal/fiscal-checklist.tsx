import { Link } from '@inertiajs/react';
import {
    CircleAlert,
    CircleCheck,
    CircleDashed,
    CircleMinus,
} from 'lucide-react';
import { settings as settingsRoute } from '@/routes/fiscal';
import type { FiscalChecklistStep } from '@/types';

const presentation = {
    done: {
        icon: CircleCheck,
        tone: 'text-emerald-600 dark:text-emerald-400',
        label: 'Concluído',
    },
    pending: {
        icon: CircleDashed,
        tone: 'text-red-600 dark:text-red-400',
        label: 'Pendente',
    },
    attention: {
        icon: CircleAlert,
        tone: 'text-amber-600 dark:text-amber-400',
        label: 'Atenção',
    },
    skipped: {
        icon: CircleMinus,
        tone: 'text-muted-foreground',
        label: 'Não se aplica',
    },
} as const;

/**
 * Roteiro de preparação fiscal: cada etapa com a situação, o motivo e onde resolver. Na página de configurações os
 * links levam à seção; no painel, à página de configurações.
 */
export default function FiscalChecklist({
    steps,
    linkToSettings = false,
    compact = false,
}: {
    steps: FiscalChecklistStep[];
    linkToSettings?: boolean;
    compact?: boolean;
}) {
    const applicable = steps.filter((step) => step.status !== 'skipped');
    const done = applicable.filter((step) => step.status === 'done').length;
    const visible = compact
        ? steps.filter(
              (step) =>
                  step.status === 'pending' || step.status === 'attention',
          )
        : steps;

    return (
        <section
            aria-label="Preparação para emitir"
            className="space-y-3 rounded-lg border p-4"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h3 className="font-medium">Preparação para emitir</h3>
                <span className="text-sm text-muted-foreground">
                    {done} de {applicable.length} etapas concluídas
                </span>
            </div>
            <div
                className="h-1.5 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={applicable.length}
                aria-valuenow={done}
                aria-label="Etapas concluídas"
            >
                <div
                    className="h-full bg-emerald-500"
                    style={{
                        width: `${applicable.length === 0 ? 0 : (done / applicable.length) * 100}%`,
                    }}
                />
            </div>
            {visible.length === 0 ? (
                <p className="text-sm text-emerald-700 dark:text-emerald-400">
                    Tudo pronto. Acompanhe a homologação e a liberação de
                    produção.
                </p>
            ) : (
                <ol className="divide-y">
                    {visible.map((step) => {
                        const {
                            icon: Icon,
                            tone,
                            label,
                        } = presentation[step.status];
                        const href = step.anchor
                            ? linkToSettings
                                ? `${settingsRoute.url()}#${step.anchor}`
                                : `#${step.anchor}`
                            : null;

                        return (
                            <li
                                key={step.key}
                                className="flex gap-3 py-2.5 text-sm"
                            >
                                <Icon
                                    className={`mt-0.5 size-4 shrink-0 ${tone}`}
                                    aria-hidden
                                />
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">
                                        {step.label}
                                        <span className="sr-only">
                                            {' '}
                                            — {label}
                                        </span>
                                    </p>
                                    <p className="text-muted-foreground">
                                        {step.detail}
                                    </p>
                                </div>
                                {href &&
                                    step.status !== 'done' &&
                                    step.status !== 'skipped' &&
                                    (linkToSettings ? (
                                        <Link
                                            href={href}
                                            className="shrink-0 self-center text-sm underline underline-offset-4"
                                        >
                                            Resolver
                                        </Link>
                                    ) : (
                                        <a
                                            href={href}
                                            className="shrink-0 self-center text-sm underline underline-offset-4"
                                        >
                                            Resolver
                                        </a>
                                    ))}
                            </li>
                        );
                    })}
                </ol>
            )}
        </section>
    );
}
