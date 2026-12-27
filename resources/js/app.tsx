import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import LearnerLayout from '@/layouts/learner-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'ClearedToWork';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name, page) => {
        const props = page.props as {
            canManage?: boolean;
            canManageTraining?: boolean;
            currentCompany?: { canManageTraining?: boolean } | null;
        };
        const employeeScreen =
            (name === 'companies/show' && props.canManageTraining === false) ||
            (name === 'companies/paths/index' && props.canManage === false) ||
            (name === 'companies/paths/show' && props.canManage === false) ||
            (name === 'companies/lessons/show' && props.canManage === false) ||
            name === 'companies/paths/sign' ||
            (name === 'companies/texts' &&
                props.currentCompany?.canManageTraining === false);

        switch (true) {
            case name === 'welcome':
            case name === 'training/outline':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case employeeScreen:
                return LearnerLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#1e1b4b',
    },
});
