/**
 * Since 3.16.0 (TB-GANTT-FOLD, `web_ui.tree_fold`): the pure logic of folding tasks with subtasks in the Gantt and the
 * List — which rows a set of folded parents hides, the nearest visible ancestor a dependency line attaches to, the
 * parents a "fold to level N" folds, the tree-grid keys and the per-person, per-board store of the folded ids. The
 * DOM side is tree-fold-controller.ts; the Gantt redraws its lines from routeLinks().
 */
import { readMap, safeStorage, writeEntry } from './storage';

/** One task row: its id and its parent's id (null for a root, or a parent that is not a row of the same tree). */
export type TreeRow = { id: string; parentId: string | null };

/** The parent of each row and the children of each parent, restricted to the rows given. */
export type Tree = { parentOf: Map<string, string>; children: Map<string, string[]> };

/** A dependency line between two task ids. */
export type TreeLink = { from: string; to: string };

/** A line as drawn: its ends moved up to visible rows; `rolled` when either end was moved (drawn dashed). */
export type RoutedLink = TreeLink & { rolled: boolean };

/** What a ←/→ key does on a focused row (tree-grid semantics), or null: let the browser have the key. */
export type TreeKeyAction = 'fold' | 'unfold' | 'parent' | 'child' | null;

/** The keys and modifiers of a keyboard event that treeKeyAction() reads. */
export type TreeKey = { key: string; altKey?: boolean; ctrlKey?: boolean; metaKey?: boolean; shiftKey?: boolean };

/** A host-provided store of the folded ids (window.NowoTaskBoardFoldStore); the default is the browser's storage. */
export type FoldStore = { read(key: string): unknown; write(key: string, ids: string[]): void };

/** The class a folded-away row gets (display: none); independent of the list filters' `hidden`. */
export const FOLDED_CLASS = 'is-tree-folded';

/** The event the tree fold controller's element dispatches after every change (the Gantt redraws its lines). */
export const FOLD_EVENT = 'nowo-task-board:tree-fold';

/** The localStorage key of the default store (one JSON map: "<person key>:<board id>" => folded ids). */
export const FOLD_STORAGE_KEY = 'nowo-task-board.tree-fold';

/** The most parents up a chain is followed (corrupted cyclic data cannot loop). */
const MAX_DEPTH = 64;

/** The tree of the rows: a parent id that is no row (or the row itself) counts as none. */
export function buildTree(rows: TreeRow[]): Tree {
    const ids = new Set(rows.map((row) => row.id));
    const parentOf = new Map<string, string>();
    const children = new Map<string, string[]>();
    for (const row of rows) {
        if (row.parentId === null || row.parentId === row.id || !ids.has(row.parentId) || parentOf.has(row.id)) {
            continue;
        }
        parentOf.set(row.id, row.parentId);
        children.set(row.parentId, [...(children.get(row.parentId) ?? []), row.id]);
    }

    return { parentOf, children };
}

/** The ancestors of `id`, nearest first (at most MAX_DEPTH, never `id` itself again). */
export function ancestorsOf(id: string, parentOf: Map<string, string>): string[] {
    const ancestors: string[] = [];
    let current = parentOf.get(id);
    while (current !== undefined && current !== id && !ancestors.includes(current) && ancestors.length < MAX_DEPTH) {
        ancestors.push(current);
        current = parentOf.get(current);
    }

    return ancestors;
}

/** The level of a row: 0 for a root, 1 for its subtasks, and so on. */
export function depthOf(id: string, parentOf: Map<string, string>): number {
    return ancestorsOf(id, parentOf).length;
}

/** The rows a set of folded parents hides: every row with a folded ancestor (a folded row itself stays visible). */
export function hiddenIds(tree: Tree, folded: Iterable<string>): Set<string> {
    const foldedSet = new Set(folded);
    const hidden = new Set<string>();
    for (const id of tree.parentOf.keys()) {
        if (ancestorsOf(id, tree.parentOf).some((ancestor) => foldedSet.has(ancestor))) {
            hidden.add(id);
        }
    }

    return hidden;
}

/** The rows below `id` at any depth (what folding it hides). */
export function descendantCount(id: string, tree: Tree): number {
    let count = 0;
    const stack = [...(tree.children.get(id) ?? [])];
    const seen = new Set<string>([id]);
    while (stack.length > 0) {
        const next = stack.pop() as string;
        if (seen.has(next)) {
            continue;
        }
        seen.add(next);
        count += 1;
        stack.push(...(tree.children.get(next) ?? []));
    }

    return count;
}

/** `id` when it is visible, else its nearest visible ancestor (null when none is). */
export function nearestVisible(id: string, parentOf: Map<string, string>, hidden: Set<string>): string | null {
    if (!hidden.has(id)) {
        return id;
    }

    return ancestorsOf(id, parentOf).find((ancestor) => !hidden.has(ancestor)) ?? null;
}

/**
 * The dependency lines as drawn while rows are folded: an end on a hidden row attaches to its nearest visible ancestor
 * (`rolled`), a line whose ends meet on one row is dropped, and lines that become the same are drawn once (a direct
 * line wins over a rolled one).
 */
export function routeLinks(links: TreeLink[], parentOf: Map<string, string>, hidden: Set<string>): RoutedLink[] {
    const routed = new Map<string, RoutedLink>();
    for (const link of links) {
        const from = nearestVisible(link.from, parentOf, hidden);
        const to = nearestVisible(link.to, parentOf, hidden);
        if (from === null || to === null || from === to) {
            continue;
        }
        const rolled = from !== link.from || to !== link.to;
        const key = `${from}\u0000${to}`;
        const known = routed.get(key);
        if (known === undefined || (known.rolled && !rolled)) {
            routed.set(key, { from, to, rolled });
        }
    }

    return [...routed.values()];
}

/** Every row with subtasks among the rows. */
export function parentIds(tree: Tree): string[] {
    return [...tree.children.keys()];
}

/** "Fold to level N": the parents at level N - 1 or deeper fold, so the rows of levels 0 … N - 1 show (N ≥ 1). */
export function foldedForLevel(tree: Tree, level: number): string[] {
    const keep = Math.max(1, Number.isFinite(level) ? Math.floor(level) : 1) - 1;

    return parentIds(tree).filter((id) => depthOf(id, tree.parentOf) >= keep);
}

/**
 * Tree-grid keys on a focused row: → unfolds a folded parent, else moves to its first subtask; ← folds an unfolded
 * parent, else moves to the parent. Null with a modifier, another key, or nothing to do (the browser keeps the key, so
 * it still scrolls).
 */
export function treeKeyAction(event: TreeKey, hasChildren: boolean, expanded: boolean, hasParent: boolean): TreeKeyAction {
    if (event.altKey === true || event.ctrlKey === true || event.metaKey === true || event.shiftKey === true) {
        return null;
    }
    if (event.key === 'ArrowRight') {
        if (!hasChildren) {
            return null;
        }

        return expanded ? 'child' : 'unfold';
    }
    if (event.key === 'ArrowLeft') {
        if (hasChildren && expanded) {
            return 'fold';
        }

        return hasParent ? 'parent' : null;
    }

    return null;
}

/** The store key of a person and a board ("<person key>:<board id>"; an anonymous viewer shares "-"). */
export function foldKey(userKey: string, boardId: string): string {
    return `${userKey === '' ? '-' : userKey}:${boardId}`;
}

/** A stored value as folded ids: a list of non-empty strings, anything else as none. */
export function toIds(value: unknown): string[] {
    return Array.isArray(value) ? value.filter((id): id is string => typeof id === 'string' && id !== '') : [];
}

/** The default store: one JSON map in localStorage, every access guarded (storage.ts). */
export function localFoldStore(storage: Storage | null = safeStorage()): FoldStore {
    return {
        read: (key: string): unknown => readMap(FOLD_STORAGE_KEY, storage)[key],
        write: (key: string, ids: string[]): void => writeEntry(FOLD_STORAGE_KEY, key, ids, storage),
    };
}

/** The host's store when it provides one (read and write functions), else the default one. */
export function resolveFoldStore(host: unknown, fallback: FoldStore = localFoldStore()): FoldStore {
    if (host !== null && typeof host === 'object') {
        const candidate = host as Partial<FoldStore>;
        if (typeof candidate.read === 'function' && typeof candidate.write === 'function') {
            return candidate as FoldStore;
        }
    }

    return fallback;
}

/** Reads the folded ids of a key through a store; a store that throws reads as nothing folded. */
export function readFolded(store: FoldStore, key: string): string[] {
    try {
        return toIds(store.read(key));
    } catch {
        return [];
    }
}

/** Saves the folded ids of a key through a store; a store that throws keeps nothing (the page still folds). */
export function writeFolded(store: FoldStore, key: string, ids: string[]): void {
    try {
        store.write(key, ids);
    } catch {
        // A host store failing must not break the page: the fold is simply not remembered.
    }
}

/** The text of the hidden-subtasks count ("%count%" replaced). */
export function hiddenLabel(template: string, count: number): string {
    return template.includes('%count%') ? template.replace('%count%', String(count)) : `${template} ${count}`.trim();
}
