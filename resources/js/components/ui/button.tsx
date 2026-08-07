import { Link } from '@inertiajs/react';
import * as React from 'react';

import { cn } from '@/lib/utils';

export type ButtonBooleanProps = {
    // Color variants
    primary?: boolean;
    secondary?: boolean;
    accent?: boolean;
    success?: boolean;
    warning?: boolean;
    info?: boolean;
    error?: boolean;
    neutral?: boolean;
    ghost?: boolean;
    link?: boolean;
    // Modifiers
    outline?: boolean;
    active?: boolean;
    glass?: boolean;
    noAnimation?: boolean;
    // Sizes
    xs?: boolean;
    sm?: boolean;
    md?: boolean;
    lg?: boolean;
    // Layout
    wide?: boolean;
    block?: boolean;
    circle?: boolean;
    square?: boolean;
};

import type { InertiaLinkProps } from '@inertiajs/react';

export type ButtonProps = ButtonBooleanProps &
    (
        | (InertiaLinkProps & { className?: string })
        | (React.ComponentProps<'button'> & { href?: never })
    );

function buildClasses(props: ButtonBooleanProps & { className?: string }) {
    return cn(
        'btn',
        {
            'btn-primary': props.primary,
            'btn-secondary': props.secondary,
            'btn-accent': props.accent,
            'btn-success': props.success,
            'btn-warning': props.warning,
            'btn-info': props.info,
            'btn-error': props.error,
            'btn-neutral': props.neutral,
            'btn-ghost': props.ghost,
            'btn-link': props.link,
            'btn-outline': props.outline,
            'btn-active': props.active,
            glass: props.glass,
            'no-animation': props.noAnimation,
            'btn-xs': props.xs,
            'btn-sm': props.sm,
            'btn-md': props.md,
            'btn-lg': props.lg,
            'btn-wide': props.wide,
            'btn-block': props.block,
            'btn-circle': props.circle,
            'btn-square': props.square,
        },
        props.className,
    );
}

function Button({
    className,
    primary,
    secondary,
    accent,
    success,
    warning,
    info,
    error,
    neutral,
    ghost,
    link,
    outline,
    active,
    glass,
    noAnimation,
    xs,
    sm,
    md,
    lg,
    wide,
    block,
    circle,
    square,
    ...props
}: ButtonProps) {
    const booleans = { primary, secondary, accent, success, warning, info, error, neutral, ghost, link, outline, active, glass, noAnimation, xs, sm, md, lg, wide, block, circle, square };
    const resolvedClass = buildClasses({ ...booleans, className });

    if ('href' in props) {
        return <Link className={resolvedClass} {...(props as InertiaLinkProps)} />;
    }

    return <button className={resolvedClass} {...(props as React.ComponentProps<'button'>)} />;
}

export { Button };
