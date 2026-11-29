import { usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';

/** Menu da conta no canto superior direito do cabeçalho. Em telas pequenas mostra só o avatar. */
export function NavUser() {
    const { auth } = usePage().props;

    if (!auth.user) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className="flex max-w-[14rem] items-center gap-2 rounded-full p-1 text-sm transition-colors hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none data-[state=open]:bg-muted sm:pr-2"
                    aria-label="Menu da conta"
                    data-test="user-menu-button"
                >
                    <span className="contents [&>div]:hidden sm:[&>div]:grid">
                        <UserInfo user={auth.user} />
                    </span>
                    <ChevronDown
                        aria-hidden="true"
                        className="hidden size-4 text-muted-foreground sm:block"
                    />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                className="min-w-56 rounded-lg"
                align="end"
                side="bottom"
                sideOffset={8}
            >
                <UserMenuContent user={auth.user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
