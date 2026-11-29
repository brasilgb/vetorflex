import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { moduleTone } from '@/lib/module-theme';
import { cn } from '@/lib/utils';

/**
 * Cabeçalho padrão das telas internas: ícone na cor complementar do módulo, título, descrição e ações.
 * Mantém a mesma estrutura em todas as aplicações; só a cor muda.
 */
export default function PageHeader({
    title,
    description,
    icon: Icon,
    module,
    actions,
    className,
}: {
    title: string;
    description?: ReactNode;
    icon?: LucideIcon;
    module?: string;
    actions?: ReactNode;
    className?: string;
}) {
    const tone = moduleTone(module);

    return (
        <div
            data-module={tone['data-module']}
            className={cn(
                'module-tone flex flex-wrap items-start justify-between gap-4',
                className,
            )}
        >
            <div className="flex min-w-0 items-start gap-3">
                {Icon && (
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-module-soft text-module">
                        <Icon className="size-5" aria-hidden="true" />
                    </span>
                )}
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight">
                        {title}
                    </h1>
                    {description && (
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
            </div>
            {actions && (
                <div className="flex flex-wrap items-center gap-2">
                    {actions}
                </div>
            )}
        </div>
    );
}
