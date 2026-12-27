import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, show, store } from '@/routes/companies';

type CompanyRow = {
    name: string;
    subdomain: string;
    status: string;
    billing?: {
        plan_label: string;
        billing_status_label: string;
        renewal_date: string | null;
        seats_paid: number;
        seats_used: number;
        seats_free: number;
    };
};

type CompaniesIndexProps = {
    companies: CompanyRow[];
    canCreate: boolean;
};

export default function CompaniesIndex({
    companies,
    canCreate,
}: CompaniesIndexProps) {
    return (
        <>
            <Head title="Companies" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Companies"
                    description="Each company keeps its own people and records."
                />

                {companies.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No company is assigned to this account.
                    </p>
                ) : (
                    <div className="overflow-hidden rounded-xl border">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="px-4 py-3 font-medium">
                                        Company
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Web address
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Status
                                    </th>
                                    {canCreate && (
                                        <>
                                            <th className="px-4 py-3 font-medium">
                                                Plan
                                            </th>
                                            <th className="px-4 py-3 font-medium">
                                                Billing
                                            </th>
                                            <th className="px-4 py-3 font-medium">
                                                Seats
                                            </th>
                                        </>
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {companies.map((company) => (
                                    <tr
                                        key={company.subdomain}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            <Link
                                                href={show(company.subdomain)}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {company.name}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3">
                                            {company.subdomain}.clearedtowork.ca
                                        </td>
                                        <td className="px-4 py-3 capitalize">
                                            {company.status}
                                        </td>
                                        {canCreate && (
                                            <>
                                                <td className="px-4 py-3">
                                                    {company.billing
                                                        ?.plan_label ??
                                                        'Standard'}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {company.billing
                                                        ?.billing_status_label ??
                                                        'Not started'}
                                                    {company.billing
                                                        ?.renewal_date
                                                        ? `. Renews ${company.billing.renewal_date}`
                                                        : ''}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {company.billing
                                                        ? `${company.billing.seats_used} used, ${company.billing.seats_free} free`
                                                        : 'None'}
                                                </td>
                                            </>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {canCreate && (
                    <section className="max-w-lg rounded-xl border p-5">
                        <Heading
                            variant="small"
                            title="Add a company"
                            description="Create the company first. Invitations come later."
                        />
                        <Form {...store.form()} className="mt-4 grid gap-4">
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">
                                            Company name
                                        </Label>
                                        <Input id="name" name="name" required />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="subdomain">
                                            Web address
                                        </Label>
                                        <Input
                                            id="subdomain"
                                            name="subdomain"
                                            required
                                            placeholder="abate"
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            This becomes the start of the
                                            company address.
                                        </p>
                                        <InputError
                                            message={errors.subdomain}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="contact_email">
                                            Contact email
                                        </Label>
                                        <Input
                                            id="contact_email"
                                            type="email"
                                            name="contact_email"
                                        />
                                        <InputError
                                            message={errors.contact_email}
                                        />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        {processing && <Spinner />}
                                        Add company
                                    </Button>
                                </>
                            )}
                        </Form>
                    </section>
                )}
            </div>
        </>
    );
}

CompaniesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Companies',
            href: index(),
        },
    ],
};
