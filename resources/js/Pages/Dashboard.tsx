import { Head } from '@inertiajs/react';
import {
    Building2,
    Database,
    Lock,
    MapPin,
    ShieldCheck,
    UserCheck,
    Users,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import type { CompanySummary, LoginLogEntry } from '@/types';

interface DashboardProps {
    stats: {
        companies: number;
        branches: number;
        employees: number;
        activeUsers: number;
        roles: number;
        permissions: number;
        bpjsRates: number;
        ptkpValues: number;
    };
    companies: CompanySummary[];
    recentLogins: LoginLogEntry[];
    securityStatus: {
        hashDriver: string;
        sessionEncrypted: boolean;
        httpOnlyCookies: boolean;
        piiCipher: string;
        database: string;
    };
}

const eventBadgeStyles: Record<string, string> = {
    login_success: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    password_changed: 'bg-sky-50 text-sky-700 ring-sky-600/20',
    logout: 'bg-slate-100 text-slate-600 ring-slate-500/20',
    login_failed: 'bg-rose-50 text-rose-700 ring-rose-600/20',
    login_throttled: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    account_blocked: 'bg-rose-50 text-rose-700 ring-rose-600/20',
    session_revoked: 'bg-rose-50 text-rose-700 ring-rose-600/20',
};

export default function Dashboard({
    stats,
    companies,
    recentLogins,
    securityStatus,
}: DashboardProps) {
    const cards = [
        { label: 'Perusahaan Aktif', value: stats.companies, icon: Building2 },
        { label: 'Cabang Aktif', value: stats.branches, icon: MapPin },
        { label: 'Karyawan Terdaftar', value: stats.employees, icon: Users },
        { label: 'Akun User Aktif', value: stats.activeUsers, icon: UserCheck },
    ];

    return (
        <AppLayout title="Dashboard">
            <Head title="Dashboard" />

            {/* Metric Cards */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {cards.map((card) => {
                    const Icon = card.icon;
                    return (
                        <div
                            key={card.label}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <div className="flex items-center justify-between">
                                <p className="text-xs font-medium text-slate-500">{card.label}</p>
                                <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-slate-700">
                                    <Icon className="h-4 w-4" />
                                </div>
                            </div>
                            <p className="mt-3 text-2xl font-bold text-slate-900">{card.value}</p>
                        </div>
                    );
                })}
            </div>

            {/* Security Posture & Compliance Summary */}
            <div className="mt-6 grid gap-6 lg:grid-cols-3">
                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs lg:col-span-2">
                    <div className="mb-4 flex items-center justify-between">
                        <h2 className="text-sm font-semibold text-slate-900">
                            Entitas Perusahaan (Multi-Company)
                        </h2>
                        <span className="text-xs text-slate-500">
                            NPWP otomatis dimasking (UU PDP)
                        </span>
                    </div>

                    {companies.length === 0 ? (
                        <p className="text-sm text-slate-500">Belum ada perusahaan terdaftar.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b border-slate-200 text-xs text-slate-500">
                                        <th className="pb-2.5 font-medium">Kode</th>
                                        <th className="pb-2.5 font-medium">Badan Hukum</th>
                                        <th className="pb-2.5 font-medium">NPWP</th>
                                        <th className="pb-2.5 font-medium">Pajak / JKK</th>
                                        <th className="pb-2.5 text-right font-medium">Cabang</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {companies.map((company) => (
                                        <tr key={company.public_id}>
                                            <td className="py-3 font-mono text-xs font-semibold text-slate-800">
                                                {company.code}
                                            </td>
                                            <td className="py-3">
                                                <p className="font-medium text-slate-900">
                                                    {company.legal_name}
                                                </p>
                                                <p className="text-xs text-slate-500">
                                                    {company.name}
                                                </p>
                                            </td>
                                            <td className="py-3 font-mono text-xs text-slate-600">
                                                {company.npwp_masked ?? '—'}
                                            </td>
                                            <td className="py-3 text-xs text-slate-600">
                                                <span className="uppercase">
                                                    {company.default_tax_method}
                                                </span>{' '}
                                                · JKK Tier {company.default_jkk_risk_level}
                                            </td>
                                            <td className="py-3 text-right font-medium text-slate-900">
                                                {company.branches_count}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <div className="mb-4 flex items-center gap-2">
                        <ShieldCheck className="h-4 w-4 text-emerald-600" />
                        <h2 className="text-sm font-semibold text-slate-900">Status Keamanan</h2>
                    </div>

                    <dl className="space-y-3 text-xs">
                        <div className="flex items-center justify-between border-b border-slate-100 pb-2">
                            <dt className="flex items-center gap-1.5 text-slate-500">
                                <Database className="h-3.5 w-3.5" /> Database
                            </dt>
                            <dd className="font-mono font-semibold text-slate-800">
                                {securityStatus.database}
                            </dd>
                        </div>
                        <div className="flex items-center justify-between border-b border-slate-100 pb-2">
                            <dt className="flex items-center gap-1.5 text-slate-500">
                                <Lock className="h-3.5 w-3.5" /> Password Hash
                            </dt>
                            <dd className="font-mono font-semibold uppercase text-emerald-700">
                                {securityStatus.hashDriver}
                            </dd>
                        </div>
                        <div className="flex items-center justify-between border-b border-slate-100 pb-2">
                            <dt className="text-slate-500">PII Cipher</dt>
                            <dd className="font-mono font-medium text-slate-800">
                                {securityStatus.piiCipher}
                            </dd>
                        </div>
                        <div className="flex items-center justify-between border-b border-slate-100 pb-2">
                            <dt className="text-slate-500">Session Cookie</dt>
                            <dd className="font-medium text-emerald-700">
                                {securityStatus.httpOnlyCookies ? 'HttpOnly' : 'Standard'} ·{' '}
                                {securityStatus.sessionEncrypted ? 'Encrypted' : 'Plain'}
                            </dd>
                        </div>
                        <div className="flex items-center justify-between">
                            <dt className="text-slate-500">Master Regulasi</dt>
                            <dd className="font-medium text-slate-800">
                                {stats.bpjsRates} BPJS · {stats.ptkpValues} PTKP · {stats.roles}{' '}
                                Role
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>

            {/* Login Audit Feed */}
            <div className="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                <div className="mb-4 flex items-center justify-between">
                    <h2 className="text-sm font-semibold text-slate-900">
                        Aktivitas Keamanan Terbaru (login_logs)
                    </h2>
                    <span className="text-xs text-slate-500">Append-Only Audit Trail</span>
                </div>

                {recentLogins.length === 0 ? (
                    <p className="text-sm text-slate-500">Belum ada aktivitas login tercatat.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead>
                                <tr className="border-b border-slate-200 text-slate-500">
                                    <th className="pb-2 font-medium">Waktu (UTC)</th>
                                    <th className="pb-2 font-medium">Email</th>
                                    <th className="pb-2 font-medium">Event</th>
                                    <th className="pb-2 font-medium">IP Address</th>
                                    <th className="pb-2 font-medium">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {recentLogins.map((log) => (
                                    <tr key={log.id}>
                                        <td className="py-2.5 font-mono text-slate-600">
                                            {log.created_at
                                                ? log.created_at.replace('T', ' ').slice(0, 19)
                                                : '—'}
                                        </td>
                                        <td className="py-2.5 font-medium text-slate-800">
                                            {log.email_attempted}
                                        </td>
                                        <td className="py-2.5">
                                            <span
                                                className={`inline-flex rounded-md px-2 py-0.5 font-medium ring-1 ring-inset ${
                                                    eventBadgeStyles[log.event_type] ??
                                                    'bg-slate-100 text-slate-700 ring-slate-500/20'
                                                }`}
                                            >
                                                {log.event_type}
                                            </span>
                                        </td>
                                        <td className="py-2.5 font-mono text-slate-600">
                                            {log.ip_address ?? '—'}
                                        </td>
                                        <td className="py-2.5 text-slate-500">
                                            {log.failure_reason ?? 'OK'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
