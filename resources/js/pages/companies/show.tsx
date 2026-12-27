import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import CompanyDashboard, {
    type CompanyDashboardData,
} from '@/components/company-dashboard';
import Heading from '@/components/heading';
import { StarterPathOutline, type StarterOutlineModule } from '@/components/starter-path-outline';
import { Button } from '@/components/ui/button';
import { index, show } from '@/routes/companies';
import { show as subscriptionShow } from '@/routes/companies/subscription';
import { show as lessonShow } from '@/routes/companies/lessons';
import { show as pathShow } from '@/routes/companies/paths';
import { proof as recordsProof } from '@/routes/companies/records';

type AssignedLessonRow = {
    id: number;
    kind: 'lesson' | 'heading' | 'subheading' | 'break';
    lesson_id: number | null;
    title: string;
    type: string | null;
    done: boolean;
    lesson_number: number | null;
    open?: boolean;
};

type AssignedPathRow = {
    id: number;
    title: string;
    due_date: string | null;
    progress: string;
    status: string;
    done: number;
    total: number;
    percent: number;
    lessons: AssignedLessonRow[];
    modules: StarterOutlineModule[];
    is_starter: boolean;
    next_lesson: AssignedLessonRow | null;
};

type CompanyShowProps = {
    company: {
        name: string;
        subdomain: string;
        status: string;
        contact_email: string | null;
        logo_url: string | null;
        colour: string | null;
    };
    canManageTraining: boolean;
    canManagePlan: boolean;
    canDownloadProof: boolean;
    assignedPaths: AssignedPathRow[];
    dashboard: CompanyDashboardData | null;
    billing: {
        plan_label: string;
        billing_status: string;
        billing_status_label: string;
        renewal_date: string | null;
        trial_ends_at: string | null;
        yearly_fee: string;
        seat_fee: string;
        seats_paid: number;
        seats_used: number;
        seats_free: number;
    } | null;
};

export default function CompanyShow({
    company,
    canManageTraining,
    canManagePlan,
    canDownloadProof,
    assignedPaths,
    dashboard,
    billing,
}: CompanyShowProps) {
    if (!canManageTraining) {
        return (
            <EmployeeTrainingHome
                company={company}
                assignedPaths={assignedPaths}
                canDownloadProof={canDownloadProof}
            />
        );
    }

    return (
        <>
            <Head title={company.name} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title={company.name}
                    description={`${company.subdomain}.clearedtowork.ca`}
                />

                {canManageTraining &&
                    billing &&
                    (billing.billing_status === 'trial' ||
                        billing.billing_status === 'trial_ended') && (
                        <section className="grid gap-3 rounded-xl border p-5">
                            <h2 className="text-base font-medium">
                                {billing.billing_status === 'trial'
                                    ? 'Free trial'
                                    : 'Trial ended'}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {billing.billing_status === 'trial'
                                    ? `Your free trial ends ${billing.trial_ends_at ?? 'in 7 days'}. You can invite people and assign your own paths now. Upgrade at any time for SCORM upload.`
                                    : 'Records stay available. Upgrade to invite people, assign new paths, and add SCORM lessons.'}
                            </p>
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11 w-fit"
                            >
                                <Link
                                    href={subscriptionShow(company.subdomain)}
                                >
                                    Open subscription
                                </Link>
                            </Button>
                        </section>
                    )}

                {canManagePlan && billing && (
                    <section className="grid gap-3 rounded-xl border p-5">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 className="text-base font-medium">
                                    Billing
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {billing.plan_label} plan.{' '}
                                    {billing.billing_status_label}.
                                    {billing.renewal_date
                                        ? ` Renews ${billing.renewal_date}.`
                                        : ''}{' '}
                                    {billing.yearly_fee} a year,{' '}
                                    {billing.seat_fee} a seat.
                                </p>
                            </div>
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link
                                    href={subscriptionShow(company.subdomain)}
                                >
                                    Open subscription
                                </Link>
                            </Button>
                        </div>
                        <p className="text-sm">
                            Seats: {billing.seats_paid} paid,{' '}
                            {billing.seats_used} used, {billing.seats_free}{' '}
                            free.
                        </p>
                    </section>
                )}

                {dashboard && (
                    <CompanyDashboard
                        companySubdomain={company.subdomain}
                        dashboard={dashboard}
                    />
                )}
            </div>
        </>
    );
}

function formatDueDate(value: string): string {
    const date = new Date(`${value}T00:00:00`);

    return date.toLocaleDateString('en-CA', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function lessonTypeLabel(type: string): string {
    if (type === 'text') {
        return 'Text';
    }

    if (type === 'video') {
        return 'Video';
    }

    if (type === 'scorm') {
        return 'INTERACTIVE';
    }

    if (type === 'audio') {
        return 'Audio';
    }

    if (type === 'quiz') {
        return 'Quiz';
    }

    if (type === 'policy') {
        return 'Policy';
    }

    return 'Link';
}

function ProgressBar({ percent }: { percent: number }) {
    return (
        <div
            className="h-2 overflow-hidden rounded-full bg-muted"
            role="progressbar"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={percent}
        >
            <div
                className="h-full rounded-full bg-primary"
                style={{ width: `${percent}%` }}
            />
        </div>
    );
}

function EmployeeTrainingHome({
    company,
    assignedPaths,
    canDownloadProof,
}: {
    company: CompanyShowProps['company'];
    assignedPaths: AssignedPathRow[];
    canDownloadProof: boolean;
}) {
    const remainingPaths = assignedPaths.filter(
        (path) => path.status !== 'Done',
    );
    const finishedPaths = assignedPaths.filter(
        (path) => path.status === 'Done',
    );
    const doneLessons = assignedPaths.reduce((sum, path) => sum + path.done, 0);
    const totalLessons = assignedPaths.reduce(
        (sum, path) => sum + path.total,
        0,
    );
    const overallPercent =
        totalLessons === 0 ? 0 : Math.round((doneLessons / totalLessons) * 100);
    const nextPath =
        remainingPaths.find((path) => path.next_lesson) ?? remainingPaths[0] ?? null;
    const firstName = usePage<{ auth: { user: { name: string } | null } }>().props.auth.user?.name.split(' ')[0] ?? '';
    const nextLesson = nextPath?.next_lesson ?? null;
    const nextLessonId = nextLesson?.lesson_id ?? nextLesson?.id ?? null;

    return (
        <>
            <Head title={`Your training at ${company.name}`} />
            <div className="learner-body">
                <h1 className="learner-title">Hi {firstName}</h1>
                {assignedPaths.length === 0 ? (
                    <p className="learner-lead">
                        No training is assigned yet. When a learning path is assigned to you, it will show here.
                    </p>
                ) : (
                    <>
                        <section className="learner-sum">
                            <div>Your training</div>
                            <div className="learner-sum-count">
                                {doneLessons} of {totalLessons} done
                            </div>
                            <div className="learner-seg" aria-hidden="true">
                                {Array.from({ length: Math.max(totalLessons, 1) }).map((_, index) => (
                                    <span key={index} className={index < doneLessons ? 'on' : ''} />
                                ))}
                            </div>
                            {nextLesson && nextPath ? (
                                <>
                                    <p className="mt-4 text-lg font-medium">Next: {nextLesson.title}</p>
                                    <Link
                                        href={lessonShow(
                                            {
                                                company: company.subdomain,
                                                lesson: nextLessonId ?? nextLesson.id,
                                            },
                                            { query: { path: nextPath.id } },
                                        )}
                                        className="learner-btn learner-btn-light mt-4"
                                    >
                                        {doneLessons > 0 ? 'Continue' : 'Start'}
                                    </Link>
                                </>
                            ) : nextPath?.status === 'Ready to sign' ? (
                                <>
                                    <p className="mt-4 text-lg font-medium">Next: read and sign {nextPath.title}</p>
                                    <Link
                                        href={pathShow({
                                            company: company.subdomain,
                                            learning_path: nextPath.id,
                                        })}
                                        className="learner-btn learner-btn-light mt-4"
                                    >
                                        Read and sign
                                    </Link>
                                </>
                            ) : nextPath ? (
                                <>
                                    <p className="mt-4 text-lg font-medium">Next: {nextPath.title}</p>
                                    <Link
                                        href={pathShow({
                                            company: company.subdomain,
                                            learning_path: nextPath.id,
                                        })}
                                        className="learner-btn learner-btn-light mt-4"
                                    >
                                        Continue
                                    </Link>
                                </>
                            ) : (
                                <p className="mt-4 text-lg font-medium">
                                    You have finished every assigned path.
                                </p>
                            )}
                        </section>

                        {[...remainingPaths, ...finishedPaths].map((path) => (
                            <section key={path.id} className="mb-8">
                                <h2 className="text-2xl font-medium">{path.title}</h2>
                                <p className="mt-1 text-[#5f5f6c]">
                                    {path.progress}. {path.status}
                                    {path.due_date ? `. Due ${formatDueDate(path.due_date)}` : ''}
                                </p>
                                {path.is_starter ? (
                                    <StarterPathOutline
                                        modules={path.modules ?? []}
                                        learner
                                        lessonHref={(lesson) =>
                                            lessonShow(
                                                {
                                                    company: company.subdomain,
                                                    lesson: lesson.lesson_id ?? lesson.id,
                                                },
                                                { query: { path: path.id } },
                                            )
                                        }
                                    />
                                ) : (
                                <ul className="learner-rows">
                                    {path.lessons.map((lesson) => (
                                        lesson.kind === 'heading' ? (
                                            <li key={lesson.id} className="marker">
                                                <h3 className="pt-5 pb-1 text-xl font-medium">{lesson.title}</h3>
                                            </li>
                                        ) : lesson.kind === 'subheading' ? (
                                            <li key={lesson.id} className="marker">
                                                <h4 className="pt-3 pb-1 pl-4 text-base font-medium">{lesson.title}</h4>
                                            </li>
                                        ) : lesson.kind === 'break' ? (
                                            <li key={lesson.id} className="marker py-3" aria-hidden="true">
                                                <hr className="border-[#8a8a99]" />
                                            </li>
                                        ) : lesson.open === false && !lesson.done ? (
                                        <li key={lesson.id} className="waiting">
                                            <div className="learner-wait">
                                                <span className="learner-no">{lesson.lesson_number}</span>
                                                <span>
                                                    <b className="block text-lg font-medium">{lesson.title}</b>
                                                    <small className="text-[#5f5f6c]">Finish the lesson before this one</small>
                                                </span>
                                            </div>
                                        </li>
                                        ) : (
                                        <li key={lesson.id} className={lesson.done ? 'done' : ''}>
                                            <Link
                                                href={lessonShow(
                                                    {
                                                        company: company.subdomain,
                                                        lesson: lesson.lesson_id ?? lesson.id,
                                                    },
                                                    { query: { path: path.id } },
                                                )}
                                            >
                                                <span className="learner-no">{lesson.done ? '✓' : lesson.lesson_number}</span>
                                                <span>
                                                    <b className="block text-lg font-medium">{lesson.title}</b>
                                                    <small className="text-[#5f5f6c]">
                                                        {lesson.done ? 'Done' : lessonTypeLabel(lesson.type ?? 'link')}
                                                    </small>
                                                </span>
                                                <ChevronRight className="learner-go size-5" />
                                            </Link>
                                        </li>
                                        )
                                    ))}
                                </ul>
                                )}
                                {path.status === 'Ready to sign' && (
                                    <Link
                                        href={pathShow({
                                            company: company.subdomain,
                                            learning_path: path.id,
                                        })}
                                        className="learner-btn mt-4"
                                    >
                                        Read and sign
                                    </Link>
                                )}
                            </section>
                        ))}
                    </>
                )}

                {canDownloadProof && (
                    <div className="mt-8 grid gap-3">
                        <a href={recordsProof.url(company.subdomain)} className="learner-btn learner-btn-outline">
                            Download my proof
                        </a>
                    </div>
                )}
            </div>
        </>
    );
}

function TrainingPathCard({
    companySubdomain,
    path,
}: {
    companySubdomain: string;
    path: AssignedPathRow;
}) {
    const remainingLessons = path.lessons.filter((lesson) => !lesson.done);

    return (
        <article className="rounded-xl border p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="text-lg font-semibold">{path.title}</h3>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {path.progress}. {path.status}
                        {path.due_date
                            ? `. Due ${formatDueDate(path.due_date)}`
                            : ''}
                    </p>
                </div>
                <p className="text-2xl font-semibold tracking-tight">
                    {path.percent}%
                </p>
            </div>
            <div className="mt-4">
                <ProgressBar percent={path.percent} />
            </div>
            {remainingLessons.length > 0 ? (
                <ul className="mt-4 grid gap-2">
                    {remainingLessons.map((lesson) => (
                        <li key={lesson.id}>
                            <Link
                                href={lessonShow(
                                    {
                                        company: companySubdomain,
                                        lesson: lesson.id,
                                    },
                                    { query: { path: path.id } },
                                )}
                                className="flex min-h-11 items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm hover:bg-accent"
                            >
                                <span className="font-medium">
                                    {lesson.title}
                                </span>
                                <span className="text-muted-foreground">
                                    {lessonTypeLabel(lesson.type)}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="mt-4 text-sm">
                    {path.status === 'Ready to sign'
                        ? 'Every lesson is done. Read and sign the terms to finish.'
                        : 'Every lesson in this path is done.'}
                </p>
            )}
            <Button
                asChild
                variant="outline"
                className="mt-4 min-h-11 w-full sm:w-fit"
            >
                <Link
                    href={pathShow({
                        company: companySubdomain,
                        learning_path: path.id,
                    })}
                >
                    Open this path
                </Link>
            </Button>
        </article>
    );
}

CompanyShow.layout = (props: CompanyShowProps) => ({
    breadcrumbs: [
        {
            title: 'Companies',
            href: index(),
        },
        {
            title: props.company.name,
            href: show(props.company.subdomain),
        },
    ],
});
