/** Máscaras brasileiras aplicadas durante a digitação. O servidor normaliza o documento; telefones ficam formatados. */

export function onlyDigits(value: string | null | undefined): string {
    return (value ?? '').replace(/\D/g, '');
}

/** CPF (11 dígitos) ou CNPJ, inclusive o alfanumérico (12 posições alfanuméricas e 2 dígitos verificadores). */
export function maskDocument(
    value: string,
    type: 'individual' | 'company',
): string {
    if (type === 'individual') {
        const digits = onlyDigits(value).slice(0, 11);

        return digits
            .replace(/^(\d{3})(\d)/, '$1.$2')
            .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/\.(\d{3})(\d{1,2})$/, '.$1-$2');
    }

    const raw = (value ?? '')
        .toUpperCase()
        .replace(/[^0-9A-Z]/g, '')
        .slice(0, 14);

    return raw
        .replace(/^(\w{2})(\w)/, '$1.$2')
        .replace(/^(\w{2})\.(\w{3})(\w)/, '$1.$2.$3')
        .replace(/^(\w{2})\.(\w{3})\.(\w{3})(\w)/, '$1.$2.$3/$4')
        .replace(/\/(\w{4})(\w{1,2})$/, '/$1-$2');
}

export function maskPhone(value: string): string {
    const digits = onlyDigits(value).slice(0, 11);

    if (digits.length === 0) {
        return '';
    }

    if (digits.length <= 2) {
        return `(${digits}`;
    }

    const ddd = digits.slice(0, 2);
    const number = digits.slice(2);
    const split = digits.length === 11 ? 5 : 4;

    return number.length <= split
        ? `(${ddd}) ${number}`
        : `(${ddd}) ${number.slice(0, split)}-${number.slice(split)}`;
}

export function maskCep(value: string): string {
    const digits = onlyDigits(value).slice(0, 8);

    return digits.length <= 5
        ? digits
        : `${digits.slice(0, 5)}-${digits.slice(5)}`;
}
