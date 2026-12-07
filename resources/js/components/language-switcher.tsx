import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { cn } from '@/lib/utils';
import { update } from '@/routes/language';

export default function LanguageSwitcher() {
    const { locale, availableLocales } = usePage().props;
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);

    function changeLanguage(language: string) {
        if (language === locale || processing) {
            return;
        }

        router.patch(
            update.url(),
            { language },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setError(undefined);
                },
                onError: (errors) => {
                    setError(errors.language);
                    toast.error(errors.language);
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <div className="space-y-2">
            <div className="inline-flex gap-1 rounded-lg bg-slate-100 p-1 dark:bg-slate-800">
                {availableLocales.map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={option.value === locale}
                        disabled={processing}
                        onClick={() => changeLanguage(option.value)}
                        className={cn(
                            'rounded-md px-3.5 py-1.5 text-sm text-slate-500 transition-colors hover:bg-slate-200/60 hover:text-black disabled:opacity-60 dark:text-slate-400 dark:hover:bg-slate-700/60',
                            option.value === locale &&
                                'bg-white text-foreground shadow-xs hover:bg-white dark:bg-slate-700 dark:text-slate-100 dark:hover:bg-slate-700',
                        )}
                    >
                        {option.label}
                    </button>
                ))}
            </div>
            <InputError message={error} />
        </div>
    );
}
