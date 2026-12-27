import { Form, Head, Link, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index as companiesIndex, show as companyShow } from '@/routes/companies';
import { agree, show as textsShow, stop } from '@/routes/companies/texts';

type TextsProps = {
    company: {
        name: string;
        subdomain: string;
    };
    mobile: string | null;
    agreed: boolean;
    stopped: boolean;
};

export default function CompanyTexts({
    company,
    mobile,
    agreed,
    stopped,
}: TextsProps) {
    const canManageTraining = usePage<{
        currentCompany: { canManageTraining?: boolean } | null;
    }>().props.currentCompany?.canManageTraining;

    if (!canManageTraining) {
        return (
            <>
                <Head title={`Texts from ${company.name}`} />
                <div className="learner-body">
                    <h1 className="learner-title">Texts</h1>
                    <p className="learner-lead">
                        Training texts from {company.name}. A text is sent only after you agree.
                    </p>
                    <p className="mt-6">
                        {agreed
                            ? `You agreed to texts from ${company.name}.`
                            : stopped
                              ? `Texts from ${company.name} are stopped.`
                              : `You have not agreed to texts from ${company.name}.`}
                    </p>
                    <Form {...agree.form(company.subdomain)} className="mt-6 grid gap-4">
                        {({ processing, errors }) => (
                            <>
                                <label className="grid gap-2 font-semibold" htmlFor="mobile">
                                    Mobile
                                    <input
                                        id="mobile"
                                        name="mobile"
                                        type="tel"
                                        inputMode="tel"
                                        autoComplete="tel"
                                        defaultValue={mobile ?? ''}
                                        required
                                        className="min-h-14 rounded-md border border-[#8a8a99] px-3 text-lg"
                                    />
                                </label>
                                <InputError message={errors.mobile} />
                                <label className="flex items-start gap-3 text-lg">
                                    <input
                                        type="checkbox"
                                        name="agreed"
                                        value="1"
                                        defaultChecked={agreed}
                                        className="mt-1 size-7"
                                        required
                                    />
                                    <span>I agree to receive texts from {company.name} about training.</span>
                                </label>
                                <InputError message={errors.agreed} />
                                <button type="submit" className="learner-btn" disabled={processing}>
                                    {processing && <Spinner />}
                                    Agree to texts
                                </button>
                            </>
                        )}
                    </Form>
                    <Form {...stop.form(company.subdomain)} className="mt-8 grid gap-4">
                        {({ processing, errors }) => (
                            <>
                                <label className="grid gap-2 font-semibold" htmlFor="stop">
                                    Type STOP to stop texts
                                    <input
                                        id="stop"
                                        name="stop"
                                        autoComplete="off"
                                        required
                                        className="min-h-14 rounded-md border border-[#8a8a99] px-3 text-lg"
                                    />
                                </label>
                                <InputError message={errors.stop} />
                                <button type="submit" className="learner-btn learner-btn-outline" disabled={processing}>
                                    {processing && <Spinner />}
                                    Stop texts
                                </button>
                            </>
                        )}
                    </Form>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={`Texts from ${company.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Texts"
                    description={`Training texts from ${company.name}. A text is sent only after you agree.`}
                />

                <p className="max-w-lg text-sm text-muted-foreground">
                    No text provider is chosen yet. A text that would go out is
                    written to the local log. No real text is sent.
                </p>

                {agreed ? (
                    <p className="rounded-xl border px-4 py-3 text-sm">
                        You agreed to texts from {company.name}.
                    </p>
                ) : stopped ? (
                    <p className="rounded-xl border px-4 py-3 text-sm">
                        Texts from {company.name} are stopped.
                    </p>
                ) : (
                    <p className="rounded-xl border px-4 py-3 text-sm">
                        You have not agreed to texts from {company.name}.
                    </p>
                )}

                <Form
                    {...agree.form(company.subdomain)}
                    className="grid max-w-lg gap-4 rounded-xl border p-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="mobile">Mobile</Label>
                                <Input
                                    id="mobile"
                                    name="mobile"
                                    type="tel"
                                    inputMode="tel"
                                    autoComplete="tel"
                                    defaultValue={mobile ?? ''}
                                    required
                                />
                                <InputError message={errors.mobile} />
                            </div>
                            <label className="flex min-h-11 items-start gap-3 text-sm">
                                <input
                                    type="checkbox"
                                    name="agreed"
                                    value="1"
                                    defaultChecked={agreed}
                                    className="mt-1 size-4"
                                    required
                                />
                                <span>
                                    I agree to receive texts from {company.name}{' '}
                                    about training.
                                </span>
                            </label>
                            <InputError message={errors.agreed} />
                            <Button type="submit" disabled={processing} className="min-h-11">
                                {processing && <Spinner />}
                                Agree to texts
                            </Button>
                        </>
                    )}
                </Form>

                <Form
                    {...stop.form(company.subdomain)}
                    className="grid max-w-lg gap-4 rounded-xl border p-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="stop">Type STOP to stop texts</Label>
                                <Input
                                    id="stop"
                                    name="stop"
                                    autoComplete="off"
                                    required
                                />
                                <InputError message={errors.stop} />
                            </div>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={processing}
                                className="min-h-11"
                            >
                                {processing && <Spinner />}
                                Stop texts
                            </Button>
                        </>
                    )}
                </Form>

                <p className="text-sm">
                    <Link
                        href={companyShow(company.subdomain)}
                        className="underline-offset-4 hover:underline"
                    >
                        Back to {company.name}
                    </Link>
                </p>
            </div>
        </>
    );
}

CompanyTexts.layout = (props: TextsProps) => ({
    breadcrumbs: [
        {
            title: 'Companies',
            href: companiesIndex(),
        },
        {
            title: props.company.name,
            href: companyShow(props.company.subdomain),
        },
        {
            title: 'Texts',
            href: textsShow(props.company.subdomain),
        },
    ],
});
