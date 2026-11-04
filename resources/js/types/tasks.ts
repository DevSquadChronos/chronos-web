export type TaskAssignee = {
    id: number;
    name: string;
    avatar: string | null;
};

export type ProjectTask = {
    id: number;
    title: string;
    description: string | null;
    storyPoints: number | null;
    createdAt: string | null;
    assignees: TaskAssignee[];
};
