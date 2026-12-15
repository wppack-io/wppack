import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import fastDeepEqual from 'fast-deep-equal/es6';
import { mergeEdits } from './merge-edits';

const identity = ( value ) => value;

/**
 * The message of a failed request, if it is fit for display: that of a PHP
 * fatal error is the HTML of a page.
 *
 * @param {Object} error What apiFetch() rejected with.
 * @return {string|undefined} The message.
 */
export const describe = ( error ) =>
	error?.code === 'internal_server_error'
		? undefined
		: error?.message ?? error?.error;

/**
 * Loads, edits and saves the settings behind a REST endpoint that answers
 * GET and POST with the same representation.
 *
 * `parse`, `serialize` and `normalize` have to be stable (defined outside the component).
 *
 * @param {Object}   options
 * @param {string}   options.path       REST path.
 * @param {string}   options.textDomain Text domain of the plugin.
 * @param {Function} options.parse      Turns a response into the edited item.
 * @param {Function} options.serialize  Turns the edited item into the request body; also receives the last response.
 * @param {Function} options.normalize  Adjusts the item after an edit, given the new one, the previous one and the last response.
 */
export function useSettings( {
	path,
	textDomain,
	parse = identity,
	serialize = identity,
	normalize = identity,
} ) {
	const [ response, setResponse ] = useState( null );
	const [ data, setData ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ isSaving, setIsSaving ] = useState( false );

	const saved = useMemo(
		() => ( response ? parse( response ) : null ),
		[ response, parse ]
	);

	const receive = useCallback(
		( next ) => {
			setResponse( next );
			setData( parse( next ) );
		},
		[ parse ]
	);

	useEffect( () => {
		let isCurrent = true;

		apiFetch( { path } )
			.then( ( next ) => isCurrent && receive( next ) )
			.catch(
				( error ) =>
					isCurrent &&
					setNotice( {
						intent: 'error',
						title: __( 'Failed to load settings.', textDomain ),
						description: describe( error ),
					} )
			)
			.finally( () => isCurrent && setIsLoading( false ) );

		return () => {
			isCurrent = false;
		};
	}, [ path, receive, textDomain ] );

	const edit = useCallback(
		( edits ) =>
			setData( ( current ) =>
				normalize( mergeEdits( current, edits ), current, response )
			),
		[ normalize, response ]
	);

	const save = useCallback( async () => {
		setIsSaving( true );
		setNotice( null );

		try {
			receive(
				await apiFetch( {
					path,
					method: 'POST',
					data: serialize( data, response ),
				} )
			);
			setNotice( {
				intent: 'success',
				title: __( 'Settings saved.', textDomain ),
			} );
		} catch ( error ) {
			setNotice( {
				intent: 'error',
				title: __( 'Failed to save settings.', textDomain ),
				description: describe( error ),
			} );
		} finally {
			setIsSaving( false );
		}
	}, [ data, path, receive, response, serialize, textDomain ] );

	return {
		textDomain,
		response,
		setResponse,
		data,
		edit,
		save,
		notice,
		setNotice,
		isLoading,
		isSaving,
		isDirty: ! fastDeepEqual( data, saved ),
	};
}
