import { SelectControl } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';

const HOURS = [ 1, 3, 6, 12, 24, 72, 168 ];

const getLabel = ( hours ) =>
	hours < 24
		? sprintf(
				/* translators: %d: Number of hours. */
				_n(
					'Last %d hour',
					'Last %d hours',
					hours,
					'wppack-monitoring'
				),
				hours
		  )
		: sprintf(
				/* translators: %d: Number of days. */
				_n(
					'Last %d day',
					'Last %d days',
					hours / 24,
					'wppack-monitoring'
				),
				hours / 24
		  );

/**
 * @param {Object}   props
 * @param {number}   props.value    Number of hours.
 * @param {Function} props.onChange
 */
export function PeriodSelect( { value, onChange } ) {
	return (
		<SelectControl
			label={ __( 'Period', 'wppack-monitoring' ) }
			hideLabelFromVision
			size="compact"
			value={ String( value ) }
			options={ HOURS.map( ( hours ) => ( {
				value: String( hours ),
				label: getLabel( hours ),
			} ) ) }
			onChange={ ( next ) => onChange( Number( next ) ) }
		/>
	);
}
