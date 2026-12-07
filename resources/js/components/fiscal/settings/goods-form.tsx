import { useForm } from '@inertiajs/react';
import CheckboxField from '@/components/checkbox-field';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/fiscal/settings';
import { FormGrid, Notice, TextField } from './fields';
import type { ErrorBag, FiscalSettingsData } from './types';

const PRODUCT_FIELDS = [
    ['unit', 'Unidade comercial', 'Ex.: UN'],
    ['tax_unit', 'Unidade tributável', 'Em branco: igual à comercial'],
    ['origin', 'Origem da mercadoria', '0 a 8'],
    ['cfop', 'CFOP de venda interna', '5xxx'],
    ['icms_situation', 'CST/CSOSN do ICMS', 'Simples: CSOSN de 3 dígitos'],
    ['pis_situation', 'CST do PIS', '2 dígitos'],
    ['cofins_situation', 'CST do COFINS', '2 dígitos'],
] as const;

/**
 * NF-e e NFC-e: séries, padrões de mercadorias, CSC e credenciamento na SEFAZ. Campos só aparecem para os tipos
 * habilitados; o CSC é gravado criptografado e nunca volta às telas.
 */
export default function GoodsForm({
    settings,
    onSaved,
}: {
    settings: FiscalSettingsData;
    onSaved: () => void;
}) {
    const usesNfe = settings.enabled_types.includes('nfe');
    const usesNfce = settings.enabled_types.includes('nfce');
    const form = useForm({
        series: {
            nfe: settings.series.nfe ?? '1',
            nfce: settings.series.nfce ?? '1',
        },
        product_defaults: {
            unit: settings.product_defaults.unit ?? '',
            tax_unit: settings.product_defaults.tax_unit ?? '',
            origin: settings.product_defaults.origin ?? '',
            cfop: settings.product_defaults.cfop ?? '',
            icms_situation: settings.product_defaults.icms_situation ?? '',
            pis_situation: settings.product_defaults.pis_situation ?? '',
            cofins_situation: settings.product_defaults.cofins_situation ?? '',
        },
        nfce_csc_id: settings.nfce_csc_id ?? '',
        nfce_csc: '',
        sefaz_accreditation: settings.readiness.sefaz_accreditation ?? false,
    });
    const errors = form.errors as ErrorBag;
    const applicable = usesNfe || usesNfce;

    if (!applicable) {
        return (
            <Notice>
                NF-e e NFC-e não estão entre as modalidades da empresa.
                Habilite-as em Modalidades fiscais para configurar as
                mercadorias.
            </Notice>
        );
    }

    return (
        <form
            className="space-y-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    series: {
                        ...(usesNfe ? { nfe: data.series.nfe } : {}),
                        ...(usesNfce ? { nfce: data.series.nfce } : {}),
                    },
                    product_defaults: data.product_defaults,
                    nfce_csc_id: data.nfce_csc_id,
                    // CSC em branco mantém o atual.
                    nfce_csc: data.nfce_csc,
                    // O readiness é gravado por inteiro: a confirmação da prefeitura (NFS-e) é preservada.
                    readiness: {
                        sefaz_accreditation: data.sefaz_accreditation,
                        city_accreditation:
                            settings.readiness.city_accreditation ?? false,
                    },
                }));
                form.post(update.url(), {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.setData('nfce_csc', '');
                        onSaved();
                    },
                });
            }}
        >
            {usesNfe && (
                <TextField
                    id="series.nfe"
                    label="Série da NF-e"
                    value={form.data.series.nfe}
                    error={errors['series.nfe']}
                    onChange={(value) =>
                        form.setData('series', {
                            ...form.data.series,
                            nfe: value,
                        })
                    }
                />
            )}
            {usesNfce && (
                <TextField
                    id="series.nfce"
                    label="Série da NFC-e"
                    value={form.data.series.nfce}
                    error={errors['series.nfce']}
                    onChange={(value) =>
                        form.setData('series', {
                            ...form.data.series,
                            nfce: value,
                        })
                    }
                />
            )}

            <div className="space-y-3">
                <h4 className="text-sm font-medium">Padrões de mercadorias</h4>
                <p className="text-sm text-muted-foreground">
                    Usados quando o item não tem o dado próprio. NCM é sempre do
                    item.
                </p>
                <FormGrid className="sm:grid-cols-3">
                    {PRODUCT_FIELDS.map(([field, label, hint]) => (
                        <TextField
                            key={field}
                            id={`product_defaults.${field}`}
                            label={label}
                            hint={hint}
                            value={String(
                                form.data.product_defaults[field] ?? '',
                            )}
                            error={errors[`product_defaults.${field}`]}
                            onChange={(value) =>
                                form.setData('product_defaults', {
                                    ...form.data.product_defaults,
                                    [field]: value,
                                })
                            }
                        />
                    ))}
                </FormGrid>
            </div>

            {usesNfce && (
                <div className="space-y-3">
                    <h4 className="text-sm font-medium">NFC-e</h4>
                    <p className="text-sm text-muted-foreground">
                        A NFC-e é emitida on-line. Sem conexão com a SEFAZ, a
                        nota não é emitida e fica para quando a conexão voltar.
                        A venda no PDV não é afetada.
                    </p>
                    <FormGrid>
                        <TextField
                            id="nfce_csc_id"
                            label="ID do CSC"
                            hint="Fornecido pela SEFAZ"
                            value={form.data.nfce_csc_id}
                            error={errors.nfce_csc_id}
                            onChange={(value) =>
                                form.setData('nfce_csc_id', value)
                            }
                        />
                        <TextField
                            id="nfce_csc"
                            label="CSC"
                            type="password"
                            hint={
                                settings.has_nfce_csc
                                    ? 'Informado. Deixe em branco para manter.'
                                    : 'Guardado criptografado.'
                            }
                            value={form.data.nfce_csc}
                            error={errors.nfce_csc}
                            onChange={(value) =>
                                form.setData('nfce_csc', value)
                            }
                        />
                    </FormGrid>
                </div>
            )}

            <CheckboxField
                id="readiness-sefaz"
                label="A empresa está credenciada como emissora de NF-e/NFC-e na SEFAZ do estado"
                checked={form.data.sefaz_accreditation}
                onChange={(checked) =>
                    form.setData('sefaz_accreditation', checked)
                }
            />

            <div className="flex justify-end">
                <Button disabled={form.processing}>Salvar NF-e e NFC-e</Button>
            </div>
        </form>
    );
}
