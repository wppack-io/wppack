import { __ } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import { Sparkline } from '../components/Sparkline';
import { splitValue } from '../data/format';
import { translate } from '../data/translate';

/** A sum covers the whole period; anything else is the latest value. */
const getHeadline = ( { stat }, values ) =>
	stat === 'Sum'
		? values.reduce( ( sum, value ) => sum + value, 0 )
		: values.at( -1 );

function Headline( { metric, values } ) {
	if ( values.length === 0 ) {
		return '—';
	}

	const { number, unit } = splitValue(
		getHeadline( metric, values ),
		metric.unit
	);

	return (
		<>
			{ number } <small>{ unit }</small>
		</>
	);
}

/**
 * The state of a metric at a glance. Opens its details.
 *
 * @param {Object}   props
 * @param {Object}   props.metric
 * @param {Object}   props.result  What was measured, if anything.
 * @param {Function} props.onClick
 */
export function MetricCard( { metric, result, onClick } ) {
	const values = ( result?.datapoints ?? [] ).map( ( { value } ) => value );

	return (
		<button
			type="button"
			className="wppack-monitoring__metric"
			onClick={ onClick }
		>
			<Text variant="body-md">{ translate( metric.label ) }</Text>
			<span className="wppack-monitoring__value">
				<Headline metric={ metric } values={ values } />
			</span>
			{ values.length > 1 && <Sparkline values={ values } /> }
			{ result?.error ? (
				<span className="wppack-monitoring__error">
					{ __( 'Error:', 'wppack-monitoring' ) } { result.error }
				</span>
			) : (
				<Text variant="body-sm" className="wppack-monitoring__muted">
					{ translate( metric.description ) }
				</Text>
			) }
		</button>
	);
}
