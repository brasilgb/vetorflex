import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { Ban, Pencil, RotateCcw } from 'lucide-react';
import type { ReactNode } from 'react';
import ConfirmButton from '@/components/confirm-button';
import Pagination from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

/** Tabela padrão das listagens: cabeçalho fixo em cinza, linhas com divisória e rolagem horizontal no celular. */
export function DataTable({
    columns,
    children,
    empty,
    isEmpty,
    className,
}: {
    columns: {
        label: ReactNode;
        className?: string;
        srOnly?: boolean;
        ariaSort?: 'ascending' | 'descending' | 'none';
    }[];
    children: ReactNode;
    empty?: ReactNode;
    isEmpty?: boolean;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'overflow-x-auto rounded-2xl border bg-card shadow-card',
                className,
            )}
        >
            <table className="w-full text-sm">
                <thead className="bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                    <tr>
                        {columns.map((column, index) => (
                            <th
                                key={index}
                                aria-sort={column.ariaSort}
                                scope="col"
                                className={cn(
                                    'px-4 py-3 font-semibold whitespace-nowrap',
                                    column.className,
                                )}
                            >
                                {column.srOnly ? (
                                    <span className="sr-only">
                                        {column.label}
                                    </span>
                                ) : (
                                    column.label
                                )}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {isEmpty ? (
                        <tr>
                            <td
                                colSpan={columns.length}
                                className="p-8 text-center text-muted-foreground"
                            >
                                {empty ?? 'Nenhum registro encontrado.'}
                            </td>
                        </tr>
                    ) : (
                        children
                    )}
                </tbody>
            </table>
        </div>
    );
}

export function Td({
    children,
    className,
}: {
    children?: ReactNode;
    className?: string;
}) {
    return (
        <td className={cn('px-4 py-3 align-middle', className)}>{children}</td>
    );
}

/**
 * Ações de uma linha: editar e inativar/reativar. Cadastros não são apagados, para não perder o histórico de vendas,
 * compras e documentos que apontam para eles.
 */
export function RowActions({
    editHref,
    editLabel = 'Editar',
    toggle,
    children,
}: {
    editHref?: NonNullable<InertiaLinkProps['href']>;
    editLabel?: string;
    toggle?: {
        isActive: boolean;
        name: string;
        deactivateUrl?: string;
        reactivateUrl?: string;
        method?: 'patch' | 'post' | 'delete';
        description?: string;
    };
    children?: ReactNode;
}) {
    return (
        <div className="flex items-center justify-end gap-1">
            {children}
            {editHref !== undefined && (
                <Button
                    variant="ghost"
                    size="icon"
                    asChild
                    title={editLabel}
                    aria-label={editLabel}
                >
                    <Link href={editHref}>
                        <Pencil aria-hidden="true" />
                    </Link>
                </Button>
            )}
            {toggle?.isActive && toggle.deactivateUrl && (
                <ConfirmButton
                    variant="ghost"
                    size="icon"
                    className="text-destructive-foreground hover:text-destructive-foreground"
                    aria-label={`Inativar ${toggle.name}`}
                    route={{
                        url: toggle.deactivateUrl,
                        method: toggle.method ?? 'patch',
                    }}
                    title={`Inativar ${toggle.name}?`}
                    description={
                        toggle.description ??
                        'Deixa de aparecer nas novas operações. O histórico já registrado é preservado e o cadastro pode ser reativado.'
                    }
                    confirmLabel="Inativar"
                >
                    <Ban aria-hidden="true" />
                </ConfirmButton>
            )}
            {toggle && !toggle.isActive && toggle.reactivateUrl && (
                <ConfirmButton
                    variant="ghost"
                    size="icon"
                    aria-label={`Reativar ${toggle.name}`}
                    route={{
                        url: toggle.reactivateUrl,
                        method: toggle.method ?? 'patch',
                    }}
                    title={`Reativar ${toggle.name}?`}
                    description="Volta a ficar disponível nas operações."
                    confirmLabel="Reativar"
                >
                    <RotateCcw aria-hidden="true" />
                </ConfirmButton>
            )}
        </div>
    );
}

/** Resumo "1–15 de 40" e navegação entre páginas, abaixo das tabelas. */
export function TablePagination({
    page,
}: {
    page: Pick<Paginated<unknown>, 'links'> &
        Partial<Pick<Paginated<unknown>, 'total' | 'from' | 'to'>>;
}) {
    if (page.total === 0) {
        return null;
    }

    const summary =
        page.from && page.to && page.total !== undefined
            ? `Exibindo ${page.from}–${page.to} de ${page.total}`
            : page.total !== undefined
              ? `${page.total} registro(s)`
              : null;

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
            <p>{summary}</p>
            <Pagination links={page.links} />
        </div>
    );
}
