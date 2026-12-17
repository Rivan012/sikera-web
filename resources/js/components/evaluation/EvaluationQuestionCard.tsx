import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import type { TestQuestionItem } from '@/types/sikera';
import { cn } from '@/utils';

interface EvaluationQuestionCardProps {
    question: TestQuestionItem;
    index: number;
    selectedAnswer: string | undefined;
    onSelect: (questionId: number, label: string) => void;
}

export function EvaluationQuestionCard({
    question,
    index,
    selectedAnswer,
    onSelect,
}: EvaluationQuestionCardProps) {
    const isLikert = question.answer_format === 'likert';
    const compactLikertLabels =
        isLikert &&
        question.options.length >= 3 &&
        question.options.every((opt) => opt.text.length <= 24);

    return (
        <Card size="sm">
            <fieldset className="flex flex-col gap-3">
                <legend className="text-sm leading-relaxed font-bold text-slate-900 sm:text-base dark:text-white">
                    <span className="mr-2 inline-flex rounded bg-teal-50 px-2 py-0.5 font-mono text-xs text-teal-800 dark:bg-teal-950 dark:text-teal-200">
                        #{index + 1}
                    </span>
                    {isLikert && (
                        <Badge color="info" size="sm" className="mr-2 align-middle">
                            Skala Pernyataan
                        </Badge>
                    )}
                    {question.question_text}
                </legend>

                {isLikert ? (
                    <div
                        className={cn(
                            compactLikertLabels
                                ? 'grid grid-cols-1 gap-2 sm:grid-cols-2 md:grid-cols-3'
                                : 'flex flex-col gap-2',
                        )}
                    >
                        {question.options.map((opt) => {
                            const active = selectedAnswer === opt.label;
                            return (
                                <label
                                    key={opt.label}
                                    className={cn(
                                        'flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border p-3 text-sm transition-colors focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-teal-700 dark:focus-within:outline-teal-400',
                                        active
                                            ? 'border-teal-700 bg-teal-50 font-semibold text-slate-900 dark:border-teal-400 dark:bg-teal-950/60 dark:text-white'
                                            : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name={`answers[${question.id}]`}
                                        value={opt.label}
                                        checked={active}
                                        onChange={() => onSelect(question.id, opt.label)}
                                        className="size-4 shrink-0 border-slate-400 text-teal-700"
                                    />
                                    <span className="min-w-0 flex-1 leading-snug">{opt.text}</span>
                                </label>
                            );
                        })}
                    </div>
                ) : (
                    <div className="flex flex-col gap-2">
                        {question.options.map((opt) => {
                            const active = selectedAnswer === opt.label;
                            return (
                                <label
                                    key={opt.label}
                                    className={cn(
                                        'flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm transition-colors focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-teal-700 dark:focus-within:outline-teal-400',
                                        active
                                            ? 'border-teal-700 bg-teal-50 text-slate-900 dark:border-teal-400 dark:bg-teal-950/60 dark:text-white'
                                            : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name={`answers[${question.id}]`}
                                        value={opt.label}
                                        checked={active}
                                        onChange={() => onSelect(question.id, opt.label)}
                                        className="mt-0.5 size-4 shrink-0 border-slate-300 text-teal-700"
                                    />
                                    <span className="min-w-0 flex-1 leading-relaxed">
                                        <strong className="mr-1.5 font-bold">{opt.label}.</strong>
                                        {opt.text}
                                    </span>
                                </label>
                            );
                        })}
                    </div>
                )}
            </fieldset>
        </Card>
    );
}
