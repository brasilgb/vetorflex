import { formatDecimal, formatMoney } from '@/lib/decimal';
import type { BiFormat } from './types';

/** Valor no formato brasileiro. `null` é "sem dados" (—), diferente de zero. */
export function formatBi(
    value: number | string | null | undefined,
    format: BiFormat,
): string {
    if (value === null || value === undefined) {
        return '—';
    }

    const text = String(value);

    switch (format) {
        case 'money':
            return formatMoney(text);
        case 'percent':
            return `${formatDecimal(text)}%`;
        case 'decimal':
            return `${formatDecimal(text)}×`;
        case 'days':
            return `${formatDecimal(text)} dia(s)`;
        default:
            return formatDecimal(text);
    }
}

/** Variação percentual em relação ao período anterior; nula sem base de comparação. */
export function variation(
    value: number | string | null,
    previous: number | string | null,
): number | null {
    if (value === null || previous === null) {
        return null;
    }

    const current = Number(value);
    const before = Number(previous);

    if (!Number.isFinite(current) || !Number.isFinite(before) || before === 0) {
        return null;
    }

    return ((current - before) / Math.abs(before)) * 100;
}

export function formatDate(value: string): string {
    return value.split('-').reverse().join('/');
}
