import { Link } from '@inertiajs/react';
import { BookOpen, ChevronDown, ChevronRight, ChevronUp, GripVertical } from 'lucide-react';
import { useState, type DragEvent, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';

export type StarterOutlineLesson = {
    id: number;
    lesson_id: number | null;
    title: string;
    type: string | null;
    lesson_number: number | null;
    done?: boolean;
    locked?: boolean;
    starter?: boolean;
    open?: boolean;
};

export type StarterOutlinePart = {
    id: number;
    title: string;
    position: number;
    lessons: StarterOutlineLesson[];
};

export type StarterOutlineModule = {
    id: number;
    title: string;
    position: number;
    intro: StarterOutlineLesson[];
    parts: StarterOutlinePart[];
    reference?: StarterOutlineLesson | null;
    complete?: boolean;
};

export function lessonTypeLabel(type: string | null): string {
    if (type === 'audio') {
        return 'Audio';
    }

    if (type === 'text') {
        return 'Text';
    }

    if (type === 'video') {
        return 'YouTube or Vimeo';
    }

    if (type === 'link') {
        return 'Link';
    }

    if (type === 'quiz') {
        return 'Quiz';
    }

    if (type === 'policy') {
        return 'Policy';
    }

    if (type === 'scorm') {
        return 'SCORM';
    }

    if (type === 'reference') {
        return 'Reference page';
    }

    return type ?? 'Lesson';
}

export function StarterPathOutline({
    modules,
    lessonHref,
    learner = false,
    onMoveModule,
    onMovePart,
    onMoveLesson,
    onPlaceLesson,
    onRemoveModule,
    onRemovePart,
    onRemoveLesson,
    allowReferenceRemove = false,
    renderModuleActions,
    renderPartActions,
    renderModuleTitle,
    renderPartTitle,
}: {
    modules: StarterOutlineModule[];
    lessonHref: (lesson: StarterOutlineLesson) => string;
    learner?: boolean;
    onMoveModule?: (index: number, direction: number) => void;
    onMovePart?: (module: StarterOutlineModule, index: number, direction: number) => void;
    onMoveLesson?: (
        module: StarterOutlineModule,
        part: StarterOutlinePart | null,
        lessons: StarterOutlineLesson[],
        index: number,
        direction: number,
    ) => void;
    onPlaceLesson?: (
        lesson: StarterOutlineLesson,
        module: StarterOutlineModule,
        part: StarterOutlinePart | null,
        index: number,
    ) => void;
    onRemoveModule?: (module: StarterOutlineModule) => void;
    onRemovePart?: (part: StarterOutlinePart) => void;
    onRemoveLesson?: (lesson: StarterOutlineLesson) => void;
    allowReferenceRemove?: boolean;
    renderModuleActions?: (module: StarterOutlineModule) => ReactNode;
    renderPartActions?: (module: StarterOutlineModule, part: StarterOutlinePart) => ReactNode;
    renderModuleTitle?: (module: StarterOutlineModule) => ReactNode;
    renderPartTitle?: (module: StarterOutlineModule, part: StarterOutlinePart) => ReactNode;
}) {
    const [dragLesson, setDragLesson] = useState<StarterOutlineLesson | null>(null);

    if (modules.length === 0) {
        return (
            <p className="rounded-xl border px-4 py-5 text-sm text-muted-foreground">
                No modules have been added yet.
            </p>
        );
    }

    function placeLesson(
        module: StarterOutlineModule,
        part: StarterOutlinePart | null,
        lessons: StarterOutlineLesson[],
        dropIndex: number | 'end',
    ) {
        if (!dragLesson || !onPlaceLesson) {
            return;
        }

        const without = lessons.filter((lesson) => lesson.id !== dragLesson.id);
        const index =
            dropIndex === 'end'
                ? without.length
                : without.findIndex((lesson) => lesson.id === lessons[dropIndex]?.id);

        onPlaceLesson(dragLesson, module, part, index < 0 ? without.length : index);
        setDragLesson(null);
    }

    function groupDropProps(
        module: StarterOutlineModule,
        part: StarterOutlinePart | null,
        lessons: StarterOutlineLesson[],
    ) {
        if (!onPlaceLesson) {
            return {};
        }

        return {
            onDragOver: (event: DragEvent<HTMLDivElement>) => {
                if (dragLesson) {
                    event.preventDefault();
                }
            },
            onDrop: (event: DragEvent<HTMLDivElement>) => {
                event.preventDefault();
                placeLesson(module, part, lessons, 'end');
            },
        };
    }

    return (
        <div className="grid gap-4">
            {modules.map((module, moduleIndex) => (
                <section key={module.id} className="grid gap-3 rounded-xl border p-4">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">
                                Module {moduleIndex + 1}
                            </p>
                            {renderModuleTitle ? (
                                renderModuleTitle(module)
                            ) : (
                                <h2 className={learner ? 'text-2xl font-medium' : 'text-lg font-semibold'}>{module.title}</h2>
                            )}
                            {learner && module.complete ? (
                                <p className="mt-1 text-sm font-medium">Module complete</p>
                            ) : null}
                        </div>
                        {!learner && (
                            <div className="flex flex-wrap gap-1">
                                {onMoveModule && (
                                    <>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            className="min-h-11 min-w-11"
                                            disabled={moduleIndex === 0}
                                            aria-label={`Move ${module.title} up`}
                                            onClick={() => onMoveModule(moduleIndex, -1)}
                                        >
                                            <ChevronUp />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            className="min-h-11 min-w-11"
                                            disabled={moduleIndex === modules.length - 1}
                                            aria-label={`Move ${module.title} down`}
                                            onClick={() => onMoveModule(moduleIndex, 1)}
                                        >
                                            <ChevronDown />
                                        </Button>
                                    </>
                                )}
                                {onRemoveModule && (
                                    <Button type="button" variant="outline" className="min-h-11" onClick={() => onRemoveModule(module)}>
                                        Remove module
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>

                    {(module.intro.length > 0 || Boolean(onPlaceLesson)) && (
                        <div className="grid gap-2" {...groupDropProps(module, null, module.intro)}>
                            <p className="text-sm font-medium">Intro</p>
                            <LessonList
                                lessons={module.intro}
                                lessonHref={lessonHref}
                                learner={learner}
                                emptyLabel={onPlaceLesson ? 'Drop a lesson here.' : 'No lessons in this group yet.'}
                                onMove={
                                    onMoveLesson
                                        ? (index, direction) => onMoveLesson(module, null, module.intro, index, direction)
                                        : undefined
                                }
                                onRemove={onRemoveLesson}
                                allowReferenceRemove={allowReferenceRemove}
                                onDragLesson={onPlaceLesson ? setDragLesson : undefined}
                                onDropLesson={
                                    onPlaceLesson
                                        ? (index) => placeLesson(module, null, module.intro, index)
                                        : undefined
                                }
                                onDragEnd={() => setDragLesson(null)}
                            />
                        </div>
                    )}

                    {module.parts.map((part, partIndex) => (
                        <div
                            key={part.id}
                            className="grid gap-2 rounded-lg border bg-muted/30 p-3"
                            {...groupDropProps(module, part, part.lessons)}
                        >
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    {renderPartTitle ? renderPartTitle(module, part) : <h3 className="font-medium">{part.title}</h3>}
                                </div>
                                {!learner && (
                                    <div className="flex flex-wrap gap-1">
                                        {onMovePart && (
                                            <>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    className="min-h-11 min-w-11"
                                                    disabled={partIndex === 0}
                                                    aria-label={`Move ${part.title} up`}
                                                    onClick={() => onMovePart(module, partIndex, -1)}
                                                >
                                                    <ChevronUp />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    className="min-h-11 min-w-11"
                                                    disabled={partIndex === module.parts.length - 1}
                                                    aria-label={`Move ${part.title} down`}
                                                    onClick={() => onMovePart(module, partIndex, 1)}
                                                >
                                                    <ChevronDown />
                                                </Button>
                                            </>
                                        )}
                                        {onRemovePart && (
                                            <Button type="button" variant="outline" className="min-h-11" onClick={() => onRemovePart(part)}>
                                                Remove part
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </div>
                            <LessonList
                                lessons={part.lessons}
                                lessonHref={lessonHref}
                                learner={learner}
                                emptyLabel={onPlaceLesson ? 'Drop a lesson here.' : 'No lessons in this group yet.'}
                                onMove={
                                    onMoveLesson
                                        ? (index, direction) => onMoveLesson(module, part, part.lessons, index, direction)
                                        : undefined
                                }
                                onRemove={onRemoveLesson}
                                allowReferenceRemove={allowReferenceRemove}
                                onDragLesson={onPlaceLesson ? setDragLesson : undefined}
                                onDropLesson={
                                    onPlaceLesson
                                        ? (index) => placeLesson(module, part, part.lessons, index)
                                        : undefined
                                }
                                onDragEnd={() => setDragLesson(null)}
                            />
                            {renderPartActions?.(module, part)}
                        </div>
                    ))}

                    {module.reference ? (
                        <div className="grid gap-2">
                            {!learner ? <p className="text-sm font-medium">Reference page</p> : null}
                            <LessonList
                                lessons={[module.reference]}
                                lessonHref={lessonHref}
                                learner={learner}
                                onRemove={allowReferenceRemove ? onRemoveLesson : undefined}
                                allowReferenceRemove={allowReferenceRemove}
                                onDragLesson={onPlaceLesson ? setDragLesson : undefined}
                                onDragEnd={() => setDragLesson(null)}
                            />
                        </div>
                    ) : null}

                    {renderModuleActions?.(module)}
                </section>
            ))}
        </div>
    );
}

function LessonList({
    lessons,
    lessonHref,
    learner,
    onMove,
    onRemove,
    allowReferenceRemove = false,
    emptyLabel = 'No lessons in this group yet.',
    onDragLesson,
    onDropLesson,
    onDragEnd,
}: {
    lessons: StarterOutlineLesson[];
    lessonHref: (lesson: StarterOutlineLesson) => string;
    learner: boolean;
    onMove?: (index: number, direction: number) => void;
    onRemove?: (lesson: StarterOutlineLesson) => void;
    allowReferenceRemove?: boolean;
    emptyLabel?: string;
    onDragLesson?: (lesson: StarterOutlineLesson) => void;
    onDropLesson?: (index: number) => void;
    onDragEnd?: () => void;
}) {
    if (lessons.length === 0) {
        return <p className="text-sm text-muted-foreground">{emptyLabel}</p>;
    }

    if (learner) {
        return (
            <ul className="learner-rows">
                {lessons.map((lesson) => {
                    const waiting = lesson.open === false && !lesson.done;

                    return (
                    <li key={lesson.id} className={lesson.type === 'reference' ? 'reference' : lesson.done ? 'done' : waiting ? 'waiting' : ''}>
                        {waiting ? (
                            <div className="learner-wait">
                                <span className="learner-no">{lesson.lesson_number === null ? '' : lesson.lesson_number}</span>
                                <span>
                                    <b className="block text-lg font-medium">{lesson.title}</b>
                                    <small className="text-[#5f5f6c]">Finish the lesson before this one</small>
                                </span>
                            </div>
                        ) : (
                        <Link href={lessonHref(lesson)}>
                            {lesson.type === 'reference' ? (
                                <BookOpen className="learner-ref size-6" aria-hidden="true" />
                            ) : (
                                <span className="learner-no">{lesson.lesson_number === null ? '' : lesson.done ? '✓' : lesson.lesson_number}</span>
                            )}
                            <span>
                                <b className="block text-lg font-medium">{lesson.title}</b>
                                <small className="text-[#5f5f6c]">
                                    {lesson.type === 'reference' ? 'Reference page' : lesson.done ? 'Done' : lesson.type === 'scorm' ? 'INTERACTIVE' : lessonTypeLabel(lesson.type)}
                                </small>
                            </span>
                            <ChevronRight className="learner-go size-5" />
                        </Link>
                        )}
                    </li>
                    );
                })}
            </ul>
        );
    }

    return (
        <ol className="grid gap-2">
            {lessons.map((lesson, index) => (
                <li
                    key={lesson.id}
                    id={`starter-outline-${lesson.id}`}
                    draggable={Boolean(onDragLesson)}
                    onDragStart={() => onDragLesson?.(lesson)}
                    onDragOver={(event) => {
                        if (onDropLesson) {
                            event.preventDefault();
                        }
                    }}
                    onDrop={(event) => {
                        if (!onDropLesson) {
                            return;
                        }

                        event.preventDefault();
                        event.stopPropagation();
                        onDropLesson(index);
                    }}
                    onDragEnd={() => onDragEnd?.()}
                    className="flex min-h-14 scroll-mt-6 flex-wrap items-center gap-2 rounded-lg border bg-background p-3 text-sm"
                >
                    {onDragLesson ? <GripVertical className="text-muted-foreground size-4 shrink-0" aria-hidden="true" /> : null}
                    <span className="text-muted-foreground w-6 shrink-0 text-center font-medium">{lesson.lesson_number}</span>
                    <div className="min-w-0 flex-1">
                        <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">
                            {lessonTypeLabel(lesson.type)}
                            {lesson.locked ? ', locked' : ''}
                        </p>
                        <Link href={lessonHref(lesson)} className="font-medium underline-offset-4 hover:underline">
                            {lesson.title}
                        </Link>
                    </div>
                    {onMove && (
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                className="min-h-11 min-w-11"
                                disabled={index === 0}
                                aria-label={`Move ${lesson.title} up`}
                                onClick={() => onMove(index, -1)}
                            >
                                <ChevronUp />
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                className="min-h-11 min-w-11"
                                disabled={index === lessons.length - 1}
                                aria-label={`Move ${lesson.title} down`}
                                onClick={() => onMove(index, 1)}
                            >
                                <ChevronDown />
                            </Button>
                        </>
                    )}
                    {onRemove && (lesson.type !== 'reference' || allowReferenceRemove) ? (
                        <Button type="button" variant="outline" className="min-h-11" onClick={() => onRemove(lesson)}>
                            Remove
                        </Button>
                    ) : null}
                </li>
            ))}
        </ol>
    );
}
