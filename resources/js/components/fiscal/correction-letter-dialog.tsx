import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import FormField from '@/components/form-field';
import NativeTextarea from '@/components/native-textarea';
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

/**
 * Carta de correção da NF-e. A SEFAZ considera só a mais recente, por isso o texto começa com a carta anterior: a nova
 * deve reunir todas as correções.
 */
export default function CorrectionLetterDialog({
    url,
    previous,
    count,
}: {
    url: string;
    previous: string | null;
    count: number;
}) {
    const [isOpen, setIsOpen] = useState(false);
    const form = useForm({ letter: previous ?? '' });
    const length = form.data.letter.trim().length;

    return (
        <Dialog
            open={isOpen}
            onOpenChange={(open) => {
                setIsOpen(open);
                form.setData('letter', previous ?? '');
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>
                <Button type="button" variant="outline">
                    Carta de correção
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(url, {
                            preserveScroll: true,
                            onSuccess: () => setIsOpen(false),
                        });
                    }}
                >
                    <DialogTitle>Carta de correção</DialogTitle>
                    <DialogDescription>
                        Corrige informações acessórias da NF-e autorizada, como
                        a descrição de um item ou as informações complementares.
                        A nova carta substitui as anteriores
                        {count > 0 ? ` (esta nota já tem ${count})` : ''}: reúna
                        todas as correções no texto.
                    </DialogDescription>
                    <div className="rounded-md border border-amber-500/40 bg-amber-500/5 p-3 text-sm">
                        <p className="font-medium">
                            A carta de correção não pode alterar:
                        </p>
                        <ul className="mt-1 list-disc space-y-0.5 pl-5 text-muted-foreground">
                            <li>valores, quantidades, preços ou totais;</li>
                            <li>
                                impostos (base de cálculo, alíquota ou valor);
                            </li>
                            <li>
                                dados do destinatário ou do emitente (nome,
                                CPF/CNPJ, endereço);
                            </li>
                            <li>datas de emissão ou de saída;</li>
                            <li>CFOP que mude a natureza da operação.</li>
                        </ul>
                        <p className="mt-2 text-muted-foreground">
                            Nesses casos, cancele dentro do prazo e emita outra
                            nota, ou fale com o contador.
                        </p>
                    </div>
                    <FormField
                        id="correction-letter"
                        label="Correções"
                        error={
                            form.errors.letter ?? Object.values(form.errors)[0]
                        }
                    >
                        <NativeTextarea
                            id="correction-letter"
                            required
                            rows={6}
                            maxLength={1000}
                            value={form.data.letter}
                            onChange={(event) =>
                                form.setData('letter', event.target.value)
                            }
                        />
                    </FormField>
                    <p className="text-xs text-muted-foreground">
                        {length} de 1.000 caracteres (mínimo 15). A carta só
                        vale depois do registro na SEFAZ, conferido
                        automaticamente.
                    </p>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                Voltar
                            </Button>
                        </DialogClose>
                        <Button disabled={form.processing || length < 15}>
                            Enviar carta de correção
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
