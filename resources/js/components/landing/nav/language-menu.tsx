import { Languages } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { ICON_BUTTON_CLASSES } from '@/components/landing/nav/nav-styles';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLanguageChange } from '@/hooks/use-language-change';
import { cn } from '@/lib/utils';
import { change as changeLanguageRoute } from '@/routes/language';

/** The bar's language button: shows the current language code and opens a menu of the others. */
export function LanguageMenu({ className }: { readonly className?: string }) {
    const { t } = useTranslation();
    const { locale, availableLocales, isChanging, changeLanguage } =
        useLanguageChange(changeLanguageRoute());

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    disabled={isChanging}
                    className={cn(
                        ICON_BUTTON_CLASSES,
                        'inline-flex h-10 w-auto items-center justify-center gap-1.5 px-3 text-sm leading-none font-bold whitespace-nowrap uppercase',
                        className,
                    )}
                >
                    <Languages aria-hidden className="size-[18px]" />
                    <span className="sr-only">
                        {t('Change language, current: {{language}}', {
                            language: locale.toUpperCase(),
                        })}
                    </span>
                    <span aria-hidden>{locale}</span>
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                sideOffset={8}
                className="min-w-40"
            >
                <DropdownMenuLabel className="text-xs text-muted-foreground">
                    {t('Language')}
                </DropdownMenuLabel>
                <DropdownMenuRadioGroup
                    value={locale}
                    onValueChange={changeLanguage}
                >
                    {availableLocales.map((option) => (
                        <DropdownMenuRadioItem
                            key={option.value}
                            value={option.value}
                        >
                            {option.label}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** The side sheet's language picker: one button per language. */
export function LanguageButtons() {
    const { t } = useTranslation();
    const { locale, availableLocales, isChanging, changeLanguage } =
        useLanguageChange(changeLanguageRoute());

    return (
        <fieldset className="flex flex-col gap-2">
            <legend className="mb-2 text-xs font-bold tracking-[.14em] text-muted-foreground uppercase">
                {t('Language')}
            </legend>
            <div className="flex gap-1 rounded-xl bg-muted p-1">
                {availableLocales.map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={option.value === locale}
                        disabled={isChanging}
                        onClick={() => changeLanguage(option.value)}
                        className={cn(
                            'flex-1 cursor-pointer rounded-lg px-2 py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-60',
                            option.value === locale &&
                                'bg-background font-semibold text-foreground shadow-sm',
                        )}
                    >
                        {option.label}
                    </button>
                ))}
            </div>
        </fieldset>
    );
}
