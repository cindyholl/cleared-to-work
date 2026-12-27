import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { accept } from '@/routes/invitations';

type Props = {
    token: string;
    email: string;
    name: string;
    company: string;
    role: string;
    existingAccount: boolean;
    signedInAsInvitee: boolean;
    signedInAsSomeoneElse: boolean;
    passwordRules: string;
};

export default function AcceptInvitation({
    token,
    email,
    name,
    company,
    role,
    existingAccount,
    signedInAsInvitee,
    signedInAsSomeoneElse,
    passwordRules,
}: Props) {
    return (
        <>
            <Head title="Join company" />

            {signedInAsSomeoneElse ? (
                <p className="text-sm text-muted-foreground">
                    This invitation is for {email}. Log out, then open the link again.
                </p>
            ) : existingAccount && !signedInAsInvitee ? (
                <div className="grid gap-4">
                    <p className="text-sm text-muted-foreground">
                        You already have an account. Log in with {email} to join {company}.
                    </p>
                    <Button asChild>
                        <Link href={login()}>Log in</Link>
                    </Button>
                </div>
            ) : (
                <Form {...accept.form(token)} className="grid gap-6">
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="email">Email</Label>
                                <Input id="email" type="email" value={email} readOnly />
                            </div>

                            {!existingAccount && (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Your name</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            required
                                            defaultValue={name}
                                            autoComplete="name"
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="mobile">Mobile (optional)</Label>
                                        <Input
                                            id="mobile"
                                            name="mobile"
                                            type="tel"
                                            inputMode="tel"
                                            autoComplete="tel"
                                        />
                                        <InputError message={errors.mobile} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="password">Password</Label>
                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            required
                                            autoComplete="new-password"
                                            passwordrules={passwordRules}
                                        />
                                        <InputError message={errors.password} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="password_confirmation">
                                            Confirm password
                                        </Label>
                                        <PasswordInput
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            required
                                            autoComplete="new-password"
                                            passwordrules={passwordRules}
                                        />
                                        <InputError message={errors.password_confirmation} />
                                    </div>
                                </>
                            )}

                            <p className="text-sm text-muted-foreground">
                                You will join {company} as {role === 'admin' ? 'an admin' : 'an employee'}.
                            </p>

                            <Button type="submit" disabled={processing} className="w-full">
                                {processing && <Spinner />}
                                {existingAccount ? 'Join company' : 'Set password and join'}
                            </Button>
                        </>
                    )}
                </Form>
            )}

            <div className="mt-4 text-center text-sm">
                <TextLink href={login()}>Back to log in</TextLink>
            </div>
        </>
    );
}

AcceptInvitation.layout = {
    title: 'Join your company',
    description: 'Use this private invitation to set up your sign-in.',
};
