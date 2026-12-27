import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/signup';

type Props = {
    email: string;
    passwordRules: string;
};

function subdomainFromCompany(name: string): string {
    return name
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 63);
}

export default function CompanySignup({ email, passwordRules }: Props) {
    const [subdomain, setSubdomain] = useState('');
    const [subdomainEdited, setSubdomainEdited] = useState(false);

    return (
        <>
            <Head title="Start your free trial">
                <meta
                    head-key="description"
                    name="description"
                    content="Start a 7 day free trial of ClearedToWork. Online safety training and WHMIS basics for Ontario teams, with a record of who finished."
                />
            </Head>

            <Form {...store.form()} className="flex flex-col gap-6">
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Your name</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    autoComplete="name"
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="email">Work email</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    defaultValue={email}
                                    autoComplete="email"
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="company">Company name</Label>
                                <Input
                                    id="company"
                                    name="company"
                                    required
                                    autoComplete="organization"
                                    onChange={(event) => {
                                        if (!subdomainEdited) {
                                            setSubdomain(
                                                subdomainFromCompany(
                                                    event.target.value,
                                                ),
                                            );
                                        }
                                    }}
                                />
                                <InputError message={errors.company} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="subdomain">Web address</Label>
                                <Input
                                    id="subdomain"
                                    name="subdomain"
                                    required
                                    value={subdomain}
                                    autoComplete="off"
                                    onChange={(event) => {
                                        setSubdomainEdited(true);
                                        setSubdomain(
                                            event.target.value.toLowerCase(),
                                        );
                                    }}
                                />
                                <p className="text-sm text-muted-foreground">
                                    This becomes{' '}
                                    {subdomain || 'your-company'}
                                    .clearedtowork.ca
                                </p>
                                <InputError message={errors.subdomain} />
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
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>
                        </div>

                        <Button
                            type="submit"
                            className="min-h-11 w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Start 7 day free trial
                        </Button>
                    </>
                )}
            </Form>

            <p className="text-center text-sm text-muted-foreground">
                By starting a trial, you agree to the{' '}
                <TextLink href="/terms">Terms of use</TextLink> and{' '}
                <TextLink href="/privacy">Privacy policy</TextLink>.
            </p>

            <div className="mt-4 text-center text-sm">
                Already have an account?{' '}
                <TextLink href={login()}>Log in</TextLink>
            </div>
        </>
    );
}

CompanySignup.layout = {
    title: 'Start your free trial',
    description:
        'Create your account and company portal. The first 7 days are free. You can upgrade at any time.',
};
