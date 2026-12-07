import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import NativeSelect from '@/components/native-select';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import CreateMemberDialog from '@/components/company/create-member-dialog';
import MembersTable from '@/components/company/members-table';
import { useTenant } from '@/hooks/use-tenant';
import { destroy, index, myProfile, passwordReset, store } from '@/routes/company/members';
import { update as roleUpdate } from '@/routes/company/members/role';
import { update as statusUpdate } from '@/routes/company/members/status';
import { update } from '@/routes/company/members/permissions';

type Member = {
    id: number;
    name: string;
    email: string;
    role: { value: string; label: string };
    is_active: boolean;
    is_self: boolean;
    permissions: string[] | 'all';
    can_manage: boolean;
    can_remove: boolean;
};

type Module = {
    identifier: string;
    name: string;
    permissions: { key: string; label: string }[];
};

type RoleOption = { value: string; label: string };

type HistoryRow = {
    id: number;
    user_name: string | null;
    actor_name: string | null;
    granted: string[];
    revoked: string[];
    occurred_at: string;
};


const passwordFields = [
    { name: 'current_password', label: 'Senha atual', autoComplete: 'current-password' },
    { name: 'password', label: 'Nova senha', autoComplete: 'new-password' },
    { name: 'password_confirmation', label: 'Confirmar nova senha', autoComplete: 'new-password' },
] as const;

function EditOwnMemberDialog({ member }: { member: Member }) {
    const [open, setOpen] = useState(false);
    const [editingPassword, setEditingPassword] = useState(false);
    const form = useForm({ name: member.name, email: member.email });
    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (form.processing || passwordForm.processing) {
                    return;
                }

                if (nextOpen) {
                    form.setData({ name: member.name, email: member.email });
                    form.clearErrors();
                }

                setEditingPassword(false);
                passwordForm.reset();
                passwordForm.clearErrors();

                setOpen(nextOpen);
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm" variant="outline" aria-label={`Editar usuário ${member.name}`}>
                    Editar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{editingPassword ? 'Alterar senha' : 'Editar usuário'}</DialogTitle>
                <DialogDescription>{member.role.label}</DialogDescription>
                {editingPassword ? (
                    <form
                        className="space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            passwordForm.put(SecurityController.update.url(), {
                                preserveScroll: true,
                                onSuccess: () => {
                                    setEditingPassword(false);
                                    setOpen(false);
                                },
                                onFinish: () => passwordForm.reset(),
                            });
                        }}
                    >
                        {passwordFields.map(({ name, label, autoComplete }) => (
                            <FormField key={name} id={`edit-own-${name}`} label={label} error={passwordForm.errors[name]}>
                                <PasswordInput
                                    id={`edit-own-${name}`}
                                    autoComplete={autoComplete}
                                    required
                                    disabled={passwordForm.processing}
                                    value={passwordForm.data[name]}
                                    onChange={(event) => passwordForm.setData(name, event.target.value)}
                                />
                            </FormField>
                        ))}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={passwordForm.processing}
                                onClick={() => {
                                    passwordForm.reset();
                                    passwordForm.clearErrors();
                                    setEditingPassword(false);
                                }}
                            >
                                Voltar
                            </Button>
                            <Button disabled={passwordForm.processing}>Salvar senha</Button>
                        </DialogFooter>
                    </form>
                ) : (
                    <form
                        className="space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.patch(myProfile.url(), {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            });
                        }}
                    >
                        <FormField id="edit-own-name" label="Nome" error={form.errors.name}>
                            <Input
                                id="edit-own-name"
                                autoComplete="name"
                                required
                                value={form.data.name}
                                onChange={(event) => form.setData('name', event.target.value)}
                            />
                        </FormField>
                        <FormField id="edit-own-email" label="E-mail" error={form.errors.email}>
                            <Input
                                id="edit-own-email"
                                autoComplete="email"
                                type="email"
                                required
                                value={form.data.email}
                                onChange={(event) => form.setData('email', event.target.value)}
                            />
                        </FormField>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => setEditingPassword(true)}
                        >
                            Alterar senha
                        </Button>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline" disabled={form.processing}>
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button disabled={form.processing}>Salvar dados</Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}

function EditMemberDialog({
    roles,
    member,
    modules,
    grantable,
}: {
    roles: RoleOption[];
    member: Member;
    modules: Module[];
    grantable: string[];
}) {
    const current = member.permissions === 'all' ? [] : member.permissions;
    const form = useForm({
        permissions: current.filter((key) => grantable.includes(key)),
    });
    const [isOpen, setIsOpen] = useState(false);

    const roleForm = useForm({ role: member.role.value });
    const { errors } = usePage<{ errors: Record<string, string | undefined> }>().props;

    return (
        <Dialog
            open={isOpen}
            onOpenChange={(open) => {
                if (roleForm.processing || form.processing) {
                    return;
                }

                setIsOpen(open);
                if (open) {
                    roleForm.setData('role', member.role.value);
                    form.setData('permissions', current.filter((key) => grantable.includes(key)));
                    roleForm.clearErrors();
                    form.clearErrors();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm" variant="outline" aria-label={`Editar usuário ${member.name}`}>
                    Editar
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85dvh] overflow-y-auto">
                <DialogTitle>Editar usuário</DialogTitle>
                <DialogDescription>{member.name} · {member.email}</DialogDescription>
                <form
                    className="space-y-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        roleForm.patch(roleUpdate.url(member.id), { preserveScroll: true });
                    }}
                >
                    <FormField id="edit-member-role" label="Perfil de acesso" error={roleForm.errors.role ?? errors.member}>
                        <NativeSelect
                            id="edit-member-role"
                            value={roleForm.data.role}
                            onChange={(event) => roleForm.setData('role', event.target.value)}
                        >
                            {roles.map((role) => (
                                <option key={role.value} value={role.value}>{role.label}</option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <Button size="sm" variant="outline" disabled={roleForm.data.role === member.role.value || roleForm.processing || form.processing}>
                        Salvar perfil
                    </Button>
                </form>
                {member.permissions !== 'all' && grantable.length > 0 && (
                    <form
                        className="space-y-4 rounded-lg border p-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.put(update.url(member.id), {
                                preserveScroll: true,
                            });
                        }}
                    >
                        {modules.map((module) => (
                            <fieldset key={module.identifier} className="space-y-2">
                                <legend className="text-sm font-medium">
                                    {module.name}
                                </legend>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {module.permissions.map((permission) => {
                                        const isGrantable = grantable.includes(
                                            permission.key,
                                        );
                                        const isChecked = isGrantable
                                            ? form.data.permissions.includes(permission.key)
                                            : current.includes(permission.key);

                                        return (
                                            <label
                                                key={permission.key}
                                                className={`flex items-start gap-2 text-sm ${isGrantable ? '' : 'opacity-60'}`}
                                            >
                                                <Checkbox
                                                    className="mt-0.5"
                                                    checked={isChecked}
                                                    disabled={!isGrantable}
                                                    onCheckedChange={(checked) =>
                                                        form.setData(
                                                            'permissions',
                                                            checked === true
                                                                ? [
                                                                      ...form.data
                                                                          .permissions,
                                                                      permission.key,
                                                                  ]
                                                                : form.data.permissions.filter(
                                                                      (key) =>
                                                                          key !==
                                                                          permission.key,
                                                                  ),
                                                        )
                                                    }
                                                />
                                                <span>
                                                    {permission.label}
                                                    {!isGrantable && (
                                                        <span className="block text-xs text-muted-foreground">
                                                            Você não possui esta permissão
                                                            para concedê-la.
                                                        </span>
                                                    )}
                                                </span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </fieldset>
                        ))}
                        <InputError message={form.errors.permissions} />
                        <Button size="sm" disabled={form.processing || roleForm.processing}>
                            Salvar permissões
                        </Button>
                    </form>
                )}
                {member.can_remove && (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={roleForm.processing || form.processing}
                            onClick={() => router.patch(statusUpdate.url(member.id), {
                                is_active: !member.is_active,
                            }, { preserveScroll: true })}
                        >
                            {member.is_active ? 'Desativar vínculo' : 'Reativar vínculo'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={roleForm.processing || form.processing}
                            onClick={() => router.post(passwordReset.url(member.id), {}, { preserveScroll: true })}
                        >
                            Enviar link de redefinição de senha
                        </Button>
                    </div>
                )}
                <DialogFooter>
                    <DialogClose asChild>
                        <Button type="button" variant="ghost" disabled={form.processing || roleForm.processing}>
                            Fechar
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export default function Members({
    members,
    modules,
    grantable,
    assignable_roles: assignableRoles,
    history,
}: {
    members: Member[];
    modules: Module[];
    grantable: string[];
    assignable_roles: RoleOption[];
    history: HistoryRow[];
}) {
    const { formatDateTime } = useTenant();
    const labels = Object.fromEntries(
        modules.flatMap((module) =>
            module.permissions.map((permission) => [
                permission.key,
                `${module.name}: ${permission.label}`,
            ]),
        ),
    );

    return (
        <>
            <Head title="Usuários" />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        variant="small"
                        title="Usuários"
                        description="Cadastre usuários, defina o perfil de acesso, desative vínculos e conceda permissões dos módulos contratados. Ninguém concede o que não possui."
                    />
                    {assignableRoles.length > 0 && (
                        <CreateMemberDialog
                            roles={assignableRoles}
                            action={store.url()}
                        />
                    )}
                </div>
                <MembersTable
                    members={members}
                    roles={assignableRoles}
                    showPermissions
                    endpoints={{
                        role: (id) => roleUpdate.url(id),
                        remove: (id) => destroy.url(id),
                        status: (id) => statusUpdate.url(id),
                        passwordReset: (id) => passwordReset.url(id),
                    }}
                    renderEdit={(member) => {
                        if (member.is_self) {
                            return <EditOwnMemberDialog member={member} />;
                        }

                        return member.can_manage ? (
                            <EditMemberDialog
                                roles={assignableRoles}
                                member={member}
                                modules={modules}
                                grantable={grantable}
                            />
                        ) : null;
                    }}
                />
                <section
                    className="space-y-2"
                    aria-labelledby="history-heading"
                >
                    <h3 id="history-heading" className="text-sm font-medium">
                        Alterações recentes
                    </h3>
                    {history.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            Nenhuma alteração registrada.
                        </p>
                    )}
                    <ol className="space-y-2 text-sm">
                        {history.map((row) => (
                            <li key={row.id} className="border-l-2 pl-3">
                                <span className="text-xs text-muted-foreground">
                                    {formatDateTime(row.occurred_at)} ·{' '}
                                    {row.actor_name} alterou {row.user_name}
                                </span>
                                {row.granted.length > 0 && (
                                    <span className="block">
                                        Concedidas:{' '}
                                        {row.granted
                                            .map((key) => labels[key] ?? key)
                                            .join(', ')}
                                    </span>
                                )}
                                {row.revoked.length > 0 && (
                                    <span className="block">
                                        Revogadas:{' '}
                                        {row.revoked
                                            .map((key) => labels[key] ?? key)
                                            .join(', ')}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ol>
                </section>
            </div>
        </>
    );
}

Members.layout = {
    breadcrumbs: [{ title: 'Usuários', href: index() }],
};
