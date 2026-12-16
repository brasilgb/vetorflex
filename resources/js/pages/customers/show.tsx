import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Building2, UserRound } from 'lucide-react';
import ConfirmButton from '@/components/confirm-button';
import CustomerForm from '@/components/customers/customer-form';
import type {
    CustomerAddress,
    CustomerContact,
} from '@/components/customers/customer-form';
import PageHeader from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { yesNoValue } from '@/lib/icms';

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
    icms_taxpayer_indicator: number | null;
    final_consumer: boolean | null;
    municipal_registration: string | null;
    notes: string | null;
    is_active: boolean;
    profile: {
        credit_limit: string | null;
        payment_terms: string | null;
        classification: string | null;
        commercial_notes: string | null;
        internal_code: string | null;
    };
    addresses: CustomerAddress[];
    contacts: CustomerContact[];
};

type Abilities = Record<
    'update' | 'deactivate' | 'reactivate' | 'view_sensitive' | 'manage_credit',
    boolean
>;

export default function CustomerShow({
    customer,
    addressTypes,
    can,
}: {
    customer: Customer;
    addressTypes: { value: string; label: string }[];
    can: Abilities;
}) {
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

                <CustomerForm
                    key={customer.id}
                    mode="edit"
                    customerId={customer.id}
                    hasDocument={customer.has_document}
                    readOnly={!can.update}
                    addressTypes={addressTypes}
                    can={can}
                    initial={{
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
                        icms_taxpayer_indicator: String(
                            customer.icms_taxpayer_indicator ?? '',
                        ),
                        final_consumer: yesNoValue(customer.final_consumer),
                        municipal_registration:
                            customer.municipal_registration ?? '',
                        notes: customer.notes ?? '',
                        internal_code: customer.profile.internal_code ?? '',
                        credit_limit: customer.profile.credit_limit ?? '',
                        payment_terms: customer.profile.payment_terms ?? '',
                        classification: customer.profile.classification ?? '',
                        commercial_notes:
                            customer.profile.commercial_notes ?? '',
                        addresses: customer.addresses,
                        contacts: customer.contacts,
                    }}
                />
            </div>
        </>
    );
}

CustomerShow.layout = {
    breadcrumbs: [{ title: 'Clientes', href: '/customers' }],
};
