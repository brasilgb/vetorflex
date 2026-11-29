import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import {
    ArrowRight,
    Building2,
    CircleAlert,
    Loader2,
    LogOut,
    PauseCircle,
    ShieldCheck,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { dashboard, home, logout } from '@/routes';
import { update as selectCompany } from '@/routes/active-company';
import { home as rootAdminHome } from '@/routes/root-admin';

/**
 * Acesso sem empresa ativa: escolha da empresa (mais de uma), empresa suspensa, conta sem vínculo ou cadastro cuja
 * criação do ambiente ainda não terminou. Sempre a partir de dados do servidor.
 */
export default function SelectCompany({
    companies,
    suspended,
    pendingSignup,
    isRootAdmin,
}: {
    companies: { id: number; name: string }[];
    suspended: string[];
    pendingSignup: boolean;
    isRootAdmin: boolean;
}) {
    const [choosing, setChoosing] = useState<number | null>(null);
    const onlySuspended =
        companies.length === 0 && suspended.length > 0 && !pendingSignup;

    useEffect(() => {
        if (onlySuspended) {
            setLayoutProps({
                title: 'Empresa suspensa',
                description:
                    'O acesso a esta empresa está temporariamente suspenso pela administração da plataforma.',
            });
        } else if (companies.length === 0 && !pendingSignup) {
            setLayoutProps({
                title: isRootAdmin
                    ? 'Administração da plataforma'
                    : 'Nenhuma empresa vinculada',
                description: isRootAdmin
                    ? 'Sua conta administra o VetorFlex.'
                    : 'Sua conta ainda não participa de nenhuma empresa.',
            });
        } else if (pendingSignup && companies.length === 0) {
            setLayoutProps({
                title: 'Preparando sua empresa',
                description:
                    'Estamos terminando de criar o ambiente com as aplicações escolhidas.',
            });
        }
    }, [onlySuspended, companies.length, pendingSignup, isRootAdmin]);

    return (
        <>
            <Head title="Acesso" />

            {pendingSignup && (
                <div
                    role="status"
                    className="space-y-4 rounded-2xl border border-warning/30 bg-warning-soft p-5 text-sm text-warning"
                >
                    <p className="flex items-start gap-2 font-medium">
                        <Loader2
                            className="mt-0.5 size-4 shrink-0 animate-spin"
                            aria-hidden="true"
                        />
                        O ambiente da sua empresa ainda não terminou de ser
                        criado. Nenhum dado foi perdido: tentamos de novo a cada
                        acesso.
                    </p>
                    <Button onClick={() => router.reload()}>
                        Tentar novamente
                    </Button>
                </div>
            )}

            {companies.length > 0 && (
                <ul className="grid min-w-0 gap-3" aria-label="Empresas">
                    {companies.map((company) => (
                        <li key={company.id} className="min-w-0">
                            <button
                                type="button"
                                disabled={choosing !== null}
                                className="group flex w-full min-w-0 items-center gap-4 rounded-2xl border bg-card p-4 text-left shadow-card transition-all hover:border-brand hover:shadow-raised disabled:opacity-60"
                                onClick={() => {
                                    setChoosing(company.id);
                                    router.post(
                                        selectCompany.url(),
                                        { company_id: company.id },
                                        {
                                            onSuccess: () =>
                                                router.visit(dashboard()),
                                            onFinish: () => setChoosing(null),
                                        },
                                    );
                                }}
                            >
                                <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand">
                                    <Building2
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span className="min-w-0 flex-1 truncate font-semibold">
                                    {company.name}
                                </span>
                                {choosing === company.id ? (
                                    <Loader2
                                        className="size-5 animate-spin text-brand"
                                        aria-label="Abrindo"
                                    />
                                ) : (
                                    <ArrowRight
                                        className="size-5 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:text-brand"
                                        aria-hidden="true"
                                    />
                                )}
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            {suspended.length > 0 && (
                <div className="space-y-3 rounded-2xl border border-warning/30 bg-warning-soft p-5 text-sm text-warning">
                    <p className="flex items-start gap-2 font-semibold">
                        <PauseCircle
                            className="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        {suspended.length === 1
                            ? `A empresa ${suspended[0]} está suspensa.`
                            : `Empresas suspensas: ${suspended.join(', ')}.`}
                    </p>
                    <p>
                        Os dados estão preservados. Para entender o motivo ou
                        reativar o acesso, fale com o responsável pela empresa
                        ou com a equipe comercial do VetorFlex.
                    </p>
                    <Button variant="outline" asChild>
                        <a href={`${home.url()}#contato`}>Falar com a equipe</a>
                    </Button>
                </div>
            )}

            {companies.length === 0 &&
                suspended.length === 0 &&
                !pendingSignup && (
                    <div className="space-y-3 rounded-2xl border bg-card p-5 text-sm shadow-card">
                        {isRootAdmin ? (
                            <>
                                <p className="flex items-start gap-2">
                                    <ShieldCheck
                                        className="mt-0.5 size-5 shrink-0 text-brand"
                                        aria-hidden="true"
                                    />
                                    Use o RootAdmin para gerenciar empresas,
                                    aplicações e provedores.
                                </p>
                                <Button asChild>
                                    <Link href={rootAdminHome()}>
                                        Ir para o RootAdmin
                                        <ArrowRight aria-hidden="true" />
                                    </Link>
                                </Button>
                            </>
                        ) : (
                            <p className="flex items-start gap-2 text-muted-foreground">
                                <CircleAlert
                                    className="mt-0.5 size-5 shrink-0 text-warning"
                                    aria-hidden="true"
                                />
                                Peça ao responsável pela empresa para incluir
                                você na equipe. Se você quer usar o VetorFlex na
                                sua própria empresa, saia e faça um novo
                                cadastro.
                            </p>
                        )}
                    </div>
                )}

            {isRootAdmin && companies.length > 0 && (
                <Button variant="outline" asChild className="w-full">
                    <Link href={rootAdminHome()}>Ir para o RootAdmin</Link>
                </Button>
            )}

            <p className="text-center text-sm">
                <Link
                    href={logout()}
                    method="post"
                    as="button"
                    className="inline-flex items-center gap-1.5 font-medium text-muted-foreground hover:text-foreground"
                >
                    <LogOut className="size-4" aria-hidden="true" />
                    Sair da conta
                </Link>
            </p>
        </>
    );
}

SelectCompany.layout = {
    title: 'Escolha a empresa',
    description:
        'Sua conta participa de mais de uma empresa. Qual você vai acessar agora?',
    aside: {
        title: 'Várias empresas, um só acesso.',
        points: [
            'Cada empresa com suas aplicações',
            'Dados e permissões separados',
            'Troque de empresa pelo menu, quando quiser',
        ],
    },
};
