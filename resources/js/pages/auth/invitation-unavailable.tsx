import { Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { login } from '@/routes';

type Props = {
    reason: 'used' | 'expired';
};

export default function InvitationUnavailable({ reason }: Props) {
    return (
        <>
            <Head title="Invitation unavailable" />
            <p className="text-sm text-muted-foreground">
                {reason === 'used'
                    ? 'This invitation has already been used. You can log in with your email and password.'
                    : 'This invitation link is no longer valid. Ask your company admin to send a new one.'}
            </p>
            <div className="mt-4 text-center text-sm">
                <TextLink href={login()}>Log in</TextLink>
            </div>
        </>
    );
}

InvitationUnavailable.layout = {
    title: 'Invitation unavailable',
    description: 'This private link cannot be used.',
};
