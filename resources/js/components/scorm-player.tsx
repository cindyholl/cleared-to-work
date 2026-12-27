import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { installScormApi } from '@/lib/scorm-api';

type ScormPlayerProps = {
    title: string;
    version: '1.2' | '2004';
    launchUrl: string;
    commitUrl: string;
    cmi: Record<string, string>;
    learnerId: string;
    learnerName: string;
    canTrack: boolean;
    learner?: boolean;
};

export default function ScormPlayer({
    title,
    version,
    launchUrl,
    commitUrl,
    cmi,
    learnerId,
    learnerName,
    canTrack,
    learner = false,
}: ScormPlayerProps) {
    const [ready, setReady] = useState(false);

    useEffect(() => {
        const uninstall = installScormApi({
            version,
            cmi,
            learnerId,
            learnerName,
            canTrack,
            commitUrl,
            onCompleted: () => {
                router.reload();
            },
        });

        setReady(true);

        return uninstall;
    }, [version, cmi, learnerId, learnerName, canTrack, commitUrl]);

    return (
        <div className={learner ? 'h-full min-h-0 bg-white' : 'overflow-hidden rounded-xl border bg-background'}>
            {ready ? (
                <iframe
                    title={title}
                    src={launchUrl}
                    className={learner ? 'h-full w-full bg-white' : 'h-[75vh] min-h-[32rem] w-full bg-white'}
                    allow="autoplay; fullscreen"
                    allowFullScreen
                />
            ) : (
                <div className={learner ? 'flex h-full items-center justify-center text-base text-[#5f5f6c]' : 'flex h-[75vh] min-h-[32rem] items-center justify-center text-sm text-muted-foreground'}>
                    Loading the course
                </div>
            )}
        </div>
    );
}
