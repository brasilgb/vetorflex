import { Head, useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useState } from 'react';
import CheckboxField from '@/components/checkbox-field';
import { DataTable, RowActions, Td } from '@/components/data-table';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { inventoryBreadcrumb } from '@/components/inventory/inventory-nav';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDecimal } from '@/lib/decimal';
import { index, store, update } from '@/routes/inventory/warehouses';
import type { StockWarehouse } from '@/types';

function WarehouseDialog({ warehouse }: { warehouse: StockWarehouse | null }) {
    const [isOpen, setIsOpen] = useState(false);
    const initial = {
        name: warehouse?.name ?? '',
        code: warehouse?.code ?? '',
        location: warehouse?.location ?? '',
        is_active: warehouse?.is_active ?? true,
    };
    const form = useForm(initial);

    return (
        <Dialog
            open={isOpen}
            onOpenChange={(state) => {
                setIsOpen(state);
                form.setData(initial);
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>
                {warehouse === null ? (
                    <Button>Novo depósito</Button>
                ) : (
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label={`Editar ${warehouse.name}`}
                        title={`Editar ${warehouse.name}`}
                    >
                        <Pencil aria-hidden="true" />
                    </Button>
                )}
            </DialogTrigger>
            <DialogContent>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const options = {
                            preserveScroll: true,
                            onSuccess: () => setIsOpen(false),
                        };

                        if (warehouse === null) {
                            form.post(store.url(), options);
                        } else {
                            form.put(update.url(warehouse.id), options);
                        }
                    }}
                >
                    <DialogTitle>
                        {warehouse === null
                            ? 'Novo depósito'
                            : `Editar ${warehouse.name}`}
                    </DialogTitle>
                    <DialogDescription>
                        Depósito, loja, prateleira ou outra localização com
                        saldo próprio.
                    </DialogDescription>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField
                            id="warehouse-name"
                            label="Nome"
                            error={form.errors.name}
                        >
                            <Input
                                id="warehouse-name"
                                required
                                maxLength={80}
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                            />
                        </FormField>
                        <FormField
                            id="warehouse-code"
                            label="Código"
                            error={form.errors.code}
                        >
                            <Input
                                id="warehouse-code"
                                required
                                maxLength={30}
                                value={form.data.code}
                                onChange={(event) =>
                                    form.setData(
                                        'code',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                            />
                        </FormField>
                        <FormField
                            id="warehouse-location"
                            label="Localização (opcional)"
                            error={form.errors.location}
                            className="sm:col-span-2"
                        >
                            <Input
                                id="warehouse-location"
                                maxLength={160}
                                value={form.data.location}
                                onChange={(event) =>
                                    form.setData('location', event.target.value)
                                }
                            />
                        </FormField>
                    </div>
                    {!warehouse?.is_default && (
                        <CheckboxField
                            id="warehouse-active"
                            label="Depósito ativo"
                            checked={form.data.is_active}
                            error={form.errors.is_active}
                            onChange={(checked) =>
                                form.setData('is_active', checked)
                            }
                        />
                    )}
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button disabled={form.processing}>Salvar</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function StockWarehouses({
    warehouses,
}: {
    warehouses: StockWarehouse[];
}) {
    const { can } = useTenant();
    const canManage = can('inventory.manage_warehouses');

    return (
        <>
            <Head title="Depósitos" />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        variant="small"
                        title="Depósitos"
                        description="O depósito principal recebe as operações sem depósito informado, inclusive de Compras, Vendas e PDV."
                    />
                    {canManage && <WarehouseDialog warehouse={null} />}
                </div>
                <DataTable
                    isEmpty={warehouses.length === 0}
                    columns={[
                        { label: 'Depósito' },
                        { label: 'Código' },
                        { label: 'Localização' },
                        { label: 'Mercadorias', className: 'text-right' },
                        { label: 'Quantidade', className: 'text-right' },
                        { label: 'Situação' },
                        {
                            label: 'Ações',
                            srOnly: true,
                            className: 'text-right',
                        },
                    ]}
                >
                    {warehouses.map((warehouse) => (
                        <tr
                            key={warehouse.id}
                            className="transition-colors hover:bg-muted/40"
                        >
                            <Td className="font-medium">
                                {warehouse.name}
                                {warehouse.is_default && (
                                    <Badge className="ml-2">Principal</Badge>
                                )}
                            </Td>
                            <Td className="text-muted-foreground">
                                {warehouse.code}
                            </Td>
                            <Td className="text-muted-foreground">
                                {warehouse.location ?? '—'}
                            </Td>
                            <Td className="text-right tabular-nums">
                                {warehouse.items}
                            </Td>
                            <Td className="text-right tabular-nums">
                                {formatDecimal(warehouse.quantity)}
                            </Td>
                            <Td>
                                <Badge
                                    variant={
                                        warehouse.is_active
                                            ? 'secondary'
                                            : 'outline'
                                    }
                                >
                                    {warehouse.is_active ? 'Ativo' : 'Inativo'}
                                </Badge>
                            </Td>
                            <Td>
                                <RowActions>
                                    {canManage && (
                                        <WarehouseDialog
                                            warehouse={warehouse}
                                        />
                                    )}
                                </RowActions>
                            </Td>
                        </tr>
                    ))}
                </DataTable>
            </div>
        </>
    );
}

StockWarehouses.layout = {
    breadcrumbs: [inventoryBreadcrumb, { title: 'Depósitos', href: index() }],
};
