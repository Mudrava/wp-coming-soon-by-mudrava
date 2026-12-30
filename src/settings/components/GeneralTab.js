/**
 * Settings – General Tab
 *
 * Controls for enabling Coming Soon mode, SEO fields (page title,
 * meta description), Retry-After header (human-friendly hours/days),
 * and optional launch date with toggle.
 *
 * Retry-After math lives in src/shared/retry-utils (unit-tested); launch-date
 * conversions in src/shared/countdown-utils.
 *
 * @package Mudrava\ComingSoon
 * @since 1.0.0
 */

import { __ } from '@wordpress/i18n';
import {
    PanelBody,
    PanelRow,
    ToggleControl,
    TextControl,
    TextareaControl,
    SelectControl,
    Button,
} from '@wordpress/components';
import { useState, useMemo, useEffect } from '@wordpress/element';
import { isoToLocalValue, localValueToIso } from '../../shared/countdown-utils';
import {
    secondsToDisplay,
    secondsInUnit,
    valueUnitToSeconds,
    clampRetryAfter,
    SECONDS_PER_DAY,
} from '../../shared/retry-utils';

export default function GeneralTab({ settings, updateSetting }) {
    const initialDisplay = useMemo(
        () => secondsToDisplay(settings.retry_after || SECONDS_PER_DAY),
        [] /* initialize once from the loaded value */
    );

    const [retryValue, setRetryValue] = useState(String(initialDisplay.value));
    const [retryUnit, setRetryUnit] = useState(initialDisplay.unit);

    /**
     * Resync the displayed value/unit when the server returns a different
     * retry_after than what the inputs currently represent (e.g. clamped on
     * save). Avoids fighting the user while typing: only resyncs when the
     * stored seconds no longer match the current value×unit.
     */
    useEffect(() => {
        const currentSeconds = valueUnitToSeconds(retryValue, retryUnit);

        if (currentSeconds !== settings.retry_after) {
            const next = secondsToDisplay(settings.retry_after || SECONDS_PER_DAY);
            setRetryValue(String(next.value));
            setRetryUnit(next.unit);
        }
    }, [settings.retry_after]); /* eslint-disable-line react-hooks/exhaustive-deps */

    /**
     * Update retry_after (seconds) when the numeric value changes.
     */
    const handleValueChange = (newValue) => {
        setRetryValue(newValue);
        const num = parseInt(newValue, 10);
        if (isNaN(num) || num < 1) {
            return;
        }
        updateSetting('retry_after', valueUnitToSeconds(newValue, retryUnit));
    };

    /**
     * Switching units preserves the underlying seconds and re-expresses the
     * number in the new unit (24 hours -> 1 day), instead of silently keeping
     * the same number under a different unit.
     */
    const handleUnitChange = (newUnit) => {
        const currentSeconds = valueUnitToSeconds(retryValue, retryUnit);

        setRetryUnit(newUnit);

        const next = secondsInUnit(currentSeconds, newUnit);
        setRetryValue(String(next.value));

        updateSetting('retry_after', clampRetryAfter(currentSeconds));
    };

    return (
        <div className="mudrava-cs-settings__tab-content">
            <PanelBody title={__('Coming Soon Mode', 'wp-coming-soon-by-mudrava')}>
                <PanelRow>
                    <ToggleControl
                        label={__('Enable Coming Soon Mode', 'wp-coming-soon-by-mudrava')}
                        help={
                            settings.enabled
                                ? __('Your site is currently showing the Coming Soon page.', 'wp-coming-soon-by-mudrava')
                                : __('Your site is publicly accessible.', 'wp-coming-soon-by-mudrava')
                        }
                        checked={!!settings.enabled}
                        onChange={(val) => updateSetting('enabled', val)}
                    />
                </PanelRow>
            </PanelBody>

            <PanelBody title={__('SEO', 'wp-coming-soon-by-mudrava')} initialOpen={false}>
                <TextControl
                    label={__('Page Title', 'wp-coming-soon-by-mudrava')}
                    value={settings.page_title || ''}
                    onChange={(val) => updateSetting('page_title', val)}
                />
                <TextareaControl
                    label={__('Meta Description', 'wp-coming-soon-by-mudrava')}
                    value={settings.meta_description || ''}
                    onChange={(val) => updateSetting('meta_description', val)}
                    rows={3}
                />
            </PanelBody>

            <PanelBody title={__('Retry-After Header', 'wp-coming-soon-by-mudrava')} initialOpen={false}>
                <p className="components-base-control__help" style={{ marginTop: 0 }}>
                    {__('Tells search engines when to retry indexing. Sent with the 503 status code.', 'wp-coming-soon-by-mudrava')}
                </p>
                <div className="mudrava-cs-settings__retry-row">
                    <TextControl
                        type="number"
                        min="1"
                        value={retryValue}
                        onChange={handleValueChange}
                    />
                    <SelectControl
                        value={retryUnit}
                        options={[
                            { label: __('Hours', 'wp-coming-soon-by-mudrava'), value: 'hours' },
                            { label: __('Days', 'wp-coming-soon-by-mudrava'), value: 'days' },
                        ]}
                        onChange={handleUnitChange}
                    />
                </div>
            </PanelBody>

            <PanelBody title={__('Launch Date', 'wp-coming-soon-by-mudrava')} initialOpen={false}>
                <PanelRow>
                    <ToggleControl
                        label={__('Use Launch Date', 'wp-coming-soon-by-mudrava')}
                        help={__('When enabled, Coming Soon mode will automatically deactivate after the launch date passes.', 'wp-coming-soon-by-mudrava')}
                        checked={!!settings.use_launch_date}
                        onChange={(val) => updateSetting('use_launch_date', val)}
                    />
                </PanelRow>

                {settings.use_launch_date && (
                    <div className="mudrava-cs-settings__launch-date">
                        <TextControl
                            label={__('Launch Date & Time', 'wp-coming-soon-by-mudrava')}
                            type="datetime-local"
                            value={isoToLocalValue(settings.launch_date)}
                            onChange={(val) => updateSetting('launch_date', localValueToIso(val))}
                        />
                        {settings.launch_date && (
                            <Button
                                variant="link"
                                isDestructive
                                onClick={() => updateSetting('launch_date', '')}
                            >
                                {__('Clear date', 'wp-coming-soon-by-mudrava')}
                            </Button>
                        )}
                    </div>
                )}
            </PanelBody>
        </div>
    );
}