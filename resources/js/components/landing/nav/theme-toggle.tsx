import { Moon, Sun } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { ICON_BUTTON_CLASSES } from '@/components/landing/nav/nav-styles';
import { useAppearance } from '@/hooks/use-appearance';

/** Flips the page between the light and dark theme. */
export default function ThemeToggle() {
    const { t } = useTranslation();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';

    return (
        <button
            type="button"
            aria-label={
                isDark ? t('Switch to light theme') : t('Switch to dark theme')
            }
            onClick={() => updateAppearance(isDark ? 'light' : 'dark')}
            className={ICON_BUTTON_CLASSES}
        >
            {isDark ? (
                <Sun aria-hidden className="size-[18px]" />
            ) : (
                <Moon aria-hidden className="size-[18px]" />
            )}
        </button>
    );
}
