import { Form, Head } from '@inertiajs/react';
import { MailCheck, Send } from 'lucide-react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <>
            <Head title="Recuperar senha" />

            {status && (
                <p
                    role="status"
                    className="flex items-start gap-3 rounded-xl bg-brand-soft p-4 text-sm text-brand"
                >
                    <MailCheck
                        className="mt-0.5 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <span>
                        <strong className="block font-semibold">
                            Confira sua caixa de entrada.
                        </strong>
                        {status}
                    </span>
                </p>
            )}

            <Form {...email.form()} className="grid gap-5">
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="email">E-mail da conta</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoComplete="email"
                                inputMode="email"
                                autoFocus
                                className="h-11"
                                placeholder="voce@empresa.com.br"
                                aria-invalid={errors.email ? true : undefined}
                            />
                            <InputError message={errors.email} />
                        </div>
                        <Button
                            size="lg"
                            className="h-11 w-full text-base"
                            disabled={processing}
                            data-test="email-password-reset-link-button"
                        >
                            {processing ? (
                                <Spinner />
                            ) : (
                                <Send aria-hidden="true" />
                            )}
                            Enviar link de redefinição
                        </Button>
                    </>
                )}
            </Form>

            <p className="text-center text-sm text-muted-foreground">
                Lembrou a senha?{' '}
                <TextLink href={login()}>Voltar para o login</TextLink>
            </p>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Recuperar acesso',
    description:
        'Informe o e-mail da sua conta. Enviaremos um link para você criar uma nova senha.',
};
