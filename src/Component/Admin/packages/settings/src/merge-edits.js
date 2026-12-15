const isPlainObject = ( value ) =>
	value !== null && typeof value === 'object' && ! Array.isArray( value );

/**
 * Merges the partial item a DataForm reports into the edited item.
 *
 * Objects are merged key by key and everything else, lists included, is
 * replaced. PHP encodes an empty map as `[]`, so a list is turned into an
 * object as soon as a key is written into it.
 *
 * @param {Object} item  The edited item.
 * @param {Object} edits The partial item.
 * @return {Object} The new item.
 */
export function mergeEdits( item, edits ) {
	const next = { ...item };

	for ( const [ key, value ] of Object.entries( edits ) ) {
		next[ key ] = isPlainObject( value )
			? mergeEdits( next[ key ], value )
			: value;
	}

	return next;
}
