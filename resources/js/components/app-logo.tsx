import { usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';
import type { CompanyBranding } from '@/components/company-branding';

export default function AppLogo() {
    const { name, branding } = usePage<{
        name: string;
        branding?: CompanyBranding | null;
    }>().props;
    const label = branding?.name ?? name;

    return (
        <>
            {branding?.logoUrl ? (
                <img
                    src={branding.logoUrl}
                    alt=""
                    className="size-8 rounded-md object-contain"
                />
            ) : (
                <AppLogoIcon className="size-8 rounded-md" />
            )}
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {label}
                </span>
            </div>
        </>
    );
}
