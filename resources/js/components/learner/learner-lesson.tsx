import { Form, Link, router } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import AudioPlayer, { type AudioPayload } from '@/components/audio-player';
import LessonDoneNote from '@/components/learner/lesson-done-note';
import LessonRating from '@/components/learner/lesson-rating';
import LessonBody from '@/components/lesson-body';
import SymbolLesson, { type SymbolLessonPayload } from '@/components/symbol-lesson';
import ReferencePreview from '@/components/reference-preview';
import PolicyPlayer, { type PolicyPayload } from '@/components/policy-player';
import QuizPlayer from '@/components/quiz-player';
import type { QuizPayload } from '@/components/quiz-editor';
import ScormPlayer from '@/components/scorm-player';
import StarterAccessNotice from '@/components/starter-access-notice';
import InputError from '@/components/input-error';
import { Spinner } from '@/components/ui/spinner';
import { show as certificateShow } from '@/routes/companies/certificates';
import { complete, show as lessonShow } from '@/routes/companies/lessons';
import { store as storeCertificate } from '@/routes/companies/lessons/certificate';
import { index as pathsIndex, show as pathShow } from '@/routes/companies/paths';

type LearnerLessonProps = {
    company: { name: string; subdomain: string };
    lesson: {
        id: number;
        title: string;
        hide_title?: boolean;
        type: string;
        body: string | null;
        body_html: string | null;
        reference_html?: string | null;
        url: string | null;
        provider: string | null;
        symbols?: SymbolLessonPayload | null;
    };
    starterBlocked?: boolean;
    sequenceBlocked?: boolean;
    waitingOn?: { id: number; title: string } | null;
    starterAccess?: string;
    canUpgrade?: boolean;
    canComplete: boolean;
    completed: boolean;
    canUploadCertificate: boolean;
    certificate: {
        id: number;
        original_name: string;
        expires_on: string | null;
    } | null;
    returnPath: { id: number; title: string } | null;
    lessonPlace: { number: number; total: number } | null;
    nextLesson: { id: number; title: string } | null;
    scorm: {
        version: '1.2' | '2004';
        launchUrl: string;
        commitUrl: string;
        cmi: Record<string, string>;
        learnerId: string;
        learnerName: string;
        canTrack: boolean;
    } | null;
    audio: AudioPayload | null;
    quiz: QuizPayload | null;
    policy: PolicyPayload | null;
    feedback: {
        ask: boolean;
        stars: number | null;
        skipped: boolean;
    } | null;
};

function embedUrl(url: string | null, provider: string | null): string | null {
    if (!url) {
        return null;
    }

    try {
        const parsed = new URL(url);

        if (provider === 'youtube') {
            const id =
                parsed.hostname === 'youtu.be'
                    ? parsed.pathname.slice(1)
                    : parsed.searchParams.get('v') ?? parsed.pathname.split('/').pop();

            return id ? `https://www.youtube.com/embed/${id}` : null;
        }

        if (provider === 'vimeo') {
            const id = parsed.pathname.split('/').filter(Boolean).pop();

            return id ? `https://player.vimeo.com/video/${id}` : null;
        }
    } catch {
        return null;
    }

    return null;
}

function LessonFrame({
    backHref,
    backLabel,
    place,
    children,
    action,
}: {
    backHref: string;
    backLabel: string;
    place: string | null;
    children: ReactNode;
    action?: ReactNode;
}) {
    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <header className="learner-top">
                <Link href={backHref}>
                    <ChevronLeft className="size-6" />
                    {backLabel}
                </Link>
                {place && <span>{place}</span>}
            </header>
            <div className="learner-body">{children}</div>
            {action && <div className="learner-act">{action}</div>}
        </div>
    );
}

export default function LearnerLesson(props: LearnerLessonProps) {
    const {
        company,
        lesson,
        starterBlocked = false,
        sequenceBlocked = false,
        waitingOn = null,
        starterAccess = 'full',
        canUpgrade = false,
        canComplete,
        completed,
        canUploadCertificate,
        certificate,
        returnPath,
        lessonPlace,
        nextLesson,
        scorm,
        audio,
        quiz,
        policy,
        feedback,
    } = props;
    const bodyRef = useRef<HTMLDivElement | null>(null);
    const [fontScale, setFontScale] = useState(1);
    const [endLessonId, setEndLessonId] = useState<number | null>(null);
    const reachedEnd = endLessonId === lesson.id;
    const saveStarted = useRef<number | null>(null);
    const [openedTraining, setOpenedTraining] = useState(false);
    const [confirmed, setConfirmed] = useState(false);
    const [finishTried, setFinishTried] = useState(false);
    const [audioStage, setAudioStage] = useState(false);
    const [justFinished, setJustFinished] = useState(false);
    const lessonFinished = completed || justFinished;

    useEffect(() => {
        setJustFinished(false);
    }, [lesson.id]);
    const backHref = returnPath
        ? pathShow({ company: company.subdomain, learning_path: returnPath.id })
        : pathsIndex(company.subdomain);
    const backLabel = returnPath ? returnPath.title : 'Learning paths';
    const place = lessonPlace
        ? `Lesson ${lessonPlace.number} of ${lessonPlace.total}`
        : null;
    const nextHref = nextLesson
        ? lessonShow(
              { company: company.subdomain, lesson: nextLesson.id },
              returnPath ? { query: { path: returnPath.id } } : undefined,
          )
        : backHref;
    const videoEmbed = lesson.type === 'video' ? embedUrl(lesson.url, lesson.provider) : null;

    useEffect(() => {
        const body = bodyRef.current;

        if (lesson.type !== 'text' || !body) {
            return;
        }

        const check = () => {
            const frame = body.querySelector('iframe');

            if (frame instanceof HTMLIFrameElement && frame.dataset.ready !== 'true') {
                return;
            }

            if (body.scrollTop + body.clientHeight >= body.scrollHeight - 24) {
                setEndLessonId(lesson.id);
            }
        };

        check();
        body.addEventListener('scroll', check);
        body.addEventListener('lesson-preview-ready', check);
        window.addEventListener('resize', check);

        return () => {
            body.removeEventListener('scroll', check);
            body.removeEventListener('lesson-preview-ready', check);
            window.removeEventListener('resize', check);
        };
    }, [fontScale, lesson.id, lesson.type, lesson.body_html]);

    useEffect(() => {
        if (lesson.type !== 'text' || completed || !canComplete || !reachedEnd) {
            return;
        }

        if (saveStarted.current === lesson.id) {
            return;
        }

        saveStarted.current = lesson.id;
        router.post(
            returnPath
                ? `${complete.url({ company: company.subdomain, lesson: lesson.id })}?path=${returnPath.id}`
                : complete.url({ company: company.subdomain, lesson: lesson.id }),
            {},
            {
                preserveScroll: true,
                onError: () => {
                    saveStarted.current = null;
                },
            },
        );
    }, [canComplete, company.subdomain, completed, lesson.id, lesson.type, reachedEnd, returnPath]);

    const ratingBlock = lesson.type !== 'text' && lesson.type !== 'quiz' && lesson.type !== 'policy' && lessonFinished && feedback ? (
        <LessonRating
            company={company.subdomain}
            lessonId={lesson.id}
            pathId={returnPath?.id}
            stars={feedback.stars}
        />
    ) : null;
    const doneAction = lessonFinished ? (
        <>
            {ratingBlock}
            {nextLesson && (
                <Link href={nextHref} className="learner-btn">
                    Next lesson
                </Link>
            )}
            <Link href={backHref} className="learner-btn learner-btn-outline">
                Back to {backLabel}
            </Link>
        </>
    ) : null;
    const reviewAction = lessonFinished ? (
        <>
            {ratingBlock}
            {nextLesson ? (
                <Link href={nextHref} className="learner-btn">
                    Next lesson
                </Link>
            ) : (
                <Link href={backHref} className="learner-btn learner-btn-outline">
                    Back to {backLabel}
                </Link>
            )}
        </>
    ) : null;

    if (starterBlocked) {
        return (
            <div className="learner-body">
                <h1 className="learner-title">{lesson.title}</h1>
                <div className="mt-6">
                    <StarterAccessNotice
                        access={starterAccess}
                        canUpgrade={canUpgrade}
                        upgradeHref={`/companies/${company.subdomain}/subscription`}
                    />
                </div>
            </div>
        );
    }

    if (sequenceBlocked) {
        const waitingHref = waitingOn
            ? lessonShow(
                  { company: company.subdomain, lesson: waitingOn.id },
                  returnPath ? { query: { path: returnPath.id } } : undefined,
              )
            : backHref;

        return (
            <LessonFrame backHref={backHref} backLabel={backLabel} place={null}>
                <h1 className="learner-title">{lesson.title}</h1>
                <p className="learner-lead">
                    {waitingOn
                        ? `This lesson opens after ${waitingOn.title}.`
                        : 'This lesson opens after the one before it.'}
                </p>
                <div className="mt-6 grid gap-3">
                    <Link href={waitingHref} className="learner-btn">
                        {waitingOn ? `Go to ${waitingOn.title}` : 'Back to the path'}
                    </Link>
                    <Link href={backHref} className="learner-btn learner-btn-outline">
                        Back to {backLabel}
                    </Link>
                </div>
            </LessonFrame>
        );
    }

    if (lesson.type === 'reference') {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <header className="learner-top">
                    <Link href={backHref}>
                        <ChevronLeft className="size-6" />
                        {backLabel}
                    </Link>
                </header>
                {lesson.hide_title ? (
                    <h1 className="sr-only">{lesson.title}</h1>
                ) : (
                    <div className="px-5 pt-5">
                        <h1 className="learner-title">{lesson.title}</h1>
                        <p className="learner-lead">References, sources, and contact numbers. You can review this after you sign.</p>
                    </div>
                )}
                <div className="min-h-0 flex-1">
                    <ReferencePreview html={lesson.reference_html ?? ''} title={lesson.title} fill />
                </div>
            </div>
        );
    }

    if (lesson.type === 'text') {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <header className="learner-top">
                    <Link href={backHref}>
                        <ChevronLeft className="size-6" />
                        {backLabel}
                    </Link>
                    <button
                        type="button"
                        onClick={() => setFontScale((value) => (value > 1.2 ? 1 : value > 1 ? 1.3 : 1.15))}
                    >
                        {fontScale > 1.2 ? 'Normal text' : 'Bigger text'}
                    </button>
                </header>
                <div
                    ref={bodyRef}
                    className="learner-body learner-read"
                    style={{ ['--learner-fs' as string]: fontScale }}
                    onScroll={(event) => {
                        const body = event.currentTarget;
                        if (body.scrollTop + body.clientHeight >= body.scrollHeight - 24) {
                            setEndLessonId(lesson.id);
                        }
                    }}
                >
                    <h1 className={lesson.hide_title ? 'sr-only' : 'learner-title'}>{lesson.title}</h1>
                    {completed && <LessonDoneNote />}
                    <div className={lesson.hide_title ? undefined : 'mt-5'}>
                        {lesson.symbols ? (
                            <SymbolLesson lesson={lesson.symbols} />
                        ) : (
                            <LessonBody
                                body={lesson.body}
                                html={lesson.body_html}
                                title={lesson.title}
                                plain
                                fontScale={fontScale}
                            />
                        )}
                    </div>
                </div>
                {(completed || (!canComplete && reachedEnd)) && (
                    <div className="learner-act">
                        {completed ? (
                            doneAction
                        ) : (
                            <Link href={backHref} className="learner-btn learner-btn-outline">
                                Back to {backLabel}
                            </Link>
                        )}
                    </div>
                )}
            </div>
        );
    }

    if (lesson.type === 'video') {
        return (
            <LessonFrame
                backHref={backHref}
                backLabel={backLabel}
                place={place}
                action={
                    completed ? (
                        doneAction
                    ) : canComplete ? (
                        <CompleteButton company={company.subdomain} lessonId={lesson.id} pathId={returnPath?.id} label="I've watched this" />
                    ) : undefined
                }
            >
                {videoEmbed ? (
                    <iframe
                        title={lesson.title}
                        src={videoEmbed}
                        className="aspect-video w-full rounded-md bg-black"
                        allow="autoplay; fullscreen"
                        allowFullScreen
                    />
                ) : lesson.url ? (
                    <a href={lesson.url} target="_blank" rel="noreferrer" className="learner-btn">
                        Open the video
                    </a>
                ) : null}
                <h1 className="learner-title mt-6">{lesson.title}</h1>
                {completed ? (
                    <LessonDoneNote />
                ) : (
                    <p className="learner-lead">Watch the video, then confirm when you are done.</p>
                )}
            </LessonFrame>
        );
    }

    if (lesson.type === 'link') {
        return (
            <LessonFrame
                backHref={backHref}
                backLabel={backLabel}
                place={place}
                action={
                    completed ? (
                        doneAction
                    ) : canComplete ? (
                        <>
                            {finishTried && !confirmed && (
                                <p className="text-base font-semibold text-[#b3261e]">
                                    Tick the box to confirm you completed this training.
                                </p>
                            )}
                            {confirmed ? (
                                <CompleteButton
                                    company={company.subdomain}
                                    lessonId={lesson.id}
                                    pathId={returnPath?.id}
                                    label="Finish"
                                />
                            ) : (
                                <button
                                    type="button"
                                    className="learner-btn"
                                    onClick={() => setFinishTried(true)}
                                >
                                    Finish
                                </button>
                            )}
                        </>
                    ) : undefined
                }
            >
                <h1 className="learner-title">{lesson.title}</h1>
                <p className="learner-lead">
                    You will do this training with another company. Then come back here.
                </p>
                <ol className="mt-6 grid gap-4">
                    <li className="learner-card">
                        <b className="block text-xl">1. Do the training</b>
                        <p className="mt-1 text-[#5f5f6c]">It opens in a new tab.</p>
                        {lesson.url && (
                            <a
                                href={lesson.url}
                                target="_blank"
                                rel="noreferrer"
                                className={`learner-btn mt-4 ${openedTraining ? 'learner-btn-outline' : ''}`}
                                onClick={() => setOpenedTraining(true)}
                            >
                                {openedTraining ? 'Open it again' : 'Open the training'}
                            </a>
                        )}
                    </li>
                    <li className="learner-card">
                        <b className="block text-xl">2. Add your certificate</b>
                        <p className="mt-1 text-[#5f5f6c]">
                            {certificate
                                ? 'A certificate is already on file.'
                                : 'Optional. Take a picture of it, or choose a file.'}
                        </p>
                        {certificate && (
                            <a
                                href={certificateShow.url({
                                    company: company.subdomain,
                                    certificate: certificate.id,
                                })}
                                className="mt-3 inline-block font-semibold underline"
                            >
                                {certificate.original_name}
                            </a>
                        )}
                        {canUploadCertificate && (
                            <Form
                                {...storeCertificate.form({
                                    company: company.subdomain,
                                    lesson: lesson.id,
                                })}
                                encType="multipart/form-data"
                                className="mt-4 grid gap-3"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <input
                                            name="certificate"
                                            type="file"
                                            accept=".pdf,.jpg,.jpeg,.png,.webp"
                                            required
                                            className="text-base"
                                        />
                                        <InputError message={errors.certificate} />
                                        <label className="grid gap-2 font-semibold">
                                            Expiry date (optional)
                                            <input name="expires_on" type="date" className="min-h-14 rounded-md border border-[#8a8a99] px-3" />
                                        </label>
                                        <InputError message={errors.expires_on} />
                                        <button type="submit" className="learner-btn learner-btn-outline" disabled={processing}>
                                            {processing && <Spinner />}
                                            Add certificate
                                        </button>
                                    </>
                                )}
                            </Form>
                        )}
                    </li>
                    <li className="learner-card">
                        <b className="block text-xl">3. Confirm</b>
                        <label className="mt-3 flex items-start gap-3 text-lg">
                            <input
                                type="checkbox"
                                className="mt-1 size-7"
                                checked={confirmed}
                                onChange={(event) => setConfirmed(event.target.checked)}
                            />
                            <span>Yes, I completed this training.</span>
                        </label>
                    </li>
                </ol>
            </LessonFrame>
        );
    }

    if (lesson.type === 'scorm' && scorm) {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <header className="learner-top">
                    <Link href={backHref}>
                        <ChevronLeft className="size-6" />
                        {backLabel}
                    </Link>
                    <span>Your place is saved</span>
                </header>
                <div className="min-h-0 flex-1">
                    <ScormPlayer
                        title={lesson.title}
                        version={scorm.version}
                        launchUrl={scorm.launchUrl}
                        commitUrl={scorm.commitUrl}
                        cmi={scorm.cmi}
                        learnerId={scorm.learnerId}
                        learnerName={scorm.learnerName}
                        canTrack={scorm.canTrack}
                        learner
                    />
                </div>
                {completed && (
                    <div className="learner-act">
                        <LessonDoneNote />
                        {reviewAction}
                    </div>
                )}
            </div>
        );
    }

    if (lesson.type === 'audio' && audio) {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <header className={audioStage ? 'learner-top learner-top-stage' : 'learner-top'}>
                    <Link href={backHref}>
                        <ChevronLeft className="size-6" />
                        {backLabel}
                    </Link>
                    {place && <span>{place}</span>}
                </header>
                <div className="flex min-h-0 flex-1 flex-col">
                    <AudioPlayer
                        title={lesson.title}
                        lessonId={lesson.id}
                        audio={audio}
                        preview={!audio.can_track}
                        learner
                        lessonCompleted={lessonFinished}
                        onStageChange={setAudioStage}
                        onLessonComplete={() => setJustFinished(true)}
                    />
                </div>
                {lessonFinished && (
                    <div className="learner-act">
                        <LessonDoneNote />
                        {reviewAction}
                    </div>
                )}
            </div>
        );
    }

    if (lesson.type === 'quiz' && quiz) {
        return (
            <QuizPlayer
                quiz={quiz}
                learner
                backHref={backHref}
                backLabel={backLabel}
                place={place}
                title={lesson.title}
                nextHref={nextLesson ? nextHref : null}
                footer={ratingBlock}
            />
        );
    }

    if (lesson.type === 'policy' && policy) {
        return (
            <PolicyPlayer
                body={lesson.body}
                html={lesson.body_html}
                policy={policy}
                learner
                backHref={backHref}
                backLabel={backLabel}
                place={place}
                title={lesson.title}
                nextHref={nextLesson ? nextHref : null}
                footer={ratingBlock}
            />
        );
    }

    return (
        <LessonFrame backHref={backHref} backLabel={backLabel} place={place}>
            <h1 className="learner-title">{lesson.title}</h1>
            <p className="learner-lead">This lesson is not ready yet.</p>
        </LessonFrame>
    );
}

function CompleteButton({
    company,
    lessonId,
    pathId,
    label,
    disabled = false,
}: {
    company: string;
    lessonId: number;
    pathId?: number;
    label: string;
    disabled?: boolean;
}) {
    return (
        <Form
            action={
                pathId
                    ? `${complete.url({ company, lesson: lessonId })}?path=${pathId}`
                    : complete.url({ company, lesson: lessonId })
            }
            method="post"
        >
            {({ processing }) => (
                <button type="submit" className="learner-btn" disabled={processing || disabled}>
                    {processing && <Spinner />}
                    {label}
                </button>
            )}
        </Form>
    );
}
