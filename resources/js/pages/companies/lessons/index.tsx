import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import TermsEditor from '@/components/terms-editor';
import TextLessonEditor from '@/components/text-lesson-editor';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index as companiesIndex, show as companyShow } from '@/routes/companies';
import {
    index as lessonsIndex,
    show as lessonShow,
    store,
} from '@/routes/companies/lessons';

type LessonRow = {
    id: number;
    title: string;
    type: string;
    provider: string | null;
    paths: string[];
    rating_average: number | null;
    rating_count: number;
};

type LessonsIndexProps = {
    company: {
        name: string;
        subdomain: string;
    };
    lessons: LessonRow[];
    canUploadScorm: boolean;
    canCreateAudio: boolean;
};

function lessonTypeLabel(type: string, provider: string | null): string {
    if (type === 'text') {
        return 'Text';
    }

    if (type === 'video') {
        return provider === 'vimeo' ? 'Vimeo' : 'YouTube';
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

    if (type === 'reference') {
        return 'Reference page';
    }

    return 'Link';
}

function hasLessonErrors(errors: Record<string, string | undefined>): boolean {
    return ['title', 'type', 'body', 'url', 'package'].some((key) =>
        Boolean(errors[key]),
    );
}

export default function LessonsIndex({
    company,
    lessons,
    canUploadScorm,
    canCreateAudio,
}: LessonsIndexProps) {
    const { errors } = usePage().props;
    const [addOpen, setAddOpen] = useState(() => hasLessonErrors(errors));
    const [type, setType] = useState('text');
    const [body, setBody] = useState('');

    function openAddLesson() {
        setType('text');
        setBody('');
        setAddOpen(true);
    }

    return (
        <>
            <Head title={`Lessons for ${company.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Lessons"
                        description={`Training material for ${company.name} only.`}
                    />
                    <Button
                        type="button"
                        className="min-h-11"
                        aria-label="Add a lesson"
                        onClick={openAddLesson}
                    >
                        <Plus />
                        Lesson
                    </Button>
                </div>

                <section className="overflow-x-auto rounded-xl border">
                    <div className="border-b px-4 py-3">
                        <h2 className="text-base font-medium">Lessons in this company</h2>
                    </div>
                    {lessons.length === 0 ? (
                        <p className="px-4 py-5 text-sm text-muted-foreground">
                            No lessons have been added yet.
                        </p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="px-4 py-3 font-medium">Title</th>
                                    <th className="px-4 py-3 font-medium">Learning path</th>
                                    <th className="px-4 py-3 font-medium">Type</th>
                                    <th className="px-4 py-3 font-medium">Rating</th>
                                </tr>
                            </thead>
                            <tbody>
                                {lessons.map((lesson) => (
                                    <tr key={lesson.id} className="border-b last:border-0">
                                        <td className="px-4 py-3">
                                            <Link
                                                href={lessonShow({
                                                    company: company.subdomain,
                                                    lesson: lesson.id,
                                                })}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {lesson.title}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3">
                                            {lesson.paths.length === 0
                                                ? 'Not in a path'
                                                : lesson.paths.join(', ')}
                                        </td>
                                        <td className="px-4 py-3">
                                            {lessonTypeLabel(lesson.type, lesson.provider)}
                                        </td>
                                        <td className="px-4 py-3">
                                            {lesson.rating_count === 0
                                                ? 'No ratings yet'
                                                : `${lesson.rating_average} from ${lesson.rating_count} ${lesson.rating_count === 1 ? 'rating' : 'ratings'}`}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>

                <Dialog open={addOpen} onOpenChange={setAddOpen}>
                    <DialogContent className="max-h-[90vh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>Add a lesson</DialogTitle>
                            <DialogDescription>
                                {canUploadScorm
                                    ? 'Use text, a YouTube or Vimeo link, a link to training on another site, a quiz, a policy, or a SCORM zip package.'
                                    : 'Use text, a YouTube or Vimeo link, a link to training on another site, a quiz, or a policy. SCORM upload is available after you upgrade.'}
                            </DialogDescription>
                        </DialogHeader>
                        <Form
                            {...store.form(company.subdomain)}
                            encType="multipart/form-data"
                            className="grid gap-4"
                        >
                            {({ processing, errors: formErrors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="lesson-title">Title</Label>
                                        <Input id="lesson-title" name="title" required />
                                        <InputError message={formErrors.title} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="lesson-type">Type</Label>
                                        <select
                                            id="lesson-type"
                                            name="type"
                                            value={type}
                                            onChange={(event) => setType(event.target.value)}
                                            className="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                        >
                                            <option value="text">Text</option>
                                            <option value="video">YouTube or Vimeo</option>
                                            <option value="link">Link to another site</option>
                                            <option value="quiz">Quiz</option>
                                            <option value="policy">Policy</option>
                                            {canUploadScorm && (
                                                <option value="scorm">SCORM package</option>
                                            )}
                                            {canCreateAudio && (
                                                <option value="audio">Audio lesson</option>
                                            )}
                                        </select>
                                        <InputError message={formErrors.type} />
                                    </div>
                                    {type === 'text' || type === 'policy' ? (
                                        <div className="grid gap-2">
                                            <Label htmlFor="lesson-body">
                                                {type === 'policy' ? 'Policy wording' : 'Lesson text'}
                                            </Label>
                                            <input type="hidden" name="body" value={body} />
                                            {type === 'text' ? (
                                                <TextLessonEditor value={body} onChange={setBody} />
                                            ) : (
                                                <TermsEditor value={body} onChange={setBody} />
                                            )}
                                            {type === 'policy' && (
                                                <p className="text-sm text-muted-foreground">
                                                    You can add the policy wording now or on the lesson page.
                                                </p>
                                            )}
                                            <InputError message={formErrors.body} />
                                        </div>
                                    ) : type === 'quiz' || type === 'audio' ? (
                                        <p className="text-sm text-muted-foreground">
                                            {type === 'quiz'
                                                ? 'Add the questions on the lesson page after you save the title.'
                                                : 'Add the transcript, MP3, and captions on the lesson page after you save the title.'}
                                        </p>
                                    ) : type === 'scorm' ? (
                                        <div className="grid gap-2">
                                            <Label htmlFor="lesson-package">SCORM zip file</Label>
                                            <Input
                                                id="lesson-package"
                                                name="package"
                                                type="file"
                                                accept=".zip,application/zip"
                                                required
                                            />
                                            <p className="text-sm text-muted-foreground">
                                                Use a SCORM 1.2 or 2004 zip from Rise, Storyline, or another authoring tool. Maximum 256 MB.
                                            </p>
                                            <InputError message={formErrors.package} />
                                        </div>
                                    ) : (
                                        <div className="grid gap-2">
                                            <Label htmlFor="lesson-url">
                                                {type === 'video'
                                                    ? 'YouTube or Vimeo link'
                                                    : 'Training link'}
                                            </Label>
                                            <Input
                                                id="lesson-url"
                                                name="url"
                                                type="url"
                                                required
                                                placeholder="https://"
                                            />
                                            <InputError message={formErrors.url} />
                                        </div>
                                    )}
                                    <DialogFooter>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="min-h-11"
                                            onClick={() => setAddOpen(false)}
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            type="submit"
                                            className="min-h-11"
                                            disabled={processing}
                                        >
                                            {processing && <Spinner />}
                                            Add lesson
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

LessonsIndex.layout = (props: LessonsIndexProps) => ({
    breadcrumbs: [
        {
            title: 'Companies',
            href: companiesIndex(),
        },
        {
            title: props.company.name,
            href: companyShow(props.company.subdomain),
        },
        {
            title: 'Lessons',
            href: lessonsIndex(props.company.subdomain),
        },
    ],
});
