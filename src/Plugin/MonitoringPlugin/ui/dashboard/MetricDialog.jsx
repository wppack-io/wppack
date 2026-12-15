import { Modal } from '@wordpress/components';
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice, Stack, Tabs, Text } from '@wordpress/ui';
import { PeriodSelect } from '../components/PeriodSelect';
import { NotEnoughData, TimeSeriesChart } from '../components/TimeSeriesChart';
import { formatTime, formatValue } from '../data/format';
import { translate } from '../data/translate';
import { getProviderResults, useMetrics } from './use-metrics';

const DEFAULT_VIEW = {
	type: 'table',
	page: 1,
	perPage: 10,
	fields: [ 'timestamp', 'value' ],
	sort: { field: 'timestamp', direction: 'desc' },
};

const NO_POINTS = [];

const getFields = ( unit ) => [
	{
		id: 'timestamp',
		label: __( 'Time', 'wppack-monitoring' ),
		type: 'datetime',
		enableHiding: false,
		filterBy: false,
		render: ( { item } ) => formatTime( item.timestamp ),
	},
	{
		id: 'value',
		label: __( 'Value', 'wppack-monitoring' ),
		type: 'number',
		enableHiding: false,
		filterBy: false,
		render: ( { item } ) => formatValue( item.value, unit, 2 ),
	},
];

function PointsTable( { points, unit } ) {
	const [ view, setView ] = useState( DEFAULT_VIEW );
	const fields = useMemo( () => getFields( unit ), [ unit ] );
	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( points, view, fields ),
		[ points, view, fields ]
	);

	return (
		<DataViews
			view={ view }
			onChangeView={ setView }
			fields={ fields }
			data={ data }
			getItemId={ ( { timestamp } ) => timestamp }
			paginationInfo={ paginationInfo }
			defaultLayouts={ { table: true } }
		>
			<DataViews.Layout />
			<DataViews.Pagination />
		</DataViews>
	);
}

function Summary( { points, unit } ) {
	const values = points.map( ( { value } ) => value );
	const sum = values.reduce( ( total, value ) => total + value, 0 );
	const items = [
		[ __( 'Latest', 'wppack-monitoring' ), values.at( -1 ) ],
		[ __( 'Average', 'wppack-monitoring' ), sum / values.length ],
		[ __( 'Min', 'wppack-monitoring' ), Math.min( ...values ) ],
		[ __( 'Max', 'wppack-monitoring' ), Math.max( ...values ) ],
	];

	return (
		<dl className="wppack-monitoring__summary">
			{ items.map( ( [ label, value ] ) => (
				<div key={ label }>
					<dt>{ label }</dt>
					<dd>{ formatValue( value, unit, 2 ) }</dd>
				</div>
			) ) }
		</dl>
	);
}

/**
 * A metric in detail, for a period of its own.
 *
 * @param {Object}   props
 * @param {string}   props.providerId
 * @param {Object}   props.metric
 * @param {number}   props.initialPeriod Number of hours.
 * @param {Function} props.onClose
 */
export function MetricDialog( { providerId, metric, initialPeriod, onClose } ) {
	const [ period, setPeriod ] = useState( initialPeriod );
	const { data, error, isLoading } = useMetrics( period );
	const result = useMemo(
		() =>
			data && getProviderResults( data.results, providerId ).get( metric.id ),
		[ data, providerId, metric.id ]
	);
	const points = result?.datapoints ?? NO_POINTS;
	const label = translate( metric.label );
	const message = error?.message ?? result?.error;

	return (
		<Modal title={ label } size="large" onRequestClose={ onClose }>
			<Stack direction="column" gap="lg" aria-busy={ isLoading }>
				<Stack align="center" justify="space-between" gap="md">
					<Text className="wppack-monitoring__muted">
						{ [ metric.namespace, metric.metricName, metric.stat ]
							.filter( Boolean )
							.join( ' · ' ) }
					</Text>
					<PeriodSelect value={ period } onChange={ setPeriod } />
				</Stack>
				{ message && (
					<Notice.Root intent="error">
						<Notice.Description>{ message }</Notice.Description>
					</Notice.Root>
				) }
				{ points.length > 1 && (
					<>
						<Summary points={ points } unit={ metric.unit } />
						<Tabs.Root defaultValue="chart">
							<Tabs.List variant="minimal">
								<Tabs.Tab value="chart">
									{ __( 'Chart', 'wppack-monitoring' ) }
								</Tabs.Tab>
								<Tabs.Tab value="table">
									{ __( 'Table', 'wppack-monitoring' ) }
								</Tabs.Tab>
							</Tabs.List>
							<Tabs.Panel value="chart">
								<TimeSeriesChart
									label={ label }
									points={ points }
									unit={ metric.unit }
								/>
							</Tabs.Panel>
							<Tabs.Panel value="table">
								<PointsTable points={ points } unit={ metric.unit } />
							</Tabs.Panel>
						</Tabs.Root>
					</>
				) }
				{ points.length < 2 && ! message && ! isLoading && (
					<NotEnoughData />
				) }
				{ metric.description && <Text>{ translate( metric.description ) }</Text> }
			</Stack>
		</Modal>
	);
}
