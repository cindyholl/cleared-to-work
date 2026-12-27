import { Form, Head, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index as companiesIndex, show as companyShow } from '@/routes/companies';
import { edit as brandingEdit, update as updateBranding } from '@/routes/companies/branding';

type CompanyBrandingProps = {
    company: {
        name: string;
        subdomain: string;
        logo_url: string | null;
        colour: string | null;
        contact_role: string;
        contact_name: string | null;
        contact_phone: string | null;
        sds_location: string | null;
        eyewash_location: string | null;
        owner_name: string | null;
        owner_phone: string | null;
        safety_rep: string | null;
        first_aid: string | null;
        policy_date: string | null;
        policy_records_email: string | null;
        contact_matches_owner: boolean;
    };
};

export default function CompanyBranding({ company }: CompanyBrandingProps) {
    const { flash } = usePage<{
        flash?: { brandingWarning?: string | null };
    }>().props;
    const brandingWarning = flash?.brandingWarning ?? null;

    return (
        <>
            <Head title={`Company details for ${company.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Company details"
                    description={`Logo, colour, who to call, workplace locations, and policy details for ${company.name}.`}
                />

                {brandingWarning && (
                    <p className="rounded-xl border px-4 py-3 text-sm">
                        {brandingWarning}
                    </p>
                )}

                <section className="max-w-lg rounded-xl border p-5">
                    {company.logo_url && (
                        <img
                            src={company.logo_url}
                            alt=""
                            className="mb-4 h-12 w-auto object-contain"
                        />
                    )}
                    <Form
                        {...updateBranding.form(company.subdomain)}
                        encType="multipart/form-data"
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="brand-logo">Logo</Label>
                                    <Input
                                        id="brand-logo"
                                        name="logo"
                                        type="file"
                                        accept=".jpg,.jpeg,.png,.webp"
                                    />
                                    <InputError message={errors.logo} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="brand-colour">Main colour</Label>
                                    <Input
                                        id="brand-colour"
                                        name="colour"
                                        defaultValue={company.colour ?? ''}
                                        placeholder="Main colour"
                                        autoComplete="off"
                                    />
                                    <InputError message={errors.colour} />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="min-h-11 w-fit"
                                >
                                    {processing && <Spinner />}
                                    Save logo and colour
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                <section className="max-w-lg rounded-xl border p-5">
                    <h2 className="text-base font-semibold">Who to call</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        This name and number can show on the company lesson for who to call.
                    </p>
                    <Form
                        action={`/companies/${company.subdomain}/contact`}
                        method="post"
                        className="mt-4 grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="contact-role">Role</Label>
                                    <select
                                        id="contact-role"
                                        name="contact_role"
                                        defaultValue={company.contact_role}
                                        className="border-input h-11 w-full rounded-md border bg-transparent px-3 text-sm"
                                    >
                                        <option value="supervisor">Supervisor</option>
                                        <option value="lead_hand">Lead hand</option>
                                    </select>
                                    <InputError message={errors.contact_role} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="contact-name">Name</Label>
                                    <Input
                                        id="contact-name"
                                        name="contact_name"
                                        defaultValue={company.contact_name ?? ''}
                                        autoComplete="name"
                                    />
                                    <InputError message={errors.contact_name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="contact-phone">Phone number</Label>
                                    <Input
                                        id="contact-phone"
                                        name="contact_phone"
                                        defaultValue={company.contact_phone ?? ''}
                                        autoComplete="tel"
                                    />
                                    <InputError message={errors.contact_phone} />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="min-h-11 w-fit"
                                >
                                    {processing && <Spinner />}
                                    Save who to call
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                <section className="max-w-lg rounded-xl border p-5">
                    <h2 className="text-base font-semibold">Where things are</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Workers see these on the cheat sheet.
                    </p>
                    <Form
                        action={`/companies/${company.subdomain}/workplace`}
                        method="post"
                        className="mt-4 grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="sds-location">Data sheets</Label>
                                    <Input
                                        id="sds-location"
                                        name="sds_location"
                                        defaultValue={company.sds_location ?? ''}
                                        autoComplete="off"
                                    />
                                    <InputError message={errors.sds_location} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="eyewash-location">Closest eyewash</Label>
                                    <Input
                                        id="eyewash-location"
                                        name="eyewash_location"
                                        defaultValue={company.eyewash_location ?? ''}
                                        autoComplete="off"
                                    />
                                    <InputError message={errors.eyewash_location} />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="min-h-11 w-fit"
                                >
                                    {processing && <Spinner />}
                                    Save locations
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                <section className="max-w-lg rounded-xl border p-5">
                    <h2 className="text-base font-semibold">Policy details</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Workers see these names and the date on the company policy.
                    </p>
                    <Form
                        action={`/companies/${company.subdomain}/policy-details`}
                        method="post"
                        className="mt-4 grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="owner-name">Owner name</Label>
                                    <Input
                                        id="owner-name"
                                        name="owner_name"
                                        defaultValue={company.owner_name ?? ''}
                                        autoComplete="name"
                                    />
                                    <InputError message={errors.owner_name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="owner-phone">Owner phone</Label>
                                    <Input
                                        id="owner-phone"
                                        name="owner_phone"
                                        defaultValue={company.owner_phone ?? ''}
                                        autoComplete="tel"
                                    />
                                    <InputError message={errors.owner_phone} />
                                </div>
                                {company.contact_matches_owner && (
                                    <p className="text-sm text-muted-foreground">
                                        The call contact and the owner are the same person. On the Module 1 sheet, name someone else under If they can’t help.
                                    </p>
                                )}
                                <div className="grid gap-2">
                                    <Label htmlFor="safety-rep">Health and safety rep</Label>
                                    <Input
                                        id="safety-rep"
                                        name="safety_rep"
                                        defaultValue={company.safety_rep ?? ''}
                                        autoComplete="name"
                                    />
                                    <InputError message={errors.safety_rep} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="first-aid">First aid</Label>
                                    <Input
                                        id="first-aid"
                                        name="first_aid"
                                        defaultValue={company.first_aid ?? ''}
                                        autoComplete="name"
                                    />
                                    <InputError message={errors.first_aid} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="policy-date">Policy date</Label>
                                    <Input
                                        id="policy-date"
                                        name="policy_date"
                                        type="date"
                                        defaultValue={company.policy_date ?? ''}
                                    />
                                    <InputError message={errors.policy_date} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="policy-records-email">Policy records email</Label>
                                    <Input
                                        id="policy-records-email"
                                        name="policy_records_email"
                                        type="email"
                                        defaultValue={company.policy_records_email ?? ''}
                                        autoComplete="email"
                                    />
                                    <p className="text-sm text-muted-foreground">
                                        Leave this blank to send signed policies to the company contact email.
                                    </p>
                                    <InputError message={errors.policy_records_email} />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="min-h-11 w-fit"
                                >
                                    {processing && <Spinner />}
                                    Save policy details
                                </Button>
                            </>
                        )}
                    </Form>
                </section>
            </div>
        </>
    );
}

CompanyBranding.layout = (props: CompanyBrandingProps) => ({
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
            title: 'Company details',
            href: brandingEdit(props.company.subdomain),
        },
    ],
});
