import { Link } from '@inertiajs/react';
import VetorflexLogo from '@/components/brand/vetorflex-logo';
import { home, login, register } from '@/routes';
import { privacy, terms } from '@/routes/legal';
import type { CommercialContact } from '@/types';

/** Rodapé institucional da ABrasilSistemas, comum às páginas públicas. */
export default function PublicFooter({
    contact,
}: {
    contact: CommercialContact;
}) {
    return (
        <footer className="brand-gradient text-slate-300">
            <div className="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-[1.4fr_1fr_1fr]">
                <div className="space-y-4">
                    <VetorflexLogo tone="dark" />
                    <p className="max-w-sm text-sm leading-relaxed">
                        Gestão modular para pequenos negócios: escolha as
                        aplicações de que a empresa precisa e amplie quando
                        crescer.
                    </p>
                    <p className="text-sm">
                        Um produto{' '}
                        <strong className="font-semibold text-white">
                            {contact.company}
                        </strong>
                        .
                    </p>
                </div>
                <nav aria-label="Produto" className="space-y-3 text-sm">
                    <p className="font-display font-semibold text-white">
                        Produto
                    </p>
                    <ul className="space-y-2">
                        <li>
                            <a
                                className="hover:text-white"
                                href={`${home.url()}#aplicacoes`}
                            >
                                Aplicações
                            </a>
                        </li>
                        <li>
                            <a
                                className="hover:text-white"
                                href={`${home.url()}#monte`}
                            >
                                Monte seu VetorFlex
                            </a>
                        </li>
                        <li>
                            <a
                                className="hover:text-white"
                                href={`${home.url()}#perguntas`}
                            >
                                Perguntas frequentes
                            </a>
                        </li>
                        <li>
                            <Link
                                className="hover:text-white"
                                href={register()}
                            >
                                Começar grátis
                            </Link>
                        </li>
                        <li>
                            <Link className="hover:text-white" href={login()}>
                                Entrar
                            </Link>
                        </li>
                    </ul>
                </nav>
                <nav aria-label="Institucional" className="space-y-3 text-sm">
                    <p className="font-display font-semibold text-white">
                        Institucional
                    </p>
                    <ul className="space-y-2">
                        <li>
                            <a
                                className="hover:text-white"
                                href={`${home.url()}#contato`}
                            >
                                Contato comercial
                            </a>
                        </li>
                        {contact.email && (
                            <li>
                                <a
                                    className="break-all hover:text-white"
                                    href={`mailto:${contact.email}`}
                                >
                                    {contact.email}
                                </a>
                            </li>
                        )}
                        <li>
                            <Link className="hover:text-white" href={privacy()}>
                                Política de privacidade
                            </Link>
                        </li>
                        <li>
                            <Link className="hover:text-white" href={terms()}>
                                Termos de uso
                            </Link>
                        </li>
                    </ul>
                </nav>
            </div>
            <div className="border-t border-white/10">
                <p className="mx-auto max-w-7xl px-4 py-5 text-xs text-slate-400 sm:px-6">
                    © {new Date().getFullYear()} {contact.company}. Todos os
                    direitos reservados.
                </p>
            </div>
        </footer>
    );
}
