import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { index as companiesIndex, show as companyShow } from '@/routes/companies';
import { index as pathsIndex, show as pathShow } from '@/routes/companies/paths';
import { store as signPath } from '@/routes/companies/paths/sign';

type LessonSnapshot = {
    title: string;
    recorded_by: string | null;
    completed_at: string | null;
};

type PathSignProps = {
    company: {
        name: string;
        subdomain: string;
    };
    path: {
        id: number;
        title: string;
    };
    terms_html: string;
    lessons: LessonSnapshot[];
    account_name: string;
};

export default function PathSign({
    company,
    path,
    terms_html,
    lessons,
    account_name,
}: PathSignProps) {
    const pathArgs = {
        company: company.subdomain,
        learning_path: path.id,
    };

    return (
        <>
            <Head title={`Sign ${path.title}`} />
            <div className="learner-body">
                <Link href={pathShow(pathArgs)} className="mb-4 inline-flex min-h-12 items-center font-semibold">
                    Back to {path.title}
                </Link>
                <h1 className="learner-title">Read and sign</h1>
                <p className="learner-lead">
                    {path.title} at {company.name}. This signed form is your certificate of completion.
                </p>
                <h2 className="mt-8 text-2xl font-medium">Lessons in this path</h2>
                <ul className="learner-rows">
                    {lessons.map((lesson, index) => (
                        <li key={lesson.title} className="done">
                            <div className="flex min-h-[76px] items-center gap-3 py-3">
                                <span className="learner-no">{index + 1}</span>
                                <span>
                                    <b className="block font-medium">{lesson.title}</b>
                                    <small className="text-[#5f5f6c]">
                                        {lesson.recorded_by ?? 'Completed'}
                                        {lesson.completed_at ? `. ${lesson.completed_at}` : ''}
                                    </small>
                                </span>
                            </div>
                        </li>
                    ))}
                </ul>
                <h2 className="mt-8 text-2xl font-medium">Terms and conditions</h2>
                <div
                    className="terms-content mt-3 text-lg"
                    dangerouslySetInnerHTML={{ __html: terms_html }}
                />
                <Form {...signPath.form(pathArgs)} className="mt-8 grid gap-4">
                    {({ processing, errors }) => (
                        <>
                            <label className="grid gap-2 font-semibold" htmlFor="signed-name">
                                Type your full name to sign
                                <Input
                                    id="signed-name"
                                    name="signed_name"
                                    autoComplete="name"
                                    required
                                    className="min-h-14 text-lg"
                                />
                            </label>
                            <p className="text-[#5f5f6c]">
                                Use the name on this account: {account_name}. The date and time are recorded when you sign.
                            </p>
                            <InputError message={errors.signed_name} />
                            <button type="submit" className="learner-btn" disabled={processing}>
                                {processing && <Spinner />}
                                Sign and finish
                            </button>
                            <Link href={pathShow(pathArgs)} className="learner-btn learner-btn-outline">
                                Back to path
                            </Link>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

PathSign.layout = (props: PathSignProps) => ({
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
        {
            title: props.path.title,
            href: pathShow({
                company: props.company.subdomain,
                learning_path: props.path.id,
            }),
        },
        {
            title: 'Read and sign',
            href: pathShow({
                company: props.company.subdomain,
                learning_path: props.path.id,
            }),
        },
    ],
});
