import InputError from '@/components/input-error';
import SegmentedControl from '@/components/segmented-control';
import { useLanguageChange } from '@/hooks/use-language-change';
import { update } from '@/routes/language';

export default function LanguageSwitcher() {
    const { locale, availableLocales, isChanging, error, changeLanguage } =
        useLanguageChange(update());

    return (
        <div className="space-y-2">
            <SegmentedControl
                className="inline-flex gap-1 rounded-lg bg-slate-100 p-1 dark:bg-slate-800"
                itemClassName="rounded-md px-3.5 py-1.5 text-sm text-slate-500 transition-colors hover:bg-slate-200/60 hover:text-black disabled:opacity-60 dark:text-slate-400 dark:hover:bg-slate-700/60"
                activeClassName="bg-white text-foreground shadow-xs hover:bg-white dark:bg-slate-700 dark:text-slate-100 dark:hover:bg-slate-700"
                value={locale}
                disabled={isChanging}
                onSelect={changeLanguage}
                options={availableLocales.map((option) => ({
                    value: option.value,
                    content: option.label,
                }))}
            />
            <InputError message={error} />
        </div>
    );
}
