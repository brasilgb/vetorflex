import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Building2,
    Download,
    Plus,
    Search,
    Upload,
    UserRound,
    UsersRound,
} from 'lucide-react';
import { useState } from 'react';
import FormField from '@/components/form-field';
import NativeSelect from '@/components/native-select';
import PageHeader from '@/components/page-header';
import Pagination from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type { Paginated } from '@/types';

type CustomerRow = {
    id: number;
    name: string;
    trade_name: string | null;
    type: 'individual' | 'company';
    document: string | null;
    email: string | null;
    phone: string | null;
    is_active: boolean;
};

type Abilities = Record<
    | 'view'
    | 'create'
    | 'update'
    | 'deactivate'
    | 'reactivate'
    | 'import'
    | 'export'
    | 'view_sensitive'
    | 'manage_credit',
    boolean
>;

function CreateCustomerDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        type: 'individual',
        name: '',
        trade_name: '',
        document: '',
        email: '',
        mobile: '',
    });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogTitle>Novo cliente</DialogTitle>
                <DialogDescription>
                    Só o nome é obrigatório. Endereços e contatos podem ser
                    incluídos na ficha do cliente.
                </DialogDescription>
                <form
                    className="grid gap-4 sm:grid-cols-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/customers', {
                            onSuccess: () => onOpenChange(false),
                        });
                    }}
                >
                    <FormField
                        id="new-type"
                        label="Tipo"
                        error={form.errors.type}
                    >
                        <NativeSelect
                            id="new-type"
                            value={form.data.type}
                            onChange={(event) =>
                                form.setData('type', event.target.value)
                            }
                        >
                            <option value="individual">Pessoa física</option>
                            <option value="company">Pessoa jurídica</option>
                        </NativeSelect>
                    </FormField>
                    <FormField
                        id="new-document"
                        label={
                            form.data.type === 'company'
                                ? 'CNPJ (opcional)'
                                : 'CPF (opcional)'
                        }
                        error={form.errors.document}
                    >
                        <Input
                            id="new-document"
                            inputMode="numeric"
                            value={form.data.document}
                            onChange={(event) =>
                                form.setData('document', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        id="new-name"
                        label={
                            form.data.type === 'company'
                                ? 'Razão social'
                                : 'Nome completo'
                        }
                        error={form.errors.name}
                        className="sm:col-span-2"
                    >
                        <Input
                            id="new-name"
                            required
                            autoFocus
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                    </FormField>
                    {form.data.type === 'company' && (
                        <FormField
                            id="new-trade-name"
                            label="Nome fantasia"
                            error={form.errors.trade_name}
                            className="sm:col-span-2"
                        >
                            <Input
                                id="new-trade-name"
                                value={form.data.trade_name}
                                onChange={(event) =>
                                    form.setData(
                                        'trade_name',
                                        event.target.value,
                                    )
                                }
                            />
                        </FormField>
                    )}
                    <FormField
                        id="new-email"
                        label="E-mail"
                        error={form.errors.email}
                    >
                        <Input
                            id="new-email"
                            type="email"
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        id="new-mobile"
                        label="Celular"
                        error={form.errors.mobile}
                    >
                        <Input
                            id="new-mobile"
                            type="tel"
                            value={form.data.mobile}
                            onChange={(event) =>
                                form.setData('mobile', event.target.value)
                            }
                        />
                    </FormField>
                    <div className="flex justify-end gap-2 sm:col-span-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button disabled={form.processing}>
                            {form.processing ? 'Salvando…' : 'Cadastrar'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ImportDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm<{ file: File | null }>({ file: null });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogTitle>Importar clientes</DialogTitle>
                <DialogDescription>
                    Arquivo CSV com cabeçalho. Colunas aceitas: tipo, nome,
                    nome_fantasia, documento, email, telefone, celular. Linhas
                    com documento inválido ou repetido são ignoradas.
                </DialogDescription>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/customers/import', {
                            forceFormData: true,
                            onSuccess: () => onOpenChange(false),
                        });
                    }}
                >
                    <FormField
                        id="import-file"
                        label="Arquivo CSV"
                        error={form.errors.file}
                    >
                        <Input
                            id="import-file"
                            type="file"
                            accept=".csv,text/csv"
                            required
                            onChange={(event) =>
                                form.setData(
                                    'file',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </FormField>
                    <div className="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button disabled={form.processing}>
                            {form.processing ? 'Importando…' : 'Importar'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Customers({
    customers,
    filters,
    counts,
    can,
}: {
    customers: Paginated<CustomerRow>;
    filters: { search?: string; type?: string; active?: string };
    counts: { total: number; active: number };
    can: Abilities;
}) {
    const [creating, setCreating] = useState(false);
    const [importing, setImporting] = useState(false);
    const [search, setSearch] = useState(filters.search ?? '');
    const apply = (changes: Record<string, string | undefined>) =>
        router.get(
            '/customers',
            { ...filters, search, ...changes },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <>
            <Head title="Clientes" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    module="customers"
                    icon={UsersRound}
                    title="Clientes"
                    description={`${counts.active} ativo(s) de ${counts.total} cadastrado(s).`}
                    actions={
                        <>
                            {can.export && (
                                <Button variant="outline" asChild>
                                    <a href="/customers/export">
                                        <Download aria-hidden="true" />
                                        Exportar
                                    </a>
                                </Button>
                            )}
                            {can.import && (
                                <Button
                                    variant="outline"
                                    onClick={() => setImporting(true)}
                                >
                                    <Upload aria-hidden="true" />
                                    Importar
                                </Button>
                            )}
                            {can.create && (
                                <Button onClick={() => setCreating(true)}>
                                    <Plus aria-hidden="true" />
                                    Novo cliente
                                </Button>
                            )}
                        </>
                    }
                />

                <form
                    role="search"
                    className="grid gap-3 rounded-2xl border bg-card p-4 shadow-card sm:grid-cols-[1fr_12rem_10rem_auto]"
                    onSubmit={(event) => {
                        event.preventDefault();
                        apply({ search });
                    }}
                >
                    <label className="sr-only" htmlFor="customer-search">
                        Pesquisar clientes
                    </label>
                    <div className="relative">
                        <Search
                            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="customer-search"
                            className="pl-9"
                            placeholder={
                                can.view_sensitive
                                    ? 'Nome, documento ou e-mail'
                                    : 'Nome ou e-mail'
                            }
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </div>
                    <label className="sr-only" htmlFor="customer-type">
                        Tipo
                    </label>
                    <NativeSelect
                        id="customer-type"
                        value={filters.type ?? ''}
                        onChange={(event) =>
                            apply({ type: event.target.value || undefined })
                        }
                    >
                        <option value="">Todos os tipos</option>
                        <option value="individual">Pessoa física</option>
                        <option value="company">Pessoa jurídica</option>
                    </NativeSelect>
                    <label className="sr-only" htmlFor="customer-active">
                        Situação
                    </label>
                    <NativeSelect
                        id="customer-active"
                        value={filters.active ?? ''}
                        onChange={(event) =>
                            apply({ active: event.target.value || undefined })
                        }
                    >
                        <option value="">Todas</option>
                        <option value="1">Ativos</option>
                        <option value="0">Inativos</option>
                    </NativeSelect>
                    <Button type="submit" variant="secondary">
                        Pesquisar
                    </Button>
                </form>

                {customers.data.length === 0 ? (
                    <div className="space-y-3 rounded-2xl border border-dashed bg-card p-10 text-center">
                        <UsersRound
                            className="mx-auto size-10 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p className="font-semibold">
                            {counts.total === 0
                                ? 'Nenhum cliente cadastrado ainda'
                                : 'Nenhum cliente encontrado com esses filtros'}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {counts.total === 0
                                ? 'Cadastre o primeiro cliente ou importe uma planilha.'
                                : 'Ajuste a pesquisa ou limpe os filtros.'}
                        </p>
                        {counts.total === 0 && can.create && (
                            <Button onClick={() => setCreating(true)}>
                                <Plus aria-hidden="true" />
                                Cadastrar cliente
                            </Button>
                        )}
                    </div>
                ) : (
                    <div
                        data-module="customers"
                        className="module-tone overflow-hidden rounded-2xl border bg-card shadow-card"
                    >
                        <ul className="divide-y">
                            {customers.data.map((customer) => (
                                <li key={customer.id}>
                                    <Link
                                        href={`/customers/${customer.id}`}
                                        className="flex items-center gap-4 p-4 transition-colors hover:bg-muted/60"
                                    >
                                        <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-module-soft text-module">
                                            {customer.type === 'company' ? (
                                                <Building2
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                            ) : (
                                                <UserRound
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                            )}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-semibold">
                                                {customer.name}
                                            </span>
                                            <span className="block truncate text-sm text-muted-foreground">
                                                {[
                                                    customer.trade_name,
                                                    customer.document,
                                                    customer.email,
                                                    customer.phone,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ') ||
                                                    (customer.type === 'company'
                                                        ? 'Pessoa jurídica'
                                                        : 'Pessoa física')}
                                            </span>
                                        </span>
                                        {!customer.is_active && (
                                            <Badge variant="outline">
                                                Inativo
                                            </Badge>
                                        )}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                <Pagination links={customers.links} />
            </div>
            {can.create && (
                <CreateCustomerDialog
                    open={creating}
                    onOpenChange={setCreating}
                />
            )}
            {can.import && (
                <ImportDialog open={importing} onOpenChange={setImporting} />
            )}
        </>
    );
}

Customers.layout = {
    breadcrumbs: [{ title: 'Clientes', href: '/customers' }],
};
