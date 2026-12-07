import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import FormField from '@/components/form-field';
import InputError from '@/components/input-error';
import NativeSelect from '@/components/native-select';
import PasswordInput from '@/components/password-input';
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

export type RoleOption = { value: string; label: string };

export default function CreateMemberDialog({
    roles,
    action,
}: {
    roles: RoleOption[];
    action: string;
}) {
    const [isOpen, setIsOpen] = useState(false);
    const form = useForm({
        name: '',
        email: '',
        role: roles[roles.length - 1]?.value ?? '',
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
                <Button>Cadastrar usuário</Button>
            </DialogTrigger>
            <DialogContent>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(action, {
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
                    <DialogTitle>Cadastrar usuário</DialogTitle>
                    <DialogDescription>
                        O usuário entra sem permissões; depois do cadastro, use
                        o botão Permissões para liberar o acesso. Se o e-mail já
                        tiver conta na plataforma, ela é apenas vinculada à
                        empresa e a senha atual é mantida.
                    </DialogDescription>
                    <FormField
                        id="member-name"
                        label="Nome"
                        error={form.errors.name}
                    >
                        <Input
                            id="member-name"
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
                        id="member-email"
                        label="E-mail"
                        error={form.errors.email}
                    >
                        <Input
                            id="member-email"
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
                        id="member-role"
                        label="Papel"
                        error={form.errors.role}
                    >
                        <NativeSelect
                            id="member-role"
                            required
                            value={form.data.role}
                            onChange={(event) =>
                                form.setData('role', event.target.value)
                            }
                        >
                            {roles.map((role) => (
                                <option key={role.value} value={role.value}>
                                    {role.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <FormField
                        id="member-password"
                        label="Senha"
                        hint="Mínimo de 8 caracteres; pode ser só números. Deixe em branco se o e-mail já tiver conta."
                        error={form.errors.password}
                    >
                        <PasswordInput
                            id="member-password"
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
                        id="member-password-confirmation"
                        label="Confirme a senha"
                        error={form.errors.password_confirmation}
                    >
                        <PasswordInput
                            id="member-password-confirmation"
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
