import { Check } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type Step = {
    label: string;
    done: boolean;
    action?: string;
};

const steps: Step[] = [
    { label: 'Name your organization', done: true },
    {
        label: 'Add your fisrt project',
        done: false,
        action: 'Projects & tasks',
    },
    { label: 'Add a task to it', done: false, action: 'Add task' },
    { label: 'Invite your team', done: false, action: 'People & roles' },
];

export default function GetStartedCard() {
    const doneCount = steps.filter((step) => step.done).length;

    return (
        <Card className="border-primary/30 bg-primary/4 dark:bg-primary/10">
            <CardHeader>
                <CardTitle>Get started</CardTitle>
                <CardDescription>
                    {doneCount} of {steps.length} done — next up: add your first
                    project.
                </CardDescription>
            </CardHeader>

            <CardContent>
                <div className="space-y-4">
                    {steps.map((step) => (
                        <div
                            key={step.label}
                            className="flex items-center justify-between gap-6"
                        >
                            <div className="flex items-center gap-2">
                                {step.done ? (
                                    <div className="flex size-6 items-center justify-center rounded-full bg-primary">
                                        <Check className="size-4 text-primary-foreground" />
                                    </div>
                                ) : (
                                    <div className="flex size-6 items-center justify-center rounded-full border-2 border-card-foreground/50" />
                                )}
                                <p
                                    className={
                                        step.done
                                            ? 'text-muted-foreground line-through'
                                            : ''
                                    }
                                >
                                    {step.label}
                                </p>
                            </div>

                            {step.action && (
                                <Button variant="outline">{step.action}</Button>
                            )}
                        </div>
                    ))}
                </div>
            </CardContent>
        </Card>
    );
}
