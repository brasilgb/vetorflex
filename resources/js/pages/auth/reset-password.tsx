import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { useEffect } from 'react';
import { KeyRound } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
    invitation?: boolean;
};

export default function ResetPassword({
    token,
    email,
    passwordRules,
    invitation = false,
}: Props) {
    useEffect(() => {
        if (!invitation) {
            return;
        }

        setLayoutProps({
            title: 'Aceite o convite',
            description:
                'Você foi indicado como responsável por uma empresa no VetorFlex. Crie sua senha para acessar.',
            aside: {
                title: 'Sua equipe já está esperando por você.',
                points: [
                    'A empresa e as aplicações já foram preparadas',
                    'Depois de entrar, convide quem trabalha com você',
                    'Permissões individuais por pessoa',
                ],
            },
        });
    }, [invitation]);

    return (
        <>
            <Head title={invitation ? 'Aceitar convite' : 'Nova senha'} />

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="email">E-mail</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="email"
                                value={email}
                                className="h-11 bg-muted"
                                readOnly
                            />
                            <InputError message={errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password">
                                {invitation ? 'Crie sua senha' : 'Nova senha'}
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="new-password"
                                autoFocus
                                className="h-11"
                                passwordrules={passwordRules}
                                aria-invalid={
                                    errors.password ? true : undefined
                                }
                            />
                            <InputError message={errors.password} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Confirme a senha
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                className="h-11"
                                passwordrules={passwordRules}
                            />
                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>
                        <Button
                            type="submit"
                            size="lg"
                            className="h-11 w-full text-base"
                            disabled={processing}
                            data-test="reset-password-button"
                        >
                            {processing ? (
                                <Spinner />
                            ) : (
                                <KeyRound aria-hidden="true" />
                            )}
                            {invitation
                                ? 'Criar senha e acessar'
                                : 'Salvar nova senha'}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Criar nova senha',
    description:
        'Escolha uma senha forte, que você não use em outros serviços.',
};
