import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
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
	const { response } = settings;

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
		/>
	);
}
