import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { show as companyShow } from '@/routes/companies';
import { download, show as overviewShow } from '@/routes/overview';

type OverviewTotals = {
    companies: number;
    companies_training: number;
    companies_paid: number;
    companies_trial: number;
    learners: number;
    assigned_paths: number;
    finished_paths: number;
    ready_to_sign: number;
    in_progress: number;
    not_started: number;
    lessons_assigned: number;
    lessons_done: number;
    lesson_completion: number;
    path_completion: number;
    rating_average: number | null;
    rating_count: number;
    rating_skipped: number;
    anonymised_ratings: number;
    audio_listen_ms: number;
    audio_listen_label: string;
    scorm_time_ms: number;
    scorm_time_label: string;
    scorm_sessions_timed: number;
};

type CompanyRow = {
    name: string;
    subdomain: string;
    plan_label: string;
    billing_label: string;
    learners: number;
    assigned_paths: number;
    finished_paths: number;
    lesson_completion: number;
    rating_average: number | null;
    rating_count: number;
    audio_listen_label: string;
    renewal_date: string | null;
    using_training: boolean;
};

type FinanceTotals = {
    companies_new: number;
    companies_trial_ended: number;
    companies_overdue: number;
    companies_renewing: number;
    people: number;
    admins: number;
    seats_paid: number;
    seats_used: number;
    received_cents: number;
    received_label: string;
    payments_paid: number;
    payments_pending: number;
    payments_failed: number;
    complimentary_seats: number;
};

type NewCompanyRow = {
    name: string;
    subdomain: string;
    plan_label: string;
    billing_label: string;
    signed_up: string;
    trial_ends: string | null;
    people: number;
};

type RenewalRow = {
    name: string;
    subdomain: string;
    plan_label: string;
    billing_label: string;
    renewal_date: string | null;
    seats_paid: number;
    seats_used: number;
};

type PaymentRow = {
    id: number;
    company: string;
    subdomain: string;
    kind: string;
    status: string;
    amount: string;
    quantity: number;
    reason: string | null;
    paid_at: string;
};

type ModuleCompanyRow = {
    name: string;
    subdomain: string;
    assigned: number;
    completed: number;
    in_progress: number;
    not_started: number;
    completion: number;
};

type ModuleRow = {
    key: string;
    title: string;
    assigned: number;
    completed: number;
    in_progress: number;
    not_started: number;
    completion: number;
    companies: ModuleCompanyRow[];
};

type OverviewProps = {
    totals: OverviewTotals;
    finance: FinanceTotals;
    new_companies: NewCompanyRow[];
    renewals: RenewalRow[];
    payments: PaymentRow[];
    status_counts: { label: string; value: number }[];
    completions_by_day: { date: string; label: string; value: number }[];
    modules: ModuleRow[];
    companies: CompanyRow[];
};

const statusColours = [
    'var(--chart-2)',
    'var(--chart-4)',
    'var(--chart-1)',
    'var(--chart-3)',
];

export default function Overview({
    totals,
    finance,
    new_companies,
    renewals,
    payments,
    status_counts,
    completions_by_day,
    modules,
    companies,
}: OverviewProps) {
    return (
        <>
            <Head title="Training overview" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Training overview"
                        description="Training totals and payments across every company."
                    />
                    <Button asChild variant="outline" className="min-h-11">
                        <a href={download.url()}>Download totals</a>
                    </Button>
                </div>

                <p className="text-sm text-muted-foreground">
                    The download has totals only. Company names and payment rows stay on this page.
                </p>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Companies" value={totals.companies} />
                    <StatCard
                        label="Companies training"
                        value={totals.companies_training}
                    />
                    <StatCard label="Active learners" value={totals.learners} />
                    <StatCard
                        label="Assigned paths"
                        value={totals.assigned_paths}
                    />
                    <StatCard
                        label="Lesson completion"
                        value={`${totals.lesson_completion}%`}
                    />
                    <StatCard
                        label="Paths finished"
                        value={`${totals.path_completion}%`}
                    />
                    <StatCard
                        label="Average rating"
                        value={
                            totals.rating_average === null
                                ? 'None yet'
                                : totals.rating_average.toFixed(1)
                        }
                    />
                    <StatCard
                        label="Audio listen time"
                        value={totals.audio_listen_label}
                    />
                    {totals.scorm_sessions_timed > 0 && (
                        <StatCard
                            label="SCORM time reported"
                            value={totals.scorm_time_label}
                        />
                    )}
                </div>

                <p className="text-sm text-muted-foreground">
                    Audio listen time counts the audio people actually played.
                    Other lesson types do not record time yet.
                </p>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Paid companies" value={totals.companies_paid} />
                    <StatCard
                        label="Trial companies"
                        value={totals.companies_trial}
                    />
                    <StatCard
                        label="Lessons finished"
                        value={`${totals.lessons_done} of ${totals.lessons_assigned}`}
                    />
                    <StatCard
                        label="Lesson ratings"
                        value={totals.rating_count}
                    />
                </div>

                <section className="grid gap-4">
                    <div>
                        <h2 className="text-base font-medium">Modules</h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            How many people have completed each module on the
                            Ontario Starter Path.
                        </p>
                    </div>
                    {modules.length === 0 ? (
                        <p className="rounded-xl border px-4 py-5 text-sm text-muted-foreground">
                            No company has the starter path yet.
                        </p>
                    ) : (
                        <div className="grid gap-3">
                            {modules.map((module) => (
                                <ModuleCard key={module.key} module={module} />
                            ))}
                        </div>
                    )}
                    <p className="text-sm text-muted-foreground">
                        A module is completed when its required lessons are done
                        and its policy is signed. Reference pages stay optional.
                    </p>
                </section>

                <section className="grid gap-4">
                    <div>
                        <h2 className="text-base font-medium">
                            Signups and payments
                        </h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            New companies, paid access, renewals, and recorded payments.
                        </p>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <StatCard
                            label="Money received"
                            value={finance.received_label}
                        />
                        <StatCard label="People" value={finance.people} />
                        <StatCard
                            label="New companies"
                            value={finance.companies_new}
                        />
                        <StatCard
                            label="Renewing soon"
                            value={finance.companies_renewing}
                        />
                        <StatCard
                            label="Paid seats"
                            value={finance.seats_paid}
                        />
                        <StatCard
                            label="Seats used"
                            value={finance.seats_used}
                        />
                        <StatCard
                            label="Trial ended"
                            value={finance.companies_trial_ended}
                        />
                        <StatCard
                            label="Overdue"
                            value={finance.companies_overdue}
                        />
                    </div>

                    <p className="text-sm text-muted-foreground">
                        Money received counts paid yearly fees and seat payments.
                        Complimentary seats are listed separately.
                        {finance.complimentary_seats > 0
                            ? ` ${finance.complimentary_seats} complimentary seats have been granted.`
                            : ''}
                        {finance.payments_pending > 0 || finance.payments_failed > 0
                            ? ` ${finance.payments_pending} pending and ${finance.payments_failed} failed.`
                            : ''}
                    </p>

                    <FinanceTable
                        title="New companies"
                        description="Companies that signed up in the last 30 days."
                        empty="No company has signed up in the last 30 days."
                        columns={['Company', 'Plan', 'Billing', 'Signed up', 'Trial ends', 'People']}
                        rows={new_companies.map((company) => ({
                            key: company.subdomain,
                            subdomain: company.subdomain,
                            cells: [
                                company.name,
                                company.plan_label,
                                company.billing_label,
                                company.signed_up,
                                company.trial_ends ?? 'None',
                                String(company.people),
                            ],
                        }))}
                    />

                    <FinanceTable
                        title="Renewals"
                        description="Overdue companies, and paid companies renewing in the next 60 days."
                        empty="No renewal is due in the next 60 days."
                        columns={['Company', 'Plan', 'Billing', 'Renewal date', 'Seats paid', 'Seats used']}
                        rows={renewals.map((company) => ({
                            key: company.subdomain,
                            subdomain: company.subdomain,
                            cells: [
                                company.name,
                                company.plan_label,
                                company.billing_label,
                                company.renewal_date ?? 'Not set',
                                String(company.seats_paid),
                                String(company.seats_used),
                            ],
                        }))}
                    />

                    <section className="overflow-x-auto rounded-xl border">
                        <div className="border-b px-4 py-3">
                            <h2 className="text-base font-medium">Payments</h2>
                            <p className="text-muted-foreground mt-1 text-sm">
                                Every yearly fee, seat payment, and complimentary seat grant.
                            </p>
                        </div>
                        {payments.length === 0 ? (
                            <p className="px-4 py-5 text-sm text-muted-foreground">
                                No payment has been recorded yet.
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="px-4 py-3 font-medium">Company</th>
                                        <th className="px-4 py-3 font-medium">Date</th>
                                        <th className="px-4 py-3 font-medium">Payment</th>
                                        <th className="px-4 py-3 font-medium">Status</th>
                                        <th className="px-4 py-3 font-medium">Quantity</th>
                                        <th className="px-4 py-3 font-medium">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {payments.map((payment) => (
                                        <tr
                                            key={payment.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="px-4 py-3">
                                                {payment.subdomain ? (
                                                    <Link
                                                        href={companyShow(payment.subdomain)}
                                                        className="font-medium hover:underline"
                                                    >
                                                        {payment.company}
                                                    </Link>
                                                ) : (
                                                    payment.company
                                                )}
                                                {payment.reason && (
                                                    <p className="text-muted-foreground mt-1">
                                                        {payment.reason}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">{payment.paid_at}</td>
                                            <td className="px-4 py-3">{payment.kind}</td>
                                            <td className="px-4 py-3">{payment.status}</td>
                                            <td className="px-4 py-3">{payment.quantity}</td>
                                            <td className="px-4 py-3">{payment.amount}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </section>
                </section>

                <div className="grid gap-4 lg:grid-cols-2">
                    <StatusChart rows={status_counts} />
                    <DayChart rows={completions_by_day} />
                </div>

                <section className="overflow-x-auto rounded-xl border">
                    <div className="border-b px-4 py-3">
                        <h2 className="text-base font-medium">Companies</h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Companies using training are listed first.
                        </p>
                    </div>
                    {companies.length === 0 ? (
                        <p className="px-4 py-5 text-sm text-muted-foreground">
                            No company has been added yet.
                        </p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="px-4 py-3 font-medium">
                                        Company
                                    </th>
                                    <th className="px-4 py-3 font-medium">Plan</th>
                                    <th className="px-4 py-3 font-medium">
                                        Billing
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Learners
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Paths
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Finished
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Lessons
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Rating
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Audio time
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Renewal
                                    </th>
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
                                                href={companyShow(
                                                    company.subdomain,
                                                )}
                                                className="font-medium hover:underline"
                                            >
                                                {company.name}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3">
                                            {company.plan_label}
                                        </td>
                                        <td className="px-4 py-3">
                                            {company.billing_label}
                                        </td>
                                        <td className="px-4 py-3">
                                            {company.learners}
                                        </td>
                                        <td className="px-4 py-3">
                                            {company.assigned_paths}
                                        </td>
                                        <td className="px-4 py-3">
                                            {company.finished_paths}
                                        </td>
                                        <td className="px-4 py-3">
                                            {company.lesson_completion}%
                                        </td>
                                        <td className="px-4 py-3">
                                            {company.rating_average === null
                                                ? 'None yet'
                                                : `${company.rating_average.toFixed(1)} (${company.rating_count})`}
                                        </td>
                                        <td className="px-4 py-3">
                                            {company.audio_listen_label}
                                        </td>
                                        <td className="px-4 py-3">
                                            {company.renewal_date ?? 'Not set'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>

                {(totals.rating_skipped > 0 || totals.anonymised_ratings > 0) && (
                    <p className="text-sm text-muted-foreground">
                        {ratingNote(totals)}
                    </p>
                )}
            </div>
        </>
    );
}

function ratingNote(totals: OverviewTotals): string {
    const parts: string[] = [];

    if (totals.rating_skipped === 1) {
        parts.push('1 lesson rating was skipped.');
    } else if (totals.rating_skipped > 1) {
        parts.push(`${totals.rating_skipped} lesson ratings were skipped.`);
    }

    if (totals.anonymised_ratings === 1) {
        parts.push(
            '1 rating is kept with no company attached, and it still counts in the average.',
        );
    } else if (totals.anonymised_ratings > 1) {
        parts.push(
            `${totals.anonymised_ratings} ratings are kept with no company attached, and they still count in the average.`,
        );
    }

    return parts.join(' ');
}

function FinanceTable({
    title,
    description,
    empty,
    columns,
    rows,
}: {
    title: string;
    description: string;
    empty: string;
    columns: string[];
    rows: { key: string; subdomain: string; cells: string[] }[];
}) {
    return (
        <section className="overflow-x-auto rounded-xl border">
            <div className="border-b px-4 py-3">
                <h2 className="text-base font-medium">{title}</h2>
                <p className="text-muted-foreground mt-1 text-sm">{description}</p>
            </div>
            {rows.length === 0 ? (
                <p className="px-4 py-5 text-sm text-muted-foreground">{empty}</p>
            ) : (
                <table className="w-full text-sm">
                    <thead>
                        <tr className="border-b text-left text-muted-foreground">
                            {columns.map((column) => (
                                <th key={column} className="px-4 py-3 font-medium">
                                    {column}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.key} className="border-b last:border-0">
                                {row.cells.map((cell, index) => (
                                    <td key={`${row.key}-${index}`} className="px-4 py-3">
                                        {index === 0 ? (
                                            <Link
                                                href={companyShow(row.subdomain)}
                                                className="font-medium hover:underline"
                                            >
                                                {cell}
                                            </Link>
                                        ) : (
                                            cell
                                        )}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </section>
    );
}

function ModuleCard({ module }: { module: ModuleRow }) {
    return (
        <article className="grid gap-4 rounded-xl border p-5">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h3 className="text-base font-medium">{module.title}</h3>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {completedLabel(module.completed, module.assigned)}
                    </p>
                </div>
                <p className="text-2xl font-semibold tracking-tight">
                    {module.completion}%
                </p>
            </div>
            <ProgressBar
                percent={module.completion}
                label={`${module.title}: ${module.completion}% completed`}
            />
            <dl className="grid gap-3 sm:grid-cols-3">
                <ModuleStat label="Completed" value={module.completed} />
                <ModuleStat
                    label="Still in progress"
                    value={module.in_progress}
                />
                <ModuleStat label="Not started" value={module.not_started} />
            </dl>
            {module.companies.length > 0 && (
                <ul className="grid gap-2">
                    {module.companies.map((company) => (
                        <li
                            key={company.subdomain}
                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm"
                        >
                            <Link
                                href={companyShow(company.subdomain)}
                                className="font-medium hover:underline"
                            >
                                {company.name}
                            </Link>
                            <span className="text-muted-foreground">
                                {completedLabel(
                                    company.completed,
                                    company.assigned,
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </article>
    );
}

function completedLabel(completed: number, assigned: number): string {
    if (assigned === 0) {
        return 'No one is assigned yet.';
    }

    if (assigned === 1) {
        return completed === 1
            ? '1 of 1 person has completed this.'
            : '0 of 1 person has completed this.';
    }

    return `${completed} of ${assigned} people have completed this.`;
}

function ModuleStat({ label, value }: { label: string; value: number }) {
    return (
        <div>
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-lg font-medium">{value}</dd>
        </div>
    );
}

function ProgressBar({
    percent,
    label,
}: {
    percent: number;
    label: string;
}) {
    return (
        <div
            className="h-2 overflow-hidden rounded-full bg-muted"
            role="progressbar"
            aria-label={label}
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

function StatCard({
    label,
    value,
}: {
    label: string;
    value: number | string;
}) {
    return (
        <div className="rounded-xl border p-5">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-2 text-3xl font-semibold tracking-tight">{value}</p>
        </div>
    );
}

function StatusChart({
    rows,
}: {
    rows: { label: string; value: number }[];
}) {
    const total = rows.reduce((sum, row) => sum + row.value, 0);

    return (
        <section className="rounded-xl border p-5">
            <h2 className="text-base font-medium">Assigned path status</h2>
            <p className="text-muted-foreground mt-1 text-sm">
                How far people have got on the paths assigned to them.
            </p>
            {total === 0 ? (
                <p className="text-muted-foreground mt-6 text-sm">
                    No learning path has been assigned yet.
                </p>
            ) : (
                <ul className="mt-5 grid gap-2 text-sm">
                    {rows.map((row, index) => (
                        <li
                            key={row.label}
                            className="flex items-center justify-between gap-3"
                        >
                            <span className="flex items-center gap-2">
                                <span
                                    className="size-2.5 rounded-full"
                                    style={{
                                        backgroundColor:
                                            statusColours[index] ??
                                            'var(--chart-1)',
                                    }}
                                />
                                {row.label}
                            </span>
                            <span className="font-medium">{row.value}</span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function DayChart({
    rows,
}: {
    rows: { date: string; label: string; value: number }[];
}) {
    const max = Math.max(1, ...rows.map((row) => row.value));
    const total = rows.reduce((sum, row) => sum + row.value, 0);

    return (
        <section className="rounded-xl border p-5">
            <h2 className="text-base font-medium">Lessons finished</h2>
            <p className="text-muted-foreground mt-1 text-sm">
                Lessons completed in the last 14 days. {total} in this period.
            </p>
            <div
                className="mt-5 flex h-44 items-end gap-1"
                role="img"
                aria-label={`Lessons finished in the last 14 days: ${total}`}
            >
                {rows.map((row, index) => (
                    <div
                        key={row.date}
                        className="flex min-w-0 flex-1 flex-col items-center gap-2"
                        title={`${row.label}: ${row.value}`}
                    >
                        <span className="text-muted-foreground text-[10px]">
                            {row.value > 0 ? row.value : ''}
                        </span>
                        <div className="bg-muted flex h-28 w-full items-end overflow-hidden rounded-sm">
                            <div
                                className="w-full rounded-sm"
                                style={{
                                    height: `${Math.max(row.value === 0 ? 0 : 8, (row.value / max) * 100)}%`,
                                    backgroundColor:
                                        index === rows.length - 1
                                            ? 'var(--chart-1)'
                                            : 'var(--chart-2)',
                                }}
                            />
                        </div>
                        <span className="text-muted-foreground hidden text-[10px] sm:block">
                            {index % 2 === 0 ? row.label : ''}
                        </span>
                    </div>
                ))}
            </div>
        </section>
    );
}

Overview.layout = {
    breadcrumbs: [
        {
            title: 'Training overview',
            href: overviewShow(),
        },
    ],
};
