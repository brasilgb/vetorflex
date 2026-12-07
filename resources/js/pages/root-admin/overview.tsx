import { Head, Link } from '@inertiajs/react';
import { DataTable, Td } from '@/components/data-table';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney } from '@/lib/decimal';
import { home } from '@/routes/root-admin';
import { index as audit } from '@/routes/root-admin/audit';
import { index as companies } from '@/routes/root-admin/companies';
import { index as modules } from '@/routes/root-admin/modules';
import { index as users } from '@/routes/root-admin/users';
import type { PlatformAuditEntry } from '@/types';

export default function PlatformOverview({
    companies: byStatus,
    users: userCounts,
    modules: moduleRows,
    commercial,
    recent,
}: {
    commercial: {
        trialing: number;
        contracted: number;
        expired: number;
        suspended: number;
        new_last_30_days: number;
        conversion_rate: number | null;
        mrr: string | null;
        mrr_modules_without_price: number;
        modules_per_company: { modules: number; companies: number }[];
    };
    companies: Record<string, number>;
    users: {
        total: number;
        root_admins: number;
        without_company: number;
        verified: number;
    };
    modules: {
        id: number;
        name: string;
        development_status: string;
        commercially_available: boolean;
        active_companies: number;
    }[];
    recent: PlatformAuditEntry[];
}) {
    const { formatDateTime } = useTenant();
    const totalCompanies = Object.values(byStatus).reduce(
        (sum, count) => sum + count,
        0,
    );
    const tiles = [
        {
            label: 'Empresas',
            value: totalCompanies,
            hint: `${byStatus.active ?? 0} ativas · ${byStatus.suspended ?? 0} suspensas`,
            href: companies(),
        },
        {
            label: 'Usuários',
            value: userCounts.total,
            hint: `${userCounts.verified} com e-mail verificado`,
            href: users(),
        },
        {
            label: 'Usuários sem empresa',
            value: userCounts.without_company,
            hint: 'Cadastrados sem vínculo empresarial',
            href: users(),
        },
        {
            label: 'Administradores',
            value: userCounts.root_admins,
            hint: 'RootAdmins ativos',
            href: users(),
        },
    ];

    return (
        <>
            <Head title="Administração da plataforma" />
            <div className="space-y-6 p-4 md:p-6">
                <Heading
                    variant="small"
                    title="Visão geral da plataforma"
                    description="Dados reais do banco. A situação comercial é da plataforma e não se mistura aos números operacionais das empresas assinantes."
                />
                <section
                    aria-labelledby="titulo-assinaturas"
                    className="space-y-3"
                >
                    <h3 id="titulo-assinaturas" className="font-medium">
                        Assinaturas da plataforma
                    </h3>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {[
                            {
                                label: 'Em período de teste',
                                value: String(commercial.trialing),
                                hint: `${commercial.new_last_30_days} empresa(s) nova(s) nos últimos 30 dias`,
                            },
                            {
                                label: 'Assinaturas contratadas',
                                value: String(commercial.contracted),
                                hint: 'Contratação registrada pelo RootAdmin',
                            },
                            {
                                label: 'Conversão de testes',
                                value:
                                    commercial.conversion_rate === null
                                        ? '—'
                                        : `${commercial.conversion_rate.toLocaleString('pt-BR')}%`,
                                hint:
                                    commercial.conversion_rate === null
                                        ? 'Nenhum teste concluído ainda'
                                        : 'Testes contratados sobre os testes concluídos',
                            },
                            {
                                label: 'Receita recorrente estimada',
                                value:
                                    commercial.mrr === null
                                        ? '—'
                                        : formatMoney(commercial.mrr),
                                hint:
                                    commercial.mrr === null
                                        ? 'Configure os preços mensais no catálogo para estimar'
                                        : commercial.mrr_modules_without_price >
                                            0
                                          ? `Por mês, pelos preços do catálogo. ${commercial.mrr_modules_without_price} contratação(ões) sem preço ficaram fora.`
                                          : 'Por mês, pelos preços do catálogo',
                            },
                            {
                                label: 'Testes encerrados sem contratação',
                                value: String(commercial.expired),
                                hint: 'Não há registro de cancelamento de contrato na plataforma',
                            },
                            {
                                label: 'Empresas suspensas',
                                value: String(commercial.suspended),
                                hint: 'Acesso bloqueado pelo RootAdmin',
                            },
                        ].map((tile) => (
                            <div
                                key={tile.label}
                                className="rounded-lg border p-4"
                            >
                                <p className="text-sm text-muted-foreground">
                                    {tile.label}
                                </p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums">
                                    {tile.value}
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {tile.hint}
                                </p>
                            </div>
                        ))}
                    </div>
                </section>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {tiles.map((tile) => (
                        <Link
                            key={tile.label}
                            href={tile.href}
                            className="rounded-lg border p-4 hover:bg-muted/40"
                        >
                            <p className="text-sm text-muted-foreground">
                                {tile.label}
                            </p>
                            <p className="mt-1 text-2xl font-semibold">
                                {tile.value}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {tile.hint}
                            </p>
                        </Link>
                    ))}
                </div>
                <div className="grid gap-4 lg:grid-cols-2">
                    <section
                        className="space-y-3 rounded-lg border p-4"
                        aria-label="Módulos"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <h3 className="font-medium">
                                Módulos mais utilizados
                            </h3>
                            <Link
                                className="text-sm underline"
                                href={modules()}
                            >
                                Catálogo
                            </Link>
                        </div>
                        <DataTable
                            columns={[
                                { label: 'Aplicação' },
                                { label: 'Situação' },
                                {
                                    label: 'Empresas ativas',
                                    className: 'text-right',
                                },
                            ]}
                            isEmpty={moduleRows.length === 0}
                            empty="Nenhuma aplicação no catálogo."
                        >
                            {[...moduleRows]
                                .sort(
                                    (x, y) =>
                                        y.active_companies - x.active_companies,
                                )
                                .map((module) => (
                                    <tr key={module.id}>
                                        <Td className="font-medium">
                                            {module.name}
                                            {module.commercially_available && (
                                                <Badge className="ml-2">
                                                    À venda
                                                </Badge>
                                            )}
                                        </Td>
                                        <Td>
                                            <Badge
                                                variant={
                                                    module.development_status ===
                                                    'implemented'
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                            >
                                                {module.development_status ===
                                                'implemented'
                                                    ? 'Implementado'
                                                    : 'Em desenvolvimento'}
                                            </Badge>
                                        </Td>
                                        <Td className="text-right tabular-nums">
                                            {module.active_companies}
                                        </Td>
                                    </tr>
                                ))}
                        </DataTable>
                        {commercial.modules_per_company.length > 0 && (
                            <div className="space-y-1 border-t pt-3 text-sm">
                                <h4 className="font-medium">
                                    Módulos ativos por empresa
                                </h4>
                                <ul className="space-y-1 text-muted-foreground">
                                    {commercial.modules_per_company.map(
                                        (row) => (
                                            <li key={row.modules}>
                                                {row.companies} empresa(s) com{' '}
                                                {row.modules} módulo(s)
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </div>
                        )}
                    </section>
                    <section
                        className="space-y-3 rounded-lg border p-4"
                        aria-label="Atividade recente"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <h3 className="font-medium">Atividade recente</h3>
                            <Link className="text-sm underline" href={audit()}>
                                Auditoria completa
                            </Link>
                        </div>
                        <DataTable
                            columns={[
                                { label: 'Quando' },
                                { label: 'Evento' },
                                { label: 'Usuário' },
                                { label: 'Empresa' },
                            ]}
                            isEmpty={recent.length === 0}
                            empty="Nenhum registro de auditoria."
                        >
                            {recent.map((entry) => (
                                <tr key={entry.id}>
                                    <Td className="whitespace-nowrap text-muted-foreground">
                                        {formatDateTime(entry.occurred_at)}
                                    </Td>
                                    <Td className="font-mono text-xs">
                                        {entry.event}
                                    </Td>
                                    <Td>{entry.user ?? 'Sistema'}</Td>
                                    <Td className="text-muted-foreground">
                                        {entry.company ?? '—'}
                                    </Td>
                                </tr>
                            ))}
                        </DataTable>
                    </section>
                </div>
            </div>
        </>
    );
}

PlatformOverview.layout = {
    breadcrumbs: [{ title: 'RootAdmin', href: home() }],
};
