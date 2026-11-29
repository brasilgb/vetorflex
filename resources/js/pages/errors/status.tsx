import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Clock3,
    Compass,
    LockKeyhole,
    RefreshCw,
    ServerCrash,
    Wrench,
} from 'lucide-react';
import VetorflexLogo from '@/components/brand/vetorflex-logo';
import VetorflexMark from '@/components/brand/vetorflex-mark';
import { Button } from '@/components/ui/button';
import { dashboard, home } from '@/routes';

const CONTENT: Record<
    number,
    { icon: typeof Compass; title: string; text: string }
> = {
    403: {
        icon: LockKeyhole,
        title: 'Acesso não autorizado',
        text: 'Sua conta não tem permissão para esta área. Se precisar dela, peça ao responsável pela empresa para liberar o acesso.',
    },
    404: {
        icon: Compass,
        title: 'Página não encontrada',
        text: 'O endereço pode ter mudado ou o item não existe nesta empresa.',
    },
    419: {
        icon: Clock3,
        title: 'Sua sessão expirou',
        text: 'Por segurança, a página ficou aberta tempo demais sem atividade. Atualize e tente de novo.',
    },
    429: {
        icon: Clock3,
        title: 'Muitas tentativas',
        text: 'Recebemos muitas solicitações em pouco tempo. Aguarde alguns instantes e tente novamente.',
    },
    500: {
        icon: ServerCrash,
        title: 'Algo saiu do previsto',
        text: 'Tivemos um problema ao processar sua solicitação. A equipe foi avisada pelos registros do sistema. Tente novamente em instantes.',
    },
    503: {
        icon: Wrench,
        title: 'Estamos em manutenção',
        text: 'O VetorFlex está passando por uma atualização rápida. Seus dados estão seguros. Volte em alguns minutos.',
    },
};

export default function ErrorStatus({ status }: { status: number }) {
    // Erros fora das rotas (404 sem rota, manutenção) chegam sem os dados compartilhados da sessão.
    const signedIn = Boolean(
        (usePage().props as { auth?: { user?: unknown } }).auth?.user,
    );
    const content = CONTENT[status] ?? CONTENT[500];
    const Icon = content.icon;

    return (
        <>
            <Head title={content.title} />
            <div className="brand-grid-light relative flex min-h-svh flex-col overflow-hidden bg-background">
                <VetorflexMark
                    variant="mono"
                    aria-hidden="true"
                    className="pointer-events-none absolute -right-28 -bottom-28 size-[32rem] text-brand/[0.05]"
                />
                <header className="relative px-5 py-5 sm:px-8">
                    <Link href={home()} aria-label="VetorFlex — página inicial">
                        <VetorflexLogo size="sm" />
                    </Link>
                </header>
                <main
                    id="conteudo"
                    className="relative flex flex-1 items-center justify-center px-5 pb-16"
                >
                    <div className="w-full max-w-lg text-center">
                        <span className="mx-auto mb-6 flex size-16 items-center justify-center rounded-2xl bg-ink text-teal-300 shadow-raised">
                            <Icon className="size-8" aria-hidden="true" />
                        </span>
                        <p className="font-display text-sm font-bold tracking-widest text-brand">
                            ERRO {status}
                        </p>
                        <h1 className="mt-2 text-3xl font-extrabold tracking-tight text-balance sm:text-4xl">
                            {content.title}
                        </h1>
                        <p className="mt-4 text-pretty text-muted-foreground">
                            {content.text}
                        </p>
                        <div className="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                            {status === 419 || status === 503 ? (
                                <Button
                                    size="lg"
                                    onClick={() => window.location.reload()}
                                >
                                    <RefreshCw aria-hidden="true" />
                                    Atualizar a página
                                </Button>
                            ) : (
                                <Button size="lg" asChild>
                                    <Link
                                        href={signedIn ? dashboard() : home()}
                                    >
                                        {signedIn
                                            ? 'Ir para o painel'
                                            : 'Ir para a página inicial'}
                                    </Link>
                                </Button>
                            )}
                            <Button
                                size="lg"
                                variant="outline"
                                onClick={() => window.history.back()}
                            >
                                <ArrowLeft aria-hidden="true" />
                                Voltar
                            </Button>
                        </div>
                    </div>
                </main>
            </div>
        </>
    );
}
