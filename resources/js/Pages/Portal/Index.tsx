import { Head, router, useForm } from '@inertiajs/react';
import {
    CheckCircle2,
    Download,
    FileCheck2,
    Megaphone,
    ShieldCheck,
    Trash2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import AppLayout from '@/Layouts/AppLayout';

interface CompanyOption {
    id: number;
    code: string;
    name: string;
}

interface BranchOption {
    id: number;
    company_id: number;
    code: string;
    name: string;
}

interface AnnouncementItem {
    id: number;
    company_id: number;
    company_code: string | null;
    company_name: string | null;
    branch_name: string | null;
    announcement_type: 'news' | 'policy' | 'memo';
    title: string;
    content: string;
    policy_version: string | null;
    requires_ack: boolean;
    published_at: string | null;
    expires_at: string | null;
    creator_email: string | null;
    total_reads: number;
    total_acknowledged: number;
    file: {
        public_id: string;
        original_name: string;
    } | null;
    my_read_at: string | null;
    my_acknowledged_at: string | null;
}

interface PortalPageProps {
    announcements: AnnouncementItem[];
    companies: CompanyOption[];
    branches: BranchOption[];
    hasEmployeeProfile: boolean;
    abilities: {
        canManage: boolean;
    };
}

const typeLabel: Record<string, { label: string; cls: string }> = {
    policy: { label: 'Kebijakan / PP', cls: 'bg-rose-50 text-rose-700 ring-rose-600/20' },
    memo: { label: 'Memo Internal', cls: 'bg-amber-50 text-amber-700 ring-amber-600/20' },
    news: { label: 'Pengumuman', cls: 'bg-sky-50 text-sky-700 ring-sky-600/20' },
};

export default function PortalIndex({
    announcements,
    companies,
    branches,
    hasEmployeeProfile,
    abilities,
}: PortalPageProps) {
    const form = useForm<{
        company_id: string;
        branch_id: string;
        announcement_type: 'news' | 'policy' | 'memo';
        title: string;
        content: string;
        policy_version: string;
        requires_ack: boolean;
        publish_now: boolean;
        attachment: File | null;
    }>({
        company_id: companies[0]?.id ? String(companies[0].id) : '',
        branch_id: '',
        announcement_type: 'policy',
        title: '',
        content: '',
        policy_version: 'v1.0',
        requires_ack: true,
        publish_now: true,
        attachment: null,
    });

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/portal/announcements', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset('title', 'content', 'attachment'),
        });
    };

    return (
        <AppLayout title="Portal Pengumuman & Kebijakan Perusahaan">
            <Head title="Portal & Kebijakan" />

            <div className="space-y-6">
                {abilities.canManage && (
                    <form
                        onSubmit={handleSubmit}
                        className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <div className="flex items-center gap-2">
                            <Megaphone className="h-4 w-4 text-slate-700" />
                            <h2 className="text-sm font-semibold text-slate-900">
                                Terbitkan Pengumuman, Memo, atau Kebijakan Wajib Baca
                            </h2>
                        </div>
                        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <label className="text-xs font-medium text-slate-600">Perusahaan</label>
                                <select
                                    value={form.data.company_id}
                                    onChange={(e) => form.setData('company_id', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    {companies.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.code} — {c.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">Target Cabang</label>
                                <select
                                    value={form.data.branch_id}
                                    onChange={(e) => form.setData('branch_id', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option value="">Seluruh Cabang</option>
                                    {branches
                                        .filter((b) => String(b.company_id) === form.data.company_id)
                                        .map((b) => (
                                            <option key={b.id} value={b.id}>
                                                {b.code} — {b.name}
                                            </option>
                                        ))}
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">Tipe Publikasi</label>
                                <select
                                    value={form.data.announcement_type}
                                    onChange={(e) =>
                                        form.setData(
                                            'announcement_type',
                                            e.target.value as 'news' | 'policy' | 'memo'
                                        )
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option value="policy">Kebijakan / Peraturan Perusahaan</option>
                                    <option value="memo">Memo Internal</option>
                                    <option value="news">Berita / Pengumuman</option>
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">Versi Kebijakan (Opsional)</label>
                                <input
                                    type="text"
                                    placeholder="v2.1-2026"
                                    value={form.data.policy_version}
                                    onChange={(e) => form.setData('policy_version', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <div className="sm:col-span-2 lg:col-span-4">
                                <label className="text-xs font-medium text-slate-600">Judul</label>
                                <input
                                    type="text"
                                    required
                                    placeholder="Contoh: Pembaruan Kebijakan Work From Home & Keamanan Informasi"
                                    value={form.data.title}
                                    onChange={(e) => form.setData('title', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <div className="sm:col-span-2 lg:col-span-4">
                                <label className="text-xs font-medium text-slate-600">Isi Pengumuman / Ringkasan Kebijakan</label>
                                <textarea
                                    rows={3}
                                    required
                                    value={form.data.content}
                                    onChange={(e) => form.setData('content', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <div className="sm:col-span-2">
                                <label className="text-xs font-medium text-slate-600">Lampiran Dokumen PDF (Privat)</label>
                                <input
                                    type="file"
                                    accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                                    onChange={(e) => form.setData('attachment', e.target.files?.[0] ?? null)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                            </div>
                            <div className="flex items-center gap-2 pt-4">
                                <input
                                    id="req_ack"
                                    type="checkbox"
                                    checked={form.data.requires_ack}
                                    onChange={(e) => form.setData('requires_ack', e.target.checked)}
                                    className="h-4 w-4 rounded border-slate-300"
                                />
                                <label htmlFor="req_ack" className="text-xs font-medium text-slate-700">
                                    Wajib Persetujuan (Acknowledge)
                                </label>
                            </div>
                            <div className="flex items-end justify-end">
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Terbitkan Sekarang
                                </button>
                            </div>
                        </div>
                    </form>
                )}

                {/* Feed */}
                <div className="space-y-4">
                    {announcements.map((item) => {
                        const badge = typeLabel[item.announcement_type] ?? typeLabel.news;
                        const isAcked = Boolean(item.my_acknowledged_at);
                        const isRead = Boolean(item.my_read_at);

                        return (
                            <article
                                key={item.id}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span
                                                className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${badge.cls}`}
                                            >
                                                {badge.label}
                                            </span>
                                            {item.policy_version && (
                                                <span className="rounded bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-medium text-slate-700">
                                                    {item.policy_version}
                                                </span>
                                            )}
                                            {item.requires_ack && (
                                                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">
                                                    <ShieldCheck className="h-3 w-3" /> Wajib Disetujui
                                                </span>
                                            )}
                                        </div>
                                        <h3 className="mt-2 text-base font-semibold text-slate-900">{item.title}</h3>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            {item.company_name} {item.branch_name ? `• ${item.branch_name}` : '• Semua Cabang'} •{' '}
                                            Diterbitkan: {item.published_at ?? 'Draft'}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3 text-xs text-slate-500">
                                        <span>
                                            Dibaca: <strong className="text-slate-800">{item.total_reads}</strong>
                                        </span>
                                        {item.requires_ack && (
                                            <span>
                                                Disetujui:{' '}
                                                <strong className="text-emerald-700">{item.total_acknowledged}</strong>
                                            </span>
                                        )}
                                        {abilities.canManage && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.delete(`/portal/announcements/${item.id}`, {
                                                        preserveScroll: true,
                                                    })
                                                }
                                                className="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50"
                                                title="Arsipkan"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </button>
                                        )}
                                    </div>
                                </div>

                                <p className="mt-3 whitespace-pre-line text-sm leading-relaxed text-slate-700">
                                    {item.content}
                                </p>

                                <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
                                    <div>
                                        {item.file && (
                                            <a
                                                href={`/portal/announcements/${item.id}/download`}
                                                className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100"
                                            >
                                                <Download className="h-3.5 w-3.5" />
                                                Unduh Lampiran ({item.file.original_name})
                                            </a>
                                        )}
                                    </div>

                                    {hasEmployeeProfile && (
                                        <div className="flex items-center gap-2">
                                            {item.requires_ack ? (
                                                isAcked ? (
                                                    <span className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-700">
                                                        <FileCheck2 className="h-4 w-4" />
                                                        Sudah Disetujui ({item.my_acknowledged_at})
                                                    </span>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.post(
                                                                `/portal/announcements/${item.id}/acknowledge`,
                                                                { acknowledge: true },
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                        className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-700 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800"
                                                    >
                                                        <FileCheck2 className="h-4 w-4" />
                                                        Saya Membaca & Menyetujui Kebijakan
                                                    </button>
                                                )
                                            ) : isRead ? (
                                                <span className="inline-flex items-center gap-1 text-xs text-slate-500">
                                                    <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" />
                                                    Sudah dibaca
                                                </span>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.post(
                                                            `/portal/announcements/${item.id}/acknowledge`,
                                                            { acknowledge: false },
                                                            { preserveScroll: true }
                                                        )
                                                    }
                                                    className="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                                >
                                                    Tandai Sudah Dibaca
                                                </button>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </article>
                        );
                    })}
                </div>
            </div>
        </AppLayout>
    );
}
