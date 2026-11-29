import VetorflexMark from '@/components/brand/vetorflex-mark';

/** Logotipo do menu lateral (fundo azul profundo). Recolhido, mostra só o símbolo. */
export default function AppLogo() {
    return (
        <>
            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10 ring-1 ring-white/15">
                <VetorflexMark className="size-6" />
            </span>
            <span className="ml-1 grid flex-1 text-left">
                <span className="truncate font-display text-base leading-tight font-bold text-white">
                    Vetor<span className="text-teal-300">Flex</span>
                </span>
                <span className="truncate text-[11px] leading-tight text-sidebar-foreground/70">
                    Gestão modular
                </span>
            </span>
        </>
    );
}
