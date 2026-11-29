import type { SVGAttributes } from 'react';
import VetorflexMark from '@/components/brand/vetorflex-mark';

/** Símbolo monocromático do VetorFlex (usa a cor do texto). */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return <VetorflexMark variant="mono" {...props} />;
}
