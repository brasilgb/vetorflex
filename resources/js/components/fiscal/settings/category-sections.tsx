import type { ReactNode } from 'react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { statusPresentation } from './fields';
import type { FiscalCategory } from './types';

export type FiscalSection = FiscalCategory & {
    render: (close: () => void) => ReactNode;
};

/**
 * Categorias da configuração fiscal: situação e pendência de cada uma, com a edição em painel lateral (sheet).
 * Cada painel salva só a própria categoria; as demais permanecem como estão.
 */
export default function CategorySections({
    sections,
}: {
    sections: FiscalSection[];
}) {
    return (
        <ol className="divide-y rounded-lg border">
            {sections.map((section) => (
                <CategoryRow key={section.key} section={section} />
            ))}
        </ol>
    );
}

function CategoryRow({ section }: { section: FiscalSection }) {
    const [open, setOpen] = useState(false);
    const presentation = statusPresentation[section.status];
    const titleId = `category-${section.key}`;

    return (
        <li className="flex flex-wrap items-center gap-3 p-4">
            <div className="min-w-0 flex-1 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                    <h3 id={titleId} className="font-medium">
                        {section.label}
                    </h3>
                    <Badge variant="outline" className={presentation.tone}>
                        {presentation.label}
                    </Badge>
                </div>
                <p className="text-sm text-muted-foreground">
                    {section.detail}
                </p>
            </div>
            <Button
                variant="outline"
                size="sm"
                aria-describedby={titleId}
                onClick={() => setOpen(true)}
            >
                Editar
            </Button>
            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
                    <SheetHeader>
                        <SheetTitle>{section.label}</SheetTitle>
                        <SheetDescription>
                            Altere só esta categoria. As demais não são
                            modificadas.
                        </SheetDescription>
                    </SheetHeader>
                    <div className="px-4 pb-6">
                        {section.render(() => setOpen(false))}
                    </div>
                </SheetContent>
            </Sheet>
        </li>
    );
}
