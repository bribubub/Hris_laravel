import { Link, router, usePage } from '@inertiajs/react';
import {
    Bell,
    Briefcase,
    Building2,
    CalendarCheck2,
    ChevronDown,
    ChevronRight,
    Clock,
    Database,
    FileSpreadsheet,
    KeyRound,
    LayoutDashboard,
    LogOut,
    Megaphone,
    Menu,
    Settings,
    ShieldCheck,
    Target,
    UserCog,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useState, type PropsWithChildren } from 'react';
import type { SharedPageProps } from '@/types';

interface NavSubItem {
    label: string;
    href: string;
    tabKey: string;
    isDefault?: boolean;
    visible?: boolean;
    badge?: string;
}

interface NavItem {
    key: string;
    label: string;
    href: string;
    icon: typeof LayoutDashboard;
    visible: boolean;
    badge?: string;
    children?: NavSubItem[];
}

interface AppLayoutProps extends PropsWithChildren {
    title: string;
    subtitle?: string;
}

export default function AppLayout({ title, subtitle, children }: AppLayoutProps) {
    const page = usePage<SharedPageProps>();
    const { auth, flash, appName } = page.props;
    const currentUrl = page.url;
    const user = auth.user;
    const perms = new Set(user?.permissions ?? []);

    const [currentPath, queryString = ''] = currentUrl.split('?');
    const currentTabParam = new URLSearchParams(queryString).get('tab');

    const unreadBadge =
        user?.unread_notifications && user.unread_notifications > 0
            ? String(user.unread_notifications)
            : undefined;

    const navItems: NavItem[] = [
        {
            key: 'dashboard',
            label: 'Dashboard',
            href: '/dashboard',
            icon: LayoutDashboard,
            visible: true,
        },
        {
            key: 'master-data',
            label: 'Master Referensi',
            href: '/master-data',
            icon: Database,
            visible: perms.has('master.view'),
            children: [
                { label: 'Lookup Values', href: '/master-data?tab=lookup', tabKey: 'lookup', isDefault: true },
                { label: 'Wilayah RI', href: '/master-data?tab=regions', tabKey: 'regions' },
                { label: 'Master Bank', href: '/master-data?tab=banks', tabKey: 'banks' },
                { label: 'Jenis Dokumen', href: '/master-data?tab=documents', tabKey: 'documents' },
                { label: 'Terminasi, Aset & Request', href: '/master-data?tab=hr_types', tabKey: 'hr_types' },
            ],
        },
        {
            key: 'access-control',
            label: 'Akses & RBAC',
            href: '/access-control',
            icon: UserCog,
            visible: perms.has('rbac.view'),
            children: [
                { label: 'Akun User & Scope', href: '/access-control?tab=users', tabKey: 'users', isDefault: true },
                { label: 'Role & Matriks Permission', href: '/access-control?tab=roles', tabKey: 'roles' },
            ],
        },
        {
            key: 'organization',
            label: 'Organisasi',
            href: '/organization',
            icon: Building2,
            visible: perms.has('org.view'),
            children: [
                { label: 'Perusahaan', href: '/organization?tab=companies', tabKey: 'companies', isDefault: true },
                { label: 'Cabang', href: '/organization?tab=branches', tabKey: 'branches' },
                { label: 'Lokasi GPS', href: '/organization?tab=locations', tabKey: 'locations' },
                { label: 'Departemen', href: '/organization?tab=departments', tabKey: 'departments' },
                { label: 'Level & Jabatan', href: '/organization?tab=positions', tabKey: 'positions' },
            ],
        },
        {
            key: 'employees',
            label: 'Data Karyawan',
            href: '/employees',
            icon: Users,
            visible: perms.has('employee.view'),
        },
        {
            key: 'attendance',
            label: 'Absensi & Shift',
            href: '/attendance',
            icon: Clock,
            visible: perms.has('attendance.clock') || perms.has('attendance.view'),
            children: [
                { label: 'Absensi Web & Rekap', href: '/attendance?tab=clock', tabKey: 'clock', isDefault: true, visible: true },
                { label: 'Pola Kerja & Shift', href: '/attendance?tab=shifts', tabKey: 'shifts', visible: perms.has('attendance.manage') },
                { label: 'Shift Karyawan', href: '/attendance?tab=emp_shifts', tabKey: 'emp_shifts', visible: perms.has('attendance.manage') },
                { label: 'Roster Harian', href: '/attendance?tab=rosters', tabKey: 'rosters', visible: perms.has('attendance.manage') },
                { label: 'Hari Libur', href: '/attendance?tab=holidays', tabKey: 'holidays', visible: perms.has('attendance.manage') },
            ],
        },
        {
            key: 'requests',
            label: 'Cuti & Pengajuan',
            href: '/requests',
            icon: CalendarCheck2,
            visible: perms.has('request.submit') || perms.has('request.approve'),
            children: [
                { label: 'Inbox Pengajuan', href: '/requests?tab=inbox', tabKey: 'inbox', isDefault: true },
                { label: 'Koreksi Absensi', href: '/requests?tab=correction', tabKey: 'correction' },
                { label: 'Cuti & Cuti Jam (FIFO)', href: '/requests?tab=leave', tabKey: 'leave' },
                { label: 'Lembur PP 35/2021', href: '/requests?tab=overtime', tabKey: 'overtime' },
                { label: 'Reimbursement', href: '/requests?tab=reimbursement', tabKey: 'reimbursement' },
                { label: 'WFH, Shift & Dinas', href: '/requests?tab=others', tabKey: 'others' },
            ],
        },
        {
            key: 'payroll',
            label: 'Payroll & PPh 21',
            href: '/payroll',
            icon: FileSpreadsheet,
            visible: perms.has('salary.view'),
            children: [
                { label: 'Payroll Runs & Slip', href: '/payroll?tab=runs', tabKey: 'runs', isDefault: true },
                { label: 'BPJS Tarif & Laporan', href: '/payroll?tab=bpjs', tabKey: 'bpjs' },
                { label: 'Paket Gaji & Natura', href: '/payroll?tab=packages', tabKey: 'packages' },
                { label: 'Pinjaman Karyawan', href: '/payroll?tab=loans', tabKey: 'loans' },
                { label: 'PPh 21 & 1721-A1', href: '/payroll?tab=tax_1721', tabKey: 'tax_1721' },
                { label: 'Bank Transfer Batch', href: '/payroll?tab=batches', tabKey: 'batches' },
            ],
        },
        {
            key: 'operations',
            label: 'Operasional HR',
            href: '/operations',
            icon: Briefcase,
            visible:
                perms.has('asset.view') ||
                perms.has('training.view') ||
                perms.has('termination.process'),
            children: [
                { label: 'Aset & BAST', href: '/operations?tab=assets', tabKey: 'assets', isDefault: true },
                { label: 'Checklist Lifecycle', href: '/operations?tab=checklists', tabKey: 'checklists' },
                { label: 'Offboarding & Settlement', href: '/operations?tab=offboarding', tabKey: 'offboarding' },
                { label: 'Training & Ikatan Dinas', href: '/operations?tab=training', tabKey: 'training' },
            ],
        },
        {
            key: 'portal',
            label: 'Portal & Kebijakan',
            href: '/portal',
            icon: Megaphone,
            visible: perms.has('portal.view') || perms.has('announcement.manage'),
        },
        {
            key: 'performance',
            label: 'Kinerja & KPI',
            href: '/performance',
            icon: Target,
            visible:
                perms.has('kpi.view') ||
                perms.has('kpi.manage') ||
                perms.has('appraisal.review'),
            children: [
                { label: 'Penilaian & Probation', href: '/performance?tab=appraisals', tabKey: 'appraisals', isDefault: true },
                { label: 'Template KPI & Override', href: '/performance?tab=templates', tabKey: 'templates' },
                { label: 'Siklus, Rating & Katalog', href: '/performance?tab=setup', tabKey: 'setup' },
            ],
        },
        {
            key: 'system',
            label: 'Sistem & Surat',
            href: '/system',
            icon: Settings,
            visible: true,
            badge: unreadBadge,
            children: [
                { label: 'Otomatisasi Surat', href: '/system?tab=documents', tabKey: 'documents', isDefault: true, visible: true },
                { label: 'Bulk Import CSV', href: '/system?tab=imports', tabKey: 'imports', visible: perms.has('import.manage') },
                { label: 'Notifikasi', href: '/system?tab=notifications', tabKey: 'notifications', visible: true, badge: unreadBadge },
                { label: 'Pengaturan Sistem', href: '/system?tab=settings', tabKey: 'settings', visible: perms.has('settings.manage') },
                { label: 'Pusat Audit & Log', href: '/system?tab=audit', tabKey: 'audit', visible: perms.has('audit.view') },
            ],
        },
    ];

    const isParentActive = (href: string) =>
        currentPath === href || currentPath.startsWith(href + '/');

    const activeGroupKey =
        navItems.find((item) => item.visible && item.children && isParentActive(item.href))?.key ??
        null;

    const [openGroups, setOpenGroups] = useState<Record<string, boolean>>(() =>
        activeGroupKey ? { [activeGroupKey]: true } : {}
    );
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

    useEffect(() => {
        if (activeGroupKey) {
            setOpenGroups((prev) => (prev[activeGroupKey] ? prev : { ...prev, [activeGroupKey]: true }));
        }
    }, [activeGroupKey]);

    const toggleGroup = (key: string) => {
        setOpenGroups((prev) => ({ ...prev, [key]: !prev[key] }));
    };

    const handleLogout = () => {
        router.post('/logout');
    };

    const renderSidebarNav = (onNavigate?: () => void) => (
        <nav className="flex-1 space-y-1 overflow-y-auto p-3">
            {navItems
                .filter((item) => item.visible)
                .map((item) => {
                    const Icon = item.icon;
                    const parentActive = isParentActive(item.href);
                    const visibleChildren = (item.children ?? []).filter(
                        (child) => child.visible !== false
                    );

                    // Dropdown parent when the module has 2+ visible sub-features
                    if (visibleChildren.length > 1) {
                        const isOpen = !!openGroups[item.key];
                        return (
                            <div key={item.key}>
                                <button
                                    type="button"
                                    onClick={() => toggleGroup(item.key)}
                                    aria-expanded={isOpen}
                                    className={`flex w-full items-center justify-between rounded-lg px-3 py-2.5 text-left text-sm font-medium transition ${
                                        parentActive
                                            ? 'bg-slate-100 text-slate-950 font-semibold'
                                            : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900'
                                    }`}
                                >
                                    <span className="flex min-w-0 items-center gap-2.5">
                                        <Icon
                                            className={`h-4 w-4 shrink-0 ${
                                                parentActive ? 'text-slate-900' : 'text-slate-500'
                                            }`}
                                        />
                                        <span className="truncate">{item.label}</span>
                                    </span>
                                    <span className="ml-2 flex shrink-0 items-center gap-1.5">
                                        {item.badge && !isOpen && (
                                            <span className="rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700">
                                                {item.badge}
                                            </span>
                                        )}
                                        <ChevronDown
                                            className={`h-4 w-4 text-slate-400 transition-transform duration-200 ${
                                                isOpen ? 'rotate-180 text-slate-700' : ''
                                            }`}
                                        />
                                    </span>
                                </button>

                                {isOpen && (
                                    <div className="mt-1 ml-4 space-y-0.5 border-l border-slate-200 pl-2.5">
                                        {visibleChildren.map((child) => {
                                            const childActive =
                                                parentActive &&
                                                (currentTabParam === child.tabKey ||
                                                    (!currentTabParam && Boolean(child.isDefault)));
                                            return (
                                                <Link
                                                    key={child.href}
                                                    href={child.href}
                                                    onClick={onNavigate}
                                                    className={`flex items-center justify-between rounded-lg px-2.5 py-2 text-xs font-medium transition ${
                                                        childActive
                                                            ? 'bg-slate-900 text-white shadow-xs'
                                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                                                    }`}
                                                >
                                                    <span className="truncate">{child.label}</span>
                                                    {child.badge && (
                                                        <span
                                                            className={`ml-2 rounded-full px-1.5 py-0.5 text-[10px] font-semibold ${
                                                                childActive
                                                                    ? 'bg-white/20 text-white'
                                                                    : 'bg-rose-100 text-rose-700'
                                                            }`}
                                                        >
                                                            {child.badge}
                                                        </span>
                                                    )}
                                                </Link>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>
                        );
                    }

                    // Single direct link (no children or only 1 visible child)
                    const directHref =
                        visibleChildren.length === 1 ? visibleChildren[0].href : item.href;

                    return (
                        <Link
                            key={item.key}
                            href={directHref}
                            onClick={onNavigate}
                            className={`flex items-center justify-between rounded-lg px-3 py-2.5 text-sm font-medium transition ${
                                parentActive
                                    ? 'bg-slate-900 text-white shadow-xs'
                                    : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900'
                            }`}
                        >
                            <span className="flex min-w-0 items-center gap-2.5">
                                <Icon className="h-4 w-4 shrink-0" />
                                <span className="truncate">{item.label}</span>
                            </span>
                            {item.badge && (
                                <span
                                    className={`rounded-full px-1.5 py-0.5 text-[10px] font-semibold ${
                                        parentActive
                                            ? 'bg-white/20 text-white'
                                            : 'bg-rose-100 text-rose-700'
                                    }`}
                                >
                                    {item.badge}
                                </span>
                            )}
                        </Link>
                    );
                })}
        </nav>
    );

    const renderUserFooter = () =>
        user && (
            <div className="shrink-0 border-t border-slate-200 p-4">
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
        );

    return (
        <div className="flex min-h-screen bg-slate-50 text-slate-900">
            {/* Desktop Sidebar */}
            <aside className="sticky top-0 hidden h-screen w-64 shrink-0 flex-col border-r border-slate-200 bg-white lg:flex">
                <div className="flex h-16 shrink-0 items-center gap-3 border-b border-slate-200 px-5">
                    <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-slate-900 text-white">
                        <ShieldCheck className="h-5 w-5" />
                    </div>
                    <div className="min-w-0">
                        <p className="truncate text-sm font-semibold tracking-tight text-slate-900">
                            {appName}
                        </p>
                        <p className="text-xs text-slate-500">v2.0 Enterprise</p>
                    </div>
                </div>

                {renderSidebarNav()}
                {renderUserFooter()}
            </aside>

            {/* Mobile Drawer Sidebar */}
            {mobileMenuOpen && (
                <div className="fixed inset-0 z-50 flex lg:hidden">
                    <div
                        className="fixed inset-0 bg-slate-900/40 backdrop-blur-[1px]"
                        onClick={() => setMobileMenuOpen(false)}
                    />
                    <aside className="relative z-10 flex h-full w-72 max-w-[85vw] flex-col bg-white shadow-xl">
                        <div className="flex h-16 shrink-0 items-center justify-between border-b border-slate-200 px-4">
                            <div className="flex items-center gap-2.5">
                                <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-900 text-white">
                                    <ShieldCheck className="h-4 w-4" />
                                </div>
                                <div>
                                    <p className="text-sm font-semibold text-slate-900">{appName}</p>
                                    <p className="text-[11px] text-slate-500">v2.0 Enterprise</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setMobileMenuOpen(false)}
                                className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                aria-label="Tutup menu"
                            >
                                <X className="h-5 w-5" />
                            </button>
                        </div>

                        {renderSidebarNav(() => setMobileMenuOpen(false))}
                        {renderUserFooter()}
                    </aside>
                </div>
            )}

            {/* Main area */}
            <div className="flex min-w-0 flex-1 flex-col">
                <header className="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-200 bg-white px-4 sm:px-6">
                    <div className="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            onClick={() => setMobileMenuOpen(true)}
                            className="inline-flex items-center justify-center rounded-lg border border-slate-200 p-2 text-slate-700 hover:bg-slate-100 lg:hidden"
                            aria-label="Buka menu navigasi"
                        >
                            <Menu className="h-4 w-4" />
                        </button>
                        <div className="flex min-w-0 items-center gap-2">
                            <h1 className="truncate text-base font-semibold text-slate-900 sm:text-lg">
                                {title}
                            </h1>
                            {subtitle && (
                                <>
                                    <ChevronRight className="hidden h-4 w-4 shrink-0 text-slate-400 sm:block" />
                                    <span className="hidden truncate rounded-md bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700 sm:inline-flex">
                                        {subtitle}
                                    </span>
                                </>
                            )}
                        </div>
                    </div>
                    <div className="flex shrink-0 items-center gap-2">
                        <Link
                            href="/system?tab=notifications"
                            className="relative inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50"
                            title="Notifikasi"
                        >
                            <Bell className="h-3.5 w-3.5" />
                            {unreadBadge ? (
                                <span className="rounded-full bg-rose-600 px-1.5 py-0.5 text-[10px] font-bold text-white">
                                    {unreadBadge}
                                </span>
                            ) : null}
                        </Link>
                        <Link
                            href="/password/change"
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50"
                        >
                            <KeyRound className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">Ubah Kata Sandi</span>
                        </Link>
                        <button
                            type="button"
                            onClick={handleLogout}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-medium text-rose-700 transition hover:bg-rose-100"
                        >
                            <LogOut className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">Keluar</span>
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
