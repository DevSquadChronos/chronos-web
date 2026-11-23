let lastRowId = 0;

export function nextRowId(): string {
    lastRowId += 1;

    return `row-${lastRowId}`;
}
