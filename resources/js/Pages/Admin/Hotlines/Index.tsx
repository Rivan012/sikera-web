import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { ExternalLinkIcon, PencilIcon, PhoneIcon, PlusIcon, SearchIcon, TrashBinIcon } from '@/icons';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/utils';

interface AdminHotlineItem {
    id: number;
    name: string;
    category: string;
    phone_number: string;
    whatsapp_number: string | null;
    address: string | null;
    operating_hours: string | null;
    description: string | null;
    is_verified_phone: boolean;
    tel_href: string | null;
    is_verified_whatsapp: boolean;
    whatsapp_href: string | null;
}

interface AdminHotlinesIndexProps {
    hotlines: AdminHotlineItem[];
    categories: string[];
    categoryFilter: string;
    searchQuery: string;
    totalHotlines: number;
    verifiedPhoneCount: number;
    verifiedWhatsappCount: number;
}

const DEFAULT_CATEGORIES = [
    'PPKS Kampus',
    'Konseling Psikologi',
    'Faskes & Rumah Sakit',
    'Perlindungan Perempuan & Anak',
];

export default function Index({
    hotlines,
    categories,
    categoryFilter,
    searchQuery,
    totalHotlines,
    verifiedPhoneCount,
    verifiedWhatsappCount,
}: AdminHotlinesIndexProps) {
    const [search, setSearch] = useState(searchQuery || '');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingHotline, setEditingHotline] = useState<AdminHotlineItem | null>(null);
    const [deletingHotline, setDeletingHotline] = useState<AdminHotlineItem | null>(null);
    const [deleting, setDeleting] = useState(false);

    const form = useForm({
        name: '',
        category: 'PPKS Kampus',
        phone_number: '',
        whatsapp_number: '',
        address: '',
        operating_hours: 'Senin - Jumat (08.00 - 16.00 WIB)',
        description: '',
    });

    const hasActiveFilter = (categoryFilter && categoryFilter !== 'all') || Boolean(searchQuery);
    const suggestedCategories = Array.from(new Set([...DEFAULT_CATEGORIES, ...categories]));

    const applyFilter = (nextCategory: string, nextSearch = search) => {
        router.get(
            '/admin/hotlines',
            {
                ...(nextCategory !== 'all' ? { category: nextCategory } : {}),
                ...(nextSearch.trim() ? { q: nextSearch.trim() } : {}),
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const resetFilters = () => {
        setSearch('');
        router.get('/admin/hotlines', {}, { preserveState: true, preserveScroll: true });
    };

    const openCreate = () => {
        setEditingHotline(null);
        form.clearErrors();
        form.setData({
            name: '',
            category: 'PPKS Kampus',
            phone_number: '',
            whatsapp_number: '',
            address: '',
            operating_hours: '24 Jam',
            description: '',
        });
        setDialogOpen(true);
    };

    const openEdit = (item: AdminHotlineItem) => {
        setEditingHotline(item);
        form.clearErrors();
        form.setData({
            name: item.name,
            category: item.category,
            phone_number: item.phone_number,
            whatsapp_number: item.whatsapp_number ?? '',
            address: item.address ?? '',
            operating_hours: item.operating_hours ?? '24 Jam',
            description: item.description ?? '',
        });
        setDialogOpen(true);
    };

    const submitHotline = (event: FormEvent) => {
        event.preventDefault();
        if (editingHotline) {
            form.put(`/admin/hotlines/${editingHotline.id}`, {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });
        } else {
            form.post('/admin/hotlines', {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });
        }
    };

    const confirmDelete = () => {
        if (!deletingHotline) {
            return;
        }
        setDeleting(true);
        router.delete(`/admin/hotlines/${deletingHotline.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeletingHotline(null);
            },
        });
    };

    return (
        <AppLayout
            title="Kelola Direktori Layanan"
            actions={
                <>
                    <a
                        href="/#rujukan"
                        target="_blank"
                        rel="noopener noreferrer"
                        className={buttonVariants({ variant: 'outline', size: 'sm' })}
                    >
                        <ExternalLinkIcon />
                        Lihat di Landing Page
                    </a>
                    <Button size="sm" onClick={openCreate}>
                        <PlusIcon />
                        Tambah Layanan
                    </Button>
                </>
            }
        >
            <Head title="Direktori Layanan" />

            <div className="flex flex-col gap-5">
                <Card size="sm" className="border-teal-200 bg-teal-50/60 dark:border-teal-800 dark:bg-teal-950/40">
                    <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <p className="text-sm leading-relaxed text-slate-800 dark:text-slate-100">
                            Setiap layanan pada daftar ini ditampilkan langsung pada bagian{' '}
                            <strong className="font-semibold">Direktori Layanan &amp; Rujukan</strong> di halaman landing page publik.
                            Nomor telepon dan WhatsApp yang terverifikasi otomatis menjadi tombol kontak aktif.
                        </p>
                        <dl className="flex shrink-0 items-center gap-4 text-xs font-semibold text-slate-700 dark:text-slate-200">
                            <div>
                                <dt className="text-slate-600 dark:text-slate-300">Total Layanan</dt>
                                <dd className="mt-0.5 text-lg font-bold text-slate-900 dark:text-white">{totalHotlines}</dd>
                            </div>
                            <div className="border-l border-teal-200 pl-4 dark:border-teal-800">
                                <dt className="text-slate-600 dark:text-slate-300">Telepon Aktif</dt>
                                <dd className="mt-0.5 text-lg font-bold text-teal-800 dark:text-teal-300">{verifiedPhoneCount}</dd>
                            </div>
                            <div className="border-l border-teal-200 pl-4 dark:border-teal-800">
                                <dt className="text-slate-600 dark:text-slate-300">WhatsApp Aktif</dt>
                                <dd className="mt-0.5 text-lg font-bold text-teal-800 dark:text-teal-300">{verifiedWhatsappCount}</dd>
                            </div>
                        </dl>
                    </div>
                </Card>

                <Card size="sm" className="flex-col justify-between gap-3 lg:flex-row lg:items-center">
                    <div className="flex gap-1.5 overflow-x-auto pb-1 lg:pb-0" role="tablist" aria-label="Filter kategori layanan">
                        <button
                            type="button"
                            role="tab"
                            aria-selected={(categoryFilter || 'all') === 'all'}
                            onClick={() => applyFilter('all')}
                            className={cn(
                                'inline-flex min-h-11 shrink-0 items-center rounded-lg border px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 dark:focus-visible:outline-teal-400',
                                (categoryFilter || 'all') === 'all'
                                    ? 'border-teal-700 bg-teal-700 text-white dark:border-teal-400 dark:bg-teal-400 dark:text-slate-950'
                                    : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700',
                            )}
                        >
                            Semua ({totalHotlines})
                        </button>
                        {categories.map((category) => {
                            const active = categoryFilter === category;
                            return (
                                <button
                                    key={category}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    onClick={() => applyFilter(category)}
                                    className={cn(
                                        'inline-flex min-h-11 shrink-0 items-center rounded-lg border px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 dark:focus-visible:outline-teal-400',
                                        active
                                            ? 'border-teal-700 bg-teal-700 text-white dark:border-teal-400 dark:bg-teal-400 dark:text-slate-950'
                                            : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700',
                                    )}
                                >
                                    {category}
                                </button>
                            );
                        })}
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter(categoryFilter || 'all', search);
                        }}
                        className="flex w-full items-center gap-2 lg:w-80"
                    >
                        <Label htmlFor="hotline-search" className="sr-only">
                            Cari layanan rujukan
                        </Label>
                        <Input
                            id="hotline-search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama layanan, alamat, atau nomor..."
                        />
                        <Button type="submit" variant="outline" size="icon" aria-label="Cari direktori layanan">
                            <SearchIcon />
                        </Button>
                    </form>
                </Card>

                {hotlines.length === 0 ? (
                    <EmptyState
                        icon={<PhoneIcon className="size-8" />}
                        title={hasActiveFilter ? 'Tidak ada layanan yang cocok dengan filter' : 'Direktori layanan masih kosong'}
                        description={
                            hasActiveFilter
                                ? 'Ubah kategori atau kata kunci pencarian untuk melihat layanan rujukan yang tersedia.'
                                : 'Tambahkan kontak layanan PPKS, konseling kampus, atau fasilitas kesehatan agar tampil di landing page.'
                        }
                        action={
                            hasActiveFilter ? (
                                <Button variant="outline" size="sm" onClick={resetFilters}>
                                    Reset Filter
                                </Button>
                            ) : (
                                <Button size="sm" onClick={openCreate}>
                                    <PlusIcon />
                                    Tambah Layanan Pertama
                                </Button>
                            )
                        }
                    />
                ) : (
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        {hotlines.map((item) => (
                            <Card key={item.id} className="justify-between">
                                <CardContent className="flex flex-col gap-3">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <Badge color="primary" size="sm">
                                                {item.category}
                                            </Badge>
                                            <h2 className="mt-2 text-base font-bold text-slate-900 dark:text-white">{item.name}</h2>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => openEdit(item)}
                                                aria-label={`Edit layanan ${item.name}`}
                                            >
                                                <PencilIcon />
                                                Edit
                                            </Button>
                                            <Button
                                                variant="destructive"
                                                size="sm"
                                                onClick={() => setDeletingHotline(item)}
                                                aria-label={`Hapus layanan ${item.name}`}
                                            >
                                                <TrashBinIcon />
                                                Hapus
                                            </Button>
                                        </div>
                                    </div>

                                    {item.description && (
                                        <p className="text-sm leading-relaxed text-slate-700 dark:text-slate-200">{item.description}</p>
                                    )}

                                    <dl className="grid grid-cols-1 gap-2 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs sm:grid-cols-2 dark:border-slate-700 dark:bg-slate-900/60">
                                        <div>
                                            <dt className="font-semibold text-slate-600 dark:text-slate-300">Telepon</dt>
                                            <dd className="mt-0.5 flex flex-wrap items-center gap-1.5 font-medium text-slate-900 dark:text-white">
                                                <span>{item.phone_number}</span>
                                                <Badge color={item.is_verified_phone ? 'success' : 'warning'} size="sm">
                                                    {item.is_verified_phone ? 'Aktif' : 'Perlu Nomor Resmi'}
                                                </Badge>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="font-semibold text-slate-600 dark:text-slate-300">WhatsApp</dt>
                                            <dd className="mt-0.5 flex flex-wrap items-center gap-1.5 font-medium text-slate-900 dark:text-white">
                                                <span>{item.whatsapp_number || 'Tidak diisi'}</span>
                                                {item.whatsapp_number && (
                                                    <Badge color={item.is_verified_whatsapp ? 'success' : 'warning'} size="sm">
                                                        {item.is_verified_whatsapp ? 'Aktif' : 'Perlu Nomor Resmi'}
                                                    </Badge>
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="font-semibold text-slate-600 dark:text-slate-300">Jam Layanan</dt>
                                            <dd className="mt-0.5 text-slate-800 dark:text-slate-200">{item.operating_hours || '24 Jam'}</dd>
                                        </div>
                                        <div>
                                            <dt className="font-semibold text-slate-600 dark:text-slate-300">Alamat / Lokasi</dt>
                                            <dd className="mt-0.5 text-slate-800 dark:text-slate-200">{item.address || '-'}</dd>
                                        </div>
                                    </dl>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{editingHotline ? 'Perbarui Layanan Rujukan' : 'Tambah Layanan Rujukan Baru'}</DialogTitle>
                        <DialogDescription>
                            Data layanan yang disimpan langsung tampil di bagian Direktori Layanan pada halaman utama SIKERA.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitHotline} className="flex flex-col gap-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-1.5 sm:col-span-2">
                                <Label htmlFor="hl-name">Nama Layanan *</Label>
                                <Input
                                    id="hl-name"
                                    required
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    placeholder="Masukkan nama unit layanan atau fasilitas kesehatan"
                                />
                                <FieldError message={form.errors.name} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="hl-category">Kategori Layanan *</Label>
                                <Input
                                    id="hl-category"
                                    list="hotline-category-options"
                                    required
                                    value={form.data.category}
                                    onChange={(e) => form.setData('category', e.target.value)}
                                    placeholder="Pilih atau ketik kategori"
                                />
                                <datalist id="hotline-category-options">
                                    {suggestedCategories.map((cat) => (
                                        <option key={cat} value={cat} />
                                    ))}
                                </datalist>
                                <FieldError message={form.errors.category} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="hl-hours">Jam Layanan</Label>
                                <Input
                                    id="hl-hours"
                                    value={form.data.operating_hours}
                                    onChange={(e) => form.setData('operating_hours', e.target.value)}
                                    placeholder="Contoh: 24 Jam atau Senin - Jumat (08.00 - 16.00 WIB)"
                                />
                                <FieldError message={form.errors.operating_hours} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="hl-phone">Nomor Telepon *</Label>
                                <Input
                                    id="hl-phone"
                                    required
                                    value={form.data.phone_number}
                                    onChange={(e) => form.setData('phone_number', e.target.value)}
                                    placeholder="Contoh: 0736-52004"
                                />
                                <FieldError message={form.errors.phone_number} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="hl-wa">Nomor WhatsApp (Opsional)</Label>
                                <Input
                                    id="hl-wa"
                                    value={form.data.whatsapp_number}
                                    onChange={(e) => form.setData('whatsapp_number', e.target.value)}
                                    placeholder="Contoh: 628117365200"
                                />
                                <FieldError message={form.errors.whatsapp_number} />
                            </div>

                            <div className="flex flex-col gap-1.5 sm:col-span-2">
                                <Label htmlFor="hl-address">Alamat / Lokasi</Label>
                                <Input
                                    id="hl-address"
                                    value={form.data.address}
                                    onChange={(e) => form.setData('address', e.target.value)}
                                    placeholder="Masukkan alamat gedung, jalan, dan kota"
                                />
                                <FieldError message={form.errors.address} />
                            </div>

                            <div className="flex flex-col gap-1.5 sm:col-span-2">
                                <Label htmlFor="hl-desc">Deskripsi Layanan</Label>
                                <Textarea
                                    id="hl-desc"
                                    rows={3}
                                    value={form.data.description}
                                    onChange={(e) => form.setData('description', e.target.value)}
                                    placeholder="Jelaskan cakupan pendampingan atau prosedur menghubungi layanan"
                                />
                                <FieldError message={form.errors.description} />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Menyimpan...'
                                    : editingHotline
                                      ? 'Simpan Perubahan'
                                      : 'Tambahkan Layanan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={deletingHotline !== null} onOpenChange={(open) => !open && setDeletingHotline(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus Layanan dari Direktori</DialogTitle>
                        <DialogDescription>
                            Layanan{' '}
                            <strong className="font-semibold text-slate-900 dark:text-white">
                                {deletingHotline?.name}
                            </strong>{' '}
                            akan dihapus permanen dan tidak lagi tampil pada halaman landing page.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setDeletingHotline(null)} disabled={deleting}>
                            Batal
                        </Button>
                        <Button type="button" variant="destructive" onClick={confirmDelete} disabled={deleting}>
                            {deleting ? 'Menghapus...' : 'Hapus Layanan'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
