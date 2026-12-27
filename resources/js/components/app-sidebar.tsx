import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Building2,
    ClipboardList,
    CreditCard,
    ChartColumn,
    LayoutGrid,
    Mail,
    MessageSquare,
    Palette,
    Route,
    Map,
    Star,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import {
    index as companiesIndex,
    show as companyShow,
} from '@/routes/companies';
import { edit as brandingEdit } from '@/routes/companies/branding';
import { index as emailLogIndex } from '@/routes/companies/email-log';
import { index as lessonsIndex } from '@/routes/companies/lessons';
import { index as messagesIndex } from '@/routes/companies/messages';
import { index as pathsIndex } from '@/routes/companies/paths';
import { index as peopleIndex } from '@/routes/companies/people';
import { index as recordsIndex } from '@/routes/companies/records';
import { show as subscriptionShow } from '@/routes/companies/subscription';
import { index as feedbackIndex } from '@/routes/feedback';
import { show as overviewShow } from '@/routes/overview';
import type { NavItem } from '@/types';

type SharedAuth = {
    isPlatformOwner: boolean;
    companies: { name: string; subdomain: string }[];
};

type CurrentCompany = {
    name: string;
    subdomain: string;
    canManageTraining: boolean;
};

export function AppSidebar() {
    const { auth, currentCompany } = usePage<{
        auth: SharedAuth;
        currentCompany: CurrentCompany | null;
    }>().props;
    const homeHref = auth.isPlatformOwner
        ? dashboard()
        : auth.companies.length === 1
          ? companyShow(auth.companies[0].subdomain)
          : companiesIndex();

    const mainNavItems: NavItem[] = auth.isPlatformOwner
        ? [
              {
                  title: 'Training overview',
                  href: overviewShow(),
                  icon: ChartColumn,
              },
              {
                  title: 'Automated emails',
                  href: '/automated-emails',
                  icon: Mail,
              },
              {
                  title: 'Visits',
                  href: dashboard(),
                  icon: LayoutGrid,
              },
              {
                  title: 'Companies',
                  href: companiesIndex(),
                  icon: Building2,
              },
              {
                  title: 'Ontario Starter Path',
                  href: '/starter-path',
                  icon: Map,
              },
              {
                  title: 'Lesson ratings',
                  href: feedbackIndex(),
                  icon: Star,
              },
          ]
        : auth.companies.length === 1
          ? currentCompany
              ? []
              : [
                    {
                        title: auth.companies[0].name,
                        href: companyShow(auth.companies[0].subdomain),
                        icon: Building2,
                    },
                ]
          : [
                {
                    title: 'Companies',
                    href: companiesIndex(),
                    icon: Building2,
                },
            ];

    const companyNavItems = currentCompany
        ? companyMenuItems(currentCompany)
        : [];
    const adminNavItems = currentCompany?.canManageTraining
        ? adminMenuItems(currentCompany)
        : [];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={homeHref} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {mainNavItems.length > 0 && <NavMain items={mainNavItems} />}
                {currentCompany && companyNavItems.length > 0 && (
                    <NavMain
                        items={companyNavItems}
                        label={currentCompany.name}
                    />
                )}
                {adminNavItems.length > 0 && (
                    <NavMain items={adminNavItems} label="Admin/settings" />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}

function companyMenuItems(company: CurrentCompany): NavItem[] {
    if (!company.canManageTraining) {
        return [
            {
                title: 'Your training',
                href: companyShow(company.subdomain),
                icon: LayoutGrid,
            },
            {
                title: 'Learning paths',
                href: pathsIndex(company.subdomain),
                icon: Route,
                match: 'prefix',
            },
        ];
    }

    return [
        {
            title: 'Dashboard',
            href: companyShow(company.subdomain),
            icon: LayoutGrid,
        },
        {
            title: 'Learners',
            href: peopleIndex(company.subdomain),
            icon: Users,
            match: 'prefix',
            children: [
                {
                    title: 'Training records',
                    href: recordsIndex(company.subdomain),
                    icon: ClipboardList,
                    match: 'prefix',
                },
            ],
        },
        {
            title: 'Learning paths',
            href: pathsIndex(company.subdomain),
            icon: Route,
            match: 'prefix',
        },
        {
            title: 'Lessons',
            href: lessonsIndex(company.subdomain),
            icon: BookOpen,
            match: 'prefix',
        },
    ];
}

function adminMenuItems(company: CurrentCompany): NavItem[] {
    return [
        {
            title: 'Messages',
            href: messagesIndex(company.subdomain),
            icon: MessageSquare,
            match: 'prefix',
        },
        {
            title: 'Email log',
            href: emailLogIndex(company.subdomain),
            icon: Mail,
            match: 'prefix',
        },
        {
            title: 'Company details',
            href: brandingEdit(company.subdomain),
            icon: Palette,
            match: 'prefix',
        },
        {
            title: 'Subscription',
            href: subscriptionShow(company.subdomain),
            icon: CreditCard,
            match: 'prefix',
        },
    ];
}
