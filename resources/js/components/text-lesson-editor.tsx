import { useState } from 'react';
import TermsEditor from '@/components/terms-editor';
import { Button } from '@/components/ui/button';

export default function TextLessonEditor({
    value,
    onChange,
}: {
    value: string;
    onChange: (html: string) => void;
}) {
    const [mode, setMode] = useState<'write' | 'html'>(() =>
        /<(div|span|section|table|img)\b/i.test(value) ? 'html' : 'write',
    );

    return (
        <div className="grid gap-2">
            <div className="flex gap-2">
                <Button
                    type="button"
                    variant={mode === 'write' ? 'secondary' : 'outline'}
                    className="min-h-11"
                    aria-pressed={mode === 'write'}
                    onClick={() => setMode('write')}
                >
                    Write
                </Button>
                <Button
                    type="button"
                    variant={mode === 'html' ? 'secondary' : 'outline'}
                    className="min-h-11"
                    aria-pressed={mode === 'html'}
                    onClick={() => setMode('html')}
                >
                    HTML
                </Button>
            </div>
            {mode === 'html' ? (
                <textarea
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    aria-label="Lesson HTML"
                    className="border-input min-h-64 w-full rounded-md border bg-transparent px-3 py-2 font-mono text-sm"
                />
            ) : (
                <TermsEditor value={value} onChange={onChange} />
            )}
            <p className="text-sm text-muted-foreground">
                HTML mode keeps the tags you paste. Saving removes scripts and unsafe code.
            </p>
        </div>
    );
}
