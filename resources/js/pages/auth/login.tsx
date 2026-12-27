import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
import { create as signup } from '@/routes/signup';

type Props = {
    status?: string;
    canResetPassword: boolean;
    needsHumanCheck: boolean;
    humanQuestion: string | null;
};

export default function Login({
    status,
    canResetPassword,
    needsHumanCheck,
    humanQuestion,
}: Props) {
    return (
        <>
            <Head title="Log in">
                <meta head-key="robots" name="robots" content="noindex, nofollow" />
            </Head>

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="email"
                                    placeholder="email@example.com"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center">
                                    <Label htmlFor="password">Password</Label>
                                    {canResetPassword && (
                                        <TextLink
                                            href={request()}
                                            className="ml-auto text-sm"
                                            tabIndex={5}
                                        >
                                            Forgot your password?
                                        </TextLink>
                                    )}
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    tabIndex={2}
                                    autoComplete="current-password"
                                    placeholder="Password"
                                />
                                <InputError message={errors.password} />
                            </div>

                            {needsHumanCheck && humanQuestion && (
                                <div className="grid gap-2">
                                    <Label htmlFor="human_answer">
                                        Prove you are a person
                                    </Label>
                                    <p className="text-sm text-muted-foreground">
                                        {humanQuestion}
                                    </p>
                                    <Input
                                        id="human_answer"
                                        type="text"
                                        inputMode="numeric"
                                        name="human_answer"
                                        required
                                        tabIndex={3}
                                        autoComplete="off"
                                        className="min-h-11"
                                    />
                                    <InputError message={errors.human_answer} />
                                </div>
                            )}

                            <div className="flex items-center space-x-3">
                                <Checkbox
                                    id="remember"
                                    name="remember"
                                    tabIndex={needsHumanCheck ? 4 : 3}
                                />
                                <Label htmlFor="remember">Remember me</Label>
                            </div>

                            <Button
                                type="submit"
                                className="mt-4 min-h-11 w-full"
                                tabIndex={needsHumanCheck ? 5 : 4}
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                Log in
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            <p className="text-center text-sm text-muted-foreground">
                New company?{' '}
                <TextLink href={signup()}>Start free trial</TextLink>
            </p>

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Log in to your account',
    description: 'Enter your email and password below to log in',
};
