import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, UserPlus } from 'lucide-react';
import CustomerForm, {
    emptyCustomer,
} from '@/components/customers/customer-form';
import PageHeader from '@/components/page-header';
import { Button } from '@/components/ui/button';

export default function CustomerCreate({
    addressTypes,
    can,
}: {
    addressTypes: { value: string; label: string }[];
    can: { view_sensitive: boolean; manage_credit: boolean };
}) {
    return (
        <>
            <Head title="Novo cliente" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    module="customers"
                    icon={UserPlus}
                    title="Novo cliente"
                    description="Só o nome é obrigatório. Digite o CEP para preencher o endereço."
                    actions={
                        <Button variant="outline" asChild>
                            <Link href="/customers">
                                <ArrowLeft aria-hidden="true" />
                                Clientes
                            </Link>
                        </Button>
                    }
                />
                <CustomerForm
                    mode="create"
                    initial={emptyCustomer()}
                    addressTypes={addressTypes}
                    can={can}
                />
            </div>
        </>
    );
}

CustomerCreate.layout = {
    breadcrumbs: [
        { title: 'Clientes', href: '/customers' },
        { title: 'Novo cliente', href: '/customers/create' },
    ],
};
