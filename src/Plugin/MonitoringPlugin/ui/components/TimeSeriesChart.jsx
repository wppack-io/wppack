import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { formatTime, formatValue } from '../data/format';
import { getTimeTicks, getValueTicks } from '../data/scale';

const WIDTH = 800;
const HEIGHT = 280;
const TOP = 12;
const RIGHT = 16;
const BOTTOM = HEIGHT - 28;
const LEFT = 64;

/**
 * A single metric over time. The pointer, or the arrow keys, read the values.
 *
 * @param {Object}   props
 * @param {string}   props.label  Name of the metric.
 * @param {Object[]} props.points At least two `{ timestamp, value }`, oldest first.
 * @param {string}   props.unit   Unit of the metric.
 */
export function TimeSeriesChart( { label, points, unit } ) {
	const [ activeIndex, setActiveIndex ] = useState( null );

	const times = points.map( ( { timestamp } ) => Date.parse( timestamp ) );
	const start = times[ 0 ];
	const end = times.at( -1 );
	const valueTicks = getValueTicks(
		Math.max( ...points.map( ( { value } ) => value ) ),
		unit
	);

	const toX = ( time ) =>
		LEFT +
		( ( time - start ) / ( end - start || 1 ) ) * ( WIDTH - RIGHT - LEFT );
	const toY = ( value ) =>
		BOTTOM - ( value / valueTicks.at( -1 ) ) * ( BOTTOM - TOP );

	const line = points
		.map( ( { value }, index ) => [ toX( times[ index ] ), toY( value ) ] )
		.join( ' ' );

	const followPointer = ( event ) => {
		const { left, width } = event.currentTarget.getBoundingClientRect();
		const x = ( ( event.clientX - left ) / width ) * WIDTH;
		const distances = times.map( ( time ) => Math.abs( toX( time ) - x ) );

		setActiveIndex( distances.indexOf( Math.min( ...distances ) ) );
	};

	const followKeys = ( event ) => {
		const offset = { ArrowLeft: -1, ArrowRight: 1 }[ event.key ];

		if ( offset ) {
			event.preventDefault();
			setActiveIndex( ( current ) =>
				Math.min(
					points.length - 1,
					Math.max( 0, ( current ?? points.length ) + offset )
				)
			);
		}
	};

	// The points may have changed since the pointer moved.
	const active = points[ activeIndex ];
	const activeX = active && toX( times[ activeIndex ] );

	return (
		<div className="wppack-monitoring__chart">
			{ /* eslint-disable-next-line jsx-a11y/no-noninteractive-tabindex -- The arrow keys move the crosshair. */ }
			<svg
				viewBox={ `0 0 ${ WIDTH } ${ HEIGHT }` }
				role="img"
				aria-label={ label }
				tabIndex={ 0 }
				onPointerMove={ followPointer }
				onPointerLeave={ () => setActiveIndex( null ) }
				onKeyDown={ followKeys }
				onBlur={ () => setActiveIndex( null ) }
			>
				{ valueTicks.map( ( value ) => (
					<g key={ value }>
						<line
							className="wppack-monitoring__grid"
							x1={ LEFT }
							x2={ WIDTH - RIGHT }
							y1={ toY( value ) }
							y2={ toY( value ) }
						/>
						<text x={ LEFT - 8 } y={ toY( value ) + 4 } textAnchor="end">
							{ formatValue( value, unit ) }
						</text>
					</g>
				) ) }
				{ getTimeTicks( start, end ).map( ( { time, isDay } ) => (
					<text
						key={ time }
						x={ toX( time ) }
						y={ HEIGHT - 8 }
						textAnchor="middle"
					>
						{ formatTime(
							time,
							isDay
								? { hour: undefined, minute: undefined }
								: { month: undefined, day: undefined }
						) }
					</text>
				) ) }
				<polygon
					className="wppack-monitoring__area"
					points={ `${ LEFT },${ BOTTOM } ${ line } ${ toX(
						end
					) },${ BOTTOM }` }
				/>
				<polyline className="wppack-monitoring__line" points={ line } />
				{ active && (
					<>
						<line
							className="wppack-monitoring__crosshair"
							x1={ activeX }
							x2={ activeX }
							y1={ TOP }
							y2={ BOTTOM }
						/>
						<circle
							className="wppack-monitoring__marker"
							cx={ activeX }
							cy={ toY( active.value ) }
							r="5"
						/>
					</>
				) }
			</svg>
			{ active && (
				<div
					className="wppack-monitoring__tooltip"
					role="status"
					style={ {
						insetInlineStart: `${ ( activeX / WIDTH ) * 100 }%`,
						transform: `translateX(${
							activeX > WIDTH / 2 ? 'calc(-100% - 12px)' : '12px'
						})`,
					} }
				>
					<strong>{ formatValue( active.value, unit, 2 ) }</strong>
					<span>{ formatTime( active.timestamp ) }</span>
				</div>
			) }
		</div>
	);
}

export function NotEnoughData() {
	return (
		<p>{ __( 'Not enough data points.', 'wppack-monitoring' ) }</p>
	);
}
