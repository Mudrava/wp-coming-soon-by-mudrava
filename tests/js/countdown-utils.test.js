/**
 * Unit tests for src/shared/countdown-utils.js
 *
 * Covers the time math, NaN guards (BUG-15), and ISO<->local conversions
 * (BUG-02). The round-trip property is timezone-independent, which is the
 * core correctness guarantee for the datetime-local fix.
 *
 * @package Mudrava\ComingSoon
 */

import {
    padZero,
    getTimeRemaining,
    isoToLocalValue,
    localValueToIso,
} from '../../src/shared/countdown-utils';

describe('padZero', () => {
    test('pads single digits to width 2', () => {
        expect(padZero(0)).toBe('00');
        expect(padZero(5)).toBe('05');
        expect(padZero(9)).toBe('09');
    });

    test('leaves two+ digit numbers intact', () => {
        expect(padZero(42)).toBe('42');
        expect(padZero(100)).toBe('100');
    });
});

describe('getTimeRemaining', () => {
    test('returns null for empty input', () => {
        expect(getTimeRemaining('')).toBeNull();
        expect(getTimeRemaining(null)).toBeNull();
        expect(getTimeRemaining(undefined)).toBeNull();
    });

    test('returns null for a past date', () => {
        const past = new Date(Date.now() - 60 * 60 * 1000).toISOString();
        expect(getTimeRemaining(past)).toBeNull();
    });

    test('returns null for an invalid date (NaN guard)', () => {
        expect(getTimeRemaining('not-a-date')).toBeNull();
        expect(getTimeRemaining('2026-99-99T99:99')).toBeNull();
    });

    test('computes days/hours for a future date', () => {
        /* +48h30m -> 2 days, 0 hours (stable across ms jitter). */
        const target = new Date(Date.now() + (48 * 3600 + 30 * 60) * 1000).toISOString();
        const r = getTimeRemaining(target);
        expect(r).not.toBeNull();
        expect(r.days).toBe(2);
        expect(r.hours).toBe(0);
        expect(r.minutes).toBeGreaterThanOrEqual(29);
        expect(r.minutes).toBeLessThanOrEqual(30);
    });

    test('all unit values are within expected ranges', () => {
        const target = new Date(Date.now() + 3 * 24 * 3600 * 1000).toISOString();
        const r = getTimeRemaining(target);
        expect(r.days).toBeGreaterThanOrEqual(2);
        expect(r.hours).toBeGreaterThanOrEqual(0);
        expect(r.hours).toBeLessThan(24);
        expect(r.minutes).toBeGreaterThanOrEqual(0);
        expect(r.minutes).toBeLessThan(60);
        expect(r.seconds).toBeGreaterThanOrEqual(0);
        expect(r.seconds).toBeLessThan(60);
    });
});

describe('isoToLocalValue', () => {
    test('returns empty string for empty/invalid input', () => {
        expect(isoToLocalValue('')).toBe('');
        expect(isoToLocalValue(null)).toBe('');
        expect(isoToLocalValue('garbage')).toBe('');
    });

    test('returns a datetime-local shaped string for a valid ISO', () => {
        const v = isoToLocalValue('2030-01-15T12:30:00Z');
        expect(v).toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/);
    });

    test('round-trips with localValueToIso (timezone-independent)', () => {
        /*
         * The key BUG-02 guarantee: converting local->ISO->local returns the
         * original local value regardless of the machine timezone.
         */
        const samples = [
            '2030-01-15T00:00',
            '2030-06-30T23:59',
            '2026-12-31T13:45',
            '2030-02-28T07:05',
        ];
        for (const local of samples) {
            const iso = localValueToIso(local);
            expect(isoToLocalValue(iso)).toBe(local);
        }
    });
});

describe('localValueToIso', () => {
    test('returns empty string for empty/invalid input', () => {
        expect(localValueToIso('')).toBe('');
        expect(localValueToIso(null)).toBe('');
        expect(localValueToIso('not-a-date')).toBe('');
    });

    test('returns a UTC ISO string (Z suffix) for a valid local value', () => {
        const iso = localValueToIso('2030-01-15T12:30');
        expect(iso).toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/);
    });

    test('stores the instant as UTC (has Z, no local offset)', () => {
        const iso = localValueToIso('2030-01-15T00:00');
        expect(iso.endsWith('Z')).toBe(true);
        /* Parsing it back yields the same instant. */
        expect(new Date(iso).getTime()).toBe(new Date('2030-01-15T00:00').getTime());
    });
});