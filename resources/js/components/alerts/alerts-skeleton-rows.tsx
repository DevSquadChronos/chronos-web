import {
    ALERT_CELL_CLASSES,
    HIDE_BELOW_MD_CLASSES,
} from '@/components/alerts/alert-row';
import { SkeletonBlock } from '@/components/dashboard/section-card';
import { cn } from '@/lib/utils';

const ROWS = ['first', 'second', 'third', 'fourth', 'fifth'];

const WIDTHS = ['w-3/4', 'w-1/2', 'w-2/3', 'w-2/5'];

export default function AlertsSkeletonRows() {
    return ROWS.map((row, rowIndex) => (
        <tr
            key={row}
            className="h-[68px] border-t border-divider first:border-t-0"
        >
            {WIDTHS.map((width, columnIndex) => (
                <td
                    key={width}
                    className={cn(
                        ALERT_CELL_CLASSES,
                        columnIndex > 0 && HIDE_BELOW_MD_CLASSES,
                    )}
                >
                    <SkeletonBlock
                        className={`h-3 ${WIDTHS[(rowIndex + columnIndex) % WIDTHS.length]}`}
                    />
                </td>
            ))}
            <td className={ALERT_CELL_CLASSES}>
                <SkeletonBlock className="h-4 w-7 rounded-full" />
            </td>
            <td className={ALERT_CELL_CLASSES} />
        </tr>
    ));
}
