import type { ReactNode } from 'react';
import FormField from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type { FiscalStatus } from './types';

export const statusPresentation: Record<
    FiscalStatus,
    { label: string; tone: string }
> = {
    done: {
        label: 'Concluído',
        tone: 'border-emerald-500/50 text-emerald-700 dark:text-emerald-400',
    },
    pending: {
        label: 'Pendente',
        tone: 'border-red-500/50 text-red-700 dark:text-red-400',
    },
    attention: {
        label: 'Atenção',
        tone: 'border-amber-500/50 text-amber-700 dark:text-amber-400',
    },
    skipped: {
        label: 'Não se aplica',
        tone: 'text-muted-foreground',
    },
};

export function TextField({
    id,
    label,
    value,
    onChange,
    error,
    hint,
    type = 'text',
    placeholder,
    className,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    hint?: string;
    type?: string;
    placeholder?: string;
    className?: string;
}) {
    return (
        <FormField
            id={id}
            label={label}
            hint={hint}
            error={error}
            className={className}
        >
            <Input
                id={id}
                type={type}
                autoComplete={type === 'password' ? 'new-password' : undefined}
                placeholder={placeholder}
                value={value}
                aria-invalid={error ? true : undefined}
                onChange={(event) => onChange(event.target.value)}
            />
        </FormField>
    );
}

/** Aviso de categoria que não se aplica ou depende da plataforma, com o caminho para resolver. */
export function Notice({
    tone = 'info',
    children,
}: {
    tone?: 'info' | 'warning';
    children: ReactNode;
}) {
    return (
        <p
            className={cn(
                'rounded-md border p-3 text-sm',
                tone === 'warning' && 'border-amber-500/50',
            )}
        >
            {children}
        </p>
    );
}

export function FormGrid({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('grid gap-4 sm:grid-cols-2', className)}>
            {children}
        </div>
    );
}
