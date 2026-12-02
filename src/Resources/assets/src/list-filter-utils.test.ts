import { describe, expect, it } from 'vitest';
import { matchesCreatedBy, matchesListFilter } from './list-filter-utils';

describe('matchesListFilter', () => {
    it('matches when all filters are empty', () => {
        expect(matchesListFilter('Fix bug', 'high', 'To do', '', '', '')).toBe(true);
    });

    it('filters by search text', () => {
        expect(matchesListFilter('Fix bug', 'high', 'To do', 'auth', '', '')).toBe(false);
        expect(matchesListFilter('Auth middleware', 'high', 'To do', 'auth', '', '')).toBe(true);
    });

    it('filters by priority and column', () => {
        expect(matchesListFilter('Task', 'low', 'Done', '', 'high', '')).toBe(false);
        expect(matchesListFilter('Task', 'high', 'Done', '', 'high', 'To do')).toBe(false);
        expect(matchesListFilter('Task', 'high', 'To do', '', 'high', 'To do')).toBe(true);
    });
});

describe('matchesListFilter over estimate (1.15)', () => {
    it('keeps only the tasks over their estimate when asked', () => {
        expect(matchesListFilter('Task', 'high', 'To do', '', '', '', true, false)).toBe(false);
        expect(matchesListFilter('Task', 'high', 'To do', '', '', '', true, true)).toBe(true);
        expect(matchesListFilter('Task', 'high', 'To do', '', '', '', false, false)).toBe(true);
    });
});

describe('matchesCreatedBy (3.16.0)', () => {
    it('never splits an id on a space (ZHU-L3) and ignores a malformed attribute', () => {
        expect(matchesCreatedBy('user:a b', '["user:a b"]')).toBe(true);
        expect(matchesCreatedBy('user:a', '["user:a b"]')).toBe(false);
        expect(matchesCreatedBy('b', '["user:a b"]')).toBe(false);
        expect(matchesCreatedBy('user:1', 'user:1')).toBe(false);
        expect(matchesCreatedBy('user:1', '{"user:1":1}')).toBe(false);
    });

    it('matches any row without a selection', () => {
        expect(matchesCreatedBy('', undefined)).toBe(true);
        expect(matchesCreatedBy('', 'user:1')).toBe(true);
    });

    it('matches a token of the row exactly, never a look-alike', () => {
        expect(matchesCreatedBy('person:abc', '["user:1","person:abc"]')).toBe(true);
        expect(matchesCreatedBy('user:1', '["user:1","person:abc"]')).toBe(true);
        expect(matchesCreatedBy('person:ABC', '["user:1","person:abc"]')).toBe(false);
        expect(matchesCreatedBy('user:1', 'user:10')).toBe(false);
        expect(matchesCreatedBy('user:1', undefined)).toBe(false);
    });
});
