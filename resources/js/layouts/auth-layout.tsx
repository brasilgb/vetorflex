import { Link } from '@inertiajs/react';
import { ArrowLeft, CircleCheck } from 'lucide-react';
import ModulesIllustration from '@/components/brand/modules-illustration';
import VetorflexLogo from '@/components/brand/vetorflex-logo';
import { cn } from '@/lib/utils';
import { home } from '@/routes';

/**
 * Layout próprio das telas públicas de acesso (login, cadastro, senha, verificação, convite, seleção de empresa,
 * estados da conta). Desktop: área institucional + formulário. Celular: o formulário vem primeiro.
 * `wide` dá espaço à jornada de cadastro sem rolagem excessiva no desktop.
 */
export default function AuthLayout({
    title = '',
    description = '',
    wide = false,
    aside,
    children,
}: {
    title?: string;
    description?: string;
    wide?: boolean;
    aside?: { title: string; points?: string[] };
    children: React.ReactNode;
}) {
    const panel = aside ?? {
        title: 'Sua empresa. Suas aplicações. Seu jeito de trabalhar.',
        points: [
            'Contrate só o que a empresa usa',
            'Inclua aplicações quando crescer',
            'Dados de cada empresa isolados e protegidos',
        ],
    };

    return (
        <div
            className={cn(
                'grid min-h-svh bg-background',
                wide
                    ? 'lg:grid-cols-[minmax(0,22rem)_1fr] xl:grid-cols-[minmax(0,26rem)_1fr]'
                    : 'lg:grid-cols-2',
            )}
        >
            <aside className="brand-gradient relative hidden overflow-hidden text-white lg:flex lg:flex-col">
                <div
                    aria-hidden="true"
                    className="brand-grid absolute inset-0 [mask-image:radial-gradient(70%_60%_at_50%_45%,black,transparent)]"
                />
                <div className="relative flex flex-1 flex-col justify-between gap-10 p-10 xl:p-12">
                    <Link
                        href={home()}
                        className="self-start rounded-md"
                        aria-label="VetorFlex — página inicial"
                    >
                        <VetorflexLogo tone="dark" />
                    </Link>
                    {!wide && (
                        <ModulesIllustration className="mx-auto max-w-[18rem] xl:max-w-xs" />
                    )}
                    <div className="space-y-5">
                        <p
                            className={cn(
                                'font-display leading-tight font-bold text-balance',
                                wide ? 'text-2xl' : 'text-3xl',
                            )}
                        >
                            {panel.title}
                        </p>
                        {panel.points && (
                            <ul className="space-y-2.5 text-sm text-slate-300">
                                {panel.points.map((item) => (
                                    <li
                                        key={item}
                                        className="flex items-center gap-2.5"
                                    >
                                        <CircleCheck
                                            className="size-4 shrink-0 text-teal-300"
                                            aria-hidden="true"
                                        />
                                        {item}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="text-xs text-slate-400">
                            Um produto ABrasilSistemas.
                        </p>
                    </div>
                </div>
            </aside>

            <div className="flex min-h-svh min-w-0 flex-col">
                <header className="flex items-center justify-between gap-4 px-5 py-4 sm:px-8">
                    <Link
                        href={home()}
                        className="rounded-md lg:invisible"
                        aria-label="VetorFlex — página inicial"
                    >
                        <VetorflexLogo size="sm" />
                    </Link>
                    <Link
                        href={home()}
                        className="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-sm font-medium text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Voltar ao site
                    </Link>
                </header>
                <main
                    id="conteudo"
                    className="flex flex-1 items-start justify-center px-5 pt-4 pb-10 sm:items-center sm:px-8"
                >
                    <div
                        className={cn(
                            'w-full min-w-0 space-y-7',
                            wide ? 'max-w-4xl' : 'max-w-md',
                        )}
                    >
                        <div className="space-y-2">
                            <h1 className="text-2xl font-bold tracking-tight text-balance sm:text-3xl">
                                {title}
                            </h1>
                            {description && (
                                <p className="text-pretty text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                        {children}
                    </div>
                </main>
                <footer className="px-5 pb-5 text-center text-xs text-muted-foreground sm:px-8">
                    © {new Date().getFullYear()} ABrasilSistemas · VetorFlex
                </footer>
            </div>
        </div>
    );
}
