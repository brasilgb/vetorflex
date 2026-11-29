import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    DatabaseBackup,
    Eye,
    Mail,
    MessageCircle,
    PenOff,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { dashboard, home } from '@/routes';
import type { SubscriptionSummary } from '@/types';

/** Período de teste encerrado: dados preservados e consultáveis, gravação bloqueada até a contratação. */
export default function TrialEnded({
    company,
    subscription,
    applications,
    contact,
}: {
    company: { name: string; timezone: string };
    subscription: SubscriptionSummary;
    applications: string[];
    contact: { email: string | null; whatsapp: string | null };
}) {
    const endedAt = subscription.trial_ends_at
        ? new Date(subscription.trial_ends_at).toLocaleDateString('pt-BR', {
              timeZone: company.timezone,
          })
        : null;

    return (
        <>
            <Head title="Período de teste encerrado" />

            <div className="rounded-2xl border bg-card p-5 shadow-card">
                <p className="text-sm text-muted-foreground">Empresa</p>
                <p className="text-lg font-semibold">{company.name}</p>
                {endedAt && (
                    <p className="mt-1 text-sm text-muted-foreground">
                        Teste encerrado em {endedAt}
                    </p>
                )}
                {applications.length > 0 && (
                    <p className="mt-3 text-sm">
                        Aplicações: {applications.join(', ')}.
                    </p>
                )}
            </div>

            <ul className="grid gap-3 text-sm sm:grid-cols-3">
                {[
                    {
                        icon: DatabaseBackup,
                        title: 'Dados guardados',
                        text: 'Nada foi apagado.',
                    },
                    {
                        icon: Eye,
                        title: 'Consulta liberada',
                        text: 'Veja registros e relatórios.',
                    },
                    {
                        icon: PenOff,
                        title: 'Gravação pausada',
                        text: 'Novas operações após contratar.',
                    },
                ].map((item) => (
                    <li
                        key={item.title}
                        className="rounded-xl border bg-card p-4"
                    >
                        <item.icon
                            className="mb-2 size-5 text-brand"
                            aria-hidden="true"
                        />
                        <p className="font-semibold">{item.title}</p>
                        <p className="text-muted-foreground">{item.text}</p>
                    </li>
                ))}
            </ul>

            <div className="space-y-3">
                <Button asChild size="lg" className="h-11 w-full">
                    <a href={`${home.url()}#contato`}>
                        Falar com a equipe e contratar
                        <ArrowRight aria-hidden="true" />
                    </a>
                </Button>
                {(contact.email || contact.whatsapp) && (
                    <div className="flex flex-wrap justify-center gap-x-5 gap-y-2 text-sm">
                        {contact.email && (
                            <a
                                href={`mailto:${contact.email}`}
                                className="inline-flex items-center gap-1.5 font-medium text-brand"
                            >
                                <Mail className="size-4" aria-hidden="true" />
                                {contact.email}
                            </a>
                        )}
                        {contact.whatsapp && (
                            <a
                                href={`https://wa.me/${contact.whatsapp.replace(/\D/g, '')}`}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1.5 font-medium text-brand"
                            >
                                <MessageCircle
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                WhatsApp
                            </a>
                        )}
                    </div>
                )}
                <Button asChild variant="outline" size="lg" className="w-full">
                    <Link href={dashboard()}>Consultar meus dados</Link>
                </Button>
            </div>
            <p className="text-center text-xs text-muted-foreground">
                Nenhuma cobrança é feita automaticamente.
            </p>
        </>
    );
}

TrialEnded.layout = {
    title: 'Seu período de teste terminou',
    description:
        'Obrigado por experimentar o VetorFlex. Contrate para continuar registrando operações.',
    aside: {
        title: 'Seus dados continuam aqui, esperando por você.',
        points: [
            'Consulta liberada a qualquer momento',
            'Contrate só as aplicações que usou',
            'Sem cobrança automática',
        ],
    },
};
