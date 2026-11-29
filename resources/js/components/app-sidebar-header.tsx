import { usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { NavUser } from '@/components/nav-user';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useTenant } from '@/hooks/use-tenant';
import { moduleFromUrl } from '@/lib/module-theme';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { url } = usePage();
    const module = moduleFromUrl(url);
    const tenant = useTenant();

    return (
        <header
            data-module={module ?? undefined}
            className="module-tone sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-3 border-b bg-card/85 px-4 backdrop-blur-md transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:rounded-t-xl md:px-5"
        >
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger
                    className="-ml-1"
                    aria-label="Mostrar ou ocultar o menu"
                />
                {module && (
                    <span
                        aria-hidden="true"
                        className="h-5 w-1 shrink-0 rounded-full bg-module"
                    />
                )}
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex shrink-0 items-center gap-3">
                {tenant.activeCompany && (
                    <span className="hidden max-w-[16rem] truncate rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground md:inline">
                        {tenant.activeCompany.name}
                    </span>
                )}
                <NavUser />
            </div>
        </header>
    );
}
