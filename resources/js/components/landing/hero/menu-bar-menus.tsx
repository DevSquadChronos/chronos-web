import { Menubar as MenubarPrimitive } from 'radix-ui';
import type { ReactNode } from 'react';
import { Fragment } from 'react';
import { useTranslation } from 'react-i18next';
import {
    taskLabel,
    useTrayTimer,
} from '@/components/landing/tray/tray-timer-context';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

type MenuEntry =
    | {
          readonly id: string;
          readonly labelKey: string;
          readonly shortcut?: string;
          readonly disabled?: boolean;
      }
    | { readonly id: string; readonly separator: true };

type AppMenu = {
    readonly id: string;
    readonly labelKey: string;
    /** Set where the same English word means something else elsewhere in the app. */
    readonly labelContext?: 'menuBar';
    readonly entries: readonly MenuEntry[];
};

/** The menus Electron gives the desktop app on macOS; chronos-app keeps the default application menu. */
const APP_MENUS: readonly AppMenu[] = [
    {
        id: 'file',
        labelKey: 'File',
        entries: [{ id: 'close', labelKey: 'Close Window', shortcut: '⌘W' }],
    },
    {
        id: 'edit',
        labelKey: 'Edit',
        labelContext: 'menuBar',
        entries: [
            { id: 'undo', labelKey: 'Undo', shortcut: '⌘Z' },
            { id: 'redo', labelKey: 'Redo', shortcut: '⇧⌘Z' },
            { id: 'edit-sep', separator: true },
            { id: 'cut', labelKey: 'Cut', shortcut: '⌘X' },
            { id: 'copy', labelKey: 'Copy', shortcut: '⌘C' },
            { id: 'paste', labelKey: 'Paste', shortcut: '⌘V' },
            {
                id: 'paste-style',
                labelKey: 'Paste and Match Style',
                shortcut: '⌥⇧⌘V',
            },
            { id: 'delete', labelKey: 'Delete' },
            { id: 'select-all', labelKey: 'Select All', shortcut: '⌘A' },
        ],
    },
    {
        id: 'view',
        labelKey: 'View',
        entries: [
            { id: 'reload', labelKey: 'Reload', shortcut: '⌘R' },
            { id: 'force-reload', labelKey: 'Force Reload', shortcut: '⇧⌘R' },
            {
                id: 'devtools',
                labelKey: 'Toggle Developer Tools',
                shortcut: '⌥⌘I',
            },
            { id: 'view-sep', separator: true },
            { id: 'actual-size', labelKey: 'Actual Size', shortcut: '⌘0' },
            { id: 'zoom-in', labelKey: 'Zoom In', shortcut: '⌘+' },
            { id: 'zoom-out', labelKey: 'Zoom Out', shortcut: '⌘-' },
            { id: 'view-sep-2', separator: true },
            {
                id: 'full-screen',
                labelKey: 'Toggle Full Screen',
                shortcut: '⌃⌘F',
            },
        ],
    },
    {
        id: 'window',
        labelKey: 'Window',
        labelContext: 'menuBar',
        entries: [
            { id: 'minimize', labelKey: 'Minimize', shortcut: '⌘M' },
            { id: 'zoom', labelKey: 'Zoom' },
            { id: 'window-sep', separator: true },
            { id: 'front', labelKey: 'Bring All to Front' },
        ],
    },
];

const APP_NAME_MENU: readonly MenuEntry[] = [
    { id: 'about', labelKey: 'About Chronos' },
    { id: 'about-sep', separator: true },
    { id: 'services', labelKey: 'Services' },
    { id: 'services-sep', separator: true },
    { id: 'hide', labelKey: 'Hide Chronos', shortcut: '⌘H' },
    { id: 'hide-others', labelKey: 'Hide Others', shortcut: '⌥⌘H' },
    { id: 'show-all', labelKey: 'Show All', disabled: true },
    { id: 'quit-sep', separator: true },
    { id: 'quit-app', labelKey: 'Quit Chronos', shortcut: '⌘Q' },
];

/** Same limit as the desktop tray menu, so long titles end in "…" the way they do there. */
const MAX_TASK_TITLE_LENGTH = 36;

const MENU_CONTENT_CLASSES =
    'min-w-[230px] rounded-[7px] border border-black/10 bg-white/90 p-[5px] text-[13px] text-[#1d1d1f] shadow-[0_12px_32px_rgba(0,0,0,.24)] backdrop-blur-xl dark:border-white/12 dark:bg-[#2b2b30]/90 dark:text-[#f5f5f7]';

const MENU_ITEM_CLASSES =
    'gap-6 rounded-[4px] px-2.5 py-[3px] text-[13px] focus:bg-[#0a64d8] focus:text-white data-[disabled]:opacity-40';

const MENU_LABEL_CLASSES =
    'px-2.5 py-[3px] text-[12px] font-semibold text-black/45 dark:text-white/45';

const MENU_SEPARATOR_CLASSES = 'mx-2.5 my-[5px] bg-black/10 dark:bg-white/12';

const TRIGGER_CLASSES =
    'lp-live-ctl rounded-[5px] border-0 bg-transparent px-2 py-0.5 text-inherit data-[state=open]:bg-(--lp-tray-soft-2) data-[state=open]:text-(--lp-hero-ink)';

function truncate(title: string): string {
    return title.length > MAX_TASK_TITLE_LENGTH
        ? `${title.slice(0, MAX_TASK_TITLE_LENGTH - 1)}…`
        : title;
}

function MenuEntries({ entries }: { readonly entries: readonly MenuEntry[] }) {
    const { t } = useTranslation();

    return entries.map((entry) =>
        'separator' in entry ? (
            <MenubarPrimitive.Separator
                key={entry.id}
                className={cn('h-px', MENU_SEPARATOR_CLASSES)}
            />
        ) : (
            <MenubarPrimitive.Item
                key={entry.id}
                disabled={entry.disabled}
                className={cn(
                    'flex cursor-default items-center justify-between outline-none select-none',
                    MENU_ITEM_CLASSES,
                )}
            >
                {t(entry.labelKey)}
                {entry.shortcut && (
                    <span className="ml-auto tracking-normal opacity-60">
                        {entry.shortcut}
                    </span>
                )}
            </MenubarPrimitive.Item>
        ),
    );
}

function AppMenu({
    trigger,
    triggerClassName,
    entries,
}: {
    readonly trigger: ReactNode;
    readonly triggerClassName?: string;
    readonly entries: readonly MenuEntry[];
}) {
    return (
        <MenubarPrimitive.Menu>
            <MenubarPrimitive.Trigger
                className={cn(TRIGGER_CLASSES, triggerClassName)}
            >
                {trigger}
            </MenubarPrimitive.Trigger>
            <MenubarPrimitive.Portal>
                <MenubarPrimitive.Content
                    align="start"
                    sideOffset={4}
                    className={cn('z-50', MENU_CONTENT_CLASSES)}
                >
                    <MenuEntries entries={entries} />
                </MenubarPrimitive.Content>
            </MenubarPrimitive.Portal>
        </MenubarPrimitive.Menu>
    );
}

/**
 * The application menus on the left of the menu bar: Chronos, File, Edit, View and Window.
 * Like on macOS, once one is open, hovering another title opens it and the arrow keys move along.
 */
export function AppMenus() {
    const { t } = useTranslation();

    return (
        <MenubarPrimitive.Root className="flex items-center gap-1">
            <AppMenu
                trigger="Chronos"
                triggerClassName="font-extrabold text-(--lp-hero-ink)"
                entries={APP_NAME_MENU}
            />
            {APP_MENUS.map((menu) => (
                <AppMenu
                    key={menu.id}
                    trigger={t(menu.labelKey, { context: menu.labelContext })}
                    entries={menu.entries}
                />
            ))}
        </MenubarPrimitive.Root>
    );
}

/**
 * The menu the Chronos item opens in the macOS menu bar, as the desktop app builds it: pause or
 * resume, the tasks grouped by project with the running one checked, then Open Chronos, Sign out
 * and Quit. Pause, resume and picking a task drive the demo timer; Open Chronos jumps to the tray.
 */
export function TrayMenu({
    trigger,
    triggerLabel,
    onOpenChronos,
}: {
    readonly trigger: ReactNode;
    readonly triggerLabel: string;
    readonly onOpenChronos: () => void;
}) {
    const { t } = useTranslation();
    const { tasks, current, running, start, toggle } = useTrayTimer();
    const projects = [...new Set(tasks.map((task) => task.project))];

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger className="lp-mono lp-live-ctl inline-flex h-6 items-center gap-2 rounded-md border-0 bg-(--lp-tray-soft-2) px-[9px] text-[12.5px] whitespace-nowrap text-(--lp-hero-ink) data-[state=open]:bg-(--lp-tray-soft-2) data-[state=open]:ring-1 data-[state=open]:ring-(--lp-live)">
                <span className="sr-only">{triggerLabel}</span>
                {trigger}
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                sideOffset={4}
                className={cn(MENU_CONTENT_CLASSES, 'min-w-[260px]')}
            >
                <DropdownMenuItem
                    className={MENU_ITEM_CLASSES}
                    onSelect={toggle}
                >
                    {running ? t('Pause') : t('Resume')}
                </DropdownMenuItem>
                {projects.map((project) => (
                    <Fragment key={project}>
                        <DropdownMenuSeparator
                            className={MENU_SEPARATOR_CLASSES}
                        />
                        <DropdownMenuGroup>
                            <DropdownMenuLabel className={MENU_LABEL_CLASSES}>
                                {truncate(project)}
                            </DropdownMenuLabel>
                            {tasks
                                .filter((task) => task.project === project)
                                .map((task) => (
                                    <DropdownMenuCheckboxItem
                                        key={task.id}
                                        checked={task.id === current.id}
                                        disabled={task.id === current.id}
                                        onSelect={() => start(task)}
                                        className={cn(
                                            MENU_ITEM_CLASSES,
                                            'pl-7 data-[disabled]:opacity-100',
                                        )}
                                    >
                                        {truncate(taskLabel(task))}
                                    </DropdownMenuCheckboxItem>
                                ))}
                        </DropdownMenuGroup>
                    </Fragment>
                ))}
                <DropdownMenuSeparator className={MENU_SEPARATOR_CLASSES} />
                <DropdownMenuItem
                    className={MENU_ITEM_CLASSES}
                    onSelect={onOpenChronos}
                >
                    {t('Open Chronos')}
                </DropdownMenuItem>
                <DropdownMenuSeparator className={MENU_SEPARATOR_CLASSES} />
                <DropdownMenuItem className={MENU_ITEM_CLASSES}>
                    {t('Sign out')}
                </DropdownMenuItem>
                <DropdownMenuItem className={MENU_ITEM_CLASSES}>
                    {t('Quit')}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
