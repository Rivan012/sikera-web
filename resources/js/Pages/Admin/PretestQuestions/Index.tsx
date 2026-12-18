import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { BulkQuestionImportDialog } from '@/components/admin/questions/BulkQuestionImportDialog';
import {
    AdminQuestionCard,
    DeleteQuestionDialog,
    type AdminQuestionRow,
} from '@/components/admin/questions/QuestionDialogs';
import {
    convertOptionsForFormat,
    defaultQuestionOptions,
    QuestionOptionsFields,
} from '@/components/admin/questions/QuestionOptionsFields';
import type { QuestionAnswerFormat } from '@/types/sikera';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { BookOpenIcon, ClipboardListIcon, DownloadIcon, PlusIcon, SearchIcon, UploadIcon } from '@/icons';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/utils';

interface PretestModuleTab {
    id: number;
    module_number: number;
    title: string;
    questions_count: number;
}

interface AdminPretestProps {
    modules: PretestModuleTab[];
    selectedModule: number;
    searchQuery: string;
    questions: AdminQuestionRow[];
    totalPretestQuestions: number;
}

export default function Index({
    modules,
    selectedModule,
    searchQuery,
    questions,
    totalPretestQuestions,
}: AdminPretestProps) {
    const [search, setSearch] = useState(searchQuery);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [importOpen, setImportOpen] = useState(false);
    const [editing, setEditing] = useState<AdminQuestionRow | null>(null);
    const [deleting, setDeleting] = useState<AdminQuestionRow | null>(null);
    const [busyDelete, setBusyDelete] = useState(false);

    const form = useForm({
        module_target: String(selectedModule),
        answer_format: 'multiple_choice' as QuestionAnswerFormat,
        question_text: '',
        options: defaultQuestionOptions(),
        correct_answer: 'A',
        explanation: '',
    });

    const activeModuleObj = modules.find((m) => m.module_number === selectedModule) ?? modules[0] ?? null;

    const switchModule = (modNum: number, nextSearch = search) => {
        router.get(
            '/admin/pretest-questions',
            {
                module: modNum,
                ...(nextSearch.trim() ? { q: nextSearch.trim() } : {}),
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const openCreate = () => {
        setEditing(null);
        form.clearErrors();
        form.setData({
            module_target: String(selectedModule),
            answer_format: 'multiple_choice',
            question_text: '',
            options: defaultQuestionOptions(),
            correct_answer: 'A',
            explanation: '',
        });
        setDialogOpen(true);
    };

    const openEdit = (item: AdminQuestionRow) => {
        const format: QuestionAnswerFormat = item.answer_format === 'likert' ? 'likert' : 'multiple_choice';
        setEditing(item);
        form.clearErrors();
        form.setData({
            module_target: String(item.module_target ?? selectedModule),
            answer_format: format,
            question_text: item.question_text,
            options: item.options,
            correct_answer:
                format === 'likert'
                    ? ''
                    : item.options.some((option) => option.label === item.correct_answer)
                      ? (item.correct_answer ?? '')
                      : '',
            explanation: item.explanation ?? '',
        });
        setDialogOpen(true);
    };

    const clearOptionErrors = () => {
        const optionFields = form.data.options.flatMap((_, index) => [
            `options.${index}.label` as const,
            `options.${index}.text` as const,
            `options.${index}.points` as const,
        ]);
        form.clearErrors('answer_format', 'options', 'correct_answer', ...optionFields);
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        if (editing) {
            form.put(`/admin/pretest-questions/${editing.id}`, {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });
        } else {
            form.post('/admin/pretest-questions', {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });
        }
    };

    const confirmDelete = () => {
        if (!deleting) {
            return;
        }
        setBusyDelete(true);
        router.delete(`/admin/pretest-questions/${deleting.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setBusyDelete(false);
                setDeleting(null);
            },
        });
    };

    return (
        <AppLayout
            title="Kelola Bank Soal Pre-Test (Berdasarkan Modul)"
            actions={
                <div className="flex flex-wrap gap-2">
                    <Link href="/admin/posttest-questions" className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                        Ke Kelola Post-Test
                    </Link>
                    {modules.length > 0 && (
                        <>
                            <a
                                href="/admin/pretest-questions/template"
                                className={buttonVariants({ variant: 'outline', size: 'sm' })}
                            >
                                <DownloadIcon />
                                Template Pre-Test
                            </a>
                            <Button variant="outline" size="sm" onClick={() => setImportOpen(true)}>
                                <UploadIcon />
                                Unggah Soal Excel
                            </Button>
                            <Button size="sm" onClick={openCreate}>
                                <PlusIcon />
                                Tambah Soal Modul {selectedModule}
                            </Button>
                        </>
                    )}
                </div>
            }
        >
            <Head title="Kelola Soal Pre-Test" />

            <div className="flex flex-col gap-5">
                {modules.length === 0 ? (
                    <EmptyState
                        icon={<BookOpenIcon className="size-8" />}
                        title="Belum ada modul edukasi"
                        description="Buat modul terlebih dahulu agar Anda dapat mengelompokkan soal Pre-Test berdasarkan modul."
                        action={
                            <Link href="/admin/modules" className={buttonVariants({ variant: 'default', size: 'sm' })}>
                                Buka Kelola Modul
                            </Link>
                        }
                    />
                ) : (
                    <>
                        <Card size="sm" className="gap-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p className="text-xs font-semibold text-teal-700 dark:text-teal-300">
                                        Pengelompokan Soal Pre-Test per Modul ({totalPretestQuestions} total butir)
                                    </p>
                                    <p className="mt-0.5 text-xs text-slate-600 dark:text-slate-300">
                                        Soal Pre-Test ditampilkan kepada mahasiswa tepat sebelum mereka dapat membuka materi subbab pada modul terkait.
                                    </p>
                                </div>
                            </div>

                            <div className="flex gap-2 overflow-x-auto pb-1" role="tablist" aria-label="Pilih modul soal Pre-Test">
                                {modules.map((mod) => {
                                    const active = mod.module_number === selectedModule;
                                    return (
                                        <button
                                            key={mod.id}
                                            type="button"
                                            role="tab"
                                            aria-selected={active}
                                            onClick={() => switchModule(mod.module_number)}
                                            className={cn(
                                                'flex min-h-11 shrink-0 items-center gap-2 rounded-lg border px-3.5 py-2 text-xs font-semibold transition-colors',
                                                active
                                                    ? 'border-teal-700 bg-teal-700 text-white dark:border-teal-400 dark:bg-teal-400 dark:text-slate-950'
                                                    : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200',
                                            )}
                                        >
                                            <span>Modul {mod.module_number}</span>
                                            <Badge color={active ? 'gray' : 'primary'} size="sm">
                                                {mod.questions_count} soal
                                            </Badge>
                                        </button>
                                    );
                                })}
                            </div>

                            <div className="flex flex-col justify-between gap-3 border-t border-slate-200 pt-3 sm:flex-row sm:items-center dark:border-slate-700">
                                <p className="text-sm font-bold text-slate-900 dark:text-white">
                                    Modul {selectedModule}: {activeModuleObj?.title}
                                </p>

                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        switchModule(selectedModule, search);
                                    }}
                                    className="flex items-center gap-2"
                                >
                                    <Label htmlFor="pretest-search" className="sr-only">
                                        Cari teks soal Pre-Test
                                    </Label>
                                    <Input
                                        id="pretest-search"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Cari teks soal..."
                                        className="sm:w-64"
                                    />
                                    <Button type="submit" variant="outline" size="icon" aria-label="Cari soal Pre-Test">
                                        <SearchIcon />
                                    </Button>
                                </form>
                            </div>
                        </Card>

                        {questions.length === 0 ? (
                            <EmptyState
                                icon={<ClipboardListIcon className="size-8" />}
                                title={`Belum ada soal Pre-Test pada Modul ${selectedModule}`}
                                description="Tambahkan butir soal berbentuk Pilihan Ganda atau Skala Likert (poin 0 sampai 5) untuk mengukur kondisi awal mahasiswa sebelum membuka modul ini."
                                action={
                                    <div className="flex flex-wrap justify-center gap-2">
                                        <Button variant="outline" size="sm" onClick={() => setImportOpen(true)}>
                                            <UploadIcon />
                                            Unggah Soal Excel
                                        </Button>
                                        <Button size="sm" onClick={openCreate}>
                                            <PlusIcon />
                                            Tambah Soal Pertama Modul {selectedModule}
                                        </Button>
                                    </div>
                                }
                            />
                        ) : (
                            <div className="flex flex-col gap-3">
                                {questions.map((item, idx) => (
                                    <AdminQuestionCard
                                        key={item.id}
                                        item={item}
                                        index={idx}
                                        moduleLabel={`Modul ${selectedModule}`}
                                        onEdit={openEdit}
                                        onDelete={setDeleting}
                                    />
                                ))}
                            </div>
                        )}
                    </>
                )}
            </div>

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? 'Edit Butir Soal Pre-Test' : `Tambah Soal Pre-Test Modul ${form.data.module_target}`}
                        </DialogTitle>
                        <DialogDescription>
                            Pilih modul dan bentuk soal (Pilihan Ganda atau Skala Likert poin 0 sampai 5), lalu lengkapi pertanyaan dan opsinya.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="flex flex-col gap-3.5">
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="pq-mod">Modul Sasaran *</Label>
                            <Select
                                id="pq-mod"
                                name="module_target"
                                required
                                value={form.data.module_target}
                                onChange={(e) => form.setData('module_target', e.target.value)}
                            >
                                {modules.map((m) => (
                                    <option key={m.id} value={m.module_number}>
                                        Modul {m.module_number}: {m.title}
                                    </option>
                                ))}
                            </Select>
                            <FieldError message={form.errors.module_target} />
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="pq-text">Teks Pertanyaan *</Label>
                            <Textarea
                                id="pq-text"
                                name="question_text"
                                rows={3}
                                required
                                value={form.data.question_text}
                                onChange={(e) => form.setData('question_text', e.target.value)}
                            />
                            <FieldError message={form.errors.question_text} />
                        </div>

                        <QuestionOptionsFields
                            id="pq-options"
                            answerFormat={form.data.answer_format}
                            options={form.data.options}
                            correctAnswer={form.data.correct_answer}
                            errors={form.errors}
                            onAnswerFormatChange={(nextFormat) => {
                                clearOptionErrors();
                                form.setData((data) => {
                                    const nextOptions = convertOptionsForFormat(data.options, nextFormat);
                                    return {
                                        ...data,
                                        answer_format: nextFormat,
                                        options: nextOptions,
                                        correct_answer:
                                            nextFormat === 'likert'
                                                ? ''
                                                : nextOptions.some((option) => option.label === data.correct_answer)
                                                  ? data.correct_answer
                                                  : (nextOptions[0]?.label ?? 'A'),
                                    };
                                });
                            }}
                            onOptionsChange={(options) => {
                                if (options.length !== form.data.options.length) {
                                    clearOptionErrors();
                                }
                                form.setData((data) => ({
                                    ...data,
                                    options,
                                    correct_answer:
                                        data.answer_format === 'likert'
                                            ? ''
                                            : options.some((option) => option.label === data.correct_answer)
                                              ? data.correct_answer
                                              : '',
                                }));
                            }}
                            onCorrectAnswerChange={(answer) => form.setData('correct_answer', answer)}
                        />

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="pq-exp">Pembahasan Ilmiah (Opsional)</Label>
                            <Textarea
                                id="pq-exp"
                                name="explanation"
                                rows={2}
                                value={form.data.explanation}
                                onChange={(e) => form.setData('explanation', e.target.value)}
                            />
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Menyimpan...' : 'Simpan Soal Pre-Test'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <BulkQuestionImportDialog
                open={importOpen}
                onOpenChange={setImportOpen}
                mode="pretest"
                importUrl="/admin/pretest-questions/import"
                templateUrl="/admin/pretest-questions/template"
                defaultModuleTarget={selectedModule}
            />

            <DeleteQuestionDialog
                question={deleting}
                deleting={busyDelete}
                label="Pre-Test"
                onClose={() => setDeleting(null)}
                onConfirm={confirmDelete}
            />
        </AppLayout>
    );
}
