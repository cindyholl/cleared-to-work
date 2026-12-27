import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { index as companiesIndex, show as companyShow } from '@/routes/companies';
import {
    download as downloadCertificate,
    show as certificateShow,
} from '@/routes/companies/path-certificates';
import { index as recordsIndex } from '@/routes/companies/records';

type LessonSnapshot = {
    title: string;
    recorded_by: string | null;
    completed_at: string | null;
};

type PathCertificateShowProps = {
    company: {
        name: string;
        subdomain: string;
    };
    certificate: {
        id: number;
        path: string;
        signed_name: string;
        signed_at: string;
        terms_html: string;
        lessons: LessonSnapshot[];
    };
    canManage: boolean;
};

export default function PathCertificateShow({
    company,
    certificate,
    canManage,
}: PathCertificateShowProps) {
    return (
        <>
            <Head title={`Certificate for ${certificate.path}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Certificate of completion"
                        description={`${certificate.path} at ${company.name}.`}
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" className="min-h-11">
                            <a
                                href={downloadCertificate.url({
                                    company: company.subdomain,
                                    path_certificate: certificate.id,
                                })}
                            >
                                Download certificate
                            </a>
                        </Button>
                        {canManage && (
                            <Button asChild variant="outline" className="min-h-11">
                                <Link href={recordsIndex(company.subdomain)}>
                                    Training records
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <article className="grid gap-5 rounded-xl border p-5">
                    <div>
                        <p className="text-muted-foreground text-sm">
                            Learning path
                        </p>
                        <p className="mt-1 text-lg font-medium">
                            {certificate.path}
                        </p>
                    </div>
                    <div>
                        <h2 className="text-base font-medium">Lessons</h2>
                        <ul className="mt-3 grid gap-2 text-sm">
                            {certificate.lessons.map((lesson) => (
                                <li key={lesson.title}>
                                    <p className="font-medium">{lesson.title}</p>
                                    <p className="text-muted-foreground">
                                        {lesson.recorded_by ?? 'Completed'}
                                        {lesson.completed_at
                                            ? `. ${lesson.completed_at}`
                                            : ''}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div>
                        <h2 className="text-base font-medium">
                            Terms and conditions
                        </h2>
                        <div
                            className="terms-content mt-3 text-sm"
                            dangerouslySetInnerHTML={{
                                __html: certificate.terms_html,
                            }}
                        />
                    </div>
                    <div className="border-t pt-4 text-sm">
                        <p>
                            <span className="text-muted-foreground">
                                Signed by:{' '}
                            </span>
                            {certificate.signed_name}
                        </p>
                        <p className="mt-1">
                            <span className="text-muted-foreground">
                                Date and time:{' '}
                            </span>
                            {certificate.signed_at}
                        </p>
                    </div>
                </article>
            </div>
        </>
    );
}

PathCertificateShow.layout = (props: PathCertificateShowProps) => ({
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
            title: 'Certificate of completion',
            href: certificateShow({
                company: props.company.subdomain,
                path_certificate: props.certificate.id,
            }),
        },
    ],
});
