/** The language of the admin screen, which may differ from that of the browser. */
const LOCALE = document.documentElement.lang || undefined;

const BYTES = [ 'B', 'KB', 'MB', 'GB', 'TB' ];

/** Units that are printed as they are, with the number of decimals. */
const UNITS = {
	Percent: { unit: '%', digits: 1 },
	Milliseconds: { unit: 'ms', digits: 0 },
	Seconds: { unit: 's', digits: 3 },
};

/** Between 1,024 raised to which power the value is. */
export const getByteScale = ( value ) =>
	value >= 1
		? Math.min(
				BYTES.length - 1,
				Math.floor( Math.log2( value ) / 10 )
		  )
		: 0;

/**
 * Splits a value into the number and the unit to print.
 *
 * @param {number} value
 * @param {string} unit   Unit of the metric, such as "Bytes".
 * @param {number} digits Maximum number of decimals.
 * @return {{number: string, unit: string}} Parts to print.
 */
export function splitValue( value, unit, digits = UNITS[ unit ]?.digits ?? 1 ) {
	const print = ( number, options ) =>
		number.toLocaleString( LOCALE, {
			maximumFractionDigits: digits,
			...options,
		} );

	if ( unit === 'Bytes' ) {
		const scale = getByteScale( value );

		return { number: print( value / 1024 ** scale ), unit: BYTES[ scale ] };
	}

	if ( UNITS[ unit ] ) {
		return { number: print( value ), unit: UNITS[ unit ].unit };
	}

	return {
		number: print( value, value >= 10000 && { notation: 'compact' } ),
		unit: '',
	};
}

export function formatValue( value, unit, digits ) {
	const { number, unit: suffix } = splitValue( value, unit, digits );

	return suffix === '%' ? number + suffix : `${ number } ${ suffix }`.trim();
}

export const formatTime = ( time, options ) =>
	new Date( time ).toLocaleString( LOCALE, {
		month: 'short',
		day: 'numeric',
		hour: '2-digit',
		minute: '2-digit',
		...options,
	} );
