import { useForm } from '@inertiajs/react';
import CheckboxField from '@/components/checkbox-field';
import FormField from '@/components/form-field';
import NativeSelect from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { parseDecimal } from '@/lib/decimal';
import { update } from '@/routes/fiscal/settings';
import type { Option } from '@/types';
import { FormGrid, Notice, TextField } from './fields';
import type { ErrorBag, FiscalSettingsData } from './types';

/** Padrões da NFS-e. Não aparece quando a empresa não emite NFS-e (evita configurações irrelevantes). */
export default function NfseForm({
    settings,
    taxationTypes,
    onSaved,
}: {
    settings: FiscalSettingsData;
    taxationTypes: Option[];
    onSaved: () => void;
}) {
    const enabled = settings.enabled_types.includes('nfse');
    const form = useForm({
        series: { nfse: settings.series.nfse ?? '1' },
        nfse: {
            service_code: settings.nfse.service_code ?? '',
            iss_rate: settings.nfse.iss_rate ?? '',
            taxation_type: settings.nfse.taxation_type ?? '',
            issue_type: settings.nfse.issue_type ?? 'annfs',
        },
        city_accreditation: settings.readiness.city_accreditation ?? false,
    });
    const errors = form.errors as ErrorBag;
    const nfse = (field: keyof typeof form.data.nfse, value: string) =>
        form.setData('nfse', { ...form.data.nfse, [field]: value });

    if (!enabled) {
        return (
            <Notice>
                A NFS-e não está entre as modalidades da empresa. Habilite-a em
                Modalidades fiscais para configurar os padrões.
            </Notice>
        );
    }

    return (
        <form
            className="space-y-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    series: data.series,
                    nfse: {
                        ...data.nfse,
                        iss_rate: data.nfse.iss_rate
                            ? parseDecimal(data.nfse.iss_rate)
                            : null,
                    },
                    // O readiness é gravado por inteiro: a outra confirmação (SEFAZ) é preservada.
                    readiness: {
                        sefaz_accreditation:
                            settings.readiness.sefaz_accreditation ?? false,
                        city_accreditation: data.city_accreditation,
                    },
                }));
                form.post(update.url(), {
                    preserveScroll: true,
                    onSuccess: onSaved,
                });
            }}
        >
            <FormGrid className="sm:grid-cols-3">
                <TextField
                    id="nfse.service_code"
                    label="Item da lista de serviços (LC 116)"
                    hint="Ex.: 01.07"
                    value={form.data.nfse.service_code}
                    error={errors['nfse.service_code']}
                    onChange={(value) => nfse('service_code', value)}
                />
                <TextField
                    id="nfse.iss_rate"
                    label="Alíquota de ISS (%)"
                    hint="De 0 a 5"
                    value={form.data.nfse.iss_rate}
                    error={errors['nfse.iss_rate']}
                    onChange={(value) => nfse('iss_rate', value)}
                />
                <TextField
                    id="series.nfse"
                    label="Série da NFS-e"
                    value={form.data.series.nfse}
                    error={errors['series.nfse']}
                    onChange={(value) =>
                        form.setData('series', { nfse: value })
                    }
                />
                <FormField
                    id="nfse.taxation_type"
                    label="Tipo de tributação"
                    error={errors['nfse.taxation_type']}
                >
                    <NativeSelect
                        id="nfse.taxation_type"
                        value={form.data.nfse.taxation_type}
                        onChange={(event) =>
                            nfse('taxation_type', event.target.value)
                        }
                    >
                        <option value="">Selecione</option>
                        {taxationTypes.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </NativeSelect>
                </FormField>
                <FormField
                    id="nfse.issue_type"
                    label="Padrão de emissão"
                    error={errors['nfse.issue_type']}
                >
                    <NativeSelect
                        id="nfse.issue_type"
                        value={form.data.nfse.issue_type}
                        onChange={(event) =>
                            nfse('issue_type', event.target.value)
                        }
                    >
                        <option value="annfs">NFS-e Nacional (ADN)</option>
                        <option value="normal">Padrão do município</option>
                    </NativeSelect>
                </FormField>
            </FormGrid>

            <CheckboxField
                id="readiness-city"
                label="A empresa está autorizada a emitir NFS-e na prefeitura (ou no Emissor Nacional)"
                checked={form.data.city_accreditation}
                onChange={(checked) =>
                    form.setData('city_accreditation', checked)
                }
            />

            <div className="flex justify-end">
                <Button disabled={form.processing}>Salvar NFS-e</Button>
            </div>
        </form>
    );
}
