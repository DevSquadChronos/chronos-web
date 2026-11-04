export type ProjectTask = {
    id: number;
    title: string;
    description: string | null;
    jiraKey: string | null;
    storyPoints: number | null;
    createdAt: string | null;
};
