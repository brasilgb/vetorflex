import { Head, useForm, useHttp } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, BadgeCheck, Check, Plus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import CheckboxField from '@/components/checkbox-field';
import ApplicationIcon from '@/components/commercial/application-icon';
import SignupSteps from '@/components/commercial/signup-steps';
import FormField from '@/components/form-field';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    resolveDependencies,
    useApplicationSelection,
} from '@/hooks/use-application-selection';
import { formatMoney } from '@/lib/decimal';
import { moduleTone } from '@/lib/module-theme';
import { cn } from '@/lib/utils';
import { uuid } from '@/lib/uuid';
import { login } from '@/routes';
import { privacy, terms } from '@/routes/legal';
import { quote as quoteRoute, store } from '@/routes/register';
import type { ApplicationQuote, CatalogApplication } from '@/types';

/** Requisitos de senha em português, a partir das regras do servidor (`Password::defaults()`). */
function describePasswordRules(rules: string): string {
    const parts: string[] = [];
    const length = /minlength:\s*(\d+)/.exec(rules)?.[1];
    parts.push(`Mínimo de ${length ?? 8} caracteres`);

    if (rules.includes('required: upper')) {
        parts.push('letras maiúsculas e minúsculas');
    }

    if (rules.includes('required: digit')) {
        parts.push('números');
    }

    if (rules.includes('required: special')) {
        parts.push('símbolos');
    }

    return `${parts.join(', ').replace(/, ([^,]*)$/, ' e $1')}.`;
}

function priceText(price: string | null): string {
    return price ? `${formatMoney(price)}/mês` : 'Sob consulta';
}

export default function Register({
    applications,
    preselected,
    trialDays,
    termsVersion,
    passwordRules,
}: {
    applications: CatalogApplication[];
    preselected: string[];
    trialDays: number;
    termsVersion: string;
    passwordRules: string;
}) {
    const [step, setStep] = useState(0);
    const idempotencyKey = useMemo(() => uuid(), []);
    const available = useMemo(
        () => applications.map((app) => app.identifier),
        [applications],
    );
    const selection = useApplicationSelection(available, preselected);
    const form = useForm({
        modules: selection.selected,
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        company_name: '',
        company_document: '',
        accept_terms: false,
    });
    const http = useHttp<{ modules: string[] }, ApplicationQuote>({
        modules: [],
    });
    const [quote, setQuote] = useState<ApplicationQuote | null>(null);
    const byId = useMemo(
        () => new Map(applications.map((app) => [app.identifier, app])),
        [applications],
    );
    const nameOf = (identifier: string) =>
        byId.get(identifier)?.name ?? identifier;
    const priceOf = (identifier: string) =>
        byId.get(identifier)?.monthly_price ?? null;
    const errors = form.errors as Record<string, string | undefined>;
    const resolved = resolveDependencies(selection.selected, applications);
    const categories = useMemo(() => {
        const groups = new Map<string, CatalogApplication[]>();
        applications.forEach((app) =>
            groups.set(app.category, [
                ...(groups.get(app.category) ?? []),
                app,
            ]),
        );

        return [...groups.entries()];
    }, [applications]);

    // A seleção (guardada na sessão do navegador) é a fonte do campo enviado; o servidor recalcula tudo.
    useEffect(() => {
        form.setData('modules', selection.selected);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selection.selected]);

    useEffect(() => {
        window.scrollTo({ top: 0 });
    }, [step]);

    // Usa os erros recebidos agora (não os do último render) para voltar à etapa onde está o campo com problema.
    const stepOfError = (
        received: Record<string, string | undefined>,
    ): number => {
        if (received.modules) {
            return 0;
        }

        if (
            received.name ||
            received.email ||
            received.password ||
            received.password_confirmation
        ) {
            return 2;
        }

        return 3;
    };
    const passwordHint = describePasswordRules(passwordRules);

    const review = () => {
        http.transform(() => ({ modules: selection.selected }));
        // Erros de validação ficam em `http.errors`; a rejeição da promessa não precisa de outro tratamento.
        http.post(quoteRoute.url(), {
            onSuccess: (response) => {
                setQuote(response);
                setStep(1);
            },
        }).catch(() => undefined);
    };

    if (applications.length === 0) {
        return (
            <>
                <Head title="Cadastro" />
                <p className="rounded-xl border border-dashed p-8 text-center text-muted-foreground">
                    O cadastro estará disponível assim que as aplicações forem
                    liberadas para venda. Fale com a nossa equipe pela página
                    inicial.
                </p>
            </>
        );
    }

    const summary = (
        <aside
            aria-label="Resumo"
            className="space-y-4 rounded-2xl border bg-card p-5 shadow-card lg:sticky lg:top-6"
        >
            <p className="font-display font-bold">Seu VetorFlex</p>
            {resolved.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Escolha ao menos uma aplicação.
                </p>
            ) : (
                <ul className="space-y-2 text-sm">
                    {(quote?.modules ?? resolved).map((identifier) => (
                        <li
                            key={identifier}
                            className="flex items-start justify-between gap-2"
                        >
                            <span>
                                {nameOf(identifier)}
                                {!selection.selected.includes(identifier) && (
                                    <span className="block text-xs text-muted-foreground">
                                        dependência obrigatória
                                    </span>
                                )}
                            </span>
                            <span className="shrink-0 text-muted-foreground">
                                {priceOf(identifier)
                                    ? formatMoney(priceOf(identifier))
                                    : 'Sob consulta'}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {quote && step > 0 && (
                <p className="flex items-baseline justify-between gap-2 border-t pt-3">
                    <span className="text-sm text-muted-foreground">
                        Após o teste
                    </span>
                    <strong className="font-display">
                        {quote.total
                            ? `${formatMoney(quote.total)}/mês`
                            : 'Sob consulta'}
                    </strong>
                </p>
            )}
            <p className="flex items-start gap-2 rounded-lg bg-brand-soft p-3 text-xs text-brand">
                <BadgeCheck className="size-4 shrink-0" aria-hidden="true" />
                {trialDays} dias grátis, sem cartão e sem cobrança automática.
            </p>
        </aside>
    );

    return (
        <>
            <Head title="Cadastro" />
            <SignupSteps current={step} />

            <div className="grid gap-6 lg:grid-cols-[1fr_17rem]">
                <div className="min-w-0 space-y-6">
                    {step === 0 && (
                        <section
                            aria-labelledby="etapa-aplicacoes"
                            className="space-y-5"
                        >
                            <div>
                                <h2
                                    id="etapa-aplicacoes"
                                    className="text-lg font-bold"
                                >
                                    Quais aplicações a empresa vai usar?
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Você poderá incluir outras depois, pelo
                                    painel.
                                </p>
                            </div>
                            <div className="grid content-start gap-x-4 gap-y-5 sm:grid-cols-2">
                                {categories.map(([category, apps]) => (
                                    <fieldset
                                        key={category}
                                        className="space-y-2"
                                    >
                                        <legend className="mb-2 text-xs font-bold tracking-wide text-muted-foreground uppercase">
                                            {category}
                                        </legend>
                                        <div className="grid gap-2.5">
                                            {apps.map((app) => {
                                                const isSelected =
                                                    selection.selected.includes(
                                                        app.identifier,
                                                    );
                                                const isRequired =
                                                    !isSelected &&
                                                    resolved.includes(
                                                        app.identifier,
                                                    );
                                                const active =
                                                    isSelected || isRequired;

                                                return (
                                                    <label
                                                        key={app.identifier}
                                                        {...moduleTone(
                                                            app.identifier,
                                                        )}
                                                        className={cn(
                                                            'module-tone flex cursor-pointer items-start gap-3 rounded-xl border-2 bg-card p-3 transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ring',
                                                            active
                                                                ? 'border-module'
                                                                : 'border-transparent ring-1 ring-border hover:ring-input',
                                                        )}
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            className="sr-only"
                                                            checked={active}
                                                            disabled={
                                                                isRequired
                                                            }
                                                            onChange={() =>
                                                                selection.toggle(
                                                                    app.identifier,
                                                                )
                                                            }
                                                        />
                                                        <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-module-soft text-module">
                                                            <ApplicationIcon
                                                                name={app.icon}
                                                                className="size-4.5"
                                                            />
                                                        </span>
                                                        <span className="min-w-0 flex-1">
                                                            <span className="block font-semibold">
                                                                {app.name}
                                                            </span>
                                                            <span className="block text-sm text-muted-foreground">
                                                                {app.tagline ??
                                                                    app.description}
                                                            </span>
                                                            <span className="mt-1 block text-xs">
                                                                {priceText(
                                                                    app.monthly_price,
                                                                )}
                                                                {app
                                                                    .dependencies
                                                                    .length >
                                                                    0 &&
                                                                    ` · Requer ${app.dependencies.map(nameOf).join(', ')}`}
                                                            </span>
                                                            {isRequired && (
                                                                <span className="block text-xs font-medium text-module">
                                                                    Incluída por
                                                                    ser
                                                                    necessária
                                                                </span>
                                                            )}
                                                        </span>
                                                        <span
                                                            aria-hidden="true"
                                                            className={cn(
                                                                'flex size-5 shrink-0 items-center justify-center rounded-full border-2',
                                                                active
                                                                    ? 'border-module bg-module text-white dark:text-slate-950'
                                                                    : 'border-input',
                                                            )}
                                                        >
                                                            {active ? (
                                                                <Check className="size-3" />
                                                            ) : (
                                                                <Plus className="size-3 text-muted-foreground" />
                                                            )}
                                                        </span>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    </fieldset>
                                ))}
                            </div>
                            <InputError
                                message={
                                    errors.modules ??
                                    (
                                        http.errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    ).modules
                                }
                            />
                            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <p className="text-sm text-muted-foreground">
                                    Já tem conta?{' '}
                                    <TextLink href={login()}>Entrar</TextLink>
                                </p>
                                <Button
                                    type="button"
                                    size="lg"
                                    disabled={
                                        selection.selected.length === 0 ||
                                        http.processing
                                    }
                                    onClick={review}
                                >
                                    {http.processing && <Spinner />}
                                    Revisar seleção
                                    <ArrowRight aria-hidden="true" />
                                </Button>
                            </div>
                        </section>
                    )}

                    {step === 1 && quote && (
                        <section
                            aria-labelledby="etapa-revisao"
                            className="space-y-5"
                        >
                            <div>
                                <h2
                                    id="etapa-revisao"
                                    className="text-lg font-bold"
                                >
                                    Confira o seu sistema
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Valores e dependências calculados pelo
                                    VetorFlex a partir do catálogo atual.
                                </p>
                            </div>
                            <ul className="divide-y overflow-hidden rounded-xl border bg-card text-sm">
                                {quote.modules.map((identifier) => (
                                    <li
                                        key={identifier}
                                        {...moduleTone(identifier)}
                                        className="module-tone flex items-center justify-between gap-3 p-4"
                                    >
                                        <span className="flex items-center gap-3">
                                            <span className="flex size-8 items-center justify-center rounded-lg bg-module-soft text-module">
                                                <ApplicationIcon
                                                    name={
                                                        byId.get(identifier)
                                                            ?.icon ?? null
                                                    }
                                                    className="size-4"
                                                />
                                            </span>
                                            <span>
                                                <span className="block font-semibold">
                                                    {nameOf(identifier)}
                                                </span>
                                                {quote.required.includes(
                                                    identifier,
                                                ) && (
                                                    <span className="block text-xs text-muted-foreground">
                                                        Incluída por ser
                                                        necessária
                                                    </span>
                                                )}
                                            </span>
                                        </span>
                                        <span className="text-muted-foreground">
                                            {priceText(priceOf(identifier))}
                                        </span>
                                    </li>
                                ))}
                                <li className="flex items-center justify-between gap-3 bg-muted p-4 font-semibold">
                                    <span>Após o teste</span>
                                    <span>
                                        {quote.total
                                            ? `${formatMoney(quote.total)}/mês`
                                            : 'Sob consulta'}
                                        {quote.total &&
                                            quote.unpriced.length > 0 &&
                                            ' + itens sob consulta'}
                                    </span>
                                </li>
                            </ul>
                            <p className="flex items-start gap-2 rounded-xl bg-brand-soft p-4 text-sm text-brand">
                                <BadgeCheck
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                Os primeiros {trialDays} dias são grátis.
                                Nenhuma cobrança é feita automaticamente.
                            </p>
                            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="lg"
                                    onClick={() => setStep(0)}
                                >
                                    <ArrowLeft aria-hidden="true" />
                                    Alterar aplicações
                                </Button>
                                <Button
                                    type="button"
                                    size="lg"
                                    onClick={() => setStep(2)}
                                >
                                    Continuar
                                    <ArrowRight aria-hidden="true" />
                                </Button>
                            </div>
                        </section>
                    )}

                    {step >= 2 && (
                        <form
                            className="space-y-6"
                            onSubmit={(event) => {
                                event.preventDefault();

                                if (step === 2) {
                                    setStep(3);

                                    return;
                                }

                                form.transform((data) => ({
                                    ...data,
                                    modules: selection.selected,
                                    idempotency_key: idempotencyKey,
                                }));
                                form.post(store.url(), {
                                    preserveScroll: true,
                                    onError: (received) =>
                                        setStep(stepOfError(received)),
                                });
                            }}
                        >
                            <div>
                                <h2 className="text-lg font-bold">
                                    {step === 2
                                        ? 'Quem vai administrar a conta?'
                                        : 'Agora, os dados da empresa'}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {step === 2
                                        ? 'Você será o responsável pela empresa e poderá convidar a equipe depois.'
                                        : 'Só o nome é obrigatório. O documento pode ser preenchido depois.'}
                                </p>
                            </div>
                            {step === 2 ? (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <FormField
                                        id="name"
                                        label="Seu nome"
                                        error={errors.name}
                                        className="sm:col-span-2"
                                    >
                                        <Input
                                            id="name"
                                            required
                                            autoFocus
                                            autoComplete="name"
                                            className="h-11"
                                            value={form.data.name}
                                            aria-invalid={
                                                errors.name ? true : undefined
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        id="email"
                                        label="E-mail"
                                        hint="Usado para entrar e para confirmar o cadastro."
                                        error={errors.email}
                                        className="sm:col-span-2"
                                    >
                                        <Input
                                            id="email"
                                            type="email"
                                            required
                                            autoComplete="email"
                                            inputMode="email"
                                            className="h-11"
                                            value={form.data.email}
                                            aria-invalid={
                                                errors.email ? true : undefined
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'email',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        id="password"
                                        label="Senha"
                                        hint={passwordHint}
                                        error={errors.password}
                                    >
                                        <PasswordInput
                                            id="password"
                                            required
                                            autoComplete="new-password"
                                            className="h-11"
                                            passwordrules={passwordRules}
                                            value={form.data.password}
                                            aria-invalid={
                                                errors.password
                                                    ? true
                                                    : undefined
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'password',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        id="password_confirmation"
                                        label="Confirme a senha"
                                        error={errors.password_confirmation}
                                    >
                                        <PasswordInput
                                            id="password_confirmation"
                                            required
                                            autoComplete="new-password"
                                            className="h-11"
                                            passwordrules={passwordRules}
                                            value={
                                                form.data.password_confirmation
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'password_confirmation',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </FormField>
                                </div>
                            ) : (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <FormField
                                        id="company_name"
                                        label="Nome da empresa"
                                        error={errors.company_name}
                                    >
                                        <Input
                                            id="company_name"
                                            required
                                            autoFocus
                                            autoComplete="organization"
                                            className="h-11"
                                            value={form.data.company_name}
                                            aria-invalid={
                                                errors.company_name
                                                    ? true
                                                    : undefined
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'company_name',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        id="company_document"
                                        label="CNPJ ou CPF (opcional)"
                                        hint="MEI pode informar o CNPJ."
                                        error={errors.company_document}
                                    >
                                        <Input
                                            id="company_document"
                                            inputMode="numeric"
                                            className="h-11"
                                            value={form.data.company_document}
                                            onChange={(event) =>
                                                form.setData(
                                                    'company_document',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </FormField>
                                    <div className="rounded-xl border bg-card p-4 sm:col-span-2">
                                        <CheckboxField
                                            id="accept_terms"
                                            label={`Li e aceito os termos de uso e a política de privacidade (versão ${termsVersion}).`}
                                            checked={form.data.accept_terms}
                                            error={errors.accept_terms}
                                            onChange={(checked) =>
                                                form.setData(
                                                    'accept_terms',
                                                    checked,
                                                )
                                            }
                                        />
                                        <p className="mt-2 pl-6 text-xs text-muted-foreground">
                                            <a
                                                href={terms.url()}
                                                target="_blank"
                                                rel="noopener"
                                                className="font-medium text-brand underline underline-offset-4"
                                            >
                                                Termos de uso
                                            </a>{' '}
                                            ·{' '}
                                            <a
                                                href={privacy.url()}
                                                target="_blank"
                                                rel="noopener"
                                                className="font-medium text-brand underline underline-offset-4"
                                            >
                                                Política de privacidade
                                            </a>
                                        </p>
                                    </div>
                                </div>
                            )}
                            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="lg"
                                    onClick={() => setStep(step - 1)}
                                >
                                    <ArrowLeft aria-hidden="true" />
                                    Voltar
                                </Button>
                                <Button
                                    type="submit"
                                    size="lg"
                                    disabled={form.processing}
                                >
                                    {form.processing && <Spinner />}
                                    {step === 2
                                        ? 'Continuar'
                                        : form.processing
                                          ? 'Criando sua conta…'
                                          : 'Criar conta e começar o teste'}
                                    {!form.processing && (
                                        <ArrowRight aria-hidden="true" />
                                    )}
                                </Button>
                            </div>
                        </form>
                    )}
                </div>
                <div>{summary}</div>
            </div>
        </>
    );
}

Register.layout = {
    title: 'Monte seu VetorFlex',
    description:
        'Escolha as aplicações, confira o resumo e crie sua conta. Sem cartão de crédito.',
    wide: true,
    aside: {
        title: 'Em poucos minutos, o sistema da sua empresa no ar.',
        points: [
            'Só as aplicações que você escolher',
            'Dependências incluídas automaticamente',
            'Teste grátis, sem cobrança automática',
        ],
    },
};
