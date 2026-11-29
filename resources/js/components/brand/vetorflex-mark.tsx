import type { CSSProperties, HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

/** Arquivo do símbolo oficial (recortado de `public/images/logo-vetor-flex.png`). */
export const VETORFLEX_MARK_SRC = '/brand/vetorflex-mark.webp';

/**
 * Símbolo do VetorFlex: o "V" com os vetores conectados.
 *
 * - `color`: imagem oficial colorida (funciona em fundo claro e escuro);
 * - `mono`: silhueta na cor do texto (`currentColor`), para marcas d'água e contextos de uma cor;
 * - `tile`: coloca o símbolo sobre um quadrado branco arredondado (ícone de aplicativo).
 */
export default function VetorflexMark({
    variant = 'color',
    tile = false,
    title,
    className,
    style,
    ...props
}: HTMLAttributes<HTMLSpanElement> & {
    variant?: 'color' | 'mono';
    tile?: boolean;
    title?: string;
}) {
    const a11y = title
        ? { role: 'img', 'aria-label': title }
        : { 'aria-hidden': true as const };

    if (variant === 'mono') {
        const mask: CSSProperties = {
            maskImage: `url(${VETORFLEX_MARK_SRC})`,
            WebkitMaskImage: `url(${VETORFLEX_MARK_SRC})`,
            maskSize: 'contain',
            WebkitMaskSize: 'contain',
            maskRepeat: 'no-repeat',
            WebkitMaskRepeat: 'no-repeat',
            maskPosition: 'center',
            WebkitMaskPosition: 'center',
        };

        return (
            <span
                {...a11y}
                {...props}
                className={cn('inline-block bg-current', className)}
                style={{ ...mask, ...style }}
            />
        );
    }

    return (
        <span
            {...a11y}
            {...props}
            className={cn(
                'inline-flex items-center justify-center',
                tile && 'rounded-[24%] bg-white p-[12%] shadow-sm',
                className,
            )}
            style={style}
        >
            <img
                src={VETORFLEX_MARK_SRC}
                alt=""
                draggable={false}
                className="size-full object-contain"
            />
        </span>
    );
}
