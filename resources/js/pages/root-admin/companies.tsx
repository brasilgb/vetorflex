import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown, MoreHorizontal } from 'lucide-react';
import { useState } from 'react';
import { DataTable, Td, TablePagination } from '@/components/data-table';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import NativeSelect from '@/components/native-select';
import {
    type Company,
    type PlatformModule,
    NewCompanyDialog,
} from '@/components/root-admin/company-dialogs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney } from '@/lib/decimal';
import { home } from '@/routes/root-admin';
import { index, show } from '@/routes/root-admin/companies';
import { index as users } from '@/routes/root-admin/users';
import type { Paginated } from '@/types';

type Filters = {
    search: string | null;
    commercial: string | null;
    module: number | null;
    sort: string;
    direction: 'asc' | 'desc';
};

type CompanyRow = Company & {
    slug: string;
    timezone: string;
    origin: string;
    users_count: number;
    monthly_total: string | null;
    contracted_at: string | null;
    subscription: {
        status: string;
        label: string;
        trial_started_at: string | null;
        trial_ends_at: string | null;
    };
};

const CATEGORY_LINKS = [
    ['details', 'Dados cadastrais'],
    ['modules', 'Módulos'],
    ['users', 'Usuários e permissões'],
    ['subscription', 'Plano e assinatura'],
    ['payments', 'Pagamentos'],
    ['fiscal', 'Fiscal'],
    ['history', 'Histórico'],
] as const;

const COMMERCIAL_OPTIONS = [
    { value: '', label: 'Todas as situações' },
    { value: 'trial', label: 'Em teste' },
    { value: 'active', label: 'Contratadas' },
    { value: 'expired', label: 'Teste encerrado' },
    { value: 'suspended', label: 'Suspensas' },
];

function SortableHeader({
    label,
    sortKey,
    filters,
    onSort,
}: {
    label: string;
    sortKey: string;
    filters: Filters;
    onSort: (sort: string, direction: 'asc' | 'desc') => void;
}) {
    const active = filters.sort === sortKey;
    const Icon = active
        ? filters.direction === 'asc'
            ? ArrowUp
            : ArrowDown
        : ArrowUpDown;

    return (
        <button
            type="button"
            className="inline-flex items-center gap-1 uppercase hover:text-foreground"
            onClick={() =>
                onSort(
                    sortKey,
                    active && filters.direction === 'asc' ? 'desc' : 'asc',
                )
            }
        >
            {label}
            <Icon className="size-3.5" aria-hidden="true" />
        </button>
    );
}

function sortState(
    filters: Filters,
    key: string,
): 'ascending' | 'descending' | 'none' {
    if (filters.sort !== key) {
        return 'none';
    }

    return filters.direction === 'asc' ? 'ascending' : 'descending';
}

export default function Companies({
    companies,
    modules,
    counts,
    filters,
    trialDays,
}: {
    companies: Paginated<CompanyRow>;
    modules: PlatformModule[];
    counts: Record<'trial' | 'active' | 'expired' | 'suspended', number>;
    filters: Filters;
    trialDays: number;
}) {
    const { formatDateTime } = useTenant();
    const [search, setSearch] = useState(filters.search ?? '');
    const [commercial, setCommercial] = useState(filters.commercial ?? '');
    const [module, setModule] = useState(
        filters.module ? String(filters.module) : '',
    );
    const hasFilters = Boolean(
        filters.search || filters.commercial || filters.module,
    );

    const visit = (next: Partial<Filters>) => {
        const merged = { ...filters, ...next };
        router.get(
            index.url(),
            Object.fromEntries(
                Object.entries(merged).filter(
                    ([, value]) =>
                        value !== null && value !== '' && value !== undefined,
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const categoryLabel = (key: string) =>
        CATEGORY_LINKS.find(([value]) => value === key)?.[1] ?? key;

    return (
        <>
            <Head title="Empresas" />
            <section className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        variant="small"
                        title="Empresas"
                        description="Cadastro, situação comercial e aplicações por empresa. Abra a empresa para administrar cada categoria."
                    />
                    <NewCompanyDialog modules={modules} trialDays={trialDays} />
                </div>

                <dl className="grid gap-3 sm:grid-cols-4">
                    {(
                        [
                            ['Em teste', counts.trial],
                            ['Contratadas', counts.active],
                            ['Teste encerrado', counts.expired],
                            ['Suspensas', counts.suspended],
                        ] as const
                    ).map(([label, value]) => (
                        <div key={label} className="rounded-lg border p-3">
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="text-xl font-semibold">{value}</dd>
                        </div>
                    ))}
                </dl>

                <form
                    role="search"
                    aria-label="Buscar e filtrar empresas"
                    className="grid gap-3 md:grid-cols-[minmax(0,1fr)_14rem_14rem_auto] md:items-end"
                    onSubmit={(event) => {
                        event.preventDefault();
                        visit({
                            search: search.trim() || null,
                            commercial: commercial || null,
                            module: module ? Number(module) : null,
                        });
                    }}
                >
                    <FormField
                        id="companies-search"
                        label="Buscar por nome ou identificador"
                    >
                        <Input
                            id="companies-search"
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </FormField>
                    <FormField
                        id="companies-commercial"
                        label="Situação comercial"
                    >
                        <NativeSelect
                            id="companies-commercial"
                            value={commercial}
                            onChange={(event) =>
                                setCommercial(event.target.value)
                            }
                        >
                            {COMMERCIAL_OPTIONS.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <FormField id="companies-module" label="Aplicação ativa">
                        <NativeSelect
                            id="companies-module"
                            value={module}
                            onChange={(event) => setModule(event.target.value)}
                        >
                            <option value="">Qualquer aplicação</option>
                            {modules.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <div className="flex gap-2">
                        <Button type="submit" variant="outline">
                            Filtrar
                        </Button>
                        {hasFilters && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setSearch('');
                                    setCommercial('');
                                    setModule('');
                                    visit({
                                        search: null,
                                        commercial: null,
                                        module: null,
                                    });
                                }}
                            >
                                Limpar
                            </Button>
                        )}
                    </div>
                </form>

                <DataTable
                    columns={[
                        {
                            label: (
                                <SortableHeader
                                    label="Empresa"
                                    sortKey="name"
                                    filters={filters}
                                    onSort={(sort, direction) =>
                                        visit({ sort, direction })
                                    }
                                />
                            ),
                            ariaSort: sortState(filters, 'name'),
                        },
                        {
                            label: (
                                <SortableHeader
                                    label="Situação"
                                    sortKey="status"
                                    filters={filters}
                                    onSort={(sort, direction) =>
                                        visit({ sort, direction })
                                    }
                                />
                            ),
                            ariaSort: sortState(filters, 'status'),
                        },
                        {
                            label: (
                                <SortableHeader
                                    label="Comercial"
                                    sortKey="commercial"
                                    filters={filters}
                                    onSort={(sort, direction) =>
                                        visit({ sort, direction })
                                    }
                                />
                            ),
                            ariaSort: sortState(filters, 'commercial'),
                        },
                        {
                            label: (
                                <SortableHeader
                                    label="Teste até"
                                    sortKey="trial_ends_at"
                                    filters={filters}
                                    onSort={(sort, direction) =>
                                        visit({ sort, direction })
                                    }
                                />
                            ),
                            ariaSort: sortState(filters, 'trial_ends_at'),
                        },
                        {
                            label: (
                                <SortableHeader
                                    label="Usuários"
                                    sortKey="users"
                                    filters={filters}
                                    onSort={(sort, direction) =>
                                        visit({ sort, direction })
                                    }
                                />
                            ),
                            ariaSort: sortState(filters, 'users'),
                        },
                        {
                            label: 'Ações',
                            srOnly: true,
                            className: 'text-right',
                        },
                    ]}
                    isEmpty={companies.data.length === 0}
                    empty={
                        hasFilters
                            ? 'Nenhuma empresa encontrada com estes filtros.'
                            : 'Nenhuma empresa cadastrada.'
                    }
                >
                    {companies.data.map((company) => (
                        <tr key={company.id}>
                            <Td className="align-top">
                                <Link
                                    className="font-medium underline-offset-4 hover:underline"
                                    href={show.url(company.id)}
                                >
                                    {company.name}
                                </Link>
                                <p className="text-xs text-muted-foreground">
                                    {company.slug} · {company.timezone}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Origem:{' '}
                                    {company.origin === 'public'
                                        ? 'cadastro público'
                                        : company.origin === 'demo'
                                          ? 'demonstração'
                                          : 'RootAdmin'}
                                    {` · ${company.active_modules.length} aplicação(ões)`}
                                </p>
                            </Td>
                            <Td className="align-top">
                                <Badge
                                    variant={
                                        company.status === 'active'
                                            ? 'secondary'
                                            : 'destructive'
                                    }
                                >
                                    {company.status === 'active'
                                        ? 'Ativa'
                                        : 'Suspensa'}
                                </Badge>
                            </Td>
                            <Td className="align-top">
                                <Badge
                                    variant={
                                        company.subscription.status === 'active'
                                            ? 'default'
                                            : company.subscription.status ===
                                                'trial'
                                              ? 'outline'
                                              : 'destructive'
                                    }
                                >
                                    {company.subscription.label}
                                </Badge>
                                {company.contracted_at && (
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Contratada em{' '}
                                        {formatDateTime(company.contracted_at)}
                                    </p>
                                )}
                                {company.monthly_total && (
                                    <p className="text-xs text-muted-foreground">
                                        Referência{' '}
                                        {formatMoney(company.monthly_total)}/mês
                                    </p>
                                )}
                            </Td>
                            <Td className="align-top text-muted-foreground">
                                {company.subscription.trial_ends_at
                                    ? formatDateTime(
                                          company.subscription.trial_ends_at,
                                      )
                                    : '—'}
                            </Td>
                            <Td className="align-top">
                                <Link
                                    className="underline underline-offset-4"
                                    href={users({
                                        query: { company: company.id },
                                    })}
                                >
                                    {company.users_count}
                                </Link>
                            </Td>
                            <Td className="text-right align-top">
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Ações de ${company.name}`}
                                        >
                                            <MoreHorizontal aria-hidden="true" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        {CATEGORY_LINKS.map(([key]) => (
                                            <DropdownMenuItem key={key} asChild>
                                                <Link
                                                    href={`${show.url(company.id)}?tab=${key}`}
                                                >
                                                    {categoryLabel(key)}
                                                </Link>
                                            </DropdownMenuItem>
                                        ))}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </Td>
                        </tr>
                    ))}
                </DataTable>
                <TablePagination page={companies} />
            </section>
        </>
    );
}

Companies.layout = {
    breadcrumbs: [
        { title: 'RootAdmin', href: home() },
        { title: 'Empresas', href: index() },
    ],
};
