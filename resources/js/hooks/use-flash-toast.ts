import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import type { FlashToast } from '@/types/ui';

export function useFlashToast(): void {
    useEffect(() => {
        // Gravação recusada porque o teste terminou: nenhum formulário tem o campo `subscription`, então o motivo
        // aparece como aviso em qualquer tela.
        const removeError = router.on('error', (event) => {
            const message = (
                event as CustomEvent<{ errors: Record<string, string> }>
            ).detail?.errors?.subscription;

            if (message) {
                toast.error(message, { id: 'subscription' });
            }
        });
        const removeFlash = router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            if (!data) {
                return;
            }

            toast[data.type](data.message);
        });

        return () => {
            removeError();
            removeFlash();
        };
    }, []);
}
