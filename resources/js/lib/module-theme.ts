/**
 * Identidade complementar de cada aplicação. A cor é aplicada pela classe `module-tone` + `data-module`
 * (tokens `--module` e `--module-soft` em app.css); componentes e navegação continuam os mesmos.
 */
export const MODULE_IDENTIFIERS = [
    'customers',
    'products',
    'inventory',
    'purchases',
    'sales',
    'pos',
    'finance',
    'payments',
    'fiscal',
] as const;

export type ModuleIdentifier = (typeof MODULE_IDENTIFIERS)[number];

/** Atributos para aplicar a cor do módulo a um elemento e seus filhos. */
export function moduleTone(identifier: string | null | undefined): {
    className: string;
    'data-module'?: string;
} {
    return identifier
        ? { className: 'module-tone', 'data-module': identifier }
        : { className: '' };
}

/** Módulo a partir da URL atual (primeiro segmento), para colorir o cabeçalho da área. */
export function moduleFromUrl(url: string): string | null {
    const segment = url.split('?')[0].split('/').filter(Boolean)[0] ?? '';
    const map: Record<string, ModuleIdentifier> = {
        customers: 'customers',
        products: 'products',
        inventory: 'inventory',
        purchases: 'purchases',
        sales: 'sales',
        pos: 'pos',
        finance: 'finance',
        payments: 'payments',
        fiscal: 'fiscal',
    };

    return map[segment] ?? null;
}
