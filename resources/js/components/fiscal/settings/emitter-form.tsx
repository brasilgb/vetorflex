import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/fiscal/settings';
import { FormGrid, TextField } from './fields';
import type { ErrorBag, FiscalSettingsData } from './types';

/** Dados cadastrais do emitente e endereço fiscal. Envia só os próprios campos (atualização parcial). */
export default function EmitterForm({
    settings,
    onSaved,
}: {
    settings: FiscalSettingsData;
    onSaved: () => void;
}) {
    const form = useForm({
        legal_name: settings.legal_name ?? '',
        trade_name: settings.trade_name ?? '',
        cnpj: settings.cnpj ?? '',
        state_registration: settings.state_registration ?? '',
        municipal_registration: settings.municipal_registration ?? '',
        email: settings.email ?? '',
        phone: settings.phone ?? '',
        address: {
            postal_code: settings.address.postal_code ?? '',
            street: settings.address.street ?? '',
            number: settings.address.number ?? '',
            complement: settings.address.complement ?? '',
            district: settings.address.district ?? '',
            city: settings.address.city ?? '',
            state: settings.address.state ?? '',
        },
        city_code: settings.city_code ?? '',
    });
    const errors = form.errors as ErrorBag;
    const address = (field: keyof typeof form.data.address, value: string) =>
        form.setData('address', { ...form.data.address, [field]: value });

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
            <FormGrid>
                <TextField
                    id="legal_name"
                    label="Razão social (até 80 caracteres)"
                    value={form.data.legal_name}
                    error={errors.legal_name}
                    onChange={(value) => form.setData('legal_name', value)}
                />
                <TextField
                    id="trade_name"
                    label="Nome fantasia"
                    value={form.data.trade_name}
                    error={errors.trade_name}
                    onChange={(value) => form.setData('trade_name', value)}
                />
                <TextField
                    id="cnpj"
                    label="CNPJ"
                    value={form.data.cnpj}
                    error={errors.cnpj}
                    onChange={(value) => form.setData('cnpj', value)}
                />
                <TextField
                    id="city_code"
                    label="Código IBGE do município"
                    hint="7 dígitos"
                    value={form.data.city_code}
                    error={errors.city_code}
                    onChange={(value) => form.setData('city_code', value)}
                />
                <TextField
                    id="state_registration"
                    label="Inscrição estadual"
                    value={form.data.state_registration}
                    error={errors.state_registration}
                    onChange={(value) =>
                        form.setData('state_registration', value)
                    }
                />
                <TextField
                    id="municipal_registration"
                    label="Inscrição municipal"
                    value={form.data.municipal_registration}
                    error={errors.municipal_registration}
                    onChange={(value) =>
                        form.setData('municipal_registration', value)
                    }
                />
                <TextField
                    id="email"
                    label="E-mail fiscal"
                    type="email"
                    value={form.data.email}
                    error={errors.email}
                    onChange={(value) => form.setData('email', value)}
                />
                <TextField
                    id="phone"
                    label="Telefone"
                    value={form.data.phone}
                    error={errors.phone}
                    onChange={(value) => form.setData('phone', value)}
                />
            </FormGrid>

            <fieldset className="space-y-4 rounded-md border p-4">
                <legend className="px-1 text-sm font-medium">
                    Endereço fiscal
                </legend>
                <FormGrid className="sm:grid-cols-3">
                    <TextField
                        id="address.postal_code"
                        label="CEP"
                        value={form.data.address.postal_code}
                        error={errors['address.postal_code']}
                        onChange={(value) => address('postal_code', value)}
                    />
                    <TextField
                        id="address.street"
                        label="Logradouro"
                        className="sm:col-span-2"
                        value={form.data.address.street}
                        error={errors['address.street']}
                        onChange={(value) => address('street', value)}
                    />
                    <TextField
                        id="address.number"
                        label="Número"
                        value={form.data.address.number}
                        error={errors['address.number']}
                        onChange={(value) => address('number', value)}
                    />
                    <TextField
                        id="address.complement"
                        label="Complemento"
                        value={form.data.address.complement}
                        error={errors['address.complement']}
                        onChange={(value) => address('complement', value)}
                    />
                    <TextField
                        id="address.district"
                        label="Bairro"
                        value={form.data.address.district}
                        error={errors['address.district']}
                        onChange={(value) => address('district', value)}
                    />
                    <TextField
                        id="address.city"
                        label="Cidade"
                        value={form.data.address.city}
                        error={errors['address.city']}
                        onChange={(value) => address('city', value)}
                    />
                    <TextField
                        id="address.state"
                        label="UF"
                        value={form.data.address.state}
                        error={errors['address.state']}
                        onChange={(value) => address('state', value)}
                    />
                </FormGrid>
            </fieldset>

            <div className="flex justify-end">
                <Button disabled={form.processing}>
                    Salvar dados do emitente
                </Button>
            </div>
        </form>
    );
}
