import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TranscriptEditor from '@/components/transcript-editor';
import { transcriptHasText } from '@/components/transcript-content';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { AudioPayload, AudioSectionPayload } from '@/components/audio-player';

export default function AudioEditor({
    company,
    lessonId,
    audio,
    base,
}: {
    company?: string;
    lessonId?: number;
    audio: AudioPayload;
    base?: string;
}) {
    const editorBase = base ?? `/companies/${company}/lessons/${lessonId}/audio`;

    const onlyOneSection = audio.sections.length === 1;

    return (
        <div className="grid gap-6">
            {audio.sections.map((section, index) => (
                <SectionEditor
                    key={section.id}
                    base={editorBase}
                    section={section}
                    showTitle={!onlyOneSection}
                    canRemove={!onlyOneSection}
                    heading={onlyOneSection ? 'Lesson audio' : `Section ${index + 1}`}
                />
            ))}

            <Form action={`${editorBase}/sections`} method="post" className="grid max-w-lg gap-3 rounded-xl border p-4">
                <Label htmlFor="section-title">
                    {audio.sections.length === 0 ? 'Section title' : 'Add another section'}
                </Label>
                <Input id="section-title" name="title" required />
                <p className="text-sm text-muted-foreground">
                    {audio.sections.length === 0
                        ? 'Add the first part of this audio lesson.'
                        : 'Use another section when this lesson has more than one part.'}
                </p>
                <Button type="submit" className="w-fit">
                    {audio.sections.length === 0 ? 'Add section' : 'Add another section'}
                </Button>
            </Form>
        </div>
    );
}

function SectionEditor({
    base,
    section,
    showTitle,
    canRemove,
    heading,
}: {
    base: string;
    section: AudioSectionPayload;
    showTitle: boolean;
    canRemove: boolean;
    heading: string;
}) {
    return (
        <section className="grid gap-4 rounded-xl border p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="font-medium">{heading}</h2>
                {canRemove && (
                    <Form
                        action={`${base}/sections/${section.id}`}
                        method="delete"
                        onBefore={() =>
                            window.confirm(
                                'Remove this section? Its transcript, audio, and captions will be removed from this lesson.',
                            )
                        }
                    >
                        <Button type="submit" variant="outline" className="w-fit">
                            Remove section
                        </Button>
                    </Form>
                )}
            </div>
            <Form
                action={`${base}/sections/${section.id}`}
                method="post"
                className="grid gap-3"
            >
                {({ errors }) => (
                    <>
                        {showTitle ? (
                            <>
                                <Label htmlFor={`title-${section.id}`}>Section title</Label>
                                <Input id={`title-${section.id}`} name="title" defaultValue={section.title} required />
                            </>
                        ) : (
                            <input type="hidden" name="title" value={section.title} />
                        )}
                        <Label htmlFor={`transcript-${section.id}`}>Transcript</Label>
                        <TranscriptEditor
                            key={`${section.id}-${section.transcript ?? ''}`}
                            id={`transcript-${section.id}`}
                            value={section.transcript ?? ''}
                            html={section.transcript_html}
                        />
                        {section.audio_url && !transcriptHasText(section.transcript) && (
                            <p className="text-sm text-muted-foreground">
                                This section has audio and no transcript. Add the written text so a person can read the lesson. Include who is speaking and any sound that matters.
                            </p>
                        )}
                        <label className="flex min-h-11 items-center gap-2 text-sm">
                            <input type="checkbox" name="phone_needed" value="1" defaultChecked={section.phone_needed} />
                            Phone needed
                        </label>
                        <InputError message={errors.title} />
                        <Button type="submit" className="w-fit">
                            Save section
                        </Button>
                    </>
                )}
            </Form>

            <Form
                action={`${base}/sections/${section.id}/files`}
                method="post"
                encType="multipart/form-data"
                className="grid gap-3"
            >
                {({ errors }) => (
                    <>
                        <Label htmlFor={`audio-${section.id}`}>MP3</Label>
                        <Input id={`audio-${section.id}`} name="audio" type="file" accept="audio/mpeg,.mp3" />
                        <Label htmlFor={`cover-${section.id}`}>Cover image</Label>
                        <Input id={`cover-${section.id}`} name="cover" type="file" accept="image/jpeg,image/png,image/webp" />
                        <Label htmlFor={`captions-${section.id}`}>Closed captions</Label>
                        <Input
                            id={`captions-${section.id}`}
                            name="captions"
                            type="file"
                            accept=".vtt,.srt,text/vtt"
                        />
                        <p className="text-sm text-muted-foreground">
                            Upload a VTT or SRT file. Captions show when a person watches the lesson.
                            {section.captions_name ? ` Current file: ${section.captions_name}.` : ''}
                        </p>
                        <InputError message={errors.audio} />
                        <InputError message={errors.captions} />
                        <Button type="submit" className="w-fit">
                            Upload files
                        </Button>
                    </>
                )}
            </Form>

            {section.audio_url && (
                <audio className="w-full" controls src={section.audio_url} preload="metadata" />
            )}
        </section>
    );
}
