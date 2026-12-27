import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type QuizSpot = {
    x: number;
    y: number;
    label: string;
    feedback: string;
};

export type QuizOrderStep = {
    index: number;
    label: string;
};

export type QuizQuestionDraft = {
    id?: number;
    kind: 'choice' | 'true_false' | 'blank' | 'rating' | 'order' | 'spots';
    prompt: string;
    choices: string[];
    correct_index: number;
    accepted_answers: string[];
    feedback: string;
    image_url: string | null;
    spots: QuizSpot[];
};

export type QuizPayload = {
    can_track: boolean;
    path_id: number | null;
    pass_mark: number;
    completed: boolean;
    last_score: number | null;
    last_passed: boolean;
    questions: Array<{
        id: number;
        kind: string;
        prompt: string;
        choices: Array<string | QuizOrderStep> | null;
        correct_index?: number | null;
        accepted_answers?: string[] | null;
        feedback?: string | null;
        image_url?: string | null;
        spots?: QuizSpot[] | null;
    }>;
    save_url: string;
    submit_url: string;
};

function choiceLabels(choices: Array<string | QuizOrderStep> | null | undefined): string[] {
    if (!choices || choices.length === 0) {
        return ['', ''];
    }

    return choices.map((choice) => (typeof choice === 'string' ? choice : choice.label));
}

function blankQuestion(): QuizQuestionDraft {
    return {
        kind: 'choice',
        prompt: '',
        choices: ['', ''],
        correct_index: 0,
        accepted_answers: [''],
        feedback: '',
        image_url: null,
        spots: [],
    };
}

function draftFromQuestion(question: QuizPayload['questions'][number]): QuizQuestionDraft {
    const kind = (question.kind as QuizQuestionDraft['kind']) ?? 'choice';

    return {
        id: question.id,
        kind,
        prompt: question.prompt,
        choices: choiceLabels(question.choices),
        correct_index: question.correct_index ?? 0,
        accepted_answers:
            question.accepted_answers && question.accepted_answers.length > 0
                ? question.accepted_answers
                : [''],
        feedback: question.feedback ?? '',
        image_url: question.image_url ?? null,
        spots: question.spots ?? [],
    };
}

export default function QuizEditor({ quiz }: { quiz: QuizPayload }) {
    const [questions, setQuestions] = useState<QuizQuestionDraft[]>(
        quiz.questions.length > 0 ? quiz.questions.map(draftFromQuestion) : [blankQuestion()],
    );
    const [selectedSpot, setSelectedSpot] = useState<Record<number, number>>({});

    function update(index: number, nextQuestion: QuizQuestionDraft) {
        const next = [...questions];
        next[index] = nextQuestion;
        setQuestions(next);
    }

    return (
        <Form
            action={quiz.save_url}
            method="post"
            encType="multipart/form-data"
            className="grid gap-4 rounded-xl border p-5"
        >
            {({ errors }) => (
                <>
                    <p className="font-medium">Quiz questions</p>
                    {questions.map((question, index) => (
                        <div key={index} className="grid gap-3 rounded-md border p-3">
                            {question.id ? (
                                <input type="hidden" name={`questions[${index}][id]`} value={question.id} />
                            ) : null}
                            <Label htmlFor={`kind-${index}`}>Question type</Label>
                            <select
                                id={`kind-${index}`}
                                name={`questions[${index}][kind]`}
                                value={question.kind}
                                className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                                onChange={(event) => {
                                    const kind = event.target.value as QuizQuestionDraft['kind'];
                                    update(index, {
                                        ...question,
                                        kind,
                                        choices:
                                            kind === 'order' && question.choices.filter(Boolean).length < 2
                                                ? ['', '', '']
                                                : question.choices,
                                    });
                                }}
                            >
                                <option value="choice">Multiple choice</option>
                                <option value="true_false">True or false</option>
                                <option value="blank">Fill in the blank</option>
                                <option value="rating">Rating from 1 to 5</option>
                                <option value="order">Put steps in order</option>
                                <option value="spots">Find hazards on a photo</option>
                            </select>
                            <Label htmlFor={`prompt-${index}`}>Question</Label>
                            <Input
                                id={`prompt-${index}`}
                                name={`questions[${index}][prompt]`}
                                value={question.prompt}
                                onChange={(event) => {
                                    update(index, { ...question, prompt: event.target.value });
                                }}
                            />
                            {question.kind === 'choice' && (
                                <div className="grid gap-2">
                                    {question.choices.map((choice, choiceIndex) => (
                                        <Input
                                            key={choiceIndex}
                                            name={`questions[${index}][choices][${choiceIndex}]`}
                                            value={choice}
                                            placeholder={`Answer ${choiceIndex + 1}`}
                                            onChange={(event) => {
                                                const choices = [...question.choices];
                                                choices[choiceIndex] = event.target.value;
                                                update(index, { ...question, choices });
                                            }}
                                        />
                                    ))}
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="w-fit"
                                        onClick={() => {
                                            update(index, {
                                                ...question,
                                                choices: [...question.choices, ''],
                                            });
                                        }}
                                    >
                                        Add answer
                                    </Button>
                                    <Label htmlFor={`correct-${index}`}>Correct answer</Label>
                                    <select
                                        id={`correct-${index}`}
                                        name={`questions[${index}][correct_index]`}
                                        value={question.correct_index}
                                        className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                                        onChange={(event) => {
                                            update(index, {
                                                ...question,
                                                correct_index: Number(event.target.value),
                                            });
                                        }}
                                    >
                                        {question.choices.map((choice, choiceIndex) => (
                                            <option key={choiceIndex} value={choiceIndex}>
                                                {choice || `Answer ${choiceIndex + 1}`}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}
                            {question.kind === 'true_false' && (
                                <div className="grid gap-2">
                                    <input type="hidden" name={`questions[${index}][choices][0]`} value="True" />
                                    <input type="hidden" name={`questions[${index}][choices][1]`} value="False" />
                                    <Label htmlFor={`correct-${index}`}>Correct answer</Label>
                                    <select
                                        id={`correct-${index}`}
                                        name={`questions[${index}][correct_index]`}
                                        value={question.correct_index}
                                        className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                                        onChange={(event) => {
                                            update(index, {
                                                ...question,
                                                correct_index: Number(event.target.value),
                                            });
                                        }}
                                    >
                                        <option value={0}>True</option>
                                        <option value={1}>False</option>
                                    </select>
                                </div>
                            )}
                            {question.kind === 'blank' && (
                                <div className="grid gap-2">
                                    <Label>Accepted answers</Label>
                                    {question.accepted_answers.map((answer, answerIndex) => (
                                        <Input
                                            key={answerIndex}
                                            name={`questions[${index}][accepted_answers][${answerIndex}]`}
                                            value={answer}
                                            onChange={(event) => {
                                                const accepted = [...question.accepted_answers];
                                                accepted[answerIndex] = event.target.value;
                                                update(index, { ...question, accepted_answers: accepted });
                                            }}
                                        />
                                    ))}
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="w-fit"
                                        onClick={() => {
                                            update(index, {
                                                ...question,
                                                accepted_answers: [...question.accepted_answers, ''],
                                            });
                                        }}
                                    >
                                        Add accepted answer
                                    </Button>
                                </div>
                            )}
                            {question.kind === 'order' && (
                                <div className="grid gap-2">
                                    <p className="text-sm text-muted-foreground">
                                        Save the steps in the correct order. Learners will see them mixed up.
                                    </p>
                                    {question.choices.map((choice, choiceIndex) => (
                                        <div key={choiceIndex} className="flex flex-wrap items-center gap-2">
                                            <Input
                                                name={`questions[${index}][choices][${choiceIndex}]`}
                                                value={choice}
                                                placeholder={`Step ${choiceIndex + 1}`}
                                                onChange={(event) => {
                                                    const choices = [...question.choices];
                                                    choices[choiceIndex] = event.target.value;
                                                    update(index, { ...question, choices });
                                                }}
                                            />
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={choiceIndex === 0}
                                                onClick={() => {
                                                    const choices = [...question.choices];
                                                    [choices[choiceIndex - 1], choices[choiceIndex]] = [
                                                        choices[choiceIndex],
                                                        choices[choiceIndex - 1],
                                                    ];
                                                    update(index, { ...question, choices });
                                                }}
                                            >
                                                Move up
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={choiceIndex === question.choices.length - 1}
                                                onClick={() => {
                                                    const choices = [...question.choices];
                                                    [choices[choiceIndex + 1], choices[choiceIndex]] = [
                                                        choices[choiceIndex],
                                                        choices[choiceIndex + 1],
                                                    ];
                                                    update(index, { ...question, choices });
                                                }}
                                            >
                                                Move down
                                            </Button>
                                        </div>
                                    ))}
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="w-fit"
                                        onClick={() => {
                                            update(index, {
                                                ...question,
                                                choices: [...question.choices, ''],
                                            });
                                        }}
                                    >
                                        Add step
                                    </Button>
                                    <Label htmlFor={`feedback-${index}`}>Message if the order is wrong</Label>
                                    <Input
                                        id={`feedback-${index}`}
                                        name={`questions[${index}][feedback]`}
                                        value={question.feedback}
                                        onChange={(event) => {
                                            update(index, { ...question, feedback: event.target.value });
                                        }}
                                    />
                                </div>
                            )}
                            {question.kind === 'spots' && (
                                <div className="grid gap-3">
                                    <Label htmlFor={`image-${index}`}>Photo</Label>
                                    <Input
                                        id={`image-${index}`}
                                        type="file"
                                        name={`questions[${index}][image]`}
                                        accept="image/jpeg,image/png,image/webp"
                                        onChange={(event) => {
                                            const file = event.target.files?.[0];
                                            if (!file) {
                                                return;
                                            }

                                            update(index, {
                                                ...question,
                                                image_url: URL.createObjectURL(file),
                                            });
                                        }}
                                    />
                                    <p className="text-sm text-muted-foreground">
                                        Tap the photo to place each hazard. Then name it and add the message shown after it is found.
                                    </p>
                                    {question.image_url ? (
                                        <div className="relative overflow-hidden rounded-md border">
                                            <img
                                                src={question.image_url}
                                                alt="Hazard photo"
                                                className="block w-full cursor-crosshair"
                                                onClick={(event) => {
                                                    const box = event.currentTarget.getBoundingClientRect();
                                                    const x = ((event.clientX - box.left) / box.width) * 100;
                                                    const y = ((event.clientY - box.top) / box.height) * 100;
                                                    const spots = [
                                                        ...question.spots,
                                                        {
                                                            x: Math.round(x * 100) / 100,
                                                            y: Math.round(y * 100) / 100,
                                                            label: '',
                                                            feedback: '',
                                                        },
                                                    ];
                                                    update(index, { ...question, spots });
                                                    setSelectedSpot({ ...selectedSpot, [index]: spots.length - 1 });
                                                }}
                                            />
                                            {question.spots.map((spot, spotIndex) => (
                                                <span
                                                    key={spotIndex}
                                                    className="pointer-events-none absolute size-6 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-[#5b4b8a]"
                                                    style={{ left: `${spot.x}%`, top: `${spot.y}%` }}
                                                />
                                            ))}
                                        </div>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">Add a photo before placing spots.</p>
                                    )}
                                    {question.spots.map((spot, spotIndex) => (
                                        <div
                                            key={spotIndex}
                                            className={`grid gap-2 rounded-md border p-3 ${
                                                selectedSpot[index] === spotIndex ? 'border-[#5b4b8a]' : ''
                                            }`}
                                        >
                                            <input type="hidden" name={`questions[${index}][spots][${spotIndex}][x]`} value={spot.x} />
                                            <input type="hidden" name={`questions[${index}][spots][${spotIndex}][y]`} value={spot.y} />
                                            <Label htmlFor={`spot-label-${index}-${spotIndex}`}>Hazard {spotIndex + 1}</Label>
                                            <Input
                                                id={`spot-label-${index}-${spotIndex}`}
                                                name={`questions[${index}][spots][${spotIndex}][label]`}
                                                value={spot.label}
                                                onChange={(event) => {
                                                    const spots = [...question.spots];
                                                    spots[spotIndex] = { ...spot, label: event.target.value };
                                                    update(index, { ...question, spots });
                                                }}
                                            />
                                            <Label htmlFor={`spot-feedback-${index}-${spotIndex}`}>Found message</Label>
                                            <Input
                                                id={`spot-feedback-${index}-${spotIndex}`}
                                                name={`questions[${index}][spots][${spotIndex}][feedback]`}
                                                value={spot.feedback}
                                                onChange={(event) => {
                                                    const spots = [...question.spots];
                                                    spots[spotIndex] = { ...spot, feedback: event.target.value };
                                                    update(index, { ...question, spots });
                                                }}
                                            />
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="w-fit"
                                                onClick={() => {
                                                    update(index, {
                                                        ...question,
                                                        spots: question.spots.filter((_, itemIndex) => itemIndex !== spotIndex),
                                                    });
                                                }}
                                            >
                                                Remove this spot
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    ))}
                    <InputError message={errors.questions} />
                    <div className="flex flex-wrap gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setQuestions([...questions, blankQuestion()])}
                        >
                            Add question
                        </Button>
                        <Button type="submit">Save quiz</Button>
                    </div>
                </>
            )}
        </Form>
    );
}
