import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import type { NavItem } from '@/types';

/**
 * Menu principal. Itens com subitens funcionam como submenus: o clique abre ou fecha a lista, e o grupo da página
 * atual começa aberto. Com a barra recolhida (só ícones) não há onde mostrar a lista, então o ícone leva direto à
 * página inicial do grupo.
 */
export function NavMain({ items }: { items: NavItem[] }) {
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const { state, isMobile } = useSidebar();
    const isIconOnly = state === 'collapsed' && !isMobile;
    // Só guarda o que a pessoa abriu ou fechou; sem escolha, o grupo da página atual fica aberto.
    const [toggled, setToggled] = useState<Record<string, boolean>>({});

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>Aplicações</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => {
                    if (item.items === undefined) {
                        return (
                            <SidebarMenuItem key={item.title}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={isCurrentUrl(item.href)}
                                    tooltip={{ children: item.title }}
                                    className="data-[active=true]:[&>svg]:text-sidebar-primary"
                                >
                                    <Link href={item.href} prefetch>
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        );
                    }

                    const isActive =
                        isCurrentOrParentUrl(item.href) ||
                        item.items.some((child) =>
                            isCurrentOrParentUrl(child.href),
                        );
                    const isOpen = toggled[item.title] ?? isActive;
                    const submenuId = `submenu-${item.title.replace(/\W+/g, '-').toLowerCase()}`;

                    return (
                        <SidebarMenuItem key={item.title}>
                            {isIconOnly ? (
                                <SidebarMenuButton
                                    asChild
                                    isActive={isActive}
                                    tooltip={{ children: item.title }}
                                    className="data-[active=true]:[&>svg]:text-sidebar-primary"
                                >
                                    <Link href={item.href} prefetch>
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            ) : (
                                <SidebarMenuButton
                                    type="button"
                                    isActive={isActive && !isOpen}
                                    aria-expanded={isOpen}
                                    aria-controls={submenuId}
                                    tooltip={{ children: item.title }}
                                    className="data-[active=true]:[&>svg]:text-sidebar-primary"
                                    onClick={() =>
                                        setToggled((current) => ({
                                            ...current,
                                            [item.title]: !isOpen,
                                        }))
                                    }
                                >
                                    {item.icon && <item.icon />}
                                    <span>{item.title}</span>
                                    <ChevronRight
                                        aria-hidden="true"
                                        className={cn(
                                            'ml-auto transition-transform duration-200',
                                            isOpen && 'rotate-90',
                                        )}
                                    />
                                </SidebarMenuButton>
                            )}
                            {isOpen && !isIconOnly && (
                                <SidebarMenuSub id={submenuId}>
                                    {item.items.map((child) => (
                                        <SidebarMenuSubItem key={child.title}>
                                            <SidebarMenuSubButton
                                                asChild
                                                isActive={isCurrentUrl(
                                                    child.href,
                                                )}
                                            >
                                                <Link
                                                    href={child.href}
                                                    prefetch
                                                >
                                                    <span>{child.title}</span>
                                                </Link>
                                            </SidebarMenuSubButton>
                                        </SidebarMenuSubItem>
                                    ))}
                                </SidebarMenuSub>
                            )}
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
