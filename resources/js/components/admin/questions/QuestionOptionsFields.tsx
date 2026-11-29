import { useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { PlusIcon, TrashBinIcon } from '@/icons';
import type { QuestionOption } from '@/types/sikera';

const OPTION_LABELS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

export function defaultQuestionOptions(): QuestionOption[] {
    return Array.from(OPTION_LABELS.slice(0, 4), (label) => ({ label, text: '' }));
}

interface QuestionOptionsFieldsProps {
    id: string;
    options: QuestionOption[];
    correctAnswer: string;
    errors: Partial<Record<string, string>>;
    onOptionsChange: (options: QuestionOption[]) => void;
    onCorrectAnswerChange: (answer: string) => void;
}

export function QuestionOptionsFields({ id, options, correctAnswer, errors, onOptionsChange, onCorrectAnswerChange }: QuestionOptionsFieldsProps) {
    const focusTarget = useRef<string | null>(null);

    useEffect(() => {
        if (focusTarget.current) {
            document.getElementById(focusTarget.current)?.focus();
            focusTarget.current = null;
        }
    }, [options]);

    const addOption = () => {
        const label = Array.from(OPTION_LABELS).find((letter) => !options.some((option) => option.label === letter));
        if (label) {
            focusTarget.current = id + '-' + label;
            onOptionsChange([...options, { label, text: '' }].sort((first, second) => first.label.localeCompare(second.label)));
        }
    };

    const removeOption = (index: number) => {
        const remaining = options.filter((_, position) => position !== index);
        if (remaining.length < 2) {
            return;
        }
        focusTarget.current = id + '-' + remaining[Math.min(index, remaining.length - 1)].label;
        onOptionsChange(remaining);
    };

    return (
        <fieldset className="flex min-w-0 flex-col gap-3">
            <legend className="mb-2 text-sm font-semibold text-slate-900 dark:text-slate-100">Pilihan jawaban</legend>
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
        </fieldset>
    );
}
