import { Form, Head, Link, router } from '@inertiajs/react';
import { Check, ChevronDown, ChevronRight, ChevronUp, GripVertical, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import { StarterPathOutline, type StarterOutlineModule } from '@/components/starter-path-outline';
import InputError from '@/components/input-error';
import ResetProgressButton from '@/components/reset-progress-button';
import TermsEditor from '@/components/terms-editor';
import { Badge } from '@/components/ui/badge';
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
} from '@/routes/companies/lessons';
import { show as pathCertificateShow } from '@/routes/companies/path-certificates';
import {
    index as pathsIndex,
    show as pathShow,
    sign as pathSign,
} from '@/routes/companies/paths';
import { proof as recordsProof } from '@/routes/companies/records';
import { resetProgress as resetAssignmentProgress } from '@/routes/companies/assignments';
import { store as storeAssignment } from '@/routes/companies/paths/assignments';
import { destroy as destroyPathLesson, reorder as reorderPathLessons, store as storePathLesson } from '@/routes/companies/paths/lessons';
import {
    destroy as destroyPathMarker,
    store as storePathMarker,
    update as updatePathMarker,
} from '@/routes/companies/paths/markers';
import { update as updatePathTerms } from '@/routes/companies/paths/terms';

type PathLessonRow = {
    id: number;
    kind: 'lesson' | 'heading' | 'subheading' | 'break';
    lesson_id: number | null;
    title: string;
    type: string | null;
    done: boolean;
    position: number;
    lesson_number: number | null;
    locked: boolean;
    starter: boolean;
    open?: boolean;
};

function pathItemLabel(item: PathLessonRow): string {
    if (item.kind === 'break') {
        return 'section break';
    }

    return item.title;
}

type PathProgress = {
    done: number;
    total: number;
    percent: number;
    label: string;
    status: string;
};

type AvailableLesson = {
    id: number;
    title: string;
    type: string;
};

type PersonOption = {
    id: number;
    name: string;
    email: string;
};

type AssignmentRow = {
    id: number;
    name: string;
    email: string;
    repeat_number: number;
    due_date: string | null;
    progress: string;
    status: string;
    finished: boolean;
    done: number;
    path_certificate_id: number | null;
};

type PathShowProps = {
    company: {
        name: string;
        subdomain: string;
    };
    canManage: boolean;
    canAssign: boolean;
    path: {
        id: number;
        title: string;
        deadline_days: number | null;
        terms_html: string | null;
        has_terms: boolean;
        is_starter: boolean;
        starter_access: string;
    };
    progress: PathProgress | null;
    pathCertificateId: number | null;
    lessons: PathLessonRow[];
    modules: StarterOutlineModule[];
    availableLessons: AvailableLesson[];
    people: PersonOption[];
    assignments: AssignmentRow[];
};

function lessonTypeLabel(type: string | null): string {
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

export default function PathShow({
    company,
    canManage,
    canAssign,
    path,
    progress,
    pathCertificateId,
    lessons,
    modules,
    availableLessons,
    people,
    assignments,
}: PathShowProps) {
    const pathArgs = {
        company: company.subdomain,
        learning_path: path.id,
    };
    const nextLesson = lessons.find((lesson) => lesson.kind === 'lesson' && !lesson.done && lesson.open !== false);
    const [orderedLessons, setOrderedLessons] = useState(lessons);
    const [dragIndex, setDragIndex] = useState<number | null>(null);
    const [termsHtml, setTermsHtml] = useState(path.terms_html ?? '');
    const [addOpen, setAddOpen] = useState(false);
    const [markerKind, setMarkerKind] = useState<'heading' | 'subheading' | 'break' | null>(null);
    const [markerTitle, setMarkerTitle] = useState('');
    const [editingHeading, setEditingHeading] = useState<PathLessonRow | null>(null);
    const [lessonId, setLessonId] = useState(availableLessons[0]?.id ?? 0);
    const [position, setPosition] = useState(lessons.length + 1);
    const [moduleId, setModuleId] = useState(modules[0]?.id ?? 0);
    const [partId, setPartId] = useState<number | ''>('');

    useEffect(() => {
        setOrderedLessons(lessons);
    }, [lessons]);

    useEffect(() => {
        setTermsHtml(path.terms_html ?? '');
    }, [path.terms_html]);

    useEffect(() => {
        setLessonId(availableLessons[0]?.id ?? 0);
        setPosition(lessons.length + 1);
    }, [availableLessons, lessons.length]);

    function openAddLesson() {
        setLessonId(availableLessons[0]?.id ?? 0);
        setPosition(lessons.length + 1);
        setAddOpen(true);
    }

    function saveOrder(nextLessons: PathLessonRow[]) {
        setOrderedLessons(nextLessons);
        router.post(
            reorderPathLessons.url(pathArgs),
            { item_ids: nextLessons.map((lesson) => lesson.id) },
            {
                preserveScroll: true,
                onError: () => setOrderedLessons(lessons),
            },
        );
    }

    function moveLesson(from: number, to: number) {
        if (to < 0 || to >= orderedLessons.length || from === to) {
            return;
        }

        const nextLessons = [...orderedLessons];
        const [moved] = nextLessons.splice(from, 1);
        nextLessons.splice(to, 0, moved);
        saveOrder(nextLessons);
    }

    if (!canManage) {
        return (
            <>
                <Head title={path.title} />
                <div className="learner-body">
                    <h1 className="learner-title">{path.title}</h1>
                    <p className="learner-lead">{company.name}</p>
                    {path.is_starter && path.starter_access === 'preview' && (
                        <p className="learner-lead">
                            During the free trial, each starter lesson includes 2 minutes of audio and script.
                        </p>
                    )}
                    {path.is_starter && path.starter_access === 'locked' && (
                        <p className="learner-lead">
                            The trial preview has ended. The full starter path opens after the company upgrades.
                        </p>
                    )}
                    {progress && (
                        <section className="learner-sum">
                            <div className="learner-sum-top">
                                <div>Your progress</div>
                                <div>{progress.label}</div>
                            </div>
                            <div className="learner-sum-count">{progress.percent}%</div>
                            <div
                                className="learner-seg"
                                aria-hidden="true"
                            >
                                {Array.from({ length: Math.max(progress.total, 1) }).map((_, index) => (
                                    <span key={index} className={index < progress.done ? 'on' : ''} />
                                ))}
                            </div>
                            {nextLesson && (
                                <Link
                                    href={lessonShow(
                                        {
                                            company: company.subdomain,
                                            lesson: nextLesson.lesson_id ?? nextLesson.id,
                                        },
                                        { query: { path: path.id } },
                                    )}
                                    className="learner-btn learner-btn-light mt-4"
                                >
                                    {progress.done > 0 ? 'Continue where you left off' : 'Start'}
                                </Link>
                            )}
                            {progress.status === 'Ready to sign' && path.has_terms && (
                                <Link href={pathSign(pathArgs)} className="learner-btn learner-btn-light mt-4">
                                    Read and sign
                                </Link>
                            )}
                            {progress.status === 'Ready to sign' && !path.has_terms && (
                                <p className="mt-4">
                                    Every lesson is done. The company still needs to add the terms before you can sign.
                                </p>
                            )}
                            {progress.status === 'Done' && pathCertificateId && (
                                <Link
                                    href={pathCertificateShow({
                                        company: company.subdomain,
                                        path_certificate: pathCertificateId,
                                    })}
                                    className="learner-btn learner-btn-light mt-4"
                                >
                                    View certificate
                                </Link>
                            )}
                        </section>
                    )}
                    <h2 className="text-2xl font-medium">Lessons</h2>
                    {path.is_starter ? (
                        <StarterPathOutline
                            modules={modules}
                            learner
                            lessonHref={(lesson) =>
                                lessonShow(
                                    {
                                        company: company.subdomain,
                                        lesson: lesson.lesson_id ?? lesson.id,
                                    },
                                    { query: { path: path.id } },
                                )
                            }
                        />
                    ) : (
                    <ul className="learner-rows">
                        {lessons.map((lesson) => (
                            lesson.kind === 'heading' ? (
                                <li key={lesson.id} className="marker">
                                    <h3 className="pt-5 pb-1 text-xl font-medium">{lesson.title}</h3>
                                </li>
                            ) : lesson.kind === 'subheading' ? (
                                <li key={lesson.id} className="marker">
                                    <h4 className="pt-3 pb-1 pl-4 text-base font-medium">{lesson.title}</h4>
                                </li>
                            ) : lesson.kind === 'break' ? (
                                <li key={lesson.id} className="marker py-3" aria-hidden="true">
                                    <hr className="border-[#8a8a99]" />
                                </li>
                            ) : lesson.open === false && !lesson.done ? (
                            <li key={lesson.id} className="waiting">
                                <div className="learner-wait">
                                    <span className="learner-no">{lesson.lesson_number}</span>
                                    <span>
                                        <b className="block text-lg font-medium">{lesson.title}</b>
                                        <small className="text-[#5f5f6c]">Finish the lesson before this one</small>
                                    </span>
                                </div>
                            </li>
                            ) : (
                            <li key={lesson.id} className={lesson.done ? 'done' : ''}>
                                <Link
                                    href={lessonShow(
                                        {
                                            company: company.subdomain,
                                            lesson: lesson.lesson_id ?? lesson.id,
                                        },
                                        { query: { path: path.id } },
                                    )}
                                >
                                    <span className="learner-no">{lesson.done ? '✓' : lesson.lesson_number}</span>
                                    <span>
                                        <b className="block text-lg font-medium">{lesson.title}</b>
                                        <small className="text-[#5f5f6c]">
                                            {lesson.done ? 'Done' : lesson.type === 'scorm' ? 'INTERACTIVE' : lessonTypeLabel(lesson.type ?? 'link')}
                                        </small>
                                    </span>
                                    <ChevronRight className="learner-go size-5" />
                                </Link>
                            </li>
                            )
                        ))}
                    </ul>
                    )}
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={path.title} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={path.title}
                        description={
                            path.deadline_days
                                ? `${company.name}. Finish within ${path.deadline_days} days of assignment.`
                                : `${company.name}.`
                        }
                    />
                    {canManage && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                className="min-h-11"
                                aria-label="Add a lesson"
                                onClick={openAddLesson}
                            >
                                <Plus />
                                Lesson
                            </Button>
                            {!path.is_starter && (
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11"
                                onClick={() => {
                                    setMarkerTitle('');
                                    setPosition(lessons.length + 1);
                                    setMarkerKind('heading');
                                }}
                            >
                                <Plus />
                                Subsection
                            </Button>
                            )}
                            {!path.is_starter && (
                            <>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11"
                                onClick={() => {
                                    setMarkerTitle('');
                                    setPosition(lessons.length + 1);
                                    setMarkerKind('subheading');
                                }}
                            >
                                <Plus />
                                Subtitle
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11"
                                onClick={() => {
                                    setPosition(lessons.length + 1);
                                    setMarkerKind('break');
                                }}
                            >
                                <Plus />
                                Break
                            </Button>
                            </>
                            )}
                        </div>
                    )}
                </div>

                {path.is_starter && (
                    <p className="text-sm text-muted-foreground">
                        {path.starter_access === 'preview'
                            ? 'During the free trial, each starter lesson includes 2 minutes of audio and script. Lessons you add stay fully available. Starter lessons stay locked.'
                            : path.starter_access === 'locked'
                              ? 'The trial preview has ended. The full starter path opens after you upgrade. Records stay available.'
                              : 'Starter lessons stay locked, except the text lessons where you add your company information. You can add your own lessons, reorder lessons inside a module or part, and remove a starter lesson.'}
                    </p>
                )}

                {progress && (
                    <section className="rounded-xl border p-5">
                        <div className="flex flex-wrap items-end justify-between gap-3">
                            <div>
                                <p className="text-muted-foreground text-sm">
                                    Your progress
                                </p>
                                <p className="mt-1 text-3xl font-semibold tracking-tight">
                                    {progress.percent}%
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <p className="text-sm">{progress.label}</p>
                                <Badge variant="secondary">{progress.status}</Badge>
                            </div>
                        </div>
                        <div
                            className="bg-muted mt-4 h-2 overflow-hidden rounded-full"
                            role="progressbar"
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={progress.percent}
                        >
                            <div
                                className="bg-primary h-full rounded-full"
                                style={{ width: `${progress.percent}%` }}
                            />
                        </div>
                        {nextLesson && (
                            <Button asChild size="lg" className="mt-5 min-h-11 w-full sm:w-fit">
                                <Link
                                    href={lessonShow(
                                        {
                                            company: company.subdomain,
                                            lesson: nextLesson.lesson_id ?? nextLesson.id,
                                        },
                                        { query: { path: path.id } },
                                    )}
                                >
                                    Continue with {nextLesson.title}
                                </Link>
                            </Button>
                        )}
                        {progress.status === 'Ready to sign' && path.has_terms && (
                            <div className="mt-5 grid gap-3">
                                <p className="text-sm">
                                    Every lesson in this path is done. Read the
                                    terms and sign to finish.
                                </p>
                                <Button asChild size="lg" className="min-h-11 w-full sm:w-fit">
                                    <Link href={pathSign(pathArgs)}>
                                        Read and sign
                                    </Link>
                                </Button>
                            </div>
                        )}
                        {progress.status === 'Ready to sign' && !path.has_terms && (
                            <p className="mt-5 text-sm">
                                Every lesson in this path is done. The company
                                still needs to add the terms and conditions
                                before you can sign.
                            </p>
                        )}
                        {progress.status === 'Done' && (
                            <div className="mt-5 grid gap-3">
                                <p className="text-sm">
                                    {path.is_starter
                                        ? 'You have finished this path and signed the policy.'
                                        : 'You have finished this path and signed the terms.'}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {pathCertificateId && (
                                        <Button asChild className="min-h-11 w-full sm:w-fit">
                                            <Link
                                                href={pathCertificateShow({
                                                    company: company.subdomain,
                                                    path_certificate:
                                                        pathCertificateId,
                                                })}
                                            >
                                                View certificate
                                            </Link>
                                        </Button>
                                    )}
                                    <Button asChild variant="outline" className="min-h-11 w-full sm:w-fit">
                                        <a href={recordsProof.url(company.subdomain)}>
                                            Download my proof
                                        </a>
                                    </Button>
                                </div>
                            </div>
                        )}
                    </section>
                )}

                <section className="grid gap-3">
                    <h2 className="text-base font-medium">
                        {progress ? 'Lessons to complete' : 'Lessons in this path'}
                    </h2>
                    {path.is_starter ? (
                        <StarterPathOutline
                            modules={modules}
                            lessonHref={(lesson) =>
                                lessonShow(
                                    {
                                        company: company.subdomain,
                                        lesson: lesson.lesson_id ?? lesson.id,
                                    },
                                    { query: { path: path.id } },
                                )
                            }
                            onMoveLesson={
                                canManage
                                    ? (module, part, group, index, direction) => {
                                          const next = [...group];
                                          const target = index + direction;

                                          if (target < 0 || target >= next.length) {
                                              return;
                                          }

                                          const [moved] = next.splice(index, 1);
                                          next.splice(target, 0, moved);
                                          router.post(
                                              reorderPathLessons.url(pathArgs),
                                              {
                                                  module_id: module.id,
                                                  part_id: part?.id ?? null,
                                                  item_ids: next.map((item) => item.id),
                                              },
                                              { preserveScroll: true },
                                          );
                                      }
                                    : undefined
                            }
                            onRemoveLesson={
                                canManage
                                    ? (lesson) =>
                                          router.delete(
                                              destroyPathLesson.url({
                                                  ...pathArgs,
                                                  path_lesson: lesson.id,
                                              }),
                                              { preserveScroll: true },
                                          )
                                    : undefined
                            }
                        />
                    ) : orderedLessons.length === 0 ? (
                        <p className="rounded-xl border px-4 py-5 text-sm text-muted-foreground">
                            No lessons have been added to this path yet.
                        </p>
                    ) : (
                        <ol className="grid gap-3">
                            {orderedLessons.map((lesson, index) => (
                                <li
                                    key={lesson.id}
                                    draggable={canManage}
                                    onDragStart={() => setDragIndex(index)}
                                    onDragOver={(event) => {
                                        if (canManage) {
                                            event.preventDefault();
                                        }
                                    }}
                                    onDrop={() => {
                                        if (dragIndex !== null) {
                                            moveLesson(dragIndex, index);
                                        }
                                        setDragIndex(null);
                                    }}
                                    onDragEnd={() => setDragIndex(null)}
                                >
                                    {canManage ? (
                                        <div className={`flex min-h-14 items-center gap-2 rounded-xl border p-3 text-sm sm:gap-3 sm:p-4 ${lesson.kind === 'heading' ? 'border-foreground/20 bg-muted/70' : lesson.kind === 'subheading' ? 'ml-6 border-foreground/15 bg-muted/40' : lesson.kind === 'break' ? 'border-dashed bg-muted/30' : ''}`}>
                                            <GripVertical
                                                className="text-muted-foreground size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span className="text-muted-foreground w-6">
                                                {lesson.kind === 'lesson' ? lesson.lesson_number : ''}
                                            </span>
                                            {lesson.kind === 'lesson' ? (
                                                <Link
                                                    href={lessonShow(
                                                        {
                                                            company: company.subdomain,
                                                            lesson: lesson.lesson_id ?? lesson.id,
                                                        },
                                                        { query: { path: path.id } },
                                                    )}
                                                    className="min-w-0 flex-1 font-medium underline-offset-4 hover:underline"
                                                >
                                                    {lesson.title}
                                                </Link>
                                            ) : lesson.kind === 'heading' || lesson.kind === 'subheading' ? (
                                                <p className={`min-w-0 flex-1 leading-snug ${lesson.kind === 'subheading' ? 'text-sm font-medium' : 'text-base font-semibold'}`}>
                                                    {lesson.title}
                                                </p>
                                            ) : (
                                                <div className="flex min-w-0 flex-1 items-center gap-3">
                                                    <hr className="flex-1 border-t-2 border-foreground/40" />
                                                    <span className="text-muted-foreground shrink-0">Section break</span>
                                                    <hr className="flex-1 border-t-2 border-foreground/40" />
                                                </div>
                                            )}
                                            <span className="text-muted-foreground shrink-0 text-xs font-medium tracking-wide uppercase">
                                                {lesson.kind === 'lesson'
                                                    ? `${lessonTypeLabel(lesson.type)}${lesson.locked ? ', locked' : ''}`
                                                    : lesson.kind === 'heading'
                                                      ? 'Subsection'
                                                      : lesson.kind === 'subheading'
                                                        ? 'Subtitle'
                                                        : 'Break'}
                                            </span>
                                            <div className="flex shrink-0 gap-1">
                                                {(lesson.kind === 'heading' || lesson.kind === 'subheading') && !lesson.starter && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        className="min-h-11"
                                                        onClick={() => {
                                                            setEditingHeading(lesson);
                                                            setMarkerTitle(lesson.title);
                                                        }}
                                                    >
                                                        Edit
                                                    </Button>
                                                )}
                                                {(lesson.kind !== 'lesson' || path.is_starter) && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        className="min-h-11"
                                                        onClick={() =>
                                                            router.delete(
                                                                lesson.kind === 'lesson'
                                                                    ? destroyPathLesson.url({
                                                                          ...pathArgs,
                                                                          path_lesson: lesson.id,
                                                                      })
                                                                    : destroyPathMarker.url({
                                                                          ...pathArgs,
                                                                          path_lesson: lesson.id,
                                                                      }),
                                                                { preserveScroll: true },
                                                            )
                                                        }
                                                    >
                                                        Remove
                                                    </Button>
                                                )}
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    className="min-h-11 min-w-11"
                                                    disabled={index === 0}
                                                    aria-label={`Move ${pathItemLabel(lesson)} up`}
                                                    onClick={() => moveLesson(index, index - 1)}
                                                >
                                                    <ChevronUp />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    className="min-h-11 min-w-11"
                                                    disabled={index === orderedLessons.length - 1}
                                                    aria-label={`Move ${pathItemLabel(lesson)} down`}
                                                    onClick={() => moveLesson(index, index + 1)}
                                                >
                                                    <ChevronDown />
                                                </Button>
                                            </div>
                                        </div>
                                    ) : (
                                        <Link
                                            href={lessonShow(
                                                {
                                                    company: company.subdomain,
                                                    lesson: lesson.id,
                                                },
                                                { query: { path: path.id } },
                                            )}
                                            className="hover:bg-accent flex min-h-14 items-center gap-3 rounded-xl border p-4 text-sm"
                                        >
                                            <span className="text-muted-foreground w-6">
                                                {lesson.position}
                                            </span>
                                            <span className="flex-1 font-medium">
                                                {lesson.title}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {lessonTypeLabel(lesson.type)}
                                            </span>
                                            {progress && (
                                                <Badge
                                                    variant={lesson.done ? 'default' : 'outline'}
                                                    className={lesson.done ? 'min-h-7 px-2.5 text-sm' : undefined}
                                                >
                                                    {lesson.done && <Check />}
                                                    {lesson.done ? 'Done' : 'Still to do'}
                                                </Badge>
                                            )}
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ol>
                    )}
                </section>

                {canManage && !path.is_starter && (
                    <section className="rounded-xl border p-5">
                        <Heading
                            variant="small"
                            title="Terms and conditions"
                            description="Learners read and sign these terms after every lesson in this path is done. Saving new wording does not change certificates already signed."
                        />
                        <Form
                            {...updatePathTerms.form(pathArgs)}
                            className="mt-4 grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <input
                                        type="hidden"
                                        name="terms_html"
                                        value={termsHtml}
                                    />
                                    <TermsEditor
                                        value={termsHtml}
                                        onChange={setTermsHtml}
                                    />
                                    <InputError message={errors.terms_html} />
                                    <Button
                                        type="submit"
                                        className="min-h-11 w-fit"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        Save terms
                                    </Button>
                                </>
                            )}
                        </Form>
                    </section>
                )}

                {canManage && (
                    <Dialog open={addOpen} onOpenChange={setAddOpen}>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>Add a lesson</DialogTitle>
                                <DialogDescription>
                                    Choose the lesson and where it goes in this path.
                                </DialogDescription>
                            </DialogHeader>
                            {availableLessons.length === 0 ? (
                                <div className="grid gap-4">
                                    <p className="text-sm text-muted-foreground">
                                        Every lesson in this company is already in this path.
                                    </p>
                                    <DialogFooter>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="min-h-11"
                                            onClick={() => setAddOpen(false)}
                                        >
                                            Close
                                        </Button>
                                        <Button asChild className="min-h-11">
                                            <Link href={lessonsIndex(company.subdomain)}>
                                                Create a lesson
                                            </Link>
                                        </Button>
                                    </DialogFooter>
                                </div>
                            ) : (
                                <Form
                                    {...storePathLesson.form(pathArgs)}
                                    className="grid gap-4"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="path-lesson">Lesson</Label>
                                                <select
                                                    id="path-lesson"
                                                    name="lesson_id"
                                                    required
                                                    value={lessonId}
                                                    onChange={(event) =>
                                                        setLessonId(Number(event.target.value))
                                                    }
                                                    className="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                                >
                                                    {availableLessons.map((lesson) => (
                                                        <option key={lesson.id} value={lesson.id}>
                                                            {lesson.title} ({lessonTypeLabel(lesson.type)})
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError message={errors.lesson_id} />
                                            </div>
                                            {path.is_starter ? (
                                                <>
                                                    <div className="grid gap-2">
                                                        <Label htmlFor="path-lesson-module">Module</Label>
                                                        <select
                                                            id="path-lesson-module"
                                                            name="module_id"
                                                            required
                                                            value={moduleId}
                                                            onChange={(event) => {
                                                                setModuleId(Number(event.target.value));
                                                                setPartId('');
                                                            }}
                                                            className="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                                        >
                                                            {modules.map((module) => (
                                                                <option key={module.id} value={module.id}>
                                                                    {module.title}
                                                                </option>
                                                            ))}
                                                        </select>
                                                        <InputError message={errors.module_id} />
                                                    </div>
                                                    <div className="grid gap-2">
                                                        <Label htmlFor="path-lesson-part">Part</Label>
                                                        <select
                                                            id="path-lesson-part"
                                                            name="part_id"
                                                            value={partId}
                                                            onChange={(event) =>
                                                                setPartId(event.target.value === '' ? '' : Number(event.target.value))
                                                            }
                                                            className="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                                        >
                                                            <option value="">Module intro</option>
                                                            {(modules.find((module) => module.id === moduleId)?.parts ?? []).map((part) => (
                                                                <option key={part.id} value={part.id}>
                                                                    {part.title}
                                                                </option>
                                                            ))}
                                                        </select>
                                                        <InputError message={errors.part_id} />
                                                    </div>
                                                </>
                                            ) : (
                                            <div className="grid gap-2">
                                                <Label htmlFor="path-lesson-order">Order</Label>
                                                <select
                                                    id="path-lesson-order"
                                                    name="position"
                                                    required
                                                    value={position}
                                                    onChange={(event) =>
                                                        setPosition(Number(event.target.value))
                                                    }
                                                    className="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                                >
                                                    <option value={1}>1. First</option>
                                                    {orderedLessons.map((lesson, index) => (
                                                        <option
                                                            key={lesson.id}
                                                            value={index + 2}
                                                        >
                                                            {index + 2}. After {pathItemLabel(lesson)}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError message={errors.position} />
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
                                                    Add to path
                                                </Button>
                                            </DialogFooter>
                                        </>
                                    )}
                                </Form>
                            )}
                        </DialogContent>
                    </Dialog>
                )}

                {canManage && (
                    <Dialog
                        open={markerKind !== null || editingHeading !== null}
                        onOpenChange={(open) => {
                            if (!open) {
                                setMarkerKind(null);
                                setEditingHeading(null);
                            }
                        }}
                    >
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>
                                    {editingHeading
                                        ? editingHeading.kind === 'subheading'
                                            ? 'Edit subtitle'
                                            : 'Edit subsection title'
                                        : markerKind === 'break'
                                          ? 'Add a section break'
                                          : markerKind === 'subheading'
                                            ? 'Add a subtitle'
                                            : 'Add a subsection title'}
                                </DialogTitle>
                                <DialogDescription>
                                    {markerKind === 'break'
                                        ? 'A break line separates parts of this path. It does not count as a lesson.'
                                        : markerKind === 'subheading' || editingHeading?.kind === 'subheading'
                                          ? 'A subtitle sits under the subsection above it. It does not count as a lesson.'
                                          : 'A subsection title groups the lessons that follow. It does not count as a lesson.'}
                                </DialogDescription>
                            </DialogHeader>
                            <Form
                                {...(editingHeading
                                    ? updatePathMarker.form({
                                          ...pathArgs,
                                          path_lesson: editingHeading.id,
                                      })
                                    : storePathMarker.form(pathArgs))}
                                className="grid gap-4"
                                onSuccess={() => {
                                    setMarkerKind(null);
                                    setEditingHeading(null);
                                }}
                            >
                                {({ processing, errors }) => (
                                    <>
                                        {!editingHeading && (
                                            <input type="hidden" name="kind" value={markerKind ?? 'heading'} />
                                        )}
                                        {(editingHeading || markerKind === 'heading' || markerKind === 'subheading') && (
                                            <div className="grid gap-2">
                                                <Label htmlFor="path-marker-title">Title</Label>
                                                <Input
                                                    id="path-marker-title"
                                                    name="title"
                                                    value={markerTitle}
                                                    onChange={(event) => setMarkerTitle(event.target.value)}
                                                    required
                                                    maxLength={120}
                                                />
                                                <InputError message={errors.title} />
                                            </div>
                                        )}
                                        {!editingHeading && (
                                            <div className="grid gap-2">
                                                <Label htmlFor="path-marker-order">Order</Label>
                                                <select
                                                    id="path-marker-order"
                                                    name="position"
                                                    required
                                                    value={position}
                                                    onChange={(event) => setPosition(Number(event.target.value))}
                                                    className="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                                >
                                                    <option value={1}>1. First</option>
                                                    {orderedLessons.map((item, index) => (
                                                        <option key={item.id} value={index + 2}>
                                                            {index + 2}. After {pathItemLabel(item)}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError message={errors.position} />
                                            </div>
                                        )}
                                        <DialogFooter>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="min-h-11"
                                                onClick={() => {
                                                    setMarkerKind(null);
                                                    setEditingHeading(null);
                                                }}
                                            >
                                                Cancel
                                            </Button>
                                            <Button type="submit" className="min-h-11" disabled={processing}>
                                                {processing && <Spinner />}
                                                {editingHeading ? 'Save title' : 'Add to path'}
                                            </Button>
                                        </DialogFooter>
                                    </>
                                )}
                            </Form>
                        </DialogContent>
                    </Dialog>
                )}

                {canManage && (
                    <section>
                        <div className="rounded-xl border p-5">
                            <Heading
                                variant="small"
                                title="Assign this path"
                                description="Choose a person in this company."
                            />
                            {!canAssign && (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    Upgrade on the Subscription page before
                                    assigning a new path.
                                </p>
                            )}
                            <Form
                                {...storeAssignment.form(pathArgs)}
                                resetOnSuccess
                                className="mt-4 grid gap-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="assign-person">Person</Label>
                                            <select
                                                id="assign-person"
                                                name="user_id"
                                                required
                                                className="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                            >
                                                {people.map((person) => (
                                                    <option key={person.id} value={person.id}>
                                                        {person.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError message={errors.user_id} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="assign-due">Due date (optional)</Label>
                                            <Input
                                                id="assign-due"
                                                name="due_date"
                                                type="date"
                                            />
                                            <InputError message={errors.due_date} />
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={
                                                processing ||
                                                lessons.length === 0 ||
                                                !canAssign
                                            }
                                        >
                                            {processing && <Spinner />}
                                            Assign path
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </div>
                    </section>
                )}

                {canManage && (
                    <section className="overflow-hidden rounded-xl border">
                        <div className="border-b px-4 py-3">
                            <h2 className="text-base font-medium">Assigned to</h2>
                        </div>
                        {assignments.length === 0 ? (
                            <p className="px-4 py-5 text-sm text-muted-foreground">
                                This path has not been assigned yet.
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="px-4 py-3 font-medium">Name</th>
                                        <th className="px-4 py-3 font-medium">Email</th>
                                        <th className="px-4 py-3 font-medium">Progress</th>
                                        <th className="px-4 py-3 font-medium">Status</th>
                                        <th className="px-4 py-3 font-medium">Certificate</th>
                                        <th className="px-4 py-3 font-medium">Due</th>
                                        <th className="px-4 py-3 font-medium">Reset</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {assignments.map((assignment) => (
                                        <tr
                                            key={assignment.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="px-4 py-3">
                                                {assignment.name}
                                                {assignment.repeat_number > 1 ? ` · Take ${assignment.repeat_number}` : ''}
                                            </td>
                                            <td className="px-4 py-3">{assignment.email}</td>
                                            <td className="px-4 py-3">{assignment.progress}</td>
                                            <td className="px-4 py-3">
                                                {assignment.status}
                                            </td>
                                            <td className="px-4 py-3">
                                                {assignment.path_certificate_id ? (
                                                    <Link
                                                        href={pathCertificateShow({
                                                            company:
                                                                company.subdomain,
                                                            path_certificate:
                                                                assignment.path_certificate_id,
                                                        })}
                                                        className="underline-offset-4 hover:underline"
                                                    >
                                                        View certificate
                                                    </Link>
                                                ) : (
                                                    'Not signed'
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                {assignment.due_date ?? 'Not set'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <ResetProgressButton
                                                    action={resetAssignmentProgress.url({
                                                        company: company.subdomain,
                                                        assignment: assignment.id,
                                                    })}
                                                    title={`Reset ${path.title}`}
                                                    description={`Reset ${assignment.name}'s progress on ${path.title}. They will need to complete the lessons again. The assignment and due date stay in place.`}
                                                    label="Reset path"
                                                    confirmLabel="Reset path"
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

PathShow.layout = (props: PathShowProps) => ({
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
            title: 'Learning paths',
            href: pathsIndex(props.company.subdomain),
        },
        {
            title: props.path.title,
            href: pathShow({
                company: props.company.subdomain,
                learning_path: props.path.id,
            }),
        },
    ],
});
