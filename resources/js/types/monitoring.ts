export type MonitoringOption = {
    value: number;
    label: string;
};

export type MonitoringLayer = 'organization' | 'role' | 'member';

export type EffectiveMonitoring = {
    screenshotCapture: boolean;
    blurScreenshots: boolean;
    screenshotInterval: number;
    idleReminder: number;
    usbMonitoring: boolean;
    gitRemoteMonitoring: boolean;
};

export type MonitoringOverrides = {
    screenshotCapture: boolean | null;
    blurScreenshots: boolean | null;
    screenshotInterval: number | null;
    idleReminder: number | null;
    usbMonitoring: boolean | null;
    gitRemoteMonitoring: boolean | null;
};

export type MonitoringLayers = {
    screenshotCapture: MonitoringLayer;
    blurScreenshots: MonitoringLayer;
    screenshotInterval: MonitoringLayer;
    idleReminder: MonitoringLayer;
    usbMonitoring: MonitoringLayer;
    gitRemoteMonitoring: MonitoringLayer;
};

export type RoleMonitoring = {
    id: number;
    name: string;
    effective: EffectiveMonitoring;
    overrides: MonitoringOverrides;
    inherited: EffectiveMonitoring;
};

export type MemberMonitoring = {
    effective: EffectiveMonitoring;
    overrides: MonitoringOverrides;
    sources: MonitoringLayers;
    inheritedFrom: MonitoringLayers;
    inherited: EffectiveMonitoring;
};

export type MemberMonitoringRow = MemberMonitoring & {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
    roleName: string | null;
};
