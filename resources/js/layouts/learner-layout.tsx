import { Link, router, usePage } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { CompanyBranding } from '@/components/company-branding';
import { show as companyShow } from '@/routes/companies';
import { index as pathsIndex } from '@/routes/companies/paths';
import { logout } from '@/routes';

type LearnerPage = {
    auth: { user: { name: string } | null };
    currentCompany: { name: string; subdomain: string } | null;
};

export default function LearnerLayout({ children }: { children: ReactNode }) {
    const page = usePage<LearnerPage>();
    const { auth, currentCompany } = page.props;
    const [open, setOpen] = useState(false);
    const lessonScreen = page.component === 'companies/lessons/show';

    return (
        <div className="learner-app flex h-dvh flex-col overflow-hidden">
            <CompanyBranding />
            {!lessonScreen && (
                <header className="learner-top">
                    <button type="button" onClick={() => setOpen(true)}>
                        <Menu className="size-6" />
                        Menu
                    </button>
                    <span>{currentCompany?.name ?? 'Your training'}</span>
                </header>
            )}
            <div className="flex min-h-0 flex-1 flex-col">{children}</div>
            {open && currentCompany && (
                <div className="learner-menu" onClick={() => setOpen(false)}>
                    <div
                        role="dialog"
                        aria-label="Menu"
                        onClick={(event) => event.stopPropagation()}
                    >
                        <p className="px-3 pb-4 text-lg font-semibold">
                            {currentCompany.name}
                        </p>
                        <Link href={companyShow(currentCompany.subdomain)} onClick={() => setOpen(false)}>
                            Your training
                        </Link>
                        <Link href={pathsIndex(currentCompany.subdomain)} onClick={() => setOpen(false)}>
                            Learning paths
                        </Link>
                        <button type="button" onClick={() => setOpen(false)}>
                            <X className="mr-3 size-5" />
                            Close menu
                        </button>
                        <div className="mt-auto border-t border-[#e3e3ea] px-3 pt-4 text-base text-[#5f5f6c]">
                            <b className="block text-[#0f0e1c]">{auth.user?.name}</b>
                            Signed in
                            <Link
                                href={logout()}
                                method="post"
                                as="button"
                                className="mt-2 px-0"
                                onClick={() => router.flushAll()}
                            >
                                Log out
                            </Link>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
