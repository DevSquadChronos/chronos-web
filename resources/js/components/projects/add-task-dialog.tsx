import ManualTaskTab from '@/components/projects/manual-task-tab';
import TemplateTaskTab from '@/components/projects/template-task-tab';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { ProjectMember } from '@/types/projects';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly members: ProjectMember[];
};

export default function AddTaskDialog({
    open,
    onOpenChange,
    organization,
    project,
    members,
}: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add task</DialogTitle>
                </DialogHeader>

                <Tabs defaultValue="manual">
                    <TabsList className="w-full">
                        <TabsTrigger value="manual">Manual</TabsTrigger>
                        <TabsTrigger value="template">
                            From template
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent
                        value="manual"
                        forceMount
                        className="data-[state=inactive]:hidden"
                    >
                        <ManualTaskTab
                            onOpenChange={onOpenChange}
                            organization={organization}
                            project={project}
                            members={members}
                        />
                    </TabsContent>

                    <TabsContent
                        value="template"
                        forceMount
                        className="data-[state=inactive]:hidden"
                    >
                        <TemplateTaskTab
                            onOpenChange={onOpenChange}
                            organization={organization}
                            project={project}
                        />
                    </TabsContent>
                </Tabs>
            </DialogContent>
        </Dialog>
    );
}
