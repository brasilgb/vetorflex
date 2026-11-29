import { router } from '@inertiajs/react';
import { CalendarRange, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import NativeSelect from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { BiPeriod } from './types';

/**
 * Período da análise: atalhos e intervalo personalizado. Os dados são recalculados no servidor para o período
 * escolhido e comparados com o período anterior de mesma extensão.
 */
export default function PeriodFilter({
    url,
    period,
    presets,
}: {
    url: string;
    period: BiPeriod;
    presets: Record<string, string>;
}) {
    const [preset, setPreset] = useState(period.preset);
    const [from, setFrom] = useState(period.from);
    const [until, setUntil] = useState(period.until);
    const [isLoading, setIsLoading] = useState(false);
    const visit = (query: Record<string, string>) =>
        router.get(url, query, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setIsLoading(true),
            onFinish: () => setIsLoading(false),
        });

    return (
        <form
            className="flex flex-wrap items-end gap-2 rounded-2xl border bg-card p-3 shadow-card"
            onSubmit={(event) => {
                event.preventDefault();
                visit({ period: 'custom', from, until });
            }}
        >
            <label className="grid gap-1 text-xs font-medium text-muted-foreground">
                Período
                <NativeSelect
                    className="w-48"
                    value={preset}
                    onChange={(event) => {
                        setPreset(event.target.value);

                        if (event.target.value !== 'custom') {
                            visit({ period: event.target.value });
                        }
                    }}
                >
                    {Object.entries(presets).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </NativeSelect>
            </label>
            {preset === 'custom' && (
                <>
                    <label className="grid gap-1 text-xs font-medium text-muted-foreground">
                        De
                        <Input
                            type="date"
                            required
                            className="w-40"
                            value={from}
                            max={until}
                            onChange={(event) => setFrom(event.target.value)}
                        />
                    </label>
                    <label className="grid gap-1 text-xs font-medium text-muted-foreground">
                        Até
                        <Input
                            type="date"
                            required
                            className="w-40"
                            value={until}
                            min={from}
                            onChange={(event) => setUntil(event.target.value)}
                        />
                    </label>
                    <Button type="submit" disabled={isLoading}>
                        Aplicar
                    </Button>
                </>
            )}
            <p className="flex min-w-0 flex-1 items-center gap-1.5 self-center text-xs text-muted-foreground sm:justify-end">
                <CalendarRange className="size-4 shrink-0" aria-hidden="true" />
                <span>
                    {period.label} · comparado a{' '}
                    {period.previous_from.split('-').reverse().join('/')} a{' '}
                    {period.previous_until.split('-').reverse().join('/')}
                </span>
            </p>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                disabled={isLoading}
                title="Recalcular os indicadores agora, sem esperar a atualização automática (5 minutos)"
                onClick={() =>
                    router.post(
                        '/bi/refresh',
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => setIsLoading(true),
                            onFinish: () => setIsLoading(false),
                        },
                    )
                }
            >
                <RefreshCw
                    className={isLoading ? 'animate-spin' : undefined}
                    aria-hidden="true"
                />
                Atualizar dados
            </Button>
        </form>
    );
}
