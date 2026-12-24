import { Head, Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { EvaluationQuestionCard } from '@/components/evaluation/EvaluationQuestionCard';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { ProgressBar } from '@/components/ui/progress-bar';
import { formatDateId } from '@/constants/akademik';
import { BookOpenIcon, ChevronLeftIcon, ClipboardListIcon } from '@/icons';
import AppLayout from '@/layouts/AppLayout';
import type { PretestStatus, TestQuestionItem } from '@/types/sikera';

interface PretestPageProps {
    pretestStatus: PretestStatus;
    questions: TestQuestionItem[];
    firstModule: {
        id: number;
        module_number: number;
        title: string;
    } | null;
    justSubmittedPretest?: {
        score: number;
        correct_count: number;
        total_questions: number;
    } | null;
}

export default function Pretest({
    pretestStatus,
    questions,
    firstModule,
    justSubmittedPretest,
}: PretestPageProps) {
    const [clientError, setClientError] = useState<string | null>(null);
    const form = useForm<{ answers: Record<string, string> }>({
        answers: {},
    });

    const answeredCount = Object.keys(form.data.answers).length;
    const total = questions.length;
    const pct = total > 0 ? Math.round((answeredCount / total) * 100) : 0;

    const selectOption = (questionId: number, label: string) => {
        setClientError(null);
        form.setData('answers', {
            ...form.data.answers,
            [String(questionId)]: label,
        });
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        if (answeredCount < total) {
            setClientError(`Mohon jawab seluruh pertanyaan (${answeredCount} dari ${total} terjawab) sebelum mengirim Pre-Test.`);
            return;
        }
        form.post('/pretest');
    };

    return (
        <AppLayout
            title="Pre-Test Awal"
            actions={
                <Link href="/modules" className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                    <ChevronLeftIcon />
                    Katalog Modul
                </Link>
            }
        >
            <Head title="Pre-Test Awal" />

            <div className="mx-auto flex max-w-3xl flex-col gap-6">
                {pretestStatus.state === 'completed' ? (
                    <Card className="border-emerald-200 dark:border-emerald-800">
                        <CardHeader>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <Badge color="success">Pre-Test Selesai</Badge>
                                {pretestStatus.submitted_at && (
                                    <span className="text-xs text-slate-600 dark:text-slate-300">
                                        Dikirim {formatDateId(pretestStatus.submitted_at, true)}
                                    </span>
                                )}
                            </div>
                            <CardTitle className="mt-1 text-xl">Pre-Test Awal Telah Diselesaikan</CardTitle>
                            <CardDescription>
                                Pre-Test hanya dapat dikerjakan satu kali. {firstModule ? `Modul ${firstModule.module_number} (${firstModule.title})` : 'Modul pertama'} kini terbuka, dan modul selanjutnya akan terbuka otomatis setelah modul sebelumnya selesai.
                            </CardDescription>
                        </CardHeader>

                        <CardContent className="flex flex-col gap-5">
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div className="rounded-xl border border-teal-200 bg-teal-50 p-4 text-center dark:border-teal-800 dark:bg-teal-950/60">
                                    <p className="text-xs font-medium text-teal-800 dark:text-teal-200">Nilai Pre-Test Anda</p>
                                    <p className="mt-1 text-3xl font-bold tabular-nums text-teal-950 dark:text-teal-100">
                                        {pretestStatus.score !== null ? `${pretestStatus.score}/100` : 'Tercatat'}
                                    </p>
                                    {justSubmittedPretest && (
                                        <p className="mt-1 text-xs text-slate-700 dark:text-slate-200">
                                            {justSubmittedPretest.correct_count} dari {justSubmittedPretest.total_questions} butir skor penuh
                                        </p>
                                    )}
                                </div>

                                <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 text-center dark:border-slate-700 dark:bg-slate-900">
                                    <p className="text-xs font-medium text-slate-600 dark:text-slate-300">Langkah Berikutnya</p>
                                    <p className="mt-1 text-sm font-bold text-slate-900 dark:text-white">
                                        {firstModule
                                            ? `Pelajari Modul ${firstModule.module_number}`
                                            : 'Buka Katalog Modul'}
                                    </p>
                                    <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                        Selesaikan seluruh subbab secara berurutan agar countdown Post-Test aktif.
                                    </p>
                                </div>
                            </div>

                            <div className="flex flex-wrap justify-end gap-2">
                                <Link href="/mahasiswa/dashboard" className={buttonVariants({ variant: 'outline' })}>
                                    Kembali ke Menu Utama
                                </Link>
                                <Link
                                    href={firstModule ? `/modules/${firstModule.id}` : '/modules'}
                                    className={buttonVariants({ variant: 'default' })}
                                >
                                    <BookOpenIcon />
                                    {firstModule ? `Buka Modul ${firstModule.module_number}` : 'Buka Katalog Modul'}
                                </Link>
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        <Card>
                            <CardHeader>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge color="primary">
                                        <ClipboardListIcon className="size-3.5" />
                                        Evaluasi Awal (1x Pengerjaan)
                                    </Badge>
                                    <Badge color="gray">{total} Butir Soal</Badge>
                                </div>
                                <CardTitle className="mt-1 text-xl">Kuesioner Pre-Test SIKERA</CardTitle>
                                <CardDescription>
                                    Pre-Test hanya dikerjakan satu kali sebelum Anda membuka Modul 1. Setelah seluruh modul selesai secara berurutan, hitung mundur Post-Test akhir akan dimulai.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="flex flex-col gap-1.5">
                                    <div className="flex justify-between text-xs font-semibold text-slate-700 dark:text-slate-200">
                                        <span>
                                            Terjawab {answeredCount} dari {total} soal
                                        </span>
                                        <span>{pct}%</span>
                                    </div>
                                    <ProgressBar value={pct} label="Progres pengisian Pre-Test awal" />
                                </div>
                            </CardContent>
                        </Card>

                        {(clientError || form.errors.answers) && (
                            <Alert variant="destructive">
                                <AlertDescription>{clientError || form.errors.answers}</AlertDescription>
                            </Alert>
                        )}

                        {questions.length === 0 ? (
                            <EmptyState
                                title="Belum ada soal Pre-Test"
                                description="Pengelola belum menambahkan butir soal pada bank soal Pre-Test umum."
                            />
                        ) : (
                            <form onSubmit={handleSubmit} className="flex flex-col gap-4">
                                {questions.map((q, index) => (
                                    <EvaluationQuestionCard
                                        key={q.id}
                                        question={q}
                                        index={index}
                                        selectedAnswer={form.data.answers[String(q.id)]}
                                        onSelect={selectOption}
                                    />
                                ))}

                                <div className="flex justify-end pt-2">
                                    <Button type="submit" size="lg" disabled={form.processing}>
                                        {form.processing ? 'Menyimpan jawaban...' : 'Kirim Pre-Test & Buka Modul 1'}
                                    </Button>
                                </div>
                            </form>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
