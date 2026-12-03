export interface AuthUser {
    public_id: string;
    email: string;
    status: string;
    must_change_password: boolean;
    last_login_at: string | null;
    employee_name: string | null;
    roles: string[];
    permissions: string[];
    unread_notifications?: number;
}

export interface FlashMessages {
    success: string | null;
    error: string | null;
    warning: string | null;
}

export interface SharedPageProps {
    appName: string;
    auth: {
        user: AuthUser | null;
    };
    flash: FlashMessages;
    [key: string]: unknown;
}

export interface CompanySummary {
    public_id: string;
    code: string;
    name: string;
    legal_name: string;
    npwp_masked: string | null;
    default_jkk_risk_level: number;
    default_tax_method: string;
    branches_count: number;
}

export interface LoginLogEntry {
    id: number;
    email_attempted: string;
    event_type: string;
    ip_address: string | null;
    failure_reason: string | null;
    created_at: string | null;
}
