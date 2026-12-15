import { __ } from '@wordpress/i18n';

/**
 * Translates a text that PHP declares, such as the label of a metric.
 *
 * bin/translations collects those texts from the bridge packages, as no tool
 * can find them here.
 *
 * @param {string} text English text, or one that a user entered.
 * @return {string} The translation, if there is one.
 */
export const translate = ( text ) =>
	// eslint-disable-next-line @wordpress/i18n-no-variables
	text && __( text, 'wppack-monitoring' );
