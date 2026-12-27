import { useEffect, useRef, useState } from 'react';

function isDesignedPage(html: string): boolean {
    const start = html.trimStart().slice(0, 32).toLowerCase();

    return start.startsWith('<!doctype') || start.startsWith('<html');
}

function DesignedLesson({
    html,
    title,
    plain,
    fontScale,
}: {
    html: string;
    title: string;
    plain: boolean;
    fontScale: number;
}) {
    const frameRef = useRef<HTMLIFrameElement>(null);
    const [height, setHeight] = useState(480);

    function fitFrame() {
        const frame = frameRef.current;
        const doc = frame?.contentDocument;

        if (!frame || !doc) {
            return;
        }

        doc.documentElement.style.fontSize = `${fontScale * 100}%`;
        const nextHeight = Math.max(doc.documentElement.scrollHeight, doc.body?.scrollHeight ?? 0, 240);
        frame.style.height = `${nextHeight}px`;
        setHeight(nextHeight);
        window.requestAnimationFrame(() => {
            frame.dataset.ready = 'true';
            frame.dispatchEvent(new Event('lesson-preview-ready', { bubbles: true }));
        });
    }

    useEffect(() => {
        fitFrame();
    }, [html, fontScale]);

    return (
        <iframe
            ref={frameRef}
            title={title}
            sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation"
            srcDoc={html}
            onLoad={fitFrame}
            className={plain ? 'w-full border-0 bg-white' : 'w-full rounded-xl border bg-white'}
            style={{ height }}
        />
    );
}

export default function LessonBody({
    body,
    html,
    plain = false,
    title = 'Lesson',
    fontScale = 1,
}: {
    body: string | null;
    html: string | null;
    plain?: boolean;
    title?: string;
    fontScale?: number;
}) {
    if (html && isDesignedPage(html)) {
        return <DesignedLesson html={html} title={title} plain={plain} fontScale={fontScale} />;
    }

    if (html) {
        return (
            <div
                className={plain ? 'terms-content' : 'terms-content max-w-2xl rounded-xl border p-5 text-sm'}
                dangerouslySetInnerHTML={{ __html: html }}
            />
        );
    }

    return (
        <div className={plain ? 'whitespace-pre-wrap' : 'max-w-2xl whitespace-pre-wrap rounded-xl border p-5 text-sm'}>
            {body}
        </div>
    );
}
