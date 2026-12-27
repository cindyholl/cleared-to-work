import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { index as companiesIndex, show as companyShow } from '@/routes/companies';
import { index as messagesIndex } from '@/routes/companies/messages';

type MessageRow = {
    id: number;
    name: string;
    email: string;
    channel: string;
    kind: string;
    recipient: string | null;
    status: string;
    body: string;
    sent_at: string | null;
};

type MessagesIndexProps = {
    company: {
        name: string;
        subdomain: string;
    };
    messages: MessageRow[];
};

export default function MessagesIndex({ company, messages }: MessagesIndexProps) {
    return (
        <>
            <Head title={`Messages for ${company.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Messages"
                    description={`Emails and texts for training in ${company.name}.`}
                />

                <section className="overflow-hidden rounded-xl border">
                    {messages.length === 0 ? (
                        <p className="px-4 py-5 text-sm text-muted-foreground">
                            No training messages have been sent yet.
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {messages.map((message) => (
                                <li key={message.id} className="grid gap-2 px-4 py-4 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-medium">{message.name}</p>
                                        <Badge variant="secondary">{message.channel}</Badge>
                                        <Badge variant="secondary">{message.kind}</Badge>
                                    </div>
                                    <p className="text-muted-foreground">
                                        {message.email}
                                        {message.recipient && message.recipient !== message.email
                                            ? `, ${message.recipient}`
                                            : ''}
                                    </p>
                                    <p>{message.status}</p>
                                    <p className="whitespace-pre-wrap">{message.body}</p>
                                    {message.sent_at && (
                                        <p className="text-muted-foreground">{message.sent_at}</p>
                                    )}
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

MessagesIndex.layout = (props: MessagesIndexProps) => ({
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
            title: 'Messages',
            href: messagesIndex(props.company.subdomain),
        },
    ],
});
