import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';

export const SIGNUP_STEPS = [
    'Aplicações',
    'Revisão',
    'Responsável',
    'Empresa',
    'Confirmação',
] as const;

/** Indicador de progresso do cadastro (5 etapas; a última é a confirmação do e-mail). */
export default function SignupSteps({ current }: { current: number }) {
    return (
        <nav aria-label="Etapas do cadastro">
            <p className="mb-3 text-sm font-medium text-muted-foreground sm:hidden">
                Etapa {current + 1} de {SIGNUP_STEPS.length}:{' '}
                <span className="text-foreground">{SIGNUP_STEPS[current]}</span>
            </p>
            <ol className="flex items-center gap-1.5 sm:gap-2">
                {SIGNUP_STEPS.map((label, index) => {
                    const done = index < current;
                    const active = index === current;

                    return (
                        <li
                            key={label}
                            aria-current={active ? 'step' : undefined}
                            className="flex flex-1 items-center gap-2"
                        >
                            <span
                                className={cn(
                                    'flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-bold transition-colors',
                                    done && 'bg-brand text-brand-foreground',
                                    active &&
                                        'bg-ink text-white ring-4 ring-brand-soft dark:bg-brand dark:text-brand-foreground',
                                    !done &&
                                        !active &&
                                        'bg-muted text-muted-foreground',
                                )}
                            >
                                {done ? (
                                    <Check
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    index + 1
                                )}
                                <span className="sr-only">
                                    {done ? ' (concluída)' : ''}
                                </span>
                            </span>
                            <span
                                className={cn(
                                    'hidden text-sm whitespace-nowrap sm:inline',
                                    active
                                        ? 'font-semibold text-foreground'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {label}
                            </span>
                            {index < SIGNUP_STEPS.length - 1 && (
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'h-0.5 flex-1 rounded-full',
                                        done ? 'bg-brand' : 'bg-border',
                                    )}
                                />
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
