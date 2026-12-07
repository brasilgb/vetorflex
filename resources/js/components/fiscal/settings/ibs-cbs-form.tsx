import { useForm } from '@inertiajs/react';
import FormField from '@/components/form-field';
import NativeSelect from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/fiscal/settings';
import { FormGrid, Notice, TextField } from './fields';
import type { ErrorBag, FiscalSettingsData } from './types';

/** IBS/CBS (Reforma Tributária): o tratamento é definido pelo contador; nenhum código é presumido. */
export default function IbsCbsForm({
    settings,
    onSaved,
}: {
    settings: FiscalSettingsData;
    onSaved: () => void;
}) {
    const form = useForm({
        mode: settings.ibs_cbs.mode ?? '',
        cst: settings.ibs_cbs.cst ?? '',
        classification: settings.ibs_cbs.classification ?? '',
        nfse_cst: settings.ibs_cbs.nfse_cst ?? '',
        nfse_classification: settings.ibs_cbs.nfse_classification ?? '',
        nfse_operation_indicator:
            settings.ibs_cbs.nfse_operation_indicator ?? '',
    });
    const errors = form.errors as ErrorBag;
    const sending = form.data.mode === 'send';

    return (
        <form
            className="space-y-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({ ibs_cbs: data }));
                form.post(update.url(), {
                    preserveScroll: true,
                    onSuccess: onSaved,
                });
            }}
        >
            <Notice>
                Defina com o contador se a empresa já deve informar o IBS e a
                CBS nas notas. O VetorFlex envia só os códigos informados aqui
                ou no item. Alíquotas e valores não são calculados por
                aproximação. Obrigatório no Regime Normal.
            </Notice>

            <FormField
                id="ibs_cbs.mode"
                label="Tratamento definido pelo contador"
                error={errors['ibs_cbs.mode']}
            >
                <NativeSelect
                    id="ibs_cbs.mode"
                    value={form.data.mode}
                    onChange={(event) =>
                        form.setData('mode', event.target.value)
                    }
                >
                    <option value="">Ainda não definido</option>
                    <option value="send">Informar IBS/CBS nas notas</option>
                    <option value="not_required">
                        Não exigido para a empresa no momento
                    </option>
                </NativeSelect>
            </FormField>

            {sending && (
                <FormGrid className="sm:grid-cols-3">
                    <TextField
                        id="ibs_cbs.cst"
                        label="CST padrão das mercadorias"
                        hint="3 dígitos. O item pode ter o próprio."
                        value={form.data.cst}
                        error={errors['ibs_cbs.cst']}
                        onChange={(value) => form.setData('cst', value)}
                    />
                    <TextField
                        id="ibs_cbs.classification"
                        label="Classificação tributária padrão (cClassTrib)"
                        hint="6 dígitos"
                        value={form.data.classification}
                        error={errors['ibs_cbs.classification']}
                        onChange={(value) =>
                            form.setData('classification', value)
                        }
                    />
                    <TextField
                        id="ibs_cbs.nfse_cst"
                        label="CST da NFS-e"
                        hint="3 dígitos"
                        value={form.data.nfse_cst}
                        error={errors['ibs_cbs.nfse_cst']}
                        onChange={(value) => form.setData('nfse_cst', value)}
                    />
                    <TextField
                        id="ibs_cbs.nfse_classification"
                        label="Classificação tributária da NFS-e"
                        hint="6 dígitos"
                        value={form.data.nfse_classification}
                        error={errors['ibs_cbs.nfse_classification']}
                        onChange={(value) =>
                            form.setData('nfse_classification', value)
                        }
                    />
                    <TextField
                        id="ibs_cbs.nfse_operation_indicator"
                        label="Indicador da operação (NFS-e)"
                        hint="Código informado pelo contador"
                        value={form.data.nfse_operation_indicator}
                        error={errors['ibs_cbs.nfse_operation_indicator']}
                        onChange={(value) =>
                            form.setData('nfse_operation_indicator', value)
                        }
                    />
                </FormGrid>
            )}

            <div className="flex justify-end">
                <Button disabled={form.processing}>Salvar IBS/CBS</Button>
            </div>
        </form>
    );
}
