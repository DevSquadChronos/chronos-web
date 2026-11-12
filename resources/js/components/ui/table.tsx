import * as React from "react"

import { cn } from "@/lib/utils"

const TABLE_BAND_CLASSES =
  "bg-[radial-gradient(60%_260%_at_0_0,var(--band-glow),transparent_60%),linear-gradient(180deg,#140b2e,var(--band-end))] [--band-end:var(--color-oxford)] [--band-glow:rgb(122_52_173/0.55)] dark:[--band-end:#0b1122] dark:[--band-glow:rgb(122_52_173/0.45)]"

function Table({
  className,
  footer,
  ...props
}: React.ComponentProps<"table"> & { footer?: React.ReactNode }) {
  return (
    <div
      data-slot="table-card"
      className="relative w-full overflow-hidden rounded-2xl border border-border bg-card"
    >
      <div
        data-slot="table-container"
        className="w-full overflow-x-auto overflow-y-clip"
      >
        <table
          data-slot="table"
          className={cn(
            "w-full caption-bottom text-[13px]/[18px] font-medium text-body",
            className
          )}
          {...props}
        />
      </div>
      {footer}
    </div>
  )
}

function TableHeader({ className, ...props }: React.ComponentProps<"thead">) {
  return (
    <thead
      data-slot="table-header"
      className={cn(
        TABLE_BAND_CLASSES,
        "[&_tr]:h-11 [&_tr]:hover:bg-transparent [&_tr]:has-aria-expanded:bg-transparent",
        className
      )}
      {...props}
    />
  )
}

function TableBody({ className, ...props }: React.ComponentProps<"tbody">) {
  return (
    <tbody
      data-slot="table-body"
      className={cn("[&_tr:last-child]:border-0", className)}
      {...props}
    />
  )
}

function TableFooter({ className, ...props }: React.ComponentProps<"tfoot">) {
  return (
    <tfoot
      data-slot="table-footer"
      className={cn(
        "border-t border-divider bg-secondary/45 font-medium [&>tr]:last:border-b-0",
        className
      )}
      {...props}
    />
  )
}

function TableRow({ className, ...props }: React.ComponentProps<"tr">) {
  return (
    <tr
      data-slot="table-row"
      className={cn(
        "border-b border-divider transition-colors even:bg-secondary/45 hover:bg-muted/50 has-aria-expanded:bg-muted/50 data-[state=selected]:bg-muted dark:even:bg-white/[0.024]",
        className
      )}
      {...props}
    />
  )
}

function TableHead({ className, ...props }: React.ComponentProps<"th">) {
  return (
    <th
      data-slot="table-head"
      className={cn(
        "h-11 px-3 text-left align-middle text-xs/4 font-bold tracking-[0.04em] whitespace-nowrap text-white uppercase first:pl-6 last:pr-6 [&:has([role=checkbox])]:pr-0 [&>[role=checkbox]]:translate-y-[2px]",
        className
      )}
      {...props}
    />
  )
}

function TableCell({ className, ...props }: React.ComponentProps<"td">) {
  return (
    <td
      data-slot="table-cell"
      className={cn(
        "px-3 py-5 align-middle whitespace-nowrap first:pl-6 last:pr-6 [&:has([role=checkbox])]:pr-0 [&>[role=checkbox]]:translate-y-[2px]",
        className
      )}
      {...props}
    />
  )
}

function TableEmpty({
  colSpan,
  className,
  children,
  ...props
}: React.ComponentProps<"td"> & { colSpan: number }) {
  return (
    <tr data-slot="table-empty-row" className="hover:bg-transparent">
      <td
        colSpan={colSpan}
        data-slot="table-empty-cell"
        className={cn("px-6 py-8", className)}
        {...props}
      >
        <div className="flex flex-col items-center gap-2 rounded-2xl border border-dashed border-border px-6 py-12 text-center text-sm font-medium text-muted-foreground">
          {children}
        </div>
      </td>
    </tr>
  )
}

function TableCaption({
  className,
  ...props
}: React.ComponentProps<"caption">) {
  return (
    <caption
      data-slot="table-caption"
      className={cn("mt-4 text-sm text-muted-foreground", className)}
      {...props}
    />
  )
}

export {
  Table,
  TableHeader,
  TableBody,
  TableFooter,
  TableHead,
  TableRow,
  TableCell,
  TableEmpty,
  TableCaption,
}
