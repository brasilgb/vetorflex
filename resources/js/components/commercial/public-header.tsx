import { Link, usePage } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import VetorflexLogo from '@/components/brand/vetorflex-logo';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, register } from '@/routes';

export const PUBLIC_NAV = [
    { label: 'Início', hash: '' },
    { label: 'Aplicações', hash: '#aplicacoes' },
    { label: 'Como funciona', hash: '#como-funciona' },
    { label: 'Benefícios', hash: '#beneficios' },
    { label: 'Perguntas frequentes', hash: '#perguntas' },
] as const;

/**
 * Cabeçalho das páginas públicas. Na página inicial os itens rolam até a seção; nas demais, voltam à página inicial
 * na seção correspondente. Em telas pequenas, menu próprio com foco e fechamento por Esc.
 */
export default function PublicHeader({ onHome = false }: { onHome?: boolean }) {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);
    const [scrolled, setScrolled] = useState(false);

    useEffect(() => {
        const onScroll = () => setScrolled(window.scrollY > 8);
        const onKey = (event: KeyboardEvent) =>
            event.key === 'Escape' && setOpen(false);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('keydown', onKey);

        return () => {
            window.removeEventListener('scroll', onScroll);
            window.removeEventListener('keydown', onKey);
        };
    }, []);

    const hrefOf = (hash: string) =>
        onHome ? hash || '#inicio' : `${home.url()}${hash}`;

    return (
        <header
            className={`sticky top-0 z-40 border-b transition-colors ${scrolled || open ? 'border-border bg-background/90 backdrop-blur-md' : 'border-transparent bg-background/70 backdrop-blur-sm'}`}
        >
            <a
                href="#conteudo"
                className="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-card focus:px-3 focus:py-2 focus:shadow-raised"
            >
                Ir para o conteúdo
            </a>
            <div className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
                <Link href={home()} aria-label="VetorFlex — página inicial">
                    <VetorflexLogo size="sm" />
                </Link>
                <nav
                    aria-label="Principal"
                    className="hidden items-center gap-1 lg:flex"
                >
                    {PUBLIC_NAV.map((item) => (
                        <a
                            key={item.label}
                            href={hrefOf(item.hash)}
                            className="rounded-md px-3 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                        >
                            {item.label}
                        </a>
                    ))}
                </nav>
                <div className="hidden items-center gap-2 lg:flex">
                    {auth.user ? (
                        <Button asChild>
                            <Link href={dashboard()}>Ir para o painel</Link>
                        </Button>
                    ) : (
                        <>
                            <Button variant="ghost" asChild>
                                <Link href={login()}>Entrar</Link>
                            </Button>
                            <Button asChild className="shadow-glow">
                                <Link href={register()}>Começar grátis</Link>
                            </Button>
                        </>
                    )}
                </div>
                <Button
                    variant="ghost"
                    size="icon"
                    className="lg:hidden"
                    aria-label={open ? 'Fechar menu' : 'Abrir menu'}
                    aria-expanded={open}
                    aria-controls="menu-publico"
                    onClick={() => setOpen((value) => !value)}
                >
                    {open ? <X /> : <Menu />}
                </Button>
            </div>
            {open && (
                <nav
                    id="menu-publico"
                    aria-label="Menu"
                    className="border-t bg-background px-4 pt-2 pb-5 shadow-raised lg:hidden"
                >
                    <ul className="grid gap-1">
                        {PUBLIC_NAV.map((item) => (
                            <li key={item.label}>
                                <a
                                    href={hrefOf(item.hash)}
                                    className="block rounded-md px-3 py-3 text-base font-medium hover:bg-accent"
                                    onClick={() => setOpen(false)}
                                >
                                    {item.label}
                                </a>
                            </li>
                        ))}
                    </ul>
                    <div className="mt-3 grid grid-cols-2 gap-2">
                        {auth.user ? (
                            <Button asChild className="col-span-2">
                                <Link href={dashboard()}>Ir para o painel</Link>
                            </Button>
                        ) : (
                            <>
                                <Button variant="outline" asChild>
                                    <Link href={login()}>Entrar</Link>
                                </Button>
                                <Button asChild>
                                    <Link href={register()}>
                                        Começar grátis
                                    </Link>
                                </Button>
                            </>
                        )}
                    </div>
                </nav>
            )}
        </header>
    );
}
