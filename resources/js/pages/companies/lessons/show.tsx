import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import HideTitleToggle from '@/components/hide-title-toggle';
import InputError from '@/components/input-error';
import AudioEditor from '@/components/audio-editor';
import AudioPlayer, { type AudioPayload } from '@/components/audio-player';
import LearnerLesson from '@/components/learner/learner-lesson';
import LessonBody from '@/components/lesson-body';
import SymbolLesson, { type SymbolLessonPayload } from '@/components/symbol-lesson';
import ReferencePreview from '@/components/reference-preview';
import PolicyPlayer, { type PolicyPayload } from '@/components/policy-player';
import QuizEditor, { type QuizPayload } from '@/components/quiz-editor';
import QuizPlayer from '@/components/quiz-player';
import ScormPlayer from '@/components/scorm-player';
import StarterAccessNotice from '@/components/starter-access-notice';
import TermsEditor from '@/components/terms-editor';
import TextLessonEditor from '@/components/text-lesson-editor';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { show as certificateShow } from '@/routes/companies/certificates';
import { index as companiesIndex, show as companyShow } from '@/routes/companies';
import {
    complete,
    index as lessonsIndex,
    show as lessonShow,
} from '@/routes/companies/lessons';
import { store as storeCertificate } from '@/routes/companies/lessons/certificate';
import { index as pathsIndex, show as pathShow } from '@/routes/companies/paths';

type LessonShowProps = {
    company: {
        name: string;
        subdomain: string;
    };
    lesson: {
        id: number;
        title: string;
        hide_title: boolean;
        type: string;
        body: string | null;
        body_html: string | null;
        editor_html: string;
        reference_html: string | null;
        url: string | null;
        provider: string | null;
        symbols: SymbolLessonPayload | null;
    };
    canManage: boolean;
    canComplete: boolean;
    completed: boolean;
    completionLabel: string | null;
    canUploadCertificate: boolean;
    certificate: {
        id: number;
        original_name: string;
        expires_on: string | null;
    } | null;
    returnPath: {
        id: number;
        title: string;
    } | null;
    lessonPlace: {
        number: number;
        total: number;
    } | null;
    nextLesson: {
        id: number;
        title: string;
    } | null;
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
    canEditAudio: boolean;
    locked: boolean;
    canEditStarterText: boolean;
    starterAccess: string;
    starterBlocked: boolean;
    sequenceBlocked: boolean;
    waitingOn: { id: number; title: string } | null;
    canUpgrade: boolean;
    quiz: QuizPayload | null;
    policy: PolicyPayload | null;
    policyDetails: {
        owner_name: string | null;
        owner_phone: string | null;
        safety_rep: string | null;
        first_aid: string | null;
        policy_date: string | null;
    } | null;
    feedback: {
        ask: boolean;
        stars: number | null;
        skipped: boolean;
    } | null;
};

function lessonTypeLabel(type: string, provider: string | null): string {
    if (type === 'text') {
        return 'Text lesson';
    }

    if (type === 'video') {
        return provider === 'vimeo' ? 'Vimeo lesson' : 'YouTube lesson';
    }

    if (type === 'scorm') {
        return 'SCORM lesson';
    }

    if (type === 'audio') {
        return 'Audio lesson';
    }

    if (type === 'quiz') {
        return 'Quiz lesson';
    }

    if (type === 'policy') {
        return 'Policy lesson';
    }

    if (type === 'reference') {
        return 'Reference page';
    }

    return 'Link to another site';
}

export default function LessonShow({
    company,
    lesson,
    canManage,
    canComplete,
    completed,
    completionLabel,
    canUploadCertificate,
    certificate,
    returnPath,
    lessonPlace,
    nextLesson,
    scorm,
    audio,
    canEditAudio,
    locked,
    canEditStarterText,
    starterAccess,
    starterBlocked,
    sequenceBlocked,
    waitingOn,
    canUpgrade,
    quiz,
    policy,
    policyDetails,
    feedback,
}: LessonShowProps) {
    const [editorHtml, setEditorHtml] = useState(lesson.editor_html);
    const [hideTitle, setHideTitle] = useState(lesson.hide_title);

    useEffect(() => {
        setEditorHtml(lesson.editor_html);
    }, [lesson.editor_html]);

    useEffect(() => {
        setHideTitle(lesson.hide_title);
    }, [lesson.hide_title]);
    const completeLabel =
        lesson.type === 'link' ? 'Yes, I completed this' : 'Mark complete';
    const backHref = returnPath
        ? pathShow({
              company: company.subdomain,
              learning_path: returnPath.id,
          })
        : canManage
          ? lessonsIndex(company.subdomain)
          : pathsIndex(company.subdomain);
    const backLabel = returnPath
        ? `Back to ${returnPath.title}`
        : canManage
          ? 'Back to lessons'
          : 'Back to learning paths';

    if (!canManage) {
        return (
            <>
                <Head title={lesson.title} />
                <LearnerLesson
                    company={company}
                    lesson={lesson}
                    starterBlocked={starterBlocked}
                    sequenceBlocked={sequenceBlocked}
                    waitingOn={waitingOn}
                    starterAccess={starterAccess}
                    canUpgrade={false}
                    canComplete={canComplete}
                    completed={completed}
                    canUploadCertificate={canUploadCertificate}
                    certificate={certificate}
                    returnPath={returnPath}
                    lessonPlace={lessonPlace}
                    nextLesson={nextLesson}
                    scorm={scorm}
                    audio={audio}
                    quiz={quiz}
                    policy={policy}
                    feedback={feedback}
                />
            </>
        );
    }

    return (
        <>
            <Head title={lesson.title} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title={lesson.title}
                    description={`${lessonTypeLabel(lesson.type, lesson.provider)} for ${company.name}.`}
                />

                {locked && (
                    <p className="text-sm text-muted-foreground">
                        {canEditStarterText
                            ? 'Add your company information in this lesson. The title and place in the path stay locked.'
                            : lesson.type === 'policy'
                              ? 'The policy wording stays locked. Fill the company names and date in the fields below.'
                              : 'This starter lesson is locked. Changes are made on the Ontario Starter Path.'}
                    </p>
                )}
                {starterBlocked ? (
                    <StarterAccessNotice
                        access={starterAccess}
                        canUpgrade={canUpgrade}
                        upgradeHref={`/companies/${company.subdomain}/subscription`}
                    />
                ) : lesson.type === 'text' ? (
                    <div className="grid max-w-5xl gap-4">
                        {canManage && (!locked || canEditStarterText) && (
                            <Form
                                action={`/companies/${company.subdomain}/lessons/${lesson.id}/body`}
                                method="post"
                                className="grid gap-3 rounded-xl border p-5"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <input type="hidden" name="body" value={editorHtml} />
                                        <HideTitleToggle checked={hideTitle} onChange={setHideTitle} />
                                        <TextLessonEditor value={editorHtml} onChange={setEditorHtml} />
                                        <InputError message={errors.body} />
                                        <Button type="submit" className="w-fit" disabled={processing}>
                                            {processing && <Spinner />}
                                            Save lesson text
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                        {lesson.symbols ? (
                            <SymbolLesson lesson={lesson.symbols} />
                        ) : (
                            <LessonBody body={lesson.body} html={lesson.body_html} title={lesson.title} />
                        )}
                    </div>
                ) : lesson.type === 'quiz' && quiz ? (
                    <div className="grid gap-6">
                        <p className="text-sm text-muted-foreground">
                            {completed
                                ? 'This quiz is done. You can open it again to review.'
                                : 'This lesson is marked done when the scored questions reach 80 percent.'}
                        </p>
                        {canManage && !locked && <QuizEditor quiz={quiz} />}
                        <QuizPlayer quiz={quiz} />
                    </div>
                ) : lesson.type === 'policy' && policy ? (
                    <div className="grid gap-6">
                        {policyDetails ? (
                            <section className="grid max-w-lg gap-3 rounded-xl border p-5">
                                <div>
                                    <h2 className="text-base font-semibold">Policy details</h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        These names and the date fill the blanks on this policy.
                                    </p>
                                </div>
                                <Form
                                    action={`/companies/${company.subdomain}/policy-details`}
                                    method="post"
                                    className="grid gap-4"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="policy-owner-name">Owner name</Label>
                                                <Input
                                                    id="policy-owner-name"
                                                    name="owner_name"
                                                    defaultValue={policyDetails.owner_name ?? ''}
                                                    autoComplete="name"
                                                />
                                                <InputError message={errors.owner_name} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="policy-owner-phone">Owner phone</Label>
                                                <Input
                                                    id="policy-owner-phone"
                                                    name="owner_phone"
                                                    defaultValue={policyDetails.owner_phone ?? ''}
                                                    autoComplete="tel"
                                                />
                                                <InputError message={errors.owner_phone} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="policy-safety-rep">Health and safety rep</Label>
                                                <Input
                                                    id="policy-safety-rep"
                                                    name="safety_rep"
                                                    defaultValue={policyDetails.safety_rep ?? ''}
                                                    autoComplete="name"
                                                />
                                                <InputError message={errors.safety_rep} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="policy-first-aid">First aid</Label>
                                                <Input
                                                    id="policy-first-aid"
                                                    name="first_aid"
                                                    defaultValue={policyDetails.first_aid ?? ''}
                                                    autoComplete="name"
                                                />
                                                <InputError message={errors.first_aid} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="policy-details-date">Policy date</Label>
                                                <Input
                                                    id="policy-details-date"
                                                    name="policy_date"
                                                    type="date"
                                                    defaultValue={policyDetails.policy_date ?? ''}
                                                />
                                                <InputError message={errors.policy_date} />
                                            </div>
                                            <Button type="submit" className="min-h-11 w-fit" disabled={processing}>
                                                {processing && <Spinner />}
                                                Save policy details
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </section>
                        ) : null}
                        <p className="text-sm text-muted-foreground">
                            {completed
                                ? policy.signed
                                    ? 'This policy is signed. You can open it again to review.'
                                    : 'This policy was marked done. You can open it again to review.'
                                : 'Read the policy, then draw your signature.'}
                        </p>
                        {canManage && !locked && (
                            <Form
                                action={`/companies/${company.subdomain}/lessons/${lesson.id}/body`}
                                method="post"
                                className="grid max-w-2xl gap-3 rounded-xl border p-5"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <input type="hidden" name="body" value={editorHtml} />
                                        <TermsEditor value={editorHtml} onChange={setEditorHtml} />
                                        <InputError message={errors.body} />
                                        <Button type="submit" className="w-fit" disabled={processing}>
                                            {processing && <Spinner />}
                                            Save policy
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                        <PolicyPlayer
                            body={lesson.body}
                            html={lesson.body_html}
                            policy={policy}
                        />
                    </div>
                ) : lesson.type === 'audio' && audio ? (
                    <div className="grid gap-6">
                        <p className="text-sm text-muted-foreground">
                            {completed
                                ? 'This audio lesson is done. You can open it again to review.'
                                : 'Listen when you can do so safely. Open the questions when you can look at the screen.'}
                        </p>
                        {canEditAudio && (
                            <AudioEditor
                                company={company.subdomain}
                                lessonId={lesson.id}
                                audio={audio}
                            />
                        )}
                        <AudioPlayer
                            title={lesson.title}
                            audio={audio}
                            preview={!audio.can_track}
                        />
                    </div>
                ) : lesson.type === 'reference' ? (
                    <div className="grid gap-3">
                        <p className="text-sm text-muted-foreground">
                            This page holds the references, sources, and contact numbers. It does not need to be marked read.
                        </p>
                        {lesson.reference_html ? (
                            <ReferencePreview html={lesson.reference_html} title={lesson.title} />
                        ) : (
                            <p className="text-sm text-muted-foreground">This reference page is empty.</p>
                        )}
                    </div>
                ) : lesson.type === 'scorm' && scorm ? (
                    <div className="grid gap-3">
                        <p className="text-sm text-muted-foreground">
                            {completed
                                ? 'This course is done. You can open it again to review.'
                                : 'This lesson is marked done when the course reports completion.'}
                        </p>
                        <ScormPlayer
                            title={lesson.title}
                            version={scorm.version}
                            launchUrl={scorm.launchUrl}
                            commitUrl={scorm.commitUrl}
                            cmi={scorm.cmi}
                            learnerId={scorm.learnerId}
                            learnerName={scorm.learnerName}
                            canTrack={scorm.canTrack}
                        />
                    </div>
                ) : (
                    <div className="max-w-2xl rounded-xl border p-5 text-sm">
                        <p className="text-muted-foreground">
                            {lesson.type === 'video'
                                ? 'This lesson opens on YouTube or Vimeo.'
                                : 'This lesson opens training on another site.'}
                        </p>
                        {lesson.url && (
                            <a
                                href={lesson.url}
                                target="_blank"
                                rel="noreferrer"
                                className="mt-3 inline-block font-medium underline-offset-4 hover:underline"
                            >
                                {lesson.url}
                            </a>
                        )}
                    </div>
                )}

                {certificate && (
                    <div className="max-w-2xl rounded-xl border p-5 text-sm">
                        <p className="font-medium">Certificate on file</p>
                        <a
                            href={certificateShow.url({
                                company: company.subdomain,
                                certificate: certificate.id,
                            })}
                            className="mt-2 inline-block font-medium underline-offset-4 hover:underline"
                        >
                            {certificate.original_name}
                        </a>
                        {certificate.expires_on && (
                            <p className="mt-2 text-muted-foreground">
                                Expires {certificate.expires_on}
                            </p>
                        )}
                    </div>
                )}

                {canUploadCertificate && (
                    <div className="max-w-2xl rounded-xl border p-5">
                        <Heading
                            variant="small"
                            title="Upload a certificate"
                            description="Optional. Use a PDF or a photo of the certificate."
                        />
                        <Form
                            {...storeCertificate.form({
                                company: company.subdomain,
                                lesson: lesson.id,
                            })}
                            encType="multipart/form-data"
                            className="mt-4 grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="certificate-file">
                                            Certificate file
                                        </Label>
                                        <Input
                                            id="certificate-file"
                                            name="certificate"
                                            type="file"
                                            accept=".pdf,.jpg,.jpeg,.png,.webp"
                                            required
                                        />
                                        <InputError message={errors.certificate} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="certificate-expiry">
                                            Expiry date (optional)
                                        </Label>
                                        <Input
                                            id="certificate-expiry"
                                            name="expires_on"
                                            type="date"
                                        />
                                        <InputError message={errors.expires_on} />
                                    </div>
                                    <Button
                                        type="submit"
                                        size="lg"
                                        className="min-h-11"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        Upload certificate
                                    </Button>
                                </>
                            )}
                        </Form>
                    </div>
                )}

                {canComplete ? (
                    <div className="flex max-w-2xl flex-wrap items-center justify-between gap-3 rounded-xl border p-5">
                        <Button asChild variant="outline" className="min-h-11 w-fit">
                            <Link href={backHref}>
                                <ArrowLeft />
                                {backLabel}
                            </Link>
                        </Button>
                        {completed ? (
                            <div className="ml-auto flex flex-wrap items-center gap-3">
                                <Badge className="min-h-7 px-2.5 text-sm">
                                    <Check />
                                    Done
                                </Badge>
                                <p className="text-sm">
                                    {completionLabel ?? 'Confirmed by the employee'}.
                                </p>
                            </div>
                        ) : (
                            <Form
                                {...complete.form(
                                    {
                                        company: company.subdomain,
                                        lesson: lesson.id,
                                    },
                                    returnPath
                                        ? { query: { path: returnPath.id } }
                                        : undefined,
                                )}
                                className="ml-auto"
                            >
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        size="lg"
                                        className="min-h-11"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        {completeLabel}
                                    </Button>
                                )}
                            </Form>
                        )}
                    </div>
                ) : (
                    <div className="grid items-center gap-3 rounded-xl border p-5 sm:grid-cols-[1fr_auto_1fr]">
                        <Button asChild variant="outline" className="min-h-11 w-fit justify-self-start">
                            <Link href={backHref}>
                                <ArrowLeft />
                                {backLabel}
                            </Link>
                        </Button>
                        {(lesson.type === 'scorm' ||
                            lesson.type === 'audio' ||
                            lesson.type === 'quiz' ||
                            lesson.type === 'policy') &&
                        completed ? (
                            <div className="flex flex-wrap items-center justify-center gap-3">
                                <Badge className="min-h-7 px-2.5 text-sm">
                                    <Check />
                                    Done
                                </Badge>
                                <p className="text-sm">
                                    {completionLabel
                                        ?? (lesson.type === 'policy'
                                            ? 'Signed by the employee'
                                            : 'Reported by the course')}.
                                </p>
                            </div>
                        ) : (
                            <div />
                        )}
                        {(lesson.type === 'scorm' ||
                            lesson.type === 'audio' ||
                            lesson.type === 'quiz' ||
                            lesson.type === 'policy') &&
                        completed &&
                        nextLesson ? (
                            <Button asChild size="lg" className="min-h-11 w-fit justify-self-end">
                                <Link
                                    href={lessonShow(
                                        {
                                            company: company.subdomain,
                                            lesson: nextLesson.id,
                                        },
                                        returnPath
                                            ? { query: { path: returnPath.id } }
                                            : undefined,
                                    )}
                                >
                                    Next lesson
                                </Link>
                            </Button>
                        ) : (lesson.type === 'scorm' ||
                              lesson.type === 'audio' ||
                              lesson.type === 'quiz' ||
                              lesson.type === 'policy') &&
                          completed &&
                          returnPath ? (
                            <Button asChild size="lg" className="min-h-11 w-fit justify-self-end">
                                <Link href={backHref}>Back to path</Link>
                            </Button>
                        ) : (
                            <div />
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

LessonShow.layout = (props: LessonShowProps) => ({
    breadcrumbs: [
        {
            title: 'Companies',
            href: companiesIndex(),
        },
        {
            title: props.company.name,
            href: companyShow(props.company.subdomain),
        },
        ...(props.canManage && !props.returnPath
            ? [
                  {
                      title: 'Lessons',
                      href: lessonsIndex(props.company.subdomain),
                  },
              ]
            : [
                  {
                      title: 'Learning paths',
                      href: pathsIndex(props.company.subdomain),
                  },
                  ...(props.returnPath
                      ? [
                            {
                                title: props.returnPath.title,
                                href: pathShow({
                                    company: props.company.subdomain,
                                    learning_path: props.returnPath.id,
                                }),
                            },
                        ]
                      : []),
              ]),
        {
            title: props.lesson.title,
            href: lessonShow({
                company: props.company.subdomain,
                lesson: props.lesson.id,
            }),
        },
    ],
});
