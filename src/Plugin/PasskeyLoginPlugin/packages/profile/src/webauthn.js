function encode( buffer ) {
	return btoa( String.fromCharCode( ...new Uint8Array( buffer ) ) )
		.replaceAll( '+', '-' )
		.replaceAll( '/', '_' )
		.replace( /=+$/, '' );
}

function decode( text ) {
	const binary = atob( text.replaceAll( '-', '+' ).replaceAll( '_', '/' ) );

	return Uint8Array.from( binary, ( character ) => character.charCodeAt( 0 ) );
}

/**
 * Asks the authenticator for a new passkey.
 *
 * @param {Object} options Creation options of the server, with the binary values in base64url.
 * @return {Promise<Object>} What the server verifies, with the binary values in base64url.
 */
export async function createPasskey( { challengeKey, ...options } ) {
	const { id, rawId, type, response } = await navigator.credentials.create( {
		publicKey: {
			...options,
			challenge: decode( options.challenge ),
			user: { ...options.user, id: decode( options.user.id ) },
			excludeCredentials: options.excludeCredentials?.map(
				( credential ) => ( {
					...credential,
					id: decode( credential.id ),
				} )
			),
		},
	} );

	return {
		id,
		rawId: encode( rawId ),
		type,
		challengeKey,
		response: {
			attestationObject: encode( response.attestationObject ),
			clientDataJSON: encode( response.clientDataJSON ),
			transports: response.getTransports?.(),
		},
	};
}
