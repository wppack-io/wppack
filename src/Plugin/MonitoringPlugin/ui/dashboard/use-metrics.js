import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';

/**
 * Loads the metrics of a period. The previous ones stay available meanwhile.
 *
 * @param {number} period Number of hours.
 */
export function useMetrics( period ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ isLoading, setIsLoading ] = useState( true );
	const lastRequest = useRef( 0 );

	const load = useCallback(
		async ( isForced ) => {
			const request = ++lastRequest.current;
			setIsLoading( true );

			try {
				const next = await apiFetch(
					isForced
						? {
								path: `/wppack/v1/monitoring/refresh?period=${ period }`,
								method: 'POST',
						  }
						: {
								path: `/wppack/v1/monitoring/metrics?period=${ period }`,
						  }
				);

				// A slow answer for another period must not replace this one.
				if ( request === lastRequest.current ) {
					setData( next );
					setError( null );
				}
			} catch ( reason ) {
				if ( request === lastRequest.current ) {
					setError( reason );
				}
			} finally {
				if ( request === lastRequest.current ) {
					setIsLoading( false );
				}
			}
		},
		[ period ]
	);

	useEffect( () => {
		load( false );
	}, [ load ] );

	return { data, error, isLoading, refresh: () => load( true ) };
}

/**
 * Two providers made from the same template have the same metric ids.
 *
 * @param {Object[]} results
 * @param {string}   providerId
 * @return {Map} Results of the provider keyed by metric id.
 */
export const getProviderResults = ( results, providerId ) =>
	new Map(
		results
			.filter( ( { group } ) => group === providerId )
			.map( ( result ) => [ result.sourceId, result ] )
	);
