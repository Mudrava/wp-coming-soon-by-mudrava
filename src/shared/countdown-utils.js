/**
 * Shared countdown time utilities.
 *
 * Single source of truth for the time math and ISO<->local conversions used by
 * both the block editor (edit.js) and the frontend view script (view.js), so
 * the logic lives in one tested place instead of being duplicated.
 *
 * @package Mudrava\ComingSoon
 * @since 1.1.0
 */

/**
 * Pad a number with a leading zero (minimum width 2).
 *
 * @param {number} n Number to pad.
 * @return {string} Padded string.
 */
export function padZero(n) {
    return String(n).padStart(2, '0');
}

/**
 * Calculate the remaining time until a target date.
 *
 * Returns null when the target is missing, invalid (unparseable / NaN), or
 * already in the past. The NaN guard prevents "NaN" from being rendered when a
 * malformed targetDate is stored.
 *
 * @param {string} targetDate ISO date string (or naive datetime).
 * @return {{days:number,hours:number,minutes:number,seconds:number}|null}
 */
export function getTimeRemaining(targetDate) {
    if (!targetDate) {
        return null;
    }

    const target = new Date(targetDate).getTime();

    if (Number.isNaN(target)) {
        return null;
    }

    const total = target - Date.now();

    if (total <= 0) {
        return null;
    }

    return {
        days: Math.floor(total / (1000 * 60 * 60 * 24)),
        hours: Math.floor((total / (1000 * 60 * 60)) % 24),
        minutes: Math.floor((total / (1000 * 60)) % 60),
        seconds: Math.floor((total / 1000) % 60),
    };
}

/**
 * Convert an ISO 8601 instant to a value suitable for
 * <input type="datetime-local">, which expects LOCAL wall-clock time
 * (YYYY-MM-DDTHH:mm) with no timezone designator.
 *
 * A naive input (no Z/offset) is parsed by the JS engine as local time and
 * returned unchanged in effect, which keeps legacy stored values stable.
 *
 * @param {string} iso ISO date string (with Z or offset) or naive datetime.
 * @return {string} Local datetime-local value, or '' if invalid/empty.
 */
export function isoToLocalValue(iso) {
    if (!iso) {
        return '';
    }

    const d = new Date(iso);

    if (Number.isNaN(d.getTime())) {
        return '';
    }

    const pad = (n) => String(n).padStart(2, '0');

    return (
        `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}` +
        `T${pad(d.getHours())}:${pad(d.getMinutes())}`
    );
}

/**
 * Convert a <input type="datetime-local"> value (local wall-clock, no zone)
 * into an ISO 8601 UTC instant string.
 *
 * @param {string} localValue datetime-local value (YYYY-MM-DDTHH:mm[:ss]).
 * @return {string} ISO UTC string, or '' if invalid/empty.
 */
export function localValueToIso(localValue) {
    if (!localValue) {
        return '';
    }

    const d = new Date(localValue);

    if (Number.isNaN(d.getTime())) {
        return '';
    }

    return d.toISOString();
}