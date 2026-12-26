import { Head, Link, useForm } from '@inertiajs/react';
import { lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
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
import { FieldError } from '@/components/ui/field-error';
import { Skeleton } from '@/components/ui/skeleton';
import { formatDateId } from '@/constants/akademik';
import { ChevronLeftIcon, ChevronRightIcon, DownloadIcon } from '@/icons';
import AppLayout from '@/layouts/AppLayout';
import type { PosttestGate } from '@/types/sikera';
import { cn } from '@/utils';

const PdfFlipbookViewer = lazy(() => import('@/components/flipbook/PdfFlipbookViewer'));

type QuizPosition = 'start' | 'middle' | 'end';

interface QuizOption {
    label: string;
    text: string;
}

interface StudentQuizQuestion {
    id: number;
    question_text: string;
    options: QuizOption[];
}

interface StudentQuizResult {
    correct_answers: number;
    total_questions: number;
    score: number;
    results: {
        question_id: number;
        selected_answer: string;
        correct_answer: string;
        is_correct: boolean;
        explanation: string | null;
    }[];
}

function isStudentQuizResult(value: unknown): value is StudentQuizResult {
    if (typeof value !== 'object' || value === null) {
        return false;
    }

    return 'correct_answers' in value
        && typeof value.correct_answers === 'number'
        && 'total_questions' in value
        && typeof value.total_questions === 'number'
        && 'score' in value
        && typeof value.score === 'number'
        && 'results' in value
        && Array.isArray(value.results);
}

interface TopicNavItem {
    id: number;
    topic_code: string;
    title: string;
}

interface TopicVideoItem {
    id: number;
    position: QuizPosition;
    youtube_video_id: string;
    description: string | null;
    order_index: number;
}

function formatPositionPhrase(position: QuizPosition): string {
    return position === 'start'
        ? 'awal materi'
        : position === 'middle'
            ? 'tengah materi'
            : 'akhir materi';
}

function formatPositionShort(position: QuizPosition): string {
    return position === 'start'
        ? 'Awal'
        : position === 'middle'
            ? 'Tengah'
            : 'Akhir';
}

interface ModuleTopicPageProps {
    module: {
        id: number;
        module_number: number;
        title: string;
    };
    topic: {
        id: number;
        topic_code: string;
        title: string;
        pdf_original_name: string | null;
        pdf_size_label: string | null;
        pdf_version?: string;
        content_html: string | null;
    };
    video: TopicVideoItem | null;
    videos?: TopicVideoItem[];
    quiz: {
        position: QuizPosition;
        questions: StudentQuizQuestion[];
    } | null;
    latestQuizAttempt: {
        score: number;
        correct_answers: number;
        total_questions: number;
    } | null;
    quizResult: StudentQuizResult | null;
    allTopics: TopicNavItem[];
    prevTopic: TopicNavItem | null;
    nextTopic: TopicNavItem | null;
    nextModule?: {
        id: number;
        module_number: number;
        title: string;
    } | null;
    hasPdfFile: boolean;
    pdfUrl: string | null;
    posttestGate: PosttestGate;
}

export default function Topic({
    module,
    topic,
    allTopics,
    prevTopic,
    nextTopic,
    nextModule,
    hasPdfFile,
    pdfUrl,
    video,
    videos,
    quiz,
    latestQuizAttempt,
    quizResult: initialQuizResult,
    posttestGate,
}: ModuleTopicPageProps) {
    const topicVideos = useMemo<TopicVideoItem[]>(() => {
        if (videos && videos.length > 0) {
            return videos;
        }
        if (video) {
            return [video];
        }
        return [];
    }, [video, videos]);

    const quizForm = useForm<{ answers: Record<string, string> }>({ answers: {} });
    const [reachedVideoIds, setReachedVideoIds] = useState<number[]>([]);
    const [activeVideoId, setActiveVideoId] = useState<number | null>(null);
    const [videoOpen, setVideoOpen] = useState(false);
    const [videoLoaded, setVideoLoaded] = useState(false);
    const [videoLoadSlow, setVideoLoadSlow] = useState(false);
    const [quizReached, setQuizReached] = useState(false);
    const [quizOpen, setQuizOpen] = useState(false);
    const [lastQuizResult, setLastQuizResult] = useState<StudentQuizResult | null>(initialQuizResult);
    const [quizResultError, setQuizResultError] = useState<string | null>(null);
    const wasAutoOpened = useRef(false);
    const autoOpenedVideoIds = useRef<Set<number>>(new Set());

    useEffect(() => {
        setReachedVideoIds([]);
        setActiveVideoId(null);
        setVideoOpen(false);
        setVideoLoaded(false);
        setVideoLoadSlow(false);
        setQuizReached(false);
        setQuizOpen(false);
        setLastQuizResult(initialQuizResult);
        setQuizResultError(null);
        wasAutoOpened.current = false;
        autoOpenedVideoIds.current = new Set();
    }, [initialQuizResult, topic.id]);

    const reachedVideos = useMemo(
        () => topicVideos.filter((item) => reachedVideoIds.includes(item.id)),
        [reachedVideoIds, topicVideos],
    );

    const activeVideo = useMemo(
        () => reachedVideos.find((item) => item.id === activeVideoId)
            ?? topicVideos.find((item) => item.id === activeVideoId)
            ?? reachedVideos[0]
            ?? null,
        [activeVideoId, reachedVideos, topicVideos],
    );

    const activeVideoIndex = useMemo(
        () => (activeVideo ? reachedVideos.findIndex((item) => item.id === activeVideo.id) : -1),
        [activeVideo, reachedVideos],
    );

    const handleVideoOpenChange = useCallback((open: boolean) => {
        setVideoOpen(open);
        setVideoLoaded(false);
        setVideoLoadSlow(false);
    }, []);

    const openVideoModal = useCallback((targetVideoId: number) => {
        setActiveVideoId(targetVideoId);
        setVideoOpen(true);
        setVideoLoaded(false);
        setVideoLoadSlow(false);
    }, []);

    const selectModalVideo = useCallback((targetVideoId: number) => {
        if (targetVideoId === activeVideoId) {
            return;
        }
        setActiveVideoId(targetVideoId);
        setVideoLoaded(false);
        setVideoLoadSlow(false);
    }, [activeVideoId]);

    useEffect(() => {
        if (!videoOpen || videoLoaded) {
            return;
        }

        const timer = window.setTimeout(() => {
            setVideoLoadSlow(true);
        }, 8000);

        return () => window.clearTimeout(timer);
    }, [activeVideoId, videoLoaded, videoOpen]);

    const handleVisiblePagesChange = useCallback((firstPage: number, lastPage: number, totalPages: number) => {
        if (totalPages < 1) {
            return;
        }

        const isPositionVisible = (position: QuizPosition): boolean => {
            const targetPage = position === 'start'
                ? 1
                : position === 'middle'
                    ? Math.ceil(totalPages / 2)
                    : totalPages;

            return targetPage >= firstPage && targetPage <= lastPage;
        };

        let quizAutoOpening = false;
        if (quiz && isPositionVisible(quiz.position)) {
            setQuizReached(true);
            if (!wasAutoOpened.current) {
                wasAutoOpened.current = true;
                if (!latestQuizAttempt) {
                    setQuizOpen(true);
                    quizAutoOpening = true;
                }
            }
        }

        const visibleVideos = topicVideos.filter((item) => isPositionVisible(item.position));
        if (visibleVideos.length > 0) {
            const visibleIds = visibleVideos.map((item) => item.id);
            setReachedVideoIds((prev) => {
                const nextSet = new Set(prev);
                let changed = false;
                for (const id of visibleIds) {
                    if (!nextSet.has(id)) {
                        nextSet.add(id);
                        changed = true;
                    }
                }
                return changed ? Array.from(nextSet) : prev;
            });

            const unopenedVisibleVideos = visibleVideos.filter((item) => !autoOpenedVideoIds.current.has(item.id));
            if (unopenedVisibleVideos.length > 0) {
                for (const item of unopenedVisibleVideos) {
                    autoOpenedVideoIds.current.add(item.id);
                }
                if (!quizAutoOpening) {
                    openVideoModal(unopenedVisibleVideos[0].id);
                }
            }
        }
    }, [latestQuizAttempt, openVideoModal, quiz, topicVideos]);

    const submitQuiz = (event: FormEvent) => {
        event.preventDefault();
        quizForm.post(`/modules/${module.id}/topic/${topic.id}/quiz`, {
            preserveScroll: true,
            onSuccess: (page) => {
                const result = page.props.quizResult;
                if (isStudentQuizResult(result)) {
                    setLastQuizResult(result);
                    setQuizResultError(null);
                    quizForm.reset();
                } else {
                    setQuizResultError('Jawaban tersimpan, tetapi hasil kuis belum dapat dimuat. Silakan muat ulang halaman.');
                }
            },
        });
    };

    const openQuiz = () => {
        setQuizResultError(null);
        setQuizOpen(true);
    };

    const positionLabel = quiz?.position ? formatPositionPhrase(quiz.position) : 'akhir materi';

    return (
        <AppLayout
            title={`Subbab ${topic.topic_code}: ${topic.title}`}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Link href={`/modules/${module.id}`} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                        <ChevronLeftIcon />
                        Daftar Subbab Modul {module.module_number}
                    </Link>
                    {hasPdfFile && pdfUrl && (
                        <a
                            href={pdfUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={buttonVariants({ variant: 'outline', size: 'sm' })}
                        >
                            <DownloadIcon />
                            Buka PDF Asli
                        </a>
                    )}
                </div>
            }
        >
            <Head title={`${topic.topic_code} ${topic.title}`} />

            <div className="flex flex-col gap-6">
                <Card size="sm">
                    <CardContent className="flex flex-col gap-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge color="primary">Modul {module.module_number}</Badge>
                            <Badge color="info">Subbab {topic.topic_code}</Badge>
                            {topic.pdf_size_label && <Badge color="gray">{topic.pdf_size_label}</Badge>}
                        </div>
                        <h2 className="text-xl font-bold text-slate-900 dark:text-white">{topic.title}</h2>

                        {allTopics.length > 1 && (
                            <nav aria-label="Pindah cepat antar subbab" className="flex gap-1.5 overflow-x-auto pt-1 pb-1">
                                {allTopics.map((item) => {
                                    const current = item.id === topic.id;
                                    return (
                                        <Link
                                            key={item.id}
                                            href={`/modules/${module.id}/topic/${item.id}`}
                                            aria-current={current ? 'page' : undefined}
                                            className={cn(
                                                'inline-flex min-h-11 shrink-0 items-center rounded-lg border px-3 text-xs font-semibold transition-colors',
                                                current
                                                    ? 'border-teal-700 bg-teal-700 text-white dark:border-teal-400 dark:bg-teal-400 dark:text-slate-950'
                                                    : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700',
                                            )}
                                        >
                                            {item.topic_code}
                                        </Link>
                                    );
                                })}
                            </nav>
                        )}
                    </CardContent>
                </Card>

                {hasPdfFile && pdfUrl ? (
                    <Suspense
                        fallback={
                            <div className="flex min-h-96 flex-col items-center justify-center gap-3 rounded-xl border border-slate-200 bg-white p-8 dark:border-slate-800 dark:bg-slate-900">
                                <Skeleton className="h-6 w-56" />
                                <Skeleton className="h-80 w-full max-w-xl" />
                            </div>
                        }
                    >
                        <PdfFlipbookViewer
                            pdfUrl={pdfUrl}
                            title={topic.title}
                            downloadUrl={pdfUrl}
                            version={topic.pdf_version}
                            onVisiblePagesChange={handleVisiblePagesChange}
                        />
                    </Suspense>
                ) : topic.content_html ? (
                    <Card>
                        <CardContent>
                            <div
                                className="prose prose-slate max-w-none text-sm leading-relaxed text-slate-800 dark:prose-invert dark:text-slate-100"
                                dangerouslySetInnerHTML={{ __html: topic.content_html }}
                            />
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardContent>
                            <p className="text-sm text-slate-600 dark:text-slate-300">
                                Materi untuk subbab ini belum tersedia. Silakan hubungi pengelola modul.
                            </p>
                        </CardContent>
                    </Card>
                )}

                {reachedVideos.length === 1 && (
                    <Card className="border-teal-200 bg-teal-50/70 dark:border-teal-800 dark:bg-slate-900">
                        <CardContent className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex flex-col gap-1">
                                <h2 className="text-sm font-bold text-teal-900 dark:text-teal-100">
                                    Video materi tersedia
                                </h2>
                                <p className="text-sm text-slate-700 dark:text-slate-200">
                                    Video berada di {formatPositionPhrase(reachedVideos[0].position)}. Kamu bisa menontonnya sekarang atau membukanya kembali nanti.
                                </p>
                            </div>
                            <Button
                                variant="default"
                                onClick={() => openVideoModal(reachedVideos[0].id)}
                                className="w-full sm:w-auto"
                            >
                                Tonton video
                            </Button>
                        </CardContent>
                    </Card>
                )}

                {reachedVideos.length > 1 && (
                    <Card className="border-teal-200 bg-teal-50/70 dark:border-teal-800 dark:bg-slate-900">
                        <CardContent className="flex flex-col gap-4">
                            <div className="flex flex-col gap-1">
                                <h2 className="text-sm font-bold text-teal-900 dark:text-teal-100">
                                    {reachedVideos.length} video materi tersedia
                                </h2>
                                <p className="text-sm text-slate-700 dark:text-slate-200">
                                    Pilih video pendamping di bawah ini untuk menontonnya kembali kapan saja.
                                </p>
                            </div>

                            <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                {reachedVideos.map((item, idx) => (
                                    <div
                                        key={item.id}
                                        className="flex flex-col justify-between gap-3 rounded-lg border border-teal-200 bg-white p-3.5 dark:border-slate-700 dark:bg-slate-800/80"
                                    >
                                        <div className="flex flex-col gap-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="text-sm font-bold text-slate-900 dark:text-white">
                                                    Video {idx + 1}
                                                </span>
                                                <Badge color="info" size="sm">
                                                    {formatPositionShort(item.position)} materi
                                                </Badge>
                                            </div>
                                            {item.description && (
                                                <p className="line-clamp-2 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                                    {item.description}
                                                </p>
                                            )}
                                        </div>
                                        <Button
                                            variant="default"
                                            size="sm"
                                            onClick={() => openVideoModal(item.id)}
                                            className="w-full sm:w-auto sm:self-start"
                                        >
                                            Tonton video {idx + 1}
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {activeVideo && (
                    <Dialog open={videoOpen} onOpenChange={handleVideoOpenChange}>
                        <DialogContent className="sm:max-w-3xl">
                            <DialogHeader>
                                <DialogTitle>
                                    {reachedVideos.length > 1 && activeVideoIndex >= 0
                                        ? `Video ${activeVideoIndex + 1} dari ${reachedVideos.length}: ${topic.title}`
                                        : `Video materi: ${topic.title}`}
                                </DialogTitle>
                                <DialogDescription>
                                    Video pendamping berada di {formatPositionPhrase(activeVideo.position)}.
                                </DialogDescription>
                            </DialogHeader>

                            <div className="flex flex-col gap-4">
                                {reachedVideos.length > 1 && (
                                    <div
                                        role="group"
                                        aria-label="Pilih video materi"
                                        className="flex flex-wrap gap-2"
                                    >
                                        {reachedVideos.map((item, idx) => {
                                            const isActive = item.id === activeVideo.id;
                                            return (
                                                <button
                                                    key={item.id}
                                                    type="button"
                                                    aria-pressed={isActive}
                                                    onClick={() => selectModalVideo(item.id)}
                                                    className={cn(
                                                        'inline-flex min-h-11 items-center gap-1.5 rounded-lg border px-3 py-2 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 dark:focus-visible:outline-teal-400',
                                                        isActive
                                                            ? 'border-teal-700 bg-teal-700 text-white dark:border-teal-400 dark:bg-teal-400 dark:text-slate-950'
                                                            : 'border-control-border bg-white text-slate-800 hover:bg-slate-100 dark:border-night-control dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700',
                                                    )}
                                                >
                                                    <span>Video {idx + 1}</span>
                                                    <span className="font-normal">({formatPositionShort(item.position)})</span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}

                                {videoOpen && (
                                    <div className="relative aspect-video w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-950 dark:border-slate-700">
                                        {!videoLoaded && (
                                            <div
                                                role="status"
                                                aria-live="polite"
                                                className="absolute inset-0 flex items-center justify-center bg-slate-950 p-4 text-center text-xs font-medium text-slate-200"
                                            >
                                                Memuat pemutar video YouTube...
                                            </div>
                                        )}
                                        <iframe
                                            key={activeVideo.id}
                                            src={`https://www.youtube.com/embed/${activeVideo.youtube_video_id}`}
                                            title={
                                                reachedVideos.length > 1 && activeVideoIndex >= 0
                                                    ? `Video ${activeVideoIndex + 1} materi ${topic.title}`
                                                    : `Video materi ${topic.title}`
                                            }
                                            width={960}
                                            height={540}
                                            onLoad={() => {
                                                setVideoLoaded(true);
                                                setVideoLoadSlow(false);
                                            }}
                                            onError={() => {
                                                setVideoLoadSlow(true);
                                            }}
                                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                            allowFullScreen
                                            className="relative z-10 h-full w-full border-0"
                                        />
                                    </div>
                                )}

                                {videoLoadSlow && (
                                    <p
                                        role="status"
                                        className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs leading-relaxed text-amber-950 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-100"
                                    >
                                        Pemutar video membutuhkan waktu lebih lama atau tidak dapat dimuat pada jaringan ini. Gunakan tombol Buka di YouTube untuk menonton langsung.
                                    </p>
                                )}

                                <p className="text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                    Jika pemutar dibatasi oleh pemilik video atau tidak tampil di perangkatmu, buka langsung melalui tombol Buka di YouTube.
                                </p>

                                {activeVideo.description && (
                                    <div className="rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-900/60">
                                        <h3 className="text-xs font-semibold text-slate-700 dark:text-slate-200">
                                            Deskripsi Video
                                        </h3>
                                        <p className="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-slate-700 dark:text-slate-200">
                                            {activeVideo.description}
                                        </p>
                                    </div>
                                )}
                            </div>

                            <DialogFooter>
                                <a
                                    href={`https://www.youtube.com/watch?v=${activeVideo.youtube_video_id}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className={cn(buttonVariants({ variant: 'outline' }), 'sm:mr-auto')}
                                >
                                    Buka di YouTube
                                </a>
                                {reachedVideos.length > 1 && activeVideoIndex > 0 && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => selectModalVideo(reachedVideos[activeVideoIndex - 1].id)}
                                    >
                                        Video sebelumnya
                                    </Button>
                                )}
                                {reachedVideos.length > 1 && activeVideoIndex >= 0 && activeVideoIndex < reachedVideos.length - 1 && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => selectModalVideo(reachedVideos[activeVideoIndex + 1].id)}
                                    >
                                        Video berikutnya
                                    </Button>
                                )}
                                <Button type="button" variant="default" onClick={() => handleVideoOpenChange(false)}>
                                    Tutup
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>
                )}

                {quiz && quizReached && (
                    <Card className="border-pine-200 bg-parchment dark:border-pine-800 dark:bg-slate-900">
                        <CardContent className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex flex-col gap-1">
                                <h2 className="text-sm font-bold text-pine-900 dark:text-pine-100">
                                    Kuis singkat tersedia
                                </h2>
                                <p className="text-sm text-slate-700 dark:text-slate-200">
                                    Kuis berada di {positionLabel}. Kamu bisa mengerjakannya sekarang atau membukanya kembali nanti.
                                </p>
                                {latestQuizAttempt && (
                                    <p className="text-xs font-medium text-slate-600 dark:text-slate-300">
                                        Percobaan terakhir: {latestQuizAttempt.correct_answers}/{latestQuizAttempt.total_questions} benar · Nilai {latestQuizAttempt.score}
                                    </p>
                                )}
                            </div>
                            <Button variant="pine" onClick={openQuiz} className="w-full sm:w-auto">
                                {latestQuizAttempt ? 'Kerjakan kuis lagi' : 'Mulai kuis'}
                            </Button>
                        </CardContent>
                    </Card>
                )}

                {quiz && (
                    <Dialog open={quizOpen} onOpenChange={setQuizOpen}>
                        <DialogContent className="sm:max-w-2xl">
                            <DialogHeader>
                                <DialogTitle>Kuis singkat: {topic.title}</DialogTitle>
                                <DialogDescription>
                                    Jawab semua soal. Percobaan ini tidak mengubah progres penyelesaian materi.
                                </DialogDescription>
                            </DialogHeader>

                            {lastQuizResult ? (
                                <div className="flex flex-col gap-4">
                                    <div className="rounded-xl border border-pine-200 bg-pine-50 p-4 dark:border-pine-800 dark:bg-pine-950/40">
                                        <p className="text-sm font-semibold text-pine-900 dark:text-pine-100">
                                            {lastQuizResult.correct_answers} dari {lastQuizResult.total_questions} jawaban benar
                                        </p>
                                        <p className="mt-1 text-2xl font-bold text-pine-800 dark:text-pine-200">
                                            Nilai {lastQuizResult.score}
                                        </p>
                                    </div>

                                    <div className="flex flex-col gap-3">
                                        {lastQuizResult.results.map((result, index) => {
                                            const question = quiz.questions.find((item) => item.id === result.question_id);
                                            const selectedOption = question?.options.find((option) => option.label === result.selected_answer);
                                            const correctOption = question?.options.find((option) => option.label === result.correct_answer);

                                            return (
                                                <section
                                                    key={result.question_id}
                                                    className="rounded-lg border border-slate-200 p-3 dark:border-slate-700"
                                                >
                                                    <h3 className="text-sm font-semibold text-slate-900 dark:text-white">
                                                        {index + 1}. {question?.question_text}
                                                    </h3>
                                                    <p className="mt-2 text-xs text-slate-700 dark:text-slate-200">
                                                        Jawabanmu: {result.selected_answer}{selectedOption ? `. ${selectedOption.text}` : ''}
                                                    </p>
                                                    {!result.is_correct && (
                                                        <p className="mt-1 text-xs font-semibold text-pine-800 dark:text-pine-200">
                                                            Jawaban benar: {result.correct_answer}{correctOption ? `. ${correctOption.text}` : ''}
                                                        </p>
                                                    )}
                                                    {result.explanation && (
                                                        <p className="mt-2 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                                            {result.explanation}
                                                        </p>
                                                    )}
                                                </section>
                                            );
                                        })}
                                    </div>

                                    <DialogFooter>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => {
                                                setLastQuizResult(null);
                                                setQuizResultError(null);
                                                quizForm.reset();
                                            }}
                                        >
                                            Kerjakan ulang
                                        </Button>
                                        <Button type="button" variant="pine" onClick={() => setQuizOpen(false)}>
                                            Tutup
                                        </Button>
                                    </DialogFooter>
                                </div>
                            ) : quiz.questions.length === 0 ? (
                                <p role="status" className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                                    Soal kuis belum tersedia. Silakan hubungi pengelola materi.
                                </p>
                            ) : (
                                <form onSubmit={submitQuiz} className="flex flex-col gap-4">
                                    <FieldError message={quizForm.errors.answers} />
                                    {quiz.questions.map((question, questionIndex) => (
                                        <fieldset
                                            key={question.id}
                                            className="flex flex-col gap-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700"
                                        >
                                            <legend className="px-1 text-sm font-semibold text-slate-900 dark:text-white">
                                                {questionIndex + 1}. {question.question_text}
                                            </legend>
                                            <div className="flex flex-col gap-1">
                                                {question.options.map((option) => {
                                                    const inputId = `quiz-${question.id}-${option.label}`;
                                                    const fieldError = quizForm.errors[`answers.${question.id}`];

                                                    return (
                                                        <label
                                                            key={option.label}
                                                            htmlFor={inputId}
                                                            className="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-transparent px-3 py-2 text-sm text-slate-800 transition-colors hover:border-pine-200 hover:bg-pine-50 focus-within:outline-2 focus-within:outline-pine-700 dark:text-slate-100 dark:hover:border-pine-800 dark:hover:bg-pine-950/40 dark:focus-within:outline-pine-300"
                                                        >
                                                            <input
                                                                id={inputId}
                                                                type="radio"
                                                                name={`answers.${question.id}`}
                                                                value={option.label}
                                                                checked={quizForm.data.answers[String(question.id)] === option.label}
                                                                required
                                                                aria-describedby={fieldError ? `quiz-answer-error-${question.id}` : undefined}
                                                                onChange={() => {
                                                                    quizForm.setData('answers', {
                                                                        ...quizForm.data.answers,
                                                                        [String(question.id)]: option.label,
                                                                    });
                                                                    quizForm.clearErrors('answers', `answers.${question.id}`);
                                                                }}
                                                                className="mt-1 size-4 shrink-0 accent-pine-700"
                                                            />
                                                            <span>
                                                                <span className="font-bold">{option.label}.</span>{' '}
                                                                {option.text}
                                                            </span>
                                                        </label>
                                                    );
                                                })}
                                                <FieldError
                                                    id={`quiz-answer-error-${question.id}`}
                                                    message={quizForm.errors[`answers.${question.id}`]}
                                                />
                                            </div>
                                        </fieldset>
                                    ))}

                                    {quizResultError && (
                                        <p role="alert" className="text-sm font-medium text-rose-700 dark:text-rose-300">
                                            {quizResultError}
                                        </p>
                                    )}

                                    <DialogFooter>
                                        <Button type="button" variant="outline" onClick={() => setQuizOpen(false)}>
                                            Nanti
                                        </Button>
                                        <Button type="submit" variant="pine" disabled={quizForm.processing}>
                                            {quizForm.processing ? 'Memeriksa jawaban...' : 'Kirim jawaban'}
                                        </Button>
                                    </DialogFooter>
                                </form>
                            )}
                        </DialogContent>
                    </Dialog>
                )}

                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    {prevTopic ? (
                        <Link
                            href={`/modules/${module.id}/topic/${prevTopic.id}`}
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            <ChevronLeftIcon />
                            Subbab {prevTopic.topic_code}
                        </Link>
                    ) : (
                        <span />
                    )}

                    {nextTopic ? (
                        <Link
                            href={`/modules/${module.id}/topic/${nextTopic.id}`}
                            className={buttonVariants({ variant: 'default' })}
                        >
                            Lanjut Subbab {nextTopic.topic_code}
                            <ChevronRightIcon />
                        </Link>
                    ) : posttestGate.all_modules_completed ? (
                        <Link href="/posttest" className={buttonVariants({ variant: 'default' })}>
                            {posttestGate.is_posttest_unlocked
                                ? 'Lanjut ke Post-Test Akhir'
                                : `Status Post-Test (${formatDateId(posttestGate.posttest_available_at)})`}
                            <ChevronRightIcon />
                        </Link>
                    ) : nextModule ? (
                        <Link href={`/modules/${nextModule.id}`} className={buttonVariants({ variant: 'default' })}>
                            Lanjut Modul {nextModule.module_number}
                            <ChevronRightIcon />
                        </Link>
                    ) : (
                        <Link href="/modules" className={buttonVariants({ variant: 'default' })}>
                            Kembali ke Katalog Modul
                            <ChevronRightIcon />
                        </Link>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
