/**
 * Columns of the report table: name, duration and cost. The expanded rows are a grid of their own,
 * so they need the same widths to line up. On small screens the name keeps most of the space.
 */
export function getReportingTableColumns(showCost: boolean): string {
    const duration = 'clamp(100px, 10vw, 150px)';
    return showCost ? `1fr ${duration} clamp(150px, 15vw, 210px)` : `1fr ${duration}`;
}
