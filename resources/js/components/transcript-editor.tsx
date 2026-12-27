import { Extension, Mark, Node } from '@tiptap/core';
import { EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { Bold, Heading2, Heading3, Italic, MessageSquareQuote, Volume2 } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';

const Scene = Node.create({
    name: 'scene',
    group: 'block',
    content: 'block+',
    defining: true,
    parseHTML() {
        return [{ tag: 'div.scene' }];
    },
    renderHTML() {
        return ['div', { class: 'scene' }, 0];
    },
});

const SoundMark = Mark.create({
    name: 'sound',
    parseHTML() {
        return [{ tag: 'span.sound' }];
    },
    renderHTML() {
        return ['span', { class: 'sound' }, 0];
    },
});

const TranscriptClasses = Extension.create({
    addGlobalAttributes() {
        return [
            {
                types: ['paragraph'],
                attributes: {
                    class: {
                        default: null,
                        parseHTML: (element) => {
                            const value = element.getAttribute('class');

                            return value === 'sound' || value === 'about' ? value : null;
                        },
                        renderHTML: (attributes) => (attributes.class ? { class: attributes.class } : {}),
                    },
                },
            },
        ];
    },
});

export default function TranscriptEditor({
    id,
    value,
    html,
}: {
    id: string;
    value: string;
    html: string | null;
}) {
    const [mode, setMode] = useState<'write' | 'html'>('write');
    const [source, setSource] = useState(html ?? plainToHtml(value));
    const editor = useEditor({
        immediatelyRender: false,
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
            }),
            TranscriptClasses,
            Scene,
            SoundMark,
        ],
        content: source,
        editorProps: {
            attributes: {
                id,
                class: 'transcript-content min-h-40 px-3 py-2 text-sm outline-none',
            },
        },
        onUpdate: ({ editor: current }) => {
            setSource(current.getHTML());
        },
    });

    useEffect(() => {
        if (!editor || mode !== 'write') {
            return;
        }

        if (editor.getHTML() !== source) {
            editor.commands.setContent(source || '', { emitUpdate: false });
        }
    }, [editor, mode, source]);

    function showWrite() {
        const next = prepareTranscriptHtml(source);
        setSource(next);
        editor?.commands.setContent(next || '', { emitUpdate: false });
        setMode('write');
    }

    function showHtml() {
        const next = editor?.getHTML() ?? source;
        setSource(next === '<p></p>' ? '' : next);
        setMode('html');
    }

    function toggleScene() {
        if (!editor) {
            return;
        }

        if (editor.isActive('scene')) {
            editor.chain().focus().lift('scene').run();
            return;
        }

        editor.chain().focus().wrapIn('scene').run();
    }

    function toggleSound() {
        if (!editor) {
            return;
        }

        const sound = editor.isActive('paragraph', { class: 'sound' });
        editor.chain().focus().updateAttributes('paragraph', { class: sound ? null : 'sound' }).run();
    }

    return (
        <div className="grid gap-2">
            <input type="hidden" name="transcript" value={submittedTranscript(mode, source, editor?.getHTML())} />
            <div className="flex flex-wrap gap-2">
                <Button type="button" variant={mode === 'write' ? 'secondary' : 'outline'} className="min-h-11" aria-pressed={mode === 'write'} onClick={showWrite}>
                    Write
                </Button>
                <Button type="button" variant={mode === 'html' ? 'secondary' : 'outline'} className="min-h-11" aria-pressed={mode === 'html'} onClick={showHtml}>
                    HTML
                </Button>
            </div>
            {mode === 'html' ? (
                <textarea
                    id={id}
                    value={source}
                    onChange={(event) => setSource(event.target.value)}
                    rows={12}
                    className="border-input w-full rounded-md border bg-transparent px-3 py-2 font-mono text-sm"
                    aria-label="Transcript HTML"
                />
            ) : (
                <div className="overflow-hidden rounded-md border">
                    <div className="flex flex-wrap gap-1 border-b p-2">
                        <ToolbarButton label="Bold" active={Boolean(editor?.isActive('bold'))} onClick={() => editor?.chain().focus().toggleBold().run()}>
                            <Bold />
                        </ToolbarButton>
                        <ToolbarButton label="Italic" active={Boolean(editor?.isActive('italic'))} onClick={() => editor?.chain().focus().toggleItalic().run()}>
                            <Italic />
                        </ToolbarButton>
                        <ToolbarButton
                            label="Heading"
                            active={Boolean(editor?.isActive('heading', { level: 2 }))}
                            onClick={() => editor?.chain().focus().toggleHeading({ level: 2 }).run()}
                        >
                            <Heading2 />
                        </ToolbarButton>
                        <ToolbarButton
                            label="Subheading"
                            active={Boolean(editor?.isActive('heading', { level: 3 }))}
                            onClick={() => editor?.chain().focus().toggleHeading({ level: 3 }).run()}
                        >
                            <Heading3 />
                        </ToolbarButton>
                        <ToolbarButton label="Sound cue" active={Boolean(editor?.isActive('paragraph', { class: 'sound' }))} onClick={toggleSound}>
                            <Volume2 />
                        </ToolbarButton>
                        <ToolbarButton label="Scene box" active={Boolean(editor?.isActive('scene'))} onClick={toggleScene}>
                            <MessageSquareQuote />
                        </ToolbarButton>
                    </div>
                    {editor ? <EditorContent editor={editor} /> : <div className="min-h-40 px-3 py-2 text-sm text-muted-foreground">Loading editor</div>}
                </div>
            )}
            <p className="text-sm text-muted-foreground">
                Use Write to format the transcript. Use HTML to paste a script with headings, sound lines, and scene boxes.
            </p>
        </div>
    );
}

function ToolbarButton({
    label,
    active,
    onClick,
    children,
}: {
    label: string;
    active: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <Button type="button" variant={active ? 'secondary' : 'ghost'} size="icon" className="min-h-11 min-w-11" aria-label={label} aria-pressed={active} onClick={onClick}>
            {children}
        </Button>
    );
}

function plainToHtml(text: string): string {
    const trimmed = text.trim();

    if (trimmed === '') {
        return '';
    }

    return trimmed
        .split(/\n{2,}/)
        .map((paragraph) => `<p>${escapeHtml(paragraph).replace(/\n/g, '<br>')}</p>`)
        .join('');
}

function prepareTranscriptHtml(html: string): string {
    const main = html.match(/<main\b[^>]*>([\s\S]*)<\/main>/i);
    const body = html.match(/<body\b[^>]*>([\s\S]*)<\/body>/i);
    const fragment = main?.[1] ?? body?.[1] ?? html;

    return fragment
        .replace(/<(script|style)\b[^>]*>[\s\S]*?<\/\1>/gi, '')
        .replace(/<(\/?)h1\b/gi, '<$1h2');
}

function submittedTranscript(mode: 'write' | 'html', source: string, editorHtml: string | undefined): string {
    const next = mode === 'html' ? source : (editorHtml ?? source);

    return next === '<p></p>' ? '' : next;
}

function escapeHtml(text: string): string {
    return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}
