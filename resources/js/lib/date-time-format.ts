const formatters = new Map<string, Intl.DateTimeFormat>();

/**
 * A shared Intl.DateTimeFormat per locale and options. Building a formatter is far
 * slower than formatting with one, and grids format the same pattern for every card.
 */
export function dateTimeFormat(
    locale: string,
    options: Intl.DateTimeFormatOptions,
): Intl.DateTimeFormat {
    const key = `${locale}|${JSON.stringify(options)}`;
    let formatter = formatters.get(key);

    if (formatter === undefined) {
        formatter = new Intl.DateTimeFormat(locale, options);
        formatters.set(key, formatter);
    }

    return formatter;
}
