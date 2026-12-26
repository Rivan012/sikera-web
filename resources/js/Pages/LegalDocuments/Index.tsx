import { Head, Link, useForm } from '@inertiajs/react';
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
import { LottieEmptyAnimation } from '@/components/ui/lottie-empty-animation';
import { formatDateId } from '@/constants/akademik';
import { CheckIcon, ExternalLinkIcon, FileTextIcon } from '@/icons';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/utils';

type LegalDocumentType = 'terms_conditions' | 'privacy_policy' | 'informed_consent_psp';

interface UserLegalDocumentItem {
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
    has_agreed: boolean;
    needs_reconsent: boolean;
    agreed_version: string | null;
    agreed_at: string | null;
    updated_at: string | null;
}

interface LegalDocumentsUserProps {
    documents: UserLegalDocumentItem[];
    required_types: LegalDocumentType[];
    missing_types: LegalDocumentType[];
    missing_type_labels: string[];
    is_empty: boolean;
    is_complete_documents: boolean;
    agreed_count: number;
    required_count: number;
    has_agreed_all: boolean;
    all_agreed_at: string | null;
}

const SLOT_LABELS: Record<LegalDocumentType, string> = {
    terms_conditions: 'Syarat dan Ketentuan',
    privacy_policy: 'Kebijakan Privasi',
    informed_consent_psp: 'Lembar Informed Consent dan PSP',
};

export default function Index({
    documents,
    required_types,
    missing_type_labels,
    is_empty,
    is_complete_documents,
    agreed_count,
    required_count,
    has_agreed_all,
    all_agreed_at,
}: LegalDocumentsUserProps) {
    const [previewDocument, setPreviewDocument] = useState<UserLegalDocumentItem | null>(null);
    const [previewLoaded, setPreviewLoaded] = useState(false);

    const documentsByType = new Map<LegalDocumentType, UserLegalDocumentItem>(
        documents.map((doc) => [doc.type, doc]),
    );

    const consentForm = useForm({
        agree_terms_conditions: documentsByType.get('terms_conditions')?.has_agreed ?? false,
        agree_privacy_policy: documentsByType.get('privacy_policy')?.has_agreed ?? false,
        agree_informed_consent_psp: documentsByType.get('informed_consent_psp')?.has_agreed ?? false,
    });

    const consentErrors = consentForm.errors as Record<string, string | undefined>;
    const checkedCount = [
        consentForm.data.agree_terms_conditions,
        consentForm.data.agree_privacy_policy,
        consentForm.data.agree_informed_consent_psp,
    ].filter(Boolean).length;

    const openPreview = (doc: UserLegalDocumentItem) => {
        setPreviewLoaded(false);
        setPreviewDocument(doc);
    };

    const submitConsent = (event: FormEvent) => {
        event.preventDefault();
        consentForm.post('/legal-documents/consent', {
            preserveScroll: true,
        });
    };

    const checkboxItems: {
        type: LegalDocumentType;
        field: 'agree_terms_conditions' | 'agree_privacy_policy' | 'agree_informed_consent_psp';
        labelPrefix: string;
    }[] = [
        {
            type: 'terms_conditions',
            field: 'agree_terms_conditions',
            labelPrefix: 'Saya telah membaca, memahami, dan menyetujui Syarat dan Ketentuan',
        },
        {
            type: 'privacy_policy',
            field: 'agree_privacy_policy',
            labelPrefix: 'Saya telah membaca, memahami, dan menyetujui Kebijakan Privasi',
        },
        {
            type: 'informed_consent_psp',
            field: 'agree_informed_consent_psp',
            labelPrefix: 'Saya telah membaca, memahami, dan menyetujui Lembar Informed Consent dan PSP',
        },
    ];

    return (
        <AppLayout
            title="Dokumen Legal & Persetujuan"
            actions={
                <Link href="/dashboard" className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                    Kembali ke Menu Utama
                </Link>
            }
        >
            <Head title="Dokumen Legal & Persetujuan" />

            <div className="flex flex-col gap-5">
                {is_empty ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center gap-4 px-4 py-10 text-center sm:py-12">
                            <LottieEmptyAnimation />
                            <div className="flex max-w-lg flex-col gap-1.5">
                                <h2 className="text-lg font-bold text-slate-900 dark:text-white">
                                    Dokumen persetujuan belum tersedia
                                </h2>
                                <p className="text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                    Pengelola riset belum mengunggah berkas PDF Syarat dan Ketentuan, Kebijakan Privasi, serta Lembar Informed Consent dan PSP. Silakan periksa kembali nanti.
                                </p>
                            </div>
                            <Link href="/dashboard" className={buttonVariants({ variant: 'outline' })}>
                                Kembali ke Menu Utama
                            </Link>
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        {has_agreed_all ? (
                            <Card size="sm" className="border-teal-300 bg-teal-50/70 dark:border-teal-800 dark:bg-teal-950/50">
                                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                    <div className="flex items-start gap-3">
                                        <span className="mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-teal-700 text-white dark:bg-teal-400 dark:text-slate-950">
                                            <CheckIcon className="size-5" />
                                        </span>
                                        <div>
                                            <h2 className="text-sm font-bold text-teal-950 dark:text-teal-100">
                                                Ketiga dokumen telah Anda setujui
                                            </h2>
                                            <p className="mt-0.5 text-xs leading-relaxed text-slate-700 dark:text-slate-200">
                                                Persetujuan atas Syarat dan Ketentuan, Kebijakan Privasi, serta Lembar Informed Consent dan PSP tercatat
                                                {all_agreed_at ? ` pada ${formatDateId(all_agreed_at, true)}.` : '.'} Anda tetap dapat membuka kembali berkas PDF kapan saja.
                                            </p>
                                        </div>
                                    </div>
                                    <Badge color="success" size="sm">3/3 Disetujui</Badge>
                                </div>
                            </Card>
                        ) : !is_complete_documents ? (
                            <Card size="sm" className="border-amber-300 bg-amber-50/80 dark:border-amber-800 dark:bg-amber-950/40">
                                <div className="flex flex-col gap-1">
                                    <h2 className="text-sm font-bold text-amber-950 dark:text-amber-100">
                                        Sebagian dokumen masih disiapkan oleh pengelola
                                    </h2>
                                    <p className="text-xs leading-relaxed text-amber-900 dark:text-amber-200">
                                        Dokumen yang belum diunggah: {missing_type_labels.join(', ')}. Persetujuan dapat dikirim setelah ketiga dokumen PDF tersedia lengkap.
                                    </p>
                                </div>
                            </Card>
                        ) : (
                            <Card size="sm" className="border-pine-200 bg-parchment dark:border-pine-800 dark:bg-slate-900">
                                <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                                    <div>
                                        <h2 className="text-sm font-bold text-pine-900 dark:text-pine-100">
                                            Baca dan setujui ketiga dokumen wajib
                                        </h2>
                                        <p className="mt-0.5 text-xs leading-relaxed text-slate-700 dark:text-slate-200">
                                            Tinjau masing-masing berkas PDF di bawah ini, lalu centang seluruh kotak persetujuan pada bagian akhir halaman.
                                        </p>
                                    </div>
                                    <Badge color="warning" size="sm">
                                        {agreed_count}/{required_count} Disetujui
                                    </Badge>
                                </div>
                            </Card>
                        )}

                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {required_types.map((type, index) => {
                                const doc = documentsByType.get(type);
                                const slotNumber = String(index + 1).padStart(2, '0');

                                if (!doc) {
                                    return (
                                        <Card
                                            key={type}
                                            className="justify-between border-dashed border-slate-300 bg-white/70 dark:border-slate-700 dark:bg-slate-900/50"
                                        >
                                            <CardHeader>
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                                        {slotNumber}
                                                    </span>
                                                    <Badge color="gray" size="sm">Belum Tersedia</Badge>
                                                </div>
                                                <CardTitle className="mt-2 text-base">{SLOT_LABELS[type]}</CardTitle>
                                                <CardDescription>
                                                    Dokumen PDF untuk bagian ini belum diunggah oleh pengelola riset.
                                                </CardDescription>
                                            </CardHeader>
                                        </Card>
                                    );
                                }

                                return (
                                    <Card key={type} className="justify-between">
                                        <CardHeader>
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex items-center gap-2">
                                                    <span className="rounded bg-teal-50 px-2 py-0.5 font-mono text-xs font-bold text-teal-800 dark:bg-teal-950 dark:text-teal-200">
                                                        {slotNumber}
                                                    </span>
                                                    <Badge color="primary" size="sm">v{doc.version}</Badge>
                                                </div>
                                                {doc.has_agreed ? (
                                                    <Badge color="success" size="sm">Disetujui</Badge>
                                                ) : doc.needs_reconsent ? (
                                                    <Badge color="warning" size="sm">Versi Baru</Badge>
                                                ) : (
                                                    <Badge color="gray" size="sm">Belum Disetujui</Badge>
                                                )}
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

                                        <CardContent className="flex flex-col gap-3 pt-0">
                                            <div className="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-800/70 dark:text-slate-200">
                                                <span className="flex min-w-0 items-center gap-2 font-medium">
                                                    <FileTextIcon className="size-4 shrink-0 text-teal-700 dark:text-teal-300" />
                                                    <span className="truncate">{doc.pdf_original_name}</span>
                                                </span>
                                                <span className="shrink-0 font-semibold text-slate-600 dark:text-slate-300">
                                                    {doc.pdf_size_label ?? 'PDF'}
                                                </span>
                                            </div>

                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    variant="default"
                                                    size="sm"
                                                    className="flex-1"
                                                    onClick={() => openPreview(doc)}
                                                >
                                                    Baca PDF
                                                </Button>
                                                <a
                                                    href={doc.pdf_url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className={buttonVariants({ variant: 'outline', size: 'sm' })}
                                                >
                                                    <ExternalLinkIcon />
                                                    Tab Baru
                                                </a>
                                            </div>
                                        </CardContent>
                                    </Card>
                                );
                            })}
                        </div>

                        {is_complete_documents && !has_agreed_all && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Konfirmasi Persetujuan (Wajib Ketiganya)</CardTitle>
                                    <CardDescription>
                                        Untuk melanjutkan persetujuan, centang ketiga pernyataan berikut sebagai tanda bahwa Anda telah membaca dan menyetujui seluruh dokumen PDF.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form onSubmit={submitConsent} className="flex flex-col gap-4">
                                        {consentErrors.documents && (
                                            <div
                                                role="alert"
                                                className="rounded-lg border border-rose-300 bg-rose-50 p-3 text-sm font-medium text-rose-900 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-100"
                                            >
                                                {consentErrors.documents}
                                            </div>
                                        )}

                                        <div className="flex flex-col gap-2.5">
                                            {checkboxItems.map(({ type, field, labelPrefix }) => {
                                                const doc = documentsByType.get(type);
                                                const errorMessage = consentErrors[field];
                                                const inputId = `consent-${type}`;
                                                const isChecked = consentForm.data[field];

                                                return (
                                                    <div key={type} className="flex flex-col gap-1">
                                                        <label
                                                            htmlFor={inputId}
                                                            className={cn(
                                                                'flex min-h-11 items-start gap-3 rounded-lg border px-3.5 py-3 text-sm transition-colors focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-teal-700 dark:focus-within:outline-teal-400',
                                                                isChecked
                                                                    ? 'border-teal-700 bg-teal-50/70 text-slate-900 dark:border-teal-400 dark:bg-teal-950/40 dark:text-white'
                                                                    : 'border-control-border bg-white text-slate-800 hover:bg-slate-50 dark:border-night-control dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800',
                                                            )}
                                                        >
                                                            <input
                                                                id={inputId}
                                                                name={field}
                                                                type="checkbox"
                                                                checked={isChecked}
                                                                aria-invalid={Boolean(errorMessage)}
                                                                aria-describedby={errorMessage ? `${inputId}-error` : undefined}
                                                                onChange={(event) => {
                                                                    consentForm.setData(field, event.target.checked);
                                                                    consentForm.clearErrors(field);
                                                                }}
                                                                className="mt-0.5 size-5 shrink-0 rounded border-control-border text-teal-700 focus:ring-teal-700 dark:border-night-control dark:bg-slate-800 dark:text-teal-400"
                                                            />
                                                            <span className="leading-relaxed font-medium">
                                                                {labelPrefix}
                                                                {doc ? ` (versi ${doc.version})` : ''}.
                                                            </span>
                                                        </label>
                                                        <FieldError id={`${inputId}-error`} message={errorMessage} />
                                                    </div>
                                                );
                                            })}
                                        </div>

                                        <div className="flex flex-col justify-between gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:items-center dark:border-slate-700">
                                            <p className="text-xs font-semibold text-slate-700 dark:text-slate-200">
                                                Status centang: {checkedCount} dari {required_count} dokumen wajib
                                            </p>
                                            <Button
                                                type="submit"
                                                disabled={consentForm.processing}
                                                className="w-full sm:w-auto"
                                            >
                                                <CheckIcon />
                                                {consentForm.processing ? 'Menyimpan Persetujuan...' : 'Setujui Ketiga Dokumen'}
                                            </Button>
                                        </div>
                                    </form>
                                </CardContent>
                            </Card>
                        )}
                    </>
                )}
            </div>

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
                                        Memuat dokumen PDF...
                                    </div>
                                )}
                                <iframe
                                    key={previewDocument.id}
                                    src={previewDocument.pdf_url}
                                    title={`Dokumen ${previewDocument.title}`}
                                    width={960}
                                    height={640}
                                    onLoad={() => setPreviewLoaded(true)}
                                    className="relative z-10 h-full w-full border-0"
                                />
                            </div>
                            <p className="text-xs text-slate-600 dark:text-slate-300">
                                Jika tampilan PDF tidak muncul langsung pada perangkat ini, klik tombol Buka di Tab Baru.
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
        </AppLayout>
    );
}
