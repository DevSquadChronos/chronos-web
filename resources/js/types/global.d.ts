import type { Auth } from '@/types/auth';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            can: {
                accessAdmin: boolean;
                createOrganization: boolean;
                organization: {
                    manageOrganization: boolean;
                    manageMembers: boolean;
                    manageRoles: boolean;
                    manageProjects: boolean;
                    manageAlerts: boolean;
                    manageTeamTime: boolean;
                    approveTimeOff: boolean;
                    viewTeamScreencasts: boolean;
                    viewAdminDashboard: boolean;
                    viewTeamDashboard: boolean;
                    viewUserDashboard: boolean;
                    viewSecurityEvents: boolean;
                    deleteOrganization: boolean;
                    viewCompanyInsights: boolean;
                    manageWorkHours: boolean;
                    updateMonitoring: boolean;
                    manageFeatures: boolean;
                    viewReports: boolean;
                    requestTimeOff: boolean;
                };
            };
            impersonating: boolean;
            notificationsCount: number;
            securityOpenEvents: number | null;
            sidebarOpen: boolean;
            locale: 'en' | 'pt' | 'es';
            availableLocales: { value: 'en' | 'pt' | 'es'; label: string }[];
            [key: string]: unknown;
        };
    }
}
