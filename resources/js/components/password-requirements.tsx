import { Check, Circle } from 'lucide-react';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';

export type PasswordPolicy = {
    min: number;
    mixedCase: boolean;
    letters: boolean;
    numbers: boolean;
    symbols: boolean;
};

type Requirement = {
    label: string;
    met: boolean;
};

function buildRequirements(
    policy: PasswordPolicy,
    password: string,
): Requirement[] {
    const requirements: Requirement[] = [
        {
            label: `At least ${policy.min} characters`,
            met: password.length >= policy.min,
        },
    ];

    if (policy.letters) {
        requirements.push({
            label: 'Contains a letter',
            met: /[a-zA-Z]/.test(password),
        });
    }

    if (policy.mixedCase) {
        requirements.push({
            label: 'Contains upper and lowercase letters',
            met: /[a-z]/.test(password) && /[A-Z]/.test(password),
        });
    }

    if (policy.numbers) {
        requirements.push({
            label: 'Contains a number',
            met: /[0-9]/.test(password),
        });
    }

    if (policy.symbols) {
        requirements.push({
            label: 'Contains a symbol',
            met: /[^a-zA-Z0-9]/.test(password),
        });
    }

    return requirements;
}

export function isPasswordPolicySatisfied(
    policy: PasswordPolicy,
    password: string,
): boolean {
    return buildRequirements(policy, password).every(
        (requirement) => requirement.met,
    );
}

type Props = {
    readonly policy: PasswordPolicy;
    readonly password: string;
};

export default function PasswordRequirements({ policy, password }: Props) {
    const requirements = buildRequirements(policy, password);

    return (
        <Card className="bg-muted/20 shadow-none">
            <CardContent>
                <ul className="grid grid-cols-1 gap-1 text-xs sm:grid-cols-2">
                    {requirements.map((requirement) => (
                        <li
                            key={requirement.label}
                            className={cn(
                                'flex items-center gap-1.5 transition-colors',
                                requirement.met
                                    ? 'text-emerald-600 dark:text-emerald-400'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {requirement.met ? (
                                <Check className="size-3.5 shrink-0" />
                            ) : (
                                <Circle className="size-3.5 shrink-0" />
                            )}
                            {requirement.label}
                        </li>
                    ))}
                </ul>
            </CardContent>
        </Card>
    );
}
