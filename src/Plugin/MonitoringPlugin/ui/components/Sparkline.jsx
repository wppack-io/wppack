const WIDTH = 200;
const HEIGHT = 32;
const INSET = 2;

/**
 * The shape of a metric, without axes. The card that holds it prints the value.
 *
 * @param {Object}   props
 * @param {number[]} props.values
 */
export function Sparkline( { values } ) {
	const min = Math.min( ...values );
	const range = Math.max( ...values ) - min || 1;

	return (
		<svg
			className="wppack-monitoring__sparkline"
			viewBox={ `0 0 ${ WIDTH } ${ HEIGHT }` }
			preserveAspectRatio="none"
			aria-hidden="true"
		>
			<polyline
				points={ values
					.map( ( value, index ) => [
						( index / ( values.length - 1 ) ) * WIDTH,
						HEIGHT -
							INSET -
							( ( value - min ) / range ) *
								( HEIGHT - 2 * INSET ),
					] )
					.join( ' ' ) }
			/>
		</svg>
	);
}
