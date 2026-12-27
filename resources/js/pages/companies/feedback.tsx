import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { index as feedbackIndex } from '@/routes/feedback';
import { show as lessonShow } from '@/routes/companies/lessons';

type FeedbackRow = {
    company: string;
    subdomain: string;
    lesson: string;
    lesson_id: number;
    type: string;
    average: number;
    count: number;
};

type FeedbackIndexProps = {
    lessons: FeedbackRow[];
    anonymisedCount: number;
};

function lessonTypeLabel(type: string): string {
    if (type === 'text') {
        return 'Text';
    }

    if (type === 'video') {
        return 'Video';
    }

    if (type === 'scorm') {
        return 'SCORM';
    }

    if (type === 'audio') {
        return 'Audio';
    }

    if (type === 'quiz') {
        return 'Quiz';
    }

    if (type === 'policy') {
        return 'Policy';
    }

    return 'Link';
}

export default function FeedbackIndex({
    lessons,
    anonymisedCount,
}: FeedbackIndexProps) {
    return (
        <>
            <Head title="Lesson ratings" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Lesson ratings"
                    description="Lowest averages are listed first, so a weak lesson is easy to take back to the company."
                />

                <section className="overflow-x-auto rounded-xl border">
                    {lessons.length === 0 ? (
                        <p className="px-4 py-5 text-sm text-muted-foreground">
                            No lesson ratings yet.
                        </p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="px-4 py-3 font-medium">Company</th>
                                    <th className="px-4 py-3 font-medium">Lesson</th>
                                    <th className="px-4 py-3 font-medium">Type</th>
                                    <th className="px-4 py-3 font-medium">Average</th>
                                    <th className="px-4 py-3 font-medium">Ratings</th>
                                </tr>
                            </thead>
                            <tbody>
                                {lessons.map((row) => (
                                    <tr
                                        key={`${row.subdomain}-${row.lesson_id}`}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3">{row.company}</td>
                                        <td className="px-4 py-3">
                                            <Link
                                                href={lessonShow({
                                                    company: row.subdomain,
                                                    lesson: row.lesson_id,
                                                })}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {row.lesson}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3">
                                            {lessonTypeLabel(row.type)}
                                        </td>
                                        <td className="px-4 py-3">{row.average}</td>
                                        <td className="px-4 py-3">{row.count}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>

                {anonymisedCount > 0 && (
                    <p className="text-sm text-muted-foreground">
                        {anonymisedCount === 1
                            ? '1 rating is kept with no company or person attached.'
                            : `${anonymisedCount} ratings are kept with no company or person attached.`}
                    </p>
                )}
            </div>
        </>
    );
}

FeedbackIndex.layout = {
    breadcrumbs: [
        {
            title: 'Lesson ratings',
            href: feedbackIndex(),
        },
    ],
};
