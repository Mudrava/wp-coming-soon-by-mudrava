/**
 * Unit tests for src/shared/retry-utils.js
 *
 * Covers seconds<->display conversion, unit switching (BUG-12), and clamping
 * to the server-allowed [3600, 2592000] range.
 *
 * @package Mudrava\ComingSoon
 */

import {
    secondsToDisplay,
    secondsInUnit,
    clampRetryAfter,
    valueUnitToSeconds,
    MIN_RETRY_AFTER,
    MAX_RETRY_AFTER,
} from '../../src/shared/retry-utils';

describe('secondsToDisplay', () => {
    test('whole days are shown as days', () => {
        expect(secondsToDisplay(86400)).toEqual({ value: 1, unit: 'days' });
        expect(secondsToDisplay(2592000)).toEqual({ value: 30, unit: 'days' });
        expect(secondsToDisplay(172800)).toEqual({ value: 2, unit: 'days' });
    });

    test('non-day multiples are shown as hours', () => {
        expect(secondsToDisplay(3600)).toEqual({ value: 1, unit: 'hours' });
        expect(secondsToDisplay(90000)).toEqual({ value: 25, unit: 'hours' });
        expect(secondsToDisplay(43200)).toEqual({ value: 12, unit: 'hours' });
    });

    test('rounds fractional hours to nearest', () => {
        /* 24.5h -> Math.round(24.5) = 25 (JS rounds half up). */
        expect(secondsToDisplay(88200)).toEqual({ value: 25, unit: 'hours' });
    });
});

describe('secondsInUnit', () => {
    test('expresses seconds in the requested unit', () => {
        expect(secondsInUnit(86400, 'days')).toEqual({ value: 1, unit: 'days' });
        expect(secondsInUnit(86400, 'hours')).toEqual({ value: 24, unit: 'hours' });
        expect(secondsInUnit(3600, 'hours')).toEqual({ value: 1, unit: 'hours' });
    });

    test('rounds to nearest whole unit', () => {
        expect(secondsInUnit(90000, 'hours')).toEqual({ value: 25, unit: 'hours' });
    });
});

describe('clampRetryAfter', () => {
    test('clamps below minimum up to MIN', () => {
        expect(clampRetryAfter(0)).toBe(MIN_RETRY_AFTER);
        expect(clampRetryAfter(100)).toBe(MIN_RETRY_AFTER);
        expect(clampRetryAfter(-5)).toBe(MIN_RETRY_AFTER);
    });

    test('clamps above maximum down to MAX', () => {
        expect(clampRetryAfter(99999999)).toBe(MAX_RETRY_AFTER);
    });

    test('passes through values in range', () => {
        expect(clampRetryAfter(3600)).toBe(3600);
        expect(clampRetryAfter(86400)).toBe(86400);
        expect(clampRetryAfter(2592000)).toBe(2592000);
    });

    test('handles non-finite input', () => {
        expect(clampRetryAfter(NaN)).toBe(MIN_RETRY_AFTER);
        expect(clampRetryAfter(Infinity)).toBe(MAX_RETRY_AFTER);
    });
});

describe('valueUnitToSeconds', () => {
    test('converts hours', () => {
        expect(valueUnitToSeconds(1, 'hours')).toBe(3600);
        expect(valueUnitToSeconds(24, 'hours')).toBe(86400);
    });

    test('converts days', () => {
        expect(valueUnitToSeconds(1, 'days')).toBe(86400);
        expect(valueUnitToSeconds(30, 'days')).toBe(2592000);
    });

    test('clamps out-of-range results', () => {
        expect(valueUnitToSeconds(0, 'hours')).toBe(MIN_RETRY_AFTER);
        expect(valueUnitToSeconds(999, 'days')).toBe(MAX_RETRY_AFTER);
    });

    test('handles non-numeric input', () => {
        expect(valueUnitToSeconds('abc', 'hours')).toBe(MIN_RETRY_AFTER);
        expect(valueUnitToSeconds('', 'days')).toBe(MIN_RETRY_AFTER);
    });

    test('unit switch preserves the instant (24h == 1d)', () => {
        /* The BUG-12 guarantee: switching units keeps the same seconds. */
        const asHours = valueUnitToSeconds(24, 'hours');
        const asDays = valueUnitToSeconds(1, 'days');
        expect(asHours).toBe(asDays);
    });
});