import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { FieldError } from '@/components/ui/field-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { LottieEmptyAnimation } from '@/components/ui/lottie-empty-animation';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatDateId } from '@/constants/akademik';
import { ExternalLinkIcon, FileTextIcon, PencilIcon, PlusIcon, TrashBinIcon, UploadIcon } from '@/icons';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/utils';

type LegalDocumentType = 'terms_conditions' | 'privacy_policy' | 'informed_consent_psp';

interface AdminLegalDocumentItem {
    id: number;
    type: LegalDocumentType;
    type_label: string;
    title: string;
    version: string;
    description: string | null;
    pdf_original_name: string;
    pdf_size: number;
    pdf_size_label: string | null;
    pdf_url: string;
    consents_count: number;
    created_by_name: string | null;
    updated_by_name: string | null;
    created_at: string | null;
    updated_at: string | null;
}

interface LegalTypeOption {
    type: LegalDocumentType;
    label: string;
    default_title: string;
    uploaded: boolean;
}

interface AdminLegalDocumentsProps {
    documents: AdminLegalDocumentItem[];
    required_types: LegalDocumentType[];
    missing_types: LegalDocumentType[];
    type_options: LegalTypeOption[];
    summary: {
        total_documents: number;
        required_documents: number;
        is_empty: boolean;
        is_complete: boolean;
        consented_users_count: number;
    };
}

export default function Index({
    documents,
    type_options,
    summary,
}: AdminLegalDocumentsProps) {
    const [createOpen, setCreateOpen] = useState(false);
    const [editingDocument, setEditingDocument] = useState<AdminLegalDocumentItem | null>(null);
    const [previewDocument, setPreviewDocument] = useState<AdminLegalDocumentItem | null>(null);
    const [previewLoaded, setPreviewLoaded] = useState(false);
    const [deletingDocument, setDeletingDocument] = useState<AdminLegalDocumentItem | null>(null);
    const [busyDelete, setBusyDelete] = useState(false);

    const availableOptions = type_options.filter((option) => !option.uploaded);
    const documentsByType = new Map<LegalDocumentType, AdminLegalDocumentItem>(
        documents.map((doc) => [doc.type, doc]),
    );

    const createForm = useForm<{
        type: LegalDocumentType | '';
        title: string;
        version: string;
        description: string;
        pdf_file: File | null;
    }>({
        type: '',
        title: '',
        version: '1.0',
        description: '',
        pdf_file: null,
    });

    const editForm = useForm<{
        _method: string;
        title: string;
        version: string;
        description: string;
        pdf_file: File | null;
    }>({
        _method: 'put',
        title: '',
        version: '1.0',
        description: '',
        pdf_file: null,
    });

    const openCreate = (preselectedType?: LegalDocumentType) => {
        const chosen = availableOptions.find((opt) => opt.type === preselectedType) ?? availableOptions[0];
        if (!chosen) {
            return;
        }
        createForm.clearErrors();
        createForm.setData({
            type: chosen.type,
            title: chosen.default_title,
            version: '1.0',
            description: '',
            pdf_file: null,
        });
        setCreateOpen(true);
    };

    const handleCreateTypeChange = (nextType: LegalDocumentType) => {
        const currentOption = type_options.find((opt) => opt.type === createForm.data.type);
        const nextOption = type_options.find((opt) => opt.type === nextType);
        const shouldReplaceTitle = !createForm.data.title.trim()
            || (currentOption && createForm.data.title.trim() === currentOption.default_title);

        createForm.setData((prev) => ({
            ...prev,
            type: nextType,
            title: shouldReplaceTitle && nextOption ? nextOption.default_title : prev.title,
        }));
    };

    const openEdit = (doc: AdminLegalDocumentItem) => {
        setEditingDocument(doc);
        editForm.clearErrors();
        editForm.setData({
            _method: 'put',
            title: doc.title,
            version: doc.version,
            description: doc.description ?? '',
            pdf_file: null,
        });
    };

    const openPreview = (doc: AdminLegalDocumentItem) => {
        setPreviewLoaded(false);
        setPreviewDocument(doc);
    };

    const submitCreate = (event: FormEvent) => {
        event.preventDefault();
        createForm.post('/admin/legal-documents', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const submitEdit = (event: FormEvent) => {
        event.preventDefault();
        if (!editingDocument) {
            return;
        }
        editForm.post(`/admin/legal-documents/${editingDocument.id}`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setEditingDocument(null);
            },
        });
    };

    const confirmDelete = () => {
        if (!deletingDocument) {
            return;
        }
        setBusyDelete(true);
        router.delete(`/admin/legal-documents/${deletingDocument.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setBusyDelete(false);
                setDeletingDocument(null);
            },
        });
    };

    return (
        <AppLayout
            title="Kelola Dokumen Legal & PSP"
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href="/legal-documents"
                        className={buttonVariants({ variant: 'outline', size: 'sm' })}
                    >
                        <ExternalLinkIcon />
                        Lihat Halaman Persetujuan
                    </Link>
                    <Button
                        size="sm"
                        disabled={availableOptions.length === 0}
                        onClick={() => openCreate()}
                    >
                        <PlusIcon />
                        Unggah Dokumen PDF
                    </Button>
                </div>
            }
        >
            <Head title="Kelola Dokumen Legal & PSP" />

            <div className="flex flex-col gap-5">
                {summary.is_empty ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center gap-4 px-4 py-10 text-center sm:py-12">
                            <LottieEmptyAnimation />
                            <div className="flex max-w-lg flex-col gap-1.5">
                                <h2 className="text-lg font-bold text-slate-900 dark:text-white">
                                    Belum ada dokumen legal dan PSP
                                </h2>
                                <p className="text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                    Unggah berkas PDF untuk Syarat dan Ketentuan, Kebijakan Privasi, serta Lembar Informed Consent dan PSP agar pengguna dapat membaca dan menyetujui ketiganya.
                                </p>
                            </div>
                            <Button size="default" onClick={() => openCreate()}>
                                <UploadIcon />
                                Unggah Dokumen Pertama
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        <Card size="sm" className="border-teal-200 bg-teal-50/60 dark:border-teal-800 dark:bg-teal-950/40">
                            <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                                <div className="flex flex-col gap-1.5">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge color={summary.is_complete ? 'success' : 'warning'} size="sm">
                                            {summary.is_complete ? 'Seluruh 3 Dokumen Tersedia' : 'Dokumen Belum Lengkap'}
                                        </Badge>
                                    </div>
                                    <p className="text-sm leading-relaxed text-slate-800 dark:text-slate-100">
                                        {summary.is_complete
                                            ? 'Ketiga dokumen PDF sudah aktif. Pengguna wajib membaca dan menyetujui seluruh dokumen melalui Web maupun API.'
                                            : `Masih ada ${availableOptions.length} jenis dokumen yang belum diunggah. Pengguna baru dapat mengirim persetujuan setelah ketiga dokumen PDF tersedia.`}
                                    </p>
                                </div>

                                <dl className="flex shrink-0 items-center gap-5 text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    <div>
                                        <dt className="text-slate-600 dark:text-slate-300">Dokumen Aktif</dt>
                                        <dd className="mt-0.5 text-xl font-bold tabular-nums text-slate-900 dark:text-white">
                                            {summary.total_documents}/{summary.required_documents}
                                        </dd>
                                    </div>
                                    <div className="border-l border-teal-200 pl-5 dark:border-teal-800">
                                        <dt className="text-slate-600 dark:text-slate-300">Menyetujui Ketiganya</dt>
                                        <dd className="mt-0.5 text-xl font-bold tabular-nums text-teal-800 dark:text-teal-300">
                                            {summary.consented_users_count}
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                        </Card>

                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {type_options.map((option, index) => {
                                const doc = documentsByType.get(option.type);
                                const slotNumber = String(index + 1).padStart(2, '0');

                                if (!doc) {
                                    return (
                                        <Card
                                            key={option.type}
                                            className="justify-between border-dashed border-slate-300 bg-white/70 dark:border-slate-700 dark:bg-slate-900/50"
                                        >
                                            <CardHeader>
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                                        {slotNumber}
                                                    </span>
                                                    <Badge color="warning" size="sm">Belum Diunggah</Badge>
                                                </div>
                                                <CardTitle className="mt-2 text-base">{option.label}</CardTitle>
                                                <CardDescription>
                                                    Berkas PDF untuk kategori ini belum tersedia. Unggah sekarang agar formulir persetujuan pengguna dapat aktif.
                                                </CardDescription>
                                            </CardHeader>
                                            <CardContent className="pt-0">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="w-full"
                                                    onClick={() => openCreate(option.type)}
                                                >
                                                    <UploadIcon />
                                                    Unggah {option.label}
                                                </Button>
                                            </CardContent>
                                        </Card>
                                    );
                                }

                                return (
                                    <Card key={option.type} className="justify-between">
                                        <CardHeader>
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="rounded bg-teal-50 px-2 py-0.5 font-mono text-xs font-bold text-teal-800 dark:bg-teal-950 dark:text-teal-200">
                                                        {slotNumber}
                                                    </span>
                                                    <Badge color="primary" size="sm">v{doc.version}</Badge>
                                                </div>
                                                <Badge color="success" size="sm">Aktif</Badge>
                                            </div>
                                            <p className="mt-2 text-xs font-semibold text-teal-800 dark:text-teal-300">
                                                {doc.type_label}
                                            </p>
                                            <CardTitle className="text-base leading-snug">{doc.title}</CardTitle>
                                            {doc.description && (
                                                <CardDescription className="line-clamp-3">
                                                    {doc.description}
                                                </CardDescription>
                                            )}
                                        </CardHeader>

                                        <CardContent className="flex flex-col gap-4 pt-0">
                                            <div className="flex flex-col gap-1.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-800/70 dark:text-slate-200">
                                                <div className="flex items-center gap-2 font-semibold text-slate-900 dark:text-white">
                                                    <FileTextIcon className="size-4 shrink-0 text-teal-700 dark:text-teal-300" />
                                                    <span className="truncate">{doc.pdf_original_name}</span>
                                                </div>
                                                <div className="flex flex-wrap items-center justify-between gap-2 text-slate-600 dark:text-slate-300">
                                                    <span>{doc.pdf_size_label ?? 'PDF'}</span>
                                                    <span>{doc.consents_count} persetujuan tercatat</span>
                                                </div>
                                                {doc.updated_at && (
                                                    <p className="text-slate-600 dark:text-slate-300">
                                                        Diperbarui {formatDateId(doc.updated_at, true)}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="flex flex-wrap items-center gap-2">
                                                <Button
                                                    type="button"
                                                    variant="default"
                                                    size="sm"
                                                    className="flex-1"
                                                    onClick={() => openPreview(doc)}
                                                >
                                                    Pratinjau PDF
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    aria-label={`Edit ${doc.type_label}`}
                                                    onClick={() => openEdit(doc)}
                                                >
                                                    <PencilIcon />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="destructive"
                                                    size="icon"
                                                    aria-label={`Hapus ${doc.type_label}`}
                                                    onClick={() => setDeletingDocument(doc)}
                                                >
                                                    <TrashBinIcon />
                                                </Button>
                                            </div>
                                        </CardContent>
                                    </Card>
                                );
                            })}
                        </div>
                    </>
                )}
            </div>

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Unggah Dokumen Legal / PSP (PDF)</DialogTitle>
                        <DialogDescription>
                            Pilih salah satu dari tiga kategori dokumen wajib lalu unggah berkas PDF resmi (maksimal 20 MB).
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitCreate} className="flex flex-col gap-4">
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="create-legal-type">Jenis Dokumen *</Label>
                            <Select
                                id="create-legal-type"
                                name="type"
                                required
                                value={createForm.data.type}
                                aria-invalid={Boolean(createForm.errors.type)}
                                aria-describedby={createForm.errors.type ? 'create-legal-type-error' : undefined}
                                onChange={(event) => handleCreateTypeChange(event.target.value as LegalDocumentType)}
                            >
                                {availableOptions.map((option) => (
                                    <option key={option.type} value={option.type}>
                                        {option.label}
                                    </option>
                                ))}
                            </Select>
                            <FieldError id="create-legal-type-error" message={createForm.errors.type} />
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
                            <div className="flex flex-col gap-1 sm:col-span-8">
                                <Label htmlFor="create-legal-title">Judul Dokumen *</Label>
                                <Input
                                    id="create-legal-title"
                                    name="title"
                                    required
                                    maxLength={255}
                                    value={createForm.data.title}
                                    aria-invalid={Boolean(createForm.errors.title)}
                                    aria-describedby={createForm.errors.title ? 'create-legal-title-error' : undefined}
                                    onChange={(event) => createForm.setData('title', event.target.value)}
                                />
                                <FieldError id="create-legal-title-error" message={createForm.errors.title} />
                            </div>
                            <div className="flex flex-col gap-1 sm:col-span-4">
                                <Label htmlFor="create-legal-version">Versi</Label>
                                <Input
                                    id="create-legal-version"
                                    name="version"
                                    maxLength={50}
                                    placeholder="1.0"
                                    value={createForm.data.version}
                                    aria-invalid={Boolean(createForm.errors.version)}
                                    aria-describedby={createForm.errors.version ? 'create-legal-version-error' : undefined}
                                    onChange={(event) => createForm.setData('version', event.target.value)}
                                />
                                <FieldError id="create-legal-version-error" message={createForm.errors.version} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="create-legal-description">Ringkasan Dokumen (Opsional)</Label>
                            <Textarea
                                id="create-legal-description"
                                name="description"
                                rows={3}
                                maxLength={2000}
                                placeholder="Ringkasan singkat isi dokumen untuk membantu pengguna sebelum membuka PDF..."
                                value={createForm.data.description}
                                aria-invalid={Boolean(createForm.errors.description)}
                                aria-describedby={createForm.errors.description ? 'create-legal-description-error' : undefined}
                                onChange={(event) => createForm.setData('description', event.target.value)}
                            />
                            <FieldError id="create-legal-description-error" message={createForm.errors.description} />
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="create-legal-pdf">Berkas PDF (Maks 20 MB) *</Label>
                            <Input
                                key={createOpen ? 'create-legal-pdf-open' : 'create-legal-pdf-closed'}
                                id="create-legal-pdf"
                                name="pdf_file"
                                type="file"
                                accept="application/pdf,.pdf"
                                required
                                aria-invalid={Boolean(createForm.errors.pdf_file)}
                                aria-describedby={createForm.errors.pdf_file ? 'create-legal-pdf-error' : undefined}
                                onChange={(event) => createForm.setData('pdf_file', event.target.files?.[0] ?? null)}
                            />
                            <FieldError id="create-legal-pdf-error" message={createForm.errors.pdf_file} />
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={createForm.processing}>
                                {createForm.processing ? 'Mengunggah...' : 'Simpan Dokumen'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={Boolean(editingDocument)} onOpenChange={(open) => !open && setEditingDocument(null)}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Edit {editingDocument?.type_label}</DialogTitle>
                        <DialogDescription>
                            Perbarui judul, versi, ringkasan, atau unggah PDF pengganti. Mengubah versi akan menandai persetujuan lama perlu ditinjau ulang.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitEdit} className="flex flex-col gap-4">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
                            <div className="flex flex-col gap-1 sm:col-span-8">
                                <Label htmlFor="edit-legal-title">Judul Dokumen *</Label>
                                <Input
                                    id="edit-legal-title"
                                    name="title"
                                    required
                                    maxLength={255}
                                    value={editForm.data.title}
                                    aria-invalid={Boolean(editForm.errors.title)}
                                    aria-describedby={editForm.errors.title ? 'edit-legal-title-error' : undefined}
                                    onChange={(event) => editForm.setData('title', event.target.value)}
                                />
                                <FieldError id="edit-legal-title-error" message={editForm.errors.title} />
                            </div>
                            <div className="flex flex-col gap-1 sm:col-span-4">
                                <Label htmlFor="edit-legal-version">Versi</Label>
                                <Input
                                    id="edit-legal-version"
                                    name="version"
                                    maxLength={50}
                                    value={editForm.data.version}
                                    aria-invalid={Boolean(editForm.errors.version)}
                                    aria-describedby={editForm.errors.version ? 'edit-legal-version-error' : undefined}
                                    onChange={(event) => editForm.setData('version', event.target.value)}
                                />
                                <FieldError id="edit-legal-version-error" message={editForm.errors.version} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="edit-legal-description">Ringkasan Dokumen (Opsional)</Label>
                            <Textarea
                                id="edit-legal-description"
                                name="description"
                                rows={3}
                                maxLength={2000}
                                value={editForm.data.description}
                                aria-invalid={Boolean(editForm.errors.description)}
                                aria-describedby={editForm.errors.description ? 'edit-legal-description-error' : undefined}
                                onChange={(event) => editForm.setData('description', event.target.value)}
                            />
                            <FieldError id="edit-legal-description-error" message={editForm.errors.description} />
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="edit-legal-pdf">Ganti Berkas PDF (Opsional, Maks 20 MB)</Label>
                            <Input
                                key={editingDocument ? `edit-legal-pdf-${editingDocument.id}` : 'edit-legal-pdf-closed'}
                                id="edit-legal-pdf"
                                name="pdf_file"
                                type="file"
                                accept="application/pdf,.pdf"
                                aria-invalid={Boolean(editForm.errors.pdf_file)}
                                aria-describedby={editForm.errors.pdf_file ? 'edit-legal-pdf-error' : 'edit-legal-pdf-hint'}
                                onChange={(event) => editForm.setData('pdf_file', event.target.files?.[0] ?? null)}
                            />
                            <p id="edit-legal-pdf-hint" className="text-xs text-slate-600 dark:text-slate-300">
                                Berkas saat ini: {editingDocument?.pdf_original_name}. Kosongkan jika tidak ingin mengganti berkas PDF.
                            </p>
                            <FieldError id="edit-legal-pdf-error" message={editForm.errors.pdf_file} />
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setEditingDocument(null)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={editForm.processing}>
                                {editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={Boolean(previewDocument)} onOpenChange={(open) => !open && setPreviewDocument(null)}>
                <DialogContent className="sm:max-w-4xl">
                    <DialogHeader>
                        <DialogTitle>{previewDocument?.title}</DialogTitle>
                        <DialogDescription>
                            {previewDocument?.type_label} · Versi {previewDocument?.version} · {previewDocument?.pdf_original_name}
                        </DialogDescription>
                    </DialogHeader>

                    {previewDocument && (
                        <div className="flex flex-col gap-3">
                            <div className="relative h-[65dvh] min-h-80 w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-950">
                                {!previewLoaded && (
                                    <div
                                        role="status"
                                        aria-live="polite"
                                        className="absolute inset-0 flex items-center justify-center p-4 text-center text-xs font-medium text-slate-700 dark:text-slate-200"
                                    >
                                        Memuat pratinjau dokumen PDF...
                                    </div>
                                )}
                                <iframe
                                    key={previewDocument.id}
                                    src={previewDocument.pdf_url}
                                    title={`Pratinjau ${previewDocument.title}`}
                                    width={960}
                                    height={640}
                                    onLoad={() => setPreviewLoaded(true)}
                                    className="relative z-10 h-full w-full border-0"
                                />
                            </div>
                            <p className="text-xs text-slate-600 dark:text-slate-300">
                                Jika pratinjau PDF tidak tampil langsung di peramban perangkat ini, gunakan tombol Buka di Tab Baru.
                            </p>
                        </div>
                    )}

                    <DialogFooter>
                        {previewDocument && (
                            <a
                                href={previewDocument.pdf_url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={cn(buttonVariants({ variant: 'outline' }), 'sm:mr-auto')}
                            >
                                <ExternalLinkIcon />
                                Buka di Tab Baru
                            </a>
                        )}
                        <Button type="button" onClick={() => setPreviewDocument(null)}>
                            Tutup
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={Boolean(deletingDocument)} onOpenChange={(open) => !open && setDeletingDocument(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus {deletingDocument?.type_label}?</DialogTitle>
                        <DialogDescription>
                            Berkas PDF <strong>{deletingDocument?.pdf_original_name}</strong> beserta catatan persetujuan pengguna untuk dokumen ini akan dihapus permanen.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" disabled={busyDelete} onClick={() => setDeletingDocument(null)}>
                            Batal
                        </Button>
                        <Button type="button" variant="destructive" disabled={busyDelete} onClick={confirmDelete}>
                            {busyDelete ? 'Menghapus...' : 'Ya, Hapus Dokumen'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
