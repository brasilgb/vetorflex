import { cn } from '@/lib/utils';
import VetorflexMark from './vetorflex-mark';

/**
 * Logotipo completo (símbolo + nome). `tone="light"` para fundos claros, `tone="dark"` para fundos escuros
 * (azul profundo, menu lateral, área de marca da autenticação). `auto` segue o tema claro/escuro.
 */
export default function VetorflexLogo({
    tone = 'auto',
    size = 'md',
    className,
}: {
    tone?: 'auto' | 'light' | 'dark';
    size?: 'sm' | 'md' | 'lg';
    className?: string;
}) {
    const text =
        tone === 'dark'
            ? 'text-white'
            : tone === 'light'
              ? 'text-ink'
              : 'text-ink dark:text-white';

    return (
        <span
            className={cn(
                'inline-flex items-center font-display font-bold tracking-tight',
                size === 'sm' && 'gap-2 text-base',
                size === 'md' && 'gap-2.5 text-lg',
                size === 'lg' && 'gap-3 text-2xl',
                className,
            )}
        >
            <VetorflexMark
                tile
                className={cn(
                    'shrink-0',
                    size === 'sm' && 'size-7',
                    size === 'md' && 'size-9',
                    size === 'lg' && 'size-11',
                )}
            />
            <span className={text}>
                Vetor
                <span
                    className={
                        tone === 'dark'
                            ? 'text-teal-300'
                            : 'text-brand-vivid dark:text-teal-300'
                    }
                >
                    Flex
                </span>
            </span>
        </span>
    );
}
