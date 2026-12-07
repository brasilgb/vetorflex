import { useForm } from '@inertiajs/react';
import CheckboxField from '@/components/checkbox-field';
import FormField from '@/components/form-field';
import NativeSelect from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/fiscal/settings';
import { Notice } from './fields';
import type {
    ErrorBag,
    FiscalPlatform,
    FiscalSettingsData,
    FiscalTaxOptions,
} from './types';

/** Modalidades que a empresa emite e o ambiente. Só aparece como opção o que a plataforma liberou. */
export default function ModalitiesForm({
    settings,
    platform,
    types,
    onSaved,
}: {
    settings: FiscalSettingsData;
    platform: FiscalPlatform;
    types: FiscalTaxOptions['types'];
    onSaved: () => void;
}) {
    const form = useForm({
        enabled_types: settings.enabled_types,
        environment: settings.environment,
    });
    const errors = form.errors as ErrorBag;
    const noneReleased = platform.types.length === 0;

    return (
        <form
            className="space-y-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(update.url(), {
                    preserveScroll: true,
                    onSuccess: onSaved,
                });
            }}
        >
            {!platform.available && (
                <Notice tone="warning">
                    A emissão fiscal ainda não foi disponibilizada pela
                    plataforma. Você pode escolher as modalidades agora; a
                    emissão só começa quando a ABrasil liberar o serviço.
                </Notice>
            )}
            {platform.available && noneReleased && (
                <Notice tone="warning">
                    Nenhuma modalidade foi liberada pela plataforma para esta
                    empresa. Depende do RootAdmin: entre em contato com o
                    suporte.
                </Notice>
            )}

            <fieldset className="space-y-3">
                <legend className="text-sm font-medium">
                    Documentos que a empresa vai emitir
                </legend>
                {types.map((type) => {
                    const released = platform.types.includes(type.value);

                    return (
                        <div key={type.value} className="space-y-1">
                            <CheckboxField
                                id={`type-${type.value}`}
                                label={type.label}
                                disabled={!released}
                                checked={form.data.enabled_types.includes(
                                    type.value,
                                )}
                                error={errors.enabled_types}
                                onChange={(checked) =>
                                    form.setData(
                                        'enabled_types',
                                        checked
                                            ? [
                                                  ...form.data.enabled_types,
                                                  type.value,
                                              ]
                                            : form.data.enabled_types.filter(
                                                  (value) =>
                                                      value !== type.value,
                                              ),
                                    )
                                }
                            />
                            {!released && (
                                <p className="pl-6 text-xs text-muted-foreground">
                                    Não liberada pela plataforma.
                                </p>
                            )}
                        </div>
                    );
                })}
            </fieldset>

            <FormField
                id="environment"
                label="Ambiente"
                hint="Produção depende de liberação da plataforma após a homologação."
                error={errors.environment}
            >
                <NativeSelect
                    id="environment"
                    value={form.data.environment}
                    onChange={(event) =>
                        form.setData('environment', event.target.value)
                    }
                >
                    <option value="homologation">
                        Homologação (sem validade fiscal)
                    </option>
                    <option value="production">Produção</option>
                </NativeSelect>
            </FormField>

            <div className="flex justify-end">
                <Button disabled={form.processing || noneReleased}>
                    Salvar modalidades
                </Button>
            </div>
        </form>
    );
}
