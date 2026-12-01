import { Head, useForm, usePage } from '@inertiajs/react';
import { Eye, EyeOff, Lock, Mail, ShieldCheck } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import type { SharedPageProps } from '@/types';

export default function Login() {
    const { flash, appName } = usePage<SharedPageProps>().props;
    const [showPassword, setShowPassword] = useState(false);

    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
    });

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        post('/login', {
            onFinish: () => setData('password', ''),
        });
    };

    return (
        <>
            <Head title="Masuk" />
            <div className="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-12">
                <div className="w-full max-w-md">
                    <div className="mb-6 flex flex-col items-center text-center">
                        <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-900 text-white shadow-sm">
                            <ShieldCheck className="h-6 w-6" />
                        </div>
                        <h1 className="mt-4 text-2xl font-bold tracking-tight text-slate-900">
                            {appName}
                        </h1>
                        <p className="mt-1 text-sm text-slate-500">
                            Masuk menggunakan akun resmi perusahaan Anda
                        </p>
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-white p-7 shadow-sm">
                        {flash.error && (
                            <div className="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                                {flash.error}
                            </div>
                        )}

                        <form onSubmit={handleSubmit} className="space-y-5">
                            <div>
                                <label
                                    htmlFor="email"
                                    className="block text-sm font-medium text-slate-700"
                                >
                                    Email Perusahaan
                                </label>
                                <div className="relative mt-1.5">
                                    <Mail className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        id="email"
                                        type="email"
                                        autoComplete="username"
                                        required
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        placeholder="nama@perusahaan.co.id"
                                        className="block w-full rounded-xl border border-slate-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-900 focus:ring-2 focus:ring-slate-900/10 focus:outline-none"
                                    />
                                </div>
                                {errors.email && (
                                    <p className="mt-1.5 text-xs font-medium text-rose-600">
                                        {errors.email}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label
                                    htmlFor="password"
                                    className="block text-sm font-medium text-slate-700"
                                >
                                    Kata Sandi
                                </label>
                                <div className="relative mt-1.5">
                                    <Lock className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        id="password"
                                        type={showPassword ? 'text' : 'password'}
                                        autoComplete="current-password"
                                        required
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        placeholder="••••••••••••"
                                        className="block w-full rounded-xl border border-slate-300 bg-white py-2.5 pr-10 pl-10 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-900 focus:ring-2 focus:ring-slate-900/10 focus:outline-none"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword((prev) => !prev)}
                                        className="absolute top-1/2 right-3 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        aria-label="Toggle password visibility"
                                    >
                                        {showPassword ? (
                                            <EyeOff className="h-4 w-4" />
                                        ) : (
                                            <Eye className="h-4 w-4" />
                                        )}
                                    </button>
                                </div>
                                {errors.password && (
                                    <p className="mt-1.5 text-xs font-medium text-rose-600">
                                        {errors.password}
                                    </p>
                                )}
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="flex w-full items-center justify-center rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                {processing ? 'Memverifikasi...' : 'Masuk ke HRIS'}
                            </button>
                        </form>
                    </div>

                    <p className="mt-5 text-center text-xs text-slate-500">
                        Dilindungi Session Cookie HttpOnly, Argon2id, Rate Limiting & Audit Log.
                    </p>
                </div>
            </div>
        </>
    );
}
