import { Head, Link, useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import {
    DataTable,
    RowActions,
    TablePagination,
    Td,
} from '@/components/data-table';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import type { Paginated } from '@/types';

export type CatalogRecord = {
    id: number;
    name: string;
    is_active: boolean;
    products_count: number;
};

export type CatalogFormProps<T> = { record: T | null; onSaved: () => void };

function CatalogDialog({
    title,
    trigger,
    variant,
    children,
}: {
    title: string;
    trigger: string;
    variant: 'default' | 'icon';
    children: (close: () => void) => ReactNode;
}) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <Dialog open={isOpen} onOpenChange={setIsOpen}>
            <DialogTrigger asChild>
                {variant === 'icon' ? (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={trigger}
                        title={trigger}
                    >
                        <Pencil aria-hidden="true" />
                    </Button>
                ) : (
                    <Button type="button">{trigger}</Button>
                )}
            </DialogTrigger>
            <DialogContent aria-describedby={undefined}>
                <DialogTitle>{title}</DialogTitle>
                {children(() => setIsOpen(false))}
            </DialogContent>
        </Dialog>
    );
}

/** Estrutura comum de categorias, marcas e unidades: pesquisa, tabela paginada e cadastro/edição em diálogo. */
export default function CatalogPage<T extends CatalogRecord>({
    title,
    description,
    createLabel,
    permission,
    indexUrl,
    records,
    search,
    detail,
    renderForm,
}: {
    title: string;
    description: string;
    createLabel: string;
    permission: string;
    indexUrl: string;
    records: Paginated<T>;
    search: string;
    detail?: (record: T) => string | null;
    renderForm: (props: CatalogFormProps<T>) => ReactNode;
}) {
    const { can } = useTenant();
    const canManage = can(permission);
    const form = useForm({ search });

    return (
        <>
            <Head title={title} />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        variant="small"
                        title={title}
                        description={description}
                    />
                    {canManage && (
                        <CatalogDialog
                            title={createLabel}
                            trigger={createLabel}
                            variant="default"
                        >
                            {(close) =>
                                renderForm({ record: null, onSaved: close })
                            }
                        </CatalogDialog>
                    )}
                </div>
                <form
                    className="flex max-w-xl gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.get(indexUrl, { preserveState: true });
                    }}
                >
                    <Input
                        type="search"
                        aria-label="Pesquisar"
                        placeholder="Pesquisar"
                        value={form.data.search}
                        onChange={(event) =>
                            form.setData('search', event.target.value)
                        }
                    />
                    <Button variant="outline" disabled={form.processing}>
                        Pesquisar
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={indexUrl} preserveState={false}>
                            Limpar
                        </Link>
                    </Button>
                </form>
                <DataTable
                    isEmpty={records.data.length === 0}
                    columns={[
                        { label: 'Nome' },
                        ...(detail ? [{ label: 'Detalhes' }] : []),
                        { label: 'Produtos', className: 'text-right' },
                        { label: 'Situação' },
                        {
                            label: 'Ações',
                            srOnly: true,
                            className: 'text-right',
                        },
                    ]}
                >
                    {records.data.map((record) => (
                        <tr
                            key={record.id}
                            className="transition-colors hover:bg-muted/40"
                        >
                            <Td className="font-medium">{record.name}</Td>
                            {detail && (
                                <Td className="text-muted-foreground">
                                    {detail(record) ?? '—'}
                                </Td>
                            )}
                            <Td className="text-right tabular-nums">
                                {record.products_count}
                            </Td>
                            <Td>
                                <Badge
                                    variant={
                                        record.is_active
                                            ? 'secondary'
                                            : 'outline'
                                    }
                                >
                                    {record.is_active ? 'Ativo' : 'Inativo'}
                                </Badge>
                            </Td>
                            <Td>
                                <RowActions>
                                    {canManage && (
                                        <CatalogDialog
                                            title={`Editar ${record.name}`}
                                            trigger={`Editar ${record.name}`}
                                            variant="icon"
                                        >
                                            {(close) =>
                                                renderForm({
                                                    record,
                                                    onSaved: close,
                                                })
                                            }
                                        </CatalogDialog>
                                    )}
                                </RowActions>
                            </Td>
                        </tr>
                    ))}
                </DataTable>
                <TablePagination page={records} />
            </div>
        </>
    );
}
