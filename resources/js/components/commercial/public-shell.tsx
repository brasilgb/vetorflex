import type { ReactNode } from 'react';
import type { CommercialContact } from '@/types';
import PublicFooter from './public-footer';
import PublicHeader from './public-header';
import WhatsappButton from './whatsapp-button';

/** Moldura das páginas públicas institucionais (termos, privacidade), com a mesma identidade da página comercial. */
export default function PublicShell({
    contact,
    children,
}: {
    contact: CommercialContact;
    children: ReactNode;
}) {
    return (
        <div className="min-h-screen bg-background text-foreground">
            <PublicHeader />
            <main id="conteudo" className="brand-grid-light">
                <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6 md:py-16">
                    <article className="rounded-2xl border bg-card p-6 shadow-card sm:p-10">
                        {children}
                    </article>
                </div>
            </main>
            <PublicFooter contact={contact} />
            <WhatsappButton number={contact.whatsapp} />
        </div>
    );
}
