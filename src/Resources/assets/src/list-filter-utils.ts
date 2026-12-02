/**
 * Pure helpers for client-side list filtering (unit-tested).
 *
 * @param title - Task title text
 * @param priority - Task priority value
 * @param columnName - Column display name
 * @param search - Free-text search filter
 * @param priorityFilter - Selected priority filter (empty = any)
 * @param columnFilter - Selected column filter (empty = any)
 * @param overEstimateOnly - Since 1.15: only the tasks that took longer than estimated
 * @param overEstimate - Since 1.15: whether this task took longer than estimated
 * @returns True when the row matches all active filters
 */
export function matchesListFilter(
    title: string,
    priority: string,
    columnName: string,
    search: string,
    priorityFilter: string,
    columnFilter: string,
    overEstimateOnly = false,
    overEstimate = false,
): boolean {
    if (overEstimateOnly && !overEstimate) {
        return false;
    }

    const normalizedSearch = search.trim().toLowerCase();
    if (normalizedSearch !== '' && !title.toLowerCase().includes(normalizedSearch)) {
        return false;
    }

    if (priorityFilter !== '' && priority !== priorityFilter) {
        return false;
    }

    if (columnFilter !== '' && columnName !== columnFilter) {
        return false;
    }

    return true;
}

/**
 * Since 3.16.0 (TB-SYNC-CREATOR): the *Created by* filter. A row lists its creators as a JSON array of tokens
 * (`user:<id>`, `person:<id>`; never split on a separator, an id may hold a space); it matches the selected token exactly (byte for byte, never folded), or any row when
 * nothing is selected.
 *
 * @param selected - The selected token (empty = anyone)
 * @param tokens - The row's `data-created-by`
 * @returns True when the row was created by the selected user or person
 */
export function matchesCreatedBy(selected: string, tokens: string | undefined): boolean {
    if (selected === '') {
        return true;
    }
    try {
        const list: unknown = JSON.parse(tokens ?? '[]');

        return Array.isArray(list) && list.some((token) => token === selected);
    } catch {
        return false;
    }
}
