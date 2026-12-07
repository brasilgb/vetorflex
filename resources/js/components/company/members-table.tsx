import { router, usePage } from '@inertiajs/react';
import { MoreHorizontal } from 'lucide-react';
import type { ReactNode } from 'react';
import type { RoleOption } from '@/components/company/create-member-dialog';
import { DataTable, Td } from '@/components/data-table';
import InputError from '@/components/input-error';
import NativeSelect from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export type MemberRow = {
    id: number;
    name: string;
    email: string;
    role: { value: string; label: string };
    is_active: boolean;
    is_self?: boolean;
    can_manage: boolean;
    permissions?: string[] | 'all';
};

export type MemberEndpoints = {
    role: (memberId: number) => string;
    status: (memberId: number) => string;
    passwordReset: (memberId: number) => string;
};

/**
 * Usuários de uma empresa, com perfil de acesso, situação do vínculo e redefinição de senha. Reutilizada pela tela
 * "Usuários" da própria empresa e pela aba "Usuários e permissões" da ficha da empresa (RootAdmin). As regras são
 * aplicadas no servidor; aqui só aparece o que o servidor marcou como gerenciável (`can_manage`).
 */
export default function MembersTable<T extends MemberRow>({
    members,
    roles,
    endpoints,
    showPermissions = false,
    renderPermissions,
    empty = 'Nenhum usuário vinculado a esta empresa.',
}: {
    members: T[];
    roles: RoleOption[];
    endpoints: MemberEndpoints;
    showPermissions?: boolean;
    renderPermissions?: (member: T) => ReactNode;
    empty?: string;
}) {
    const { errors } = usePage<{ errors: Record<string, string | undefined> }>().props;
    const columns = [
        { label: 'Usuário' },
        { label: 'Perfil de acesso' },
        { label: 'Situação' },
        ...(showPermissions ? [{ label: 'Permissões' }] : []),
        { label: 'Ações', srOnly: true, className: 'text-right' },
    ];

    const changeRole = (member: MemberRow, role: string) =>
        router.patch(endpoints.role(member.id), { role }, { preserveScroll: true });

    const toggleStatus = (member: MemberRow) =>
        router.patch(
            endpoints.status(member.id),
            { is_active: !member.is_active },
            { preserveScroll: true },
        );

    const sendReset = (member: MemberRow) =>
        router.post(endpoints.passwordReset(member.id), {}, { preserveScroll: true });

    return (
        <div className="space-y-2">
            <InputError message={errors.member ?? errors.role} />
            <DataTable
                columns={columns}
                isEmpty={members.length === 0}
                empty={empty}
            >
                {members.map((member) => (
                    <tr key={member.id}>
                        <Td className="align-top">
                            <p className="font-medium">
                                {member.name}
                                {member.is_self && (
                                    <span className="ml-2 text-xs text-muted-foreground">
                                        (você)
                                    </span>
                                )}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {member.email}
                            </p>
                        </Td>
                        <Td className="align-top">
                            {member.can_manage ? (
                                <NativeSelect
                                    aria-label={`Perfil de acesso de ${member.name}`}
                                    className="min-w-40"
                                    value={member.role.value}
                                    onChange={(event) =>
                                        changeRole(member, event.target.value)
                                    }
                                >
                                    {roles.map((role) => (
                                        <option key={role.value} value={role.value}>
                                            {role.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            ) : (
                                <Badge variant="secondary">{member.role.label}</Badge>
                            )}
                        </Td>
                        <Td className="align-top">
                            <Badge variant={member.is_active ? 'secondary' : 'outline'}>
                                {member.is_active ? 'Ativo' : 'Vínculo inativo'}
                            </Badge>
                        </Td>
                        {showPermissions && (
                            <Td className="align-top text-xs text-muted-foreground">
                                {member.permissions === undefined
                                    ? '—'
                                    : member.permissions === 'all'
                                      ? 'Acesso integral'
                                      : `${member.permissions.length} permissão(ões)`}
                            </Td>
                        )}
                        <Td className="text-right align-top">
                            {member.can_manage && (
                                <div className="flex flex-wrap justify-end gap-2">
                                    {renderPermissions?.(member)}
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Mais ações de ${member.name}`}
                                            >
                                                <MoreHorizontal aria-hidden="true" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                onSelect={() => toggleStatus(member)}
                                            >
                                                {member.is_active
                                                    ? 'Desativar vínculo'
                                                    : 'Reativar vínculo'}
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                onSelect={() => sendReset(member)}
                                            >
                                                Enviar link de redefinição de senha
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            )}
                        </Td>
                    </tr>
                ))}
            </DataTable>
        </div>
    );
}
