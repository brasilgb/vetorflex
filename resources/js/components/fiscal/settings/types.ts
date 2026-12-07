import type {
    FiscalAddress,
    FiscalChecklistStep,
    FiscalReadiness,
    Option,
} from '@/types';

export type FiscalSettingsData = {
    legal_name: string | null;
    trade_name: string | null;
    cnpj: string | null;
    state_registration: string | null;
    municipal_registration: string | null;
    email: string | null;
    phone: string | null;
    address: FiscalAddress;
    city_code: string | null;
    tax_regime: string | null;
    environment: string;
    enabled_types: string[];
    series: Record<string, string>;
    nfse: Record<string, string | null>;
    product_defaults: Record<string, string | null>;
    ibs_cbs: Record<string, string | null>;
    readiness: { sefaz_accreditation?: boolean; city_accreditation?: boolean };
    nfce_csc_id: string | null;
    has_nfce_csc: boolean;
    registration_status: string;
    registration_error: string | null;
    is_registered: boolean;
    registered_at: string | null;
    certificate_subject: string | null;
    certificate_expires_at: string | null;
    has_valid_certificate: boolean;
    tax_settings_confirmed_at: string | null;
    tax_settings_confirmed_by: string | null;
    production_released_at: string | null;
};

export type FiscalStatus = FiscalChecklistStep['status'];

/** Situação de uma categoria de edição, calculada no servidor (FiscalSettingsService::categories). */
export type FiscalCategory = {
    key: string;
    label: string;
    status: FiscalStatus;
    detail: string;
};

export type FiscalPlatform = {
    available: boolean;
    environment: string | null;
    types: string[];
    provider: string | null;
};

export type FiscalTaxOptions = {
    types: Option[];
    taxRegimes: Option[];
    taxationTypes: Option[];
};

/** Erros de validação: campos aninhados chegam como `grupo.campo`. */
export type ErrorBag = Record<string, string | undefined>;
