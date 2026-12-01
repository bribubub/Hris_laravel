import { Link, router, usePage } from '@inertiajs/react';
import {
    Building2,
    CalendarCheck2,
    Clock,
    FileSpreadsheet,
    KeyRound,
    LayoutDashboard,
    LogOut,
    ShieldCheck,
    Users,
} from 'lucide-react';
import type { PropsWithChildren } from 'react';
import type { SharedPageProps } from '@/types';

interface AppLayoutProps extends PropsWithChildren {
    title: string;
}

const navItems = [
    { label: 'Dashboard', href: '/dashboard', icon: LayoutDashboard, ready: true },
    { label: 'Organisasi & Cabang', href: '#', icon: Building2, ready: false },
    { label: 'Data Karyawan', href: '#', icon: Users, ready: false },
    { label: 'Absensi & Shift', href: '#', icon: Clock, ready: false },
    { label: 'Cuti & Pengajuan', href: '#', icon: CalendarCheck2, ready: false },
    { label: 'Payroll & PPh 21', href: '#', icon: FileSpreadsheet, ready: false },
];

export default function AppLayout({ title, children }: AppLayoutProps) {
    const { auth, flash, appName } = usePage<SharedPageProps>().props;
    const user = auth.user;

    const handleLogout = () => {
        router.post('/logout');
    };

    return (
        <div className="flex min-h-screen bg-slate-50 text-slate-900">
            {/* Sidebar */}
            <aside className="hidden w-64 shrink-0 flex-col border-r border-slate-200 bg-white lg:flex">
                <div className="flex h-16 items-center gap-3 border-b border-slate-200 px-5">
                    <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-slate-900 text-white">
                        <ShieldCheck className="h-5 w-5" />
                    </div>
                    <div>
                        <p className="text-sm font-semibold tracking-tight text-slate-900">{appName}</p>
                        <p className="text-xs text-slate-500">v2.0 Enterprise</p>
                    </div>
                </div>

                <nav className="flex-1 space-y-1 p-3">
                    {navItems.map((item) => {
                        const Icon = item.icon;
                        if (item.ready) {
                            return (
                                <Link
                                    key={item.label}
                                    href={item.href}
                                    className="flex items-center justify-between rounded-lg bg-slate-900 px-3 py-2.5 text-sm font-medium text-white transition"
                                >
                                    <span className="flex items-center gap-2.5">
                                        <Icon className="h-4 w-4" />
                                        {item.label}
                                    </span>
                                </Link>
                            );
                        }
                        return (
                            <div
                                key={item.label}
                                className="flex cursor-not-allowed items-center justify-between rounded-lg px-3 py-2.5 text-sm text-slate-400"
                            >
                                <span className="flex items-center gap-2.5">
                                    <Icon className="h-4 w-4" />
                                    {item.label}
                                </span>
                                <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-500">
                                    Segera
                                </span>
                            </div>
                        );
                    })}
                </nav>

                {user && (
                    <div className="border-t border-slate-200 p-4">
                        <p className="truncate text-sm font-medium text-slate-900">
                            {user.employee_name ?? user.email}
                        </p>
                        <div className="mt-1.5 flex flex-wrap gap-1">
                            {user.roles.map((role) => (
                                <span
                                    key={role}
                                    className="inline-flex items-center rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20"
                                >
                                    {role}
                                </span>
                            ))}
                        </div>
                    </div>
                )}
            </aside>

            {/* Main area */}
            <div className="flex min-w-0 flex-1 flex-col">
                <header className="flex h-16 items-center justify-between border-b border-slate-200 bg-white px-6">
                    <h1 className="text-lg font-semibold text-slate-900">{title}</h1>
                    <div className="flex items-center gap-2">
                        <Link
                            href="/password/change"
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50"
                        >
                            <KeyRound className="h-3.5 w-3.5" />
                            Ubah Kata Sandi
                        </Link>
                        <button
                            type="button"
                            onClick={handleLogout}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-medium text-rose-700 transition hover:bg-rose-100"
                        >
                            <LogOut className="h-3.5 w-3.5" />
                            Keluar
                        </button>
                    </div>
                </header>

                <main className="mx-auto w-full max-w-7xl flex-1 p-6">
                    {flash.success && (
                        <div className="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                            {flash.success}
                        </div>
                    )}
                    {flash.error && (
                        <div className="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                            {flash.error}
                        </div>
                    )}
                    {flash.warning && (
                        <div className="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                            {flash.warning}
                        </div>
                    )}
                    {children}
                </main>
            </div>
        </div>
    );
}
