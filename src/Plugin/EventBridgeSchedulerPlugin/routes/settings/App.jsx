import { useEffect, useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	RequestButton,
	SettingsPage,
	fieldValues,
	lockedFields,
	section,
	useSettings,
} from '@wppack/settings';

const TEXT_DOMAIN = 'wppack-scheduler';

const parse = ( { settings } ) => fieldValues( settings );

const getFields = () => [
	{
		id: 'queueArn',
		label: __( 'SQS Queue ARN', 'wppack-scheduler' ),
		description: __(
			'The standard queue that triggers the Lambda function. EventBridge is used in its region.',
			'wppack-scheduler'
		),
		type: 'text',
	},
	{
		id: 'roleArn',
		label: __( 'IAM Role ARN', 'wppack-scheduler' ),
		description: __(
			'The role with which EventBridge sends messages to the queue.',
			'wppack-scheduler'
		),
		type: 'text',
	},
	{
		id: 'group',
		label: __( 'Schedule Group', 'wppack-scheduler' ),
		description: __(
			'On a multisite, the ID of the site is added to it.',
			'wppack-scheduler'
		),
		type: 'text',
	},
	{
		id: 'wpCron',
		label: __( 'WP-Cron', 'wppack-scheduler' ),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'actionScheduler',
		label: __( 'Action Scheduler', 'wppack-scheduler' ),
		type: 'boolean',
		Edit: 'toggle',
	},
];

const getForm = () => ( {
	fields: [
		section( 'aws', __( 'Amazon EventBridge', 'wppack-scheduler' ), [
			'queueArn',
			'roleArn',
			'group',
		] ),
		section(
			'sources',
			__( 'Run with EventBridge', 'wppack-scheduler' ),
			[ 'wpCron', 'actionScheduler' ],
			{
				description: __(
					'WordPress stops running the events that are turned on here. Deploy the Lambda function first.',
					'wppack-scheduler'
				),
			}
		),
	],
} );

export default function App() {
	const settings = useSettings( {
		path: '/wppack/v1/scheduler/settings',
		textDomain: TEXT_DOMAIN,
		parse,
	} );
	const { response, setResponse, setNotice } = settings;
	const copyOf = response?.copyOf;
	const site = response?.site;

	useEffect( () => {
		if ( copyOf ) {
			setNotice( {
				intent: 'warning',
				title: __(
					'EventBridge is not used at this address.',
					'wppack-scheduler'
				),
				description: sprintf(
					/* translators: 1: Address in the settings. 2: Address of this site. */
					__(
						'The settings are those of %1$s, but this site is %2$s. WordPress runs the events itself. If this is a copy, give it a queue and a schedule group of its own first, or it changes the schedules of the original.',
						'wppack-scheduler'
					),
					copyOf,
					site
				),
			} );
		}
	}, [ copyOf, site, setNotice ] );

	const fields = useMemo( getFields, [] );
	const form = useMemo( getForm, [] );
	const locked = useMemo(
		() => ( response ? lockedFields( response.settings ) : {} ),
		[ response ]
	);

	return (
		<SettingsPage
			title={ __( 'Scheduler Settings', 'wppack-scheduler' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
			locked={ locked }
			actions={
				copyOf && (
					<RequestButton
						settings={ settings }
						request={ {
							path: '/wppack/v1/scheduler/settings/site',
							method: 'POST',
						} }
						onSuccess={ ( next ) => {
							setResponse( next );
							return {
								intent: 'success',
								title: __(
									'EventBridge is used on this site.',
									'wppack-scheduler'
								),
							};
						} }
						failure={ __(
							'Failed to save settings.',
							'wppack-scheduler'
						) }
						disabled={ settings.isDirty }
					>
						{ __( 'Use on This Site', 'wppack-scheduler' ) }
					</RequestButton>
				)
			}
		/>
	);
}
