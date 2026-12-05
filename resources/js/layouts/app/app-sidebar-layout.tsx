import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { Link, usePage } from '@inertiajs/react';
import { show as subscription } from '@/routes/subscription';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const blocksWrites =
        usePage<{ tenant?: { blocksWrites?: boolean } }>().props.tenant
            ?.blocksWrites === true;

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {blocksWrites && (
                    <p
                        role="status"
                        className="mx-4 mt-4 rounded-lg border border-amber-500/50 bg-amber-500/10 p-3 text-sm md:mx-6"
                    >
                        O período de teste terminou. Os dados estão preservados
                        e disponíveis para consulta; para voltar a registrar
                        operações,{' '}
                        <Link
                            href={subscription()}
                            className="font-medium underline underline-offset-4"
                        >
                            contrate as aplicações
                        </Link>
                        .
                    </p>
                )}
                {children}
            </AppContent>
        </AppShell>
    );
}
