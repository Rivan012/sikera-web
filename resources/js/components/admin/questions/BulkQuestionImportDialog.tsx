import { useForm } from '@inertiajs/react';
import { useEffect, useRef, type FormEvent } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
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
import { DownloadIcon, UploadIcon } from '@/icons';

interface BulkQuestionImportDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    mode: 'pretest' | 'posttest';
    importUrl: string;
    templateUrl: string;
    defaultModuleTarget?: number;
}

export function BulkQuestionImportDialog({
    open,
    onOpenChange,
    mode,
    importUrl,
    templateUrl,
    defaultModuleTarget,
}: BulkQuestionImportDialogProps) {
    const isPretest = mode === 'pretest';
    const fileInputRef = useRef<HTMLInputElement>(null);
    const fileInputId = isPretest ? 'bulk-pretest-excel' : 'bulk-posttest-excel';
    const errorId = `${fileInputId}-error`;
    const overwriteId = isPretest ? 'bulk-pretest-overwrite' : 'bulk-posttest-overwrite';

    const importForm = useForm<{
        excel_file: File | null;
        overwrite: boolean;
        default_module_target?: string;
    }>({
        excel_file: null,
        overwrite: true,
        ...(isPretest && defaultModuleTarget !== undefined
            ? { default_module_target: String(defaultModuleTarget) }
            : {}),
    });

    useEffect(() => {
        if (isPretest && defaultModuleTarget !== undefined) {
            importForm.setData('default_module_target', String(defaultModuleTarget));
        }
    }, [defaultModuleTarget, isPretest]);

    const handleOpenChange = (nextOpen: boolean) => {
        if (!nextOpen) {
            importForm.clearErrors();
            importForm.setData('excel_file', null);
            if (fileInputRef.current) {
                fileInputRef.current.value = '';
            }
        }
        onOpenChange(nextOpen);
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();

        importForm.post(importUrl, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                importForm.setData('excel_file', null);
                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {isPretest ? 'Unggah Soal Pre-Test Sekaligus' : 'Unggah Soal Post-Test Sekaligus'}
                    </DialogTitle>
                    <DialogDescription>
                        {isPretest
                            ? 'Unggah berkas Excel (.xlsx) berisi soal Pilihan Ganda atau Skala Likert (poin 0 sampai 5) untuk satu maupun beberapa modul sekaligus.'
                            : 'Unggah berkas Excel (.xlsx) berisi soal Pilihan Ganda atau Skala Likert (poin 0 sampai 5) untuk bank soal Post-Test akhir umum.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="flex flex-col gap-4">
                    <div className="flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3.5 dark:border-slate-700 dark:bg-slate-900/60">
                        <div className="flex flex-col gap-1.5 text-xs leading-relaxed text-slate-700 dark:text-slate-200">
                            <p className="font-semibold text-slate-900 dark:text-white">
                                Ketentuan kolom template Excel
                            </p>
                            <ul className="list-disc space-y-1 pl-4">
                                {isPretest ? (
                                    <li>
                                        Isi kolom <strong>Nomor Modul Target*</strong> dengan angka modul aktif yang terdaftar di Kelola Modul.
                                    </li>
                                ) : (
                                    <li>
                                        Soal Post-Test disimpan sebagai bank soal umum tanpa pengelompokan modul.
                                    </li>
                                )}
                                <li>
                                    Pilih <strong>Pilihan Ganda</strong> atau <strong>Skala Likert</strong> pada kolom <strong>Bentuk Soal*</strong>.
                                </li>
                                <li>
                                    Isi minimal <strong>Pilihan A*</strong> dan <strong>Pilihan B*</strong>. Kolom <strong>Pilihan C</strong> sampai <strong>Pilihan F</strong> bersifat opsional dan dapat ditambah hingga <strong>Pilihan Z</strong>.
                                </li>
                                <li>
                                    Isi <strong>Kunci Jawaban</strong> untuk Pilihan Ganda, atau <strong>Bobot Poin Likert (0-5)</strong> dipisahkan koma (misal <code>0, 1, 2, 3, 4, 5</code>) untuk Skala Likert.
                                </li>
                            </ul>
                        </div>

                        <div>
                            <a
                                href={templateUrl}
                                className={buttonVariants({ variant: 'outline', size: 'sm' })}
                            >
                                <DownloadIcon />
                                {isPretest ? 'Unduh Template Pre-Test (.xlsx)' : 'Unduh Template Post-Test (.xlsx)'}
                            </a>
                        </div>
                    </div>

                    <div className="flex flex-col gap-1">
                        <Label htmlFor={fileInputId}>Berkas Soal Excel (.xlsx) *</Label>
                        <Input
                            ref={fileInputRef}
                            id={fileInputId}
                            name="excel_file"
                            type="file"
                            accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            required
                            aria-invalid={Boolean(importForm.errors.excel_file)}
                            aria-describedby={importForm.errors.excel_file ? errorId : undefined}
                            onChange={(event) => {
                                importForm.clearErrors('excel_file');
                                importForm.setData('excel_file', event.target.files?.[0] ?? null);
                            }}
                        />
                        <FieldError id={errorId} message={importForm.errors.excel_file} />
                    </div>

                    <label
                        htmlFor={overwriteId}
                        className="flex min-h-11 items-start gap-2.5 rounded-lg border border-slate-200 bg-white p-3 transition-colors hover:bg-slate-50 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-teal-700 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800/80 dark:focus-within:outline-teal-400"
                    >
                        <input
                            id={overwriteId}
                            name="overwrite"
                            type="checkbox"
                            checked={importForm.data.overwrite}
                            onChange={(event) => importForm.setData('overwrite', event.target.checked)}
                            className="mt-0.5 size-4 shrink-0 rounded border-slate-400 text-teal-700"
                        />
                        <span className="min-w-0 flex-1">
                            <span className="block text-sm font-semibold text-slate-900 dark:text-white">
                                Perbarui soal yang sudah ada jika teks pertanyaannya sama
                            </span>
                            <span className="mt-0.5 block text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                ID soal tetap dipertahankan agar riwayat jawaban evaluasi mahasiswa tidak terputus. Hilangkan centang jika ingin melewati soal yang teksnya sudah ada.
                            </span>
                        </span>
                    </label>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={importForm.processing}
                            onClick={() => handleOpenChange(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            disabled={importForm.processing || !importForm.data.excel_file}
                        >
                            <UploadIcon />
                            {importForm.processing
                                ? 'Mengunggah Soal...'
                                : isPretest
                                  ? 'Unggah Soal Pre-Test'
                                  : 'Unggah Soal Post-Test'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
