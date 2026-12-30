/**
 * Settings – Access Tab
 *
 * Controls for bypass roles, IP whitelist, proxy-header trust, and preview
 * link management (token regenerated server-side).
 *
 * @package Mudrava\ComingSoon
 * @since 1.0.0
 */

import { __ } from '@wordpress/i18n';
import {
    PanelBody,
    PanelRow,
    CheckboxControl,
    ToggleControl,
    TextControl,
    Button,
} from '@wordpress/components';
import { useState, useMemo, useCallback, useEffect, useRef } from '@wordpress/element';
import { FormTokenField } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

const config = window.mudravaComingSoon || {};
const SETTINGS_PATH = (config.restUrl || '/wp-json/mudrava/coming-soon/v1/') + 'settings';

export default function AccessTab({ settings, updateSetting }) {
    const { roles = {} } = config;
    const { previewUrl = '' } = config;

    const [copied, setCopied] = useState(false);
    const [regenerating, setRegenerating] = useState(false);
    const [regenError, setRegenError] = useState(null);
    const copyTimerRef = useRef(null);

    const bypassRoles = settings.bypass_roles || [];

    /* Clear any pending "copied" reset timer on unmount. */
    useEffect(() => () => {
        if (copyTimerRef.current) {
            clearTimeout(copyTimerRef.current);
        }
    }, []);

    /**
     * Build the full preview URL dynamically so it always reflects the
     * current token value (including after regeneration).
     */
    const currentPreviewUrl = useMemo(() => {
        const token = settings.preview_token || '';
        if (!token) return '';
        try {
            const url = new URL(previewUrl || window.location.origin);
            url.searchParams.set('mudrava_preview', token);
            return url.toString();
        } catch {
            return previewUrl;
        }
    }, [settings.preview_token, previewUrl]);

    const handleRoleToggle = (role, checked) => {
        const updated = checked
            ? [...bypassRoles, role]
            : bypassRoles.filter((r) => r !== role);
        updateSetting('bypass_roles', updated);
    };

    const markCopied = useCallback(() => {
        setCopied(true);
        if (copyTimerRef.current) {
            clearTimeout(copyTimerRef.current);
        }
        copyTimerRef.current = setTimeout(() => setCopied(false), 2000);
    }, []);

    const fallbackCopy = useCallback((text) => {
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        try {
            document.execCommand('copy');
            markCopied();
        } catch {
            /* Silent fail — unlikely in admin context. */
        }
        document.body.removeChild(textarea);
    }, [markCopied]);

    const handleCopyPreview = useCallback(() => {
        if (!currentPreviewUrl) return;

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(currentPreviewUrl).then(markCopied).catch(() => {
                fallbackCopy(currentPreviewUrl);
            });
        } else {
            fallbackCopy(currentPreviewUrl);
        }
    }, [currentPreviewUrl, markCopied, fallbackCopy]);

    /**
     * Regenerate the preview token SERVER-SIDE. Access tokens must never be
     * generated in the browser (Math.random is not cryptographically secure).
     * The server mints a fresh CSPRNG token and returns the updated settings.
     */
    const handleRegenerateToken = async () => {
        setRegenerating(true);
        setRegenError(null);
        try {
            const data = await apiFetch({
                url: SETTINGS_PATH,
                method: 'POST',
                data: { regenerate_preview_token: true },
            });
            if (data && data.preview_token) {
                updateSetting('preview_token', data.preview_token);
            }
        } catch (err) {
            setRegenError(err.message || __('Failed to regenerate token.', 'wp-coming-soon-by-mudrava'));
        } finally {
            setRegenerating(false);
        }
    };

    return (
        <div className="mudrava-cs-settings__tab-content">
            <PanelBody title={__('Bypass Roles', 'wp-coming-soon-by-mudrava')}>
                <p className="components-base-control__help" style={{ marginTop: 0 }}>
                    {__('Logged-in users with these roles can bypass the Coming Soon page.', 'wp-coming-soon-by-mudrava')}
                </p>
                {Object.entries(roles).map(([slug, name]) => (
                    <CheckboxControl
                        key={slug}
                        label={name}
                        checked={bypassRoles.includes(slug)}
                        onChange={(checked) => handleRoleToggle(slug, checked)}
                        disabled={slug === 'administrator'}
                    />
                ))}
            </PanelBody>

            <PanelBody title={__('IP Whitelist', 'wp-coming-soon-by-mudrava')} initialOpen={false}>
                <p className="components-base-control__help" style={{ marginTop: 0 }}>
                    {__('Add IP addresses or CIDR ranges that can bypass the Coming Soon page.', 'wp-coming-soon-by-mudrava')}
                </p>
                <FormTokenField
                    value={settings.ip_whitelist || []}
                    onChange={(tokens) => updateSetting('ip_whitelist', tokens)}
                    placeholder={__('Enter IP address…', 'wp-coming-soon-by-mudrava')}
                    tokenizeOnSpace
                />
                <PanelRow>
                    <ToggleControl
                        label={__('Trust proxy / CDN headers', 'wp-coming-soon-by-mudrava')}
                        help={__(
                            'Only enable if this site is behind a trusted reverse proxy or CDN (e.g. Cloudflare) that sets the client IP. When off, the server uses the direct connection IP, which cannot be spoofed.',
                            'wp-coming-soon-by-mudrava'
                        )}
                        checked={!!settings.trust_proxy_headers}
                        onChange={(val) => updateSetting('trust_proxy_headers', val)}
                    />
                </PanelRow>
            </PanelBody>

            <PanelBody title={__('Preview Link', 'wp-coming-soon-by-mudrava')} initialOpen={false}>
                <p className="components-base-control__help" style={{ marginTop: 0 }}>
                    {__('Share this link to let someone preview the site without logging in.', 'wp-coming-soon-by-mudrava')}
                </p>
                <TextControl
                    value={currentPreviewUrl}
                    readOnly
                    label={__('Preview URL', 'wp-coming-soon-by-mudrava')}
                    onFocus={(e) => e.target.select()}
                />
                <div style={{ display: 'flex', gap: '8px', marginTop: '8px', alignItems: 'center' }}>
                    <Button variant="secondary" onClick={handleCopyPreview}>
                        {copied
                            ? __('Copied!', 'wp-coming-soon-by-mudrava')
                            : __('Copy Preview Link', 'wp-coming-soon-by-mudrava')}
                    </Button>
                    <Button
                        variant="tertiary"
                        onClick={handleRegenerateToken}
                        isBusy={regenerating}
                        disabled={regenerating}
                    >
                        {regenerating
                            ? __('Regenerating…', 'wp-coming-soon-by-mudrava')
                            : __('Regenerate', 'wp-coming-soon-by-mudrava')}
                    </Button>
                </div>
                {regenError && (
                    <p className="components-base-control__help" style={{ color: '#b32d2e', marginTop: '8px' }} role="alert">
                        {regenError}
                    </p>
                )}
                <p className="components-base-control__help" style={{ marginTop: '8px' }}>
                    {__('Regenerating invalidates any previously shared preview links.', 'wp-coming-soon-by-mudrava')}
                </p>
            </PanelBody>
        </div>
    );
}