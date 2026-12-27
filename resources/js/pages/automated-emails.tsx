import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import Heading from '@/components/heading';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type EmailSetup = {
    kind: string;
    title: string;
    recipient: string;
    when: string;
    status: string;
    template_url: string;
};

type EmailSend = {
    id: number;
    kind: string;
    title: string;
    recipient: string;
    subject: string;
    company_name: string | null;
    sent_at: string;
};

export default function AutomatedEmails({
    emails,
    sends,
}: {
    emails: EmailSetup[];
    sends: EmailSend[];
}) {
    const [query, setQuery] = useState('');
    const visibleSends = useMemo(() => {
        const needle = query.trim().toLowerCase();

        if (needle === '') {
            return sends;
        }

        return sends.filter((send) =>
            [send.title, send.recipient, send.company_name ?? '', send.subject, send.sent_at]
                .join(' ')
                .toLowerCase()
                .includes(needle),
        );
    }, [query, sends]);

    return (
        <>
            <Head title="Automated emails" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Automated emails"
                    description="When each email sends, with a link to the template."
                />

                <section className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b text-left text-muted-foreground">
                                <th className="px-4 py-3 font-medium">Email</th>
                                <th className="px-4 py-3 font-medium">When it sends</th>
                                <th className="px-4 py-3 font-medium">Sent to</th>
                                <th className="px-4 py-3 font-medium">Status</th>
                                <th className="px-4 py-3 font-medium">Template</th>
                            </tr>
                        </thead>
                        <tbody>
                            {emails.map((email) => (
                                <tr key={email.kind} className="border-b align-top last:border-0">
                                    <td className="px-4 py-3 font-medium">{email.title}</td>
                                    <td className="px-4 py-3">{email.when}</td>
                                    <td className="px-4 py-3">{email.recipient}</td>
                                    <td className="px-4 py-3">{email.status}</td>
                                    <td className="px-4 py-3">
                                        <a
                                            href={email.template_url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="font-medium underline-offset-4 hover:underline"
                                        >
                                            Open template
                                        </a>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                <section className="grid gap-3">
                    <div>
                        <h2 className="text-base font-medium">Sent emails</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            These send logs stay until someone removes them.
                        </p>
                    </div>
                    <div className="grid max-w-md gap-2">
                        <Label htmlFor="email-send-search">Search sends</Label>
                        <Input
                            id="email-send-search"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder="Email, person, company, or subject"
                            className="min-h-11"
                        />
                    </div>
                    <div className="overflow-x-auto rounded-xl border">
                        {sends.length === 0 ? (
                            <p className="px-4 py-5 text-sm text-muted-foreground">
                                No sends are recorded yet.
                            </p>
                        ) : visibleSends.length === 0 ? (
                            <p className="px-4 py-5 text-sm text-muted-foreground">
                                No sends match that search.
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="px-4 py-3 font-medium">Email</th>
                                        <th className="px-4 py-3 font-medium">Sent</th>
                                        <th className="px-4 py-3 font-medium">Recipient</th>
                                        <th className="px-4 py-3 font-medium">Company</th>
                                        <th className="px-4 py-3 font-medium">Subject</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {visibleSends.map((send) => (
                                        <tr key={send.id} className="border-b last:border-0">
                                            <td className="px-4 py-3 font-medium">{send.title}</td>
                                            <td className="px-4 py-3 whitespace-nowrap">{send.sent_at}</td>
                                            <td className="px-4 py-3">{send.recipient}</td>
                                            <td className="px-4 py-3">{send.company_name ?? ''}</td>
                                            <td className="px-4 py-3">{send.subject}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </section>
            </div>
        </>
    );
}
