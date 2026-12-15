import { getByteScale } from './format';

const HOUR = 60 * 60 * 1000;

const TIME_STEPS = [ 0.25, 1, 3, 6, 24 ];

/**
 * Round ticks from 0 to at least the maximum.
 *
 * @param {number} max
 * @param {string} unit Bytes are divided by powers of 1,024, anything else by powers of 10.
 * @return {number[]} Values of the ticks.
 */
export function getValueTicks( max, unit ) {
	const base = unit === 'Bytes' ? 1024 ** getByteScale( max ) : 1;
	const rough = ( max || 1 ) / base / 4;
	const power = 10 ** Math.floor( Math.log10( rough ) );
	const step =
		[ 1, 2, 2.5, 5, 10 ].find( ( factor ) => factor * power >= rough ) *
		power *
		base;

	return Array.from(
		{ length: Math.ceil( ( max || 1 ) / step ) + 1 },
		( _, index ) => index * step
	);
}

/**
 * Ticks at full hours or days of the local time, seven or so of them.
 *
 * @param {number} start Timestamp.
 * @param {number} end   Timestamp.
 * @return {{time: number, isDay: boolean}[]} Ticks.
 */
export function getTimeTicks( start, end ) {
	const step =
		HOUR *
		( TIME_STEPS.find( ( hours ) => ( end - start ) / HOUR / hours <= 8 ) ??
			24 );
	const tick = new Date( start );
	tick.setHours( 0, 0, 0, 0 );

	const ticks = [];
	for ( let time = tick.getTime(); time <= end; time += step ) {
		if ( time >= start ) {
			ticks.push( { time, isDay: new Date( time ).getHours() === 0 } );
		}
	}

	return ticks;
}
