import i18next from 'i18next';
import { initReactI18next } from 'react-i18next';
import en from '@/locales/en.json';
import es from '@/locales/es.json';
import pt from '@/locales/pt.json';

void i18next.use(initReactI18next).init({
    resources: {
        en: { translation: en },
        pt: { translation: pt },
        es: { translation: es },
    },
    lng: 'en',
    fallbackLng: 'en',
    // Keys are English sentences, so `.` and `:` in them are not path or namespace separators.
    keySeparator: false,
    nsSeparator: false,
    interpolation: { escapeValue: false },
    returnNull: false,
    returnEmptyString: false,
    react: { useSuspense: false },
});

export default i18next;

/** Switches the active language and keeps `<html lang>` in step after an SPA visit. */
export function applyLocale(locale: string): void {
    if (typeof document !== 'undefined') {
        document.documentElement.lang = locale;
    }

    if (locale !== i18next.language) {
        void i18next.changeLanguage(locale);
    }
}
