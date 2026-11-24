import { useTranslation } from 'react-i18next';
import ManualTaskTab from '@/components/projects/manual-task-tab';
import TemplateTaskTab from '@/components/projects/template-task-tab';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
};

export default function AddTaskSheet({
    open,
    onOpenChange,
    organization,
    project,
}: Props) {
    const { t } = useTranslation();

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>{t('projects.addTask')}</SheetTitle>
                </SheetHeader>

                <Tabs defaultValue="manual" className="flex-1 overflow-hidden">
                    <div className="px-6 pt-6">
                        <TabsList className="w-full">
                            <TabsTrigger value="manual">
                                {t('projects.taskSource.manual')}
                            </TabsTrigger>
                            <TabsTrigger value="template">
                                {t('projects.taskSource.template')}
                            </TabsTrigger>
                        </TabsList>
                    </div>

                    <TabsContent
                        value="manual"
                        forceMount
                        className="flex flex-col overflow-hidden data-[state=inactive]:hidden"
                    >
                        <ManualTaskTab
                            onOpenChange={onOpenChange}
                            organization={organization}
                            project={project}
                        />
                    </TabsContent>

                    <TabsContent
                        value="template"
                        forceMount
                        className="flex flex-col overflow-hidden data-[state=inactive]:hidden"
                    >
                        <TemplateTaskTab
                            onOpenChange={onOpenChange}
                            organization={organization}
                            project={project}
                        />
                    </TabsContent>
                </Tabs>
            </SheetContent>
        </Sheet>
    );
}
