import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    FOLD_STORAGE_KEY,
    ancestorsOf,
    buildTree,
    depthOf,
    descendantCount,
    foldKey,
    foldedForLevel,
    hiddenIds,
    hiddenLabel,
    localFoldStore,
    nearestVisible,
    parentIds,
    readFolded,
    resolveFoldStore,
    routeLinks,
    toIds,
    treeKeyAction,
    writeFolded,
    type FoldStore,
} from './tree-fold';

afterEach(() => {
    vi.restoreAllMocks();
    window.localStorage.clear();
});

/** Epic → H1 → W-2, W-3; Epic → H2; Other (root). */
const rows = [
    { id: 'epic', parentId: null },
    { id: 'h1', parentId: 'epic' },
    { id: 'w2', parentId: 'h1' },
    { id: 'w3', parentId: 'h1' },
    { id: 'h2', parentId: 'epic' },
    { id: 'other', parentId: null },
];

describe('tree fold: the tree', () => {
    it('keeps the parents that are rows, once per row', () => {
        const tree = buildTree([...rows, { id: 'orphan', parentId: 'missing' }, { id: 'self', parentId: 'self' }, { id: 'w2', parentId: 'h2' }]);
        expect(tree.parentOf.get('w2')).toBe('h1');
        expect(tree.parentOf.has('orphan')).toBe(false);
        expect(tree.parentOf.has('self')).toBe(false);
        expect(tree.children.get('h1')).toEqual(['w2', 'w3']);
        expect(parentIds(tree)).toEqual(['epic', 'h1']);
    });

    it('walks the ancestors nearest first, bounded and without loops', () => {
        const tree = buildTree(rows);
        expect(ancestorsOf('w2', tree.parentOf)).toEqual(['h1', 'epic']);
        expect(depthOf('w2', tree.parentOf)).toBe(2);
        expect(depthOf('epic', tree.parentOf)).toBe(0);
        // A cycle through the row itself, and one that does not return to it.
        expect(ancestorsOf('a', new Map([['a', 'b'], ['b', 'a']]))).toEqual(['b']);
        expect(ancestorsOf('a', new Map([['a', 'b'], ['b', 'c'], ['c', 'b']]))).toEqual(['b', 'c']);
        const chain = new Map<string, string>();
        for (let i = 0; i < 100; i += 1) {
            chain.set(`n${i}`, `n${i + 1}`);
        }
        expect(ancestorsOf('n0', chain)).toHaveLength(64);
    });

    it('counts the rows below a parent at any depth, cycles once', () => {
        const tree = buildTree(rows);
        expect(descendantCount('epic', tree)).toBe(4);
        expect(descendantCount('h1', tree)).toBe(2);
        expect(descendantCount('w2', tree)).toBe(0);
        expect(descendantCount('a', { parentOf: new Map(), children: new Map([['a', ['b']], ['b', ['a', 'c']], ['c', ['b']]]) })).toBe(2);
    });
});

describe('tree fold: what shows', () => {
    it('hides every row under a folded parent, not the parent', () => {
        const tree = buildTree(rows);
        expect([...hiddenIds(tree, ['epic'])].sort()).toEqual(['h1', 'h2', 'w2', 'w3']);
        expect([...hiddenIds(tree, ['h1'])].sort()).toEqual(['w2', 'w3']);
        expect(hiddenIds(tree, []).size).toBe(0);
    });

    it('finds the nearest visible ancestor', () => {
        const tree = buildTree(rows);
        expect(nearestVisible('w2', tree.parentOf, hiddenIds(tree, ['h1']))).toBe('h1');
        expect(nearestVisible('w2', tree.parentOf, hiddenIds(tree, ['epic', 'h1']))).toBe('epic');
        expect(nearestVisible('other', tree.parentOf, new Set())).toBe('other');
        expect(nearestVisible('x', new Map(), new Set(['x']))).toBeNull();
    });

    it('routes the lines to visible rows, drops the inner ones and draws each once', () => {
        const tree = buildTree(rows);
        const hidden = hiddenIds(tree, ['h1']);
        expect(routeLinks([
            { from: 'w2', to: 'other' },
            { from: 'w3', to: 'other' },
            { from: 'w2', to: 'w3' },
            { from: 'h2', to: 'other' },
        ], tree.parentOf, hidden)).toEqual([
            { from: 'h1', to: 'other', rolled: true },
            { from: 'h2', to: 'other', rolled: false },
        ]);
        // A direct line wins over a rolled one that lands on the same rows.
        expect(routeLinks([{ from: 'w2', to: 'other' }, { from: 'h1', to: 'other' }], tree.parentOf, hidden)).toEqual([{ from: 'h1', to: 'other', rolled: false }]);
        expect(routeLinks([{ from: 'h1', to: 'other' }, { from: 'w2', to: 'other' }], tree.parentOf, hidden)).toEqual([{ from: 'h1', to: 'other', rolled: false }]);
        // An end with no visible row at all is not drawn.
        expect(routeLinks([{ from: 'x', to: 'other' }], new Map(), new Set(['x']))).toEqual([]);
        expect(routeLinks([{ from: 'other', to: 'x' }], new Map(), new Set(['x']))).toEqual([]);
    });

    it('folds to a level', () => {
        const tree = buildTree(rows);
        expect(foldedForLevel(tree, 1)).toEqual(['epic', 'h1']);
        expect(foldedForLevel(tree, 2)).toEqual(['h1']);
        expect(foldedForLevel(tree, 3)).toEqual([]);
        expect(foldedForLevel(tree, 0)).toEqual(['epic', 'h1']);
        expect(foldedForLevel(tree, Number.NaN)).toEqual(['epic', 'h1']);
    });
});

describe('tree fold: tree-grid keys', () => {
    it('unfolds, folds and moves like a tree grid', () => {
        expect(treeKeyAction({ key: 'ArrowRight' }, true, false, false)).toBe('unfold');
        expect(treeKeyAction({ key: 'ArrowRight' }, true, true, false)).toBe('child');
        expect(treeKeyAction({ key: 'ArrowRight' }, false, true, true)).toBeNull();
        expect(treeKeyAction({ key: 'ArrowLeft' }, true, true, true)).toBe('fold');
        expect(treeKeyAction({ key: 'ArrowLeft' }, true, false, true)).toBe('parent');
        expect(treeKeyAction({ key: 'ArrowLeft' }, false, true, true)).toBe('parent');
        expect(treeKeyAction({ key: 'ArrowLeft' }, false, true, false)).toBeNull();
        expect(treeKeyAction({ key: 'ArrowDown' }, true, true, true)).toBeNull();
    });

    it('leaves the key to the browser with a modifier', () => {
        for (const modifier of ['altKey', 'ctrlKey', 'metaKey', 'shiftKey']) {
            expect(treeKeyAction({ key: 'ArrowLeft', [modifier]: true }, true, true, true)).toBeNull();
        }
    });
});

describe('tree fold: the stored state', () => {
    it('keys the state by person and board', () => {
        expect(foldKey('abc', 'b1')).toBe('abc:b1');
        expect(foldKey('', 'b1')).toBe('-:b1');
    });

    it('reads only lists of ids', () => {
        expect(toIds(['a', '', 3, 'b'])).toEqual(['a', 'b']);
        expect(toIds('a')).toEqual([]);
        expect(toIds(undefined)).toEqual([]);
    });

    it('keeps the folded ids in localStorage by default', () => {
        const store = localFoldStore();
        writeFolded(store, 'abc:b1', ['epic']);
        expect(JSON.parse(window.localStorage.getItem(FOLD_STORAGE_KEY) ?? '{}')).toEqual({ 'abc:b1': ['epic'] });
        expect(readFolded(store, 'abc:b1')).toEqual(['epic']);
        expect(readFolded(store, 'abc:b2')).toEqual([]);
        expect(readFolded(localFoldStore(null), 'abc:b1')).toEqual([]);
    });

    it('uses the host store when it has read and write', () => {
        const fallback = localFoldStore();
        const host: FoldStore = { read: vi.fn(() => ['h1']), write: vi.fn() };
        const store = resolveFoldStore(host, fallback);
        expect(store).toBe(host);
        expect(readFolded(store, 'k')).toEqual(['h1']);
        writeFolded(store, 'k', ['epic']);
        expect(host.write).toHaveBeenCalledWith('k', ['epic']);
        for (const other of [undefined, null, 'x', {}, { read: () => [] }]) {
            expect(resolveFoldStore(other, fallback)).toBe(fallback);
        }
        expect(resolveFoldStore(undefined)).not.toBe(host);
    });

    it('survives a store that throws', () => {
        const broken: FoldStore = {
            read: () => {
                throw new Error('down');
            },
            write: () => {
                throw new Error('down');
            },
        };
        expect(readFolded(broken, 'k')).toEqual([]);
        expect(() => writeFolded(broken, 'k', ['a'])).not.toThrow();
    });

    it('writes the hidden count', () => {
        expect(hiddenLabel('Hidden subtasks: %count%', 3)).toBe('Hidden subtasks: 3');
        expect(hiddenLabel('Hidden', 2)).toBe('Hidden 2');
    });
});
