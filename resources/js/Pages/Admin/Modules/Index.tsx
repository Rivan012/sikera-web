import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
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
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import {
    ArrowDownIcon,
    ArrowUpIcon,
    BookOpenIcon,
    DownloadIcon,
    GripVerticalIcon,
    ListOrderedIcon,
    PencilIcon,
    PlusIcon,
    TrashBinIcon,
    UploadIcon,
} from '@/icons';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/utils';

interface AdminTopicItem {
    id: number;
    topic_code: string;
    title: string;
    order_index: number;
    youtube_video_id: string | null;
    material_description: string | null;
    has_pdf: boolean;
    pdf_original_name: string | null;
    pdf_size_label: string | null;
    quiz: {
        position: QuizPosition;
        questions: QuizQuestionForm[];
    } | null;
}

type QuizPosition = 'start' | 'middle' | 'end';

interface QuizOptionForm {
    label: string;
    text: string;
}

interface QuizQuestionForm {
    question_text: string;
    options: QuizOptionForm[];
    correct_answer: string;
    explanation: string;
}

interface AdminModuleRow {
    id: number;
    module_number: number;
    title: string;
    subtitle: string | null;
    description: string | null;
    banner_image: string;
    raw_banner_image: string | null;
    estimated_time: string | number | null;
    topics: AdminTopicItem[];
}

interface AdminModulesProps {
    modules: AdminModuleRow[];
    totalTopics: number;
    pdfTopicsCount: number;
    nextModuleNumber: number;
}

const BANNER_THEMES = [
    { value: 'teal', label: 'Hijau Teal Akademik' },
    { value: 'emerald', label: 'Hijau Emerald' },
    { value: 'amber', label: 'Kuning Ochre' },
    { value: 'rose', label: 'Merah Terakota' },
    { value: 'indigo', label: 'Biru Indigo' },
] as const;

type MaterialType = 'pdf' | 'video';

const createEmptyQuizQuestion = (): QuizQuestionForm => ({
    question_text: '',
    options: [
        { label: 'A', text: '' },
        { label: 'B', text: '' },
        { label: 'C', text: '' },
        { label: 'D', text: '' },
    ],
    correct_answer: 'A',
    explanation: '',
});

function selectedMaterial<T extends { material_type: MaterialType; youtube_video_id: string; material_description: string; pdf_file: File | null }>(data: T): T {
    return {
        ...data,
        pdf_file: data.material_type === 'pdf' ? data.pdf_file : null,
        youtube_video_id: data.material_type === 'video' ? data.youtube_video_id : '',
        material_description: data.material_type === 'video' ? data.material_description : '',
    };
}

interface MaterialUploadProps {
    id: string;
    type: MaterialType;
    layout?: 'grid' | 'stack';
    pdfRequired: boolean;
    youtubeUrl: string;
    description: string;
    error?: string;
    descriptionError?: string;
    onTypeChange: (type: MaterialType) => void;
    onPdfChange: (file: File | null) => void;
    onYoutubeUrlChange: (url: string) => void;
    onDescriptionChange: (description: string) => void;
}

function MaterialUpload({
    id,
    type,
    layout = 'stack',
    pdfRequired,
    youtubeUrl,
    description,
    error,
    descriptionError,
    onTypeChange,
    onPdfChange,
    onYoutubeUrlChange,
    onDescriptionChange,
}: MaterialUploadProps) {
    const [descriptionExpanded, setDescriptionExpanded] = useState(() => Boolean(description.trim() || descriptionError));
    const focusTarget = useRef<string | null>(null);
    const descriptionInputId = `${id}-description`;
    const addDescriptionBtnId = `${id}-add-description`;
    const showDescriptionField = descriptionExpanded || Boolean(description.trim() || descriptionError);

    useEffect(() => {
        if (focusTarget.current) {
            document.getElementById(focusTarget.current)?.focus();
            focusTarget.current = null;
        }
    }, [showDescriptionField]);

    const handleAddDescription = () => {
        focusTarget.current = descriptionInputId;
        setDescriptionExpanded(true);
    };

    const handleRemoveDescription = () => {
        focusTarget.current = addDescriptionBtnId;
        onDescriptionChange('');
        setDescriptionExpanded(false);
    };

    return (
        <div className="flex flex-col gap-3">
            <div className={layout === 'grid' ? 'grid grid-cols-1 gap-3 sm:grid-cols-2' : 'flex flex-col gap-3'}>
                <div className="flex flex-col gap-1">
                    <Label htmlFor={id + '-type'}>Jenis Materi</Label>
                    <Select
                        id={id + '-type'}
                        value={type}
                        onChange={(event) => onTypeChange(event.target.value === 'video' ? 'video' : 'pdf')}
                    >
                        <option value="pdf">PDF</option>
                        <option value="video">Video YouTube</option>
                    </Select>
                </div>
                <div className="flex flex-col gap-1">
                    {type === 'pdf' ? (
                        <>
                            <Label htmlFor={id + '-pdf'}>Berkas PDF (Maks 20 MB){pdfRequired ? ' *' : ''}</Label>
                            <Input
                                key="pdf"
                                id={id + '-pdf'}
                                name="pdf_file"
                                type="file"
                                accept="application/pdf,.pdf"
                                required={pdfRequired}
                                aria-invalid={Boolean(error)}
                                aria-describedby={error ? id + '-error' : undefined}
                                onChange={(event) => onPdfChange(event.target.files?.[0] ?? null)}
                            />
                        </>
                    ) : (
                        <>
                            <Label htmlFor={id + '-youtube'}>Tautan Video YouTube *</Label>
                            <Input
                                key="youtube"
                                id={id + '-youtube'}
                                name="youtube_video_id"
                                type="url"
                                required
                                value={youtubeUrl}
                                aria-invalid={Boolean(error)}
                                aria-describedby={error ? id + '-error' : undefined}
                                onChange={(event) => onYoutubeUrlChange(event.target.value)}
                            />
                        </>
                    )}
                    <FieldError id={id + '-error'} message={error} />
                </div>
            </div>

            {type === 'video' && (
                <div className="flex flex-col gap-2 rounded-lg border border-slate-200 bg-slate-50/80 p-3 dark:border-slate-700 dark:bg-slate-900/50">
                    {showDescriptionField ? (
                        <>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <Label htmlFor={descriptionInputId}>Deskripsi Materi Video (Opsional)</Label>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="xs"
                                    onClick={handleRemoveDescription}
                                    className="text-rose-700 hover:bg-rose-50 hover:text-rose-800 dark:text-rose-300 dark:hover:bg-rose-950/60 dark:hover:text-rose-200"
                                >
                                    <TrashBinIcon />
                                    Hapus Deskripsi
                                </Button>
                            </div>
                            <Textarea
                                id={descriptionInputId}
                                name="material_description"
                                rows={3}
                                maxLength={5000}
                                value={description}
                                placeholder="Tuliskan ringkasan isi atau poin penting video materi..."
                                aria-invalid={Boolean(descriptionError)}
                                aria-describedby={descriptionError ? `${descriptionInputId}-error` : `${descriptionInputId}-hint`}
                                onChange={(event) => onDescriptionChange(event.target.value)}
                            />
                            <p id={`${descriptionInputId}-hint`} className="text-xs text-slate-600 dark:text-slate-300">
                                Ditampilkan kepada mahasiswa di bawah pemutar video materi.
                            </p>
                            <FieldError id={`${descriptionInputId}-error`} message={descriptionError} />
                        </>
                    ) : (
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div className="min-w-0">
                                <p className="text-xs font-semibold text-slate-800 dark:text-slate-100">
                                    Deskripsi Materi Video
                                </p>
                                <p className="text-xs text-slate-600 dark:text-slate-300">
                                    Opsional: tambahkan ringkasan atau catatan pembelajaran untuk video ini.
                                </p>
                            </div>
                            <Button
                                id={addDescriptionBtnId}
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={handleAddDescription}
                                className="w-full shrink-0 sm:w-auto"
                            >
                                <PlusIcon />
                                Tambah Deskripsi Materi
                            </Button>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

export default function Index({ modules, totalTopics, pdfTopicsCount, nextModuleNumber }: AdminModulesProps) {
    const [createOpen, setCreateOpen] = useState(false);
    const [importOpen, setImportOpen] = useState(false);
    const [addTopicModule, setAddTopicModule] = useState<AdminModuleRow | null>(null);
    const [editingTopic, setEditingTopic] = useState<{ module: AdminModuleRow; topic: AdminTopicItem } | null>(null);
    const [editingQuiz, setEditingQuiz] = useState<{ module: AdminModuleRow; topic: AdminTopicItem } | null>(null);
    const [deletingModule, setDeletingModule] = useState<AdminModuleRow | null>(null);
    const [deletingTopic, setDeletingTopic] = useState<AdminTopicItem | null>(null);
    const [deletingQuiz, setDeletingQuiz] = useState<{ module: AdminModuleRow; topic: AdminTopicItem } | null>(null);
    const [reorderingModule, setReorderingModule] = useState<AdminModuleRow | null>(null);
    const [reorderItems, setReorderItems] = useState<AdminTopicItem[]>([]);
    const [reorderError, setReorderError] = useState<string | null>(null);
    const [savingOrder, setSavingOrder] = useState(false);
    const [draggedTopicId, setDraggedTopicId] = useState<number | null>(null);
    const [busyDelete, setBusyDelete] = useState(false);

    const createForm = useForm({
        module_number: String(nextModuleNumber),
        title: '',
        subtitle: '',
        description: '',
        estimated_time: '20 Menit',
        banner_mode: 'auto' as 'auto' | 'upload' | 'url',
        banner_theme: 'teal',
        banner_image: '',
        banner_file: null as File | null,
        topic_code: `${nextModuleNumber}.1`,
        topic_title: '',
        youtube_video_id: '',
        material_description: '',
        material_type: 'pdf' as MaterialType,
        pdf_file: null as File | null,
    });

    const addTopicForm = useForm({
        topic_code: '',
        title: '',
        youtube_video_id: '',
        material_description: '',
        material_type: 'pdf' as MaterialType,
        pdf_file: null as File | null,
    });

    const editTopicForm = useForm({
        _method: 'put',
        topic_code: '',
        title: '',
        youtube_video_id: '',
        material_description: '',
        material_type: 'pdf' as MaterialType,
        pdf_file: null as File | null,
    });

    const importForm = useForm({
        excel_file: null as File | null,
        overwrite: true,
    });

    const quizForm = useForm<{
        position: QuizPosition;
        questions: QuizQuestionForm[];
    }>({
        position: 'start',
        questions: [createEmptyQuizQuestion()],
    });

    const previewSvgUrl = `/admin/modules/preview-banner?number=${encodeURIComponent(createForm.data.module_number || '1')}&title=${encodeURIComponent(createForm.data.title || 'Judul Modul Edukasi')}&subtitle=${encodeURIComponent(createForm.data.subtitle || '')}&theme=${encodeURIComponent(createForm.data.banner_theme)}`;

    const openAddTopic = (mod: AdminModuleRow) => {
        setAddTopicModule(mod);
        addTopicForm.clearErrors();
        addTopicForm.setData({
            topic_code: `${mod.module_number}.${mod.topics.length + 1}`,
            title: '',
            youtube_video_id: '',
            material_description: '',
            material_type: 'pdf',
            pdf_file: null,
        });
    };

    const openEditTopic = (mod: AdminModuleRow, topic: AdminTopicItem) => {
        setEditingTopic({ module: mod, topic });
        editTopicForm.clearErrors();
        editTopicForm.setData({
            _method: 'put',
            topic_code: topic.topic_code,
            title: topic.title,
            youtube_video_id: topic.youtube_video_id ? `https://www.youtube.com/watch?v=${topic.youtube_video_id}` : '',
            material_description: topic.material_description ?? '',
            material_type: !topic.has_pdf && topic.youtube_video_id ? 'video' : 'pdf',
            pdf_file: null,
        });
    };

    const openEditQuiz = (mod: AdminModuleRow, topic: AdminTopicItem) => {
        setEditingQuiz({ module: mod, topic });
        quizForm.clearErrors();
        quizForm.setData({
            position: topic.quiz?.position ?? 'start',
            questions: topic.quiz?.questions.map((question) => ({
                question_text: question.question_text,
                options: question.options.map((option) => ({ ...option })),
                correct_answer: question.correct_answer,
                explanation: question.explanation ?? '',
            })) ?? [createEmptyQuizQuestion()],
        });
    };

    const updateQuizQuestion = (questionIndex: number, patch: Partial<QuizQuestionForm>) => {
        quizForm.setData('questions', quizForm.data.questions.map((question, index) => (
            index === questionIndex ? { ...question, ...patch } : question
        )));
    };

    const addQuizQuestion = () => {
        if (quizForm.data.questions.length < 10) {
            quizForm.setData('questions', [...quizForm.data.questions, createEmptyQuizQuestion()]);
        }
    };

    const removeQuizQuestion = (questionIndex: number) => {
        if (quizForm.data.questions.length > 1) {
            quizForm.setData('questions', quizForm.data.questions.filter((_, index) => index !== questionIndex));
        }
    };

    const addQuizOption = (questionIndex: number) => {
        const question = quizForm.data.questions[questionIndex];
        const nextLabel = ['A', 'B', 'C', 'D', 'E', 'F'].find(
            (label) => !question.options.some((option) => option.label === label),
        );
        if (!nextLabel || question.options.length >= 6) {
            return;
        }
        updateQuizQuestion(questionIndex, {
            options: [...question.options, { label: nextLabel, text: '' }],
        });
    };

    const removeQuizOption = (questionIndex: number, optionIndex: number) => {
        const question = quizForm.data.questions[questionIndex];
        if (question.options.length <= 2) {
            return;
        }
        const options = question.options.filter((_, index) => index !== optionIndex);
        updateQuizQuestion(questionIndex, {
            options,
            correct_answer: options.some((option) => option.label === question.correct_answer)
                ? question.correct_answer
                : options[0].label,
        });
    };

    const submitCreateModule = (event: FormEvent) => {
        event.preventDefault();
        createForm.transform(selectedMaterial);
        createForm.post('/admin/modules', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const submitAddTopic = (event: FormEvent) => {
        event.preventDefault();
        if (!addTopicModule) {
            return;
        }
        addTopicForm.transform(selectedMaterial);
        addTopicForm.post(`/admin/modules/${addTopicModule.id}/topics`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setAddTopicModule(null),
        });
    };

    const submitEditTopic = (event: FormEvent) => {
        event.preventDefault();
        if (!editingTopic) {
            return;
        }
        editTopicForm.transform(selectedMaterial);
        editTopicForm.post(`/admin/topics/${editingTopic.topic.id}`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setEditingTopic(null),
        });
    };

    const submitImportExcel = (event: FormEvent) => {
        event.preventDefault();
        importForm.post('/admin/modules/import', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setImportOpen(false),
        });
    };

    const confirmDeleteModule = () => {
        if (!deletingModule) {
            return;
        }
        setBusyDelete(true);
        router.delete(`/admin/modules/${deletingModule.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setBusyDelete(false);
                setDeletingModule(null);
            },
        });
    };

    const confirmDeleteTopic = () => {
        if (!deletingTopic) {
            return;
        }
        setBusyDelete(true);
        router.delete(`/admin/topics/${deletingTopic.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setBusyDelete(false);
                setDeletingTopic(null);
            },
        });
    };

    const submitQuiz = (event: FormEvent) => {
        event.preventDefault();
        if (!editingQuiz) {
            return;
        }
        quizForm.put(`/admin/topics/${editingQuiz.topic.id}/quiz`, {
            preserveScroll: true,
            onSuccess: () => setEditingQuiz(null),
        });
    };

    const confirmDeleteQuiz = () => {
        if (!deletingQuiz) {
            return;
        }
        setBusyDelete(true);
        router.delete(`/admin/topics/${deletingQuiz.topic.id}/quiz`, {
            preserveScroll: true,
            onFinish: () => {
                setBusyDelete(false);
                setDeletingQuiz(null);
            },
        });
    };

    const openReorderTopics = (mod: AdminModuleRow) => {
        setReorderingModule(mod);
        setReorderItems([...mod.topics]);
        setReorderError(null);
        setDraggedTopicId(null);
    };

    const moveReorderItem = (index: number, delta: -1 | 1) => {
        setReorderItems((prev) => {
            const targetIndex = index + delta;
            if (targetIndex < 0 || targetIndex >= prev.length) {
                return prev;
            }
            const next = [...prev];
            const [moved] = next.splice(index, 1);
            next.splice(targetIndex, 0, moved);
            return next;
        });
    };

    const dropReorderItem = (targetTopicId: number) => {
        if (draggedTopicId === null || draggedTopicId === targetTopicId) {
            setDraggedTopicId(null);
            return;
        }
        setReorderItems((prev) => {
            const fromIndex = prev.findIndex((item) => item.id === draggedTopicId);
            const toIndex = prev.findIndex((item) => item.id === targetTopicId);
            if (fromIndex === -1 || toIndex === -1) {
                return prev;
            }
            const next = [...prev];
            const [moved] = next.splice(fromIndex, 1);
            next.splice(toIndex, 0, moved);
            return next;
        });
        setDraggedTopicId(null);
    };

    const submitReorderTopics = (event: FormEvent) => {
        event.preventDefault();
        if (!reorderingModule || reorderItems.length < 2) {
            return;
        }
        setSavingOrder(true);
        setReorderError(null);
        router.put(
            `/admin/modules/${reorderingModule.id}/topics/reorder`,
            { topic_ids: reorderItems.map((item) => item.id) },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setReorderingModule(null);
                    setReorderItems([]);
                },
                onError: (errors) => {
                    setReorderError(errors.topic_ids || 'Gagal menyimpan urutan subbab. Silakan coba lagi.');
                },
                onFinish: () => {
                    setSavingOrder(false);
                },
            },
        );
    };

    return (
        <AppLayout
            title="Kelola Modul & Materi"
            actions={
                <div className="flex flex-wrap gap-2">
                    <a href="/admin/modules/template" className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                        <DownloadIcon />
                        Template Excel
                    </a>
                    <Button variant="outline" size="sm" onClick={() => setImportOpen(true)}>
                        <UploadIcon />
                        Impor Excel
                    </Button>
                    <Button size="sm" onClick={() => setCreateOpen(true)}>
                        <PlusIcon />
                        Buat Modul Baru
                    </Button>
                </div>
            }
        >
            <Head title="Kelola Modul" />

            <div className="flex flex-col gap-5">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <Card size="sm">
                        <p className="text-xs font-semibold text-slate-600 dark:text-slate-300">Total Modul Aktif</p>
                        <p className="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{modules.length}</p>
                    </Card>
                    <Card size="sm">
                        <p className="text-xs font-semibold text-slate-600 dark:text-slate-300">Total Subbab Materi</p>
                        <p className="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{totalTopics}</p>
                    </Card>
                    <Card size="sm">
                        <p className="text-xs font-semibold text-slate-600 dark:text-slate-300">Subbab Berkas PDF Flipbook</p>
                        <p className="mt-1 text-2xl font-bold text-teal-700 dark:text-teal-300">{pdfTopicsCount}</p>
                    </Card>
                </div>

                {modules.length === 0 ? (
                    <EmptyState
                        icon={<BookOpenIcon className="size-8" />}
                        title="Belum ada modul edukasi"
                        description="Tambahkan modul pertama beserta materi PDF atau video YouTube."
                        action={
                            <Button size="sm" onClick={() => setCreateOpen(true)}>
                                <PlusIcon />
                                Buat Modul Pertama
                            </Button>
                        }
                    />
                ) : (
                    modules.map((mod) => (
                        <Card key={mod.id}>
                            <CardHeader>
                                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge color="primary">Modul {mod.module_number}</Badge>
                                            <Badge color="gray">{mod.topics.length} Subbab</Badge>
                                            {mod.estimated_time && <Badge color="info">{mod.estimated_time}</Badge>}
                                        </div>
                                        <CardTitle className="mt-2 text-lg">{mod.title}</CardTitle>
                                        {mod.description && (
                                            <CardDescription className="mt-1">{mod.description}</CardDescription>
                                        )}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {mod.topics.length > 1 && (
                                            <Button variant="outline" size="xs" onClick={() => openReorderTopics(mod)}>
                                                <ListOrderedIcon />
                                                Urutkan Subbab
                                            </Button>
                                        )}
                                        <Button variant="default" size="xs" onClick={() => openAddTopic(mod)}>
                                            <PlusIcon />
                                            Tambah Subbab
                                        </Button>
                                        <Button
                                            variant="destructive"
                                            size="icon"
                                            onClick={() => setDeletingModule(mod)}
                                            aria-label={`Hapus Modul ${mod.module_number}`}
                                        >
                                            <TrashBinIcon />
                                        </Button>
                                    </div>
                                </div>
                            </CardHeader>

                            <CardContent>
                                {mod.topics.length === 0 ? (
                                    <p className="text-sm text-slate-600 dark:text-slate-300">
                                        Belum ada subbab pada modul ini.
                                    </p>
                                ) : (
                                    <div className="divide-y divide-slate-200 rounded-xl border border-slate-200 dark:divide-slate-700 dark:border-slate-700">
                                        {mod.topics.map((tp) => (
                                            <div key={tp.id} className="flex flex-col justify-between gap-3 p-3.5 sm:flex-row sm:items-center">
                                                <div className="min-w-0">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="rounded bg-teal-50 px-2 py-0.5 font-mono text-xs font-bold text-teal-800 dark:bg-teal-950 dark:text-teal-200">
                                                            {tp.topic_code}
                                                        </span>
                                                        <span className="font-semibold text-slate-900 dark:text-white">{tp.title}</span>
                                                    </div>
                                                    <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
                                                        {tp.has_pdf ? (
                                                            <Badge color="success" size="sm">
                                                                PDF: {tp.pdf_original_name || 'Tersedia'} {tp.pdf_size_label ? `(${tp.pdf_size_label})` : ''}
                                                            </Badge>
                                                        ) : !tp.youtube_video_id && (
                                                            <Badge color="warning" size="sm">Belum Ada Berkas Materi</Badge>
                                                        )}
                                                        {tp.youtube_video_id && (
                                                            <Badge color="info" size="sm">Video YouTube</Badge>
                                                        )}
                                                    </div>
                                                    {tp.material_description && (
                                                        <p className="mt-1.5 line-clamp-2 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                                            {tp.material_description}
                                                        </p>
                                                    )}
                                                </div>

                                                <div className="flex shrink-0 items-center gap-1.5">
                                                    {(tp.has_pdf || tp.quiz) && (
                                                        <Button
                                                            variant={tp.quiz ? 'outline' : 'ghost'}
                                                            size="xs"
                                                            onClick={() => openEditQuiz(mod, tp)}
                                                        >
                                                            {tp.quiz ? 'Atur Kuis' : 'Tambah Kuis'}
                                                        </Button>
                                                    )}
                                                    <Link
                                                        href={`/modules/${mod.id}/topic/${tp.id}`}
                                                        className={buttonVariants({ variant: 'ghost', size: 'xs' })}
                                                    >
                                                        Pratinjau
                                                    </Link>
                                                    <Button
                                                        variant="outline"
                                                        size="icon"
                                                        onClick={() => openEditTopic(mod, tp)}
                                                        aria-label={`Edit subbab ${tp.topic_code}`}
                                                    >
                                                        <PencilIcon />
                                                    </Button>
                                                    <Button
                                                        variant="destructive"
                                                        size="icon"
                                                        onClick={() => setDeletingTopic(tp)}
                                                        aria-label={`Hapus subbab ${tp.topic_code}`}
                                                    >
                                                        <TrashBinIcon />
                                                    </Button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    ))
                )}
            </div>

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Buat Modul Baru</DialogTitle>
                        <DialogDescription>
                            Sertakan PDF atau tautan video YouTube untuk subbab pertama.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitCreateModule} className="flex flex-col gap-4">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
                            <div className="flex flex-col gap-1 sm:col-span-3">
                                <Label htmlFor="m-num">Nomor Modul *</Label>
                                <Input
                                    id="m-num"
                                    type="number"
                                    min={1}
                                    required
                                    value={createForm.data.module_number}
                                    onChange={(e) => {
                                        const num = e.target.value;
                                        createForm.setData((prev) => ({
                                            ...prev,
                                            module_number: num,
                                            topic_code: `${num}.1`,
                                        }));
                                    }}
                                />
                                <FieldError message={createForm.errors.module_number} />
                            </div>
                            <div className="flex flex-col gap-1 sm:col-span-6">
                                <Label htmlFor="m-title">Judul Modul *</Label>
                                <Input
                                    id="m-title"
                                    required
                                    value={createForm.data.title}
                                    onChange={(e) => createForm.setData('title', e.target.value)}
                                />
                                <FieldError message={createForm.errors.title} />
                            </div>
                            <div className="flex flex-col gap-1 sm:col-span-3">
                                <Label htmlFor="m-time">Estimasi Waktu *</Label>
                                <Input
                                    id="m-time"
                                    required
                                    value={createForm.data.estimated_time}
                                    onChange={(e) => createForm.setData('estimated_time', e.target.value)}
                                />
                                <FieldError message={createForm.errors.estimated_time} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="m-sub">Subjudul (Opsional)</Label>
                            <Input
                                id="m-sub"
                                value={createForm.data.subtitle}
                                onChange={(e) => createForm.setData('subtitle', e.target.value)}
                            />
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="m-desc">Deskripsi Modul *</Label>
                            <Textarea
                                id="m-desc"
                                rows={2}
                                required
                                value={createForm.data.description}
                                onChange={(e) => createForm.setData('description', e.target.value)}
                            />
                            <FieldError message={createForm.errors.description} />
                        </div>

                        <div className="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 p-3.5 sm:grid-cols-2 dark:border-slate-700">
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="m-banner-mode">Mode Sampul Banner</Label>
                                <Select
                                    id="m-banner-mode"
                                    value={createForm.data.banner_mode}
                                    onChange={(e) => createForm.setData('banner_mode', e.target.value as 'auto' | 'upload' | 'url')}
                                >
                                    <option value="auto">Buat Otomatis (SVG)</option>
                                    <option value="upload">Unggah Gambar Sendiri</option>
                                    <option value="url">Tautan Gambar URL</option>
                                </Select>

                                {createForm.data.banner_mode === 'auto' && (
                                    <Select
                                        aria-label="Tema warna banner"
                                        value={createForm.data.banner_theme}
                                        onChange={(e) => createForm.setData('banner_theme', e.target.value)}
                                    >
                                        {BANNER_THEMES.map((t) => (
                                            <option key={t.value} value={t.value}>{t.label}</option>
                                        ))}
                                    </Select>
                                )}

                                {createForm.data.banner_mode === 'upload' && (
                                    <Input
                                        type="file"
                                        accept="image/*"
                                        onChange={(e) => createForm.setData('banner_file', e.target.files?.[0] ?? null)}
                                    />
                                )}

                                {createForm.data.banner_mode === 'url' && (
                                    <Input
                                        placeholder="https://..."
                                        value={createForm.data.banner_image}
                                        onChange={(e) => createForm.setData('banner_image', e.target.value)}
                                    />
                                )}
                            </div>

                            {createForm.data.banner_mode === 'auto' && (
                                <div className="overflow-hidden rounded-lg border border-slate-200 bg-slate-100 dark:border-slate-700">
                                    <img
                                        src={previewSvgUrl}
                                        alt="Pratinjau sampul otomatis"
                                        width={400}
                                        height={160}
                                        className="h-28 w-full object-cover"
                                    />
                                </div>
                            )}
                        </div>

                        <fieldset className="flex flex-col gap-3 rounded-xl border border-teal-200 bg-teal-50/40 p-4 dark:border-teal-800 dark:bg-teal-950/30">
                            <legend className="px-2 text-xs font-bold text-teal-900 dark:text-teal-200">
                                Subbab Pertama
                            </legend>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
                                <div className="flex flex-col gap-1 sm:col-span-3">
                                    <Label htmlFor="m-tcode">Kode Subbab *</Label>
                                    <Input
                                        id="m-tcode"
                                        required
                                        value={createForm.data.topic_code}
                                        onChange={(e) => createForm.setData('topic_code', e.target.value)}
                                    />
                                    <FieldError message={createForm.errors.topic_code} />
                                </div>
                                <div className="flex flex-col gap-1 sm:col-span-9">
                                    <Label htmlFor="m-ttitle">Judul Subbab *</Label>
                                    <Input
                                        id="m-ttitle"
                                        required
                                        value={createForm.data.topic_title}
                                        onChange={(e) => createForm.setData('topic_title', e.target.value)}
                                    />
                                    <FieldError message={createForm.errors.topic_title} />
                                </div>
                            </div>

                            <MaterialUpload
                                key={createOpen ? 'create-open' : 'create-closed'}
                                id="m-material"
                                layout="grid"
                                type={createForm.data.material_type}
                                pdfRequired={true}
                                youtubeUrl={createForm.data.youtube_video_id}
                                description={createForm.data.material_description}
                                error={createForm.data.material_type === 'pdf' ? createForm.errors.pdf_file : createForm.errors.youtube_video_id}
                                descriptionError={createForm.errors.material_description}
                                onTypeChange={(type) => {
                                    createForm.clearErrors('pdf_file', 'youtube_video_id', 'material_description');
                                    createForm.setData((data) => ({ ...data, material_type: type, pdf_file: null }));
                                }}
                                onPdfChange={(file) => createForm.setData('pdf_file', file)}
                                onYoutubeUrlChange={(url) => createForm.setData('youtube_video_id', url)}
                                onDescriptionChange={(desc) => createForm.setData('material_description', desc)}
                            />
                        </fieldset>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={createForm.processing}>
                                {createForm.processing ? 'Mempublikasikan...' : 'Publikasikan Modul'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={Boolean(addTopicModule)} onOpenChange={(open) => !open && setAddTopicModule(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Tambah Subbab ke Modul {addTopicModule?.module_number}</DialogTitle>
                        <DialogDescription>
                            Unggah PDF atau masukkan tautan video YouTube.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitAddTopic} className="flex flex-col gap-4">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
                            <div className="flex flex-col gap-1 sm:col-span-4">
                                <Label htmlFor="at-code">Kode Subbab *</Label>
                                <Input
                                    id="at-code"
                                    required
                                    value={addTopicForm.data.topic_code}
                                    onChange={(e) => addTopicForm.setData('topic_code', e.target.value)}
                                />
                                <FieldError message={addTopicForm.errors.topic_code} />
                            </div>
                            <div className="flex flex-col gap-1 sm:col-span-8">
                                <Label htmlFor="at-title">Judul Subbab *</Label>
                                <Input
                                    id="at-title"
                                    required
                                    value={addTopicForm.data.title}
                                    onChange={(e) => addTopicForm.setData('title', e.target.value)}
                                />
                                <FieldError message={addTopicForm.errors.title} />
                            </div>
                        </div>

                        <MaterialUpload
                            key={addTopicModule ? `add-${addTopicModule.id}` : 'add-closed'}
                            id="at-material"
                            type={addTopicForm.data.material_type}
                            pdfRequired={true}
                            youtubeUrl={addTopicForm.data.youtube_video_id}
                            description={addTopicForm.data.material_description}
                            error={addTopicForm.data.material_type === 'pdf' ? addTopicForm.errors.pdf_file : addTopicForm.errors.youtube_video_id}
                            descriptionError={addTopicForm.errors.material_description}
                            onTypeChange={(type) => {
                                addTopicForm.clearErrors('pdf_file', 'youtube_video_id', 'material_description');
                                addTopicForm.setData((data) => ({ ...data, material_type: type, pdf_file: null }));
                            }}
                            onPdfChange={(file) => addTopicForm.setData('pdf_file', file)}
                            onYoutubeUrlChange={(url) => addTopicForm.setData('youtube_video_id', url)}
                            onDescriptionChange={(desc) => addTopicForm.setData('material_description', desc)}
                        />

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setAddTopicModule(null)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={addTopicForm.processing}>
                                {addTopicForm.processing ? 'Menyimpan...' : 'Simpan Subbab'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={Boolean(editingTopic)} onOpenChange={(open) => !open && setEditingTopic(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Edit Subbab {editingTopic?.topic.topic_code}</DialogTitle>
                        <DialogDescription>
                            Pilih jenis materi. Untuk mempertahankan PDF yang sudah ada, kosongkan kolom berkas.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitEditTopic} className="flex flex-col gap-4">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
                            <div className="flex flex-col gap-1 sm:col-span-4">
                                <Label htmlFor="et-code">Kode Subbab *</Label>
                                <Input
                                    id="et-code"
                                    required
                                    value={editTopicForm.data.topic_code}
                                    onChange={(e) => editTopicForm.setData('topic_code', e.target.value)}
                                />
                                <FieldError message={editTopicForm.errors.topic_code} />
                            </div>
                            <div className="flex flex-col gap-1 sm:col-span-8">
                                <Label htmlFor="et-title">Judul Subbab *</Label>
                                <Input
                                    id="et-title"
                                    required
                                    value={editTopicForm.data.title}
                                    onChange={(e) => editTopicForm.setData('title', e.target.value)}
                                />
                                <FieldError message={editTopicForm.errors.title} />
                            </div>
                        </div>

                        <MaterialUpload
                            key={editingTopic ? `edit-${editingTopic.topic.id}` : 'edit-closed'}
                            id="et-material"
                            type={editTopicForm.data.material_type}
                            pdfRequired={Boolean(editingTopic && !editingTopic.topic.has_pdf && editingTopic.topic.youtube_video_id)}
                            youtubeUrl={editTopicForm.data.youtube_video_id}
                            description={editTopicForm.data.material_description}
                            error={editTopicForm.data.material_type === 'pdf' ? editTopicForm.errors.pdf_file : editTopicForm.errors.youtube_video_id}
                            descriptionError={editTopicForm.errors.material_description}
                            onTypeChange={(type) => {
                                editTopicForm.clearErrors('pdf_file', 'youtube_video_id', 'material_description');
                                editTopicForm.setData((data) => ({ ...data, material_type: type, pdf_file: null }));
                            }}
                            onPdfChange={(file) => editTopicForm.setData('pdf_file', file)}
                            onYoutubeUrlChange={(url) => editTopicForm.setData('youtube_video_id', url)}
                            onDescriptionChange={(desc) => editTopicForm.setData('material_description', desc)}
                        />

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setEditingTopic(null)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={editTopicForm.processing}>
                                {editTopicForm.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={Boolean(editingQuiz)} onOpenChange={(open) => !open && setEditingQuiz(null)}>
                <DialogContent className="sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>
                            Kuis Subbab {editingQuiz?.topic.topic_code}
                        </DialogTitle>
                        <DialogDescription>
                            Atur titik kemunculan kuis dan soal pilihan ganda. Kuis muncul saat halaman PDF yang dipilih terlihat.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitQuiz} className="flex flex-col gap-4">
                        {editingQuiz && !editingQuiz.topic.has_pdf && (
                            <p role="status" className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                                Subbab ini tidak memiliki PDF. Kuis tidak tampil untuk mahasiswa sampai materi PDF tersedia.
                            </p>
                        )}

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="quiz-position">Titik kemunculan kuis</Label>
                            <Select
                                id="quiz-position"
                                value={quizForm.data.position}
                                onChange={(event) => quizForm.setData('position', event.target.value as QuizPosition)}
                                aria-invalid={Boolean(quizForm.errors.position)}
                            >
                                <option value="start">Awal materi</option>
                                <option value="middle">Tengah materi</option>
                                <option value="end">Akhir materi</option>
                            </Select>
                            <p className="text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                Posisi tengah dihitung otomatis dari jumlah halaman PDF. Pada posisi akhir, kuis muncul saat halaman terakhir terlihat.
                            </p>
                            <FieldError message={quizForm.errors.position} />
                        </div>

                        <div className="flex flex-col gap-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        Soal ({quizForm.data.questions.length}/10)
                                    </h3>
                                    <p className="text-xs text-slate-600 dark:text-slate-300">
                                        Isi pertanyaan, pilihan, kunci jawaban, dan penjelasan bila diperlukan.
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={quizForm.data.questions.length >= 10}
                                    onClick={addQuizQuestion}
                                >
                                    <PlusIcon />
                                    Tambah soal
                                </Button>
                            </div>
                            <FieldError message={quizForm.errors.questions} />

                            {quizForm.data.questions.map((question, questionIndex) => (
                                <fieldset
                                    key={questionIndex}
                                    className="flex flex-col gap-3 rounded-xl border border-pine-200 bg-parchment p-3 dark:border-pine-800 dark:bg-slate-900"
                                >
                                    <legend className="px-2 text-xs font-bold text-pine-800 dark:text-pine-200">
                                        Soal {questionIndex + 1}
                                    </legend>

                                    <div className="flex flex-col gap-1">
                                        <Label htmlFor={`quiz-question-${questionIndex}`}>Pertanyaan</Label>
                                        <Textarea
                                            id={`quiz-question-${questionIndex}`}
                                            rows={2}
                                            maxLength={2000}
                                            required
                                            value={question.question_text}
                                            aria-invalid={Boolean(quizForm.errors[`questions.${questionIndex}.question_text`])}
                                            onChange={(event) => updateQuizQuestion(questionIndex, { question_text: event.target.value })}
                                        />
                                        <FieldError message={quizForm.errors[`questions.${questionIndex}.question_text`]} />
                                    </div>

                                    <div className="flex flex-col gap-2">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="text-xs font-semibold text-slate-800 dark:text-slate-100">
                                                Pilihan jawaban
                                            </span>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="xs"
                                                disabled={question.options.length >= 6}
                                                onClick={() => addQuizOption(questionIndex)}
                                            >
                                                <PlusIcon />
                                                Tambah pilihan
                                            </Button>
                                        </div>

                                        {question.options.map((option, optionIndex) => (
                                            <div key={option.label} className="grid grid-cols-[2rem_minmax(0,1fr)_2.75rem] items-start gap-2">
                                                <span className="flex min-h-11 items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-bold text-pine-800 dark:border-slate-700 dark:bg-slate-800 dark:text-pine-200">
                                                    {option.label}
                                                </span>
                                                <div className="flex flex-col gap-1">
                                                    <Input
                                                        id={`quiz-option-${questionIndex}-${option.label}`}
                                                        required
                                                        maxLength={1000}
                                                        value={option.text}
                                                        aria-label={`Pilihan ${option.label}, soal ${questionIndex + 1}`}
                                                        aria-invalid={Boolean(quizForm.errors[`questions.${questionIndex}.options.${optionIndex}.text`])}
                                                        onChange={(event) => updateQuizQuestion(questionIndex, {
                                                            options: question.options.map((item, index) => (
                                                                index === optionIndex ? { ...item, text: event.target.value } : item
                                                            )),
                                                        })}
                                                    />
                                                    <FieldError message={quizForm.errors[`questions.${questionIndex}.options.${optionIndex}.text`]} />
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    disabled={question.options.length <= 2}
                                                    aria-label={`Hapus pilihan ${option.label} dari soal ${questionIndex + 1}`}
                                                    onClick={() => removeQuizOption(questionIndex, optionIndex)}
                                                >
                                                    <TrashBinIcon />
                                                </Button>
                                            </div>
                                        ))}
                                        <FieldError message={quizForm.errors[`questions.${questionIndex}.options`]} />
                                    </div>

                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div className="flex flex-col gap-1">
                                            <Label htmlFor={`quiz-answer-${questionIndex}`}>Kunci jawaban</Label>
                                            <Select
                                                id={`quiz-answer-${questionIndex}`}
                                                value={question.correct_answer}
                                                onChange={(event) => updateQuizQuestion(questionIndex, { correct_answer: event.target.value })}
                                            >
                                                {question.options.map((option) => (
                                                    <option key={option.label} value={option.label}>
                                                        {option.label}
                                                    </option>
                                                ))}
                                            </Select>
                                            <FieldError message={quizForm.errors[`questions.${questionIndex}.correct_answer`]} />
                                        </div>
                                        <div className="flex flex-col gap-1">
                                            <Label htmlFor={`quiz-explanation-${questionIndex}`}>Penjelasan (opsional)</Label>
                                            <Textarea
                                                id={`quiz-explanation-${questionIndex}`}
                                                rows={2}
                                                maxLength={2000}
                                                value={question.explanation}
                                                onChange={(event) => updateQuizQuestion(questionIndex, { explanation: event.target.value })}
                                            />
                                            <FieldError message={quizForm.errors[`questions.${questionIndex}.explanation`]} />
                                        </div>
                                    </div>

                                    {quizForm.data.questions.length > 1 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="xs"
                                            className="self-start text-rose-700 dark:text-rose-300"
                                            onClick={() => removeQuizQuestion(questionIndex)}
                                        >
                                            <TrashBinIcon />
                                            Hapus soal {questionIndex + 1}
                                        </Button>
                                    )}
                                </fieldset>
                            ))}
                        </div>

                        <DialogFooter>
                            {editingQuiz?.topic.quiz && (
                                <Button
                                    type="button"
                                    variant="destructive"
                                    className="sm:mr-auto"
                                    onClick={() => {
                                        setDeletingQuiz(editingQuiz);
                                        setEditingQuiz(null);
                                    }}
                                >
                                    <TrashBinIcon />
                                    Hapus kuis
                                </Button>
                            )}
                            <Button type="button" variant="outline" onClick={() => setEditingQuiz(null)}>
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                variant="pine"
                                disabled={quizForm.processing || !editingQuiz?.topic.has_pdf}
                            >
                                {quizForm.processing ? 'Menyimpan...' : 'Simpan kuis'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={importOpen} onOpenChange={setImportOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Impor Struktur Modul dari Excel</DialogTitle>
                        <DialogDescription>
                            Gunakan template SIKERA untuk mengimpor modul dan soal Pre-Test. Untuk pilihan tambahan, beri judul kolom Pilihan Jawaban E, F, dan seterusnya.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitImportExcel} className="flex flex-col gap-4">
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="imp-excel">Berkas Excel (.xlsx / .xls) *</Label>
                            <Input
                                id="imp-excel"
                                type="file"
                                accept=".xlsx,.xls"
                                required
                                onChange={(e) => importForm.setData('excel_file', e.target.files?.[0] ?? null)}
                            />
                            <FieldError message={importForm.errors.excel_file} />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setImportOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={importForm.processing}>
                                {importForm.processing ? 'Mengimpor...' : 'Mulai Impor'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={Boolean(reorderingModule)}
                onOpenChange={(open) => {
                    if (!open && !savingOrder) {
                        setReorderingModule(null);
                        setReorderError(null);
                        setDraggedTopicId(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Urutkan Ulang Subbab Modul {reorderingModule?.module_number}</DialogTitle>
                        <DialogDescription>
                            Geser baris atau gunakan tombol Naik/Turun untuk mengatur urutan tampil subbab. Kode subbab tidak berubah saat urutan diperbarui.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitReorderTopics} className="flex flex-col gap-4">
                        <FieldError message={reorderError ?? undefined} />

                        <ol className="flex flex-col gap-2" aria-label="Daftar urutan subbab">
                            {reorderItems.map((item, idx) => (
                                <li
                                    key={item.id}
                                    draggable={!savingOrder}
                                    onDragStart={() => setDraggedTopicId(item.id)}
                                    onDragOver={(event) => event.preventDefault()}
                                    onDrop={() => dropReorderItem(item.id)}
                                    onDragEnd={() => setDraggedTopicId(null)}
                                    className={cn(
                                        'flex items-center justify-between gap-3 rounded-xl border bg-white p-3 transition-colors dark:bg-slate-900',
                                        draggedTopicId === item.id
                                            ? 'border-teal-600 bg-teal-50/70 dark:border-teal-400 dark:bg-teal-950/50'
                                            : 'border-slate-200 dark:border-slate-700',
                                    )}
                                >
                                    <div className="flex min-w-0 flex-1 items-center gap-2.5">
                                        <span
                                            aria-hidden="true"
                                            className="cursor-grab text-slate-400 active:cursor-grabbing dark:text-slate-500"
                                        >
                                            <GripVerticalIcon />
                                        </span>
                                        <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-md bg-slate-100 font-mono text-xs font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                            {idx + 1}
                                        </span>
                                        <span className="shrink-0 rounded bg-teal-50 px-2 py-0.5 font-mono text-xs font-bold text-teal-800 dark:bg-teal-950 dark:text-teal-200">
                                            {item.topic_code}
                                        </span>
                                        <span className="min-w-0 truncate text-sm font-semibold text-slate-900 dark:text-white">
                                            {item.title}
                                        </span>
                                    </div>

                                    <div className="flex shrink-0 items-center gap-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            disabled={idx === 0 || savingOrder}
                                            onClick={() => moveReorderItem(idx, -1)}
                                            aria-label={`Geser subbab ${item.topic_code} ke atas`}
                                        >
                                            <ArrowUpIcon />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            disabled={idx === reorderItems.length - 1 || savingOrder}
                                            onClick={() => moveReorderItem(idx, 1)}
                                            aria-label={`Geser subbab ${item.topic_code} ke bawah`}
                                        >
                                            <ArrowDownIcon />
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ol>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={savingOrder}
                                onClick={() => setReorderingModule(null)}
                            >
                                Batal
                            </Button>
                            <Button type="submit" disabled={savingOrder || reorderItems.length < 2}>
                                {savingOrder ? 'Menyimpan Urutan...' : 'Simpan Urutan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={Boolean(deletingModule)} onOpenChange={(open) => !open && setDeletingModule(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus Modul {deletingModule?.module_number}?</DialogTitle>
                        <DialogDescription>
                            Seluruh subbab milik Modul {deletingModule?.module_number} akan dihapus. Bank soal Pre-Test dan Post-Test umum tetap dipertahankan.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setDeletingModule(null)}>
                            Batal
                        </Button>
                        <Button type="button" variant="destructive" disabled={busyDelete} onClick={confirmDeleteModule}>
                            {busyDelete ? 'Menghapus...' : 'Ya, Hapus Modul'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={Boolean(deletingTopic)} onOpenChange={(open) => !open && setDeletingTopic(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus Subbab {deletingTopic?.topic_code}?</DialogTitle>
                        <DialogDescription>
                            Subbab <strong>{deletingTopic?.title}</strong> beserta berkas materinya akan dihapus dari penyimpanan.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setDeletingTopic(null)}>
                            Batal
                        </Button>
                        <Button type="button" variant="destructive" disabled={busyDelete} onClick={confirmDeleteTopic}>
                            {busyDelete ? 'Menghapus...' : 'Ya, Hapus Subbab'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={Boolean(deletingQuiz)} onOpenChange={(open) => !open && setDeletingQuiz(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus kuis Subbab {deletingQuiz?.topic.topic_code}?</DialogTitle>
                        <DialogDescription>
                            Kuis untuk <strong>{deletingQuiz?.topic.title}</strong> beserta soal dan percobaan mahasiswa akan dihapus.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setDeletingQuiz(null)}>
                            Batal
                        </Button>
                        <Button type="button" variant="destructive" disabled={busyDelete} onClick={confirmDeleteQuiz}>
                            {busyDelete ? 'Menghapus...' : 'Ya, Hapus Kuis'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
