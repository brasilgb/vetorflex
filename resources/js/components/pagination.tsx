import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

/** Os rótulos "anterior" e "próxima" do Laravel chegam com entidades HTML; aqui são trocados por texto. */
export default function Pagination({
    links,
}: {
    links: Paginated<unknown>['links'];
}) {
    if (links.length <= 3) {
        return null;
    }

    return (
        <nav aria-label="Paginação" className="flex flex-wrap gap-1">
            {links.map((link, index) => {
                const label =
                    index === 0
                        ? 'Anterior'
                        : index === links.length - 1
                          ? 'Próxima'
                          : link.label;
                const className = cn(
                    'inline-flex h-9 min-w-9 items-center justify-center rounded-md px-3 text-sm',
                    link.active &&
                        'bg-primary font-semibold text-primary-foreground',
                );

                return link.url === null ? (
                    <span
                        key={index}
                        className={cn(className, 'text-muted-foreground')}
                    >
                        {label}
                    </span>
                ) : (
                    <Link
                        key={index}
                        href={link.url}
                        aria-current={link.active ? 'page' : undefined}
                        className={cn(
                            className,
                            !link.active && 'hover:bg-accent',
                        )}
                        preserveScroll
                    >
                        {label}
                    </Link>
                );
            })}
        </nav>
    );
}
