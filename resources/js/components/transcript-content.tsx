export default function TranscriptContent({
    text,
    html,
    className,
}: {
    text: string | null;
    html: string | null;
    className?: string;
}) {
    if (html) {
        return <div className={['transcript-content', className].filter(Boolean).join(' ')} dangerouslySetInnerHTML={{ __html: html }} />;
    }

    return <p className={['whitespace-pre-wrap', className].filter(Boolean).join(' ')}>{text}</p>;
}

export function transcriptHasText(transcript: string | null | undefined): boolean {
    return (transcript ?? '').replace(/<[^>]+>/g, ' ').replace(/&nbsp;/g, ' ').trim() !== '';
}
