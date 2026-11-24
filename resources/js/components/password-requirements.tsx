import { Check, Circle } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';

export type PasswordPolicy = {
    min: number;
    mixedCase: boolean;
    letters: boolean;
    numbers: boolean;
    symbols: boolean;
};

type Requirement = {
    labelKey: string;
    labelValues?: { min: number };
    met: boolean;
};

function buildRequirements(
    policy: PasswordPolicy,
    password: string,
): Requirement[] {
    const requirements: Requirement[] = [
        {
            labelKey: 'auth.requirements.minLength',
            labelValues: { min: policy.min },
            met: password.length >= policy.min,
        },
    ];

    if (policy.letters) {
        requirements.push({
            labelKey: 'auth.requirements.letter',
            met: /[a-zA-Z]/.test(password),
        });
    }

    if (policy.mixedCase) {
        requirements.push({
            labelKey: 'auth.requirements.mixedCase',
            met: /[a-z]/.test(password) && /[A-Z]/.test(password),
        });
    }

    if (policy.numbers) {
        requirements.push({
            labelKey: 'auth.requirements.number',
            met: /[0-9]/.test(password),
        });
    }

    if (policy.symbols) {
        requirements.push({
            labelKey: 'auth.requirements.symbol',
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
    const { t } = useTranslation();
    const requirements = buildRequirements(policy, password);

    return (
        <ul className="grid grid-cols-1 gap-1.5 text-xs tracking-[0.3px] sm:grid-cols-2">
            {requirements.map((requirement) => (
                <li
                    key={requirement.labelKey}
                    className={cn(
                        'flex items-center gap-1.5 transition-colors',
                        requirement.met
                            ? 'text-green-600 dark:text-green-400'
                            : 'text-slate-400 dark:text-slate-500',
                    )}
                >
                    {requirement.met ? (
                        <Check className="size-3.5 shrink-0" />
                    ) : (
                        <Circle className="size-3.5 shrink-0" />
                    )}
                    {t(requirement.labelKey, requirement.labelValues ?? {})}
                </li>
            ))}
        </ul>
    );
}
