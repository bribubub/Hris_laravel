import { Head, Link, router, useForm } from '@inertiajs/react';
import { KeyRound, LogOut, ShieldAlert } from 'lucide-react';
import type { FormEvent } from 'react';

interface ChangePasswordProps {
    isForced: boolean;
}

export default function ChangePassword({ isForced }: ChangePasswordProps) {
    const { data, setData, put, processing, errors } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        put('/password/change', {
            onFinish: () => {
                setData('current_password', '');
                setData('password', '');
                setData('password_confirmation', '');
            },
        });
    };

    return (
        <>
            <Head title="Ubah Kata Sandi" />
            <div className="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-12">
                <div className="w-full max-w-md">
                    <div className="rounded-2xl border border-slate-200 bg-white p-7 shadow-sm">
                        <div className="mb-5 flex items-center gap-3">
                            <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-900 text-white">
                                <KeyRound className="h-5 w-5" />
                            </div>
                            <div>
                                <h1 className="text-lg font-semibold text-slate-900">
                                    Ubah Kata Sandi
                                </h1>
                                <p className="text-xs text-slate-500">
                                    Gunakan kata sandi kuat minimal 10 karakter
                                </p>
                            </div>
                        </div>

                        {isForced && (
                            <div className="mb-5 flex gap-2.5 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900">
                                <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                                <p>
                                    Demi keamanan, Anda wajib mengganti kata sandi awal sebelum
                                    mengakses modul HRIS.
                                </p>
                            </div>
                        )}

                        <form onSubmit={handleSubmit} className="space-y-4">
                            <div>
                                <label
                                    htmlFor="current_password"
                                    className="block text-sm font-medium text-slate-700"
                                >
                                    Kata Sandi Saat Ini
                                </label>
                                <input
                                    id="current_password"
                                    type="password"
                                    required
                                    autoComplete="current-password"
                                    value={data.current_password}
                                    onChange={(e) => setData('current_password', e.target.value)}
                                    className="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:ring-2 focus:ring-slate-900/10 focus:outline-none"
                                />
                                {errors.current_password && (
                                    <p className="mt-1 text-xs text-rose-600">
                                        {errors.current_password}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label
                                    htmlFor="password"
                                    className="block text-sm font-medium text-slate-700"
                                >
                                    Kata Sandi Baru
                                </label>
                                <input
                                    id="password"
                                    type="password"
                                    required
                                    autoComplete="new-password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    className="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:ring-2 focus:ring-slate-900/10 focus:outline-none"
                                />
                                <p className="mt-1 text-[11px] text-slate-500">
                                    Minimal 10 karakter, mengandung huruf besar, huruf kecil, angka,
                                    dan simbol.
                                </p>
                                {errors.password && (
                                    <p className="mt-1 text-xs text-rose-600">{errors.password}</p>
                                )}
                            </div>

                            <div>
                                <label
                                    htmlFor="password_confirmation"
                                    className="block text-sm font-medium text-slate-700"
                                >
                                    Konfirmasi Kata Sandi Baru
                                </label>
                                <input
                                    id="password_confirmation"
                                    type="password"
                                    required
                                    autoComplete="new-password"
                                    value={data.password_confirmation}
                                    onChange={(e) =>
                                        setData('password_confirmation', e.target.value)
                                    }
                                    className="mt-1 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-slate-900 focus:ring-2 focus:ring-slate-900/10 focus:outline-none"
                                />
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:opacity-60"
                            >
                                {processing ? 'Menyimpan...' : 'Simpan Kata Sandi Baru'}
                            </button>
                        </form>

                        <div className="mt-5 flex items-center justify-between border-t border-slate-100 pt-4 text-xs">
                            {!isForced ? (
                                <Link
                                    href="/dashboard"
                                    className="font-medium text-slate-600 hover:text-slate-900"
                                >
                                    ← Kembali ke Dashboard
                                </Link>
                            ) : (
                                <span className="text-slate-400">Wajib diisi untuk melanjutkan</span>
                            )}
                            <button
                                type="button"
                                onClick={() => router.post('/logout')}
                                className="inline-flex items-center gap-1 font-medium text-rose-600 hover:text-rose-700"
                            >
                                <LogOut className="h-3.5 w-3.5" />
                                Keluar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
