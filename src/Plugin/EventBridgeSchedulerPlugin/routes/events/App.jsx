import { Page } from '@wordpress/admin-ui';
import apiFetch from '@wordpress/api-fetch';
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Badge, Stack } from '@wordpress/ui';
import { PageNotice, RequestButton, describe } from '@wppack/settings';

const TEXT_DOMAIN = 'wppack-scheduler';

const DEFAULT_VIEW = {
	type: 'table',
	page: 1,
	perPage: 50,
	search: '',
	filters: [],
	sort: { field: 'nextRun', direction: 'asc' },
	titleField: 'hook',
	fields: [ 'status', 'nextRun', 'recurrence', 'args', 'source' ],
	layout: {
		density: 'compact',
		styles: { status: { maxWidth: 240 }, args: { maxWidth: 240 } },
	},
};

const getStatuses = () => ( {
	registered: {
		label: __( 'Registered', 'wppack-scheduler' ),
		intent: 'stable',
	},
	missing: {
		label: __( 'Not registered', 'wppack-scheduler' ),
		intent: 'high',
	},
	outdated: {
		label: __( 'Disabled in EventBridge', 'wppack-scheduler' ),
		intent: 'high',
	},
	unsupported: {
		label: __( 'Not supported', 'wppack-scheduler' ),
		intent: 'high',
	},
	failed: { label: __( 'Failed', 'wppack-scheduler' ), intent: 'high' },
	leftover: {
		label: __( 'No event', 'wppack-scheduler' ),
		intent: 'medium',
	},
} );

const getFields = ( statuses ) => [
	{
		id: 'hook',
		label: __( 'Hook', 'wppack-scheduler' ),
		type: 'text',
		enableGlobalSearch: true,
		enableHiding: false,
		filterBy: false,
		// A schedule without an event only has its ID
		getValue: ( { item } ) => item.hook || item.id,
	},
	{
		id: 'status',
		label: __( 'EventBridge', 'wppack-scheduler' ),
		type: 'text',
		elements: Object.entries( statuses ).map( ( [ value, { label } ] ) => ( {
			value,
			label,
		} ) ),
		render: ( { item } ) => (
			<Stack direction="column" align="flex-start" gap="xs">
				<Badge intent={ statuses[ item.status ].intent }>
					{ statuses[ item.status ].label }
				</Badge>
				{ item.error && <span>{ item.error }</span> }
			</Stack>
		),
	},
	{
		id: 'source',
		label: __( 'Source', 'wppack-scheduler' ),
		type: 'text',
		elements: [
			{ value: 'wp-cron', label: __( 'WP-Cron', 'wppack-scheduler' ) },
			{
				value: 'action-scheduler',
				label: __( 'Action Scheduler', 'wppack-scheduler' ),
			},
		],
	},
	{
		id: 'recurrence',
		label: __( 'Recurrence', 'wppack-scheduler' ),
		type: 'text',
		filterBy: false,
		getValue: ( { item } ) =>
			item.recurrence ??
			( item.expression ? __( 'Once', 'wppack-scheduler' ) : '' ),
	},
	{
		id: 'nextRun',
		label: __( 'Next Run', 'wppack-scheduler' ),
		type: 'datetime',
		filterBy: false,
	},
	{
		id: 'args',
		label: __( 'Arguments', 'wppack-scheduler' ),
		type: 'text',
		enableGlobalSearch: true,
		enableSorting: false,
		filterBy: false,
		getValue: ( { item } ) => ( item.args === '[]' ? '' : item.args ),
	},
	{
		id: 'expression',
		label: __( 'Expression', 'wppack-scheduler' ),
		type: 'text',
		filterBy: false,
	},
	{
		id: 'id',
		label: __( 'Schedule ID', 'wppack-scheduler' ),
		type: 'text',
		enableGlobalSearch: true,
		filterBy: false,
	},
];

const describeResult = ( { created, updated, deleted, failed } ) => ( {
	intent: failed ? 'error' : 'success',
	title: failed
		? __( 'Some schedules could not be synchronized.', 'wppack-scheduler' )
		: __( 'The schedules are synchronized.', 'wppack-scheduler' ),
	description: sprintf(
		/* translators: 1: Number of schedules created. 2: Updated. 3: Deleted. 4: Failed. */
		__(
			'Created: %1$d, updated: %2$d, deleted: %3$d, failed: %4$d',
			'wppack-scheduler'
		),
		created,
		updated,
		deleted,
		failed
	),
} );

export default function App() {
	const [ events, setEvents ] = useState( null );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ notice, setNotice ] = useState( null );
	const [ view, setView ] = useState( DEFAULT_VIEW );

	useEffect( () => {
		apiFetch( { path: '/wppack/v1/scheduler/events' } )
			.then( ( response ) => setEvents( response.events ) )
			.catch( ( error ) =>
				setNotice( {
					intent: 'error',
					title: __(
						'Failed to load the scheduled events.',
						'wppack-scheduler'
					),
					description: describe( error ),
				} )
			)
			.finally( () => setIsLoading( false ) );
	}, [] );

	const fields = useMemo( () => getFields( getStatuses() ), [] );
	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( events ?? [], view, fields ),
		[ events, view, fields ]
	);

	return (
		<Page
			title={ __( 'Scheduled Events', 'wppack-scheduler' ) }
			hasPadding
			actions={
				<RequestButton
					settings={ { setNotice } }
					request={ {
						path: '/wppack/v1/scheduler/synchronization',
						method: 'POST',
					} }
					onSuccess={ ( response ) => {
						setEvents( response.events );
						return describeResult( response.result );
					} }
					failure={ __( 'Failed to synchronize.', 'wppack-scheduler' ) }
				>
					{ __( 'Synchronize', 'wppack-scheduler' ) }
				</RequestButton>
			}
		>
			<Stack direction="column" gap="lg">
				<PageNotice
					notice={ notice }
					onDismiss={ () => setNotice( null ) }
					textDomain={ TEXT_DOMAIN }
				/>
				<DataViews
					view={ view }
					onChangeView={ setView }
					fields={ fields }
					data={ data }
					isLoading={ isLoading }
					getItemId={ ( { id } ) => id }
					paginationInfo={ paginationInfo }
					defaultLayouts={ { table: {} } }
					// Without a list, the notice says why
					empty={
						events && (
							<p>
								{ __( 'No scheduled events found.', 'wppack-scheduler' ) }
							</p>
						)
					}
				/>
			</Stack>
		</Page>
	);
}
