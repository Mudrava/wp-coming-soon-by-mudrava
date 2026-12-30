/**
 * Settings App – Root Component
 *
 * Manages plugin settings state, REST API communication, and renders
 * a tabbed interface with General, Access, and Advanced panels.
 *
 * @package Mudrava\ComingSoon
 * @since 1.0.0
 */

import { useState, useEffect, useCallback, useRef } from '@wordpress/element';
import { TabPanel, Button, Snackbar } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

import GeneralTab from './components/GeneralTab';
import AccessTab from './components/AccessTab';
import AdvancedTab from './components/AdvancedTab';

const config = window.mudravaComingSoon || {};

/* REST path for settings, derived from the localized root (no hardcoding). */
const SETTINGS_PATH = (config.restUrl || '/wp-json/mudrava/coming-soon/v1/') + 'settings';

const TABS = [
    {
        name: 'general',
        title: __('General', 'wp-coming-soon-by-mudrava'),
        className: 'mudrava-cs-tab',
    },
    {
        name: 'access',
        title: __('Access', 'wp-coming-soon-by-mudrava'),
        className: 'mudrava-cs-tab',
    },
    {
        name: 'advanced',
        title: __('Advanced', 'wp-coming-soon-by-mudrava'),
        className: 'mudrava-cs-tab',
    },
];

export default function App() {
    const [settings, setSettings] = useState(null);
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState(null);
    const [loadError, setLoadError] = useState(null);
    const [reloadKey, setReloadKey] = useState(0);

    /* Baseline snapshot of the last loaded/saved settings, used to detect
     * unsaved changes for the beforeunload guard. */
    const baselineRef = useRef(null);

    /* Fetch settings on mount (and on retry via reloadKey). */
    useEffect(() => {
        let cancelled = false;

        apiFetch({ url: SETTINGS_PATH })
            .then((data) => {
                if (cancelled) {
                    return;
                }
                setSettings(data);
                baselineRef.current = JSON.stringify(data);
                setLoadError(null);
            })
            .catch((err) => {
                if (cancelled) {
                    return;
                }
                setLoadError(err.message || __('Failed to load settings.', 'wp-coming-soon-by-mudrava'));
            });

        return () => {
            cancelled = true;
        };
    }, [reloadKey]);

    const isDirty =
        settings &&
        baselineRef.current !== null &&
        JSON.stringify(settings) !== baselineRef.current;

    /* Warn before leaving with unsaved changes. */
    useEffect(() => {
        if (!isDirty) {
            return undefined;
        }
        const handler = (e) => {
            e.preventDefault();
            e.returnValue = '';
            return '';
        };
        window.addEventListener('beforeunload', handler);
        return () => window.removeEventListener('beforeunload', handler);
    }, [isDirty]);

    /**
     * Update a single setting value.
     */
    const updateSetting = useCallback((key, value) => {
        setSettings((prev) => ({
            ...prev,
            [key]: value,
        }));
    }, []);

    /**
     * Save settings via REST API.
     */
    const handleSave = useCallback(async () => {
        if (!settings) {
            return;
        }

        setSaving(true);
        setNotice(null);

        try {
            const updated = await apiFetch({
                url: SETTINGS_PATH,
                method: 'POST',
                data: settings,
            });

            setSettings(updated);
            baselineRef.current = JSON.stringify(updated);
            setNotice({
                status: 'success',
                content: __('Settings saved.', 'wp-coming-soon-by-mudrava'),
            });
        } catch (err) {
            setNotice({
                status: 'error',
                content: err.message || __('Failed to save settings.', 'wp-coming-soon-by-mudrava'),
            });
        } finally {
            setSaving(false);
        }
    }, [settings]);

    /* Load-error state: show a clear message + retry instead of an eternal
     * "Loading…" (the previous early-return hid the error Snackbar). */
    if (loadError) {
        return (
            <div className="mudrava-cs-settings">
                <div className="mudrava-cs-settings__error" role="alert">
                    <p>{loadError}</p>
                    <Button
                        variant="secondary"
                        onClick={() => setReloadKey((k) => k + 1)}
                    >
                        {__('Retry', 'wp-coming-soon-by-mudrava')}
                    </Button>
                </div>
            </div>
        );
    }

    if (!settings) {
        return (
            <div className="mudrava-cs-settings">
                <p>{__('Loading…', 'wp-coming-soon-by-mudrava')}</p>
            </div>
        );
    }

    const { editPageUrl, version } = config;

    return (
        <div className="mudrava-cs-settings">
            <div className="mudrava-cs-settings__header">
                <div className="mudrava-cs-settings__header-left">
                    <h1>{__('Coming Soon by Mudrava', 'wp-coming-soon-by-mudrava')}</h1>
                    {version && (
                        <span className="mudrava-cs-settings__version">v{version}</span>
                    )}
                </div>
                <div className="mudrava-cs-settings__header-right">
                    {isDirty && (
                        <span className="mudrava-cs-settings__dirty" aria-live="polite">
                            {__('Unsaved changes', 'wp-coming-soon-by-mudrava')}
                        </span>
                    )}
                    {editPageUrl && (
                        <Button
                            href={editPageUrl}
                            variant="secondary"
                            target="_blank"
                        >
                            {__('Edit Page Content', 'wp-coming-soon-by-mudrava')}
                        </Button>
                    )}
                    <Button
                        variant="primary"
                        onClick={handleSave}
                        isBusy={saving}
                        disabled={saving}
                    >
                        {saving
                            ? __('Saving…', 'wp-coming-soon-by-mudrava')
                            : __('Save Settings', 'wp-coming-soon-by-mudrava')}
                    </Button>
                </div>
            </div>

            <TabPanel tabs={TABS}>
                {(tab) => {
                    switch (tab.name) {
                        case 'general':
                            return (
                                <GeneralTab
                                    settings={settings}
                                    updateSetting={updateSetting}
                                />
                            );
                        case 'access':
                            return (
                                <AccessTab
                                    settings={settings}
                                    updateSetting={updateSetting}
                                />
                            );
                        case 'advanced':
                            return (
                                <AdvancedTab
                                    settings={settings}
                                    updateSetting={updateSetting}
                                />
                            );
                        default:
                            return null;
                    }
                }}
            </TabPanel>

            {notice && (
                <Snackbar
                    status={notice.status}
                    onRemove={() => setNotice(null)}
                    isDismissible
                >
                    {notice.content}
                </Snackbar>
            )}
        </div>
    );
}