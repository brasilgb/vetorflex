/** Formato do cBenef, igual ao do servidor (`BenefitCode`): 8 ou 10 caracteres, ou "SEM CBENEF". */
const FORMAT = /^([A-Z0-9]{8}|[A-Z0-9]{10}|SEM CBENEF)$/;

export const BENEFIT_LABEL = 'Código de benefício fiscal (cBenef)';

export const normalizeBenefit = (value: string | null | undefined): string =>
    (value ?? '').trim().toUpperCase();

export const isBenefitFormat = (value: string): boolean => FORMAT.test(value);
