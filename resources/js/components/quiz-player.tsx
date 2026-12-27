import { Form, Link } from '@inertiajs/react';
import { ChevronDown, ChevronLeft, ChevronUp } from 'lucide-react';
import { useEffect, useMemo, useState, type MouseEvent, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { QuizOrderStep, QuizPayload, QuizSpot } from '@/components/quiz-editor';

type QuizQuestion = QuizPayload['questions'][number];

function orderSteps(question: QuizQuestion): QuizOrderStep[] {
    const choices = question.choices ?? [];

    if (choices.length === 0) {
        return [];
    }

    if (typeof choices[0] !== 'string') {
        return choices as QuizOrderStep[];
    }

    const steps = (choices as string[]).map((label, index) => ({ index, label }));

    for (let i = steps.length - 1; i > 0; i -= 1) {
        const j = Math.floor(Math.random() * (i + 1));
        [steps[i], steps[j]] = [steps[j], steps[i]];
    }

    if (steps.length > 1 && steps.every((step, index) => step.index === index)) {
        steps.reverse();
    }

    return steps;
}

function foundIndexes(answer: string): number[] {
    if (!answer) {
        return [];
    }

    return answer
        .split(',')
        .filter((part) => part !== '')
        .map((part) => Number(part));
}

function orderReady(question: QuizQuestion, answer: string): boolean {
    const expected = (question.choices ?? []).length;

    return expected > 0 && foundIndexes(answer).length === expected;
}

function spotsReady(question: QuizQuestion, answer: string): boolean {
    const spots = question.spots ?? [];

    return spots.length > 0 && foundIndexes(answer).length === spots.length;
}

function orderInstruction(prompt: string): string {
    if (/refusal/i.test(prompt)) {
        return 'Use the arrows to move each step up or down until the refusal is in the correct order.';
    }

    return 'Use the arrows to move each step up or down until the steps are in the correct order.';
}

function answerReady(question: QuizQuestion | undefined, answer: string, orderMoved = false): boolean {
    if (!question) {
        return false;
    }

    if (question.kind === 'order') {
        return orderMoved && orderReady(question, answer);
    }

    if (question.kind === 'spots') {
        return spotsReady(question, answer);
    }

    return answer !== '';
}

function nearestSpot(spots: QuizSpot[], x: number, y: number): number | null {
    let best: number | null = null;
    let bestDistance = 8;

    spots.forEach((spot, index) => {
        const distance = Math.hypot(spot.x - x, spot.y - y);

        if (distance < bestDistance) {
            best = index;
            bestDistance = distance;
        }
    });

    return best;
}

function OrderBoard({
    steps,
    answer,
    onChange,
    learner = false,
}: {
    steps: QuizOrderStep[];
    answer: string;
    onChange: (value: string) => void;
    learner?: boolean;
}) {
    const order = foundIndexes(answer);
    const current = order.length === steps.length ? order : steps.map((step) => step.index);

    function move(from: number, to: number) {
        if (to < 0 || to >= current.length) {
            return;
        }

        const next = [...current];
        [next[from], next[to]] = [next[to], next[from]];
        onChange(next.join(','));
    }

    return (
        <ol className={learner ? 'learner-order' : 'grid gap-2'}>
            {current.map((stepIndex, place) => {
                const step = steps.find((item) => item.index === stepIndex);

                return (
                    <li
                        key={stepIndex}
                        className={
                            learner
                                ? 'learner-order-step'
                                : 'flex items-center justify-between gap-3 rounded-md border p-3 text-sm'
                        }
                    >
                        <span className={learner ? 'learner-order-label' : 'font-medium'}>
                            {place + 1}. {step?.label}
                        </span>
                        <span className={learner ? 'learner-order-arrows' : 'grid gap-1'}>
                            <button
                                type="button"
                                className={learner ? 'learner-order-move' : 'grid size-9 place-items-center rounded-md bg-muted'}
                                aria-label="Move up"
                                disabled={place === 0}
                                onClick={() => move(place, place - 1)}
                            >
                                <ChevronUp className={learner ? 'size-6' : 'size-5'} strokeWidth={learner ? 2.75 : 2} aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                className={learner ? 'learner-order-move' : 'grid size-9 place-items-center rounded-md bg-muted'}
                                aria-label="Move down"
                                disabled={place === current.length - 1}
                                onClick={() => move(place, place + 1)}
                            >
                                <ChevronDown className={learner ? 'size-6' : 'size-5'} strokeWidth={learner ? 2.75 : 2} aria-hidden="true" />
                            </button>
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

function SpotBoard({
    question,
    answer,
    onChange,
    learner = false,
}: {
    question: QuizQuestion;
    answer: string;
    onChange: (value: string) => void;
    learner?: boolean;
}) {
    const spots = question.spots ?? [];
    const found = foundIndexes(answer);
    const [note, setNote] = useState('');

    function tap(event: MouseEvent<HTMLImageElement>) {
        const box = event.currentTarget.getBoundingClientRect();
        const x = ((event.clientX - box.left) / box.width) * 100;
        const y = ((event.clientY - box.top) / box.height) * 100;
        const index = nearestSpot(spots, x, y);

        if (index === null) {
            setNote('Keep looking. Tap closer to a hazard.');
            return;
        }

        const spot = spots[index];
        setNote(spot.feedback || spot.label);

        if (!found.includes(index)) {
            onChange([...found, index].join(','));
        }
    }

    return (
        <div className={learner ? 'learner-spots' : 'grid gap-3'}>
            {question.image_url ? (
                <div className="relative overflow-hidden rounded-md border">
                    <img
                        src={question.image_url}
                        alt="Look for hazards on this photo"
                        className="block w-full cursor-pointer"
                        onClick={tap}
                    />
                    {found.map((index) => {
                        const spot = spots[index];

                        return spot ? (
                            <span
                                key={index}
                                className="pointer-events-none absolute size-6 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-[#2f7d4a]"
                                style={{ left: `${spot.x}%`, top: `${spot.y}%` }}
                            />
                        ) : null;
                    })}
                </div>
            ) : (
                <p className="text-sm text-muted-foreground">This photo question is not ready yet.</p>
            )}
            <p className={learner ? 'learner-lead' : 'text-sm text-muted-foreground'}>
                Found {found.length} of {spots.length}
            </p>
            {note && <p className={learner ? 'font-medium' : 'text-sm'}>{note}</p>}
            {found.length > 0 && (
                <ul className="grid gap-1 text-sm">
                    {found.map((index) => (
                        <li key={index}>{spots[index]?.label}</li>
                    ))}
                </ul>
            )}
        </div>
    );
}

export default function QuizPlayer({
    quiz,
    learner = false,
    backHref,
    backLabel,
    place,
    title,
    nextHref,
    footer,
}: {
    quiz: QuizPayload;
    learner?: boolean;
    backHref?: string;
    backLabel?: string;
    place?: string | null;
    title?: string;
    nextHref?: string | null;
    footer?: ReactNode;
}) {
    if (learner) {
        return (
            <LearnerQuiz
                quiz={quiz}
                backHref={backHref ?? '#'}
                backLabel={backLabel ?? 'Back'}
                place={place ?? null}
                title={title ?? 'Quiz'}
                nextHref={nextHref ?? null}
                footer={footer}
            />
        );
    }

    if (quiz.questions.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                This quiz has no questions yet.
            </p>
        );
    }

    if (quiz.completed) {
        return (
            <div className="grid max-w-2xl gap-3 rounded-xl border p-5 text-sm">
                <p className="font-medium">This quiz is done.</p>
                {quiz.last_score !== null && <p>Score {quiz.last_score} percent.</p>}
            </div>
        );
    }

    return <AdminQuiz quiz={quiz} />;
}

function AdminQuiz({ quiz }: { quiz: QuizPayload }) {
    const shuffled = useMemo(() => {
        const map: Record<number, QuizOrderStep[]> = {};

        quiz.questions.forEach((question) => {
            if (question.kind === 'order') {
                map[question.id] = orderSteps(question);
            }
        });

        return map;
    }, [quiz.questions]);
    const [answers, setAnswers] = useState<Record<number, string>>(() => {
        const initial: Record<number, string> = {};

        quiz.questions.forEach((question) => {
            if (question.kind === 'order') {
                initial[question.id] = (shuffled[question.id] ?? []).map((step) => step.index).join(',');
            }
        });

        return initial;
    });

    return (
        <Form
            action={
                quiz.path_id
                    ? `${quiz.submit_url}?path=${quiz.path_id}`
                    : quiz.submit_url
            }
            method="post"
            className="grid max-w-2xl gap-5 rounded-xl border p-5"
        >
            {({ processing, errors }) => (
                <>
                    <p className="text-sm text-muted-foreground">
                        A score of {quiz.pass_mark} percent is needed on the scored questions. Rating questions must be answered and do not change the score.
                    </p>
                    {quiz.last_score !== null && !quiz.last_passed && (
                        <p className="text-sm">
                            Last score {quiz.last_score} percent. You can try again.
                        </p>
                    )}
                    {quiz.questions.map((question) => (
                        <fieldset key={question.id} className="grid gap-2">
                            <legend className="font-medium">{question.prompt}</legend>
                            {question.kind === 'blank' ? (
                                <Input name={`answers[${question.id}]`} required />
                            ) : question.kind === 'rating' ? (
                                <div className="flex flex-wrap gap-3">
                                    {[1, 2, 3, 4, 5].map((value) => (
                                        <label key={value} className="flex min-h-11 items-center gap-2 text-sm">
                                            <input
                                                type="radio"
                                                name={`answers[${question.id}]`}
                                                value={value}
                                                required
                                            />
                                            {value}
                                        </label>
                                    ))}
                                </div>
                            ) : question.kind === 'order' ? (
                                <>
                                    <p className="text-sm text-muted-foreground">{orderInstruction(question.prompt)}</p>
                                    <input type="hidden" name={`answers[${question.id}]`} value={answers[question.id] ?? ''} />
                                    <OrderBoard
                                        steps={shuffled[question.id] ?? []}
                                        answer={answers[question.id] ?? ''}
                                        onChange={(value) => setAnswers((current) => ({ ...current, [question.id]: value }))}
                                    />
                                </>
                            ) : question.kind === 'spots' ? (
                                <>
                                    <input type="hidden" name={`answers[${question.id}]`} value={answers[question.id] ?? ''} />
                                    <SpotBoard
                                        question={question}
                                        answer={answers[question.id] ?? ''}
                                        onChange={(value) => setAnswers((current) => ({ ...current, [question.id]: value }))}
                                    />
                                </>
                            ) : (
                                (question.choices ?? []).map((choice, choiceIndex) => (
                                    <label
                                        key={`${question.id}-${choiceIndex}`}
                                        className="flex min-h-11 items-center gap-2 text-sm"
                                    >
                                        <input
                                            type="radio"
                                            name={`answers[${question.id}]`}
                                            value={choiceIndex}
                                            required
                                        />
                                        {typeof choice === 'string' ? choice : choice.label}
                                    </label>
                                ))
                            )}
                        </fieldset>
                    ))}
                    <InputError message={errors.answers} />
                    <Button type="submit" className="min-h-11 w-fit" disabled={processing || !quiz.can_track}>
                        {processing && <Spinner />}
                        Submit quiz
                    </Button>
                    {!quiz.can_track && (
                        <p className="text-sm text-muted-foreground">
                            Preview only. Assigned employees submit this quiz.
                        </p>
                    )}
                </>
            )}
        </Form>
    );
}

function LearnerQuiz({
    quiz,
    backHref,
    backLabel,
    place,
    title,
    nextHref,
    footer,
}: {
    quiz: QuizPayload;
    backHref: string;
    backLabel: string;
    place: string | null;
    title: string;
    nextHref: string | null;
    footer?: ReactNode;
}) {
    const [index, setIndex] = useState(0);
    const [answers, setAnswers] = useState<Record<number, string>>({});
    const [missing, setMissing] = useState(false);
    const [orderWrong, setOrderWrong] = useState(false);
    const [movedOrders, setMovedOrders] = useState<Record<number, boolean>>({});
    const [retrying, setRetrying] = useState(false);
    const question = quiz.questions[index];
    const last = index === quiz.questions.length - 1;
    const answer = question ? answers[question.id] ?? '' : '';
    const steps = useMemo(
        () => (question?.kind === 'order' ? orderSteps(question) : []),
        [question],
    );

    useEffect(() => {
        if (!question || question.kind !== 'order' || answers[question.id]) {
            return;
        }

        setAnswers((current) => ({
            ...current,
            [question.id]: steps.map((step) => step.index).join(','),
        }));
    }, [answers, question, steps]);

    if (quiz.questions.length === 0) {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <QuizTop backHref={backHref} backLabel={backLabel} place={place} />
                <div className="learner-body">
                    <h1 className="learner-title">{title}</h1>
                    <p className="learner-lead">This quiz has no questions yet.</p>
                </div>
            </div>
        );
    }

    if (quiz.completed) {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <QuizTop backHref={backHref} backLabel={backLabel} place={place} />
                <div className="learner-quiz-done">
                    <h1 className="learner-title">This quiz is done</h1>
                    {quiz.last_score !== null && (
                        <p className="learner-score">{Math.round(quiz.last_score)}%</p>
                    )}
                    <p className="learner-quiz-done-note">You passed this quiz.</p>
                </div>
                <div className="learner-act">
                    {footer}
                    {nextHref && (
                        <Link href={nextHref} className="learner-btn">
                            Next lesson
                        </Link>
                    )}
                    <Link href={backHref} className="learner-btn learner-btn-outline">
                        Back to {backLabel}
                    </Link>
                </div>
            </div>
        );
    }

    if (quiz.last_score !== null && !quiz.last_passed && !retrying) {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <QuizTop backHref={backHref} backLabel={backLabel} place={place} />
                <div className="learner-body">
                    <p className="learner-score">{quiz.last_score}%</p>
                    <h1 className="learner-title">Not a pass yet</h1>
                    <p className="learner-lead">
                        A score of {quiz.pass_mark} percent is needed. You can try again.
                    </p>
                </div>
                <div className="learner-act">
                    <button
                        type="button"
                        className="learner-btn"
                        onClick={() => {
                            setAnswers({});
                            setMovedOrders({});
                            setIndex(0);
                            setMissing(false);
                            setOrderWrong(false);
                            setRetrying(true);
                        }}
                    >
                        Try again
                    </button>
                </div>
            </div>
        );
    }

    function choose(value: string) {
        if (!question) {
            return;
        }

        setMissing(false);
        setOrderWrong(false);
        if (question.kind === 'order') {
            setMovedOrders((current) => ({ ...current, [question.id]: true }));
        }
        setAnswers((current) => ({ ...current, [question.id]: value }));
    }

    const orderMoved = question?.kind === 'order' ? Boolean(movedOrders[question.id]) : false;
    const ready = answerReady(question, answer, orderMoved);

    function canContinue(): boolean {
        if (!question || !ready) {
            setMissing(true);
            return false;
        }

        if (question.kind === 'order') {
            const expected = Array.from(
                { length: (question.choices ?? []).length },
                (_, choiceIndex) => choiceIndex,
            ).join(',');

            if (answer !== expected) {
                setOrderWrong(true);
                return false;
            }
        }

        return true;
    }

    function goNext() {
        if (!canContinue()) {
            return;
        }

        setIndex((value) => value + 1);
    }

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <QuizTop
                backHref={backHref}
                backLabel={backLabel}
                place={`Question ${index + 1} of ${quiz.questions.length}`}
            />
            <div className="learner-progress" aria-hidden="true">
                {quiz.questions.map((item, itemIndex) => (
                    <span key={item.id} className={itemIndex <= index ? 'on' : ''} />
                ))}
            </div>
            <div className="learner-body">
                <h1 className="learner-title" style={{ fontSize: 27 }}>
                    {question?.prompt}
                </h1>
                {question?.kind === 'blank' ? (
                    <input
                        className="mt-6 min-h-14 w-full rounded-md border border-[#8a8a99] px-4 text-lg"
                        value={answer}
                        onChange={(event) => choose(event.target.value)}
                    />
                ) : question?.kind === 'order' ? (
                    <>
                        <p className="learner-order-help">{orderInstruction(question.prompt)}</p>
                        <OrderBoard steps={steps} answer={answer} onChange={choose} learner />
                    </>
                ) : question?.kind === 'spots' ? (
                    <SpotBoard question={question} answer={answer} onChange={choose} learner />
                ) : (
                    <div className="learner-options">
                        {(question?.kind === 'rating'
                            ? ['1', '2', '3', '4', '5']
                            : (question?.choices ?? [])
                        ).map((choice, choiceIndex) => {
                            const label = typeof choice === 'string' ? choice : choice.label;
                            const value = question?.kind === 'rating' ? label : String(choiceIndex);

                            return (
                                <button
                                    key={`${question?.id}-${label}`}
                                    type="button"
                                    className={answer === value ? 'picked' : ''}
                                    onClick={() => choose(value)}
                                >
                                    {label}
                                </button>
                            );
                        })}
                    </div>
                )}
            </div>
            <div className="learner-act">
                {missing && (
                    <p className="font-semibold text-[#b3261e]">Answer this question before you continue.</p>
                )}
                {orderWrong && (
                    <p className="font-semibold text-[#b3261e]">
                        {foundIndexes(answer)[0] === 0
                            ? 'Not quite. Put the later steps in order.'
                            : question?.feedback || 'Not quite. Put the steps in order and try again.'}
                    </p>
                )}
                {last ? (
                    <Form
                        action={
                            quiz.path_id
                                ? `${quiz.submit_url}?path=${quiz.path_id}`
                                : quiz.submit_url
                        }
                        method="post"
                    >
                        {({ processing, errors }) => (
                            <>
                                {quiz.questions.map((item) => (
                                    <input
                                        key={item.id}
                                        type="hidden"
                                        name={`answers[${item.id}]`}
                                        value={answers[item.id] ?? ''}
                                    />
                                ))}
                                <InputError message={errors.answers} />
                                <button
                                    type="submit"
                                    className="learner-btn"
                                    disabled={processing || !quiz.can_track || !ready}
                                    onClick={(event) => {
                                        if (!canContinue()) {
                                            event.preventDefault();
                                        }
                                    }}
                                >
                                    {processing && <Spinner />}
                                    See my score
                                </button>
                            </>
                        )}
                    </Form>
                ) : (
                    <button type="button" className="learner-btn" disabled={!ready} onClick={goNext}>
                        Next question
                    </button>
                )}
            </div>
        </div>
    );
}

function QuizTop({
    backHref,
    backLabel,
    place,
}: {
    backHref: string;
    backLabel: string;
    place: string | null;
}) {
    return (
        <header className="learner-top">
            <Link href={backHref}>
                <ChevronLeft className="size-6" />
                {backLabel}
            </Link>
            {place && <span>{place}</span>}
        </header>
    );
}
