/** Indicadores de contribuinte do ICMS (códigos do layout nacional da NF-e). */
export const ICMS_TAXPAYER_INDICATORS = [
    { value: '1', label: 'Contribuinte do ICMS' },
    { value: '2', label: 'Contribuinte isento de inscrição' },
    { value: '9', label: 'Não contribuinte' },
];

/** Valor de seleção para um campo sim/não que também pode estar sem resposta. */
export const yesNoValue = (
    value: boolean | string | number | null | undefined,
) =>
    value === null || value === undefined || value === ''
        ? ''
        : value === true || value === 1 || value === '1'
          ? '1'
          : '0';

export const icmsIndicatorLabel = (value: string | number | null | undefined) =>
    ICMS_TAXPAYER_INDICATORS.find((item) => item.value === String(value ?? ''))
        ?.label ?? null;
