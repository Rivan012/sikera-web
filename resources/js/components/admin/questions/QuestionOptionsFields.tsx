import { useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { PlusIcon, TrashBinIcon } from '@/icons';
import type { QuestionAnswerFormat, QuestionOption } from '@/types/sikera';
import { cn } from '@/utils';

const OPTION_LABELS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
const LIKERT_POINT_VALUES = [0, 1, 2, 3, 4, 5] as const;

const LIKERT_5_TEMPLATE: QuestionOption[] = [
    { label: 'A', text: 'Sangat Tidak Setuju', points: 1 },
    { label: 'B', text: 'Tidak Setuju', points: 2 },
    { label: 'C', text: 'Ragu-ragu', points: 3 },
    { label: 'D', text: 'Setuju', points: 4 },
    { label: 'E', text: 'Sangat Setuju', points: 5 },
];

const LIKERT_6_TEMPLATE: QuestionOption[] = [
    { label: 'A', text: 'Sangat Tidak Setuju', points: 0 },
    { label: 'B', text: 'Tidak Setuju', points: 1 },
    { label: 'C', text: 'Kurang Setuju', points: 2 },
    { label: 'D', text: 'Cukup Setuju', points: 3 },
    { label: 'E', text: 'Setuju', points: 4 },
    { label: 'F', text: 'Sangat Setuju', points: 5 },
];

export function defaultQuestionOptions(): QuestionOption[] {
    return Array.from(OPTION_LABELS.slice(0, 4), (label) => ({ label, text: '' }));
}

export function defaultLikertOptions(): QuestionOption[] {
    return Array.from(OPTION_LABELS.slice(0, 5), (label, index) => ({
        label,
        text: '',
        points: Math.min(5, index + 1),
    }));
}

export function convertOptionsForFormat(
    options: QuestionOption[],
    nextFormat: QuestionAnswerFormat,
): QuestionOption[] {
    if (nextFormat === 'likert') {
        const allEmptyDefaultMc = options.length === 4 && options.every((opt) => opt.text.trim() === '');
        if (allEmptyDefaultMc) {
            return defaultLikertOptions();
        }

        return options.map((opt, index) => ({
            label: opt.label,
            text: opt.text,
            points: typeof opt.points === 'number' ? Math.max(0, Math.min(5, opt.points)) : Math.min(5, index + 1),
        }));
    }

    return options.map(({ label, text }) => ({ label, text }));
}

interface QuestionOptionsFieldsProps {
    id: string;
    answerFormat?: QuestionAnswerFormat;
    options: QuestionOption[];
    correctAnswer: string;
    errors: Partial<Record<string, string>>;
    onAnswerFormatChange?: (format: QuestionAnswerFormat) => void;
    onOptionsChange: (options: QuestionOption[]) => void;
    onCorrectAnswerChange: (answer: string) => void;
}

export function QuestionOptionsFields({
    id,
    answerFormat = 'multiple_choice',
    options,
    correctAnswer,
    errors,
    onAnswerFormatChange,
    onOptionsChange,
    onCorrectAnswerChange,
}: QuestionOptionsFieldsProps) {
    const focusTarget = useRef<string | null>(null);
    const isLikert = answerFormat === 'likert';

    useEffect(() => {
        if (focusTarget.current) {
            document.getElementById(focusTarget.current)?.focus();
            focusTarget.current = null;
        }
    }, [options]);

    const maxLikertPoints = isLikert
        ? options.reduce((highest, option) => Math.max(highest, option.points ?? 0), 0)
        : 0;

    const addOption = () => {
        const label = Array.from(OPTION_LABELS).find((letter) => !options.some((option) => option.label === letter));
        if (!label) {
            return;
        }

        focusTarget.current = id + '-' + label;
        const nextOption: QuestionOption = isLikert
            ? { label, text: '', points: Math.min(5, options.length) }
            : { label, text: '' };

        onOptionsChange([...options, nextOption].sort((first, second) => first.label.localeCompare(second.label)));
    };

    const removeOption = (index: number) => {
        const remaining = options.filter((_, position) => position !== index);
        if (remaining.length < 2) {
            return;
        }
        focusTarget.current = id + '-' + remaining[Math.min(index, remaining.length - 1)].label;
        onOptionsChange(remaining);
    };

    const applyLikertTemplate = (template: QuestionOption[]) => {
        onOptionsChange(template.map((option) => ({ ...option })));
    };

    const reverseLikertPoints = () => {
        const reversedPoints = [...options].map((option) => option.points ?? 0).reverse();
        onOptionsChange(
            options.map((option, index) => ({
                ...option,
                points: reversedPoints[index] ?? 0,
            })),
        );
    };

    return (
        <div className="flex min-w-0 flex-col gap-4">
            {onAnswerFormatChange && (
                <fieldset className="flex min-w-0 flex-col gap-2">
                    <legend className="mb-1.5 text-sm font-semibold text-slate-900 dark:text-slate-100">
                        Bentuk Instrumen Soal *
                    </legend>
                    <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        {(
                            [
                                {
                                    value: 'multiple_choice' as const,
                                    title: 'Pilihan Ganda',
                                    description: 'Satu kunci jawaban benar (A, B, C, dst.) seperti ujian kognitif saat ini.',
                                },
                                {
                                    value: 'likert' as const,
                                    title: 'Skala Likert (Poin 0 sampai 5)',
                                    description: 'Pilihan custom dengan bobot poin 0 sampai 5 di tiap opsi.',
                                },
                            ] as const
                        ).map((mode) => {
                            const active = answerFormat === mode.value;
                            return (
                                <label
                                    key={mode.value}
                                    className={cn(
                                        'flex min-h-11 cursor-pointer items-start gap-2.5 rounded-lg border p-3 text-left transition-colors focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-teal-700 dark:focus-within:outline-teal-400',
                                        active
                                            ? 'border-teal-700 bg-teal-50 text-slate-900 dark:border-teal-400 dark:bg-teal-950/60 dark:text-white'
                                            : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name={id + '-answer-format'}
                                        value={mode.value}
                                        checked={active}
                                        onChange={() => onAnswerFormatChange(mode.value)}
                                        className="mt-0.5 size-4 shrink-0 border-slate-400 text-teal-700"
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-sm font-semibold">{mode.title}</span>
                                        <span className="mt-0.5 block text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                            {mode.description}
                                        </span>
                                    </span>
                                </label>
                            );
                        })}
                    </div>
                    <FieldError message={errors.answer_format} />
                </fieldset>
            )}

            <fieldset className="flex min-w-0 flex-col gap-3">
                <legend className="mb-2 text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {isLikert ? 'Pilihan Skala Likert & Bobot Poin (0 sampai 5)' : 'Pilihan jawaban'}
                </legend>

                {isLikert ? (
                    <>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                size="xs"
                                variant="outline"
                                onClick={() => applyLikertTemplate(LIKERT_5_TEMPLATE)}
                            >
                                Templat 5 Skala (1 sampai 5)
                            </Button>
                            <Button
                                type="button"
                                size="xs"
                                variant="outline"
                                onClick={() => applyLikertTemplate(LIKERT_6_TEMPLATE)}
                            >
                                Templat 6 Skala (0 sampai 5)
                            </Button>
                            <Button
                                type="button"
                                size="xs"
                                variant="outline"
                                onClick={reverseLikertPoints}
                            >
                                Balik Urutan Poin
                            </Button>
                        </div>

                        <div className="flex flex-col gap-2.5">
                            {options.map((option, index) => {
                                const inputId = id + '-' + option.label;
                                const pointsId = inputId + '-points';
                                const textError = errors['options.' + index + '.text'] ?? errors['options.' + index + '.label'];
                                const pointsError = errors['options.' + index + '.points'];
                                return (
                                    <div
                                        key={option.label}
                                        className="flex flex-col gap-2 rounded-lg border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-900/50"
                                    >
                                        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-[minmax(0,1fr)_8.5rem_auto] sm:items-end">
                                            <div className="flex min-w-0 flex-col gap-1">
                                                <Label htmlFor={inputId}>Pilihan {option.label} *</Label>
                                                <Input
                                                    id={inputId}
                                                    required
                                                    maxLength={1000}
                                                    placeholder="Contoh: Sangat setuju"
                                                    value={option.text}
                                                    aria-invalid={Boolean(textError)}
                                                    aria-describedby={textError ? inputId + '-error' : undefined}
                                                    onChange={(event) => onOptionsChange(options.map((item, position) => (
                                                        position === index ? { ...item, text: event.target.value } : item
                                                    )))}
                                                />
                                            </div>

                                            <div className="flex flex-col gap-1">
                                                <Label htmlFor={pointsId}>Bobot Poin *</Label>
                                                <Select
                                                    id={pointsId}
                                                    required
                                                    value={String(option.points ?? 0)}
                                                    aria-invalid={Boolean(pointsError)}
                                                    aria-describedby={pointsError ? pointsId + '-error' : undefined}
                                                    onChange={(event) => {
                                                        const nextPoints = Number(event.target.value);
                                                        onOptionsChange(options.map((item, position) => (
                                                            position === index ? { ...item, points: nextPoints } : item
                                                        )));
                                                    }}
                                                >
                                                    {LIKERT_POINT_VALUES.map((point) => (
                                                        <option key={point} value={point}>
                                                            {point} poin
                                                        </option>
                                                    ))}
                                                </Select>
                                            </div>

                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="outline"
                                                className="shrink-0 self-end"
                                                aria-label={'Hapus pilihan ' + option.label}
                                                disabled={options.length <= 2}
                                                onClick={() => removeOption(index)}
                                            >
                                                <TrashBinIcon />
                                            </Button>
                                        </div>

                                        <FieldError id={inputId + '-error'} message={textError} />
                                        <FieldError id={pointsId + '-error'} message={pointsError} />
                                    </div>
                                );
                            })}
                        </div>

                        <FieldError message={errors.options} />

                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={options.length >= OPTION_LABELS.length}
                                onClick={addOption}
                            >
                                <PlusIcon />
                                Tambah Pilihan Skala
                            </Button>
                        </div>

                        {maxLikertPoints > 0 ? (
                            <p className="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs leading-relaxed text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                                Poin tertinggi soal ini: <strong>{maxLikertPoints} poin</strong>. Skor responden dihitung dari poin pilihan dibagi {maxLikertPoints}, lalu dirata-rata ke skala 0 sampai 100.
                            </p>
                        ) : (
                            <p
                                role="alert"
                                className="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-950 dark:border-amber-700 dark:bg-amber-950/70 dark:text-amber-100"
                            >
                                Minimal satu pilihan pada Skala Likert harus memiliki poin lebih dari 0 agar skor dapat dihitung.
                            </p>
                        )}
                    </>
                ) : (
                    <>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            {options.map((option, index) => {
                                const inputId = id + '-' + option.label;
                                const error = errors['options.' + index + '.text'] ?? errors['options.' + index + '.label'];
                                return (
                                    <div key={option.label} className="flex min-w-0 flex-col gap-1">
                                        <Label htmlFor={inputId}>Pilihan {option.label} *</Label>
                                        <div className="flex items-center gap-2">
                                            <Input
                                                id={inputId}
                                                required
                                                maxLength={1000}
                                                value={option.text}
                                                aria-invalid={Boolean(error)}
                                                aria-describedby={error ? inputId + '-error' : undefined}
                                                onChange={(event) => onOptionsChange(options.map((item, position) => (
                                                    position === index ? { ...item, text: event.target.value } : item
                                                )))}
                                            />
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="outline"
                                                className="shrink-0"
                                                aria-label={'Hapus pilihan ' + option.label}
                                                disabled={options.length <= 2}
                                                onClick={() => removeOption(index)}
                                            >
                                                <TrashBinIcon />
                                            </Button>
                                        </div>
                                        <FieldError id={inputId + '-error'} message={error} />
                                    </div>
                                );
                            })}
                        </div>
                        <FieldError message={errors.options} />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="self-start"
                            disabled={options.length >= OPTION_LABELS.length}
                            onClick={addOption}
                        >
                            <PlusIcon />
                            Tambah Pilihan
                        </Button>
                        <div className="flex flex-col gap-1">
                            <Label htmlFor={id + '-correct'}>Kunci Jawaban Benar *</Label>
                            <Select
                                id={id + '-correct'}
                                required
                                value={correctAnswer}
                                aria-invalid={Boolean(errors.correct_answer)}
                                aria-describedby={errors.correct_answer ? id + '-correct-error' : undefined}
                                onChange={(event) => onCorrectAnswerChange(event.target.value)}
                            >
                                <option value="">Pilih kunci jawaban</option>
                                {options.map((option) => <option key={option.label} value={option.label}>Pilihan {option.label}</option>)}
                            </Select>
                            <FieldError id={id + '-correct-error'} message={errors.correct_answer} />
                        </div>
                    </>
                )}
            </fieldset>
        </div>
    );
}
