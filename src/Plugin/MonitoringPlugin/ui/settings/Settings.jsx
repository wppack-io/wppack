import apiFetch from '@wordpress/api-fetch';
import { Modal } from '@wordpress/components';
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { pencil, seen, trash } from '@wordpress/icons';
import { Badge, Button, Stack, Text } from '@wordpress/ui';
import { RequestButton, describe } from '@wppack/settings';
import { SETUP_GUIDES, getBridgeLabel } from '../data/bridges';
import { MonitoringPage } from '../MonitoringPage';
import { createDraft, createProvider } from './provider';
import { ProviderForm } from './ProviderForm';
import { SetupGuide } from './SetupGuide';

const PROVIDERS = '/wppack/v1/monitoring/providers';

const NO_PROVIDERS = [];

const DEFAULT_VIEW = {
	type: 'table',
	page: 1,
	perPage: 20,
	search: '',
	filters: [],
	titleField: 'label',
	fields: [ 'bridge', 'region', 'metrics', 'locked' ],
};

const getFields = ( providers ) => [
	{
		id: 'label',
		label: __( 'Label', 'wppack-monitoring' ),
		type: 'text',
		enableGlobalSearch: true,
		enableHiding: false,
		filterBy: false,
	},
	{
		id: 'bridge',
		label: __( 'Provider', 'wppack-monitoring' ),
		type: 'text',
		elements: [ ...new Set( providers.map( ( { bridge } ) => bridge ) ) ].map(
			( bridge ) => ( { value: bridge, label: getBridgeLabel( bridge ) } )
		),
		filterBy: { operators: [ 'isAny' ] },
	},
	{
		id: 'region',
		label: __( 'Region', 'wppack-monitoring' ),
		type: 'text',
		getValue: ( { item } ) => item.settings?.region ?? '',
		filterBy: false,
	},
	{
		id: 'metrics',
		label: __( 'Metrics', 'wppack-monitoring' ),
		type: 'integer',
		getValue: ( { item } ) => item.metrics.length,
		filterBy: false,
	},
	{
		id: 'locked',
		label: __( 'Source', 'wppack-monitoring' ),
		type: 'text',
		getValue: ( { item } ) => ( item.locked ? 'plugin' : 'custom' ),
		elements: [
			{ value: 'plugin', label: __( 'Plugin', 'wppack-monitoring' ) },
			{ value: 'custom', label: __( 'Custom', 'wppack-monitoring' ) },
		],
		render: ( { item } ) => (
			<Badge intent={ item.locked ? 'none' : 'informational' }>
				{ item.locked
					? __( 'Plugin', 'wppack-monitoring' )
					: __( 'Custom', 'wppack-monitoring' ) }
			</Badge>
		),
		filterBy: { operators: [ 'isAny' ] },
	},
];

const describeSync = ( { updated } ) =>
	updated > 0
		? {
				intent: 'success',
				title: sprintf(
					/* translators: %d: Number of providers. */
					_n(
						'%d provider synced with templates.',
						'%d providers synced with templates.',
						updated,
						'wppack-monitoring'
					),
					updated
				),
		  }
		: {
				intent: 'info',
				title: __(
					'All providers are up to date.',
					'wppack-monitoring'
				),
		  };

function DeleteForm( { provider, onSubmit, onClose } ) {
	return (
		<Stack direction="column" gap="xl">
			<Text>
				{ sprintf(
					/* translators: %s: Label of a provider. */
					__(
						'“%s” and its metrics disappear from the dashboard.',
						'wppack-monitoring'
					),
					provider.label
				) }
			</Text>
			<Stack justify="flex-end" gap="sm">
				<Button variant="minimal" tone="neutral" onClick={ onClose }>
					{ __( 'Cancel', 'wppack-monitoring' ) }
				</Button>
				<Button
					onClick={ () => {
						onSubmit();
						onClose();
					} }
				>
					{ __( 'Delete', 'wppack-monitoring' ) }
				</Button>
			</Stack>
		</Stack>
	);
}

function useProviders() {
	const [ providers, setProviders ] = useState( null );
	const [ notice, setNotice ] = useState( null );

	const load = useCallback( async () => {
		try {
			const response = await apiFetch( { path: PROVIDERS } );
			setProviders( response.providers );
		} catch ( error ) {
			setNotice( {
				intent: 'error',
				title: __( 'Failed to load the providers.', 'wppack-monitoring' ),
				description: describe( error ),
			} );
		}
	}, [] );

	useEffect( () => {
		load();
	}, [ load ] );

	/** Sends a change. Returns a promise of whether it succeeded. */
	const change = async ( method, data, success, failure ) => {
		setNotice( null );

		try {
			await apiFetch( { path: PROVIDERS, method, data } );
			setNotice( { intent: 'success', title: success } );
			await load();

			return true;
		} catch ( error ) {
			setNotice( {
				intent: 'error',
				title: failure,
				description: describe( error ),
			} );

			return false;
		}
	};

	const save = ( method, provider ) =>
		change(
			method,
			provider,
			__( 'Provider saved.', 'wppack-monitoring' ),
			__( 'Failed to save the provider.', 'wppack-monitoring' )
		);

	return {
		providers: providers ?? NO_PROVIDERS,
		isLoaded: Boolean( providers ),
		isLoading: ! providers && ! notice,
		notice,
		setNotice,
		load,
		add: ( draft ) => save( 'POST', createProvider( draft, providers ) ),
		update: ( provider ) => save( 'PUT', provider ),
		remove: ( { id } ) =>
			change(
				'DELETE',
				{ id },
				__( 'Provider deleted.', 'wppack-monitoring' ),
				__( 'Failed to delete the provider.', 'wppack-monitoring' )
			),
	};
}

export function Settings() {
	const {
		providers,
		isLoaded,
		isLoading,
		notice,
		setNotice,
		load,
		add,
		update,
		remove,
	} = useProviders();
	const [ view, setView ] = useState( DEFAULT_VIEW );
	const [ isAdding, setIsAdding ] = useState( false );
	const [ guide, setGuide ] = useState( null );

	const fields = useMemo( () => getFields( providers ), [ providers ] );
	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( providers, view, fields ),
		[ providers, view, fields ]
	);

	const form = ( { items: [ provider ], closeModal } ) => (
		<ProviderForm
			item={ provider }
			onSubmit={ update }
			onClose={ closeModal }
		/>
	);
	const actions = [
		{
			id: 'edit',
			label: __( 'Edit', 'wppack-monitoring' ),
			icon: pencil,
			isPrimary: true,
			isEligible: ( { locked } ) => ! locked,
			modalSize: 'large',
			RenderModal: form,
		},
		{
			id: 'view',
			label: __( 'View Details', 'wppack-monitoring' ),
			icon: seen,
			isPrimary: true,
			isEligible: ( { locked } ) => locked,
			modalSize: 'large',
			RenderModal: form,
		},
		{
			id: 'delete',
			label: __( 'Delete', 'wppack-monitoring' ),
			icon: trash,
			isEligible: ( { locked } ) => ! locked,
			modalHeader: __( 'Delete Provider', 'wppack-monitoring' ),
			modalSize: 'small',
			RenderModal: ( { items: [ provider ], closeModal } ) => (
				<DeleteForm
					provider={ provider }
					onSubmit={ () => remove( provider ) }
					onClose={ closeModal }
				/>
			),
		},
	];

	return (
		<MonitoringPage
			current="/settings"
			notice={ notice }
			onDismissNotice={ () => setNotice( null ) }
			actions={
				<>
					{ SETUP_GUIDES.map( ( setupGuide ) => (
						<Button
							key={ setupGuide.name }
							variant="minimal"
							tone="neutral"
							size="compact"
							onClick={ () => setGuide( setupGuide ) }
						>
							{ setupGuide.buttonLabel }
						</Button>
					) ) }
					<RequestButton
						settings={ { setNotice } }
						request={ {
							path: '/wppack/v1/monitoring/sync-templates',
							method: 'POST',
						} }
						onSuccess={ async ( response ) => {
							await load();
							return describeSync( response );
						} }
						failure={ __(
							'Failed to sync the templates.',
							'wppack-monitoring'
						) }
					>
						{ __( 'Sync Templates', 'wppack-monitoring' ) }
					</RequestButton>
					<Button size="compact" onClick={ () => setIsAdding( true ) }>
						{ __( 'Add Provider', 'wppack-monitoring' ) }
					</Button>
				</>
			}
		>
			<div className="wppack-monitoring__list">
				<DataViews
					view={ view }
					onChangeView={ setView }
					fields={ fields }
					actions={ actions }
					data={ data }
					getItemId={ ( { id } ) => id }
					isLoading={ isLoading }
					paginationInfo={ paginationInfo }
					defaultLayouts={ { table: true } }
					// Without a list, the notice says why
					empty={
						isLoaded && (
							<p>{ __( 'No providers found.', 'wppack-monitoring' ) }</p>
						)
					}
				/>
			</div>
			{ isAdding && (
				<Modal
					title={ __( 'Add Provider', 'wppack-monitoring' ) }
					size="large"
					onRequestClose={ () => setIsAdding( false ) }
				>
					<ProviderForm
						item={ createDraft() }
						onSubmit={ add }
						onClose={ () => setIsAdding( false ) }
					/>
				</Modal>
			) }
			{ guide && (
				<Modal
					title={ guide.title }
					size="medium"
					onRequestClose={ () => setGuide( null ) }
				>
					<SetupGuide content={ guide.content } />
				</Modal>
			) }
		</MonitoringPage>
	);
}
