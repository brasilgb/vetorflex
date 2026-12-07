import { router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import CheckboxField from '@/components/checkbox-field';
import FormField from '@/components/form-field';
import Tabs from '@/components/tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import {
    access,
    block,
    identity,
    release,
} from '@/routes/root-admin/fiscal/companies';

export type CompanySetting = {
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

export type SheetTab =
    | 'status'
    | 'emitter'
    | 'types'
    | 'homologation'
    | 'responsible'
    | 'block';

export const certificateLabel = (company: CompanySetting) =>
    ({
        missing: 'Não enviado',
        expired: 'Vencido',
        expiring: `Vence em ${company.certificate_days} dia(s)`,
        valid: `Válido (${company.certificate_days} dias)`,
    })[company.certificate];

const ibsLabel = (mode: string | null) =>
    mode === 'send'
        ? 'Informado nas notas'
        : mode === 'not_required'
          ? 'Não exigido (contador)'
          : 'Não definido';

export function usePatch() {
    const [error, setError] = useState<string | null>(null);
    const patch = (url: string, data: Record<string, unknown>) =>
        router.patch(url, data as never, {
            preserveScroll: true,
            onStart: () => setError(null),
            onError: (errors) => setError(Object.values(errors)[0] ?? null),
        });

    return { error, patch };
}

/* -------------------------------------------------------------------------- */
/* Painel lateral de uma empresa emitente: uma aba por categoria de ação.     */
/* -------------------------------------------------------------------------- */

function StatusTab({ company }: { company: CompanySetting }) {
    const { formatDateTime } = useTenant();

    return (
        <div className="space-y-4 text-sm">
            <dl className="grid gap-3 sm:grid-cols-2">
                <div>
                    <dt className="text-muted-foreground">Emissão</dt>
                    <dd>
                        {company.blocked_at
                            ? `Bloqueada em ${formatDateTime(company.blocked_at)}: ${company.block_reason}`
                            : 'Liberada pela plataforma'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Ambiente</dt>
                    <dd>
                        {company.environment === 'production'
                            ? 'Produção'
                            : 'Homologação'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">
                        Emissora no provedor
                    </dt>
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
                    <dt className="text-muted-foreground">Documentos</dt>
                    <dd>
                        {company.documents} no total ·{' '}
                        {company.authorized_production} autorizado(s) em
                        produção
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Pendências</dt>
                    <dd>
                        {company.pending} pendente(s) · {company.stale}{' '}
                        parado(s) há mais de 1 h · {company.rejected}{' '}
                        rejeitado(s)
                    </dd>
                </div>
            </dl>
        </div>
    );
}

/** Configuração do emitente sem identificadores fiscais (CNPJ, endereço e certificado não são exibidos ao RootAdmin). */
function EmitterTab({ company }: { company: CompanySetting }) {
    return (
        <dl className="grid gap-3 text-sm sm:grid-cols-2">
            <div>
                <dt className="text-muted-foreground">Regime tributário</dt>
                <dd>{company.tax_regime ?? 'Não informado'}</dd>
            </div>
            <div>
                <dt className="text-muted-foreground">Dados tributários</dt>
                <dd>
                    {company.tax_settings_confirmed
                        ? 'Confirmados pelo responsável'
                        : 'Não confirmados'}
                </dd>
            </div>
            <div>
                <dt className="text-muted-foreground">IBS/CBS</dt>
                <dd>{ibsLabel(company.ibs_cbs_mode)}</dd>
            </div>
            <div>
                <dt className="text-muted-foreground">Ambiente</dt>
                <dd>
                    {company.environment === 'production'
                        ? 'Produção'
                        : 'Homologação'}
                </dd>
            </div>
            <p className="text-xs text-muted-foreground sm:col-span-2">
                Os dados cadastrais e os códigos fiscais são de responsabilidade
                da empresa e não são exibidos na administração da plataforma.
            </p>
        </dl>
    );
}

function TypesTab({
    company,
    patch,
}: {
    company: CompanySetting;
    patch: ReturnType<typeof usePatch>['patch'];
}) {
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
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground">
                Modalidades que esta empresa pode emitir. Só o que a plataforma
                liberou aparece para a empresa.
            </p>
            <ul className="divide-y rounded-md border text-sm">
                {company.types.map((item) => (
                    <li
                        key={item.type}
                        className="flex flex-wrap items-center gap-3 p-3"
                    >
                        <CheckboxField
                            id={`allowed-${company.id}-${item.type}`}
                            label={item.label}
                            checked={item.allowed}
                            onChange={() =>
                                toggleAllowed(item.type, item.allowed)
                            }
                        />
                        <span className="text-xs text-muted-foreground">
                            {item.enabled
                                ? 'Habilitada pela empresa'
                                : 'Não habilitada pela empresa'}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function HomologationTab({
    company,
    patch,
}: {
    company: CompanySetting;
    patch: ReturnType<typeof usePatch>['patch'];
}) {
    const toggleRelease = (type: string, released: boolean) =>
        patch(release.url(company.id), {
            released_types: released
                ? company.released_types.filter((value) => value !== type)
                : [...company.released_types, type],
        });

    return (
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground">
                A produção só é liberada depois da homologação acompanhada, com
                o responsável conferido.
            </p>
            <ul className="divide-y rounded-md border text-sm">
                {company.types.map((item) => (
                    <li
                        key={item.type}
                        className="grid gap-2 p-3 sm:grid-cols-[8rem_1fr_auto] sm:items-center"
                    >
                        <div className="font-medium">{item.label}</div>
                        <div className="space-y-1 text-xs text-muted-foreground">
                            <p>
                                Homologação:{' '}
                                {company.homologated_types.includes(item.type)
                                    ? 'autorizada'
                                    : 'sem nota autorizada'}
                            </p>
                            <p>
                                {item.released
                                    ? `Produção liberada${company.production_released_by ? ` por ${company.production_released_by}` : ''}.`
                                    : item.release_requirements.length > 0
                                      ? item.release_requirements.join(' ')
                                      : 'Pronta para liberar a produção.'}
                            </p>
                        </div>
                        <Button
                            size="sm"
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
        </div>
    );
}

function ResponsibleTab({
    company,
    patch,
}: {
    company: CompanySetting;
    patch: ReturnType<typeof usePatch>['patch'];
}) {
    const { formatDateTime } = useTenant();

    return (
        <div className="space-y-4 text-sm">
            <dl className="grid gap-3 sm:grid-cols-2">
                <div>
                    <dt className="text-muted-foreground">
                        Responsável pela emissão
                    </dt>
                    <dd>
                        {company.responsible
                            ? `${company.responsible.name} — e-mail ${company.responsible.email_verified ? 'confirmado' : 'não confirmado'}`
                            : 'Não indicado pela empresa.'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Identidade</dt>
                    <dd>
                        {company.identity_verified_at
                            ? `Conferida por ${company.identity_verified_by} em ${formatDateTime(company.identity_verified_at)}`
                            : 'Ainda não conferida'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">
                        Certificado digital
                    </dt>
                    <dd>{certificateLabel(company)}</dd>
                </div>
            </dl>
            <Button
                size="sm"
                variant="outline"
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
    );
}

function BlockTab({
    company,
    patch,
}: {
    company: CompanySetting;
    patch: ReturnType<typeof usePatch>['patch'];
}) {
    const { formatDateTime } = useTenant();
    const [reason, setReason] = useState('');

    if (company.blocked_at) {
        return (
            <div className="space-y-3 text-sm">
                <p className="text-destructive">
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
            </div>
        );
    }

    return (
        <form
            className="space-y-3"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                patch(block.url(company.id), { blocked: true, reason });
                setReason('');
            }}
        >
            <FormField
                id={`block-${company.id}`}
                label="Motivo do bloqueio"
                hint="Mínimo de 10 caracteres. A empresa vê o motivo na configuração."
            >
                <Input
                    id={`block-${company.id}`}
                    value={reason}
                    placeholder="Ex.: certificado de outro CNPJ"
                    onChange={(event) => setReason(event.target.value)}
                />
            </FormField>
            <Button
                variant="destructive"
                size="sm"
                disabled={reason.trim().length < 10}
            >
                Bloquear emissão
            </Button>
        </form>
    );
}

const SHEET_TABS: { key: SheetTab; label: string }[] = [
    { key: 'status', label: 'Situação' },
    { key: 'emitter', label: 'Emitente' },
    { key: 'types', label: 'Modalidades' },
    { key: 'homologation', label: 'Homologação' },
    { key: 'responsible', label: 'Responsável' },
    { key: 'block', label: 'Bloqueio' },
];

export function CompanyFiscalPanel({
    company,
    tab = 'status',
}: {
    company: CompanySetting;
    tab?: SheetTab;
}) {
    const { error, patch } = usePatch();
    const content: Record<SheetTab, ReactNode> = {
        status: <StatusTab company={company} />,
        emitter: <EmitterTab company={company} />,
        types: <TypesTab company={company} patch={patch} />,
        homologation: <HomologationTab company={company} patch={patch} />,
        responsible: <ResponsibleTab company={company} patch={patch} />,
        block: <BlockTab company={company} patch={patch} />,
    };

    return (
        <div className="space-y-4">
            <Tabs
                key={`${company.id}-${tab}`}
                label={`Ações de ${company.company}`}
                initialKey={tab}
                tabs={SHEET_TABS.map(({ key, label }) => ({
                    key,
                    label,
                    content: content[key],
                }))}
            />
            {error && <p className="text-sm text-destructive">{error}</p>}
        </div>
    );
}
