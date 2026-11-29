import {
    FileText,
    Package,
    QrCode,
    Receipt,
    Store,
    UsersRound,
    Wallet,
    Warehouse,
} from 'lucide-react';
import VetorflexMark from './vetorflex-mark';

const TILES = [
    { icon: Receipt, x: 6, y: 10, color: '#34d399' },
    { icon: Store, x: 64, y: 2, color: '#fb7185' },
    { icon: Warehouse, x: 78, y: 44, color: '#fbbf24' },
    { icon: Wallet, x: 66, y: 80, color: '#a5b4fc' },
    { icon: QrCode, x: 8, y: 76, color: '#67e8f9' },
    { icon: UsersRound, x: 0, y: 43, color: '#c4b5fd' },
    { icon: Package, x: 36, y: 86, color: '#93c5fd' },
    { icon: FileText, x: 36, y: 0, color: '#cbd5e1' },
];

/**
 * Ilustração própria das áreas de marca: o símbolo no centro e as aplicações em volta, ligadas por vetores.
 * Puramente decorativa (aria-hidden).
 */
export default function ModulesIllustration({
    className,
}: {
    className?: string;
}) {
    return (
        <div
            aria-hidden="true"
            className={`relative aspect-square w-full max-w-sm ${className ?? ''}`}
        >
            <svg
                viewBox="0 0 100 100"
                className="absolute inset-0 size-full"
                fill="none"
            >
                <circle
                    cx="50"
                    cy="50"
                    r="38"
                    stroke="rgb(255 255 255 / 0.12)"
                    strokeDasharray="1.5 2.5"
                    strokeWidth="0.5"
                />
                <circle
                    cx="50"
                    cy="50"
                    r="24"
                    stroke="rgb(94 234 212 / 0.25)"
                    strokeWidth="0.5"
                />
                {TILES.map((tile) => (
                    <line
                        key={`${tile.x}-${tile.y}`}
                        x1="50"
                        y1="50"
                        x2={tile.x + 8}
                        y2={tile.y + 8}
                        stroke="rgb(255 255 255 / 0.14)"
                        strokeWidth="0.4"
                    />
                ))}
            </svg>
            <div className="absolute top-1/2 left-1/2 flex size-[30%] -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-[22%] bg-white/10 shadow-2xl ring-1 ring-white/20 backdrop-blur">
                <VetorflexMark className="size-[70%]" />
            </div>
            {TILES.map((tile) => (
                <span
                    key={`${tile.x}:${tile.y}`}
                    className="absolute flex size-[16%] items-center justify-center rounded-[28%] bg-slate-900/80 shadow-lg ring-1 ring-white/15"
                    style={{ left: `${tile.x}%`, top: `${tile.y}%` }}
                >
                    <tile.icon
                        className="size-1/2"
                        style={{ color: tile.color }}
                    />
                </span>
            ))}
        </div>
    );
}
