import { Form, Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AudioEditor from '@/components/audio-editor';
import AudioPlayer, { type AudioPayload } from '@/components/audio-player';
import Heading from '@/components/heading';
import HideTitleToggle from '@/components/hide-title-toggle';
import InputError from '@/components/input-error';
import LessonBody from '@/components/lesson-body';
import SymbolLesson, { type SymbolLessonPayload } from '@/components/symbol-lesson';
import QuizEditor, { type QuizPayload } from '@/components/quiz-editor';
import QuizPlayer from '@/components/quiz-player';
import ReferencePreview from '@/components/reference-preview';
import ScormPlayer from '@/components/scorm-player';
import TextLessonEditor from '@/components/text-lesson-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

type StarterLessonProps = {
    lesson: {
        id: number;
        outline_href: string;
        title: string;
        hide_title: boolean;
        type: string;
        body: string | null;
        body_html: string | null;
        editor_html: string;
        reference_html: string | null;
        url: string | null;
        provider: string | null;
        scorm_name: string | null;
        symbols: SymbolLessonPayload | null;
    };
    audio: (AudioPayload & { editor_base: string }) | null;
    quiz: QuizPayload | null;
    scorm: {
        version: '1.2' | '2004';
        launchUrl: string;
        commitUrl: string;
        cmi: Record<string, string>;
        learnerId: string;
        learnerName: string;
        canTrack: boolean;
    } | null;
};

function TitleForm({ lessonId, title }: { lessonId: number; title: string }) {
    return (
        <Form action={`/starter-path/lessons/${lessonId}/title`} method="post" className="grid max-w-lg gap-3">
            {({ processing, errors }) => (
                <>
                    <Label htmlFor="lesson-title">Lesson title</Label>
                    <Input id="lesson-title" name="title" defaultValue={title} required />
                    <InputError message={errors.title} />
                    <Button type="submit" className="min-h-11 w-fit" disabled={processing}>
                        {processing && <Spinner />}
                        Save title
                    </Button>
                </>
            )}
        </Form>
    );
}

export default function StarterLessonShow({ lesson, audio, quiz, scorm }: StarterLessonProps) {
    const [editorHtml, setEditorHtml] = useState(lesson.editor_html);
    const [hideTitle, setHideTitle] = useState(lesson.hide_title);
    const [referenceHtml, setReferenceHtml] = useState(lesson.body ?? '');
    const [htmlFullScreen, setHtmlFullScreen] = useState(false);

    useEffect(() => {
        setReferenceHtml(lesson.body ?? '');
    }, [lesson.body]);

    useEffect(() => {
        setEditorHtml(lesson.editor_html);
    }, [lesson.editor_html]);

    useEffect(() => {
        setHideTitle(lesson.hide_title);
    }, [lesson.hide_title]);

    useEffect(() => {
        if (!htmlFullScreen) {
            return;
        }

        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setHtmlFullScreen(false);
            }
        };

        window.addEventListener('keydown', closeOnEscape);

        return () => window.removeEventListener('keydown', closeOnEscape);
    }, [htmlFullScreen]);

    return (
        <>
            <Head title={lesson.title} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title={lesson.title}
                    description="This starter lesson stays locked on each company copy."
                />
                <Link href={lesson.outline_href} className="text-sm underline-offset-4 hover:underline">
                    Back to Ontario Starter Path
                </Link>

                {lesson.type === 'audio' && audio ? (
                    <div className="grid gap-6">
                        <TitleForm lessonId={lesson.id} title={lesson.title} />
                        <p className="text-sm text-muted-foreground">
                            Add the transcript, MP3, and captions for this lesson. Use another section when the lesson has more than one part.
                        </p>
                        <AudioEditor audio={audio} base={audio.editor_base} />
                        <AudioPlayer title={lesson.title} audio={audio} preview />
                    </div>
                ) : lesson.type === 'video' || lesson.type === 'link' ? (
                    <div className="grid gap-6">
                        <TitleForm lessonId={lesson.id} title={lesson.title} />
                        <Form
                            action={`/starter-path/lessons/${lesson.id}/link`}
                            method="post"
                            className="grid max-w-lg gap-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Label htmlFor="lesson-url">
                                        {lesson.type === 'video' ? 'YouTube or Vimeo link' : 'Training link'}
                                    </Label>
                                    <Input
                                        id="lesson-url"
                                        name="url"
                                        type="url"
                                        defaultValue={lesson.url ?? ''}
                                        required
                                        placeholder="https://"
                                    />
                                    <InputError message={errors.url} />
                                    <Button type="submit" className="min-h-11 w-fit" disabled={processing}>
                                        {processing && <Spinner />}
                                        Save link
                                    </Button>
                                </>
                            )}
                        </Form>
                        {lesson.url ? (
                            <a
                                href={lesson.url}
                                target="_blank"
                                rel="noreferrer"
                                className="w-fit font-medium underline-offset-4 hover:underline"
                            >
                                {lesson.url}
                            </a>
                        ) : null}
                    </div>
                ) : lesson.type === 'quiz' && quiz ? (
                    <div className="grid gap-6">
                        <TitleForm lessonId={lesson.id} title={lesson.title} />
                        <p className="text-sm text-muted-foreground">
                            This lesson is marked done when the scored questions reach 80 percent.
                        </p>
                        <QuizEditor quiz={quiz} />
                        <QuizPlayer quiz={quiz} />
                    </div>
                ) : lesson.type === 'scorm' ? (
                    <div className="grid gap-6">
                        <TitleForm lessonId={lesson.id} title={lesson.title} />
                        <Form
                            action={`/starter-path/lessons/${lesson.id}/scorm-package`}
                            method="post"
                            encType="multipart/form-data"
                            className="grid max-w-lg gap-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Label htmlFor="lesson-package">{lesson.scorm_name ? 'Replace the SCORM zip file' : 'SCORM zip file'}</Label>
                                    {lesson.scorm_name ? (
                                        <p className="text-sm text-muted-foreground">{lesson.scorm_name}</p>
                                    ) : null}
                                    <Input
                                        id="lesson-package"
                                        name="package"
                                        type="file"
                                        accept=".zip,application/zip"
                                        required
                                    />
                                    <InputError message={errors.package} />
                                    <Button type="submit" className="min-h-11 w-fit" disabled={processing}>
                                        {processing && <Spinner />}
                                        Save package
                                    </Button>
                                </>
                            )}
                        </Form>
                        {scorm ? (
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
                        ) : (
                            <p className="text-sm text-muted-foreground">Upload a SCORM zip to preview this lesson.</p>
                        )}
                    </div>
                ) : lesson.type === 'reference' ? (
                    <Form action={`/starter-path/lessons/${lesson.id}/body`} method="post" className="grid gap-4">
                        {({ processing, errors }) => (
                            <>
                                <p className="text-sm text-muted-foreground">
                                    Paste the page HTML. Saving keeps the layout and styling, and removes scripts and unsafe code. Learners can open this page. It does not need to be marked read.
                                </p>
                                <Label htmlFor="lesson-title">Page title</Label>
                                <Input id="lesson-title" name="title" defaultValue={lesson.title} required />
                                <InputError message={errors.title} />
                                <HideTitleToggle checked={hideTitle} onChange={setHideTitle} />
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <Label htmlFor="reference-html">HTML</Label>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-11"
                                        onClick={() => setHtmlFullScreen(true)}
                                    >
                                        Full screen
                                    </Button>
                                </div>
                                <textarea
                                    id="reference-html"
                                    name="body"
                                    value={referenceHtml}
                                    onChange={(event) => setReferenceHtml(event.target.value)}
                                    required
                                    className={
                                        htmlFullScreen
                                            ? 'fixed inset-0 z-50 h-dvh w-dvw resize-none border-0 bg-background px-4 pt-20 pb-4 font-mono text-sm'
                                            : 'border-input min-h-[70vh] w-full rounded-md border bg-transparent px-3 py-2 font-mono text-sm'
                                    }
                                />
                                {htmlFullScreen ? (
                                    <div className="fixed top-3 right-3 z-[60] flex gap-2">
                                        <Button type="submit" className="min-h-11" disabled={processing}>
                                            {processing && <Spinner />}
                                            Save reference page
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="min-h-11 bg-background"
                                            onClick={() => setHtmlFullScreen(false)}
                                        >
                                            Close full screen
                                        </Button>
                                    </div>
                                ) : null}
                                <InputError message={errors.body} />
                                <Button type="submit" className="min-h-11 w-fit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Save reference page
                                </Button>
                                <div className="grid gap-2">
                                    <p className="text-sm font-medium">Preview</p>
                                    <ReferencePreview html={referenceHtml || lesson.reference_html || ''} title={lesson.title} />
                                </div>
                            </>
                        )}
                    </Form>
                ) : lesson.symbols ? (
                    <div className="grid max-w-5xl gap-6">
                        <TitleForm lessonId={lesson.id} title={lesson.title} />
                        <SymbolLesson lesson={lesson.symbols} />
                    </div>
                ) : (
                    <Form action={`/starter-path/lessons/${lesson.id}/body`} method="post" className="grid max-w-5xl gap-3">
                        {({ processing, errors }) => (
                            <>
                                <Label htmlFor="lesson-title">Lesson title</Label>
                                <Input id="lesson-title" name="title" key={lesson.title} defaultValue={lesson.title} required />
                                <InputError message={errors.title} />
                                {lesson.type === 'text' && (
                                    <HideTitleToggle checked={hideTitle} onChange={setHideTitle} />
                                )}
                                <input type="hidden" name="body" value={editorHtml} />
                                <TextLessonEditor value={editorHtml} onChange={setEditorHtml} />
                                <InputError message={errors.body} />
                                <Button type="submit" className="min-h-11 w-fit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Save lesson
                                </Button>
                                <LessonBody body={lesson.body} html={lesson.body_html} title={lesson.title} />
                            </>
                        )}
                    </Form>
                )}
            </div>
        </>
    );
}
