import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import Heading from '@/components/heading';
import ResetProgressButton from '@/components/reset-progress-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    index as companiesIndex,
    show as companyShow,
} from '@/routes/companies';
import { resetProgress as resetAssignmentProgress } from '@/routes/companies/assignments';
import { markProgress as markLessonProgress } from '@/routes/companies/assignments/lessons';
import { show as certificateShow } from '@/routes/companies/certificates';
import {
    download as downloadPathCertificate,
    show as pathCertificateShow,
} from '@/routes/companies/path-certificates';
import { show as showPerson } from '@/routes/companies/people';
import {
    certificates as exportCertificates,
    exportMethod,
    index as recordsIndex,
} from '@/routes/companies/records';

type LessonRow = {
    id: number;
    title: string;
    type: string;
    done: boolean;
    completed_at: string | null;
    recorded_by: string | null;
    scorm_score: string | null;
    scorm_status: string | null;
    certificate_id: number | null;
    certificate_name: string | null;
    certificate_expires_on: string | null;
    policy_signed_name: string | null;
    policy_signed_at: string | null;
    policy_signature_url: string | null;
};

type RecordRow = {
    id: number;
    membership_id: number | null;
    name: string;
    email: string;
    mobile: string | null;
    role: string | null;
    is_active: boolean;
    path: string;
    progress: string;
    status: string;
    finished: boolean;
    done: number;
    total: number;
    percent: number;
    assigned_at: string | null;
    assigned_by: string | null;
    due_date: string | null;
    overdue: boolean;
    certificate_count: number;
    path_certificate_id: number | null;
    starter: boolean;
    signed_name: string | null;
    signed_at: string | null;
    lessons: LessonRow[];
    modules: {
        id: number;
        title: string;
        complete: boolean;
    }[];
};

type RecordsIndexProps = {
    company: {
        name: string;
        subdomain: string;
    };
    summary: {
        assigned: number;
        finished: number;
        in_progress: number;
        ready_to_sign: number;
        not_started: number;
        overdue: number;
        certificates: number;
    };
    rows: RecordRow[];
    canMarkLessonsDone: boolean;
};

type StatusFilter =
    | 'all'
    | 'Not started'
    | 'In progress'
    | 'Ready to sign'
    | 'Done'
    | 'Overdue';

export default function RecordsIndex({
    company,
    summary,
    rows,
    canMarkLessonsDone,
}: RecordsIndexProps) {
    const [query, setQuery] = useState('');
    const [statusFilter, setStatusFilter] = useState<StatusFilter>('all');
    const [pathFilter, setPathFilter] = useState('all');
    const [openId, setOpenId] = useState<number | null>(null);

    const paths = useMemo(
        () =>
            [...new Set(rows.map((row) => row.path))].sort((left, right) =>
                left.localeCompare(right),
            ),
        [rows],
    );

    const visibleRows = useMemo(() => {
        const needle = query.trim().toLowerCase();

        return rows.filter((row) => {
            if (statusFilter === 'Overdue' && !row.overdue) {
                return false;
            }

            if (
                statusFilter !== 'all' &&
                statusFilter !== 'Overdue' &&
                row.status !== statusFilter
            ) {
                return false;
            }

            if (pathFilter !== 'all' && row.path !== pathFilter) {
                return false;
            }

            if (needle === '') {
                return true;
            }

            return [row.name, row.email, row.mobile ?? '', row.path, row.status]
                .join(' ')
                .toLowerCase()
                .includes(needle);
        });
    }, [pathFilter, query, rows, statusFilter]);

    return (
        <>
            <Head title={`Training records for ${company.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Training records"
                        description={`Who has finished each assigned path in ${company.name}.`}
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button asChild className="min-h-11">
                            <a href={exportMethod.url(company.subdomain)}>
                                Export full CSV
                            </a>
                        </Button>
                        {summary.certificates > 0 ? (
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <a
                                    href={exportCertificates.url(
                                        company.subdomain,
                                    )}
                                >
                                    Export certificates
                                </a>
                            </Button>
                        ) : (
                            <Button
                                variant="outline"
                                className="min-h-11"
                                disabled
                            >
                                Export certificates
                            </Button>
                        )}
                    </div>
                </div>

                <p className="text-sm text-muted-foreground">
                    The CSV has one row for each lesson, including contact
                    details, due dates, lesson results, SCORM scores, uploaded
                    files, and signed certificates. The certificate zip has one
                    printable file for each signed path, plus an index of those
                    files.
                </p>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Assigned paths"
                        value={summary.assigned}
                        active={statusFilter === 'all'}
                        onClick={() => setStatusFilter('all')}
                    />
                    <StatCard
                        label="Finished"
                        value={summary.finished}
                        active={statusFilter === 'Done'}
                        onClick={() => setStatusFilter('Done')}
                    />
                    <StatCard
                        label="In progress"
                        value={summary.in_progress}
                        active={statusFilter === 'In progress'}
                        onClick={() => setStatusFilter('In progress')}
                    />
                    <StatCard
                        label="Ready to sign"
                        value={summary.ready_to_sign}
                        active={statusFilter === 'Ready to sign'}
                        onClick={() => setStatusFilter('Ready to sign')}
                    />
                    <StatCard
                        label="Not started"
                        value={summary.not_started}
                        active={statusFilter === 'Not started'}
                        onClick={() => setStatusFilter('Not started')}
                    />
                    <StatCard
                        label="Overdue"
                        value={summary.overdue}
                        active={statusFilter === 'Overdue'}
                        onClick={() => setStatusFilter('Overdue')}
                    />
                    <StatCard
                        label="Certificates"
                        value={summary.certificates}
                    />
                </div>

                <section className="grid gap-3 rounded-xl border p-4 md:grid-cols-3">
                    <div className="grid gap-2">
                        <Label htmlFor="records-search">Search</Label>
                        <Input
                            id="records-search"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder="Name, email, mobile, or path"
                            className="min-h-11"
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="records-status">Status</Label>
                        <Select
                            value={statusFilter}
                            onValueChange={(value) =>
                                setStatusFilter(value as StatusFilter)
                            }
                        >
                            <SelectTrigger
                                id="records-status"
                                className="min-h-11 w-full"
                            >
                                <SelectValue placeholder="All statuses" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All statuses
                                </SelectItem>
                                <SelectItem value="Not started">
                                    Not started
                                </SelectItem>
                                <SelectItem value="In progress">
                                    In progress
                                </SelectItem>
                                <SelectItem value="Ready to sign">
                                    Ready to sign
                                </SelectItem>
                                <SelectItem value="Done">Done</SelectItem>
                                <SelectItem value="Overdue">Overdue</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="records-path">Learning path</Label>
                        <Select
                            value={pathFilter}
                            onValueChange={setPathFilter}
                        >
                            <SelectTrigger
                                id="records-path"
                                className="min-h-11 w-full"
                            >
                                <SelectValue placeholder="All paths" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All paths</SelectItem>
                                {paths.map((path) => (
                                    <SelectItem key={path} value={path}>
                                        {path}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </section>

                {rows.length === 0 ? (
                    <section className="rounded-xl border px-4 py-5">
                        <p className="text-sm text-muted-foreground">
                            No learning path has been assigned yet.
                        </p>
                    </section>
                ) : visibleRows.length === 0 ? (
                    <section className="rounded-xl border px-4 py-5">
                        <p className="text-sm text-muted-foreground">
                            No records match that search.
                        </p>
                    </section>
                ) : (
                    <>
                        <p className="text-sm text-muted-foreground">
                            Showing {visibleRows.length} of {rows.length}{' '}
                            assigned paths.
                        </p>
                        <div className="hidden overflow-hidden rounded-xl border lg:block">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="px-4 py-3 font-medium">
                                            Person
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Path
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Progress
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Due
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Status
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Certificate
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            <span className="sr-only">
                                                Details
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {visibleRows.map((row) => (
                                        <RecordTableRows
                                            key={row.id}
                                            company={company.subdomain}
                                            canMarkLessonsDone={canMarkLessonsDone}
                                            row={row}
                                            open={openId === row.id}
                                            onToggle={() =>
                                                setOpenId(
                                                    openId === row.id
                                                        ? null
                                                        : row.id,
                                                )
                                            }
                                        />
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="grid gap-4 lg:hidden">
                            {visibleRows.map((row) => (
                                <RecordCard
                                    key={row.id}
                                    company={company.subdomain}
                                    canMarkLessonsDone={canMarkLessonsDone}
                                    row={row}
                                    open={openId === row.id}
                                    onToggle={() =>
                                        setOpenId(
                                            openId === row.id ? null : row.id,
                                        )
                                    }
                                />
                            ))}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

function RecordTableRows({
    company,
    canMarkLessonsDone,
    row,
    open,
    onToggle,
}: {
    company: string;
    canMarkLessonsDone: boolean;
    row: RecordRow;
    open: boolean;
    onToggle: () => void;
}) {
    return (
        <>
            <tr className="border-b last:border-0">
                <td className="px-4 py-3 align-top">
                    <PersonLink company={company} row={row} />
                    <p className="mt-1 text-muted-foreground">{row.email}</p>
                </td>
                <td className="px-4 py-3 align-top">
                    <p className="font-medium">{row.path}</p>
                    <p className="mt-1 text-muted-foreground">
                        {row.assigned_at
                            ? `Assigned ${row.assigned_at}`
                            : 'Assigned'}
                        {row.assigned_by ? ` by ${row.assigned_by}` : ''}
                    </p>
                </td>
                <td className="px-4 py-3 align-top">
                    <p>{row.progress}</p>
                    <ProgressBar percent={row.percent} />
                </td>
                <td className="px-4 py-3 align-top">
                    {row.due_date ?? 'No due date'}
                </td>
                <td className="px-4 py-3 align-top">
                    <StatusBadge row={row} />
                </td>
                <td className="px-4 py-3 align-top">
                    <CertificateLinks company={company} row={row} />
                </td>
                <td className="px-4 py-3 align-top">
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        aria-expanded={open}
                        onClick={onToggle}
                    >
                        {open ? 'Hide lessons' : 'Show lessons'}
                    </Button>
                </td>
            </tr>
            {open && (
                <tr className="border-b last:border-0">
                    <td colSpan={7} className="bg-muted/30 px-4 py-4">
                        <RecordDetails
                            company={company}
                            canMarkLessonsDone={canMarkLessonsDone}
                            row={row}
                        />
                    </td>
                </tr>
            )}
        </>
    );
}

function RecordCard({
    company,
    canMarkLessonsDone,
    row,
    open,
    onToggle,
}: {
    company: string;
    canMarkLessonsDone: boolean;
    row: RecordRow;
    open: boolean;
    onToggle: () => void;
}) {
    return (
        <article className="overflow-hidden rounded-xl border">
            <div className="grid gap-3 px-4 py-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <PersonLink company={company} row={row} />
                        <p className="mt-1 text-sm text-muted-foreground">
                            {row.email}
                            {row.mobile ? ` · ${row.mobile}` : ''}
                            {row.role ? ` · ${row.role}` : ''}
                            {!row.is_active ? ' · Inactive' : ''}
                        </p>
                    </div>
                    <StatusBadge row={row} />
                </div>
                <div>
                    <p className="font-medium">{row.path}</p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {row.progress}
                        {row.due_date ? `. Due ${row.due_date}` : ''}
                    </p>
                    <ProgressBar percent={row.percent} />
                </div>
                <CertificateLinks company={company} row={row} />
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    aria-expanded={open}
                    onClick={onToggle}
                >
                    {open ? 'Hide lessons' : 'Show lessons'}
                </Button>
            </div>
            {open && (
                <div className="border-t px-4 py-4">
                    <RecordDetails
                        company={company}
                        canMarkLessonsDone={canMarkLessonsDone}
                        row={row}
                    />
                </div>
            )}
        </article>
    );
}

function RecordDetails({
    company,
    canMarkLessonsDone,
    row,
}: {
    company: string;
    canMarkLessonsDone: boolean;
    row: RecordRow;
}) {
    return (
        <div className="grid gap-4">
            <dl className="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt className="text-muted-foreground">Mobile</dt>
                    <dd className="mt-1">{row.mobile ?? 'None saved'}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Role</dt>
                    <dd className="mt-1">
                        {row.role ?? 'Unknown'}
                        {!row.is_active ? '. Inactive' : ''}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Assigned</dt>
                    <dd className="mt-1">
                        {row.assigned_at ?? 'Unknown'}
                        {row.assigned_by ? ` by ${row.assigned_by}` : ''}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Signed</dt>
                    <dd className="mt-1">
                        {row.signed_at
                            ? `${row.signed_name} on ${row.signed_at}`
                            : row.status === 'Ready to sign'
                              ? 'Waiting for a signature'
                              : 'Not signed yet'}
                    </dd>
                </div>
            </dl>
            {row.modules.length > 0 ? (
                <ul className="grid gap-2">
                    {row.modules.map((module) => (
                        <li
                            key={module.id}
                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm"
                        >
                            <p className="font-medium">{module.title}</p>
                            <p className="text-muted-foreground">
                                {module.complete ? 'Completed' : 'Still in progress'}
                            </p>
                        </li>
                    ))}
                </ul>
            ) : null}
            <ul className="divide-y rounded-xl border">
                {row.lessons.map((lesson) => (
                    <li
                        key={lesson.id}
                        className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm"
                    >
                        <div>
                            <p className="font-medium">{lesson.title}</p>
                            <p className="text-muted-foreground">
                                {lessonTypeLabel(lesson.type)}
                                {lesson.completed_at
                                    ? `. Done ${lesson.completed_at}`
                                    : '. Still to do'}
                                {lesson.recorded_by
                                    ? `. ${lesson.recorded_by}`
                                    : ''}
                                {lesson.scorm_score
                                    ? `. Score ${lesson.scorm_score}`
                                    : ''}
                                {lesson.scorm_status
                                    ? `. ${lesson.scorm_status}`
                                    : ''}
                            </p>
                            {lesson.certificate_expires_on && (
                                <p className="text-muted-foreground">
                                    Uploaded file expires{' '}
                                    {lesson.certificate_expires_on}
                                </p>
                            )}
                            {lesson.policy_signed_at && (
                                <p className="text-muted-foreground">
                                    Signed by {lesson.policy_signed_name} on{' '}
                                    {lesson.policy_signed_at}
                                </p>
                            )}
                            {lesson.policy_signature_url && (
                                <img
                                    src={lesson.policy_signature_url}
                                    alt="Policy signature"
                                    className="mt-2 h-16 w-auto rounded-md border bg-white"
                                />
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {lesson.certificate_id && (
                                <a
                                    href={certificateShow.url({
                                        company,
                                        certificate: lesson.certificate_id,
                                    })}
                                    className="underline-offset-4 hover:underline"
                                >
                                    {lesson.certificate_name ?? 'Uploaded file'}
                                </a>
                            )}
                            {canMarkLessonsDone && !lesson.done && (
                                <ResetProgressButton
                                    action={markLessonProgress.url({
                                        company,
                                        assignment: row.id,
                                        lesson: lesson.id,
                                    })}
                                    title={`Mark ${lesson.title} done`}
                                    description={`Mark this lesson done for ${row.name}. The record will say the platform owner marked it.`}
                                    label="Mark done"
                                    confirmLabel="Mark done"
                                />
                            )}
                            <Badge
                                variant={lesson.done ? 'default' : 'secondary'}
                            >
                                {lesson.done ? 'Done' : 'Still to do'}
                            </Badge>
                        </div>
                    </li>
                ))}
            </ul>
            <ResetProgressButton
                action={resetAssignmentProgress.url({
                    company,
                    assignment: row.id,
                })}
                title={`Reset ${row.path}`}
                description={`Reset ${row.name}'s progress on ${row.path}. They will need to complete the lessons again. The assignment and due date stay in place.`}
                label="Reset path"
                confirmLabel="Reset path"
            />
        </div>
    );
}

function PersonLink({ company, row }: { company: string; row: RecordRow }) {
    if (!row.membership_id) {
        return <p className="font-medium">{row.name}</p>;
    }

    return (
        <Link
            href={showPerson({
                company,
                membership: row.membership_id,
            })}
            className="font-medium underline-offset-4 hover:underline"
        >
            {row.name}
        </Link>
    );
}

function CertificateLinks({
    company,
    row,
}: {
    company: string;
    row: RecordRow;
}) {
    if (!row.path_certificate_id) {
        if (row.starter) {
            return null;
        }

        return (
            <p className="text-sm text-muted-foreground">
                {row.status === 'Ready to sign'
                    ? 'Waiting to sign'
                    : 'No signed certificate'}
            </p>
        );
    }

    return (
        <div className="grid gap-1 text-sm">
            <Link
                href={pathCertificateShow({
                    company,
                    path_certificate: row.path_certificate_id,
                })}
                className="underline-offset-4 hover:underline"
            >
                View certificate
            </Link>
            <a
                href={downloadPathCertificate.url({
                    company,
                    path_certificate: row.path_certificate_id,
                })}
                className="underline-offset-4 hover:underline"
            >
                Download
            </a>
        </div>
    );
}

function StatusBadge({ row }: { row: RecordRow }) {
    return (
        <Badge variant={row.overdue ? 'destructive' : 'secondary'}>
            {row.overdue ? 'Overdue' : row.status}
        </Badge>
    );
}

function ProgressBar({ percent }: { percent: number }) {
    return (
        <div
            className="mt-2 h-2 overflow-hidden rounded-full bg-muted"
            aria-hidden="true"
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
    active = false,
    onClick,
}: {
    label: string;
    value: number;
    active?: boolean;
    onClick?: () => void;
}) {
    const content = (
        <>
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-2 text-3xl font-semibold tracking-tight">
                {value}
            </p>
        </>
    );

    if (!onClick) {
        return <div className="rounded-xl border p-5">{content}</div>;
    }

    return (
        <button
            type="button"
            onClick={onClick}
            className={`rounded-xl border p-5 text-left ${
                active ? 'border-primary' : ''
            }`}
        >
            {content}
        </button>
    );
}

function lessonTypeLabel(type: string): string {
    if (type === 'text') {
        return 'Text';
    }

    if (type === 'video') {
        return 'Video';
    }

    if (type === 'scorm') {
        return 'SCORM';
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

RecordsIndex.layout = (props: RecordsIndexProps) => ({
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
            title: 'Training records',
            href: recordsIndex(props.company.subdomain),
        },
    ],
});
