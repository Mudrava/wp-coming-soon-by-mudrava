/**
 * Shared Retry-After time helpers.
 *
 * Pure functions for converting between seconds and human-friendly
 * hours/days, used by the General settings tab and covered by unit tests.
 *
 * @package Mudrava\ComingSoon
 * @since 1.1.0
 */

export const SECONDS_PER_HOUR = 3600;
export const SECONDS_PER_DAY = 86400;
export const MIN_RETRY_AFTER = 3600;
export const MAX_RETRY_AFTER = 2592000; /* 30 days, matches server clamp. */

/**
 * Convert seconds to a human-friendly display value + unit.
 *
 * Prefers whole days when the value divides evenly, otherwise hours.
 *
 * @param {number} seconds
 * @return {{ value: number, unit: string }}
 */
export function secondsToDisplay(seconds) {
    if (seconds >= SECONDS_PER_DAY && seconds % SECONDS_PER_DAY === 0) {
        return { value: seconds / SECONDS_PER_DAY, unit: 'days' };
    }
    return { value: Math.round(seconds / SECONDS_PER_HOUR), unit: 'hours' };
}

/**
 * Express a number of seconds in a specific unit (for unit switching).
 *
 * @param {number} seconds
 * @param {string} unit 'hours' | 'days'
 * @return {{ value: number, unit: string }}
 */
export function secondsInUnit(seconds, unit) {
    const multiplier = unit === 'days' ? SECONDS_PER_DAY : SECONDS_PER_HOUR;
    return { value: Math.round(seconds / multiplier), unit };
}

/**
 * Clamp a raw seconds value into the allowed [MIN, MAX] range.
 *
 * @param {number} seconds
 * @return {number}
 */
export function clampRetryAfter(seconds) {
    const n = Number(seconds);

    if (Number.isNaN(n)) {
        return MIN_RETRY_AFTER;
    }

    /* Infinity clamps to MAX, -Infinity to MIN via the min/max sandwich. */
    const r = Math.round(n);

    return Math.min(MAX_RETRY_AFTER, Math.max(MIN_RETRY_AFTER, r));
}

/**
 * Convert a value+unit pair to seconds, clamped to the allowed range.
 *
 * @param {number|string} value
 * @param {string} unit 'hours' | 'days'
 * @return {number} seconds
 */
export function valueUnitToSeconds(value, unit) {
    const num = parseInt(value, 10);
    if (isNaN(num)) {
        return MIN_RETRY_AFTER;
    }
    const multiplier = unit === 'days' ? SECONDS_PER_DAY : SECONDS_PER_HOUR;
    return clampRetryAfter(num * multiplier);
}