import { Eye, EyeOff } from 'lucide-react';
import type { ComponentProps, Ref } from 'react';
import { useEffect, useImperativeHandle, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Input } from '@/components/ui/input';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

export default function PasswordInput({
    className,
    ref,
    ...props
}: Omit<ComponentProps<'input'>, 'type' | 'size'> & {
    readonly ref?: Ref<HTMLInputElement>;
}) {
    const { t } = useTranslation();
    const [showPassword, setShowPassword] = useState(false);
    const inputRef = useRef<HTMLInputElement>(null);
    const toggleLabel = showPassword
        ? t('auth.passwordToggle.hide')
        : t('auth.passwordToggle.show');

    useImperativeHandle(ref, () => inputRef.current as HTMLInputElement);

    useEffect(() => {
        const form = inputRef.current?.form;

        if (!form) {
            return;
        }

        const hidePassword = () => setShowPassword(false);

        form.addEventListener('submit', hidePassword);

        return () => form.removeEventListener('submit', hidePassword);
    }, []);

    const toggle = (
        <button
            type="button"
            onClick={() => setShowPassword((prev) => !prev)}
            className="absolute top-1/2 right-1.5 grid size-8 -translate-y-1/2 place-items-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            aria-label={toggleLabel}
        >
            {showPassword ? (
                <EyeOff className="size-4" />
            ) : (
                <Eye className="size-4" />
            )}
        </button>
    );

    return (
        <div className="relative">
            <Input
                type={showPassword ? 'text' : 'password'}
                className={cn('pr-12', className)}
                ref={inputRef}
                {...props}
            />
            <Tooltip>
                <TooltipTrigger asChild>{toggle}</TooltipTrigger>
                <TooltipContent
                    side="right"
                    sideOffset={10}
                    className="rounded-[2px] bg-electric px-2.5 py-2 text-[13px] leading-none font-bold text-oxford shadow-[0_0_0_1px_rgba(83,244,255,.4),0_8px_24px_-6px_rgba(83,244,255,.55)] motion-reduce:animate-none [&_svg]:bg-electric [&_svg]:fill-electric"
                >
                    {toggleLabel}
                </TooltipContent>
            </Tooltip>
        </div>
    );
}
