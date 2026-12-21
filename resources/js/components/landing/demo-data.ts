/**
 * Sample tasks and meetings the landing page sections share, so the ledger, the calendar, the
 * Jira list and the time entry receipt all tell the same story. Names are sample data, never translated.
 */
export type DemoTask = {
    readonly key: string;
    readonly name: string;
};

export const CHECKOUT_TASK: DemoTask = {
    key: 'Chronos-142',
    name: 'Checkout retries',
};

export const REFUND_TASK: DemoTask = {
    key: 'Chronos-145',
    name: 'Refund webhook',
};

export const CARD_RETRY_TASK: DemoTask = {
    key: 'Chronos-151',
    name: 'Retry failed card payments',
};

export const STANDUP_MEETING = 'Daily standup';
export const SPRINT_SYNC_MEETING = 'Sprint sync';
export const MEETING_APP = 'Zoom';

/** "Chronos-142 Checkout retries": the key, then the name. */
export function taskLabel(task: DemoTask): string {
    return `${task.key} ${task.name}`;
}
