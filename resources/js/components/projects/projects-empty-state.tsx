import { FolderKanban } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

type Props = {
    readonly onCreate: () => void;
};

export default function ProjectsEmptyState({ onCreate }: Props) {
    const { t } = useTranslation();

    return (
        <Card>
            <CardContent>
                <div className="flex flex-col items-center gap-1 py-11 text-center">
                    <div className="mb-1.5 flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                        <FolderKanban className="size-5" />
                    </div>
                    <p className="font-semibold">{t('No projects yet')}</p>
                    <p className="max-w-sm text-sm text-muted-foreground">
                        {t(
                            'Create your first project to give the team something to track time against.',
                        )}
                    </p>
                    <Button
                        variant="outline"
                        size="sm"
                        className="mt-3"
                        onClick={onCreate}
                    >
                        {t('New project')}
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}
