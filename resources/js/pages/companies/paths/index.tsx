import { Form, Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index as companiesIndex, show as companyShow } from '@/routes/companies';
import {
    index as pathsIndex,
    show as pathShow,
    store,
} from '@/routes/companies/paths';

type PathRow = {
    id: number;
    title: string;
    deadline_days: number | null;
    due_date: string | null;
    lessons: number;
    progress: string | null;
    status: string | null;
    done: number | null;
    total: number | null;
    percent: number | null;
};

type PathsIndexProps = {
    company: {
        name: string;
        subdomain: string;
    };
    canManage: boolean;
    paths: PathRow[];
};

export default function PathsIndex({
    company,
    canManage,
    paths,
}: PathsIndexProps) {
    if (!canManage) {
        return (
            <>
                <Head title={`Learning paths for ${company.name}`} />
                <div className="learner-body">
                    <h1 className="learner-title">Learning paths</h1>
                    <p className="learner-lead">Paths assigned to you.</p>
                    {paths.length === 0 ? (
                        <p className="mt-6">No learning path has been assigned to you yet.</p>
                    ) : (
                        <ul className="learner-rows mt-6">
                            {paths.map((path, index) => (
                                <li key={path.id} className={path.status === 'Done' ? 'done' : ''}>
                                    <Link
                                        href={pathShow({
                                            company: company.subdomain,
                                            learning_path: path.id,
                                        })}
                                    >
                                        <span className="learner-no">
                                            {path.status === 'Done' ? '✓' : index + 1}
                                        </span>
                                        <span>
                                            <b className="block text-lg font-medium">{path.title}</b>
                                            <small className="text-[#5f5f6c]">
                                                {path.progress ?? 'Not started'}
                                                {path.status ? `. ${path.status}` : ''}
                                            </small>
                                        </span>
                                        <ChevronRight className="learner-go size-5" />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={`Learning paths for ${company.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Learning paths"
                    description={
                        canManage
                            ? `Paths for ${company.name} only.`
                            : 'Paths assigned to you in this company.'
                    }
                />

                {canManage ? (
                    <section className="overflow-hidden rounded-xl border">
                        <div className="border-b px-4 py-3">
                            <h2 className="text-base font-medium">Paths in this company</h2>
                        </div>
                        {paths.length === 0 ? (
                            <p className="px-4 py-5 text-sm text-muted-foreground">
                                No learning paths have been added yet.
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="px-4 py-3 font-medium">Title</th>
                                        <th className="px-4 py-3 font-medium">Lessons</th>
                                        <th className="px-4 py-3 font-medium">Progress</th>
                                        <th className="px-4 py-3 font-medium">Status</th>
                                        <th className="px-4 py-3 font-medium">Days to finish</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {paths.map((path) => (
                                        <tr key={path.id} className="border-b last:border-0">
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={pathShow({
                                                        company: company.subdomain,
                                                        learning_path: path.id,
                                                    })}
                                                    className="font-medium underline-offset-4 hover:underline"
                                                >
                                                    {path.title}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-3">{path.lessons}</td>
                                            <td className="px-4 py-3">
                                                {path.progress ?? 'Not assigned to you'}
                                            </td>
                                            <td className="px-4 py-3">
                                                {path.status ?? 'Not assigned to you'}
                                            </td>
                                            <td className="px-4 py-3">
                                                {path.deadline_days ?? 'Not set'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </section>
                ) : paths.length === 0 ? (
                    <section className="rounded-xl border p-5">
                        <p className="font-medium">No learning path has been assigned to you yet.</p>
                    </section>
                ) : (
                    <section className="grid gap-4">
                        {paths.map((path) => (
                            <article key={path.id} className="rounded-xl border p-5">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <h2 className="text-lg font-semibold">{path.title}</h2>
                                        <p className="text-muted-foreground mt-1 text-sm">
                                            {path.progress ?? 'Not started'}
                                            {path.status ? `. ${path.status}` : ''}
                                            {path.due_date
                                                ? `. Due ${formatDueDate(path.due_date)}`
                                                : ''}
                                        </p>
                                    </div>
                                    <p className="text-2xl font-semibold tracking-tight">
                                        {path.percent ?? 0}%
                                    </p>
                                </div>
                                <div
                                    className="bg-muted mt-4 h-2 overflow-hidden rounded-full"
                                    role="progressbar"
                                    aria-valuemin={0}
                                    aria-valuemax={100}
                                    aria-valuenow={path.percent ?? 0}
                                >
                                    <div
                                        className="bg-primary h-full rounded-full"
                                        style={{ width: `${path.percent ?? 0}%` }}
                                    />
                                </div>
                                <Button asChild className="mt-4 min-h-11 w-full sm:w-fit">
                                    <Link
                                        href={pathShow({
                                            company: company.subdomain,
                                            learning_path: path.id,
                                        })}
                                    >
                                        {path.status === 'Done'
                                            ? 'Review this path'
                                            : path.status === 'Ready to sign'
                                              ? 'Read and sign'
                                              : 'Continue this path'}
                                    </Link>
                                </Button>
                            </article>
                        ))}
                    </section>
                )}

                {canManage && (
                    <section className="max-w-lg rounded-xl border p-5">
                        <Heading
                            variant="small"
                            title="Add a learning path"
                            description="Name the path, then add lessons and assign it to a person."
                        />
                        <Form
                            {...store.form(company.subdomain)}
                            resetOnSuccess
                            className="mt-4 grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="path-title">Title</Label>
                                        <Input id="path-title" name="title" required />
                                        <InputError message={errors.title} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="path-deadline">
                                            Days to finish (optional)
                                        </Label>
                                        <Input
                                            id="path-deadline"
                                            name="deadline_days"
                                            type="number"
                                            min={1}
                                            max={365}
                                        />
                                        <InputError message={errors.deadline_days} />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        {processing && <Spinner />}
                                        Add learning path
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

function formatDueDate(value: string): string {
    const date = new Date(`${value}T00:00:00`);

    return date.toLocaleDateString('en-CA', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

PathsIndex.layout = (props: PathsIndexProps) => ({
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
            title: 'Learning paths',
            href: pathsIndex(props.company.subdomain),
        },
    ],
});
