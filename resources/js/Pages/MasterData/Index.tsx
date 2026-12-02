import { Head, router, useForm } from '@inertiajs/react';
import { BookOpen, Building, FileText, Landmark, MapPin, Package, Plus, Search } from 'lucide-react';
import { type FormEvent, useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';

interface LookupItem {
    id: number;
    category: string;
    code: string;
    label_id: string;
    label_en: string;
    sort_order: number;
    is_active: boolean;
}

interface ProvinceItem {
    id: number;
    code: string;
    name: string;
    cities_count: number;
    is_active: boolean;
}

interface CityItem {
    id: number;
    province_id: number;
    province_name: string | null;
    code: string;
    name: string;
    is_active: boolean;
}

interface BankItem {
    id: number;
    code: string;
    bi_fast_code: string | null;
    swift_code: string | null;
    name: string;
    is_active: boolean;
}

interface DocumentTypeItem {
    id: number;
    code: string;
    label_id: string;
    label_en: string;
    is_mandatory: boolean;
    has_expiry: boolean;
    retention_months: number | null;
    is_active: boolean;
}

interface TerminationTypeItem {
    id: number;
    code: string;
    label_id: string;
    label_en: string;
    is_voluntary: boolean;
    severance_rule_code: string | null;
    is_active: boolean;
}

interface AssetCategoryItem {
    id: number;
    code: string;
    label_id: string;
    label_en: string;
    requires_serial_number: boolean;
    is_active: boolean;
}

interface RequestTypeItem {
    id: number;
    code: string;
    label_id: string;
    label_en: string;
    requires_approval: boolean;
    is_active: boolean;
}

interface MasterDataProps {
    canManage: boolean;
    categories: string[];
    lookupValues: LookupItem[];
    provinces: ProvinceItem[];
    cities: CityItem[];
    banks: BankItem[];
    documentTypes: DocumentTypeItem[];
    terminationTypes: TerminationTypeItem[];
    assetCategories: AssetCategoryItem[];
    requestTypes: RequestTypeItem[];
}

type TabKey = 'lookup' | 'regions' | 'banks' | 'documents' | 'hr_types';

export default function MasterDataIndex({
    canManage,
    categories,
    lookupValues,
    provinces,
    cities,
    banks,
    documentTypes,
    terminationTypes,
    assetCategories,
    requestTypes,
}: MasterDataProps) {
    const [tab, setTab] = useState<TabKey>('lookup');
    const [selectedCategory, setSelectedCategory] = useState<string>('ALL');
    const [search, setSearch] = useState('');
    const [selectedProvinceId, setSelectedProvinceId] = useState<string>('ALL');

    const lookupForm = useForm({
        category: categories[0] ?? 'gender',
        code: '',
        label_id: '',
        label_en: '',
        sort_order: 0,
    });

    const bankForm = useForm({
        code: '',
        name: '',
        bi_fast_code: '',
        swift_code: '',
    });

    const cityForm = useForm({
        province_id: provinces[0]?.id ? String(provinces[0].id) : '',
        code: '',
        name: '',
    });

    const docForm = useForm({
        code: '',
        label_id: '',
        label_en: '',
        is_mandatory: false,
        has_expiry: false,
        retention_months: '',
    });

    const assetForm = useForm({
        code: '',
        label_id: '',
        label_en: '',
        requires_serial_number: true,
    });

    const filteredLookups = useMemo(() => {
        return lookupValues.filter((item) => {
            if (selectedCategory !== 'ALL' && item.category !== selectedCategory) return false;
            if (search.trim() !== '') {
                const q = search.toLowerCase();
                return (
                    item.code.toLowerCase().includes(q) ||
                    item.label_id.toLowerCase().includes(q) ||
                    item.label_en.toLowerCase().includes(q) ||
                    item.category.toLowerCase().includes(q)
                );
            }
            return true;
        });
    }, [lookupValues, selectedCategory, search]);

    const filteredCities = useMemo(() => {
        return cities.filter((c) => {
            if (selectedProvinceId !== 'ALL' && String(c.province_id) !== selectedProvinceId) {
                return false;
            }
            return true;
        });
    }, [cities, selectedProvinceId]);

    const submitLookup = (e: FormEvent) => {
        e.preventDefault();
        lookupForm.post('/master-data/lookups', {
            preserveScroll: true,
            onSuccess: () => lookupForm.reset('code', 'label_id', 'label_en', 'sort_order'),
        });
    };

    const submitBank = (e: FormEvent) => {
        e.preventDefault();
        bankForm.post('/master-data/banks', {
            preserveScroll: true,
            onSuccess: () => bankForm.reset(),
        });
    };

    const submitCity = (e: FormEvent) => {
        e.preventDefault();
        cityForm.post('/master-data/cities', {
            preserveScroll: true,
            onSuccess: () => cityForm.reset('code', 'name'),
        });
    };

    const submitDocType = (e: FormEvent) => {
        e.preventDefault();
        docForm.post('/master-data/document-types', {
            preserveScroll: true,
            onSuccess: () => docForm.reset(),
        });
    };

    const submitAssetCategory = (e: FormEvent) => {
        e.preventDefault();
        assetForm.post('/master-data/asset-categories', {
            preserveScroll: true,
            onSuccess: () => assetForm.reset('code', 'label_id', 'label_en'),
        });
    };

    const tabs: { key: TabKey; label: string; count: number; icon: typeof BookOpen }[] = [
        { key: 'lookup', label: 'Lookup Values', count: lookupValues.length, icon: BookOpen },
        { key: 'regions', label: 'Wilayah RI', count: provinces.length + cities.length, icon: MapPin },
        { key: 'banks', label: 'Master Bank', count: banks.length, icon: Landmark },
        { key: 'documents', label: 'Jenis Dokumen', count: documentTypes.length, icon: FileText },
        {
            key: 'hr_types',
            label: 'Terminasi, Aset & Request',
            count: terminationTypes.length + assetCategories.length + requestTypes.length,
            icon: Package,
        },
    ];

    return (
        <AppLayout title="Master Referensi (Modul 1)">
            <Head title="Master Referensi" />

            {/* Tabs */}
            <div className="mb-6 flex flex-wrap gap-2">
                {tabs.map((item) => {
                    const Icon = item.icon;
                    const active = tab === item.key;
                    return (
                        <button
                            key={item.key}
                            type="button"
                            onClick={() => setTab(item.key)}
                            className={`inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-medium transition ${
                                active
                                    ? 'border-slate-900 bg-slate-900 text-white'
                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                            }`}
                        >
                            <Icon className="h-3.5 w-3.5" />
                            {item.label}
                            <span
                                className={`rounded-md px-1.5 py-0.5 text-[10px] ${
                                    active
                                        ? 'bg-white/20 text-white'
                                        : 'bg-slate-100 text-slate-600'
                                }`}
                            >
                                {item.count}
                            </span>
                        </button>
                    );
                })}
            </div>

            {/* TAB 1: LOOKUP VALUES */}
            {tab === 'lookup' && (
                <div className="space-y-5">
                    {canManage && (
                        <form
                            onSubmit={submitLookup}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                                <Plus className="h-4 w-4" /> Tambah Lookup Value
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-5">
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Kategori
                                    </label>
                                    <select
                                        value={lookupForm.data.category}
                                        onChange={(e) =>
                                            lookupForm.setData('category', e.target.value)
                                        }
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        {categories.map((cat) => (
                                            <option key={cat} value={cat}>
                                                {cat}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Kode
                                    </label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="MISAL_KODE"
                                        value={lookupForm.data.code}
                                        onChange={(e) => lookupForm.setData('code', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    {lookupForm.errors.code && (
                                        <p className="mt-1 text-[11px] text-rose-600">
                                            {lookupForm.errors.code}
                                        </p>
                                    )}
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Label (ID)
                                    </label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="Bahasa Indonesia"
                                        value={lookupForm.data.label_id}
                                        onChange={(e) =>
                                            lookupForm.setData('label_id', e.target.value)
                                        }
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Label (EN)
                                    </label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="English Label"
                                        value={lookupForm.data.label_en}
                                        onChange={(e) =>
                                            lookupForm.setData('label_en', e.target.value)
                                        }
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                                <div className="flex items-end">
                                    <button
                                        type="submit"
                                        disabled={lookupForm.processing}
                                        className="w-full rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                                    >
                                        Simpan
                                    </button>
                                </div>
                            </div>
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div className="flex items-center gap-2">
                                <select
                                    value={selectedCategory}
                                    onChange={(e) => setSelectedCategory(e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                >
                                    <option value="ALL">
                                        Semua Kategori ({categories.length})
                                    </option>
                                    {categories.map((cat) => (
                                        <option key={cat} value={cat}>
                                            {cat}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="text"
                                    placeholder="Cari kode / label..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    className="rounded-lg border border-slate-300 py-1.5 pr-3 pl-8 text-xs"
                                />
                            </div>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Kategori</th>
                                        <th className="pb-2 font-medium">Kode</th>
                                        <th className="pb-2 font-medium">Label ID</th>
                                        <th className="pb-2 font-medium">Label EN</th>
                                        <th className="pb-2 font-medium">Status</th>
                                        {canManage && <th className="pb-2 text-right font-medium">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {filteredLookups.map((item) => (
                                        <tr key={item.id}>
                                            <td className="py-2.5 font-mono text-slate-500">
                                                {item.category}
                                            </td>
                                            <td className="py-2.5 font-mono font-semibold text-slate-800">
                                                {item.code}
                                            </td>
                                            <td className="py-2.5 text-slate-900">
                                                {item.label_id}
                                            </td>
                                            <td className="py-2.5 text-slate-600">
                                                {item.label_en}
                                            </td>
                                            <td className="py-2.5">
                                                <span
                                                    className={`inline-flex rounded-md px-2 py-0.5 text-[11px] font-medium ${
                                                        item.is_active
                                                            ? 'bg-emerald-50 text-emerald-700'
                                                            : 'bg-slate-100 text-slate-500'
                                                    }`}
                                                >
                                                    {item.is_active ? 'Aktif' : 'Nonaktif'}
                                                </span>
                                            </td>
                                            {canManage && (
                                                <td className="py-2.5 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.patch(
                                                                `/master-data/lookups/${item.id}/toggle`,
                                                                {},
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                        className="text-xs font-medium text-slate-600 hover:text-slate-900"
                                                    >
                                                        {item.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 2: REGIONS */}
            {tab === 'regions' && (
                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Provinsi ({provinces.length})
                        </h2>
                        <div className="max-h-[520px] space-y-1 overflow-y-auto pr-1">
                            <button
                                type="button"
                                onClick={() => setSelectedProvinceId('ALL')}
                                className={`flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs ${
                                    selectedProvinceId === 'ALL'
                                        ? 'bg-slate-900 font-medium text-white'
                                        : 'hover:bg-slate-50'
                                }`}
                            >
                                <span>Semua Provinsi</span>
                                <span>{cities.length} kota</span>
                            </button>
                            {provinces.map((p) => (
                                <button
                                    key={p.id}
                                    type="button"
                                    onClick={() => setSelectedProvinceId(String(p.id))}
                                    className={`flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs ${
                                        selectedProvinceId === String(p.id)
                                            ? 'bg-slate-900 font-medium text-white'
                                            : 'text-slate-700 hover:bg-slate-50'
                                    }`}
                                >
                                    <span>
                                        <span className="mr-1.5 font-mono opacity-60">{p.code}</span>
                                        {p.name}
                                    </span>
                                    <span className="opacity-70">{p.cities_count}</span>
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="space-y-5 lg:col-span-2">
                        {canManage && (
                            <form
                                onSubmit={submitCity}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                    Tambah Kota / Kabupaten
                                </h2>
                                <div className="grid gap-3 sm:grid-cols-4">
                                    <select
                                        value={cityForm.data.province_id}
                                        onChange={(e) =>
                                            cityForm.setData('province_id', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        {provinces.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="text"
                                        required
                                        placeholder="Kode BPS (mis. 3272)"
                                        value={cityForm.data.code}
                                        onChange={(e) => cityForm.setData('code', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="text"
                                        required
                                        placeholder="Nama Kota / Kabupaten"
                                        value={cityForm.data.name}
                                        onChange={(e) => cityForm.setData('name', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <button
                                        type="submit"
                                        disabled={cityForm.processing}
                                        className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                    >
                                        Tambah Kota
                                    </button>
                                </div>
                                {(cityForm.errors.code || cityForm.errors.name) && (
                                    <p className="mt-2 text-xs text-rose-600">
                                        {cityForm.errors.code ?? cityForm.errors.name}
                                    </p>
                                )}
                            </form>
                        )}

                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Daftar Kota / Kabupaten ({filteredCities.length})
                            </h2>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-xs">
                                    <thead>
                                        <tr className="border-b border-slate-200 text-slate-500">
                                            <th className="pb-2 font-medium">Kode</th>
                                            <th className="pb-2 font-medium">Kota / Kabupaten</th>
                                            <th className="pb-2 font-medium">Provinsi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {filteredCities.map((c) => (
                                            <tr key={c.id}>
                                                <td className="py-2.5 font-mono text-slate-600">
                                                    {c.code}
                                                </td>
                                                <td className="py-2.5 font-medium text-slate-900">
                                                    {c.name}
                                                </td>
                                                <td className="py-2.5 text-slate-600">
                                                    {c.province_name}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 3: BANKS */}
            {tab === 'banks' && (
                <div className="space-y-5">
                    {canManage && (
                        <form
                            onSubmit={submitBank}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Tambah Bank (Kliring / BI-FAST / SWIFT)
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-5">
                                <input
                                    type="text"
                                    required
                                    placeholder="Kode Bank (mis. 014)"
                                    value={bankForm.data.code}
                                    onChange={(e) => bankForm.setData('code', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Bank"
                                    value={bankForm.data.name}
                                    onChange={(e) => bankForm.setData('name', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs sm:col-span-2"
                                />
                                <input
                                    type="text"
                                    placeholder="BI-FAST / SWIFT"
                                    value={bankForm.data.bi_fast_code}
                                    onChange={(e) => {
                                        bankForm.setData('bi_fast_code', e.target.value);
                                        bankForm.setData('swift_code', e.target.value);
                                    }}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <button
                                    type="submit"
                                    disabled={bankForm.processing}
                                    className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan Bank
                                </button>
                            </div>
                            {bankForm.errors.code && (
                                <p className="mt-2 text-xs text-rose-600">{bankForm.errors.code}</p>
                            )}
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Kode</th>
                                        <th className="pb-2 font-medium">Nama Bank</th>
                                        <th className="pb-2 font-medium">BI-FAST</th>
                                        <th className="pb-2 font-medium">SWIFT</th>
                                        <th className="pb-2 font-medium">Status</th>
                                        {canManage && <th className="pb-2 text-right font-medium">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {banks.map((b) => (
                                        <tr key={b.id}>
                                            <td className="py-2.5 font-mono font-semibold text-slate-800">
                                                {b.code}
                                            </td>
                                            <td className="py-2.5 font-medium text-slate-900">
                                                {b.name}
                                            </td>
                                            <td className="py-2.5 font-mono text-slate-600">
                                                {b.bi_fast_code ?? '—'}
                                            </td>
                                            <td className="py-2.5 font-mono text-slate-600">
                                                {b.swift_code ?? '—'}
                                            </td>
                                            <td className="py-2.5">
                                                <span
                                                    className={`inline-flex rounded-md px-2 py-0.5 text-[11px] font-medium ${
                                                        b.is_active
                                                            ? 'bg-emerald-50 text-emerald-700'
                                                            : 'bg-slate-100 text-slate-500'
                                                    }`}
                                                >
                                                    {b.is_active ? 'Aktif' : 'Nonaktif'}
                                                </span>
                                            </td>
                                            {canManage && (
                                                <td className="py-2.5 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.patch(
                                                                `/master-data/banks/${b.id}/toggle`,
                                                                {},
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                        className="text-xs font-medium text-slate-600 hover:text-slate-900"
                                                    >
                                                        {b.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 4: DOCUMENT TYPES */}
            {tab === 'documents' && (
                <div className="space-y-5">
                    {canManage && (
                        <form
                            onSubmit={submitDocType}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Tambah Jenis Dokumen HR
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-6">
                                <input
                                    type="text"
                                    required
                                    placeholder="Kode (mis. SKCK)"
                                    value={docForm.data.code}
                                    onChange={(e) => docForm.setData('code', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Label ID"
                                    value={docForm.data.label_id}
                                    onChange={(e) => docForm.setData('label_id', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Label EN"
                                    value={docForm.data.label_en}
                                    onChange={(e) => docForm.setData('label_en', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="number"
                                    min={1}
                                    placeholder="Retensi (bulan)"
                                    value={docForm.data.retention_months}
                                    onChange={(e) =>
                                        docForm.setData('retention_months', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <div className="flex items-center gap-3 text-xs text-slate-700">
                                    <label className="flex items-center gap-1">
                                        <input
                                            type="checkbox"
                                            checked={docForm.data.is_mandatory}
                                            onChange={(e) =>
                                                docForm.setData('is_mandatory', e.target.checked)
                                            }
                                        />
                                        Wajib
                                    </label>
                                    <label className="flex items-center gap-1">
                                        <input
                                            type="checkbox"
                                            checked={docForm.data.has_expiry}
                                            onChange={(e) =>
                                                docForm.setData('has_expiry', e.target.checked)
                                            }
                                        />
                                        Expiry
                                    </label>
                                </div>
                                <button
                                    type="submit"
                                    disabled={docForm.processing}
                                    className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan
                                </button>
                            </div>
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Kode</th>
                                        <th className="pb-2 font-medium">Nama Dokumen</th>
                                        <th className="pb-2 font-medium">Wajib</th>
                                        <th className="pb-2 font-medium">Ada Masa Berlaku</th>
                                        <th className="pb-2 font-medium">Retensi</th>
                                        <th className="pb-2 font-medium">Status</th>
                                        {canManage && <th className="pb-2 text-right font-medium">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {documentTypes.map((d) => (
                                        <tr key={d.id}>
                                            <td className="py-2.5 font-mono font-semibold text-slate-800">
                                                {d.code}
                                            </td>
                                            <td className="py-2.5">
                                                <p className="font-medium text-slate-900">
                                                    {d.label_id}
                                                </p>
                                                <p className="text-[11px] text-slate-500">
                                                    {d.label_en}
                                                </p>
                                            </td>
                                            <td className="py-2.5">
                                                {d.is_mandatory ? 'Ya' : 'Opsional'}
                                            </td>
                                            <td className="py-2.5">
                                                {d.has_expiry ? 'Ya' : 'Tidak'}
                                            </td>
                                            <td className="py-2.5 text-slate-600">
                                                {d.retention_months
                                                    ? `${d.retention_months} bulan`
                                                    : '—'}
                                            </td>
                                            <td className="py-2.5">
                                                <span
                                                    className={`inline-flex rounded-md px-2 py-0.5 text-[11px] font-medium ${
                                                        d.is_active
                                                            ? 'bg-emerald-50 text-emerald-700'
                                                            : 'bg-slate-100 text-slate-500'
                                                    }`}
                                                >
                                                    {d.is_active ? 'Aktif' : 'Nonaktif'}
                                                </span>
                                            </td>
                                            {canManage && (
                                                <td className="py-2.5 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.patch(
                                                                `/master-data/document-types/${d.id}/toggle`,
                                                                {},
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                        className="text-xs font-medium text-slate-600 hover:text-slate-900"
                                                    >
                                                        {d.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 5: TERMINATION, ASSETS & REQUEST TYPES */}
            {tab === 'hr_types' && (
                <div className="space-y-6">
                    <div className="grid gap-6 lg:grid-cols-2">
                        {/* Termination Types */}
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h2 className="mb-3 flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                                <Building className="h-4 w-4" /> Jenis Terminasi (PP 35/2021)
                            </h2>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-xs">
                                    <thead>
                                        <tr className="border-b border-slate-200 text-slate-500">
                                            <th className="pb-2 font-medium">Kode</th>
                                            <th className="pb-2 font-medium">Label</th>
                                            <th className="pb-2 font-medium">Aturan Pesangon</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {terminationTypes.map((t) => (
                                            <tr key={t.id}>
                                                <td className="py-2.5 font-mono font-semibold">
                                                    {t.code}
                                                </td>
                                                <td className="py-2.5">
                                                    <p className="font-medium text-slate-900">
                                                        {t.label_id}
                                                    </p>
                                                    <p className="text-[11px] text-slate-500">
                                                        {t.is_voluntary
                                                            ? 'Sukarela'
                                                            : 'Non-sukarela'}
                                                    </p>
                                                </td>
                                                <td className="py-2.5 font-mono text-[11px] text-slate-600">
                                                    {t.severance_rule_code ?? '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {/* Request Types */}
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Tipe Pengajuan Terpadu (Composite FK Requests)
                            </h2>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-xs">
                                    <thead>
                                        <tr className="border-b border-slate-200 text-slate-500">
                                            <th className="pb-2 font-medium">Kode</th>
                                            <th className="pb-2 font-medium">Label ID</th>
                                            <th className="pb-2 font-medium">Approval</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {requestTypes.map((r) => (
                                            <tr key={r.id}>
                                                <td className="py-2 font-mono font-semibold text-slate-800">
                                                    {r.code}
                                                </td>
                                                <td className="py-2 text-slate-900">
                                                    {r.label_id}
                                                </td>
                                                <td className="py-2 text-slate-600">
                                                    {r.requires_approval ? 'Wajib' : 'Otomatis'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    {/* Asset Categories */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Kategori Aset Perusahaan
                        </h2>
                        {canManage && (
                            <form
                                onSubmit={submitAssetCategory}
                                className="mb-4 grid gap-3 sm:grid-cols-5"
                            >
                                <input
                                    type="text"
                                    required
                                    placeholder="Kode (mis. MONITOR)"
                                    value={assetForm.data.code}
                                    onChange={(e) => assetForm.setData('code', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Label ID"
                                    value={assetForm.data.label_id}
                                    onChange={(e) => assetForm.setData('label_id', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Label EN"
                                    value={assetForm.data.label_en}
                                    onChange={(e) => assetForm.setData('label_en', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <label className="flex items-center gap-1.5 text-xs text-slate-700">
                                    <input
                                        type="checkbox"
                                        checked={assetForm.data.requires_serial_number}
                                        onChange={(e) =>
                                            assetForm.setData(
                                                'requires_serial_number',
                                                e.target.checked
                                            )
                                        }
                                    />
                                    Wajib Serial Number
                                </label>
                                <button
                                    type="submit"
                                    disabled={assetForm.processing}
                                    className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Tambah Kategori
                                </button>
                            </form>
                        )}
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Kode</th>
                                        <th className="pb-2 font-medium">Label ID</th>
                                        <th className="pb-2 font-medium">Label EN</th>
                                        <th className="pb-2 font-medium">Serial Number</th>
                                        <th className="pb-2 font-medium">Status</th>
                                        {canManage && <th className="pb-2 text-right font-medium">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {assetCategories.map((a) => (
                                        <tr key={a.id}>
                                            <td className="py-2.5 font-mono font-semibold">
                                                {a.code}
                                            </td>
                                            <td className="py-2.5 font-medium text-slate-900">
                                                {a.label_id}
                                            </td>
                                            <td className="py-2.5 text-slate-600">{a.label_en}</td>
                                            <td className="py-2.5">
                                                {a.requires_serial_number ? 'Wajib' : 'Opsional'}
                                            </td>
                                            <td className="py-2.5">
                                                <span
                                                    className={`inline-flex rounded-md px-2 py-0.5 text-[11px] font-medium ${
                                                        a.is_active
                                                            ? 'bg-emerald-50 text-emerald-700'
                                                            : 'bg-slate-100 text-slate-500'
                                                    }`}
                                                >
                                                    {a.is_active ? 'Aktif' : 'Nonaktif'}
                                                </span>
                                            </td>
                                            {canManage && (
                                                <td className="py-2.5 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.patch(
                                                                `/master-data/asset-categories/${a.id}/toggle`,
                                                                {},
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                        className="text-xs font-medium text-slate-600 hover:text-slate-900"
                                                    >
                                                        {a.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
