import apiFetch from '@wordpress/api-fetch';
import { useState } from '@wordpress/element';
import { Button } from '@wordpress/ui';
import { describe } from './use-settings';

/**
 * A button of the page header that sends a request and reports the result
 * as the notice of the page.
 *
 * @param {Object}   props
 * @param {Object}   props.settings  The return value of useSettings().
 * @param {Object}   props.request   Options of apiFetch().
 * @param {Function} props.onSuccess Receives the response and returns the notice to show, if any.
 * @param {string}   props.failure   Title of the notice when the request fails.
 * @param {boolean}  props.disabled
 * @param {string}   props.children  Label.
 */
export function RequestButton( {
	settings,
	request,
	onSuccess,
	failure,
	disabled,
	children,
} ) {
	const [ isBusy, setIsBusy ] = useState( false );
	const { setNotice } = settings;

	const send = async () => {
		setIsBusy( true );
		setNotice( null );

		try {
			setNotice( ( await onSuccess( await apiFetch( request ) ) ) ?? null );
		} catch ( error ) {
			setNotice( {
				intent: 'error',
				title: failure,
				description: describe( error ),
			} );
		} finally {
			setIsBusy( false );
		}
	};

	return (
		<Button
			variant="outline"
			tone="neutral"
			size="compact"
			onClick={ send }
			loading={ isBusy }
			loadingAnnouncement={ children }
			disabled={ disabled }
		>
			{ children }
		</Button>
	);
}
