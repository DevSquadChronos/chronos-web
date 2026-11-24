import { DEFAULT_LOCALE_TAG, formatDate, formatNumber } from '@/lib/format';

const BYTE_UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

export function formatBytes(
    bytes: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    let value = bytes;
    let unitIndex = 0;

    while (value >= 1000 && unitIndex < BYTE_UNITS.length - 1) {
        value /= 1000;
        unitIndex++;
    }

    const digits = unitIndex === 0 || value >= 10 ? 0 : 1;

    return `${formatNumber(value, locale, {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    })} ${BYTE_UNITS[unitIndex]}`;
}

export function formatUsbId(vendorId: number, productId: number): string {
    const toHex = (id: number) => id.toString(16).padStart(4, '0');

    return `${toHex(vendorId)}:${toHex(productId)}`;
}

export function formatOccurredAt(
    occurredAt: string,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return formatDate(
        occurredAt,
        { dateStyle: 'medium', timeStyle: 'short' },
        locale,
    );
}

export function joinVolumePath(parentPath: string, name: string): string {
    return parentPath.endsWith('/')
        ? `${parentPath}${name}`
        : `${parentPath}/${name}`;
}
