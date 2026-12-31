import { defineConfig } from 'vitest/config';

export default defineConfig({
    test: {
        environment: 'jsdom',
        include: ['src/Resources/assets/**/*.test.ts'],
        coverage: {
            provider: 'v8',
            reporter: ['text', 'text-summary'],
            reportsDirectory: './coverage-ts',
            include: [
                'src/Resources/assets/src/list-filter-utils.ts',
                // Since 2.22.0 (audit SU-I6).
                'src/Resources/assets/src/column-collapse.ts',
                'src/Resources/assets/src/task-menu-shared.ts',
                'src/Resources/assets/src/menu-room.ts',
                'src/Resources/assets/src/calendar-utils.ts',
                'src/Resources/assets/src/css-vars.ts',
                'src/Resources/assets/src/storage.ts',
                'src/Resources/assets/src/time-utils.ts',
                'src/Resources/assets/src/option-filter-utils.ts',
                'src/Resources/assets/src/filter-collapse-utils.ts',
                'src/Resources/assets/src/gantt-scale.ts',
                'src/Resources/assets/src/list-sort-utils.ts',
                'src/Resources/assets/src/mention-utils.ts',
                'src/Resources/assets/src/task-nav-utils.ts',
                'src/Resources/assets/src/sync-utils.ts',
                'src/Resources/assets/src/avatar-fallback.ts',
                'src/Resources/assets/src/anchor-utils.ts',
                // Since 2.23.0 (Beacon spec 242).
                'src/Resources/assets/src/task-questions.ts',
                // The "script loaded" console banner.
                'src/Resources/assets/src/logger.ts',
                // Since 3.11.0 (Beacon 2026-12-01): quick add and Delete board.
                'src/Resources/assets/src/board-manage-utils.ts',
                // Since 3.14.0 (Beacon 2026-12-01): fit, pan and column resize.
                'src/Resources/assets/src/board-layout.ts',
                // Since 3.16.0 (Beacon 2026-12-02): Gantt / List fold and the drawer that stays open.
                'src/Resources/assets/src/transition-dialog.ts',
                'src/Resources/assets/src/tree-fold.ts',
                'src/Resources/assets/src/drawer-stay.ts',
                // Unreleased (import-plan wizard): the Lists step's tree.
                'src/Resources/assets/src/plan-tree.ts',
                // Since 3.33.0 (TB-HEADER-FORM): the clamped column names' tooltip and the picker's custom colour.
                'src/Resources/assets/src/clamp-title.ts',
                'src/Resources/assets/src/picker-utils.ts',
                // Since 3.34.0 (board.cards.menu): the board's move URL template.
                'src/Resources/assets/src/move-url.ts',
                // Since 3.34.0 (board.cards.progressive): the next cards of a column, in batches.
                'src/Resources/assets/src/column-cards-controller.ts',
                // Since 3.35.0 (board.views.list.progressive): the List's rows, in batches.
                'src/Resources/assets/src/list-rows-controller.ts',
                // Since 3.35.1: the running sync's numbers and the page's new state in place.
                'src/Resources/assets/src/sync-region.ts',
                'src/Resources/assets/src/sync-progress-controller.ts',
                'src/Resources/assets/src/sync-queued-controller.ts',
            ],
            thresholds: { lines: 100, functions: 100, branches: 100, statements: 100 },
            exclude: ['**/*.test.ts', '**/node_modules/**'],
        },
    },
});
