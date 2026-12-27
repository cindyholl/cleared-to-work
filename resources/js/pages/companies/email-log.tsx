import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { index as companiesIndex, show as companyShow } from '@/routes/companies';
import { index as emailLogIndex } from '@/routes/companies/email-log';

type CorrectionRow = {
    id: number;
    name: string;
    old_email: string;
    new_email: string;
    changed_by: string;
    changed_at: string | null;
};

type EmailLogProps = {
    company: {
        name: string;
        subdomain: string;
    };
    corrections: CorrectionRow[];
};

export default function EmailLog({ company, corrections }: EmailLogProps) {
    return (
        <>
            <Head title={`Email log for ${company.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Email log"
                    description={`Email corrections for people in ${company.name}.`}
                />

                <section className="overflow-hidden rounded-xl border">
                    {corrections.length === 0 ? (
                        <p className="px-4 py-5 text-sm text-muted-foreground">
                            No email corrections have been made yet.
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {corrections.map((correction) => (
                                <li key={correction.id} className="grid gap-2 px-4 py-4 text-sm">
                                    <p className="font-medium">{correction.name}</p>
                                    <p>
                                        {correction.old_email} to {correction.new_email}
                                    </p>
                                    <p className="text-muted-foreground">
                                        Changed by {correction.changed_by}
                                        {correction.changed_at ? `, ${correction.changed_at}` : ''}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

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

EmailLog.layout = (props: EmailLogProps) => ({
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
            title: 'Email log',
            href: emailLogIndex(props.company.subdomain),
        },
    ],
});
