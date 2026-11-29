import { useState } from 'react';
import { onlyDigits } from '@/lib/br-format';

export type CepAddress = {
    street: string;
    district: string;
    city: string;
    state: string;
    complement: string;
};

type ViaCepResponse = {
    erro?: boolean | string;
    logradouro?: string;
    bairro?: string;
    localidade?: string;
    uf?: string;
    complemento?: string;
};

/**
 * Consulta de CEP no ViaCEP, feita pelo navegador. Só o CEP sai daqui. Falhas não bloqueiam o cadastro: o endereço
 * continua podendo ser digitado.
 */
export function useCepLookup() {
    const [loading, setLoading] = useState<number | null>(null);

    async function lookup(
        cep: string,
        key: number,
    ): Promise<CepAddress | string> {
        const digits = onlyDigits(cep);

        if (digits.length !== 8) {
            return 'Informe o CEP com 8 dígitos.';
        }

        setLoading(key);

        try {
            const response = await fetch(
                `https://viacep.com.br/ws/${digits}/json/`,
            );

            if (!response.ok) {
                return 'Não foi possível consultar o CEP agora. Preencha o endereço manualmente.';
            }

            const data = (await response.json()) as ViaCepResponse;

            if (data.erro) {
                return 'CEP não encontrado.';
            }

            return {
                street: data.logradouro ?? '',
                district: data.bairro ?? '',
                city: data.localidade ?? '',
                state: (data.uf ?? '').toUpperCase(),
                complement: data.complemento ?? '',
            };
        } catch {
            return 'Não foi possível consultar o CEP agora. Preencha o endereço manualmente.';
        } finally {
            setLoading(null);
        }
    }

    return { lookup, loading };
}
