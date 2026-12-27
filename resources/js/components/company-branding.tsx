import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';

export type CompanyBranding = {
    name: string;
    logoUrl: string | null;
    colour: string | null;
    foreground: string | null;
};

const defaults = {
    '--primary': '#1e1b4b',
    '--primary-foreground': '#ffffff',
    '--ring': '#6a47a8',
    '--sidebar-primary': '#1e1b4b',
    '--sidebar-primary-foreground': '#ffffff',
    '--sidebar-ring': '#6a47a8',
};

export function CompanyBranding() {
    const { branding } = usePage<{ branding?: CompanyBranding | null }>().props;

    useEffect(() => {
        const root = document.documentElement;

        if (!branding?.colour || !branding.foreground) {
            Object.entries(defaults).forEach(([name, value]) => {
                root.style.setProperty(name, value);
            });

            return;
        }

        root.style.setProperty('--primary', branding.colour);
        root.style.setProperty('--primary-foreground', branding.foreground);
        root.style.setProperty('--ring', branding.colour);
        root.style.setProperty('--sidebar-primary', branding.colour);
        root.style.setProperty('--sidebar-primary-foreground', branding.foreground);
        root.style.setProperty('--sidebar-ring', branding.colour);

        return () => {
            Object.entries(defaults).forEach(([name, value]) => {
                root.style.setProperty(name, value);
            });
        };
    }, [branding]);

    return null;
}
