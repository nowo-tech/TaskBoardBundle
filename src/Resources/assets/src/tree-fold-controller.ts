import { Controller } from '@hotwired/stimulus';
import {
    FOLDED_CLASS,
    FOLD_EVENT,
    buildTree,
    descendantCount,
    foldKey,
    foldedForLevel,
    hiddenIds,
    hiddenLabel,
    parentIds,
    readFolded,
    resolveFoldStore,
    treeKeyAction,
    writeFolded,
    type FoldStore,
    type Tree,
} from './tree-fold';

declare global {
    interface Window {
        /** Since 3.16.0: a host's store of the folded tasks (read(key) / write(key, ids)), e.g. a user preference. */
        NowoTaskBoardFoldStore?: unknown;
    }
}

/**
 * Since 3.16.0 (TB-GANTT-FOLD, `web_ui.tree_fold`): folds the subtasks of the Gantt's and the List's task rows
 * (`row` targets: `data-task-id`, `data-tree-parent`; a task may have several rows, the Gantt's label and track).
 * In the List a parent folds only the subtasks of its own group (table body). The toggles (`toggle` targets) carry
 * `aria-expanded` and `aria-controls`; ←/→ on a row's toggle or title follow tree-grid semantics. The folded ids are
 * kept per person and board (`window.NowoTaskBoardFoldStore` when the host sets one, else localStorage). Client side
 * only; nothing is fetched.
 */
export default class TreeFoldController extends Controller<HTMLElement> {
    static targets = ['row', 'toggle', 'count'];

    static values = {
        board: { type: String, default: '' },
        user: { type: String, default: '' },
        hiddenLabel: { type: String, default: '%count%' },
    };

    declare readonly rowTargets: HTMLElement[];

    declare readonly toggleTargets: HTMLButtonElement[];

    declare readonly countTargets: HTMLElement[];

    declare boardValue: string;

    declare userValue: string;

    declare hiddenLabelValue: string;

    private folded = new Set<string>();

    private tree: Tree = { parentOf: new Map(), children: new Map() };

    private store: FoldStore | null = null;

    private readonly onKeydown = (event: KeyboardEvent): void => {
        this.keydown(event);
    };

    connect(): void {
        this.store = resolveFoldStore(window.NowoTaskBoardFoldStore);
        this.tree = this.readTree();
        const parents = new Set(parentIds(this.tree));
        this.folded = new Set(readFolded(this.store, this.key()).filter((id) => parents.has(id)));
        this.toggleTargets.forEach((toggle) => this.linkControls(toggle));
        this.element.addEventListener('keydown', this.onKeydown);
        this.apply(false);
    }

    disconnect(): void {
        this.element.removeEventListener('keydown', this.onKeydown);
    }

    /** Since 3.35.0 (TB-VIEWS-ALL-TASKS): rows were added (list-rows-controller): the tree and the folds again. */
    refresh(): void {
        this.tree = this.readTree();
        const parents = new Set(parentIds(this.tree));
        this.folded = new Set(readFolded(this.store, this.key()).filter((id) => parents.has(id)));
        this.toggleTargets.forEach((toggle) => this.linkControls(toggle));
        this.apply(false);
    }

    toggle(event: Event): void {
        const id = (event.currentTarget as HTMLElement).dataset.treeId ?? '';
        this.setFolded(id, !this.folded.has(id));
    }

    foldAll(): void {
        this.folded = new Set(parentIds(this.tree));
        this.apply(true);
    }

    unfoldAll(): void {
        this.folded.clear();
        this.apply(true);
    }

    foldToLevel(event: Event): void {
        this.folded = new Set(foldedForLevel(this.tree, Number((event.currentTarget as HTMLElement).dataset.level ?? '1')));
        this.apply(true);
    }

    private setFolded(id: string, fold: boolean): void {
        if (!this.tree.children.has(id)) {
            return;
        }
        if (fold) {
            this.folded.add(id);
        } else {
            this.folded.delete(id);
        }
        this.apply(true);
    }

    /** The rows' tree; in the List a parent counts only inside its own table body. */
    private readTree(): Tree {
        const rows = new Map<string, { id: string; parentId: string | null }>();
        for (const row of this.rowTargets) {
            const id = row.dataset.taskId ?? '';
            if (id === '' || rows.has(id)) {
                continue;
            }
            const parentId = row.dataset.treeParent ?? '';
            const scope = row.closest('tbody');
            const parentRow = parentId === '' ? null : this.rowTargets.find((other) => other.dataset.taskId === parentId) ?? null;
            const sameScope = parentRow !== null && (scope === null || scope.contains(parentRow));
            rows.set(id, { id, parentId: sameScope ? parentId : null });
        }

        return buildTree([...rows.values()]);
    }

    private rowsOf(id: string): HTMLElement[] {
        return this.rowTargets.filter((row) => row.dataset.taskId === id);
    }

    /** aria-controls lists the rows of the direct subtasks (ids given where missing). */
    private linkControls(toggle: HTMLElement): void {
        const ids: string[] = [];
        for (const child of this.tree.children.get(toggle.dataset.treeId ?? '') ?? []) {
            for (const row of this.rowsOf(child)) {
                row.id ||= `nowo-task-tree-row-${child}-${ids.length}`;
                ids.push(row.id);
            }
        }
        toggle.setAttribute('aria-controls', ids.join(' '));
    }

    private apply(save: boolean): void {
        const hidden = hiddenIds(this.tree, this.folded);
        for (const row of this.rowTargets) {
            row.classList.toggle(FOLDED_CLASS, hidden.has(row.dataset.taskId ?? ''));
        }
        for (const toggle of this.toggleTargets) {
            toggle.setAttribute('aria-expanded', this.folded.has(toggle.dataset.treeId ?? '') ? 'false' : 'true');
        }
        for (const count of this.countTargets) {
            const id = count.dataset.treeId ?? '';
            const folded = this.folded.has(id);
            count.hidden = !folded;
            count.replaceChildren();
            if (folded) {
                const total = descendantCount(id, this.tree);
                const visible = document.createElement('span');
                visible.setAttribute('aria-hidden', 'true');
                visible.textContent = `+${total}`;
                const spoken = document.createElement('span');
                spoken.className = 'nowo-task-sr-only';
                spoken.textContent = hiddenLabel(this.hiddenLabelValue, total);
                count.title = spoken.textContent;
                count.append(visible, spoken);
            }
        }
        if (save && this.store !== null) {
            writeFolded(this.store, this.key(), [...this.folded]);
        }
        this.element.dispatchEvent(new CustomEvent(FOLD_EVENT, { bubbles: true, detail: { folded: [...this.folded], hidden: [...hidden] } }));
    }

    private key(): string {
        return foldKey(this.userValue, this.boardValue);
    }

    /** ←/→ on a row's toggle or title (not in a field; a modifier or nothing to do leaves the key to the browser). */
    private keydown(event: KeyboardEvent): void {
        const target = event.target instanceof HTMLElement ? event.target : null;
        if (event.defaultPrevented || target === null || target.matches(':read-write, select, input, textarea')) {
            return;
        }
        const row = this.rowTargets.find((candidate) => candidate.contains(target));
        const id = row?.dataset.taskId ?? '';
        if (row === undefined || id === '') {
            return;
        }
        const action = treeKeyAction(event, this.tree.children.has(id), !this.folded.has(id), this.tree.parentOf.has(id));
        if (action === null) {
            return;
        }
        event.preventDefault();
        if (action === 'fold' || action === 'unfold') {
            this.setFolded(id, action === 'fold');

            return;
        }
        const next = action === 'parent' ? this.tree.parentOf.get(id) : this.tree.children.get(id)?.[0];
        const focusable = next === undefined ? null : this.rowsOf(next)[0]?.querySelector<HTMLElement>('.nowo-task-tree__toggle, a[href]');
        focusable?.focus();
        focusable?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }
}
