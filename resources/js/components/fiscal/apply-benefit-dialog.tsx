import { useState } from 'react';
import CheckboxField from '@/components/checkbox-field';
import FormField from '@/components/form-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { isBenefitFormat, normalizeBenefit } from '@/lib/benefit';
import type { FiscalItem } from '@/types';

/**
 * Preenche o cBenef de vários itens do documento em edição. Itens com o mesmo CST podem ter benefícios diferentes:
 * nada vem marcado, e quem emite escolhe cada item. Só altera o formulário; a gravação é a do rascunho.
 */
export default function ApplyBenefitDialog({
    items,
    defaultIcmsSituation,
    onApply,
}: {
    items: FiscalItem[];
    defaultIcmsSituation: string | null;
    onApply: (positions: number[], code: string) => void;
}) {
    const [isOpen, setIsOpen] = useState(false);
    const [code, setCode] = useState('');
    const [situation, setSituation] = useState('');
    const [onlyEmpty, setOnlyEmpty] = useState(true);
    const [selected, setSelected] = useState<number[]>([]);
    const [isConfirming, setIsConfirming] = useState(false);

    const situationOf = (item: FiscalItem) =>
        String(item.icms_situation || defaultIcmsSituation || '').trim();
    const normalized = normalizeBenefit(code);
    const eligible = items
        .map((item, position) => ({ item, position }))
        .filter(
            ({ item }) =>
                situation.trim() !== '' &&
                situationOf(item) === situation.trim() &&
                (!onlyEmpty || normalizeBenefit(item.c_benef) === ''),
        );
    const chosen = eligible.filter(({ position }) =>
        selected.includes(position),
    );
    const replaced = chosen.filter(({ item }) => {
        const current = normalizeBenefit(item.c_benef);

        return current !== '' && current !== normalized;
    });
    const hasInvalidCode = normalized !== '' && !isBenefitFormat(normalized);

    const open = (value: boolean) => {
        setIsOpen(value);
        setCode('');
        setSituation(value && items[0] ? situationOf(items[0]) : '');
        setOnlyEmpty(true);
        setSelected([]);
        setIsConfirming(false);
    };
    const apply = () => {
        if (replaced.length > 0 && !isConfirming) {
            setIsConfirming(true);

            return;
        }

        onApply(
            chosen.map(({ position }) => position),
            normalized,
        );
        open(false);
    };

    return (
        <Dialog open={isOpen} onOpenChange={open}>
            <DialogTrigger asChild>
                <Button type="button" variant="outline" size="sm">
                    Aplicar benefício aos itens
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogTitle>Aplicar benefício aos itens</DialogTitle>
                <DialogDescription>
                    O mesmo CST não garante o mesmo benefício: marque só os
                    itens com o enquadramento confirmado pelo contador.
                </DialogDescription>
                {isConfirming ? (
                    <div role="alert" className="space-y-2 text-sm">
                        <p className="font-medium">
                            {replaced.length === 1
                                ? '1 item já tem outro código, que será substituído'
                                : `${replaced.length} itens já têm outro código, que será substituído`}{' '}
                            por {normalized}:
                        </p>
                        <ul className="list-disc space-y-1 pl-4">
                            {replaced.map(({ item, position }) => (
                                <li key={position}>
                                    Item {position + 1} — {item.description}:{' '}
                                    {normalizeBenefit(item.c_benef)}
                                </li>
                            ))}
                        </ul>
                    </div>
                ) : (
                    <div className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField
                                id="benefit-code"
                                label="Código do benefício"
                                error={
                                    hasInvalidCode
                                        ? 'Use 8 ou 10 letras e números.'
                                        : undefined
                                }
                            >
                                <Input
                                    id="benefit-code"
                                    maxLength={10}
                                    autoComplete="off"
                                    value={code}
                                    onChange={(event) =>
                                        setCode(event.target.value)
                                    }
                                />
                            </FormField>
                            <FormField
                                id="benefit-situation"
                                label="CST de referência"
                            >
                                <Input
                                    id="benefit-situation"
                                    inputMode="numeric"
                                    maxLength={3}
                                    value={situation}
                                    onChange={(event) => {
                                        setSituation(event.target.value);
                                        setSelected([]);
                                    }}
                                />
                            </FormField>
                        </div>
                        <CheckboxField
                            id="benefit-only-empty"
                            label="Preencher somente campos vazios"
                            checked={onlyEmpty}
                            onChange={setOnlyEmpty}
                        />
                        <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <p aria-live="polite">
                                Itens elegíveis: {eligible.length} ·
                                Selecionados: {chosen.length}
                            </p>
                            {eligible.length > 0 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        setSelected(
                                            chosen.length === eligible.length
                                                ? []
                                                : eligible.map(
                                                      ({ position }) =>
                                                          position,
                                                  ),
                                        )
                                    }
                                >
                                    {chosen.length === eligible.length
                                        ? 'Desmarcar todos'
                                        : 'Marcar todos'}
                                </Button>
                            )}
                        </div>
                        <ul className="max-h-60 space-y-3 overflow-y-auto rounded-lg border p-3">
                            {eligible.length === 0 && (
                                <li className="text-sm text-muted-foreground">
                                    Nenhum item com este CST
                                    {onlyEmpty ? ' e sem código' : ''}.
                                </li>
                            )}
                            {eligible.map(({ item, position }) => (
                                <li key={position}>
                                    <CheckboxField
                                        id={`benefit-item-${position}`}
                                        label={`Item ${position + 1} — ${item.description || 'sem descrição'}${item.c_benef ? ` (${normalizeBenefit(item.c_benef)})` : ''}`}
                                        checked={selected.includes(position)}
                                        onChange={(checked) =>
                                            setSelected((current) =>
                                                checked
                                                    ? [...current, position]
                                                    : current.filter(
                                                          (value) =>
                                                              value !==
                                                              position,
                                                      ),
                                            )
                                        }
                                    />
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                <DialogFooter className="gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() =>
                            isConfirming ? setIsConfirming(false) : open(false)
                        }
                    >
                        Voltar
                    </Button>
                    <Button
                        type="button"
                        disabled={
                            chosen.length === 0 || !isBenefitFormat(normalized)
                        }
                        onClick={apply}
                    >
                        {isConfirming
                            ? 'Substituir códigos'
                            : `Aplicar a ${chosen.length} ${chosen.length === 1 ? 'item' : 'itens'}`}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
