import { Head, Link, router } from '@inertiajs/react';
import { Ban, RotateCcw } from 'lucide-react';
import CreateMemberDialog, {
    type RoleOption,
} from '@/components/company/create-member-dialog';
import MembersTable from '@/components/company/members-table';
import { DataTable, Td } from '@/components/data-table';
import {
    CompanyFiscalPanel,
    type CompanySetting,
} from '@/components/fiscal/root-admin/company-fiscal-panel';
import Heading from '@/components/heading';
import {
    CommercialActions,
    CompanyDialog,
    type Company,
    StatusDialog,
} from '@/components/root-admin/company-dialogs';
import ConfirmButton from '@/components/confirm-button';
import Tabs from '@/components/tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney } from '@/lib/decimal';
import { index as fiscalIndex } from '@/routes/root-admin/fiscal';
import { index as paymentsIndex } from '@/routes/root-admin/payments';
import { home } from '@/routes/root-admin';
import { index, show } from '@/routes/root-admin/companies';
import {
    destroy,
    store as activate,
} from '@/routes/root-admin/companies/modules';
import {
    passwordReset as memberPasswordReset,
    role as memberRole,
    status as memberStatus,
    store as memberStore,
} from '@/routes/root-admin/companies/members';
import type { SubscriptionSummary } from '@/types';

type Module = {
    id: number;
    name: string;
    dependencies: string[];
    optional_integrations: string[];
    active: boolean;
};

type Member = {
    id: number;
    name: string;
    email: string;
    role: { value: string; label: string };
    is_active: boolean;
    can_manage: boolean;
};

type Account = {
    id: number;
    provider: string;
    environment: string;
    status_label: string;
    status: string;
    last_error: string | null;
    is_active: boolean;
};

type HistoryEntry = {
    id: number;
    event: string;
    company: string | null;
    user: string | null;
    subject: string | null;
    occurred_at: string;
};

type CompanyDetail = Company & {
    document: string | null;
    currency: string;
    created_at: string | null;
    owners_count: number;
    subscription: SubscriptionSummary;
};

const CATEGORIES = [
    ['details', 'Dados cadastrais'],
    ['modules', 'Módulos'],
    ['users', 'Usuários e permissões'],
    ['subscription', 'Plano e assinatura'],
    ['payments', 'Pagamentos'],
    ['fiscal', 'Fiscal'],
    ['history', 'Histórico'],
] as const;

function DetailsTab({ company }: { company: CompanyDetail }) {
    const { formatDateTime } = useTenant();

    return (
        <div className="space-y-5">
            <dl className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt className="text-muted-foreground">Nome</dt>
                    <dd className="font-medium">{company.name}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Identificador</dt>
                    <dd>{company.slug}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Fuso horário</dt>
                    <dd>{company.timezone}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Moeda</dt>
                    <dd>{company.currency}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Origem</dt>
                    <dd>
                        {company.origin === 'public'
                            ? 'Cadastro público'
                            : company.origin === 'demo'
                              ? 'Demonstração'
                              : 'RootAdmin'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Cadastrada em</dt>
                    <dd>
                        {company.created_at
                            ? formatDateTime(company.created_at)
                            : '—'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Acesso</dt>
                    <dd>
                        <Badge
                            variant={
                                company.status === 'active'
                                    ? 'secondary'
                                    : 'destructive'
                            }
                        >
                            {company.status === 'active' ? 'Ativa' : 'Suspensa'}
                        </Badge>
                    </dd>
                </div>
            </dl>
            <div className="flex flex-wrap gap-2">
                <CompanyDialog company={company} />
                <StatusDialog company={company} />
            </div>
        </div>
    );
}

function ModulesTab({
    company,
    modules,
}: {
    company: CompanyDetail;
    modules: Module[];
}) {
    const nameOf = (identifier: string) =>
        modules.find((item) => item.id === Number(identifier))?.name ??
        identifier;

    return (
        <div className="space-y-4">
            <p className="text-sm text-muted-foreground">
                Desativar uma aplicação preserva os dados. As aplicações
                necessárias são ativadas junto com ela.
            </p>
            <DataTable
                columns={[
                    { label: 'Aplicação' },
                    { label: 'Situação' },
                    { label: 'Depende de' },
                    { label: 'Ação', srOnly: true, className: 'text-right' },
                ]}
                isEmpty={modules.length === 0}
                empty="Nenhuma aplicação cadastrada na plataforma."
            >
                {modules.map((module) => {
                    const parameters = {
                        company: company.id,
                        module: module.id,
                    };

                    return (
                        <tr key={module.id}>
                            <Td className="font-medium">{module.name}</Td>
                            <Td>
                                <Badge
                                    variant={
                                        module.active ? 'secondary' : 'outline'
                                    }
                                >
                                    {module.active ? 'Ativa' : 'Inativa'}
                                </Badge>
                            </Td>
                            <Td className="text-xs text-muted-foreground">
                                {module.dependencies.length > 0
                                    ? module.dependencies.map(nameOf).join(', ')
                                    : 'Nenhuma'}
                            </Td>
                            <Td className="text-right">
                                {module.active ? (
                                    <ConfirmButton
                                        size="sm"
                                        variant="outline"
                                        route={destroy(parameters)}
                                        title={`Desativar ${module.name}`}
                                        description={`Usuários de ${company.name} perdem o acesso ao módulo. Os dados são preservados.`}
                                        confirmLabel="Desativar"
                                    >
                                        <Ban aria-hidden="true" />
                                        Desativar
                                    </ConfirmButton>
                                ) : (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            router.visit(activate(parameters), {
                                                preserveScroll: true,
                                            })
                                        }
                                    >
                                        <RotateCcw aria-hidden="true" />
                                        Ativar
                                    </Button>
                                )}
                            </Td>
                        </tr>
                    );
                })}
            </DataTable>
        </div>
    );
}

function UsersTab({
    company,
    members,
    roles,
}: {
    company: CompanyDetail;
    members: Member[];
    roles: RoleOption[];
}) {
    const ids = { company: company.id };

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <h3 className="font-medium">Usuários de {company.name}</h3>
                    <p className="text-sm text-muted-foreground">
                        {company.users_count} vínculo(s) ativo(s) · {company.owners_count} proprietário(s).
                        Proprietários não são alterados pela plataforma.
                    </p>
                </div>
                {roles.length > 0 && (
                    <CreateMemberDialog
                        roles={roles}
                        action={memberStore.url(ids)}
                    />
                )}
            </div>
            <p className="text-xs text-muted-foreground">
                As permissões de módulo são concedidas pelo proprietário ou pelos administradores da empresa.
                Nome e e-mail são dados da conta: cada usuário os altera em Minha conta.
            </p>
            <MembersTable
                members={members}
                roles={roles}
                endpoints={{
                    role: (member) => memberRole.url({ company: company.id, member }),
                    status: (member) => memberStatus.url({ company: company.id, member }),
                    passwordReset: (member) => memberPasswordReset.url({ company: company.id, member }),
                }}
                empty="Nenhum usuário vinculado a esta empresa."
            />
        </div>
    );
}

function SubscriptionTab({
    company,
    trialDays,
}: {
    company: CompanyDetail;
    trialDays: number;
}) {
    const { formatDateTime } = useTenant();
    const { subscription } = company;

    return (
        <div className="space-y-5">
            <dl className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt className="text-muted-foreground">
                        Situação comercial
                    </dt>
                    <dd>
                        <Badge
                            variant={
                                subscription.status === 'active'
                                    ? 'default'
                                    : subscription.status === 'trial'
                                      ? 'outline'
                                      : 'destructive'
                            }
                        >
                            {subscription.label}
                        </Badge>
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Teste</dt>
                    <dd>
                        {subscription.trial_started_at
                            ? `Desde ${formatDateTime(subscription.trial_started_at)}`
                            : 'Não iniciado'}
                        {subscription.trial_ends_at &&
                            ` · vence ${formatDateTime(subscription.trial_ends_at)}`}
                        {subscription.days_left !== null &&
                            ` · ${subscription.days_left} dia(s)`}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Contratação</dt>
                    <dd>
                        {company.contracted_at
                            ? `Contratada em ${formatDateTime(company.contracted_at)}`
                            : 'Não contratada'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Referência mensal</dt>
                    <dd>
                        {company.monthly_total
                            ? `${formatMoney(company.monthly_total)}/mês`
                            : 'Sob consulta'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">
                        Período de teste da plataforma
                    </dt>
                    <dd>{trialDays} dias</dd>
                </div>
            </dl>
            <CommercialActions company={company} />
            <p className="text-xs text-muted-foreground">
                Não há cobrança automática: a contratação é registrada
                expressamente pelo RootAdmin.
            </p>
        </div>
    );
}

function PaymentsTab({
    company,
    accounts,
    chargesLast30Days,
}: {
    company: CompanyDetail;
    accounts: Account[];
    chargesLast30Days: number;
}) {
    return (
        <div className="space-y-4">
            <p className="text-sm text-muted-foreground">
                {accounts.length} conta(s) de pagamento · {chargesLast30Days}{' '}
                cobrança(s) nos últimos 30 dias. Valores e credenciais não são
                exibidos na administração.
            </p>
            <Button variant="outline" size="sm" asChild>
                <Link href={paymentsIndex()}>
                    Abrir pagamentos da plataforma
                </Link>
            </Button>
            <DataTable
                columns={[
                    { label: 'Provedor' },
                    { label: 'Ambiente' },
                    { label: 'Situação' },
                    { label: 'Último erro' },
                ]}
                isEmpty={accounts.length === 0}
                empty={`Nenhuma conta de pagamento configurada para ${company.name}.`}
            >
                {accounts.map((account) => (
                    <tr key={account.id}>
                        <Td className="font-medium">{account.provider}</Td>
                        <Td>
                            {account.environment === 'production'
                                ? 'Produção'
                                : 'Sandbox'}
                        </Td>
                        <Td>
                            <Badge
                                variant={
                                    account.status === 'failing'
                                        ? 'destructive'
                                        : 'outline'
                                }
                            >
                                {account.status_label}
                            </Badge>
                        </Td>
                        <Td className="max-w-xs text-xs text-muted-foreground">
                            {account.last_error ?? '—'}
                        </Td>
                    </tr>
                ))}
            </DataTable>
        </div>
    );
}

function FiscalTab({
    company,
    fiscal,
}: {
    company: CompanyDetail;
    fiscal: CompanySetting | null;
}) {
    if (fiscal === null) {
        return (
            <div className="space-y-3 rounded-lg border border-dashed p-6 text-sm">
                <p>{company.name} ainda não configurou a emissão fiscal.</p>
                <p className="text-muted-foreground">
                    A liberação, o bloqueio e a homologação ficam na central
                    fiscal da plataforma.
                </p>
                <Button variant="outline" size="sm" asChild>
                    <Link
                        href={fiscalIndex({ query: { search: company.name } })}
                    >
                        Abrir na central fiscal
                    </Link>
                </Button>
            </div>
        );
    }

    return <CompanyFiscalPanel company={fiscal} />;
}

function HistoryTab({ history }: { history: HistoryEntry[] }) {
    const { formatDateTime } = useTenant();

    return (
        <DataTable
            columns={[
                { label: 'Quando' },
                { label: 'Evento' },
                { label: 'Usuário' },
                { label: 'Registro' },
            ]}
            isEmpty={history.length === 0}
            empty="Nenhuma ação registrada para esta empresa."
        >
            {history.map((entry) => (
                <tr key={entry.id}>
                    <Td className="whitespace-nowrap text-muted-foreground">
                        {formatDateTime(entry.occurred_at)}
                    </Td>
                    <Td className="font-mono text-xs">{entry.event}</Td>
                    <Td>{entry.user ?? 'Sistema'}</Td>
                    <Td className="text-xs text-muted-foreground">
                        {entry.subject ?? '—'}
                    </Td>
                </tr>
            ))}
        </DataTable>
    );
}

export default function CompanyShow({
    tab,
    company,
    modules,
    members,
    member_roles,
    payments,
    fiscal,
    history,
    trialDays,
}: {
    tab: string;
    company: CompanyDetail;
    modules: Module[];
    members: Member[];
    member_roles: RoleOption[];
    payments: { accounts: Account[]; charges_last_30_days: number };
    fiscal: CompanySetting | null;
    history: HistoryEntry[];
    trialDays: number;
}) {
    return (
        <>
            <Head title={company.name} />
            <section className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        variant="small"
                        title={company.name}
                        description={`${company.slug} · ${company.subscription.label}`}
                    />
                    <Button variant="outline" size="sm" asChild>
                        <Link href={index()}>Voltar às empresas</Link>
                    </Button>
                </div>

                <Tabs
                    key={`${company.id}-${tab}`}
                    label={`Administração de ${company.name}`}
                    initialKey={tab}
                    tabs={[
                        {
                            key: 'details',
                            label: CATEGORIES[0][1],
                            content: <DetailsTab company={company} />,
                        },
                        {
                            key: 'modules',
                            label: CATEGORIES[1][1],
                            content: (
                                <ModulesTab
                                    company={company}
                                    modules={modules}
                                />
                            ),
                        },
                        {
                            key: 'users',
                            label: CATEGORIES[2][1],
                            content: (
                                <UsersTab company={company} members={members} roles={member_roles} />
                            ),
                        },
                        {
                            key: 'subscription',
                            label: CATEGORIES[3][1],
                            content: (
                                <SubscriptionTab
                                    company={company}
                                    trialDays={trialDays}
                                />
                            ),
                        },
                        {
                            key: 'payments',
                            label: CATEGORIES[4][1],
                            content: (
                                <PaymentsTab
                                    company={company}
                                    accounts={payments.accounts}
                                    chargesLast30Days={
                                        payments.charges_last_30_days
                                    }
                                />
                            ),
                        },
                        {
                            key: 'fiscal',
                            label: CATEGORIES[5][1],
                            content: (
                                <FiscalTab company={company} fiscal={fiscal} />
                            ),
                        },
                        {
                            key: 'history',
                            label: CATEGORIES[6][1],
                            content: <HistoryTab history={history} />,
                        },
                    ]}
                />
                <p className="text-xs text-muted-foreground">
                    <Link
                        href={show.url(company.id)}
                        className="underline underline-offset-4"
                    >
                        Link desta empresa
                    </Link>
                </p>
            </section>
        </>
    );
}

CompanyShow.layout = {
    breadcrumbs: [
        { title: 'RootAdmin', href: home() },
        { title: 'Empresas', href: index() },
    ],
};
