import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { show as showPerson } from '@/routes/companies/people';
import { show as pathShow } from '@/routes/companies/paths';
import { index as recordsIndex } from '@/routes/companies/records';

export type CompanyDashboardData = {
    people: number;
    active_people: number;
    people_without_path: number;
    assigned_paths: number;
    finished_paths: number;
    overdue_paths: number;
    lessons_done: number;
    pending_invitations: number;
    status_counts: { label: string; value: number }[];
    path_completion: {
        id: number;
        title: string;
        assigned: number;
        finished: number;
        percent: number;
    }[];
    completions_by_day: { date: string; label: string; value: number }[];
    still_to_finish: {
        assignment_id: number;
        membership_id: number | null;
        name: string;
        path: string;
        progress: string;
        status: string;
        due_date: string | null;
        overdue: boolean;
    }[];
    recent_completions: {
        name: string;
        lesson: string;
        path: string;
        completed_at: string;
    }[];
};

const statusColours = [
    'var(--chart-2)',
    'var(--chart-4)',
    'var(--chart-1)',
    'var(--chart-3)',
];

export default function CompanyDashboard({
    companySubdomain,
    dashboard,
}: {
    companySubdomain: string;
    dashboard: CompanyDashboardData;
}) {
    return (
        <section className="grid gap-4">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 className="text-base font-medium">Training dashboard</h2>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Completion for this company, including who still has
                        training to finish.
                    </p>
                </div>
                <Button asChild variant="outline" className="min-h-11">
                    <Link href={recordsIndex(companySubdomain)}>
                        Open training records
                    </Link>
                </Button>
            </div>

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <StatCard label="People" value={dashboard.people} />
                <StatCard
                    label="Assigned paths"
                    value={dashboard.assigned_paths}
                />
                <StatCard
                    label="Paths finished"
                    value={dashboard.finished_paths}
                />
                <StatCard label="Overdue paths" value={dashboard.overdue_paths} />
                <StatCard
                    label="People with no path"
                    value={dashboard.people_without_path}
                />
                <StatCard
                    label="Waiting to join"
                    value={dashboard.pending_invitations}
                />
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <StatusChart rows={dashboard.status_counts} />
                <DayChart rows={dashboard.completions_by_day} />
            </div>

            <PathChart
                companySubdomain={companySubdomain}
                rows={dashboard.path_completion}
            />

            <div className="grid gap-4 lg:grid-cols-2">
                <StillToFinish
                    companySubdomain={companySubdomain}
                    rows={dashboard.still_to_finish}
                />
                <RecentCompletions rows={dashboard.recent_completions} />
            </div>
        </section>
    );
}

function StatCard({ label, value }: { label: string; value: number }) {
    return (
        <div className="rounded-xl border p-5">
            <p className="text-muted-foreground text-sm">{label}</p>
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
    const radius = 54;
    const circumference = 2 * Math.PI * radius;
    let offset = 0;

    return (
        <section className="rounded-xl border p-5">
            <h3 className="text-base font-medium">Assigned path status</h3>
            <p className="text-muted-foreground mt-1 text-sm">
                How far people have got on the paths assigned to them.
            </p>
            {total === 0 ? (
                <p className="text-muted-foreground mt-6 text-sm">
                    No learning path has been assigned yet.
                </p>
            ) : (
                <div className="mt-5 flex flex-col items-center gap-5 sm:flex-row sm:items-center">
                    <svg
                        viewBox="0 0 140 140"
                        className="size-40 shrink-0"
                        role="img"
                        aria-label={`Assigned path status: ${rows
                            .map((row) => `${row.label} ${row.value}`)
                            .join(', ')}`}
                    >
                        <circle
                            cx="70"
                            cy="70"
                            r={radius}
                            fill="none"
                            stroke="var(--muted)"
                            strokeWidth="16"
                        />
                        {rows.map((row, index) => {
                            const length =
                                total === 0
                                    ? 0
                                    : (row.value / total) * circumference;
                            const circle = (
                                <circle
                                    key={row.label}
                                    cx="70"
                                    cy="70"
                                    r={radius}
                                    fill="none"
                                    stroke={statusColours[index] ?? 'var(--chart-1)'}
                                    strokeWidth="16"
                                    strokeDasharray={`${length} ${circumference - length}`}
                                    strokeDashoffset={-offset}
                                    transform="rotate(-90 70 70)"
                                />
                            );
                            offset += length;

                            return circle;
                        })}
                        <text
                            x="70"
                            y="66"
                            textAnchor="middle"
                            className="fill-foreground text-2xl font-semibold"
                        >
                            {total}
                        </text>
                        <text
                            x="70"
                            y="86"
                            textAnchor="middle"
                            className="fill-muted-foreground text-xs"
                        >
                            assigned
                        </text>
                    </svg>
                    <ul className="grid w-full gap-2 text-sm">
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
                </div>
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
            <h3 className="text-base font-medium">Lessons finished</h3>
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
                                className="bg-primary w-full rounded-sm"
                                style={{
                                    height: `${(row.value / max) * 100}%`,
                                }}
                            />
                        </div>
                        <span className="text-muted-foreground w-full text-center text-[10px]">
                            {index % 2 === 0 || index === rows.length - 1
                                ? row.label.split(' ')[0]
                                : ''}
                        </span>
                    </div>
                ))}
            </div>
        </section>
    );
}

function PathChart({
    companySubdomain,
    rows,
}: {
    companySubdomain: string;
    rows: CompanyDashboardData['path_completion'];
}) {
    return (
        <section className="rounded-xl border p-5">
            <h3 className="text-base font-medium">Completion by path</h3>
            <p className="text-muted-foreground mt-1 text-sm">
                Average lesson progress for each learning path.
            </p>
            {rows.length === 0 ? (
                <p className="text-muted-foreground mt-6 text-sm">
                    No learning path has been added yet.
                </p>
            ) : (
                <ul className="mt-5 grid gap-4">
                    {rows.map((row) => (
                        <li key={row.id} className="grid gap-2">
                            <div className="flex flex-wrap items-baseline justify-between gap-2 text-sm">
                                <Link
                                    href={pathShow({
                                        company: companySubdomain,
                                        learning_path: row.id,
                                    })}
                                    className="font-medium underline-offset-4 hover:underline"
                                >
                                    {row.title}
                                </Link>
                                <span className="text-muted-foreground">
                                    {row.finished} of {row.assigned} finished.
                                    Average {row.percent}%
                                </span>
                            </div>
                            <div
                                className="bg-muted h-2 overflow-hidden rounded-full"
                                role="progressbar"
                                aria-valuemin={0}
                                aria-valuemax={100}
                                aria-valuenow={row.percent}
                                aria-label={`${row.title} average progress`}
                            >
                                <div
                                    className="bg-primary h-full rounded-full"
                                    style={{ width: `${row.percent}%` }}
                                />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function StillToFinish({
    companySubdomain,
    rows,
}: {
    companySubdomain: string;
    rows: CompanyDashboardData['still_to_finish'];
}) {
    return (
        <section className="overflow-hidden rounded-xl border">
            <div className="border-b px-4 py-3">
                <h3 className="text-base font-medium">Still to finish</h3>
            </div>
            {rows.length === 0 ? (
                <p className="text-muted-foreground px-4 py-5 text-sm">
                    Every assigned path is finished.
                </p>
            ) : (
                <ul className="divide-y">
                    {rows.map((row) => (
                        <li
                            key={row.assignment_id}
                            className="flex flex-wrap items-start justify-between gap-3 px-4 py-3 text-sm"
                        >
                            <div>
                                {row.membership_id ? (
                                    <Link
                                        href={showPerson({
                                            company: companySubdomain,
                                            membership: row.membership_id,
                                        })}
                                        className="font-medium underline-offset-4 hover:underline"
                                    >
                                        {row.name}
                                    </Link>
                                ) : (
                                    <p className="font-medium">{row.name}</p>
                                )}
                                <p className="text-muted-foreground">
                                    {row.path}. {row.progress}
                                    {row.due_date
                                        ? `. Due ${formatDueDate(row.due_date)}`
                                        : ''}
                                </p>
                            </div>
                            <Badge variant={row.overdue ? 'destructive' : 'secondary'}>
                                {row.overdue ? 'Overdue' : row.status}
                            </Badge>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function RecentCompletions({
    rows,
}: {
    rows: CompanyDashboardData['recent_completions'];
}) {
    return (
        <section className="overflow-hidden rounded-xl border">
            <div className="border-b px-4 py-3">
                <h3 className="text-base font-medium">Recent completions</h3>
            </div>
            {rows.length === 0 ? (
                <p className="text-muted-foreground px-4 py-5 text-sm">
                    No lesson has been marked done yet.
                </p>
            ) : (
                <ul className="divide-y">
                    {rows.map((row, index) => (
                        <li
                            key={`${row.name}-${row.lesson}-${row.completed_at}-${index}`}
                            className="px-4 py-3 text-sm"
                        >
                            <p className="font-medium">
                                {row.name} finished {row.lesson}
                            </p>
                            <p className="text-muted-foreground">
                                {row.path}. {row.completed_at}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </section>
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
