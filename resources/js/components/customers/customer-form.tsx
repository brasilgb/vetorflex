import { Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    LoaderCircle,
    LockKeyhole,
    MapPin,
    Plus,
    Search,
    Trash2,
    UsersRound,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import FormField from '@/components/form-field';
import NativeSelect from '@/components/native-select';
import NativeTextarea from '@/components/native-textarea';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCepLookup } from '@/hooks/use-cep-lookup';
import { maskCep, maskDocument, maskPhone, onlyDigits } from '@/lib/br-format';
import { ICMS_TAXPAYER_INDICATORS } from '@/lib/icms';

export type CustomerAddress = {
    id?: number | null;
    type: string;
    postal_code: string | null;
    street: string | null;
    number: string | null;
    complement: string | null;
    district: string | null;
    city: string | null;
    state: string | null;
};

export type CustomerContact = {
    id?: number | null;
    name: string;
    position: string | null;
    email: string | null;
    phone: string | null;
    whatsapp: string | null;
    is_primary: boolean;
};

export type CustomerFormData = {
    type: 'individual' | 'company';
    name: string;
    trade_name: string;
    document: string;
    birth_date: string;
    email: string;
    phone: string;
    mobile: string;
    whatsapp: string;
    state_registration: string;
    icms_taxpayer_indicator: string;
    final_consumer: string;
    municipal_registration: string;
    notes: string;
    internal_code: string;
    credit_limit: string;
    payment_terms: string;
    classification: string;
    commercial_notes: string;
    addresses: CustomerAddress[];
    contacts: CustomerContact[];
};

export type CustomerFormAbilities = {
    view_sensitive: boolean;
    manage_credit: boolean;
};

type Duplicate = { id: number; name: string };

const emptyAddress = (type: string): CustomerAddress => ({
    id: null,
    type,
    postal_code: '',
    street: '',
    number: '',
    complement: '',
    district: '',
    city: '',
    state: '',
});

export const emptyCustomer = (): CustomerFormData => ({
    type: 'individual',
    name: '',
    trade_name: '',
    document: '',
    birth_date: '',
    email: '',
    phone: '',
    mobile: '',
    whatsapp: '',
    state_registration: '',
    icms_taxpayer_indicator: '',
    final_consumer: '',
    municipal_registration: '',
    notes: '',
    internal_code: '',
    credit_limit: '',
    payment_terms: '',
    classification: '',
    commercial_notes: '',
    addresses: [emptyAddress('main')],
    contacts: [],
});

const isBlankAddress = (address: CustomerAddress) =>
    (
        [
            'postal_code',
            'street',
            'number',
            'complement',
            'district',
            'city',
            'state',
        ] as const
    ).every((field) => (address[field] ?? '').trim() === '');

const isBlankContact = (contact: CustomerContact) =>
    (['name', 'position', 'email', 'phone', 'whatsapp'] as const).every(
        (field) => (contact[field] ?? '').trim() === '',
    );

function Section({
    title,
    description,
    action,
    children,
}: {
    title: string;
    description?: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="rounded-2xl border bg-card p-5 shadow-card">
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="font-display text-base font-bold">
                        {title}
                    </h2>
                    {description && (
                        <p className="text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

/**
 * Ficha completa do cliente, usada no cadastro e na edição: dados cadastrais, contato, endereços com busca de CEP,
 * pessoas de contato e dados comerciais. Enquanto se digita documento, e-mail ou telefones, avisa sobre possíveis
 * clientes já cadastrados, sem bloquear a gravação.
 */
export default function CustomerForm({
    mode,
    customerId,
    initial,
    hasDocument = false,
    addressTypes,
    can,
    readOnly = false,
}: {
    mode: 'create' | 'edit';
    customerId?: number;
    initial: CustomerFormData;
    hasDocument?: boolean;
    addressTypes: { value: string; label: string }[];
    can: CustomerFormAbilities;
    readOnly?: boolean;
}) {
    const form = useForm<CustomerFormData>(initial);
    const errors = form.errors as Record<string, string | undefined>;
    const { lookup, loading: cepLoading } = useCepLookup();
    const [cepErrors, setCepErrors] = useState<Record<number, string>>({});
    const [duplicates, setDuplicates] = useState<Duplicate[]>([]);
    // No cadastro o documento pode ser informado por todos; na edição, só por quem pode vê-lo.
    const canEditDocument = mode === 'create' || can.view_sensitive;
    const canSeeBirthDate = mode === 'create' || can.view_sensitive;

    const {
        document: documentValue,
        email,
        phone,
        mobile,
        whatsapp,
    } = form.data;

    useEffect(() => {
        if (readOnly) {
            return;
        }

        const phones = [phone, mobile, whatsapp].filter(
            (value) => onlyDigits(value).length >= 8,
        );
        const documentDigits = documentValue.replace(/[^0-9A-Za-z]/g, '');

        if (
            documentDigits.length < 11 &&
            !email.includes('@') &&
            phones.length === 0
        ) {
            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(() => {
            const params = new URLSearchParams();

            if (documentDigits.length >= 11) {
                params.set('document', documentDigits);
            }

            if (email.includes('@')) {
                params.set('email', email.trim());
            }

            phones.forEach((value) => params.append('phones[]', value));

            if (customerId !== undefined) {
                params.set('exclude', String(customerId));
            }

            fetch(`/customers/duplicates?${params.toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            })
                .then((response) => (response.ok ? response.json() : null))
                .then((body: { matches?: Duplicate[] } | null) =>
                    setDuplicates(body?.matches ?? []),
                )
                .catch(() => undefined);
        }, 450);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [documentValue, email, phone, mobile, whatsapp, customerId, readOnly]);

    const hasDuplicateInput =
        documentValue.replace(/[^0-9A-Za-z]/g, '').length >= 11 ||
        email.includes('@') ||
        [phone, mobile, whatsapp].some(
            (value) => onlyDigits(value).length >= 8,
        );
    const visibleDuplicates = hasDuplicateInput ? duplicates : [];

    const setAddress = (
        index: number,
        changes: Partial<Omit<CustomerAddress, 'id'>>,
    ) =>
        form.setData((data) => ({
            ...data,
            addresses: data.addresses.map((item, itemIndex) =>
                itemIndex === index ? { ...item, ...changes } : item,
            ),
        }));
    const setContact = (
        index: number,
        field: keyof CustomerContact,
        value: string | boolean,
    ) =>
        form.setData(
            'contacts',
            form.data.contacts.map((item, itemIndex) =>
                itemIndex === index ? { ...item, [field]: value } : item,
            ),
        );

    async function searchCep(index: number, cep: string) {
        const result = await lookup(cep, index);

        if (typeof result === 'string') {
            setCepErrors((current) => ({ ...current, [index]: result }));

            return;
        }

        setCepErrors((current) => {
            const next = { ...current };
            delete next[index];

            return next;
        });
        form.setData((data) => ({
            ...data,
            addresses: data.addresses.map((item, itemIndex) =>
                itemIndex === index
                    ? {
                          ...item,
                          street: result.street || item.street,
                          district: result.district || item.district,
                          city: result.city,
                          state: result.state,
                          complement: item.complement || result.complement,
                      }
                    : item,
            ),
        }));
        window.setTimeout(
            () =>
                window.document
                    .getElementById(`address-${index}-number`)
                    ?.focus(),
            0,
        );
    }

    type TextField = Exclude<
        keyof CustomerFormData,
        'addresses' | 'contacts' | 'type'
    >;
    const text = (
        id: TextField,
        label: string,
        options: {
            type?: string;
            className?: string;
            inputMode?: 'numeric' | 'tel' | 'email' | 'decimal';
            mask?: (value: string) => string;
            placeholder?: string;
            required?: boolean;
            hint?: string;
        } = {},
    ) => (
        <FormField
            id={`customer-${id}`}
            label={label}
            error={errors[id]}
            hint={options.hint}
            className={options.className}
        >
            <Input
                id={`customer-${id}`}
                type={options.type ?? 'text'}
                inputMode={options.inputMode}
                placeholder={options.placeholder}
                required={options.required}
                disabled={readOnly}
                value={form.data[id]}
                aria-invalid={errors[id] ? true : undefined}
                onChange={(event) =>
                    form.setData(
                        id,
                        options.mask
                            ? options.mask(event.target.value)
                            : event.target.value,
                    )
                }
            />
        </FormField>
    );

    return (
        <form
            className="grid gap-6 xl:grid-cols-[1fr_22rem]"
            autoComplete="off"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    ...data,
                    addresses: data.addresses.filter(
                        (address) => !isBlankAddress(address),
                    ),
                    contacts: data.contacts.filter(
                        (contact) => !isBlankContact(contact),
                    ),
                }));

                if (mode === 'create') {
                    form.post('/customers');
                } else {
                    form.put(`/customers/${customerId}`, {
                        preserveScroll: true,
                    });
                }
            }}
        >
            <div className="min-w-0 space-y-6">
                {visibleDuplicates.length > 0 && (
                    <div
                        role="status"
                        className="flex flex-col gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-amber-950 sm:flex-row sm:items-center sm:justify-between dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100"
                    >
                        <div className="flex items-start gap-2">
                            <AlertTriangle
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <div>
                                <p className="text-sm font-medium">
                                    Possível cliente já cadastrado
                                </p>
                                <p className="text-xs opacity-80">
                                    Mesmo documento, e-mail ou telefone. Confira
                                    antes de salvar; o aviso não impede o
                                    cadastro.
                                </p>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {visibleDuplicates.map((duplicate) => (
                                <Button
                                    key={duplicate.id}
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    asChild
                                >
                                    <Link href={`/customers/${duplicate.id}`}>
                                        {duplicate.name}
                                    </Link>
                                </Button>
                            ))}
                        </div>
                    </div>
                )}

                <Section title="Dados cadastrais">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="customer-type"
                            label="Tipo"
                            error={errors.type}
                        >
                            <NativeSelect
                                id="customer-type"
                                disabled={readOnly}
                                value={form.data.type}
                                onChange={(event) => {
                                    const type = event.target.value as
                                        | 'individual'
                                        | 'company';
                                    form.setData((data) => ({
                                        ...data,
                                        type,
                                        document: canEditDocument
                                            ? maskDocument(data.document, type)
                                            : data.document,
                                    }));
                                }}
                            >
                                <option value="individual">
                                    Pessoa física
                                </option>
                                <option value="company">Pessoa jurídica</option>
                            </NativeSelect>
                        </FormField>
                        {canEditDocument ? (
                            text(
                                'document',
                                form.data.type === 'company' ? 'CNPJ' : 'CPF',
                                {
                                    inputMode:
                                        form.data.type === 'company'
                                            ? undefined
                                            : 'numeric',
                                    mask: (value) =>
                                        maskDocument(value, form.data.type),
                                    placeholder:
                                        form.data.type === 'company'
                                            ? '00.000.000/0000-00'
                                            : '000.000.000-00',
                                },
                            )
                        ) : (
                            <div className="grid content-start gap-2">
                                <span className="text-sm font-medium">
                                    Documento
                                </span>
                                <p className="flex h-9 items-center gap-2 rounded-md bg-muted px-3 text-sm text-muted-foreground">
                                    <LockKeyhole
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {hasDocument
                                        ? 'Informado (acesso restrito)'
                                        : 'Não informado'}
                                </p>
                            </div>
                        )}
                        {text(
                            'name',
                            form.data.type === 'company'
                                ? 'Razão social'
                                : 'Nome completo',
                            { className: 'sm:col-span-2', required: true },
                        )}
                        {form.data.type === 'company'
                            ? text('trade_name', 'Nome fantasia')
                            : canSeeBirthDate &&
                              text('birth_date', 'Data de nascimento', {
                                  type: 'date',
                              })}
                        {text('internal_code', 'Código do cliente', {
                            hint: 'Opcional. Único na empresa; também serve na busca.',
                        })}
                    </div>
                </Section>

                <Section
                    title="Dados fiscais"
                    description="Sugeridos ao preparar uma NF-e, onde podem ser revistos. Ter inscrição estadual não define sozinho que o cliente é contribuinte."
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="customer-icms_taxpayer_indicator"
                            label="Indicador de contribuinte do ICMS"
                            error={errors.icms_taxpayer_indicator}
                        >
                            <NativeSelect
                                id="customer-icms_taxpayer_indicator"
                                disabled={readOnly}
                                value={form.data.icms_taxpayer_indicator}
                                onChange={(event) =>
                                    form.setData(
                                        'icms_taxpayer_indicator',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">Não informado</option>
                                {ICMS_TAXPAYER_INDICATORS.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.value} — {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        {text('state_registration', 'Inscrição estadual', {
                            hint: 'Com os zeros à esquerda. Obrigatória para contribuinte.',
                        })}
                        <FormField
                            id="customer-final_consumer"
                            label="Consumidor final"
                            hint="Compra para uso próprio, e não para revenda ou industrialização."
                            error={errors.final_consumer}
                        >
                            <NativeSelect
                                id="customer-final_consumer"
                                disabled={readOnly}
                                value={form.data.final_consumer}
                                onChange={(event) =>
                                    form.setData(
                                        'final_consumer',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">Não informado</option>
                                <option value="1">Sim</option>
                                <option value="0">Não</option>
                            </NativeSelect>
                        </FormField>
                        {form.data.type === 'company' &&
                            text(
                                'municipal_registration',
                                'Inscrição municipal',
                            )}
                    </div>
                </Section>

                <Section title="Contato">
                    <div className="grid gap-4 sm:grid-cols-3">
                        {text('email', 'E-mail', {
                            type: 'email',
                            inputMode: 'email',
                            className: 'sm:col-span-3',
                        })}
                        {text('mobile', 'Celular', {
                            type: 'tel',
                            inputMode: 'tel',
                            mask: maskPhone,
                            placeholder: '(00) 00000-0000',
                        })}
                        {text('whatsapp', 'WhatsApp', {
                            type: 'tel',
                            inputMode: 'tel',
                            mask: maskPhone,
                            placeholder: '(00) 00000-0000',
                        })}
                        {text('phone', 'Telefone fixo', {
                            type: 'tel',
                            inputMode: 'tel',
                            mask: maskPhone,
                            placeholder: '(00) 0000-0000',
                        })}
                    </div>
                    {!readOnly && form.data.mobile !== '' && (
                        <Button
                            type="button"
                            variant="link"
                            size="sm"
                            className="mt-2 h-auto px-0"
                            disabled={form.data.whatsapp === form.data.mobile}
                            onClick={() =>
                                form.setData('whatsapp', form.data.mobile)
                            }
                        >
                            O WhatsApp é o mesmo número do celular
                        </Button>
                    )}
                </Section>

                <Section
                    title="Endereços"
                    description="Digite o CEP para preencher o endereço. Principal, cobrança, entrega e outros."
                    action={
                        !readOnly && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    form.setData('addresses', [
                                        ...form.data.addresses,
                                        emptyAddress(
                                            form.data.addresses.length === 0
                                                ? 'main'
                                                : 'delivery',
                                        ),
                                    ])
                                }
                            >
                                <Plus aria-hidden="true" />
                                Adicionar endereço
                            </Button>
                        )
                    }
                >
                    {form.data.addresses.length === 0 ? (
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <MapPin className="size-4" aria-hidden="true" />
                            Nenhum endereço cadastrado.
                        </p>
                    ) : (
                        <div className="space-y-4">
                            {form.data.addresses.map((address, index) => (
                                <fieldset
                                    key={address.id ?? `new-${index}`}
                                    className="grid gap-3 rounded-xl border p-4 sm:grid-cols-6"
                                >
                                    <legend className="sr-only">
                                        Endereço {index + 1}
                                    </legend>
                                    <FormField
                                        id={`address-${index}-type`}
                                        label="Tipo"
                                        error={
                                            errors[`addresses.${index}.type`]
                                        }
                                        className="sm:col-span-2"
                                    >
                                        <NativeSelect
                                            id={`address-${index}-type`}
                                            disabled={readOnly}
                                            value={address.type}
                                            onChange={(event) =>
                                                setAddress(index, {
                                                    type: event.target.value,
                                                })
                                            }
                                        >
                                            {addressTypes.map((option) => (
                                                <option
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                    <FormField
                                        id={`address-${index}-postal_code`}
                                        label="CEP"
                                        error={
                                            cepErrors[index] ??
                                            errors[
                                                `addresses.${index}.postal_code`
                                            ]
                                        }
                                        className="sm:col-span-2"
                                    >
                                        <div className="flex gap-2">
                                            <Input
                                                id={`address-${index}-postal_code`}
                                                inputMode="numeric"
                                                placeholder="00000-000"
                                                disabled={readOnly}
                                                value={
                                                    address.postal_code ?? ''
                                                }
                                                onChange={(event) => {
                                                    const value = maskCep(
                                                        event.target.value,
                                                    );
                                                    const previous = onlyDigits(
                                                        address.postal_code,
                                                    );
                                                    setAddress(index, {
                                                        postal_code: value,
                                                    });

                                                    if (
                                                        onlyDigits(value)
                                                            .length === 8 &&
                                                        previous.length !== 8
                                                    ) {
                                                        void searchCep(
                                                            index,
                                                            value,
                                                        );
                                                    }
                                                }}
                                            />
                                            {!readOnly && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    aria-label="Buscar endereço pelo CEP"
                                                    title="Buscar endereço pelo CEP"
                                                    disabled={
                                                        cepLoading === index ||
                                                        onlyDigits(
                                                            address.postal_code,
                                                        ).length !== 8
                                                    }
                                                    onClick={() =>
                                                        void searchCep(
                                                            index,
                                                            address.postal_code ??
                                                                '',
                                                        )
                                                    }
                                                >
                                                    {cepLoading === index ? (
                                                        <LoaderCircle
                                                            className="animate-spin"
                                                            aria-hidden="true"
                                                        />
                                                    ) : (
                                                        <Search aria-hidden="true" />
                                                    )}
                                                </Button>
                                            )}
                                        </div>
                                    </FormField>
                                    {(
                                        [
                                            ['state', 'UF', 'sm:col-span-2'],
                                            [
                                                'street',
                                                'Logradouro',
                                                'sm:col-span-4',
                                            ],
                                            [
                                                'number',
                                                'Número',
                                                'sm:col-span-2',
                                            ],
                                            [
                                                'complement',
                                                'Complemento',
                                                'sm:col-span-2',
                                            ],
                                            [
                                                'district',
                                                'Bairro',
                                                'sm:col-span-2',
                                            ],
                                            ['city', 'Cidade', 'sm:col-span-2'],
                                        ] as const
                                    ).map(([field, label, span]) => (
                                        <FormField
                                            key={field}
                                            id={`address-${index}-${field}`}
                                            label={label}
                                            error={
                                                errors[
                                                    `addresses.${index}.${field}`
                                                ]
                                            }
                                            className={span}
                                        >
                                            <Input
                                                id={`address-${index}-${field}`}
                                                disabled={readOnly}
                                                maxLength={
                                                    field === 'state'
                                                        ? 2
                                                        : undefined
                                                }
                                                value={address[field] ?? ''}
                                                onChange={(event) =>
                                                    setAddress(index, {
                                                        [field]:
                                                            field === 'state'
                                                                ? event.target.value.toUpperCase()
                                                                : event.target
                                                                      .value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                    ))}
                                    {!readOnly && (
                                        <div className="flex justify-end sm:col-span-6">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive-foreground"
                                                onClick={() =>
                                                    form.setData(
                                                        'addresses',
                                                        form.data.addresses.filter(
                                                            (_, itemIndex) =>
                                                                itemIndex !==
                                                                index,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 aria-hidden="true" />
                                                Remover endereço
                                            </Button>
                                        </div>
                                    )}
                                </fieldset>
                            ))}
                        </div>
                    )}
                </Section>

                <Section
                    title="Pessoas de contato"
                    description="Quem atender no cliente: responsável, financeiro, compras."
                    action={
                        !readOnly && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    form.setData('contacts', [
                                        ...form.data.contacts,
                                        {
                                            id: null,
                                            name: '',
                                            position: '',
                                            email: '',
                                            phone: '',
                                            whatsapp: '',
                                            is_primary:
                                                form.data.contacts.length === 0,
                                        },
                                    ])
                                }
                            >
                                <Plus aria-hidden="true" />
                                Adicionar contato
                            </Button>
                        )
                    }
                >
                    {form.data.contacts.length === 0 ? (
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <UsersRound className="size-4" aria-hidden="true" />
                            Nenhuma pessoa de contato.
                        </p>
                    ) : (
                        <div className="space-y-4">
                            {form.data.contacts.map((contact, index) => (
                                <fieldset
                                    key={contact.id ?? `new-${index}`}
                                    className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2"
                                >
                                    <legend className="sr-only">
                                        Contato {index + 1}
                                    </legend>
                                    {(
                                        [
                                            ['name', 'Nome', false],
                                            ['position', 'Cargo', false],
                                            ['email', 'E-mail', false],
                                            ['phone', 'Telefone', true],
                                            ['whatsapp', 'WhatsApp', true],
                                        ] as const
                                    ).map(([field, label, isPhone]) => (
                                        <FormField
                                            key={field}
                                            id={`contact-${index}-${field}`}
                                            label={label}
                                            error={
                                                errors[
                                                    `contacts.${index}.${field}`
                                                ]
                                            }
                                        >
                                            <Input
                                                id={`contact-${index}-${field}`}
                                                type={
                                                    field === 'email'
                                                        ? 'email'
                                                        : isPhone
                                                          ? 'tel'
                                                          : 'text'
                                                }
                                                disabled={readOnly}
                                                required={field === 'name'}
                                                value={contact[field] ?? ''}
                                                onChange={(event) =>
                                                    setContact(
                                                        index,
                                                        field,
                                                        isPhone
                                                            ? maskPhone(
                                                                  event.target
                                                                      .value,
                                                              )
                                                            : event.target
                                                                  .value,
                                                    )
                                                }
                                            />
                                        </FormField>
                                    ))}
                                    {!readOnly && (
                                        <div className="flex items-end justify-end">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive-foreground"
                                                onClick={() =>
                                                    form.setData(
                                                        'contacts',
                                                        form.data.contacts.filter(
                                                            (_, itemIndex) =>
                                                                itemIndex !==
                                                                index,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 aria-hidden="true" />
                                                Remover contato
                                            </Button>
                                        </div>
                                    )}
                                </fieldset>
                            ))}
                        </div>
                    )}
                </Section>
            </div>

            <div className="space-y-6">
                <Section title="Comercial">
                    <div className="grid gap-4">
                        {can.manage_credit ? (
                            text('credit_limit', 'Limite de crédito (R$)', {
                                inputMode: 'decimal',
                            })
                        ) : (
                            <p className="flex items-center gap-2 rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground">
                                <LockKeyhole
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Limite de crédito: acesso restrito
                            </p>
                        )}
                        {text('payment_terms', 'Condições de pagamento', {
                            placeholder: 'Ex.: 30/60 dias',
                        })}
                        {text('classification', 'Classificação', {
                            placeholder: 'Ex.: Varejo, Atacado, VIP',
                        })}
                        <FormField
                            id="customer-commercial_notes"
                            label="Observações comerciais"
                            error={errors.commercial_notes}
                        >
                            <NativeTextarea
                                id="customer-commercial_notes"
                                disabled={readOnly}
                                value={form.data.commercial_notes}
                                onChange={(event) =>
                                    form.setData(
                                        'commercial_notes',
                                        event.target.value,
                                    )
                                }
                            />
                        </FormField>
                        <FormField
                            id="customer-notes"
                            label="Observações gerais"
                            error={errors.notes}
                        >
                            <NativeTextarea
                                id="customer-notes"
                                disabled={readOnly}
                                value={form.data.notes}
                                onChange={(event) =>
                                    form.setData('notes', event.target.value)
                                }
                            />
                        </FormField>
                    </div>
                </Section>
                {!readOnly && (
                    <div className="rounded-2xl border bg-card p-4 shadow-card xl:sticky xl:top-20">
                        <Button
                            className="w-full"
                            size="lg"
                            disabled={
                                form.processing ||
                                (mode === 'edit' && !form.isDirty)
                            }
                        >
                            {form.processing
                                ? 'Salvando…'
                                : mode === 'create'
                                  ? 'Cadastrar cliente'
                                  : 'Salvar alterações'}
                        </Button>
                        {form.hasErrors && (
                            <p
                                role="alert"
                                className="mt-2 text-sm text-destructive-foreground"
                            >
                                Confira os campos destacados.
                            </p>
                        )}
                    </div>
                )}
            </div>
        </form>
    );
}
