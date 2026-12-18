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
import { Textarea } from '@/components/ui/textarea';
import { ClipboardCheckIcon, DownloadIcon, PlusIcon, SearchIcon, UploadIcon } from '@/icons';
import AppLayout from '@/layouts/AppLayout';

interface AdminPosttestProps {
    searchQuery: string;
    questions: AdminQuestionRow[];
    totalPosttestQuestions: number;
}

export default function Index({ searchQuery, questions, totalPosttestQuestions }: AdminPosttestProps) {
    const [search, setSearch] = useState(searchQuery);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [importOpen, setImportOpen] = useState(false);
    const [editing, setEditing] = useState<AdminQuestionRow | null>(null);
    const [deleting, setDeleting] = useState<AdminQuestionRow | null>(null);
    const [busyDelete, setBusyDelete] = useState(false);

    const form = useForm({
        answer_format: 'multiple_choice' as QuestionAnswerFormat,
        question_text: '',
        options: defaultQuestionOptions(),
        correct_answer: 'A',
        explanation: '',
    });

    const applySearch = (nextSearch = search) => {
        router.get(
            '/admin/posttest-questions',
            nextSearch.trim() ? { q: nextSearch.trim() } : {},
            { preserveState: true, preserveScroll: true },
        );
    };

    const openCreate = () => {
        setEditing(null);
        form.clearErrors();
        form.setData({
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
            form.put(`/admin/posttest-questions/${editing.id}`, {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });
        } else {
            form.post('/admin/posttest-questions', {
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
        router.delete(`/admin/posttest-questions/${deleting.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setBusyDelete(false);
                setDeleting(null);
            },
        });
    };

    return (
        <AppLayout
            title="Kelola Bank Soal Post-Test Akhir"
            actions={
                <div className="flex flex-wrap gap-2">
                    <Link href="/admin/pretest-questions" className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                        Ke Kelola Pre-Test
                    </Link>
                    <a
                        href="/admin/posttest-questions/template"
                        className={buttonVariants({ variant: 'outline', size: 'sm' })}
                    >
                        <DownloadIcon />
                        Template Post-Test
                    </a>
                    <Button variant="outline" size="sm" onClick={() => setImportOpen(true)}>
                        <UploadIcon />
                        Unggah Soal Excel
                    </Button>
                    <Button size="sm" onClick={openCreate}>
                        <PlusIcon />
                        Tambah Soal Post-Test
                    </Button>
                </div>
            }
        >
            <Head title="Kelola Soal Post-Test" />

            <div className="flex flex-col gap-5">
                <Card size="sm" className="flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex items-center gap-2">
                            <Badge color="primary">Bank Soal Umum</Badge>
                            <Badge color="gray">{totalPosttestQuestions} Butir Soal</Badge>
                        </div>
                        <p className="mt-1.5 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                            Soal Post-Test bersifat umum tanpa pengelompokan modul, terbuka otomatis 3 hari setelah mahasiswa menyelesaikan seluruh modul, dan digunakan untuk menghitung skor N-Gain total.
                        </p>
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applySearch(search);
                        }}
                        className="flex shrink-0 items-center gap-2"
                    >
                        <Label htmlFor="posttest-search" className="sr-only">
                            Cari teks soal Post-Test
                        </Label>
                        <Input
                            id="posttest-search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari teks soal..."
                            className="sm:w-64"
                        />
                        <Button type="submit" variant="outline" size="icon" aria-label="Cari soal Post-Test">
                            <SearchIcon />
                        </Button>
                    </form>
                </Card>

                {questions.length === 0 ? (
                    <EmptyState
                        icon={<ClipboardCheckIcon className="size-8" />}
                        title="Belum ada soal Post-Test umum"
                        description="Tambahkan butir soal evaluasi akhir berbentuk Pilihan Ganda atau Skala Likert (poin 0 sampai 5) yang dikerjakan responden setelah masa retensi 3 hari."
                        action={
                            <div className="flex flex-wrap justify-center gap-2">
                                <Button variant="outline" size="sm" onClick={() => setImportOpen(true)}>
                                    <UploadIcon />
                                    Unggah Soal Excel
                                </Button>
                                <Button size="sm" onClick={openCreate}>
                                    <PlusIcon />
                                    Tambah Soal Post-Test Pertama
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
                                moduleLabel="Post-Test Umum"
                                onEdit={openEdit}
                                onDelete={setDeleting}
                            />
                        ))}
                    </div>
                )}
            </div>

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? 'Edit Butir Soal Post-Test' : 'Tambah Soal Post-Test Umum'}
                        </DialogTitle>
                        <DialogDescription>
                            Pilih bentuk soal (Pilihan Ganda atau Skala Likert poin 0 sampai 5), lalu isi pertanyaan beserta pilihannya.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="flex flex-col gap-3.5">
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="poq-text">Teks Pertanyaan *</Label>
                            <Textarea
                                id="poq-text"
                                name="question_text"
                                rows={3}
                                required
                                value={form.data.question_text}
                                onChange={(e) => form.setData('question_text', e.target.value)}
                            />
                            <FieldError message={form.errors.question_text} />
                        </div>

                        <QuestionOptionsFields
                            id="poq-options"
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
                            <Label htmlFor="poq-exp">Pembahasan Ilmiah (Opsional)</Label>
                            <Textarea
                                id="poq-exp"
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
                                {form.processing ? 'Menyimpan...' : 'Simpan Soal Post-Test'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <BulkQuestionImportDialog
                open={importOpen}
                onOpenChange={setImportOpen}
                mode="posttest"
                importUrl="/admin/posttest-questions/import"
                templateUrl="/admin/posttest-questions/template"
            />

            <DeleteQuestionDialog
                question={deleting}
                deleting={busyDelete}
                label="Post-Test"
                onClose={() => setDeleting(null)}
                onConfirm={confirmDelete}
            />
        </AppLayout>
    );
}
