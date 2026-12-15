import { DataViews } from '@wordpress/dataviews';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { translate } from '../data/translate';

const VIEW = {
	type: 'table',
	titleField: 'label',
	descriptionField: 'description',
	fields: [ 'metricName', 'stat', 'unit' ],
	layout: { enableMoving: false, density: 'compact' },
};

const getFields = () =>
	[
		{
			id: 'label',
			label: __( 'Metric', 'wppack-monitoring' ),
			getValue: ( { item } ) => translate( item.label ),
		},
		{
			id: 'description',
			label: __( 'Description', 'wppack-monitoring' ),
			getValue: ( { item } ) => translate( item.description ),
		},
		{
			id: 'metricName',
			label: __( 'Name', 'wppack-monitoring' ),
			getValue: ( { item } ) =>
				[ item.namespace, item.metricName ].filter( Boolean ).join( ' ' ),
		},
		{ id: 'stat', label: __( 'Stat', 'wppack-monitoring' ) },
		{ id: 'unit', label: __( 'Unit', 'wppack-monitoring' ) },
	].map( ( field ) => ( {
		enableSorting: false,
		enableHiding: false,
		filterBy: false,
		...field,
	} ) );

/**
 * What a provider measures.
 *
 * @param {Object}   props
 * @param {Object[]} props.metrics
 */
export function MetricsTable( { metrics } ) {
	const fields = useMemo( getFields, [] );

	return (
		<DataViews
			view={ VIEW }
			onChangeView={ () => {} }
			fields={ fields }
			data={ metrics }
			getItemId={ ( { id } ) => id }
			paginationInfo={ { totalItems: metrics.length, totalPages: 1 } }
			defaultLayouts={ { table: true } }
		>
			<DataViews.Layout />
		</DataViews>
	);
}
