import AuthLayoutTemplate from '@/layouts/auth/auth-split-layout';

export default function AuthLayout({
    titleKey = '',
    descriptionKey = '',
    children,
}: {
    readonly titleKey?: string;
    readonly descriptionKey?: string;
    readonly children: React.ReactNode;
}) {
    return (
        <AuthLayoutTemplate titleKey={titleKey} descriptionKey={descriptionKey}>
            {children}
        </AuthLayoutTemplate>
    );
}
