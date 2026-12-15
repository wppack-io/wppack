import { __ } from '@wordpress/i18n';
import { Badge, Card, Stack, Text } from '@wordpress/ui';
import { MetricCard } from './MetricCard';

/** Where the metrics come from, such as "ap-northeast-1 · InstanceId: i-0123". */
const getSource = ( { settings, metrics } ) =>
	[
		settings?.region,
		...Object.entries( metrics[ 0 ]?.dimensions ?? {} ).map(
			( [ name, value ] ) => `${ name }: ${ value }`
		),
	]
		.filter( Boolean )
		.join( ' · ' );

/**
 * @param {Object}   props
 * @param {Object}   props.provider
 * @param {Map}      props.results  Results keyed by metric id.
 * @param {Function} props.onSelect Receives the metric to show in detail.
 */
export function ProviderCard( { provider, results, onSelect } ) {
	return (
		<Card.Root>
			<Card.Header>
				<Stack align="center" justify="space-between" gap="md">
					<Stack direction="column" gap="xs">
						<Card.Title render={ <h2 /> }>{ provider.label }</Card.Title>
						<Text
							variant="body-sm"
							className="wppack-monitoring__muted"
						>
							{ getSource( provider ) }
						</Text>
					</Stack>
					{ provider.locked && (
						<Badge intent="none">
							{ __( 'Plugin', 'wppack-monitoring' ) }
						</Badge>
					) }
				</Stack>
			</Card.Header>
			<Card.Content>
				<div className="wppack-monitoring__metrics">
					{ provider.metrics.map( ( metric ) => (
						<MetricCard
							key={ metric.id }
							metric={ metric }
							result={ results.get( metric.id ) }
							onClick={ () => onSelect( metric ) }
						/>
					) ) }
				</div>
			</Card.Content>
		</Card.Root>
	);
}
