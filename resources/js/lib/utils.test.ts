import { describe, expect, it } from 'vite-plus/test';
import { cn, toUrl } from './utils';

describe('cn', () => {
    it('merges conflicting tailwind classes, keeping the last', () => {
        expect(cn('px-2 py-1', 'px-4')).toBe('py-1 px-4');
    });

    it('ignores falsy values', () => {
        const isActive = Math.random() > 2;

        expect(cn('a', isActive && 'b', undefined, 'c')).toBe('a c');
    });
});

describe('toUrl', () => {
    it('returns strings unchanged and extracts url from route objects', () => {
        expect(toUrl('/dashboard')).toBe('/dashboard');
        expect(toUrl({ url: '/settings', method: 'get' })).toBe('/settings');
    });
});
