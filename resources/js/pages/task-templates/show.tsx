import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Card, CardContent } from '@/components/ui/card';
import type { TaskTemplate } from '@/types/task-templates';

type TaskTemplateTask = {
    id: number;
    title: string;
    description: string | null;
    createdAt: string | null;
};

type Props = {
    readonly taskTemplate: TaskTemplate;
    readonly tasks: TaskTemplateTask[];
};

export default function TaskTemplateShow({ taskTemplate, tasks }: Props) {
    return (
        <>
            <Head title={taskTemplate.name} />

            <Heading
                title={taskTemplate.name}
                description={taskTemplate.description ?? undefined}
            />

            <Card>
                <CardContent>
                    <ul>
                        {tasks.map((task) => (
                            <li key={task.id}>{task.title}</li>
                        ))}
                    </ul>
                </CardContent>
            </Card>
        </>
    );
}
