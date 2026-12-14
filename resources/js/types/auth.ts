export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
};

export type RoleSummary = {
    value: string;
    label: string;
    global: boolean;
};

export type Auth = {
    user: User;
    role: RoleSummary | null;
    /** Só para mostrar/esconder UI — a autorização real é feita no servidor. */
    permissions: string[];
    branches: { id: number; code: string; name: string }[];
    activeBranch: { id: number; code: string; name: string } | null;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
