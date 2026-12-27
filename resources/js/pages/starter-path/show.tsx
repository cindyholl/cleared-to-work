import { Form, Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import {
    StarterPathOutline,
    type StarterOutlineLesson,
    type StarterOutlineModule,
    type StarterOutlinePart,
} from '@/components/starter-path-outline';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

type StarterPathProps = {
    path: {
        title: string;
        published: boolean;
        has_lesson: boolean;
        company_count: number;
    };
    modules: StarterOutlineModule[];
};

type OpenForm =
    | { kind: 'module' }
    | { kind: 'intro'; moduleId: number }
    | { kind: 'part'; moduleId: number }
    | { kind: 'reference'; moduleId: number }
    | { kind: 'lesson'; moduleId: number; partId: number };

function moduleHasReference(module: StarterOutlineModule): boolean {
    return (
        Boolean(module.reference) ||
        module.intro.some((lesson) => lesson.type === 'reference') ||
        module.parts.some((part) => part.lessons.some((lesson) => lesson.type === 'reference'))
    );
}

export default function StarterPathShow({ path, modules }: StarterPathProps) {
    const [openForm, setOpenForm] = useState<OpenForm | null>(null);

    useEffect(() => {
        function scrollToAnchor() {
            const anchor = window.location.hash.slice(1);

            if (anchor === '') {
                return;
            }

            window.requestAnimationFrame(() => {
                document.getElementById(anchor)?.scrollIntoView({ block: 'center' });
            });
        }

        scrollToAnchor();

        return router.on('finish', scrollToAnchor);
    }, [modules]);

    function moveModule(index: number, direction: number) {
        const next = [...modules];
        const target = index + direction;

        if (target < 0 || target >= next.length) {
            return;
        }

        const [moved] = next.splice(index, 1);
        next.splice(target, 0, moved);
        router.post('/starter-path/modules/reorder', { module_ids: next.map((module) => module.id) }, { preserveScroll: true });
    }

    function movePart(module: StarterOutlineModule, index: number, direction: number) {
        const next = [...module.parts];
        const target = index + direction;

        if (target < 0 || target >= next.length) {
            return;
        }

        const [moved] = next.splice(index, 1);
        next.splice(target, 0, moved);
        router.post(
            `/starter-path/modules/${module.id}/parts/reorder`,
            { part_ids: next.map((part) => part.id) },
            { preserveScroll: true },
        );
    }

    function moveLesson(
        module: StarterOutlineModule,
        part: StarterOutlinePart | null,
        lessons: StarterOutlineLesson[],
        index: number,
        direction: number,
    ) {
        const next = [...lessons];
        const target = index + direction;

        if (target < 0 || target >= next.length) {
            return;
        }

        const [moved] = next.splice(index, 1);
        next.splice(target, 0, moved);
        router.post(
            '/starter-path/items/reorder',
            {
                module_id: module.id,
                part_id: part?.id ?? null,
                item_ids: next.map((lesson) => lesson.id),
            },
            { preserveScroll: true },
        );
    }

    function closeForm() {
        setOpenForm(null);
    }

    return (
        <>
            <Head title={path.title} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title={path.title}
                    description="This is the original path. Company copies stay locked to this version. Build the modules and parts here, then send the path to every company."
                />

                <section className="grid gap-3 rounded-xl border p-5">
                    <p className="text-sm text-muted-foreground">
                        {path.published
                            ? `This path is with ${path.company_count} ${path.company_count === 1 ? 'company' : 'companies'}. Later changes update those copies and keep lessons the company added.`
                            : 'Companies do not have this path yet. Add at least one lesson, then send it.'}
                    </p>
                    <Form action="/starter-path/send" method="post">
                        {({ processing, errors }) => (
                            <div className="grid gap-2">
                                <Button type="submit" className="min-h-11 w-fit" disabled={processing || !path.has_lesson}>
                                    {processing && <Spinner />}
                                    {path.published ? 'Update companies' : 'Send to companies'}
                                </Button>
                                <InputError message={errors.path} />
                            </div>
                        )}
                    </Form>
                </section>

                <StarterPathOutline
                    modules={modules}
                    lessonHref={(lesson) => `/starter-path/lessons/${lesson.lesson_id}`}
                    onMoveModule={moveModule}
                    onMovePart={movePart}
                    onMoveLesson={moveLesson}
                    onPlaceLesson={(lesson, module, part, index) =>
                        router.post(
                            '/starter-path/items/move',
                            {
                                item_id: lesson.id,
                                module_id: module.id,
                                part_id: part?.id ?? null,
                                index,
                            },
                            { preserveScroll: true },
                        )
                    }
                    onRemoveModule={(module) => router.delete(`/starter-path/modules/${module.id}`, { preserveScroll: true })}
                    onRemovePart={(part) => router.delete(`/starter-path/parts/${part.id}`, { preserveScroll: true })}
                    onRemoveLesson={(lesson) => router.delete(`/starter-path/items/${lesson.id}`, { preserveScroll: true })}
                    allowReferenceRemove
                    renderModuleTitle={(module) => (
                        <InlineTitle
                            title={module.title}
                            label="Module title"
                            emptyMessage="Add a module title."
                            action={`/starter-path/modules/${module.id}`}
                            headingClassName="text-lg font-semibold"
                        />
                    )}
                    renderPartTitle={(_module, part) => (
                        <InlineTitle
                            title={part.title}
                            label="Part title"
                            emptyMessage="Add a part title."
                            action={`/starter-path/parts/${part.id}`}
                            headingClassName="font-medium"
                        />
                    )}
                    renderModuleActions={(module) => (
                        <div className="grid gap-2">
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11"
                                    onClick={() => setOpenForm({ kind: 'intro', moduleId: module.id })}
                                >
                                    Add intro lesson
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11"
                                    onClick={() => setOpenForm({ kind: 'part', moduleId: module.id })}
                                >
                                    Add part
                                </Button>
                                {moduleHasReference(module) ? null : (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-11"
                                        onClick={() => setOpenForm({ kind: 'reference', moduleId: module.id })}
                                    >
                                        Add reference page
                                    </Button>
                                )}
                            </div>
                            {openForm?.kind === 'intro' && openForm.moduleId === module.id ? (
                                <LessonForm moduleId={module.id} label="Add an intro lesson" onCancel={closeForm} />
                            ) : null}
                            {openForm?.kind === 'part' && openForm.moduleId === module.id ? (
                                <TitleForm
                                    action={`/starter-path/modules/${module.id}/parts`}
                                    label="Part title"
                                    submitLabel="Add part"
                                    onCancel={closeForm}
                                    onSuccess={closeForm}
                                />
                            ) : null}
                            {openForm?.kind === 'reference' && openForm.moduleId === module.id ? (
                                <TitleForm
                                    action={`/starter-path/modules/${module.id}/reference`}
                                    label="Reference page title"
                                    submitLabel="Add reference page"
                                    maxLength={160}
                                    onCancel={closeForm}
                                    onSuccess={closeForm}
                                />
                            ) : null}
                        </div>
                    )}
                    renderPartActions={(module, part) => (
                        <div className="grid gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 w-fit"
                                onClick={() => setOpenForm({ kind: 'lesson', moduleId: module.id, partId: part.id })}
                            >
                                Add lesson
                            </Button>
                            {openForm?.kind === 'lesson' && openForm.partId === part.id ? (
                                <LessonForm moduleId={module.id} partId={part.id} label="Add a lesson to this part" onCancel={closeForm} />
                            ) : null}
                        </div>
                    )}
                />

                <section className="grid gap-3">
                    {openForm?.kind === 'module' ? (
                        <TitleForm
                            action="/starter-path/modules"
                            label="Module title"
                            submitLabel="Add module"
                            maxLength={120}
                            onCancel={closeForm}
                            onSuccess={closeForm}
                        />
                    ) : (
                        <Button type="button" variant="outline" className="min-h-11 w-fit" onClick={() => setOpenForm({ kind: 'module' })}>
                            Add module
                        </Button>
                    )}
                </section>
            </div>
        </>
    );
}

function InlineTitle({
    title,
    label,
    emptyMessage,
    action,
    headingClassName,
}: {
    title: string;
    label: string;
    emptyMessage: string;
    action: string;
    headingClassName: string;
}) {
    const [editing, setEditing] = useState(false);
    const [value, setValue] = useState(title);
    const [error, setError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const skipBlur = useRef(false);

    function startEditing() {
        setValue(title);
        setError(null);
        setEditing(true);
    }

    function cancel() {
        skipBlur.current = true;
        setValue(title);
        setError(null);
        setEditing(false);
    }

    function save() {
        const next = value.trim();

        if (next === '') {
            setError(emptyMessage);
            return;
        }

        if (next === title) {
            setError(null);
            setEditing(false);
            return;
        }

        setSaving(true);
        router.post(
            action,
            { title: next },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setError(null);
                    setEditing(false);
                },
                onError: (errors) => {
                    setError(typeof errors.title === 'string' ? errors.title : emptyMessage);
                },
                onFinish: () => setSaving(false),
            },
        );
    }

    function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'Enter') {
            event.preventDefault();
            save();
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            cancel();
        }
    }

    if (!editing) {
        return (
            <button
                type="button"
                className={`${headingClassName} rounded-sm text-left underline-offset-4 hover:underline focus-visible:ring-ring focus-visible:ring-2 focus-visible:outline-none`}
                aria-label={`Rename ${title}`}
                onClick={startEditing}
            >
                {title}
            </button>
        );
    }

    return (
        <div className="grid gap-1">
            <Input
                value={value}
                aria-label={label}
                maxLength={120}
                autoFocus
                disabled={saving}
                className="min-h-11"
                onChange={(event) => setValue(event.target.value)}
                onKeyDown={onKeyDown}
                onBlur={() => {
                    if (skipBlur.current) {
                        skipBlur.current = false;
                        return;
                    }

                    save();
                }}
            />
            <InputError message={error ?? undefined} />
        </div>
    );
}

function TitleForm({
    action,
    label,
    submitLabel,
    maxLength = 120,
    onCancel,
    onSuccess,
}: {
    action: string;
    label: string;
    submitLabel: string;
    maxLength?: number;
    onCancel: () => void;
    onSuccess: () => void;
}) {
    return (
        <Form action={action} method="post" className="grid max-w-lg gap-3 rounded-lg border p-3" options={{ preserveScroll: true }} onSuccess={onSuccess}>
            {({ processing, errors }) => (
                <>
                    <Label htmlFor="starter-add-title">{label}</Label>
                    <Input id="starter-add-title" name="title" required maxLength={maxLength} autoFocus />
                    <InputError message={errors.title} />
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" className="min-h-11" disabled={processing}>
                            {processing && <Spinner />}
                            {submitLabel}
                        </Button>
                        <Button type="button" variant="outline" className="min-h-11" onClick={onCancel}>
                            Cancel
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

function LessonForm({
    moduleId,
    partId,
    label,
    onCancel,
}: {
    moduleId: number;
    partId?: number;
    label: string;
    onCancel: () => void;
}) {
    const [lessonType, setLessonType] = useState('audio');
    const fieldId = `${moduleId}-${partId ?? 'intro'}`;

    return (
        <Form
            action="/starter-path/lessons"
            method="post"
            encType="multipart/form-data"
            className="grid max-w-lg gap-3 rounded-lg border p-3"
            resetOnSuccess={['title', 'url', 'package']}
        >
            {({ processing, errors }) => (
                <>
                    <p className="text-sm font-medium">{label}</p>
                    <input type="hidden" name="module_id" value={moduleId} />
                    {partId ? <input type="hidden" name="part_id" value={partId} /> : null}
                    <Label htmlFor={`lesson-title-${fieldId}`}>Lesson title</Label>
                    <Input id={`lesson-title-${fieldId}`} name="title" required autoFocus />
                    <InputError message={errors.title} />
                    <Label htmlFor={`lesson-type-${fieldId}`}>Lesson type</Label>
                    <select
                        id={`lesson-type-${fieldId}`}
                        name="type"
                        className="border-input min-h-11 rounded-md border bg-transparent px-3 text-sm"
                        value={lessonType}
                        onChange={(event) => setLessonType(event.target.value)}
                    >
                        <option value="audio">Audio</option>
                        <option value="text">Text</option>
                        <option value="video">YouTube or Vimeo</option>
                        <option value="link">Link to another site</option>
                        <option value="quiz">Quiz</option>
                        <option value="policy">Policy</option>
                        <option value="scorm">SCORM package</option>
                    </select>
                    <InputError message={errors.type} />
                    <InputError message={errors.module_id} />
                    {lessonType === 'video' || lessonType === 'link' ? (
                        <>
                            <Label htmlFor={`lesson-url-${fieldId}`}>{lessonType === 'video' ? 'YouTube or Vimeo link' : 'Training link'}</Label>
                            <Input id={`lesson-url-${fieldId}`} name="url" type="url" placeholder="https://" />
                            <p className="text-sm text-muted-foreground">Add the link on the lesson page.</p>
                            <InputError message={errors.url} />
                        </>
                    ) : null}
                    {lessonType === 'scorm' ? (
                        <>
                            <Label htmlFor={`lesson-package-${fieldId}`}>SCORM zip file</Label>
                            <Input id={`lesson-package-${fieldId}`} name="package" type="file" accept=".zip,application/zip" />
                            <p className="text-sm text-muted-foreground">Add the zip on the lesson page.</p>
                            <InputError message={errors.package} />
                        </>
                    ) : null}
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" className="min-h-11" disabled={processing}>
                            {processing && <Spinner />}
                            Add lesson
                        </Button>
                        <Button type="button" variant="outline" className="min-h-11" onClick={onCancel}>
                            Done
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
