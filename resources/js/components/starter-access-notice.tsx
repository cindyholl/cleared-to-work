import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

export default function StarterAccessNotice({
    access,
    canUpgrade,
    upgradeHref,
}: {
    access: string;
    canUpgrade: boolean;
    upgradeHref: string;
}) {
    const ended = access === 'locked';

    return (
        <div className="grid max-w-xl gap-3 rounded-xl border p-5">
            <p className="text-sm">
                {ended
                    ? 'The trial preview has ended. The full starter path opens after the company upgrades.'
                    : 'This starter lesson opens after the company upgrades. During the trial, each audio lesson includes 2 minutes of audio and script.'}
            </p>
            {canUpgrade && (
                <Button asChild className="min-h-11 w-fit">
                    <Link href={upgradeHref}>Upgrade</Link>
                </Button>
            )}
        </div>
    );
}
