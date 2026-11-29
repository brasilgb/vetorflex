import { useCallback, useEffect, useState } from 'react';

const STORAGE_KEY = 'vetorflex.selection';

function read(): string[] {
    try {
        const raw = window.sessionStorage.getItem(STORAGE_KEY);
        const parsed: unknown = raw ? JSON.parse(raw) : [];

        return Array.isArray(parsed)
            ? parsed.filter(
                  (value): value is string => typeof value === 'string',
              )
            : [];
    } catch {
        return [];
    }
}

/**
 * Seleção do cardápio preservada durante a navegação (página comercial → cadastro) na sessão do navegador.
 * É só conveniência de interface: dependências, disponibilidade e valores são sempre recalculados pelo servidor.
 */
export function useApplicationSelection(
    available: string[],
    initial: string[] = [],
) {
    const [selected, setSelected] = useState<string[]>(() =>
        initial.filter((identifier) => available.includes(identifier)),
    );

    useEffect(() => {
        if (initial.length === 0) {
            const stored = read().filter((identifier) =>
                available.includes(identifier),
            );

            if (stored.length > 0) {
                setSelected(stored);
            }
        }
        // Somente na montagem: a seleção vinda da URL tem prioridade sobre a guardada.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        try {
            window.sessionStorage.setItem(
                STORAGE_KEY,
                JSON.stringify(selected),
            );
        } catch {
            // Armazenamento indisponível (modo privado): a seleção segue só na página.
        }
    }, [selected]);

    const toggle = useCallback(
        (identifier: string) =>
            setSelected((current) =>
                current.includes(identifier)
                    ? current.filter((value) => value !== identifier)
                    : [...current, identifier],
            ),
        [],
    );

    return { selected, setSelected, toggle };
}

/** Dependências transitivas da seleção (somente para exibição; o servidor refaz o cálculo). */
export function resolveDependencies(
    selected: string[],
    applications: { identifier: string; dependencies: string[] }[],
): string[] {
    const byId = new Map(applications.map((app) => [app.identifier, app]));
    const resolved: string[] = [];
    const visit = (identifier: string, path: string[]) => {
        if (path.includes(identifier)) {
            return;
        }

        byId.get(identifier)?.dependencies.forEach((dependency) =>
            visit(dependency, [...path, identifier]),
        );

        if (!resolved.includes(identifier)) {
            resolved.push(identifier);
        }
    };
    selected.forEach((identifier) => visit(identifier, []));

    return resolved;
}
