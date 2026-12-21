import InputError from '@/components/input-error';
import { useLanguageChange } from '@/hooks/use-language-change';
import { cn } from '@/lib/utils';
import { update } from '@/routes/language';

export default function LanguageSwitcher() {
    const { locale, availableLocales, isChanging, error, changeLanguage } =
        useLanguageChange(update());

    return (
        <div className="space-y-2">
            <div className="inline-flex gap-1 rounded-lg bg-slate-100 p-1 dark:bg-slate-800">
                {availableLocales.map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={option.value === locale}
                        disabled={isChanging}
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
