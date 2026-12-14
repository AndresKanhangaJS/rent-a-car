import type { BranchSummary } from '@/types';

export type ManagedUser = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    role_label: string | null;
    is_global: boolean;
    branches?: BranchSummary[];
    is_active: boolean;
    invitation_pending: boolean;
    mfa_enabled: boolean;
    last_login_at: string | null;
    can: { update: boolean; manage_access: boolean };
};

export type RoleOption = { value: string; label: string; global: boolean };
