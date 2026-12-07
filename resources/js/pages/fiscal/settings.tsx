import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FiscalChecklist from '@/components/fiscal/fiscal-checklist';
import { fiscalBreadcrumb } from '@/components/fiscal/fiscal-nav';
import CategorySections, {
    type FiscalSection,
} from '@/components/fiscal/settings/category-sections';
import CertificatePanel from '@/components/fiscal/settings/certificate-panel';
import EmitterForm from '@/components/fiscal/settings/emitter-form';
import GoodsForm from '@/components/fiscal/settings/goods-form';
import IbsCbsForm from '@/components/fiscal/settings/ibs-cbs-form';
import ModalitiesForm from '@/components/fiscal/settings/modalities-form';
import NfseForm from '@/components/fiscal/settings/nfse-form';
import TaxForm from '@/components/fiscal/settings/tax-form';
import type {
    FiscalCategory,
    FiscalPlatform,
    FiscalSettingsData,
} from '@/components/fiscal/settings/types';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { settings as settingsRoute } from '@/routes/fiscal';
import {
    register,
    responsible as responsibleRoute,
} from '@/routes/fiscal/settings';
import type { FiscalChecklistStep, FiscalReadiness, Option } from '@/types';

/** Âncoras do roteiro (checklist) para a categoria ou seção da página que resolve cada etapa. */
const CHECKLIST_ANCHORS: Record<string, string> = {
    emitente: 'category-emitter',
    emissao: 'category-modalities',
    certificado: 'category-certificate',
    tributacao: 'category-tax',
    'ibs-cbs': 'category-ibs_cbs',
    nfse: 'category-nfse',
    nfce: 'category-sefaz',
    credenciamento: 'category-sefaz',
    integracao: 'integracao',
};

export default function FiscalSettings({
    settings,
    types,
    platform,
    readiness,
    checklist,
    categories,
    responsible,
    taxRegimes,
    taxationTypes,
}: {
    settings: FiscalSettingsData;
    types: Option[];
    platform: FiscalPlatform;
    readiness: FiscalReadiness[];
    checklist: FiscalChecklistStep[];
    categories: FiscalCategory[];
    responsible: {
        name: string | null;
        is_me: boolean;
        email_verified: boolean;
        identity_verified_at: string | null;
        my_email_verified: boolean;
    };
    taxRegimes: Option[];
    taxationTypes: Option[];
}) {
    const { formatDateTime } = useTenant();

    const renderers: Partial<Record<string, (close: () => void) => ReactNode>> =
        {
            emitter: (close) => (
                <EmitterForm settings={settings} onSaved={close} />
            ),
            modalities: (close) => (
                <ModalitiesForm
                    settings={settings}
                    platform={platform}
                    types={types}
                    onSaved={close}
                />
            ),
            certificate: (close) => (
                <CertificatePanel settings={settings} onSaved={close} />
            ),
            tax: (close) => (
                <TaxForm
                    settings={settings}
                    taxRegimes={taxRegimes}
                    onSaved={close}
                />
            ),
            ibs_cbs: (close) => (
                <IbsCbsForm settings={settings} onSaved={close} />
            ),
            nfse: (close) => (
                <NfseForm
                    settings={settings}
                    taxationTypes={taxationTypes}
                    onSaved={close}
                />
            ),
            sefaz: (close) => <GoodsForm settings={settings} onSaved={close} />,
        };

    const sections: FiscalSection[] = categories.flatMap((category) => {
        const render = renderers[category.key];

        return render ? [{ ...category, render }] : [];
    });

    const pageChecklist = checklist.map((step) => ({
        ...step,
        anchor: step.anchor ? (CHECKLIST_ANCHORS[step.anchor] ?? null) : null,
    }));

    return (
        <>
            <Head title="Configurações fiscais" />
            <div className="space-y-8 p-4 md:p-6">
                <Heading
                    variant="small"
                    title="Configurações fiscais"
                    description="Cada categoria é editada separadamente. Os códigos fiscais devem ser conferidos pelo contador: nada é preenchido por aproximação."
                />

                {!platform.available && (
                    <p className="rounded-lg border border-amber-500/50 p-3 text-sm">
                        A emissão fiscal ainda não foi disponibilizada pela
                        plataforma (ação da ABrasil). Você pode preparar a
                        configuração desde já.
                    </p>
                )}

                <FiscalChecklist steps={pageChecklist} />

                <section
                    aria-label="Situação por documento"
                    className="grid gap-3 md:grid-cols-3"
                >
                    {readiness.map((item) => (
                        <div
                            key={item.type}
                            className="rounded-lg border p-3 text-sm"
                        >
                            <p className="font-medium">{item.label}</p>
                            {item.blockers.length === 0 ? (
                                <p className="text-emerald-700 dark:text-emerald-400">
                                    Pronto para emitir.
                                </p>
                            ) : (
                                <ul className="list-disc pl-4 text-muted-foreground">
                                    {item.blockers.map((blocker) => (
                                        <li key={blocker}>{blocker}</li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    ))}
                </section>

                <section aria-label="Categorias da configuração fiscal">
                    <h2 className="mb-3 text-lg font-medium">Configuração</h2>
                    <CategorySections sections={sections} />
                </section>

                <section
                    id="integracao"
                    aria-label="Provedor fiscal"
                    className="scroll-mt-20 space-y-3 rounded-lg border p-4"
                >
                    <h3 className="font-medium">
                        Cadastro no provedor{' '}
                        {platform.provider ? `(${platform.provider})` : ''}
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        {settings.is_registered
                            ? `Empresa cadastrada como emissora${settings.registered_at ? ` em ${formatDateTime(settings.registered_at)}` : ''}. Revise a configuração nas categorias e cadastre de novo para atualizar os dados no provedor.`
                            : 'Revise os dados do emitente e confirme as categorias antes de cadastrar a empresa como emissora.'}
                    </p>
                    {settings.registration_error && (
                        <p className="text-sm text-destructive">
                            {settings.registration_error}
                        </p>
                    )}
                    <Button
                        variant="outline"
                        disabled={!platform.available}
                        onClick={() =>
                            router.post(
                                register.url(),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        {settings.is_registered
                            ? 'Atualizar cadastro no provedor'
                            : 'Cadastrar empresa no provedor'}
                    </Button>
                    {!platform.available && (
                        <p className="text-xs text-muted-foreground">
                            Depende da plataforma: o cadastro fica disponível
                            quando a ABrasil liberar a emissão.
                        </p>
                    )}
                </section>

                <section
                    id="responsavel"
                    aria-label="Responsável pela emissão"
                    className="scroll-mt-20 space-y-2 rounded-lg border p-4"
                >
                    <h3 className="font-medium">Responsável pela emissão</h3>
                    <p className="text-sm text-muted-foreground">
                        Para liberar a produção, a plataforma confere a
                        identidade de quem responde pela emissão fiscal da
                        empresa. O e-mail do responsável precisa estar
                        confirmado.
                    </p>
                    <p className="text-sm">
                        {responsible.name
                            ? `${responsible.name}${responsible.is_me ? ' (você)' : ''}: e-mail ${responsible.email_verified ? 'confirmado' : 'aguardando confirmação'}; identidade ${responsible.identity_verified_at ? `conferida em ${formatDateTime(responsible.identity_verified_at)}` : 'ainda não conferida pela plataforma'}.`
                            : 'Nenhum responsável indicado.'}
                    </p>
                    {(!responsible.is_me || !responsible.my_email_verified) && (
                        <Button
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    responsibleRoute.url(),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {responsible.is_me
                                ? 'Reenviar e-mail de confirmação'
                                : 'Sou o responsável pela emissão'}
                        </Button>
                    )}
                </section>
            </div>
        </>
    );
}

FiscalSettings.layout = {
    breadcrumbs: [
        fiscalBreadcrumb,
        { title: 'Configurações', href: settingsRoute() },
    ],
};
