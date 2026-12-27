export default function ReferencePreview({
    html,
    title,
    fill = false,
}: {
    html: string;
    title: string;
    fill?: boolean;
}) {
    return (
        <iframe
            title={title}
            sandbox="allow-popups allow-popups-to-escape-sandbox"
            srcDoc={html}
            className={
                fill
                    ? 'h-full min-h-0 w-full border-0 bg-white'
                    : 'min-h-[70vh] w-full rounded-xl border bg-white'
            }
        />
    );
}
