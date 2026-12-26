import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { FieldError } from '@/components/ui/field-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import {
    buildAutoInitials,
    DAFTAR_AGAMA,
    DAFTAR_FAKULTAS_PER_KAMPUS,
    DAFTAR_JENJANG_PENDIDIKAN,
    DAFTAR_PENDIDIKAN_ORANG_TUA,
    DAFTAR_TEMPAT_TINGGAL,
    SARAN_PEKERJAAN_ORANG_TUA,
} from '@/constants/akademik';
import AuthLayout from '@/layouts/AuthLayout';
import type { AuthUser } from '@/types/sikera';
import { cn } from '@/utils';

interface BiodataProps {
    user: AuthUser;
}

export default function Biodata({ user }: BiodataProps) {
    const form = useForm({
        name: user.name ?? '',
        initials: user.initials ?? buildAutoInitials(user.name ?? ''),
        usia: user.usia ? String(user.usia) : '18',
        gender: (user.gender ?? 'P') as 'P' | 'L',
        agama: user.agama ?? 'Islam',
        menarche_age: user.menarche_age ? String(user.menarche_age) : '',
        nim: user.nim ?? '',
        fakultas: user.fakultas ?? '',
        prodi: user.prodi ?? '',
        pendidikan_terakhir: user.pendidikan_terakhir ?? 'SMA/SMK/MA/Sederajat',
        tempat_tinggal: user.tempat_tinggal ?? '',
        pendidikan_terakhir_orang_tua: user.pendidikan_terakhir_orang_tua ?? '',
        pekerjaan_orang_tua: user.pekerjaan_orang_tua ?? '',
    });

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/biodata');
    };

    return (
        <AuthLayout width="md">
            <Head title="Lengkapi Biodata Mahasiswa" />
            <Card>
                <CardHeader>
                    <p className="text-xs font-semibold text-teal-700 dark:text-teal-300">Langkah Penyelesaian Akun</p>
                    <CardTitle className="text-xl sm:text-2xl">Lengkapi Biodata Responden</CardTitle>
                    <CardDescription>
                        Isi data demografi dan program studi agar progres modul serta evaluasi Anda tercatat dengan benar.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form onSubmit={handleSubmit} className="flex flex-col gap-5">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-12">
                            <div className="flex flex-col gap-1.5 sm:col-span-8">
                                <Label htmlFor="bio-name">Nama Lengkap *</Label>
                                <Input
                                    id="bio-name"
                                    name="name"
                                    required
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    aria-invalid={Boolean(form.errors.name)}
                                />
                                <FieldError message={form.errors.name} />
                            </div>
                            <div className="flex flex-col gap-1.5 sm:col-span-4">
                                <Label htmlFor="bio-initials">Inisial</Label>
                                <Input
                                    id="bio-initials"
                                    name="initials"
                                    value={form.data.initials}
                                    onChange={(e) => form.setData('initials', e.target.value)}
                                />
                                <FieldError message={form.errors.initials} />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="bio-usia">Usia (Tahun) *</Label>
                                <Input
                                    id="bio-usia"
                                    name="usia"
                                    type="number"
                                    min={15}
                                    max={40}
                                    required
                                    value={form.data.usia}
                                    onChange={(e) => form.setData('usia', e.target.value)}
                                    aria-invalid={Boolean(form.errors.usia)}
                                />
                                <FieldError message={form.errors.usia} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="bio-gender">Jenis Kelamin *</Label>
                                <Select
                                    id="bio-gender"
                                    name="gender"
                                    required
                                    value={form.data.gender}
                                    onChange={(e) => form.setData('gender', e.target.value as 'P' | 'L')}
                                >
                                    <option value="P">Perempuan</option>
                                    <option value="L">Laki-laki</option>
                                </Select>
                                <FieldError message={form.errors.gender} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="bio-agama">Agama *</Label>
                                <Select
                                    id="bio-agama"
                                    name="agama"
                                    required
                                    value={form.data.agama}
                                    onChange={(e) => form.setData('agama', e.target.value)}
                                >
                                    {DAFTAR_AGAMA.map((agama) => (
                                        <option key={agama} value={agama}>
                                            {agama}
                                        </option>
                                    ))}
                                </Select>
                                <FieldError message={form.errors.agama} />
                            </div>
                        </div>

                        {form.data.gender === 'P' && (
                            <div className="flex flex-col gap-1.5 sm:max-w-xs">
                                <Label htmlFor="bio-menarche">Usia Haid Pertama (Opsional)</Label>
                                <Input
                                    id="bio-menarche"
                                    name="menarche_age"
                                    type="number"
                                    min={8}
                                    max={25}
                                    value={form.data.menarche_age}
                                    onChange={(e) => form.setData('menarche_age', e.target.value)}
                                />
                                <FieldError message={form.errors.menarche_age} />
                            </div>
                        )}

                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="bio-fakultas">Fakultas</Label>
                            <Select
                                id="bio-fakultas"
                                name="fakultas"
                                value={form.data.fakultas}
                                onChange={(e) => form.setData('fakultas', e.target.value)}
                            >
                                <option value="">Pilih fakultas sesuai kampus</option>
                                {DAFTAR_FAKULTAS_PER_KAMPUS.map((group) => (
                                    <optgroup key={group.kampus} label={group.kampus}>
                                        {group.options.map((opt) => (
                                            <option key={opt.value} value={opt.value}>
                                                {opt.label}
                                            </option>
                                        ))}
                                    </optgroup>
                                ))}
                            </Select>
                            <FieldError message={form.errors.fakultas} />
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="bio-prodi">Program Studi *</Label>
                                <Input
                                    id="bio-prodi"
                                    name="prodi"
                                    required
                                    value={form.data.prodi}
                                    onChange={(e) => form.setData('prodi', e.target.value)}
                                    aria-invalid={Boolean(form.errors.prodi)}
                                />
                                <FieldError message={form.errors.prodi} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="bio-nim">NIM Mahasiswa</Label>
                                <Input
                                    id="bio-nim"
                                    name="nim"
                                    value={form.data.nim}
                                    onChange={(e) => form.setData('nim', e.target.value)}
                                />
                                <FieldError message={form.errors.nim} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="bio-pendidikan">Pendidikan Terakhir *</Label>
                            <Select
                                id="bio-pendidikan"
                                name="pendidikan_terakhir"
                                required
                                value={form.data.pendidikan_terakhir}
                                onChange={(e) => form.setData('pendidikan_terakhir', e.target.value)}
                            >
                                {DAFTAR_JENJANG_PENDIDIKAN.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </Select>
                            <FieldError message={form.errors.pendidikan_terakhir} />
                        </div>

                        <fieldset className="flex flex-col gap-4 border-t border-slate-200 pt-5 dark:border-slate-700">
                            <legend className="pr-3 text-sm font-bold text-slate-900 dark:text-white">
                                Informasi Tempat Tinggal &amp; Orang Tua
                            </legend>

                            <div className="flex flex-col gap-1.5">
                                <span id="bio-tempat-tinggal-label" className="text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Tempat Tinggal Saat Ini *
                                </span>
                                <div
                                    role="radiogroup"
                                    aria-labelledby="bio-tempat-tinggal-label"
                                    className="grid grid-cols-1 gap-3 sm:grid-cols-2"
                                >
                                    {DAFTAR_TEMPAT_TINGGAL.map((item) => {
                                        const active = form.data.tempat_tinggal === item.value;
                                        return (
                                            <label
                                                key={item.value}
                                                className={cn(
                                                    'flex min-h-11 items-center gap-2.5 rounded-lg border px-3.5 py-2.5 text-sm font-medium transition-colors focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-teal-700 dark:focus-within:outline-teal-400',
                                                    active
                                                        ? 'border-teal-700 bg-teal-50 text-slate-900 dark:border-teal-400 dark:bg-teal-950/50 dark:text-white'
                                                        : 'border-control-border bg-white text-slate-800 hover:bg-slate-50 dark:border-night-control dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800',
                                                )}
                                            >
                                                <input
                                                    type="radio"
                                                    name="tempat_tinggal"
                                                    value={item.value}
                                                    required
                                                    checked={active}
                                                    aria-invalid={Boolean(form.errors.tempat_tinggal)}
                                                    onChange={() => form.setData('tempat_tinggal', item.value)}
                                                    className="size-4 shrink-0 border-control-border text-teal-700"
                                                />
                                                <span>{item.label}</span>
                                            </label>
                                        );
                                    })}
                                </div>
                                <FieldError message={form.errors.tempat_tinggal} />
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="bio-pendidikan-ortu">Pendidikan Terakhir Orang Tua *</Label>
                                    <Select
                                        id="bio-pendidikan-ortu"
                                        name="pendidikan_terakhir_orang_tua"
                                        required
                                        value={form.data.pendidikan_terakhir_orang_tua}
                                        aria-invalid={Boolean(form.errors.pendidikan_terakhir_orang_tua)}
                                        aria-describedby={form.errors.pendidikan_terakhir_orang_tua ? 'bio-pendidikan-ortu-error' : undefined}
                                        onChange={(e) => form.setData('pendidikan_terakhir_orang_tua', e.target.value)}
                                    >
                                        <option value="">Pilih pendidikan terakhir orang tua</option>
                                        {DAFTAR_PENDIDIKAN_ORANG_TUA.map((item) => (
                                            <option key={item} value={item}>
                                                {item}
                                            </option>
                                        ))}
                                    </Select>
                                    <FieldError id="bio-pendidikan-ortu-error" message={form.errors.pendidikan_terakhir_orang_tua} />
                                </div>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="bio-pekerjaan-ortu">Pekerjaan Orang Tua *</Label>
                                    <Input
                                        id="bio-pekerjaan-ortu"
                                        name="pekerjaan_orang_tua"
                                        list="bio-daftar-pekerjaan-ortu"
                                        required
                                        maxLength={150}
                                        value={form.data.pekerjaan_orang_tua}
                                        placeholder="Contoh: Wiraswasta / PNS / Petani"
                                        aria-invalid={Boolean(form.errors.pekerjaan_orang_tua)}
                                        aria-describedby={form.errors.pekerjaan_orang_tua ? 'bio-pekerjaan-ortu-error' : undefined}
                                        onChange={(e) => form.setData('pekerjaan_orang_tua', e.target.value)}
                                    />
                                    <datalist id="bio-daftar-pekerjaan-ortu">
                                        {SARAN_PEKERJAAN_ORANG_TUA.map((job) => (
                                            <option key={job} value={job} />
                                        ))}
                                    </datalist>
                                    <FieldError id="bio-pekerjaan-ortu-error" message={form.errors.pekerjaan_orang_tua} />
                                </div>
                            </div>
                        </fieldset>

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4 dark:border-slate-700">
                            <Button type="button" variant="outline" onClick={() => router.post('/logout')}>
                                Keluar Akun
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Menyimpan...' : 'Simpan Biodata & Lanjutkan'}
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
