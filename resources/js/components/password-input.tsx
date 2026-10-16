import { Eye, EyeOff } from 'lucide-react';
import type { ComponentProps, Ref } from 'react';
import { useEffect, useImperativeHandle, useRef, useState } from 'react';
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
    variant = 'default',
    ...props
}: Omit<ComponentProps<'input'>, 'type' | 'size'> & {
    readonly ref?: Ref<HTMLInputElement>;
    readonly variant?: 'default' | 'brand';
}) {
    const [showPassword, setShowPassword] = useState(false);
    const inputRef = useRef<HTMLInputElement>(null);
    const isBrand = variant === 'brand';
    const toggleLabel = showPassword ? 'Hide password' : 'Show password';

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
            className={
                isBrand
                    ? 'absolute top-1/2 right-1.5 grid size-8 -translate-y-1/2 place-items-center rounded-full text-auth-text-3 transition-colors hover:bg-auth-surface-2 hover:text-auth-text focus-visible:ring-2 focus-visible:ring-auth-focus focus-visible:outline-none'
                    : 'absolute inset-y-0 right-0 flex items-center rounded-r-md px-3 text-muted-foreground hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none'
            }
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
                variant={variant}
                className={cn(isBrand ? 'pr-12' : 'pr-10', className)}
                ref={inputRef}
                {...props}
            />
            {isBrand ? (
                <Tooltip>
                    <TooltipTrigger asChild>{toggle}</TooltipTrigger>
                    <TooltipContent
                        side="right"
                        sideOffset={10}
                        className="rounded-[2px] bg-electric px-2.5 py-2 font-brand text-[13px] leading-none font-bold text-oxford shadow-[0_0_0_1px_rgba(83,244,255,.4),0_8px_24px_-6px_rgba(83,244,255,.55)] motion-reduce:animate-none [&_svg]:bg-electric [&_svg]:fill-electric"
                    >
                        {toggleLabel}
                    </TooltipContent>
                </Tooltip>
            ) : (
                toggle
            )}
        </div>
    );
}
