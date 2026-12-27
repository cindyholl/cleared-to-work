import { Form } from '@inertiajs/react';
import { Star } from 'lucide-react';
import { useEffect, useState } from 'react';
import { store } from '@/routes/companies/lessons/feedback';

export default function LessonRating({
    company,
    lessonId,
    pathId,
    stars,
}: {
    company: string;
    lessonId: number;
    pathId?: number;
    stars: number | null;
}) {
    const [preview, setPreview] = useState(0);
    const [chosen, setChosen] = useState(stars ?? 0);
    const rateUrl = pathId
        ? `${store.url({ company, lesson: lessonId })}?path=${pathId}`
        : store.url({ company, lesson: lessonId });
    const shown = preview || chosen;

    useEffect(() => {
        setChosen(stars ?? 0);
    }, [stars]);

    return (
        <div className="learner-rate">
            <p className="learner-rate-title">How was this lesson?</p>
            <Form
                action={rateUrl}
                method="post"
                className="learner-stars"
                showProgress={false}
                options={{ preserveScroll: true, preserveState: true }}
            >
                {({ processing }) => (
                    <>
                        {[1, 2, 3, 4, 5].map((value) => (
                            <button
                                key={value}
                                type="submit"
                                name="stars"
                                value={value}
                                className={value <= shown ? 'learner-star on' : 'learner-star'}
                                aria-label={value === 1 ? '1 star' : `${value} stars`}
                                aria-pressed={value <= chosen}
                                onClick={(event) => {
                                    if (processing) {
                                        event.preventDefault();
                                        return;
                                    }

                                    setChosen(value);
                                }}
                                onMouseEnter={() => setPreview(value)}
                                onMouseLeave={() => setPreview(0)}
                                onFocus={() => setPreview(value)}
                                onBlur={() => setPreview(0)}
                            >
                                <Star className="size-8" aria-hidden="true" />
                            </button>
                        ))}
                    </>
                )}
            </Form>
        </div>
    );
}
