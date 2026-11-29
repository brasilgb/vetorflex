import { Form, Head } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

/** Confirmação de senha antes de uma ação sensível (rota do Fortify). */
export default function ConfirmPassword() {
    return (
        <>
            <Head title="Confirmar senha" />
            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="password">Senha atual</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoFocus
                                autoComplete="current-password"
                                className="h-11"
                                aria-invalid={
                                    errors.password ? true : undefined
                                }
                            />
                            <InputError message={errors.password} />
                        </div>
                        <Button
                            size="lg"
                            className="h-11 w-full text-base"
                            disabled={processing}
                        >
                            {processing ? (
                                <Spinner />
                            ) : (
                                <ShieldCheck aria-hidden="true" />
                            )}
                            Confirmar
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Confirme sua senha',
    description:
        'Por segurança, digite sua senha para continuar nesta área protegida.',
};
