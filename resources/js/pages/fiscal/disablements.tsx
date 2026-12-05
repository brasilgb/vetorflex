import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { fiscalBreadcrumb } from '@/components/fiscal/fiscal-nav';
import { FiscalEnvironmentBadge } from '@/components/fiscal/fiscal-status';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import NativeSelect from '@/components/native-select';
import NativeTextarea from '@/components/native-textarea';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { uuid } from '@/lib/uuid';
import { index, retry, store } from '@/routes/fiscal/disablements';

type Disablement = {
    id: number;
    type: string;
    type_label: string;
    environment: string;
    series: number;
    initial_number: number;
    final_number: number;
    reason: string;
    status: string;
    status_label: string;
    protocol: string | null;
    message: string | null;
    can_retry: boolean;
    user_name: string | null;
    created_at: string | null;
};

const statusTone: Record<string, string> = {
    registered: 'border-emerald-500 text-emerald-700 dark:text-emerald-400',
    inProcessing: 'border-sky-500 text-sky-700 dark:text-sky-400',
    rejected: 'border-red-500 text-red-700 dark:text-red-400',
    error: 'border-red-500 text-red-700 dark:text-red-400',
    unconfirmed: 'border-amber-500 text-amber-700 dark:text-amber-400',
};

export default function FiscalDisablements({
    disablements,
    types,
    environment,
    maxRange,
    canRequest,
}: {
    disablements: Disablement[];
    types: { value: string; label: string; series: string }[];
    environment: string;
    maxRange: number;
    canRequest: boolean;
}) {
    const { formatDateTime } = useTenant();
    const [retrying, setRetrying] = useState<number | null>(null);
    const form = useForm({
        type: types[0]?.value ?? 'nfe',
        series: types[0]?.series ?? '1',
        initial_number: '',
        final_number: '',
        reason: '',
        idempotency_key: uuid(),
    });

    return (
        <>
            <Head title="Inutilização de numeração" />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        variant="small"
                        title="Inutilização de numeração"
                        description="Comunica à SEFAZ os números de NF-e e NFC-e que foram pulados e nunca serão usados. A inutilização homologada não pode ser desfeita."
                    />
                    <FiscalEnvironmentBadge environment={environment} />
                </div>

                {canRequest && (
                    <form
                        className="grid gap-4 rounded-lg border p-4 md:grid-cols-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(store.url(), {
                                preserveScroll: true,
                                onSuccess: () =>
                                    form.setData({
                                        ...form.data,
                                        initial_number: '',
                                        final_number: '',
                                        reason: '',
                                        idempotency_key: uuid(),
                                    }),
                            });
                        }}
                    >
                        <FormField
                            id="disablement-type"
                            label="Documento"
                            error={form.errors.type}
                        >
                            <NativeSelect
                                id="disablement-type"
                                value={form.data.type}
                                onChange={(event) => {
                                    const type = types.find(
                                        (item) =>
                                            item.value === event.target.value,
                                    );
                                    form.setData({
                                        ...form.data,
                                        type: event.target.value,
                                        series: type?.series ?? '1',
                                    });
                                }}
                            >
                                {types.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField
                            id="disablement-series"
                            label="Série"
                            error={form.errors.series}
                        >
                            <Input
                                id="disablement-series"
                                inputMode="numeric"
                                required
                                value={form.data.series}
                                onChange={(event) =>
                                    form.setData('series', event.target.value)
                                }
                            />
                        </FormField>
                        <FormField
                            id="disablement-from"
                            label="Número inicial"
                            error={form.errors.initial_number}
                        >
                            <Input
                                id="disablement-from"
                                inputMode="numeric"
                                required
                                value={form.data.initial_number}
                                onChange={(event) =>
                                    form.setData(
                                        'initial_number',
                                        event.target.value,
                                    )
                                }
                            />
                        </FormField>
                        <FormField
                            id="disablement-until"
                            label="Número final"
                            hint={`Até ${maxRange} números por solicitação.`}
                            error={form.errors.final_number}
                        >
                            <Input
                                id="disablement-until"
                                inputMode="numeric"
                                required
                                value={form.data.final_number}
                                onChange={(event) =>
                                    form.setData(
                                        'final_number',
                                        event.target.value,
                                    )
                                }
                            />
                        </FormField>
                        <FormField
                            id="disablement-reason"
                            label="Justificativa"
                            hint="Entre 15 e 255 caracteres. Ex.: numeração pulada por falha no sistema emissor."
                            error={
                                form.errors.reason ??
                                (form.errors as Record<string, string>).fiscal
                            }
                            className="md:col-span-3"
                        >
                            <NativeTextarea
                                id="disablement-reason"
                                required
                                maxLength={255}
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                            />
                        </FormField>
                        <div className="flex items-end">
                            <Button
                                className="w-full"
                                variant="destructive"
                                disabled={form.processing}
                            >
                                Inutilizar numeração
                            </Button>
                        </div>
                    </form>
                )}

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="p-3">Documento</th>
                                <th className="p-3">Faixa</th>
                                <th className="p-3">Situação</th>
                                <th className="p-3">Justificativa</th>
                                <th className="p-3">Solicitada</th>
                                <th className="p-3" />
                            </tr>
                        </thead>
                        <tbody>
                            {disablements.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="p-6 text-center text-muted-foreground"
                                    >
                                        Nenhuma inutilização solicitada.
                                    </td>
                                </tr>
                            )}
                            {disablements.map((item) => (
                                <tr key={item.id} className="border-t align-top">
                                    <td className="p-3">
                                        {item.type_label} · série {item.series}
                                        {item.environment === 'homologation' && (
                                            <span className="block text-xs text-amber-700 dark:text-amber-400">
                                                Homologação
                                            </span>
                                        )}
                                    </td>
                                    <td className="p-3 tabular-nums">
                                        {item.initial_number === item.final_number
                                            ? item.initial_number
                                            : `${item.initial_number} a ${item.final_number}`}
                                    </td>
                                    <td className="space-y-1 p-3">
                                        <Badge
                                            variant="outline"
                                            className={statusTone[item.status]}
                                        >
                                            {item.status_label}
                                        </Badge>
                                        {item.protocol && (
                                            <span className="block text-xs text-muted-foreground">
                                                Protocolo {item.protocol}
                                            </span>
                                        )}
                                        {item.message && (
                                            <span className="block text-xs text-muted-foreground">
                                                {item.message}
                                            </span>
                                        )}
                                    </td>
                                    <td className="max-w-xs p-3 text-muted-foreground">
                                        {item.reason}
                                    </td>
                                    <td className="p-3 text-muted-foreground">
                                        {item.created_at
                                            ? formatDateTime(item.created_at)
                                            : '—'}
                                        {item.user_name && (
                                            <span className="block text-xs">
                                                {item.user_name}
                                            </span>
                                        )}
                                    </td>
                                    <td className="p-3 text-right">
                                        {canRequest && item.can_retry && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={retrying === item.id}
                                                onClick={() => {
                                                    setRetrying(item.id);
                                                    router.post(
                                                        retry.url(item.id),
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                            onFinish: () =>
                                                                setRetrying(
                                                                    null,
                                                                ),
                                                        },
                                                    );
                                                }}
                                            >
                                                Reenviar
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

FiscalDisablements.layout = {
    breadcrumbs: [
        fiscalBreadcrumb,
        { title: 'Inutilização de numeração', href: index() },
    ],
};
