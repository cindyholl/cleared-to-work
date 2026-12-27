import { Form, Head, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import ResetProgressButton from '@/components/reset-progress-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, show } from '@/routes/companies';
import { index as peopleIndex } from '@/routes/companies/people';
import { resetProgress as resetAssignmentProgress } from '@/routes/companies/assignments';
import {
    markProgress as markLessonProgress,
    resetProgress as resetLessonProgress,
} from '@/routes/companies/assignments/lessons';
import { store as storePersonAssignment } from '@/routes/companies/people/assignments';
import {
    archive,
    password as setPassword,
    passwordReset,
    remove,
    resetProgress as resetPersonProgress,
    restore,
    show as showPerson,
    update,
} from '@/routes/companies/people';
import { update as updateEmail } from '@/routes/companies/people/email';

type EnrolPath = {
    id: number;
    title: string;
    again: boolean;
};

type AssignmentLesson = {
    id: number;
    title: string;
    type: string;
    done: boolean;
};

type PersonAssignment = {
    id: number;
    learning_path_id: number;
    title: string;
    repeat_number: number;
    due_date: string | null;
    progress: string;
    status: string;
    done: number;
    lessons: AssignmentLesson[];
    modules: {
        id: number;
        title: string;
        complete: boolean;
    }[];
};

type CompanyPersonProps = {
    company: {
        name: string;
        subdomain: string;
    };
    person: {
        id: number;
        name: string;
        email: string;
        mobile: string | null;
        role: string;
        is_active: boolean;
    };
    canDeactivate: boolean;
    canReactivate: boolean;
    canEdit: boolean;
    canSetPassword: boolean;
    canSendPasswordReset: boolean;
    canRemove: boolean;
    hasTrainingRecords: boolean;
    passwordRules: string;
    canCorrectEmail: boolean;
    canResetProgress: boolean;
    canMarkLessonsDone: boolean;
    canAssign: boolean;
    enrolPaths: EnrolPath[];
    assignments: PersonAssignment[];
};

function assignmentTitle(assignment: PersonAssignment): string {
    return assignment.repeat_number > 1
        ? `${assignment.title}, take ${assignment.repeat_number}`
        : assignment.title;
}

function formatDueDate(date: string): string {
    return new Date(`${date}T00:00:00`).toLocaleDateString('en-CA', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export default function CompanyPerson({
    company,
    person,
    canDeactivate,
    canReactivate,
    canEdit,
    canSetPassword,
    canSendPasswordReset,
    canRemove,
    hasTrainingRecords,
    passwordRules,
    canCorrectEmail,
    canResetProgress,
    canMarkLessonsDone,
    canAssign,
    enrolPaths,
    assignments,
}: CompanyPersonProps) {
    const { flash } = usePage<{
        flash?: { personNotice?: string | null };
    }>().props;
    const personNotice = flash?.personNotice;
    const personArgs = {
        company: company.subdomain,
        membership: person.id,
    };
    const [pathId, setPathId] = useState(enrolPaths[0]?.id ?? 0);
    const selectedPath = enrolPaths.find((path) => path.id === pathId) ?? enrolPaths[0];

    useEffect(() => {
        if (!enrolPaths.some((path) => path.id === pathId)) {
            setPathId(enrolPaths[0]?.id ?? 0);
        }
    }, [enrolPaths, pathId]);

    return (
        <>
            <Head title={person.name} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <Heading
                        title={person.name}
                        description={`${person.email}${person.mobile ? ` · ${person.mobile}` : ''}`}
                    />
                    <div className="flex flex-wrap gap-2">
                        <Badge variant="secondary" className="capitalize">
                            {person.role}
                        </Badge>
                        <Badge variant={person.is_active ? 'default' : 'outline'}>
                            {person.is_active ? 'Active' : 'Archived'}
                        </Badge>
                    </div>
                </div>

                {personNotice && (
                    <p className="rounded-xl border px-4 py-3 text-sm">
                        {personNotice}
                    </p>
                )}

                {canResetProgress && (
                    <section className="grid gap-4">
                        <div className="rounded-xl border p-5">
                            <Heading
                                variant="small"
                                title="Enrol in training"
                                description="Assign a learning path from this page. If this person has already finished a path, you can enrol them again and the earlier record stays."
                            />
                            {!person.is_active ? (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    Restore this person before enrolling them in training.
                                </p>
                            ) : !canAssign ? (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    Upgrade on the Subscription page before assigning a new path.
                                </p>
                            ) : enrolPaths.length === 0 ? (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    There is no path ready to assign. A path needs at least one lesson, and an open path has to be finished before it can be assigned again.
                                </p>
                            ) : (
                                <Form
                                    {...storePersonAssignment.form(personArgs)}
                                    resetOnSuccess
                                    className="mt-4 grid gap-4 md:grid-cols-[minmax(0,1fr)_12rem_auto] md:items-end"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="enrol-path">Learning path</Label>
                                                <select
                                                    id="enrol-path"
                                                    name="learning_path_id"
                                                    required
                                                    value={pathId}
                                                    onChange={(event) => setPathId(Number(event.target.value))}
                                                    className="border-input h-11 w-full rounded-md border bg-transparent px-3 text-sm"
                                                >
                                                    {enrolPaths.map((path) => (
                                                        <option key={path.id} value={path.id}>
                                                            {path.again ? `${path.title} (enrol again)` : path.title}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError message={errors.learning_path_id} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="enrol-due">Due date (optional)</Label>
                                                <Input
                                                    id="enrol-due"
                                                    name="due_date"
                                                    type="date"
                                                    className="min-h-11"
                                                />
                                                <InputError message={errors.due_date} />
                                            </div>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                                className="min-h-11"
                                            >
                                                {processing && <Spinner />}
                                                {selectedPath?.again ? 'Enrol again' : 'Enrol'}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                        </div>

                        <div className="grid gap-4 rounded-xl border p-5">
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <h2 className="text-base font-medium">Training</h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {canMarkLessonsDone
                                            ? 'See assigned training. Mark a lesson done, or reset work they need to do again.'
                                            : 'See what is assigned, and reset a lesson or a path when this person needs to do that work again on the same assignment.'}
                                    </p>
                                </div>
                                {assignments.length > 1 && (
                                    <ResetProgressButton
                                        action={resetPersonProgress.url(personArgs)}
                                        title={`Reset all progress for ${person.name}`}
                                        description={`Reset every assigned path for ${person.name} in ${company.name}. They will need to complete the lessons again. Assignments and due dates stay in place.`}
                                        label="Reset all progress"
                                    />
                                )}
                            </div>
                            {assignments.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    This person has no assigned paths.
                                </p>
                            ) : (
                                <ul className="grid gap-3">
                                    {assignments.map((assignment) => (
                                        <li
                                            key={assignment.id}
                                            className="grid gap-4 rounded-lg border p-4"
                                        >
                                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                                <div>
                                                    <p className="font-medium">{assignmentTitle(assignment)}</p>
                                                    <p className="mt-1 text-sm text-muted-foreground">
                                                        {assignment.progress}
                                                        {assignment.due_date ? ` · Due ${formatDueDate(assignment.due_date)}` : ''}
                                                    </p>
                                                    <Badge variant="secondary" className="mt-2">
                                                        {assignment.status}
                                                    </Badge>
                                                </div>
                                                <div className="flex flex-wrap gap-2">
                                                    {assignment.status === 'Done' &&
                                                        enrolPaths.some(
                                                            (path) =>
                                                                path.id === assignment.learning_path_id &&
                                                                path.again,
                                                        ) && (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                className="min-h-11"
                                                                onClick={() => setPathId(assignment.learning_path_id)}
                                                            >
                                                                Enrol again
                                                            </Button>
                                                        )}
                                                    <ResetProgressButton
                                                        action={resetAssignmentProgress.url({
                                                            company: company.subdomain,
                                                            assignment: assignment.id,
                                                        })}
                                                        title={`Reset ${assignmentTitle(assignment)}`}
                                                        description={`Reset ${person.name}'s progress on ${assignmentTitle(assignment)}. They will need to complete the lessons again. The assignment and due date stay in place.`}
                                                        label="Reset path"
                                                        confirmLabel="Reset path"
                                                    />
                                                </div>
                                            </div>
                                            {assignment.modules.length > 0 && (
                                                <ul className="grid gap-2">
                                                    {assignment.modules.map((module) => (
                                                        <li
                                                            key={module.id}
                                                            className="flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm"
                                                        >
                                                            <p className="font-medium">{module.title}</p>
                                                            <p className="text-muted-foreground">
                                                                {module.complete ? 'Completed' : 'Still in progress'}
                                                            </p>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                            {assignment.lessons.length > 0 && (
                                                <ul className="grid gap-2">
                                                    {assignment.lessons.map((lesson) => (
                                                        <li
                                                            key={lesson.id}
                                                            className="flex flex-col gap-3 rounded-md border px-3 py-3 sm:flex-row sm:items-center sm:justify-between"
                                                        >
                                                            <div>
                                                                <p className="text-sm font-medium">
                                                                    {lesson.title}
                                                                </p>
                                                                <p className="mt-1 text-sm text-muted-foreground">
                                                                    {lesson.done ? 'Done' : 'Still to do'}
                                                                </p>
                                                            </div>
                                                            <div className="flex flex-wrap gap-2">
                                                                {canMarkLessonsDone && !lesson.done && (
                                                                    <ResetProgressButton
                                                                        action={markLessonProgress.url({
                                                                            company: company.subdomain,
                                                                            assignment: assignment.id,
                                                                            lesson: lesson.id,
                                                                        })}
                                                                        title={`Mark ${lesson.title} done`}
                                                                        description={`Mark this lesson done for ${person.name}. The record will say the platform owner marked it.`}
                                                                        label="Mark done"
                                                                        confirmLabel="Mark done"
                                                                    />
                                                                )}
                                                                <ResetProgressButton
                                                                    action={resetLessonProgress.url({
                                                                        company: company.subdomain,
                                                                        assignment: assignment.id,
                                                                        lesson: lesson.id,
                                                                    })}
                                                                    title={`Reset ${lesson.title}`}
                                                                    description={`Reset ${person.name}'s progress on ${lesson.title}. Other lessons on ${assignmentTitle(assignment)} stay as they are. They will need to complete this lesson again.`}
                                                                    label="Reset lesson"
                                                                    confirmLabel="Reset lesson"
                                                                />
                                                            </div>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </section>
                )}

                <section className="grid gap-4 lg:grid-cols-2">
                    <dl className="grid gap-4 rounded-xl border p-5 text-sm">
                        <h2 className="text-base font-medium">Person details</h2>
                        <div>
                            <dt className="text-muted-foreground">Email</dt>
                            <dd className="mt-1">{person.email}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Mobile</dt>
                            <dd className="mt-1">{person.mobile ?? 'Not set'}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Role</dt>
                            <dd className="mt-1 capitalize">{person.role}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Status</dt>
                            <dd className="mt-1">{person.is_active ? 'Active' : 'Archived'}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Company</dt>
                            <dd className="mt-1">{company.name}</dd>
                        </div>
                    </dl>

                    {canEdit && (
                        <Form
                            {...update.form(personArgs)}
                            className="grid gap-3 rounded-xl border p-5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <h2 className="text-base font-medium">
                                        Edit this person
                                    </h2>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Name</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            required
                                            defaultValue={person.name}
                                            className="min-h-11"
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="mobile">Mobile</Label>
                                        <Input
                                            id="mobile"
                                            name="mobile"
                                            type="tel"
                                            defaultValue={person.mobile ?? ''}
                                            className="min-h-11"
                                        />
                                        <InputError message={errors.mobile} />
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="min-h-11 w-fit"
                                    >
                                        {processing && <Spinner />}
                                        Save person
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </section>

                {(canSetPassword || canSendPasswordReset || canCorrectEmail) && (
                    <section className="grid gap-4 lg:grid-cols-2">
                        {canSetPassword && (
                            <Form
                                {...setPassword.form(personArgs)}
                                resetOnSuccess
                                className="grid gap-3 rounded-xl border p-5"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <h2 className="text-base font-medium">
                                            Set a new password
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            The new password is not sent by email. Tell
                                            this person yourself.
                                        </p>
                                        <div className="grid gap-2">
                                            <Label htmlFor="password">
                                                New password
                                            </Label>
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
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            className="min-h-11 w-fit"
                                        >
                                            {processing && <Spinner />}
                                            Save password
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}

                        <div className="grid gap-4">
                            {canSendPasswordReset && (
                                <Form
                                    {...passwordReset.form(personArgs)}
                                    className="grid gap-3 rounded-xl border p-5"
                                >
                                    {({ processing }) => (
                                        <>
                                            <h2 className="text-base font-medium">
                                                Send a password reset email
                                            </h2>
                                            <p className="text-sm text-muted-foreground">
                                                This sends a reset link to {person.email}.
                                            </p>
                                            <Button
                                                type="submit"
                                                variant="outline"
                                                disabled={processing}
                                                className="min-h-11 w-fit"
                                            >
                                                {processing && <Spinner />}
                                                Send password reset email
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}

                            {canCorrectEmail && (
                                <Form
                                    {...updateEmail.form(personArgs)}
                                    className="grid gap-3 rounded-xl border p-5"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <h2 className="text-base font-medium">
                                                Correct this email
                                            </h2>
                                            <p className="text-sm text-muted-foreground">
                                                The old address, the new address, who made the change, and when stay in the email log.
                                            </p>
                                            <div className="grid gap-2">
                                                <Label htmlFor="email">Corrected email</Label>
                                                <Input
                                                    id="email"
                                                    type="email"
                                                    name="email"
                                                    required
                                                    defaultValue={person.email}
                                                    autoComplete="off"
                                                    className="min-h-11"
                                                />
                                                <InputError message={errors.email} />
                                            </div>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                                className="min-h-11 w-fit"
                                            >
                                                {processing && <Spinner />}
                                                Save corrected email
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                        </div>
                    </section>
                )}

                {canDeactivate && (
                    <div className="grid gap-3 rounded-xl border p-5">
                        <p className="text-sm text-muted-foreground">
                            Archive this person to close their access. Their
                            training records stay with {company.name}, and their
                            paid seat stays used.
                        </p>
                        <ResetProgressButton
                            action={archive.url(personArgs)}
                            title={`Archive ${person.name}`}
                            description={`Archive ${person.name}. They lose access. Their training records stay with ${company.name}.`}
                            label="Archive this person"
                            confirmLabel="Archive"
                        />
                    </div>
                )}

                {canReactivate && (
                    <Form
                        {...restore.form(personArgs)}
                        className="grid gap-3 rounded-xl border p-5"
                    >
                        {({ processing }) => (
                            <>
                                <p className="text-sm text-muted-foreground">
                                    Restore this person to give their access
                                    back. Their training records stay with{' '}
                                    {company.name}.
                                </p>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="min-h-11 w-fit"
                                >
                                    {processing && <Spinner />}
                                    Restore this person
                                </Button>
                            </>
                        )}
                    </Form>
                )}

                {canRemove && (
                    <div className="grid gap-3 rounded-xl border p-5">
                        <p className="text-sm text-muted-foreground">
                            Remove this person from {company.name}. This is
                            available because they have no training records.
                        </p>
                        <ResetProgressButton
                            action={remove.url(personArgs)}
                            title={`Remove ${person.name}`}
                            description={`Remove ${person.name} from ${company.name}. They will no longer belong to this company.`}
                            label="Remove this person"
                            confirmLabel="Remove"
                        />
                    </div>
                )}

                {canEdit && hasTrainingRecords && !canRemove && (
                    <p className="text-sm text-muted-foreground">
                        This person has training records, so they can be
                        archived. They cannot be removed.
                    </p>
                )}
            </div>
        </>
    );
}

CompanyPerson.layout = (props: CompanyPersonProps) => ({
    breadcrumbs: [
        {
            title: 'Companies',
            href: index(),
        },
        {
            title: props.company.name,
            href: show(props.company.subdomain),
        },
        ...(props.canResetProgress
            ? [
                  {
                      title: 'Learners',
                      href: peopleIndex(props.company.subdomain),
                  },
              ]
            : []),
        {
            title: props.person.name,
            href: showPerson({
                company: props.company.subdomain,
                membership: props.person.id,
            }),
        },
    ],
});
