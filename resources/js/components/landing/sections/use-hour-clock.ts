import { HOUR_START_MINUTE } from '@/components/landing/sections/hour-ledger-data';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { useFormat } from '@/lib/format';

/** Formats a minute of the "One hour" ledger (0 to 60) as a clock label in the active locale. */
export function useHourClock(): (minute: number) => string {
    const format = useFormat();

    return (minute) =>
        format.date(workdayDate(HOUR_START_MINUTE + minute), CLOCK_FORMAT);
}
