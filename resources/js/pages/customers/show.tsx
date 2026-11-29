import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    LockKeyhole,
    MapPin,
    Plus,
    Trash2,
    UserRound,
    UsersRound,
} from 'lucide-react';
import ConfirmButton from '@/components/confirm-button';
import FormField from '@/components/form-field';
import NativeSelect from '@/components/native-select';
import NativeTextarea from '@/components/native-textarea';
import PageHeader from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Address = {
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

type Contact = {
    id?: number | null;
    name: string;
    position: string | null;
    email: string | null;
    phone: string | null;
    whatsapp: string | null;
    is_primary: boolean;
};

type Customer = {
    id: number;
    type: 'individual' | 'company';
    name: string;
    trade_name: string | null;
    document: string | null;
    has_document: boolean;
    birth_date: string | null;
    email: string | null;
    phone: string | null;
    mobile: string | null;
    whatsapp: string | null;
    state_registration: string | null;
    municipal_registration: string | null;
    notes: string | null;
    is_active: boolean;
    profile: {
        credit_limit: string | null;
        payment_terms: string | null;
        classification: string | null;
        commercial_notes: string | null;
    };
    addresses: Address[];
    contacts: Contact[];
};

type Abilities = Record<
    'update' | 'deactivate' | 'reactivate' | 'view_sensitive' | 'manage_credit',
    boolean
>;

function Section({
    title,
    description,
    action,
    children,
}: {
    title: string;
    description?: string;
    action?: React.ReactNode;
    children: React.ReactNode;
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

export default function CustomerShow({
    customer,
    addressTypes,
    can,
}: {
    customer: Customer;
    addressTypes: { value: string; label: string }[];
    can: Abilities;
}) {
    const readOnly = !can.update;
    const form = useForm({
        type: customer.type,
        name: customer.name,
        trade_name: customer.trade_name ?? '',
        document: customer.document ?? '',
        birth_date: customer.birth_date ?? '',
        email: customer.email ?? '',
        phone: customer.phone ?? '',
        mobile: customer.mobile ?? '',
        whatsapp: customer.whatsapp ?? '',
        state_registration: customer.state_registration ?? '',
        municipal_registration: customer.municipal_registration ?? '',
        notes: customer.notes ?? '',
        credit_limit: customer.profile.credit_limit ?? '',
        payment_terms: customer.profile.payment_terms ?? '',
        classification: customer.profile.classification ?? '',
        commercial_notes: customer.profile.commercial_notes ?? '',
        addresses: customer.addresses,
        contacts: customer.contacts,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const setAddress = (index: number, field: keyof Address, value: string) =>
        form.setData(
            'addresses',
            form.data.addresses.map((item, itemIndex) =>
                itemIndex === index ? { ...item, [field]: value } : item,
            ),
        );
    const setContact = (
        index: number,
        field: keyof Contact,
        value: string | boolean,
    ) =>
        form.setData(
            'contacts',
            form.data.contacts.map((item, itemIndex) =>
                itemIndex === index ? { ...item, [field]: value } : item,
            ),
        );
    const text = (
        id: Exclude<keyof typeof form.data, 'addresses' | 'contacts' | 'type'>,
        label: string,
        options: {
            type?: string;
            className?: string;
            inputMode?: 'numeric' | 'tel' | 'email';
        } = {},
    ) => (
        <FormField
            id={`customer-${id}`}
            label={label}
            error={errors[id]}
            className={options.className}
        >
            <Input
                id={`customer-${id}`}
                type={options.type ?? 'text'}
                inputMode={options.inputMode}
                disabled={readOnly}
                value={form.data[id]}
                onChange={(event) => form.setData(id, event.target.value)}
            />
        </FormField>
    );

    return (
        <>
            <Head title={customer.name} />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    module="customers"
                    icon={customer.type === 'company' ? Building2 : UserRound}
                    title={customer.name}
                    description={
                        <span className="inline-flex flex-wrap items-center gap-2">
                            {customer.type === 'company'
                                ? 'Pessoa jurídica'
                                : 'Pessoa física'}
                            <Badge
                                variant={
                                    customer.is_active ? 'secondary' : 'outline'
                                }
                            >
                                {customer.is_active ? 'Ativo' : 'Inativo'}
                            </Badge>
                        </span>
                    }
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href="/customers">
                                    <ArrowLeft aria-hidden="true" />
                                    Clientes
                                </Link>
                            </Button>
                            {customer.is_active && can.deactivate && (
                                <ConfirmButton
                                    variant="outline"
                                    route={{
                                        url: `/customers/${customer.id}/deactivate`,
                                        method: 'patch',
                                    }}
                                    title="Inativar cliente?"
                                    description="O cliente deixa de aparecer nas novas operações. Vendas, cobranças e documentos já registrados continuam preservados."
                                    confirmLabel="Inativar"
                                >
                                    Inativar
                                </ConfirmButton>
                            )}
                            {!customer.is_active && can.reactivate && (
                                <ConfirmButton
                                    variant="outline"
                                    route={{
                                        url: `/customers/${customer.id}/reactivate`,
                                        method: 'patch',
                                    }}
                                    title="Reativar cliente?"
                                    description="O cliente volta a ficar disponível nas operações."
                                    confirmLabel="Reativar"
                                >
                                    Reativar
                                </ConfirmButton>
                            )}
                        </>
                    }
                />

                <form
                    className="grid gap-6 xl:grid-cols-[1fr_22rem]"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.put(`/customers/${customer.id}`, {
                            preserveScroll: true,
                        });
                    }}
                >
                    <div className="min-w-0 space-y-6">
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
                                        onChange={(event) =>
                                            form.setData(
                                                'type',
                                                event.target.value as
                                                    | 'individual'
                                                    | 'company',
                                            )
                                        }
                                    >
                                        <option value="individual">
                                            Pessoa física
                                        </option>
                                        <option value="company">
                                            Pessoa jurídica
                                        </option>
                                    </NativeSelect>
                                </FormField>
                                {can.view_sensitive ? (
                                    text(
                                        'document',
                                        form.data.type === 'company'
                                            ? 'CNPJ'
                                            : 'CPF',
                                        { inputMode: 'numeric' },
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
                                            {customer.has_document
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
                                    { className: 'sm:col-span-2' },
                                )}
                                {form.data.type === 'company'
                                    ? text('trade_name', 'Nome fantasia')
                                    : can.view_sensitive &&
                                      text('birth_date', 'Data de nascimento', {
                                          type: 'date',
                                      })}
                                {form.data.type === 'company' && (
                                    <>
                                        {text(
                                            'state_registration',
                                            'Inscrição estadual',
                                        )}
                                        {text(
                                            'municipal_registration',
                                            'Inscrição municipal',
                                        )}
                                    </>
                                )}
                            </div>
                        </Section>

                        <Section title="Contato">
                            <div className="grid gap-4 sm:grid-cols-2">
                                {text('email', 'E-mail', {
                                    type: 'email',
                                    inputMode: 'email',
                                    className: 'sm:col-span-2',
                                })}
                                {text('mobile', 'Celular', {
                                    type: 'tel',
                                    inputMode: 'tel',
                                })}
                                {text('whatsapp', 'WhatsApp', {
                                    type: 'tel',
                                    inputMode: 'tel',
                                })}
                                {text('phone', 'Telefone fixo', {
                                    type: 'tel',
                                    inputMode: 'tel',
                                })}
                            </div>
                        </Section>

                        <Section
                            title="Endereços"
                            description="Principal, cobrança, entrega e outros."
                            action={
                                !readOnly && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            form.setData('addresses', [
                                                ...form.data.addresses,
                                                {
                                                    id: null,
                                                    type:
                                                        form.data.addresses
                                                            .length === 0
                                                            ? 'main'
                                                            : 'delivery',
                                                    postal_code: '',
                                                    street: '',
                                                    number: '',
                                                    complement: '',
                                                    district: '',
                                                    city: '',
                                                    state: '',
                                                },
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
                                    <MapPin
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Nenhum endereço cadastrado.
                                </p>
                            ) : (
                                <div className="space-y-4">
                                    {form.data.addresses.map(
                                        (address, index) => (
                                            <fieldset
                                                key={
                                                    address.id ?? `new-${index}`
                                                }
                                                className="grid gap-3 rounded-xl border p-4 sm:grid-cols-6"
                                            >
                                                <legend className="sr-only">
                                                    Endereço {index + 1}
                                                </legend>
                                                <FormField
                                                    id={`address-${index}-type`}
                                                    label="Tipo"
                                                    error={
                                                        errors[
                                                            `addresses.${index}.type`
                                                        ]
                                                    }
                                                    className="sm:col-span-2"
                                                >
                                                    <NativeSelect
                                                        id={`address-${index}-type`}
                                                        disabled={readOnly}
                                                        value={address.type}
                                                        onChange={(event) =>
                                                            setAddress(
                                                                index,
                                                                'type',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    >
                                                        {addressTypes.map(
                                                            (option) => (
                                                                <option
                                                                    key={
                                                                        option.value
                                                                    }
                                                                    value={
                                                                        option.value
                                                                    }
                                                                >
                                                                    {
                                                                        option.label
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </NativeSelect>
                                                </FormField>
                                                {(
                                                    [
                                                        [
                                                            'postal_code',
                                                            'CEP',
                                                            'sm:col-span-2',
                                                        ],
                                                        [
                                                            'state',
                                                            'UF',
                                                            'sm:col-span-2',
                                                        ],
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
                                                        [
                                                            'city',
                                                            'Cidade',
                                                            'sm:col-span-2',
                                                        ],
                                                    ] as const
                                                ).map(
                                                    ([field, label, span]) => (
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
                                                                disabled={
                                                                    readOnly
                                                                }
                                                                maxLength={
                                                                    field ===
                                                                    'state'
                                                                        ? 2
                                                                        : undefined
                                                                }
                                                                value={
                                                                    address[
                                                                        field
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setAddress(
                                                                        index,
                                                                        field,
                                                                        field ===
                                                                            'state'
                                                                            ? event.target.value.toUpperCase()
                                                                            : event
                                                                                  .target
                                                                                  .value,
                                                                    )
                                                                }
                                                            />
                                                        </FormField>
                                                    ),
                                                )}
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
                                                                        (
                                                                            _,
                                                                            itemIndex,
                                                                        ) =>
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
                                        ),
                                    )}
                                </div>
                            )}
                        </Section>

                        <Section
                            title="Pessoas de contato"
                            description="Quem atender na empresa do cliente."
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
                                                        form.data.contacts
                                                            .length === 0,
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
                                    <UsersRound
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Nenhuma pessoa de contato.
                                </p>
                            ) : (
                                <div className="space-y-4">
                                    {form.data.contacts.map(
                                        (contact, index) => (
                                            <fieldset
                                                key={
                                                    contact.id ?? `new-${index}`
                                                }
                                                className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2"
                                            >
                                                <legend className="sr-only">
                                                    Contato {index + 1}
                                                </legend>
                                                {(
                                                    [
                                                        ['name', 'Nome'],
                                                        ['position', 'Cargo'],
                                                        ['email', 'E-mail'],
                                                        ['phone', 'Telefone'],
                                                        [
                                                            'whatsapp',
                                                            'WhatsApp',
                                                        ],
                                                    ] as const
                                                ).map(([field, label]) => (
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
                                                            disabled={readOnly}
                                                            required={
                                                                field === 'name'
                                                            }
                                                            value={
                                                                contact[
                                                                    field
                                                                ] ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setContact(
                                                                    index,
                                                                    field,
                                                                    event.target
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
                                                                        (
                                                                            _,
                                                                            itemIndex,
                                                                        ) =>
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
                                        ),
                                    )}
                                </div>
                            )}
                        </Section>
                    </div>

                    <div className="space-y-6">
                        <Section title="Comercial">
                            <div className="grid gap-4">
                                {can.manage_credit ? (
                                    text(
                                        'credit_limit',
                                        'Limite de crédito (R$)',
                                        {
                                            inputMode: 'numeric',
                                        },
                                    )
                                ) : (
                                    <p className="flex items-center gap-2 rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground">
                                        <LockKeyhole
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Limite de crédito: acesso restrito
                                    </p>
                                )}
                                {text(
                                    'payment_terms',
                                    'Condições de pagamento',
                                )}
                                {text('classification', 'Classificação')}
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
                                            form.setData(
                                                'notes',
                                                event.target.value,
                                            )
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
                                    disabled={form.processing || !form.isDirty}
                                >
                                    {form.processing
                                        ? 'Salvando…'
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
            </div>
        </>
    );
}

CustomerShow.layout = {
    breadcrumbs: [{ title: 'Clientes', href: '/customers' }],
};
