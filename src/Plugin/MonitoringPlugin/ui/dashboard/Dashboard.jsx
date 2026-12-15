import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, EmptyState, Spinner, Stack, Text } from '@wordpress/ui';
import { describe } from '@wppack/settings';
import { PeriodSelect } from '../components/PeriodSelect';
import { formatTime } from '../data/format';
import { MonitoringPage } from '../MonitoringPage';
import { MetricDialog } from './MetricDialog';
import { ProviderCard } from './ProviderCard';
import { getProviderResults, useMetrics } from './use-metrics';

const PERIOD_KEY = 'wppack_monitoring_period';

function usePeriod() {
	const [ period, setPeriod ] = useState(
		() => Number( window.localStorage.getItem( PERIOD_KEY ) ) || 3
	);

	return [
		period,
		( next ) => {
			setPeriod( next );
			window.localStorage.setItem( PERIOD_KEY, String( next ) );
		},
	];
}

export function Dashboard() {
	const [ period, setPeriod ] = usePeriod();
	const [ selection, setSelection ] = useState( null );
	const { data, error, isLoading, refresh } = useMetrics( period );
	const fetchedAt = data?.results[ 0 ]?.fetchedAt;

	return (
		<MonitoringPage
			current="/"
			notice={
				error && {
					intent: 'error',
					title: __( 'Failed to fetch metrics', 'wppack-monitoring' ),
					description: describe( error ),
				}
			}
			onDismissNotice={ refresh }
			actions={
				<>
					{ fetchedAt && (
						<Text
							variant="body-sm"
							className="wppack-monitoring__muted"
						>
							{ sprintf(
								/* translators: %s: Date and time. */
								__( 'Last updated: %s', 'wppack-monitoring' ),
								formatTime( fetchedAt )
							) }
						</Text>
					) }
					<PeriodSelect value={ period } onChange={ setPeriod } />
					<Button
						variant="outline"
						tone="neutral"
						size="compact"
						onClick={ refresh }
						loading={ isLoading }
						loadingAnnouncement={ __(
							'Refreshing',
							'wppack-monitoring'
						) }
					>
						{ __( 'Refresh', 'wppack-monitoring' ) }
					</Button>
				</>
			}
		>
			{ ! data && isLoading && (
				<Stack justify="center">
					<Spinner />
				</Stack>
			) }
			{ data?.providers.length === 0 && (
				<EmptyState.Root>
					<EmptyState.Title>
						{ __( 'No provider yet', 'wppack-monitoring' ) }
					</EmptyState.Title>
					<EmptyState.Description>
						{ __(
							'No monitoring providers configured. Go to Settings to add one.',
							'wppack-monitoring'
						) }
					</EmptyState.Description>
				</EmptyState.Root>
			) }
			{ data && (
				<Stack
					direction="column"
					gap="lg"
					className="wppack-monitoring__providers"
					aria-busy={ isLoading }
				>
					{ data.providers.map( ( provider ) => (
						<ProviderCard
							key={ provider.id }
							provider={ provider }
							results={ getProviderResults(
								data.results,
								provider.id
							) }
							onSelect={ ( metric ) =>
								setSelection( {
									providerId: provider.id,
									metric,
								} )
							}
						/>
					) ) }
				</Stack>
			) }
			{ selection && (
				<MetricDialog
					{ ...selection }
					initialPeriod={ period }
					onClose={ () => setSelection( null ) }
				/>
			) }
		</MonitoringPage>
	);
}
