import { Form, Head, Link, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ResetProgressButton from '@/components/reset-progress-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    index as companiesIndex,
    show as companyShow,
} from '@/routes/companies';
import { store } from '@/routes/companies/invitations';
import {
    archive,
    index as peopleIndex,
    remove,
    restore,
    show as showPerson,
} from '@/routes/companies/people';

type PersonRow = {
    id: number;
    name: string;
    email: string;
    role: string;
    is_active: boolean;
    can_edit: boolean;
    can_archive: boolean;
    can_restore: boolean;
    can_remove: boolean;
};

type InvitationRow = {
    id: number;
    name: string;
    email: string;
    role: string;
    path: string | null;
    expires_at: string;
};

type InvitePathOption = {
    id: number;
    title: string;
};

type CompanyPeopleProps = {
    company: {
        name: string;
        subdomain: string;
    };
    people: PersonRow[];
    canInvite: boolean;
    canInviteAdmin: boolean;
    invitePaths: InvitePathOption[];
    invitations: InvitationRow[];
    billing: {
        billing_status: string;
        seats_free: number;
        can_invite: boolean;
        needs_paid_seat: boolean;
        trial_ends_at: string | null;
    };
};

export default function CompanyPeople({
    company,
    people,
    canInvite,
    canInviteAdmin,
    invitePaths,
    invitations,
    billing,
}: CompanyPeopleProps) {
    const { flash } = usePage<{
        flash?: { invitationSent?: boolean; personNotice?: string | null };
    }>().props;
    const invitationSent = Boolean(flash?.invitationSent);
    const personNotice = flash?.personNotice;

    return (
        <>
            <Head title={`Learners at ${company.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Learners"
                    description={`People who belong to ${company.name}.`}
                />

                {invitationSent && (
                    <p className="rounded-xl border px-4 py-3 text-sm">
                        Invitation sent. The private link is in the email.
                    </p>
                )}

                {personNotice && (
                    <p className="rounded-xl border px-4 py-3 text-sm">
                        {personNotice}
                    </p>
                )}

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b px-4 py-3">
                        <h2 className="text-base font-medium">
                            People in this company
                        </h2>
                    </div>
                    {people.length === 0 ? (
                        <p className="px-4 py-5 text-sm text-muted-foreground">
                            No people have been added yet.
                        </p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="px-4 py-3 font-medium">
                                        Name
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Email
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Role
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Status
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {people.map((person) => (
                                    <tr
                                        key={person.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            <Link
                                                href={showPerson({
                                                    company: company.subdomain,
                                                    membership: person.id,
                                                })}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {person.name}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3">
                                            {person.email}
                                        </td>
                                        <td className="px-4 py-3 capitalize">
                                            {person.role}
                                        </td>
                                        <td className="px-4 py-3">
                                            {person.is_active
                                                ? 'Active'
                                                : 'Archived'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    className="min-h-11"
                                                >
                                                    <Link
                                                        href={showPerson({
                                                            company:
                                                                company.subdomain,
                                                            membership:
                                                                person.id,
                                                        })}
                                                    >
                                                        {person.can_edit
                                                            ? 'Edit'
                                                            : 'View'}
                                                    </Link>
                                                </Button>
                                                {person.can_archive && (
                                                    <ResetProgressButton
                                                        action={archive.url({
                                                            company:
                                                                company.subdomain,
                                                            membership:
                                                                person.id,
                                                        })}
                                                        title={`Archive ${person.name}`}
                                                        description={`Archive ${person.name}. They lose access. Their training records stay with ${company.name}, and their paid seat stays used.`}
                                                        label="Archive"
                                                        confirmLabel="Archive"
                                                    />
                                                )}
                                                {person.can_restore && (
                                                    <Form
                                                        {...restore.form({
                                                            company:
                                                                company.subdomain,
                                                            membership:
                                                                person.id,
                                                        })}
                                                    >
                                                        {({ processing }) => (
                                                            <Button
                                                                type="submit"
                                                                disabled={
                                                                    processing
                                                                }
                                                                className="min-h-11"
                                                            >
                                                                {processing && (
                                                                    <Spinner />
                                                                )}
                                                                Restore
                                                            </Button>
                                                        )}
                                                    </Form>
                                                )}
                                                {person.can_remove && (
                                                    <ResetProgressButton
                                                        action={remove.url({
                                                            company:
                                                                company.subdomain,
                                                            membership:
                                                                person.id,
                                                        })}
                                                        title={`Remove ${person.name}`}
                                                        description={`Remove ${person.name} from ${company.name}. This is only available when they have no training records.`}
                                                        label="Remove"
                                                        confirmLabel="Remove"
                                                    />
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>

                {canInvite && (
                    <section className="grid gap-6 lg:grid-cols-2">
                        <div className="rounded-xl border p-5">
                            <Heading
                                variant="small"
                                title="Invite a person"
                                description="They will get a private link to set a password and join this company. You can also put them on a learning path."
                            />
                            {billing.billing_status === 'trial' &&
                                billing.trial_ends_at && (
                                    <p className="mt-3 text-sm text-muted-foreground">
                                        Free trial ends {billing.trial_ends_at}.
                                        You can invite people during the trial.
                                    </p>
                                )}
                            {!billing.can_invite && (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    {billing.billing_status === 'trial_ended'
                                        ? 'Upgrade on the Subscription page before inviting someone.'
                                        : 'Pay the yearly fee on the Subscription page before inviting someone.'}
                                </p>
                            )}
                            {billing.can_invite &&
                                billing.needs_paid_seat &&
                                billing.seats_free < 1 && (
                                    <p className="mt-3 text-sm text-muted-foreground">
                                        Buy an employee seat on the Subscription
                                        page before inviting an employee. Admins
                                        do not use a seat.
                                    </p>
                                )}
                            <Form
                                {...store.form(company.subdomain)}
                                resetOnSuccess
                                className="mt-4 grid gap-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="invite-name">
                                                Name
                                            </Label>
                                            <Input
                                                id="invite-name"
                                                name="name"
                                                required
                                            />
                                            <InputError message={errors.name} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="invite-email">
                                                Email
                                            </Label>
                                            <Input
                                                id="invite-email"
                                                type="email"
                                                name="email"
                                                required
                                            />
                                            <InputError
                                                message={errors.email}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="invite-role">
                                                Role
                                            </Label>
                                            <select
                                                id="invite-role"
                                                name="role"
                                                defaultValue="employee"
                                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm"
                                            >
                                                <option value="employee">
                                                    Employee
                                                </option>
                                                {canInviteAdmin && (
                                                    <option value="admin">
                                                        Admin
                                                    </option>
                                                )}
                                            </select>
                                            <InputError message={errors.role} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="invite-path">
                                                Learning path (optional)
                                            </Label>
                                            <select
                                                id="invite-path"
                                                name="learning_path_id"
                                                defaultValue=""
                                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm"
                                            >
                                                <option value="">
                                                    No path yet
                                                </option>
                                                {invitePaths.map((path) => (
                                                    <option
                                                        key={path.id}
                                                        value={path.id}
                                                    >
                                                        {path.title}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={
                                                    errors.learning_path_id
                                                }
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {processing && <Spinner />}
                                            Send invitation
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </div>

                        <div className="overflow-hidden rounded-xl border">
                            <div className="border-b px-4 py-3">
                                <h2 className="text-base font-medium">
                                    Waiting to join
                                </h2>
                            </div>
                            {invitations.length === 0 ? (
                                <p className="px-4 py-5 text-sm text-muted-foreground">
                                    No invitations are waiting.
                                </p>
                            ) : (
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left text-muted-foreground">
                                            <th className="px-4 py-3 font-medium">
                                                Name
                                            </th>
                                            <th className="px-4 py-3 font-medium">
                                                Email
                                            </th>
                                            <th className="px-4 py-3 font-medium">
                                                Role
                                            </th>
                                            <th className="px-4 py-3 font-medium">
                                                Path
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {invitations.map((invitation) => (
                                            <tr
                                                key={invitation.id}
                                                className="border-b last:border-0"
                                            >
                                                <td className="px-4 py-3">
                                                    {invitation.name}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {invitation.email}
                                                </td>
                                                <td className="px-4 py-3 capitalize">
                                                    {invitation.role}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {invitation.path ??
                                                        'Not set'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

CompanyPeople.layout = (props: CompanyPeopleProps) => ({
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
            title: 'Learners',
            href: peopleIndex(props.company.subdomain),
        },
    ],
});
