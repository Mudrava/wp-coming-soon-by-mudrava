/**
 * Countdown Block – View Script
 *
 * Vanilla JS that hydrates static countdown blocks on the frontend.
 * Reads configuration from data attributes and runs a 1-second interval
 * timer. Dispatches a custom 'mudrava-countdown-expired' event when
 * the countdown reaches zero.
 *
 * Security note: the expired message is inserted via textContent (never
 * innerHTML), so a malicious block attribute cannot inject HTML/JS.
 *
 * @package Mudrava\ComingSoon
 * @since 1.0.0
 */

import { getTimeRemaining, padZero } from '../../shared/countdown-utils';

/**
 * Initialize a single countdown block element.
 *
 * @param {HTMLElement} el Block root element.
 */
function initCountdown(el) {
    var targetDate = el.getAttribute('data-target-date');

    if (!targetDate) {
        return;
    }

    var expiredMessage = el.getAttribute('data-expired-message') || 'We have launched!';
    var units = el.querySelectorAll('.wp-block-mudrava-countdown__unit');

    /**
     * Replace the countdown markup with the expired message using safe DOM
     * APIs (textContent) — no HTML parsing of the attribute value.
     */
    function showExpired() {
        var p = document.createElement('p');
        p.className = 'wp-block-mudrava-countdown__expired';
        p.textContent = expiredMessage;

        while (el.firstChild) {
            el.removeChild(el.firstChild);
        }
        el.appendChild(p);
    }

    function tick() {
        var remaining = getTimeRemaining(targetDate);

        if (!remaining) {
            /* Countdown expired (or target invalid/missing). */
            showExpired();

            el.dispatchEvent(new CustomEvent('mudrava-countdown-expired', {
                bubbles: true,
                detail: { targetDate: targetDate },
            }));

            return false;
        }

        units.forEach(function (unit) {
            var type = unit.getAttribute('data-unit');
            var numberEl = unit.querySelector('.wp-block-mudrava-countdown__number');

            if (numberEl && remaining[type] !== undefined) {
                numberEl.textContent = padZero(remaining[type]);
            }
        });

        return true;
    }

    /* Initial tick. */
    if (tick()) {
        var timer = setInterval(function () {
            if (!tick()) {
                clearInterval(timer);
            }
        }, 1000);
    }
}

/* Initialize all countdown blocks on the page. */
function init() {
    var blocks = document.querySelectorAll('.wp-block-mudrava-countdown');

    blocks.forEach(function (block) {
        initCountdown(block);
    });
}

/* Run when DOM is ready. */
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}