export type MonitoringOption = {
    value: number;
    label: string;
};

export type EffectiveMonitoring = {
    screenshotCapture: boolean;
    blurScreenshots: boolean;
    screenshotInterval: number;
    idleReminder: number;
};

export type MonitoringOverrides = {
    screenshotCapture: boolean | null;
    blurScreenshots: boolean | null;
    screenshotInterval: number | null;
    idleReminder: number | null;
};

export type RoleMonitoring = {
    id: number;
    name: string;
    effective: EffectiveMonitoring;
    overrides: MonitoringOverrides;
};
