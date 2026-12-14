export type Branch = {
    id: number;
    code: string;
    name: string;
    is_headquarters: boolean;
    province: string;
    province_label: string;
    municipality: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    is_active: boolean;
    users_count?: number;
    can: { update: boolean };
};
