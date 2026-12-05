import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import CheckboxField from '@/components/checkbox-field';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import NativeSelect from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { home } from '@/routes/root-admin';
import { index as companiesIndex } from '@/routes/root-admin/companies';
import { index } from '@/routes/root-admin/fiscal';
import {
    access,
    block,
    identity,
    release,
} from '@/routes/root-admin/fiscal/companies';
import { test, update, webhook } from '@/routes/root-admin/fiscal/providers';
import type { Option } from '@/types';

type Provider = {
    id: number;
    identifier: string;
    name: string;
    is_available: boolean;
    document_types: string[];
    environment: string;
    has_owner_key: boolean;
    has_webhook_secret: boolean;
    webhook_registered_at: string | null;
    webhook_url: string;
    last_error: string | null;
    capabilities: Record<string, boolean | string[]>;
};

type CompanySetting = {
    id: number;
    company_id: number;
    company: string | null;
    environment: string;
    is_registered: boolean;
    registration_error: string | null;
    certificate_expires_at: string | null;
    certificate: 'missing' | 'expired' | 'expiring' | 'valid';
    certificate_days: number | null;
    tax_settings_confirmed: boolean;
    tax_regime: string | null;
    ibs_cbs_mode: string | null;
    production_released_at: string | null;
    production_released_by: string | null;
    allowed_types: string[] | null;
    released_types: string[];
    blocked_at: string | null;
    block_reason: string | null;
    responsible: {
        name: string;
        email: string;
        email_verified: boolean;
    } | null;
    identity_verified_at: string | null;
    identity_verified_by: string | null;
    documents: number;
    pending: number;
    stale: number;
    rejected: number;
    authorized_production: number;
    homologated_types: string[];
    types: {
        type: string;
        label: string;
        allowed: boolean;
        enabled: boolean;
        released: boolean;
        blockers: string[];
        release_requirements: string[];
    }[];
};

type ProcessStatus = {
    last_beat: string | null;
    minutes: number | null;
    healthy: boolean;
};

const certificateLabel = (company: CompanySetting) =>
    ({
        missing: 'Não enviado',
        expired: 'Vencido',
        expiring: `Vence em ${company.certificate_days} dia(s)`,
        valid: `Válido (${company.certificate_days} dias)`,
    })[company.certificate];

function CompanyCard({ company }: { company: CompanySetting }) {
    const { formatDateTime } = useTenant();
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | null>(null);
    const patch = (url: string, data: Record<string, unknown>) =>
        router.patch(url, data as never, {
            preserveScroll: true,
            onStart: () => setError(null),
            onError: (errors) => setError(Object.values(errors)[0] ?? null),
            onSuccess: () => setReason(''),
        });
    const toggleRelease = (type: string, released: boolean) =>
        patch(release.url(company.id), {
            released_types: released
                ? company.released_types.filter((value) => value !== type)
                : [...company.released_types, type],
        });
    const toggleAllowed = (type: string, allowed: boolean) => {
        const current =
            company.allowed_types ?? company.types.map((item) => item.type);

        patch(access.url(company.id), {
            all: false,
            allowed_types: allowed
                ? current.filter((value) => value !== type)
                : [...current, type],
        });
    };

    return (
        <article className="space-y-4 rounded-lg border p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h4 className="font-medium">{company.company}</h4>
                    <p className="text-sm text-muted-foreground">
                        {company.environment === 'production'
                            ? 'Produção'
                            : 'Homologação'}{' '}
                        · {company.documents} documento(s) ·{' '}
                        {company.authorized_production} autorizado(s) em
                        produção
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {company.blocked_at && (
                        <Badge variant="destructive">Emissão bloqueada</Badge>
                    )}
                    {company.certificate !== 'valid' && (
                        <Badge
                            variant="outline"
                            className="border-amber-500 text-amber-700 dark:text-amber-400"
                        >
                            Certificado: {certificateLabel(company)}
                        </Badge>
                    )}
                    {company.stale > 0 && (
                        <Badge
                            variant="outline"
                            className="border-amber-500 text-amber-700 dark:text-amber-400"
                        >
                            {company.stale} parado(s) há mais de 1 h
                        </Badge>
                    )}
                </div>
            </div>

            <dl className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt className="text-muted-foreground">Emissora</dt>
                    <dd>
                        {company.is_registered ? 'Cadastrada' : 'Pendente'}
                        {company.registration_error && (
                            <span className="block text-xs text-destructive">
                                {company.registration_error}
                            </span>
                        )}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Certificado</dt>
                    <dd>
                        {certificateLabel(company)}
                        {company.certificate_expires_at && (
                            <span className="block text-xs text-muted-foreground">
                                até{' '}
                                {formatDateTime(company.certificate_expires_at)}
                            </span>
                        )}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Tributação</dt>
                    <dd>
                        {company.tax_settings_confirmed
                            ? 'Confirmada'
                            : 'Não confirmada'}
                        <span className="block text-xs text-muted-foreground">
                            IBS/CBS:{' '}
                            {company.ibs_cbs_mode === 'send'
                                ? 'informado nas notas'
                                : company.ibs_cbs_mode === 'not_required'
                                  ? 'não exigido (contador)'
                                  : 'não definido'}
                        </span>
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Documentos</dt>
                    <dd>
                        {company.pending} pendente(s) · {company.rejected}{' '}
                        rejeitado(s)
                    </dd>
                </div>
            </dl>

            <div className="space-y-2 rounded-md border p-3 text-sm">
                <p className="font-medium">Responsável pela emissão</p>
                <p className="text-muted-foreground">
                    {company.responsible
                        ? `${company.responsible.name} (${company.responsible.email}) — e-mail ${company.responsible.email_verified ? 'confirmado' : 'não confirmado'}.`
                        : 'Não indicado pela empresa.'}{' '}
                    {company.identity_verified_at
                        ? `Identidade conferida por ${company.identity_verified_by} em ${formatDateTime(company.identity_verified_at)}.`
                        : 'Identidade ainda não conferida.'}
                </p>
                <Button
                    size="sm"
                    variant="outline"
                    className="h-auto py-1.5 text-left whitespace-normal"
                    disabled={
                        !company.identity_verified_at &&
                        !company.responsible?.email_verified
                    }
                    onClick={() =>
                        patch(identity.url(company.id), {
                            verified: !company.identity_verified_at,
                        })
                    }
                >
                    {company.identity_verified_at
                        ? 'Desfazer conferência'
                        : 'Conferi documento e vínculo com o CNPJ'}
                </Button>
            </div>

            <ul className="divide-y rounded-md border text-sm">
                {company.types.map((item) => (
                    <li
                        key={item.type}
                        className="grid gap-2 p-3 sm:grid-cols-[8rem_10rem_10rem_1fr_auto] sm:items-center"
                    >
                        <div className="font-medium">
                            {item.label}
                            {!item.enabled && (
                                <span className="block text-xs font-normal text-muted-foreground">
                                    Não habilitado pela empresa
                                </span>
                            )}
                        </div>
                        <CheckboxField
                            id={`allowed-${company.id}-${item.type}`}
                            label={
                                item.allowed
                                    ? 'Liberado para a empresa'
                                    : 'Não liberado'
                            }
                            checked={item.allowed}
                            onChange={() =>
                                toggleAllowed(item.type, item.allowed)
                            }
                        />
                        <span className="text-muted-foreground">
                            Homologação:{' '}
                            {company.homologated_types.includes(item.type)
                                ? 'autorizada'
                                : 'sem nota autorizada'}
                        </span>
                        <span className="text-xs text-muted-foreground">
                            {item.released
                                ? `Produção liberada${company.production_released_by ? ` por ${company.production_released_by}` : ''}.`
                                : item.release_requirements.length > 0
                                  ? item.release_requirements.join(' ')
                                  : 'Pronta para liberar a produção.'}
                        </span>
                        <Button
                            size="sm"
                            className="justify-self-start"
                            variant={item.released ? 'outline' : 'default'}
                            disabled={
                                !item.released &&
                                item.release_requirements.length > 0
                            }
                            onClick={() =>
                                toggleRelease(item.type, item.released)
                            }
                        >
                            {item.released
                                ? 'Revogar produção'
                                : 'Liberar produção'}
                        </Button>
                    </li>
                ))}
            </ul>

            <div className="flex flex-wrap items-end gap-2 border-t pt-3 text-sm">
                {company.blocked_at ? (
                    <>
                        <p className="flex-1 text-destructive">
                            Bloqueada em {formatDateTime(company.blocked_at)}:{' '}
                            {company.block_reason}
                        </p>
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                patch(block.url(company.id), { blocked: false })
                            }
                        >
                            Desbloquear emissão
                        </Button>
                    </>
                ) : (
                    <>
                        <FormField
                            id={`block-${company.id}`}
                            label="Bloquear emissão (motivo)"
                            className="min-w-60 flex-1"
                        >
                            <Input
                                id={`block-${company.id}`}
                                value={reason}
                                placeholder="Ex.: certificado de outro CNPJ"
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                            />
                        </FormField>
                        <Button
                            size="sm"
                            variant="destructive"
                            disabled={reason.trim().length < 10}
                            onClick={() =>
                                patch(block.url(company.id), {
                                    blocked: true,
                                    reason,
                                })
                            }
                        >
                            Bloquear
                        </Button>
                    </>
                )}
            </div>
            {error && <p className="text-sm text-destructive">{error}</p>}
        </article>
    );
}

function ProviderCard({
    provider,
    types,
}: {
    provider: Provider;
    types: Option[];
}) {
    const { formatDateTime } = useTenant();
    const supported =
        (provider.capabilities.types as string[] | undefined) ?? [];
    const form = useForm({
        is_available: provider.is_available,
        document_types: provider.document_types,
        environment: provider.environment,
        owner_api_key: '',
    });

    return (
        <section className="space-y-4 rounded-lg border p-4">
            <div className="flex flex-wrap items-center gap-2">
                <h3 className="font-medium">{provider.name}</h3>
                <Badge variant={provider.is_available ? 'default' : 'outline'}>
                    {provider.is_available ? 'Disponível' : 'Indisponível'}
                </Badge>
                <Badge variant="outline">
                    {provider.environment === 'production'
                        ? 'Produção'
                        : 'Sandbox'}
                </Badge>
            </div>
            <p className="text-xs text-muted-foreground">
                Capacidades declaradas:{' '}
                {Object.entries(provider.capabilities)
                    .filter(([key, value]) => key !== 'types' && value === true)
                    .map(([key]) => key)
                    .join(', ') || 'nenhuma'}
                . A contingência offline da NFC-e não é oferecida: sem conexão
                com a SEFAZ, a nota não é emitida.
            </p>
            <form
                className="space-y-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.patch(update.url(provider.id), {
                        preserveScroll: true,
                        onSuccess: () => form.setData('owner_api_key', ''),
                    });
                }}
            >
                <CheckboxField
                    id={`${provider.identifier}-available`}
                    label="Disponível para as empresas"
                    checked={form.data.is_available}
                    onChange={(checked) =>
                        form.setData('is_available', checked)
                    }
                />
                <div className="space-y-2">
                    <p className="text-sm font-medium">Documentos liberados</p>
                    {types.map((type) => (
                        <CheckboxField
                            key={type.value}
                            id={`${provider.identifier}-${type.value}`}
                            label={type.label}
                            disabled={!supported.includes(type.value)}
                            checked={form.data.document_types.includes(
                                type.value,
                            )}
                            onChange={(checked) =>
                                form.setData(
                                    'document_types',
                                    checked
                                        ? [
                                              ...form.data.document_types,
                                              type.value,
                                          ]
                                        : form.data.document_types.filter(
                                              (value) => value !== type.value,
                                          ),
                                )
                            }
                        />
                    ))}
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <FormField
                        id={`${provider.identifier}-environment`}
                        label="Conta da plataforma"
                        error={form.errors.environment}
                    >
                        <NativeSelect
                            id={`${provider.identifier}-environment`}
                            value={form.data.environment}
                            onChange={(event) =>
                                form.setData('environment', event.target.value)
                            }
                        >
                            <option value="sandbox">Sandbox (testes)</option>
                            <option value="production">Produção</option>
                        </NativeSelect>
                    </FormField>
                    <FormField
                        id={`${provider.identifier}-key`}
                        label="Chave de API da empresa titular"
                        hint={
                            provider.has_owner_key
                                ? 'Informada. Deixe em branco para manter.'
                                : 'Guardada criptografada; nunca é exibida.'
                        }
                        error={form.errors.owner_api_key}
                    >
                        <Input
                            id={`${provider.identifier}-key`}
                            type="password"
                            autoComplete="new-password"
                            value={form.data.owner_api_key}
                            onChange={(event) =>
                                form.setData(
                                    'owner_api_key',
                                    event.target.value,
                                )
                            }
                        />
                    </FormField>
                </div>
                <Button disabled={form.processing}>Salvar</Button>
            </form>
            <div className="flex flex-wrap items-center gap-2 border-t pt-3 text-sm">
                <Button
                    variant="outline"
                    size="sm"
                    disabled={!provider.has_owner_key}
                    onClick={() =>
                        router.post(
                            test.url(provider.id),
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    Testar conexão
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    disabled={!provider.has_owner_key}
                    onClick={() =>
                        router.post(
                            webhook.url(provider.id),
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    Registrar webhook
                </Button>
                <span className="text-xs break-all text-muted-foreground">
                    {provider.webhook_registered_at
                        ? `Webhook registrado em ${formatDateTime(provider.webhook_registered_at)} (${provider.webhook_url}).`
                        : `Webhook não registrado. Endereço: ${provider.webhook_url}`}
                </span>
            </div>
            {provider.last_error && (
                <p className="text-sm text-destructive">
                    {provider.last_error}
                </p>
            )}
        </section>
    );
}

export default function RootAdminFiscal({
    providers,
    types,
    companies,
    indicators,
    processes,
}: {
    providers: Provider[];
    types: Option[];
    companies: CompanySetting[];
    indicators: {
        authorized_last_30_days: number;
        rejected: number;
        pending: number;
        failed_events: number;
    };
    processes: Record<'scheduler' | 'queue', ProcessStatus>;
}) {
    return (
        <>
            <Head title="Documentos fiscais — plataforma" />
            <div className="space-y-6 p-4 md:p-6">
                <Heading
                    variant="small"
                    title="Documentos fiscais"
                    description="Provedor fiscal da plataforma, documentos liberados e liberação de produção por empresa. Somente contagens; nenhum dado fiscal das empresas."
                />
                <dl className="grid gap-3 sm:grid-cols-4">
                    {[
                        [
                            'Autorizados (30 dias)',
                            indicators.authorized_last_30_days,
                        ],
                        ['Rejeitados/denegados', indicators.rejected],
                        ['Pendentes', indicators.pending],
                        ['Notificações com falha', indicators.failed_events],
                    ].map(([label, value]) => (
                        <div key={label} className="rounded-lg border p-3">
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="text-xl font-semibold">{value}</dd>
                        </div>
                    ))}
                </dl>
                <section
                    aria-label="Processos da plataforma"
                    className="flex flex-wrap gap-3 text-sm"
                >
                    {(
                        [
                            ['scheduler', 'Agendador'],
                            ['queue', 'Worker da fila'],
                        ] as const
                    ).map(([key, label]) => (
                        <p
                            key={key}
                            className={`rounded-lg border px-3 py-2 ${processes[key].healthy ? 'border-emerald-500/50' : 'border-destructive/50 text-destructive'}`}
                        >
                            {label}:{' '}
                            {processes[key].minutes === null
                                ? 'sem sinal (processo não iniciado)'
                                : `último sinal há ${processes[key].minutes} min${processes[key].healthy ? '' : ' — verifique o processo'}`}
                        </p>
                    ))}
                    <p className="self-center text-xs text-muted-foreground">
                        Transmissão, arquivos, notificações e conciliação fiscal
                        dependem dos dois.
                    </p>
                </section>
                {providers.map((provider) => (
                    <ProviderCard
                        key={provider.id}
                        provider={provider}
                        types={types}
                    />
                ))}
                <section className="space-y-3">
                    <div>
                        <h3 className="font-medium">Empresas</h3>
                        <p className="text-sm text-muted-foreground">
                            O módulo é habilitado por empresa em{' '}
                            <Link
                                className="underline underline-offset-4"
                                href={companiesIndex()}
                            >
                                Empresas
                            </Link>
                            . Aqui: documentos liberados, bloqueio, conferência
                            do responsável e produção por tipo, só depois da
                            homologação.
                        </p>
                    </div>
                    {companies.length === 0 && (
                        <p className="rounded-lg border p-6 text-center text-sm text-muted-foreground">
                            Nenhuma empresa configurou a emissão fiscal.
                        </p>
                    )}
                    {companies.map((company) => (
                        <CompanyCard key={company.id} company={company} />
                    ))}
                </section>
            </div>
        </>
    );
}

RootAdminFiscal.layout = {
    breadcrumbs: [
        { title: 'RootAdmin', href: home() },
        { title: 'Documentos fiscais', href: index() },
    ],
};
