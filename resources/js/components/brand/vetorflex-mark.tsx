import type { SVGAttributes } from 'react';

/**
 * Símbolo do VetorFlex: um "V" formado por dois vetores independentes e um bloco modular encaixado.
 * Representa flexibilidade (vetores que se combinam) e modularidade (aplicações que se somam).
 *
 * - `color`: versão colorida da marca (fundo escuro ou claro);
 * - `mono`: usa `currentColor`, para fundos de marca, favicons monocromáticos e contextos de uma cor.
 */
export default function VetorflexMark({
    variant = 'color',
    tile = false,
    title,
    ...props
}: SVGAttributes<SVGElement> & {
    variant?: 'color' | 'mono';
    tile?: boolean;
    title?: string;
}) {
    const mono = variant === 'mono';

    return (
        <svg
            viewBox="0 0 48 48"
            xmlns="http://www.w3.org/2000/svg"
            role={title ? 'img' : undefined}
            aria-hidden={title ? undefined : true}
            {...props}
        >
            {title && <title>{title}</title>}
            {tile && <rect width="48" height="48" rx="11" fill="#101827" />}
            <g fill="none" strokeLinecap="round" strokeWidth="7">
                <path
                    d="M11.5 12.5 22 35.5"
                    stroke={mono ? 'currentColor' : '#14b8a6'}
                />
                <path
                    d="M29.2 32.2 34.4 20.6"
                    stroke={mono ? 'currentColor' : '#3b82f6'}
                    strokeOpacity={mono ? 0.8 : 1}
                />
            </g>
            <rect
                x="33.4"
                y="6.2"
                width="8.4"
                height="8.4"
                rx="2.4"
                fill={mono ? 'currentColor' : '#2dd4bf'}
                fillOpacity={mono ? 0.6 : 1}
            />
        </svg>
    );
}
