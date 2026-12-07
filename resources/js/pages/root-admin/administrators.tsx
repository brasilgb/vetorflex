import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DataTable, Td } from '@/components/data-table';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import NativeTextarea from '@/components/native-textarea';
import PasswordInput from '@/components/password-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { home } from '@/routes/root-admin';
import { destroy, index, store } from '@/routes/root-admin/administrators';

type Administrator = {
    id: number;
    name: string;
    email: string;
    created_at: string | null;
    is_current: boolean;
};

function CreateAdministratorDialog() {
    const [isOpen, setIsOpen] = useState(false);
    const form = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    return (
        <Dialog
            open={isOpen}
            onOpenChange={(open) => {
                setIsOpen(open);
                form.reset();
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>
                <Button>Cadastrar administrador</Button>
            </DialogTrigger>
            <DialogContent>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(store.url(), {
                            preserveScroll: true,
                            onSuccess: () => {
                                setIsOpen(false);
                                form.reset();
                            },
                            onError: () =>
                                form.reset('password', 'password_confirmation'),
                        });
                    }}
                >
                    <DialogTitle>Cadastrar administrador</DialogTitle>
                    <DialogDescription>
                        Cria um novo usuário com acesso ao painel da plataforma.
                        Um e-mail já cadastrado é recusado: o painel não eleva
                        usuários existentes.
                    </DialogDescription>
                    <FormField
                        id="administrator-name"
                        label="Nome"
                        error={form.errors.name}
                    >
                        <Input
                            id="administrator-name"
                            required
                            maxLength={255}
                            autoComplete="off"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        id="administrator-email"
                        label="E-mail"
                        error={form.errors.email}
                    >
                        <Input
                            id="administrator-email"
                            type="email"
                            required
                            maxLength={255}
                            autoComplete="off"
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        id="administrator-password"
                        label="Senha"
                        hint="Mínimo de 8 caracteres; pode ser só números."
                        error={form.errors.password}
                    >
                        <PasswordInput
                            id="administrator-password"
                            required
                            minLength={8}
                            maxLength={255}
                            autoComplete="new-password"
                            value={form.data.password}
                            onChange={(event) =>
                                form.setData('password', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        id="administrator-password-confirmation"
                        label="Confirme a senha"
                        error={form.errors.password_confirmation}
                    >
                        <PasswordInput
                            id="administrator-password-confirmation"
                            required
                            minLength={8}
                            maxLength={255}
                            autoComplete="new-password"
                            value={form.data.password_confirmation}
                            onChange={(event) =>
                                form.setData(
                                    'password_confirmation',
                                    event.target.value,
                                )
                            }
                        />
                    </FormField>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                Voltar
                            </Button>
                        </DialogClose>
                        <Button disabled={form.processing}>Cadastrar</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function RevokeDialog({ administrator }: { administrator: Administrator }) {
    const [isOpen, setIsOpen] = useState(false);
    const form = useForm({ reason: '' });

    return (
        <Dialog
            open={isOpen}
            onOpenChange={(open) => {
                setIsOpen(open);
                form.reset();
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    Revogar acesso
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.delete(destroy.url(administrator.id), {
                            preserveScroll: true,
                            onSuccess: () => setIsOpen(false),
                        });
                    }}
                >
                    <DialogTitle>
                        Revogar acesso de {administrator.name}?
                    </DialogTitle>
                    <DialogDescription>
                        {administrator.is_current
                            ? 'Você perderá o acesso ao painel administrativo imediatamente.'
                            : 'O usuário continua existindo e mantém os vínculos com empresas, mas perde o acesso ao painel.'}{' '}
                        O último administrador ativo não pode ser revogado.
                    </DialogDescription>
                    <FormField
                        id={`revoke-reason-${administrator.id}`}
                        label="Motivo"
                        error={
                            form.errors.reason ??
                            (form.errors as Record<string, string>)
                                .administrator
                        }
                    >
                        <NativeTextarea
                            id={`revoke-reason-${administrator.id}`}
                            required
                            maxLength={400}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                        />
                    </FormField>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                Voltar
                            </Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            disabled={form.processing}
                        >
                            Revogar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function PlatformAdministrators({
    administrators,
}: {
    administrators: Administrator[];
}) {
    const { errors } = usePage().props;
    const { formatDateTime } = useTenant();

    return (
        <>
            <Head title="Administradores" />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        variant="small"
                        title="Administradores da plataforma"
                        description="Cadastre administradores pelo painel ou, no servidor, com php artisan rootadmin:create."
                    />
                    <CreateAdministratorDialog />
                </div>
                <InputError message={errors.administrator} />
                <DataTable
                    columns={[
                        { label: 'Administrador' },
                        { label: 'Desde' },
                        {
                            label: 'Ações',
                            srOnly: true,
                            className: 'text-right',
                        },
                    ]}
                    isEmpty={administrators.length === 0}
                    empty="Nenhum administrador cadastrado."
                >
                    {administrators.map((administrator) => (
                        <tr key={administrator.id}>
                            <Td className="align-top">
                                <span className="font-medium">
                                    {administrator.name}
                                </span>{' '}
                                {administrator.is_current && (
                                    <Badge variant="secondary">Você</Badge>
                                )}
                                <span className="block text-xs text-muted-foreground">
                                    {administrator.email}
                                </span>
                            </Td>
                            <Td className="align-top whitespace-nowrap text-muted-foreground">
                                {administrator.created_at
                                    ? formatDateTime(administrator.created_at)
                                    : '—'}
                            </Td>
                            <Td className="text-right align-top">
                                {administrators.length > 1 && (
                                    <RevokeDialog
                                        administrator={administrator}
                                    />
                                )}
                            </Td>
                        </tr>
                    ))}
                </DataTable>
            </div>
        </>
    );
}

PlatformAdministrators.layout = {
    breadcrumbs: [
        { title: 'RootAdmin', href: home() },
        { title: 'Administradores', href: index() },
    ],
};
