import { router, useForm } from '@inertiajs/react';
import FormField from '@/components/form-field';
import NativeSelect from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { confirm, update } from '@/routes/fiscal/settings';
import type { Option } from '@/types';
import type { ErrorBag, FiscalSettingsData } from './types';

/** Regime tributário e confirmação dos padrões pelo responsável (alterar o regime exige nova confirmação). */
export default function TaxForm({
    settings,
    taxRegimes,
    onSaved,
}: {
    settings: FiscalSettingsData;
    taxRegimes: Option[];
    onSaved: () => void;
}) {
    const { formatDateTime } = useTenant();
    const form = useForm({ tax_regime: settings.tax_regime ?? '' });
    const errors = form.errors as ErrorBag;

    return (
        <div className="space-y-6">
            <form
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(update.url(), {
                        preserveScroll: true,
                        onSuccess: onSaved,
                    });
                }}
            >
                <FormField
                    id="tax_regime"
                    label="Regime tributário"
                    error={errors.tax_regime}
                >
                    <NativeSelect
                        id="tax_regime"
                        value={form.data.tax_regime}
                        onChange={(event) =>
                            form.setData('tax_regime', event.target.value)
                        }
                    >
                        <option value="">Selecione</option>
                        {taxRegimes.map((regime) => (
                            <option key={regime.value} value={regime.value}>
                                {regime.label}
                            </option>
                        ))}
                    </NativeSelect>
                </FormField>
                <div className="flex justify-end">
                    <Button disabled={form.processing}>Salvar regime</Button>
                </div>
            </form>

            <section
                aria-label="Confirmação tributária"
                className="space-y-2 rounded-md border p-4"
            >
                <h4 className="font-medium">
                    Confirmação dos dados tributários
                </h4>
                <p className="text-sm text-muted-foreground">
                    {settings.tax_settings_confirmed_at
                        ? `Confirmado por ${settings.tax_settings_confirmed_by} em ${formatDateTime(settings.tax_settings_confirmed_at)}. Alterar regime ou padrões exige nova confirmação.`
                        : 'Confirme que regime, códigos e alíquotas foram revisados (preferencialmente pelo contador). Sem confirmação, a emissão fica bloqueada.'}
                </p>
                <Button
                    variant="outline"
                    onClick={() =>
                        router.post(
                            confirm.url(),
                            {},
                            { preserveScroll: true, onSuccess: onSaved },
                        )
                    }
                >
                    Confirmar dados tributários
                </Button>
            </section>
        </div>
    );
}
