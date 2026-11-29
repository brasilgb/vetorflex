import { Form, Head, Link } from '@inertiajs/react';
import { Inbox, MailCheck, RefreshCw } from 'lucide-react';
import SignupSteps from '@/components/commercial/signup-steps';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({
    status,
    email,
}: {
    status?: string;
    email?: string | null;
}) {
    return (
        <>
            <Head title="Confirme seu e-mail" />
            <SignupSteps current={4} />

            <div className="space-y-5 rounded-2xl border bg-card p-6 shadow-card">
                <span className="flex size-14 items-center justify-center rounded-2xl bg-brand-soft text-brand">
                    <MailCheck className="size-7" aria-hidden="true" />
                </span>
                <div className="space-y-2">
                    <p className="text-lg font-semibold">
                        Enviamos um link para{' '}
                        <span className="break-all text-brand">
                            {email ?? 'o seu e-mail'}
                        </span>
                    </p>
                    <p className="text-muted-foreground">
                        Abra a mensagem e clique em{' '}
                        <strong>Confirmar e-mail</strong>. O ambiente da sua
                        empresa é criado logo em seguida, com as aplicações
                        escolhidas.
                    </p>
                </div>
                <p className="flex items-start gap-2 text-sm text-muted-foreground">
                    <Inbox
                        className="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    Não encontrou? Confira as pastas de spam e de promoções.
                </p>
            </div>

            {status === 'verification-link-sent' && (
                <p
                    role="status"
                    className="rounded-xl bg-brand-soft p-4 text-sm font-medium text-brand"
                >
                    Um novo link de confirmação foi enviado.
                </p>
            )}

            <Form {...send.form()} className="grid gap-3">
                {({ processing }) => (
                    <Button
                        disabled={processing}
                        variant="outline"
                        size="lg"
                        className="h-11 w-full"
                    >
                        {processing ? (
                            <Spinner />
                        ) : (
                            <RefreshCw aria-hidden="true" />
                        )}
                        Reenviar e-mail de confirmação
                    </Button>
                )}
            </Form>

            <p className="text-center text-sm text-muted-foreground">
                E-mail errado?{' '}
                <Link
                    href={logout()}
                    method="post"
                    as="button"
                    className="font-medium text-brand underline underline-offset-4"
                >
                    Sair e cadastrar de novo
                </Link>
            </p>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Confirme seu e-mail',
    description: 'Último passo para acessar o seu VetorFlex.',
    wide: true,
    aside: {
        title: 'Tudo pronto do nosso lado.',
        points: [
            'Confirme o e-mail para ativar a conta',
            'A empresa é criada automaticamente',
            'Depois, é só abrir o painel e começar',
        ],
    },
};
