/**
 * Settings App – Entry Point
 *
 * Mounts the React settings application into the DOM container
 * rendered by the admin page callback.
 *
 * Wires an X-WP-Nonce middleware into api-fetch so cookie-authenticated REST
 * requests are authorized (the plugin localizes the nonce but it must be
 * attached to requests explicitly).
 *
 * @package Mudrava\ComingSoon
 * @since 1.0.0
 */

import { createRoot } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import App from './App';
import './style.scss';

const config = window.mudravaComingSoon || {};

/*
 * Attach the REST nonce to every api-fetch request. Cookie authentication in
 * WordPress requires a valid X-WP-Nonce header; without it the settings POST
 * would be rejected with 403 rest_forbidden. A plain middleware is used (rather
 * than relying on a global wpApiSettings) so the plugin's own localized nonce
 * is authoritative.
 */
if (config.nonce) {
    apiFetch.use((options, next) => {
        options.headers = options.headers || {};
        options.headers['X-WP-Nonce'] = config.nonce;
        return next(options);
    });
}

const root = document.getElementById('mudrava-coming-soon-root');

if (root) {
    createRoot(root).render(<App />);
}