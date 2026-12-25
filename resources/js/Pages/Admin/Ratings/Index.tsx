import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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
import { Pagination } from '@/components/ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    TableWrapper,
} from '@/components/ui/table';
import { PencilIcon, SearchIcon, StarIcon, TrashBinIcon } from '@/icons';
import AppLayout from '@/layouts/AppLayout';
import type { PaginatedData } from '@/types/sikera';
import { cn } from '@/utils';

interface RatingRow {
    id: number;
    rating: number;
    created_at: string | null;
    updated_at: string | null;
    user: {
        id: number;
        name: string;
        initials: string | null;
        email: string;
        nim: string | null;
        prodi: string | null;
        fakultas: string | null;
        role: string;
    } | null;
}

interface RatingDistributionItem {
    rating: number;
    count: number;
    percentage: number;
}

interface AdminRatingsIndexProps {
    ratings: PaginatedData<RatingRow>;
    ratingFilter: string;
    searchQuery: string;
    totalRatings: number;
    averageRating: number | null;
    distribution: RatingDistributionItem[];
}

const SCORE_LABELS: Record<number, string> = {
    5: 'Sangat Puas',
    4: 'Puas',
    3: 'Cukup',
    2: 'Kurang',
    1: 'Sangat Kurang',
};

function scoreBadgeColor(score: number): 'success' | 'primary' | 'warning' | 'error' {
    if (score >= 4) {
        return 'success';
    }
    if (score === 3) {
        return 'warning';
    }

    return 'error';
}

export default function Index({
    ratings,
    ratingFilter,
    searchQuery,
    totalRatings,
    averageRating,
    distribution,
}: AdminRatingsIndexProps) {
    const [search, setSearch] = useState(searchQuery || '');
    const [editingRating, setEditingRating] = useState<RatingRow | null>(null);
    const [deletingRating, setDeletingRating] = useState<RatingRow | null>(null);
    const [deleting, setDeleting] = useState(false);

    const editForm = useForm({
        rating: 5,
    });

    const hasActiveFilter = (ratingFilter && ratingFilter !== 'all') || Boolean(searchQuery);

    const applyFilter = (nextRating: string, nextSearch = search) => {
        router.get(
            '/admin/ratings',
            {
                ...(nextRating !== 'all' ? { rating: nextRating } : {}),
                ...(nextSearch.trim() ? { q: nextSearch.trim() } : {}),
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const resetFilters = () => {
        setSearch('');
        router.get('/admin/ratings', {}, { preserveState: true, preserveScroll: true });
    };

    const openEdit = (row: RatingRow) => {
        setEditingRating(row);
        editForm.clearErrors();
        editForm.setData('rating', row.rating);
    };

    const submitEdit = (event: FormEvent) => {
        event.preventDefault();
        if (!editingRating) {
            return;
        }
        editForm.put(`/admin/ratings/${editingRating.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingRating(null),
        });
    };

    const confirmDelete = () => {
        if (!deletingRating) {
            return;
        }
        setDeleting(true);
        router.delete(`/admin/ratings/${deletingRating.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeletingRating(null);
            },
        });
    };

    return (
        <AppLayout title="Kelola Rating Aplikasi">
            <Head title="Kelola Rating" />

            <div className="flex flex-col gap-6">
                <section aria-label="Ringkasan penilaian aplikasi" className="grid grid-cols-1 gap-5 lg:grid-cols-12">
                    <Card className="lg:col-span-4">
                        <CardHeader>
                            <CardTitle>Rata-rata Penilaian Nyata</CardTitle>
                            <CardDescription>
                                Dihitung dari seluruh penilaian aktif yang dikirim pengguna terdaftar.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            {averageRating !== null ? (
                                <div className="flex items-baseline gap-2">
                                    <span className="font-editorial text-4xl font-bold tracking-tight text-slate-900 dark:text-white">
                                        {averageRating.toFixed(2)}
                                    </span>
                                    <span className="text-sm font-semibold text-slate-600 dark:text-slate-300">dari 5,00</span>
                                </div>
                            ) : (
                                <p className="text-lg font-semibold text-slate-700 dark:text-slate-200">Belum ada penilaian</p>
                            )}

                            <div className="flex items-center gap-1" aria-label={averageRating !== null ? `Skor rata-rata ${averageRating} dari 5` : 'Belum ada skor'}>
                                {[1, 2, 3, 4, 5].map((star) => {
                                    const isFilled = averageRating !== null && star <= Math.round(averageRating);
                                    return (
                                        <StarIcon
                                            key={star}
                                            filled={isFilled}
                                            className={cn(
                                                'size-5',
                                                isFilled ? 'text-amber-600 dark:text-amber-300' : 'text-slate-300 dark:text-slate-600',
                                            )}
                                        />
                                    );
                                })}
                            </div>

                            <p className="border-t border-slate-200 pt-3 text-xs font-medium text-slate-600 dark:border-slate-700 dark:text-slate-300">
                                Total penilai tercatat: <strong className="font-bold text-slate-900 dark:text-white">{totalRatings}</strong> pengguna (maksimal 1 rating per akun).
                            </p>
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-8">
                        <CardHeader>
                            <CardTitle>Sebaran Skor per Tingkat (1 sampai 5)</CardTitle>
                            <CardDescription>
                                Pilih baris skor untuk menyaring daftar responden berdasarkan tingkat penilaiannya.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="flex flex-col gap-2">
                                {distribution.map((item) => {
                                    const active = ratingFilter === String(item.rating);
                                    return (
                                        <button
                                            key={item.rating}
                                            type="button"
                                            onClick={() => applyFilter(active ? 'all' : String(item.rating))}
                                            aria-pressed={active}
                                            className={cn(
                                                'flex min-h-11 w-full items-center gap-3 rounded-lg border px-3 py-2 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 dark:focus-visible:outline-teal-400',
                                                active
                                                    ? 'border-teal-700 bg-teal-50 dark:border-teal-400 dark:bg-teal-950/60'
                                                    : 'border-slate-200 bg-white hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800/60 dark:hover:bg-slate-800',
                                            )}
                                        >
                                            <span className="inline-flex w-24 shrink-0 items-center gap-1.5 text-xs font-semibold text-slate-800 dark:text-slate-100">
                                                <StarIcon filled className="size-4 text-amber-600 dark:text-amber-300" />
                                                Skor {item.rating}
                                            </span>
                                            <span className="h-2.5 flex-1 overflow-hidden rounded-sm bg-slate-200 dark:bg-slate-700" aria-hidden="true">
                                                <span
                                                    className="block h-full rounded-sm bg-teal-700 dark:bg-teal-400"
                                                    style={{ width: `${item.percentage}%` }}
                                                />
                                            </span>
                                            <span className="w-24 shrink-0 text-right text-xs font-semibold text-slate-700 tabular-nums dark:text-slate-200">
                                                {item.count} ({item.percentage}%)
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>
                </section>

                <Card size="sm" className="flex-col justify-between gap-3 lg:flex-row lg:items-center">
                    <div className="flex gap-1.5 overflow-x-auto pb-1 lg:pb-0" role="tablist" aria-label="Filter nilai rating">
                        {[
                            { key: 'all', label: `Semua (${totalRatings})` },
                            { key: '5', label: 'Skor 5' },
                            { key: '4', label: 'Skor 4' },
                            { key: '3', label: 'Skor 3' },
                            { key: '2', label: 'Skor 2' },
                            { key: '1', label: 'Skor 1' },
                        ].map((tab) => {
                            const active = (ratingFilter || 'all') === tab.key;
                            return (
                                <button
                                    key={tab.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    onClick={() => applyFilter(tab.key)}
                                    className={cn(
                                        'inline-flex min-h-11 shrink-0 items-center rounded-lg border px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 dark:focus-visible:outline-teal-400',
                                        active
                                            ? 'border-teal-700 bg-teal-700 text-white dark:border-teal-400 dark:bg-teal-400 dark:text-slate-950'
                                            : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700',
                                    )}
                                >
                                    {tab.label}
                                </button>
                            );
                        })}
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter(ratingFilter || 'all', search);
                        }}
                        className="flex w-full items-center gap-2 lg:w-80"
                    >
                        <Label htmlFor="rating-search" className="sr-only">
                            Cari pengguna penilai
                        </Label>
                        <Input
                            id="rating-search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama, NIM, email, atau prodi..."
                        />
                        <Button type="submit" variant="outline" size="icon" aria-label="Cari rating pengguna">
                            <SearchIcon />
                        </Button>
                    </form>
                </Card>

                {ratings.data.length === 0 ? (
                    <EmptyState
                        icon={<StarIcon className="size-8" />}
                        title={hasActiveFilter ? 'Tidak ada rating yang cocok dengan filter' : 'Belum ada rating aplikasi'}
                        description={
                            hasActiveFilter
                                ? 'Coba ubah skor filter atau kata kunci pencarian untuk melihat data penilaian lainnya.'
                                : 'Penilaian pengguna dari aplikasi mobile akan tampil otomatis di sini segera setelah dikirim.'
                        }
                        action={
                            hasActiveFilter ? (
                                <Button variant="outline" size="sm" onClick={resetFilters}>
                                    Reset Filter
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <div className="flex flex-col gap-4">
                        <TableWrapper>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Pengguna</TableHead>
                                        <TableHead>Program Studi &amp; Fakultas</TableHead>
                                        <TableHead>Skor Penilaian</TableHead>
                                        <TableHead>Terakhir Diperbarui</TableHead>
                                        <TableHead>Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {ratings.data.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell>
                                                <div className="font-semibold text-slate-900 dark:text-white">
                                                    {row.user?.name || 'Pengguna Terdaftar'}
                                                </div>
                                                <div className="text-xs text-slate-600 dark:text-slate-300">
                                                    {row.user?.email || '-'}
                                                    {row.user?.nim ? ` · ${row.user.nim}` : ''}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <div className="text-sm text-slate-800 dark:text-slate-100">
                                                    {row.user?.prodi || '-'}
                                                </div>
                                                <div className="text-xs text-slate-600 dark:text-slate-300">
                                                    {row.user?.fakultas || '-'}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Badge color={scoreBadgeColor(row.rating)} size="sm">
                                                        {row.rating} / 5 · {SCORE_LABELS[row.rating] ?? ''}
                                                    </Badge>
                                                </div>
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap text-xs text-slate-600 dark:text-slate-300">
                                                {row.updated_at || '-'}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => openEdit(row)}
                                                        aria-label={`Ubah rating ${row.user?.name || row.id}`}
                                                    >
                                                        <PencilIcon />
                                                        Ubah
                                                    </Button>
                                                    <Button
                                                        variant="destructive"
                                                        size="sm"
                                                        onClick={() => setDeletingRating(row)}
                                                        aria-label={`Hapus rating ${row.user?.name || row.id}`}
                                                    >
                                                        <TrashBinIcon />
                                                        Hapus
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </TableWrapper>

                        <Pagination links={ratings.links} />
                    </div>
                )}
            </div>

            <Dialog open={editingRating !== null} onOpenChange={(open) => !open && setEditingRating(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Ubah Nilai Rating</DialogTitle>
                        <DialogDescription>
                            Perbarui skor penilaian milik{' '}
                            <strong className="font-semibold text-slate-900 dark:text-white">
                                {editingRating?.user?.name || 'pengguna'}
                            </strong>
                            .
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitEdit} className="flex flex-col gap-4">
                        <fieldset className="flex flex-col gap-2">
                            <legend className="text-sm font-semibold text-slate-800 dark:text-slate-100">
                                Pilih Skor (1 sampai 5)
                            </legend>
                            <div className="grid grid-cols-5 gap-2">
                                {[1, 2, 3, 4, 5].map((score) => {
                                    const selected = editForm.data.rating === score;
                                    return (
                                        <button
                                            key={score}
                                            type="button"
                                            onClick={() => editForm.setData('rating', score)}
                                            aria-pressed={selected}
                                            className={cn(
                                                'flex min-h-12 flex-col items-center justify-center rounded-lg border px-2 py-2 text-xs font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 dark:focus-visible:outline-teal-400',
                                                selected
                                                    ? 'border-teal-700 bg-teal-700 text-white dark:border-teal-400 dark:bg-teal-400 dark:text-slate-950'
                                                    : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700',
                                            )}
                                        >
                                            <StarIcon filled={selected} className="size-4" />
                                            <span className="mt-1">{score}</span>
                                        </button>
                                    );
                                })}
                            </div>
                            <p className="text-xs text-slate-600 dark:text-slate-300">
                                Kategori terpilih: <strong>{SCORE_LABELS[editForm.data.rating]}</strong>
                            </p>
                            <FieldError message={editForm.errors.rating} />
                        </fieldset>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setEditingRating(null)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={editForm.processing}>
                                {editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={deletingRating !== null} onOpenChange={(open) => !open && setDeletingRating(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus Rating Pengguna</DialogTitle>
                        <DialogDescription>
                            Anda yakin ingin menghapus rating ({deletingRating?.rating}/5) dari{' '}
                            <strong className="font-semibold text-slate-900 dark:text-white">
                                {deletingRating?.user?.name || 'pengguna ini'}
                            </strong>
                            ? Setelah dihapus, pengguna dapat mengirim penilaian baru kembali.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setDeletingRating(null)} disabled={deleting}>
                            Batal
                        </Button>
                        <Button type="button" variant="destructive" onClick={confirmDelete} disabled={deleting}>
                            {deleting ? 'Menghapus...' : 'Hapus Rating'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
