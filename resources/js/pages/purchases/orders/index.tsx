import { TablePagination } from '@/components/data-table';
import { Head, Link, useForm } from '@inertiajs/react';
import Heading from '@/components/heading';
import NativeSelect from '@/components/native-select';
import StatusBadge from '@/components/purchases/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate } from '@/lib/date';
import { formatMoney } from '@/lib/decimal';
import { dashboard } from '@/routes/purchases';
import {
    create,
    edit,
    exportMethod,
    index,
    show,
} from '@/routes/purchases/orders';
import { create as quick } from '@/routes/purchases/quick';
import type {
    NamedRecord,
    Option,
    Paginated,
    PurchaseOrderSummary,
} from '@/types';

type Filters = Partial<
    Record<
        | 'search'
        | 'supplier'
        | 'status'
        | 'situation'
        | 'product'
        | 'from'
        | 'until',
        string | null
    >
>;

export default function Orders({
    orders,
    filters,
    statuses,
    selectedSupplier,
    selectedProduct,
}: {
    orders: Paginated<PurchaseOrderSummary>;
    filters: Filters;
    statuses: Option[];
    selectedSupplier: NamedRecord | null;
    selectedProduct: NamedRecord | null;
}) {
    const { can } = useTenant();
    const form = useForm({
        search: filters.search ?? '',
        status: filters.status ?? '',
        situation: filters.situation ?? '',
        from: filters.from ?? '',
        until: filters.until ?? '',
        supplier: filters.supplier ?? '',
        product: filters.product ?? '',
    });
    const { data, setData } = form;
    const canViewCost = can('purchases.view_cost');
    const query = Object.fromEntries(
        Object.entries(data).filter(([, value]) => value !== ''),
    );

    return (
        <>
            <Head title="Pedidos de compra" />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        variant="small"
                        title="Pedidos de compra"
                        description="Pedidos, recebimentos pendentes e atrasos."
                    />
                    <div className="flex flex-wrap gap-2">
                        {can('purchases.export') && (
                            <Button variant="outline" asChild>
                                <a href={exportMethod.url({ query })}>
                                    Exportar CSV
                                </a>
                            </Button>
                        )}
                        {can('purchases.create') &&
                            can('purchases.confirm') &&
                            can('purchases.receive') &&
                            can('purchases.manage_cost') && (
                                <Button variant="outline" asChild>
                                    <Link href={quick()}>Compra rápida</Link>
                                </Button>
                            )}
                        {can('purchases.create') && (
                            <Button asChild>
                                <Link href={create()}>Novo pedido</Link>
                            </Button>
                        )}
                    </div>
                </div>
                <form
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.get(index.url(), {
                            preserveState: true,
                            preserveScroll: true,
                        });
                    }}
                >
                    <Input
                        className="sm:col-span-2"
                        type="search"
                        aria-label="Pesquisar"
                        placeholder="Número, fornecedor ou referência"
                        value={data.search}
                        onChange={(event) =>
                            setData('search', event.target.value)
                        }
                    />
                    <NativeSelect
                        aria-label="Situação"
                        value={data.status}
                        onChange={(event) =>
                            setData('status', event.target.value)
                        }
                    >
                        <option value="">Todas as situações</option>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        aria-label="Pendências"
                        value={data.situation}
                        onChange={(event) =>
                            setData('situation', event.target.value)
                        }
                    >
                        <option value="">Sem filtro de pendência</option>
                        <option value="pending">Aguardando recebimento</option>
                        <option value="late">Atrasados</option>
                    </NativeSelect>
                    <Input
                        type="date"
                        aria-label="Pedidos a partir de"
                        value={data.from}
                        onChange={(event) =>
                            setData('from', event.target.value)
                        }
                    />
                    <Input
                        type="date"
                        aria-label="Pedidos até"
                        value={data.until}
                        onChange={(event) =>
                            setData('until', event.target.value)
                        }
                    />
                    {(selectedSupplier || selectedProduct) && (
                        <p className="text-sm text-muted-foreground sm:col-span-2 lg:col-span-6">
                            {selectedSupplier &&
                                `Fornecedor: ${selectedSupplier.name}. `}
                            {selectedProduct &&
                                `Item: ${selectedProduct.name}.`}
                        </p>
                    )}
                    <div className="flex gap-2">
                        <Button variant="outline" disabled={form.processing}>
                            Filtrar
                        </Button>
                        <Button variant="ghost" asChild>
                            <Link href={index()} preserveState={false}>
                                Limpar
                            </Link>
                        </Button>
                    </div>
                </form>
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="p-3">Pedido</th>
                                <th className="p-3">Fornecedor</th>
                                <th className="p-3">Data</th>
                                <th className="p-3">Previsão</th>
                                <th className="p-3">Situação</th>
                                {canViewCost && (
                                    <th className="p-3 text-right">Total</th>
                                )}
                                <th scope="col" className="p-3 text-right">
                                    Ações
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {orders.data.length === 0 && (
                                <tr>
                                    <td
                                        className="p-6 text-center text-muted-foreground"
                                        colSpan={canViewCost ? 7 : 6}
                                    >
                                        Nenhum pedido encontrado.
                                    </td>
                                </tr>
                            )}
                            {orders.data.map((order) => (
                                <tr key={order.id} className="border-t">
                                    <td className="p-3">
                                        <Link
                                            className="font-medium underline-offset-4 hover:underline"
                                            href={show(order.id)}
                                        >
                                            #{order.number}
                                        </Link>
                                        {order.is_quick && (
                                            <span className="block text-xs text-muted-foreground">
                                                Compra rápida
                                            </span>
                                        )}
                                    </td>
                                    <td className="p-3">{order.supplier}</td>
                                    <td className="p-3">
                                        {formatDate(order.order_date)}
                                    </td>
                                    <td className="p-3">
                                        {formatDate(order.expected_date)}
                                    </td>
                                    <td className="p-3">
                                        <StatusBadge
                                            status={order.status}
                                            isLate={order.is_late}
                                        />
                                    </td>
                                    {canViewCost && (
                                        <td className="p-3 text-right whitespace-nowrap">
                                            {formatMoney(order.total)}
                                        </td>
                                    )}
                                    <td className="p-3 text-right">
                                        {order.status.value === 'draft' &&
                                            can('purchases.update') && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    asChild
                                                >
                                                    <Link
                                                        href={edit(order.id)}
                                                        aria-label={`Editar #${order.number}`}
                                                    >
                                                        Editar
                                                    </Link>
                                                </Button>
                                            )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <TablePagination page={orders} />
            </div>
        </>
    );
}

Orders.layout = {
    breadcrumbs: [
        { title: 'Compras', href: dashboard() },
        { title: 'Pedidos de compra', href: index() },
    ],
};
