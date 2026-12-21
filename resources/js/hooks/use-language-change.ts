import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import type { RouteDefinition } from '@/wayfinder';

/**
 * Switches the interface language through the given route. A rejected language is toasted and kept in
 * `error`; a failed request shows a toast and the page stays as it is, instead of opening the error page.
 */
export function useLanguageChange(route: RouteDefinition<'put' | 'patch'>) {
    const { t } = useTranslation();
    const { locale, availableLocales } = usePage().props;
    const [isChanging, setIsChanging] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const changeLanguage = (language: string) => {
        if (language === locale || isChanging) {
            return;
        }

        const fail = () => {
            toast.error(t("Couldn't change the language. Try again."));

            return false;
        };

        router.visit(route, {
            data: { language },
            preserveScroll: true,
            onStart: () => {
                setIsChanging(true);
                setError(undefined);
            },
            onError: (errors) => {
                setError(errors.language);
                toast.error(errors.language);
            },
            onHttpException: fail,
            onNetworkError: fail,
            onFinish: () => setIsChanging(false),
        });
    };

    return {
        locale,
        availableLocales,
        isChanging,
        error,
        changeLanguage,
    } as const;
}
