import { Head, Link, router, useForm } from '@inertiajs/react';
import { MoreHorizontal } from 'lucide-react';

import { useState } from 'react';
import {
    type CompanySetting,
    type SheetTab,
    CompanyFiscalPanel,
    certificateLabel,
    usePatch,
} from '@/components/fiscal/root-admin/company-fiscal-panel';
import CheckboxField from '@/components/checkbox-field';
import { useTenant } from '@/hooks/use-tenant';
import { DataTable, Td, TablePagination } from '@/components/data-table';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import NativeSelect from '@/components/native-select';
import Tabs from '@/components/tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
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
import type { Option, Paginated } from '@/types';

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

type ProcessStatus = {
    last_beat: string | null;
    minutes: number | null;
    healthy: boolean;
};

type Filters = { search: string | null; status: string | null };

const STATUS_OPTIONS = [
    { value: '', label: 'Todas' },
    { value: 'blocked', label: 'Emissão bloqueada' },
    { value: 'unregistered', label: 'Não cadastrada como emissora' },
    { value: 'certificate', label: 'Certificado vencido ou a vencer' },
];

const hasIssues = (company: CompanySetting) =>
    company.blocked_at !== null ||
    !company.is_registered ||
    company.certificate !== 'valid' ||
    company.stale > 0 ||
    company.pending > 0 ||
    company.rejected > 0 ||
    company.identity_verified_at === null;

/* -------------------------------------------------------------------------- */
/* Abas da central fiscal                                                     */
/* -------------------------------------------------------------------------- */

function CompaniesTab({
    companies,
    filters,
    onOpen,
}: {
    companies: Paginated<CompanySetting>;
    filters: Filters;
    onOpen: (company: CompanySetting, tab: SheetTab) => void;
}) {
    const { formatDateTime } = useTenant();
    const search = useForm({
        search: filters.search ?? '',
        status: filters.status ?? '',
    });

    return (
        <div className="space-y-4">
            <form
                className="grid gap-3 sm:grid-cols-[1fr_16rem_auto] sm:items-end"
                onSubmit={(event) => {
                    event.preventDefault();
                    router.get(index.url(), search.data, {
                        preserveState: true,
                        replace: true,
                    });
                }}
            >
                <FormField id="companies-search" label="Buscar empresa">
                    <Input
                        id="companies-search"
                        type="search"
                        value={search.data.search}
                        onChange={(event) =>
                            search.setData('search', event.target.value)
                        }
                    />
                </FormField>
                <FormField id="companies-status" label="Situação">
                    <NativeSelect
                        id="companies-status"
                        value={search.data.status}
                        onChange={(event) =>
                            search.setData('status', event.target.value)
                        }
                    >
                        {STATUS_OPTIONS.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </FormField>
                <Button variant="outline">Filtrar</Button>
            </form>

            <DataTable
                columns={[
                    { label: 'Empresa' },
                    { label: 'Emissora' },
                    { label: 'Certificado' },
                    { label: 'Situação' },
                    { label: 'Ações', srOnly: true, className: 'text-right' },
                ]}
                isEmpty={companies.data.length === 0}
                empty="Nenhuma empresa configurou a emissão fiscal com este filtro."
            >
                {companies.data.map((company) => (
                    <tr key={company.id}>
                        <Td className="font-medium">
                            {company.company}
                            <span className="block text-xs font-normal text-muted-foreground">
                                {company.environment === 'production'
                                    ? 'Produção'
                                    : 'Homologação'}
                                {' · '}
                                {company.documents} documento(s)
                            </span>
                        </Td>
                        <Td>
                            {company.is_registered ? 'Cadastrada' : 'Pendente'}
                        </Td>
                        <Td>
                            <span
                                className={
                                    company.certificate === 'valid'
                                        ? ''
                                        : 'text-amber-700 dark:text-amber-400'
                                }
                            >
                                {certificateLabel(company)}
                            </span>
                            {company.certificate_expires_at && (
                                <span className="block text-xs text-muted-foreground">
                                    até{' '}
                                    {formatDateTime(
                                        company.certificate_expires_at,
                                    )}
                                </span>
                            )}
                        </Td>
                        <Td>
                            <div className="flex flex-wrap gap-1">
                                {company.blocked_at ? (
                                    <Badge variant="destructive">
                                        Bloqueada
                                    </Badge>
                                ) : (
                                    <Badge variant="outline">Liberada</Badge>
                                )}
                                {company.identity_verified_at === null && (
                                    <Badge variant="outline">
                                        Identidade pendente
                                    </Badge>
                                )}
                            </div>
                        </Td>
                        <Td className="text-right">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Ações de ${company.company}`}
                                    >
                                        <MoreHorizontal aria-hidden="true" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            onOpen(company, 'status')
                                        }
                                    >
                                        Consultar situação fiscal
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            onOpen(company, 'emitter')
                                        }
                                    >
                                        Configuração do emitente
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            onOpen(company, 'types')
                                        }
                                    >
                                        Editar modalidades autorizadas
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            onOpen(company, 'homologation')
                                        }
                                    >
                                        Acompanhar homologação
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            onOpen(company, 'responsible')
                                        }
                                    >
                                        Verificar certificado e conferir
                                        identidade
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            onOpen(company, 'block')
                                        }
                                    >
                                        {company.blocked_at
                                            ? 'Desbloquear emissão'
                                            : 'Bloquear ou liberar emissão'}
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </Td>
                    </tr>
                ))}
            </DataTable>
            <TablePagination page={companies} />
        </div>
    );
}

function ReleaseTab({
    companies,
    onOpen,
}: {
    companies: CompanySetting[];
    onOpen: (company: CompanySetting, tab: SheetTab) => void;
}) {
    const { error, patch } = usePatch();
    const rows = companies.flatMap((company) =>
        company.types
            .filter((item) => item.enabled)
            .map((item) => ({ company, item })),
    );

    return (
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground">
                Homologação e liberação de produção por documento. Liberar
                produção exige homologação concluída e o responsável conferido.
            </p>
            <DataTable
                columns={[
                    { label: 'Empresa' },
                    { label: 'Documento' },
                    { label: 'Homologação' },
                    { label: 'Produção' },
                    { label: 'Ação', srOnly: true, className: 'text-right' },
                ]}
                isEmpty={rows.length === 0}
                empty="Nenhuma empresa habilitou documentos nesta página."
            >
                {rows.map(({ company, item }) => (
                    <tr key={`${company.id}-${item.type}`}>
                        <Td className="font-medium">
                            <button
                                type="button"
                                className="underline underline-offset-4"
                                onClick={() => onOpen(company, 'homologation')}
                            >
                                {company.company}
                            </button>
                        </Td>
                        <Td>{item.label}</Td>
                        <Td>
                            {company.homologated_types.includes(item.type) ? (
                                <Badge variant="outline">Autorizada</Badge>
                            ) : (
                                <span className="text-muted-foreground">
                                    Pendente
                                </span>
                            )}
                        </Td>
                        <Td>
                            {item.released ? (
                                <Badge>Liberada</Badge>
                            ) : (
                                <span className="text-xs text-muted-foreground">
                                    {item.release_requirements.length > 0
                                        ? item.release_requirements[0]
                                        : 'Pronta para liberar'}
                                </span>
                            )}
                        </Td>
                        <Td className="text-right">
                            <Button
                                size="sm"
                                variant={item.released ? 'outline' : 'default'}
                                disabled={
                                    !item.released &&
                                    item.release_requirements.length > 0
                                }
                                onClick={() =>
                                    patch(release.url(company.id), {
                                        released_types: item.released
                                            ? company.released_types.filter(
                                                  (value) =>
                                                      value !== item.type,
                                              )
                                            : [
                                                  ...company.released_types,
                                                  item.type,
                                              ],
                                    })
                                }
                            >
                                {item.released ? 'Revogar' : 'Liberar'}
                            </Button>
                        </Td>
                    </tr>
                ))}
            </DataTable>
            {error && <p className="text-sm text-destructive">{error}</p>}
        </div>
    );
}

function DiagnosisTab({
    companies,
    onOpen,
}: {
    companies: CompanySetting[];
    onOpen: (company: CompanySetting, tab: SheetTab) => void;
}) {
    const rows = companies.filter(hasIssues);

    return (
        <DataTable
            columns={[
                { label: 'Empresa' },
                { label: 'Problemas' },
                { label: 'Ação', srOnly: true, className: 'text-right' },
            ]}
            isEmpty={rows.length === 0}
            empty="Nenhum problema nas empresas desta página."
        >
            {rows.map((company) => (
                <tr key={company.id}>
                    <Td className="font-medium">{company.company}</Td>
                    <Td>
                        <ul className="list-disc space-y-0.5 pl-4 text-xs text-muted-foreground">
                            {company.blocked_at && <li>Emissão bloqueada</li>}
                            {!company.is_registered && (
                                <li>Não cadastrada como emissora</li>
                            )}
                            {company.certificate !== 'valid' && (
                                <li>
                                    Certificado: {certificateLabel(company)}
                                </li>
                            )}
                            {company.pending > 0 && (
                                <li>
                                    {company.pending} documento(s) pendente(s)
                                </li>
                            )}
                            {company.stale > 0 && (
                                <li>
                                    {company.stale} parado(s) há mais de 1 h
                                </li>
                            )}
                            {company.rejected > 0 && (
                                <li>{company.rejected} rejeitado(s)</li>
                            )}
                            {company.identity_verified_at === null && (
                                <li>Identidade do responsável não conferida</li>
                            )}
                        </ul>
                    </Td>
                    <Td className="text-right">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => onOpen(company, 'status')}
                        >
                            Ver situação
                        </Button>
                    </Td>
                </tr>
            ))}
        </DataTable>
    );
}

function MonitoringTab({
    indicators,
    processes,
}: {
    indicators: {
        authorized_last_30_days: number;
        rejected: number;
        pending: number;
        failed_events: number;
    };
    processes: Record<'scheduler' | 'queue', ProcessStatus>;
}) {
    return (
        <div className="space-y-4">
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
        </div>
    );
}

function ProviderCard({
    provider,
    types,
}: {
    provider: Provider;
    types: Option[];
}) {
    const supported =
        (provider.capabilities.types as string[] | undefined) ?? [];
    const form = useForm({
        is_available: provider.is_available,
        document_types: provider.document_types,
        environment: provider.environment,
        owner_api_key: '',
    });
    const { formatDateTime } = useTenant();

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
                . A contingência offline da NFC-e não é oferecida.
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

/* -------------------------------------------------------------------------- */
/* Página                                                                     */
/* -------------------------------------------------------------------------- */

export default function RootAdminFiscal({
    providers,
    types,
    companies,
    filters,
    indicators,
    processes,
}: {
    providers: Provider[];
    types: Option[];
    companies: Paginated<CompanySetting>;
    filters: Filters;
    indicators: {
        authorized_last_30_days: number;
        rejected: number;
        pending: number;
        failed_events: number;
    };
    processes: Record<'scheduler' | 'queue', ProcessStatus>;
}) {
    const [active, setActive] = useState<{ id: number; tab: SheetTab } | null>(
        null,
    );
    const activeCompany = active
        ? (companies.data.find((company) => company.id === active.id) ?? null)
        : null;
    const open = (company: CompanySetting, tab: SheetTab) =>
        setActive({ id: company.id, tab });

    return (
        <>
            <Head title="Documentos fiscais — plataforma" />
            <div className="space-y-6 p-4 md:p-6">
                <Heading
                    variant="small"
                    title="Documentos fiscais"
                    description="Provedor fiscal da plataforma, empresas emitentes, homologação e liberação. Por empresa, só a situação e as ações administrativas; nenhum dado fiscal do cliente."
                />
                <p className="text-sm text-muted-foreground">
                    O módulo é habilitado por empresa em{' '}
                    <Link
                        className="underline underline-offset-4"
                        href={companiesIndex()}
                    >
                        Empresas
                    </Link>
                    .
                </p>

                <Tabs
                    label="Central fiscal"
                    tabs={[
                        {
                            key: 'companies',
                            label: 'Empresas emitentes',
                            content: (
                                <CompaniesTab
                                    companies={companies}
                                    filters={filters}
                                    onOpen={open}
                                />
                            ),
                        },
                        {
                            key: 'release',
                            label: 'Homologação e liberação',
                            content: (
                                <ReleaseTab
                                    companies={companies.data}
                                    onOpen={open}
                                />
                            ),
                        },
                        {
                            key: 'monitoring',
                            label: 'Monitoramento',
                            content: (
                                <MonitoringTab
                                    indicators={indicators}
                                    processes={processes}
                                />
                            ),
                        },
                        {
                            key: 'diagnosis',
                            label: 'Diagnóstico',
                            content: (
                                <DiagnosisTab
                                    companies={companies.data}
                                    onOpen={open}
                                />
                            ),
                        },
                        {
                            key: 'provider',
                            label: 'Configuração da Spedy',
                            content: (
                                <div className="space-y-6">
                                    {providers.map((provider) => (
                                        <ProviderCard
                                            key={provider.id}
                                            provider={provider}
                                            types={types}
                                        />
                                    ))}
                                </div>
                            ),
                        },
                    ]}
                />
            </div>

            <Sheet
                open={activeCompany !== null}
                onOpenChange={(value) => !value && setActive(null)}
            >
                <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
                    {activeCompany && active && (
                        <>
                            <SheetHeader>
                                <SheetTitle>{activeCompany.company}</SheetTitle>
                                <SheetDescription>
                                    Ações administrativas da empresa emitente.
                                </SheetDescription>
                            </SheetHeader>
                            <div className="px-4 pb-6">
                                <CompanyFiscalPanel
                                    company={activeCompany}
                                    tab={active.tab}
                                />
                            </div>
                        </>
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

RootAdminFiscal.layout = {
    breadcrumbs: [
        { title: 'RootAdmin', href: home() },
        { title: 'Documentos fiscais', href: index() },
    ],
};
