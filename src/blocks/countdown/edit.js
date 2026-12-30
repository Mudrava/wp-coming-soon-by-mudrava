/**
 * Countdown Block – Editor Component
 *
 * Provides a live preview of the countdown timer in the block editor with
 * controls for configuring the target date, visible units, labels, and
 * the expired message.
 *
 * Time math and ISO<->local conversions are shared with the frontend view
 * script via src/shared/countdown-utils so editor preview and live countdown
 * never diverge.
 *
 * @package Mudrava\ComingSoon
 * @since 1.0.0
 */

import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
    PanelBody,
    ToggleControl,
    TextControl,
} from '@wordpress/components';
import { useState, useEffect } from '@wordpress/element';
import {
    getTimeRemaining,
    padZero,
    isoToLocalValue,
    localValueToIso,
} from '../../shared/countdown-utils';

export default function Edit({ attributes, setAttributes }) {
    const {
        targetDate,
        showDays,
        showHours,
        showMinutes,
        showSeconds,
        labelDays,
        labelHours,
        labelMinutes,
        labelSeconds,
        expiredMessage,
    } = attributes;

    const [remaining, setRemaining] = useState(() => getTimeRemaining(targetDate));

    useEffect(() => {
        if (!targetDate) {
            return undefined;
        }

        const timer = setInterval(() => {
            const next = getTimeRemaining(targetDate);
            setRemaining(next);

            /* Stop ticking once the countdown has expired. */
            if (!next) {
                clearInterval(timer);
            }
        }, 1000);

        return () => clearInterval(timer);
    }, [targetDate]);

    const blockProps = useBlockProps();

    const isExpired = Boolean(targetDate) && !remaining;

    return (
        <>
            <InspectorControls>
                <PanelBody title={__('Countdown Settings', 'wp-coming-soon-by-mudrava')}>
                    <div style={{ marginBottom: '16px' }}>
                        <label
                            htmlFor="mcs-countdown-target"
                            style={{ display: 'block', marginBottom: '8px', fontWeight: 600 }}
                        >
                            {__('Target Date', 'wp-coming-soon-by-mudrava')}
                        </label>
                        <input
                            id="mcs-countdown-target"
                            type="datetime-local"
                            value={isoToLocalValue(targetDate)}
                            onChange={(e) => {
                                setAttributes({ targetDate: localValueToIso(e.target.value) });
                            }}
                            style={{ width: '100%', maxWidth: '280px' }}
                        />
                    </div>
                </PanelBody>
                <PanelBody title={__('Visible Units', 'wp-coming-soon-by-mudrava')} initialOpen={false}>
                    <ToggleControl
                        label={__('Show Days', 'wp-coming-soon-by-mudrava')}
                        checked={showDays}
                        onChange={(val) => setAttributes({ showDays: val })}
                    />
                    <ToggleControl
                        label={__('Show Hours', 'wp-coming-soon-by-mudrava')}
                        checked={showHours}
                        onChange={(val) => setAttributes({ showHours: val })}
                    />
                    <ToggleControl
                        label={__('Show Minutes', 'wp-coming-soon-by-mudrava')}
                        checked={showMinutes}
                        onChange={(val) => setAttributes({ showMinutes: val })}
                    />
                    <ToggleControl
                        label={__('Show Seconds', 'wp-coming-soon-by-mudrava')}
                        checked={showSeconds}
                        onChange={(val) => setAttributes({ showSeconds: val })}
                    />
                </PanelBody>
                <PanelBody title={__('Labels', 'wp-coming-soon-by-mudrava')} initialOpen={false}>
                    <TextControl
                        label={__('Days Label', 'wp-coming-soon-by-mudrava')}
                        value={labelDays}
                        onChange={(val) => setAttributes({ labelDays: val })}
                    />
                    <TextControl
                        label={__('Hours Label', 'wp-coming-soon-by-mudrava')}
                        value={labelHours}
                        onChange={(val) => setAttributes({ labelHours: val })}
                    />
                    <TextControl
                        label={__('Minutes Label', 'wp-coming-soon-by-mudrava')}
                        value={labelMinutes}
                        onChange={(val) => setAttributes({ labelMinutes: val })}
                    />
                    <TextControl
                        label={__('Seconds Label', 'wp-coming-soon-by-mudrava')}
                        value={labelSeconds}
                        onChange={(val) => setAttributes({ labelSeconds: val })}
                    />
                </PanelBody>
                <PanelBody title={__('Expired State', 'wp-coming-soon-by-mudrava')} initialOpen={false}>
                    <TextControl
                        label={__('Expired Message', 'wp-coming-soon-by-mudrava')}
                        value={expiredMessage}
                        onChange={(val) => setAttributes({ expiredMessage: val })}
                    />
                </PanelBody>
            </InspectorControls>

            <div {...blockProps}>
                {!targetDate && (
                    <p className="wp-block-mudrava-countdown__placeholder">
                        {__('Set a target date in the block settings →', 'wp-coming-soon-by-mudrava')}
                    </p>
                )}

                {isExpired && (
                    <p className="wp-block-mudrava-countdown__expired">
                        {expiredMessage}
                    </p>
                )}

                {remaining && (
                    <div
                        className="wp-block-mudrava-countdown__grid"
                        role="timer"
                        aria-live="off"
                    >
                        {showDays && (
                            <div className="wp-block-mudrava-countdown__unit">
                                <span className="wp-block-mudrava-countdown__number">
                                    {padZero(remaining.days)}
                                </span>
                                <span className="wp-block-mudrava-countdown__label">
                                    {labelDays}
                                </span>
                            </div>
                        )}
                        {showHours && (
                            <div className="wp-block-mudrava-countdown__unit">
                                <span className="wp-block-mudrava-countdown__number">
                                    {padZero(remaining.hours)}
                                </span>
                                <span className="wp-block-mudrava-countdown__label">
                                    {labelHours}
                                </span>
                            </div>
                        )}
                        {showMinutes && (
                            <div className="wp-block-mudrava-countdown__unit">
                                <span className="wp-block-mudrava-countdown__number">
                                    {padZero(remaining.minutes)}
                                </span>
                                <span className="wp-block-mudrava-countdown__label">
                                    {labelMinutes}
                                </span>
                            </div>
                        )}
                        {showSeconds && (
                            <div className="wp-block-mudrava-countdown__unit">
                                <span className="wp-block-mudrava-countdown__number">
                                    {padZero(remaining.seconds)}
                                </span>
                                <span className="wp-block-mudrava-countdown__label">
                                    {labelSeconds}
                                </span>
                            </div>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}