export type Expiry = 'expired' | 'expiring' | null;

export type Customer = {
    id: number;
    branch_id: number;
    type: 'individual' | 'company';
    type_label: string;
    status: 'active' | 'blocked' | 'inactive';
    status_label: string;
    name: string;
    nif: string | null;
    email: string | null;
    phone: string;
    address: string;
    city: string | null;
    province: string | null;
    country: string;
    marketing_consent: boolean;
    marketing_consent_at: string | null;
    notes: string | null;
    branch?: { id: number; code: string; name: string };
    individual: {
        birth_date: string;
        nationality: string;
        id_document_type: string;
        id_document_type_label: string;
        id_document_number: string;
        id_document_country: string;
        id_document_expires_on: string | null;
        id_document_expiry: Expiry;
    } | null;
    company?: {
        trade_name: string | null;
        contact_name: string;
        contact_phone: string | null;
        contact_email: string | null;
    } | null;
    created_at: string | null;
    can: { update?: boolean; update_fiscal?: boolean; block?: boolean };
};

export type Driver = {
    id: number;
    full_name: string;
    birth_date: string;
    licence_number: string;
    licence_country: string;
    licence_issued_on: string;
    licence_expires_on: string;
    licence_expiry: Expiry;
    licence_categories: string | null;
    is_primary: boolean;
    is_active: boolean;
};

export const statusTone = {
    active: 'success',
    blocked: 'danger',
    inactive: 'neutral',
} as const;

export const expiryLabel: Record<'expired' | 'expiring', string> = {
    expired: 'Expirado',
    expiring: 'Expira em breve',
};
