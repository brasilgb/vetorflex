import { useForm } from '@inertiajs/react';
import FormField from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { certificate } from '@/routes/fiscal/settings';
import { Notice } from './fields';
import type { ErrorBag, FiscalSettingsData } from './types';

/**
 * Certificado A1: vai direto ao provedor; o VetorFlex guarda só titular e validade. Exige a empresa cadastrada.
 */
export default function CertificatePanel({
    settings,
    onSaved,
}: {
    settings: FiscalSettingsData;
    onSaved: () => void;
}) {
    const { formatDateTime } = useTenant();
    const form = useForm<{ certificate: File | null; password: string }>({
        certificate: null,
        password: '',
    });
    const errors = form.errors as ErrorBag;
    const hasCertificate = settings.certificate_expires_at !== null;

    return (
        <div className="space-y-5">
            <p className="text-sm">
                {settings.certificate_expires_at
                    ? `${settings.certificate_subject ?? 'Certificado A1'} — válido até ${formatDateTime(settings.certificate_expires_at)}${settings.has_valid_certificate ? '' : ' (vencido)'}.`
                    : 'Nenhum certificado enviado.'}
            </p>

            {!settings.is_registered && (
                <Notice>
                    Cadastre a empresa como emissora no provedor (seção
                    Integração, na página) antes de enviar o certificado.
                </Notice>
            )}

            {settings.is_registered && (
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(certificate.url(), {
                            preserveScroll: true,
                            forceFormData: true,
                            onSuccess: () => {
                                form.reset();
                                onSaved();
                            },
                        });
                    }}
                >
                    <FormField
                        id="certificate-file"
                        label="Certificado A1 (.pfx)"
                        hint={
                            hasCertificate
                                ? 'Envie outro para substituir.'
                                : 'O arquivo e a senha não ficam gravados.'
                        }
                        error={errors.certificate}
                    >
                        <Input
                            id="certificate-file"
                            type="file"
                            accept=".pfx,.p12"
                            onChange={(event) =>
                                form.setData(
                                    'certificate',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </FormField>
                    <FormField
                        id="certificate-password"
                        label="Senha do certificado"
                        error={errors.password}
                    >
                        <Input
                            id="certificate-password"
                            type="password"
                            autoComplete="new-password"
                            value={form.data.password}
                            onChange={(event) =>
                                form.setData('password', event.target.value)
                            }
                        />
                    </FormField>
                    <div className="flex justify-end">
                        <Button
                            disabled={
                                form.processing ||
                                form.data.certificate === null
                            }
                        >
                            Enviar certificado
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}
