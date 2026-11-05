import * as React from "react"
import { cva, type VariantProps } from "class-variance-authority"
import { Slot } from "radix-ui"

import { cn } from "@/lib/utils"

const badgeVariants = cva("badge", {
  variants: {
    variant: {
      default: "",
      primary: "badge-primary",
      tint: "badge-tint",
      neutral: "badge-neutral",
      destructive: "badge-red",
      red: "badge-red",
      orange: "badge-orange",
      amber: "badge-amber",
      yellow: "badge-yellow",
      lime: "badge-lime",
      green: "badge-green",
      emerald: "badge-emerald",
      teal: "badge-teal",
      cyan: "badge-cyan",
    },
  },
  defaultVariants: {
    variant: "default",
  },
})

function Badge({
  className,
  variant = "default",
  asChild = false,
  ...props
}: React.ComponentProps<"span"> &
  VariantProps<typeof badgeVariants> & { asChild?: boolean }) {
  const Comp = asChild ? Slot.Root : "span"

  return (
    <Comp
      data-slot="badge"
      data-variant={variant}
      className={cn(badgeVariants({ variant }), className)}
      {...props}
    />
  )
}

export { Badge, badgeVariants }
