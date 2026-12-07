import { Head, router } from '@inertiajs/react';
import { DataTable, Td } from '@/components/data-table';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { home } from '@/routes/root-admin';
import { index } from '@/routes/root-admin/payments';
import { update } from '@/routes/root-admin/payments/providers';

type Provider = {
    id: number;
    identifier: string;
    name: string;
    is_available: boolean;
    capabilities: Record<string, boolean>;
    accounts: number;
};

const CAPABILITY_LABELS: Record<string, string> = {
    pix: 'Pix',
    boleto: 'Boleto',
    credit_card: 'Cartão',
    payment_link: 'Link',
    query: 'Consulta',
    cancel: 'Cancelamento',
    refund: 'Devolução',
    webhooks: 'Webhooks',
};

export default function RootAdminPayments({
    providers,
    indicators,
    failing,
    events,
}: {
    providers: Provider[];
    indicators: {
        companies: number;
        active_accounts: number;
        failing_accounts: number;
        charges_last_30_days: number;
        failed_events: number;
    };
    failing: {
        id: number;
        company: string | null;
        provider: string;
        environment: string;
        status_label: string;
        last_error: string | null;
        updated_at: string | null;
    }[];
    events: {
        id: number;
        company: string | null;
        provider: string;
        status: string;
        status_label: string;
        attempts: number;
        error: string | null;
        created_at: string | null;
    }[];
}) {
    const { formatDateTime } = useTenant();

    return (
        <>
            <Head title="Pagamentos na plataforma" />
            <div className="space-y-6 p-4 md:p-6">
                <Heading
                    variant="small"
                    title="Pagamentos"
                    description="Provedores disponíveis e situação técnica das integrações. Valores e dados financeiros das empresas não são exibidos aqui."
                />

                <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    {[
                        ['Empresas com Pagamentos', indicators.companies],
                        ['Contas conectadas', indicators.active_accounts],
                        ['Contas com falha', indicators.failing_accounts],
                        [
                            'Cobranças (30 dias)',
                            indicators.charges_last_30_days,
                        ],
                        ['Eventos com falha', indicators.failed_events],
                    ].map(([label, value]) => (
                        <div key={label} className="rounded-lg border p-3">
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="text-2xl font-semibold">{value}</dd>
                        </div>
                    ))}
                </dl>

                <section aria-label="Provedores" className="space-y-3">
                    <h3 className="font-medium">Provedores</h3>
                    <DataTable
                        columns={[
                            { label: 'Provedor' },
                            { label: 'Situação' },
                            { label: 'Recursos' },
                            { label: 'Contas' },
                            {
                                label: 'Ação',
                                srOnly: true,
                                className: 'text-right',
                            },
                        ]}
                        isEmpty={providers.length === 0}
                        empty="Nenhum provedor disponível na plataforma."
                    >
                        {providers.map((provider) => (
                            <tr key={provider.id}>
                                <Td className="font-medium">{provider.name}</Td>
                                <Td>
                                    <Badge
                                        variant={
                                            provider.is_available
                                                ? 'default'
                                                : 'outline'
                                        }
                                    >
                                        {provider.is_available
                                            ? 'Disponível'
                                            : 'Indisponível'}
                                    </Badge>
                                </Td>
                                <Td>
                                    <span className="flex flex-wrap gap-1">
                                        {Object.entries(provider.capabilities)
                                            .filter(([, enabled]) => enabled)
                                            .map(([key]) => (
                                                <Badge
                                                    key={key}
                                                    variant="secondary"
                                                >
                                                    {CAPABILITY_LABELS[key] ??
                                                        key}
                                                </Badge>
                                            ))}
                                    </span>
                                </Td>
                                <Td className="text-muted-foreground">
                                    {provider.accounts}
                                </Td>
                                <Td className="text-right">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            router.patch(
                                                update.url(provider.id),
                                                {
                                                    is_available:
                                                        !provider.is_available,
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {provider.is_available
                                            ? 'Tornar indisponível'
                                            : 'Disponibilizar'}
                                    </Button>
                                </Td>
                            </tr>
                        ))}
                    </DataTable>
                </section>

                <section
                    aria-label="Integrações com falha"
                    className="space-y-3"
                >
                    <h3 className="font-medium">Integrações com falha</h3>
                    <DataTable
                        columns={[
                            { label: 'Empresa' },
                            { label: 'Provedor' },
                            { label: 'Ambiente' },
                            { label: 'Situação' },
                            { label: 'Último erro' },
                            { label: 'Atualizada em' },
                        ]}
                        isEmpty={failing.length === 0}
                        empty="Nenhuma integração com falha."
                    >
                        {failing.map((account) => (
                            <tr key={account.id}>
                                <Td className="font-medium">
                                    {account.company ?? '—'}
                                </Td>
                                <Td>{account.provider}</Td>
                                <Td>
                                    {account.environment === 'production'
                                        ? 'Produção'
                                        : 'Homologação'}
                                </Td>
                                <Td>
                                    <Badge variant="destructive">
                                        {account.status_label}
                                    </Badge>
                                </Td>
                                <Td className="max-w-xs text-xs text-muted-foreground">
                                    {account.last_error ?? '—'}
                                </Td>
                                <Td className="whitespace-nowrap text-muted-foreground">
                                    {account.updated_at
                                        ? formatDateTime(account.updated_at)
                                        : '—'}
                                </Td>
                            </tr>
                        ))}
                    </DataTable>
                </section>

                <section aria-label="Eventos técnicos" className="space-y-3">
                    <h3 className="font-medium">Últimos eventos de webhook</h3>
                    <DataTable
                        columns={[
                            { label: 'Recebido em' },
                            { label: 'Empresa' },
                            { label: 'Provedor' },
                            { label: 'Situação' },
                            { label: 'Erro' },
                        ]}
                        isEmpty={events.length === 0}
                        empty="Nenhum evento recebido."
                    >
                        {events.map((event) => (
                            <tr key={event.id}>
                                <Td className="whitespace-nowrap text-muted-foreground">
                                    {event.created_at
                                        ? formatDateTime(event.created_at)
                                        : '—'}
                                </Td>
                                <Td>{event.company ?? '—'}</Td>
                                <Td>{event.provider}</Td>
                                <Td>
                                    <Badge
                                        variant={
                                            event.status === 'failed'
                                                ? 'destructive'
                                                : 'outline'
                                        }
                                    >
                                        {event.status_label}
                                    </Badge>{' '}
                                    <span className="text-xs text-muted-foreground">
                                        ({event.attempts})
                                    </span>
                                </Td>
                                <Td className="max-w-xs text-xs">
                                    {event.error ?? '—'}
                                </Td>
                            </tr>
                        ))}
                    </DataTable>
                </section>
            </div>
        </>
    );
}

RootAdminPayments.layout = {
    breadcrumbs: [
        { title: 'RootAdmin', href: home() },
        { title: 'Pagamentos', href: index() },
    ],
};
