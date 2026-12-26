import { useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	RequestButton,
	SettingsPage,
	definitionElements,
	definitionFields,
	resetProviderFields,
	section,
	useSettings,
} from '@wppack/settings';
import { SuppressionList } from './SuppressionList';

const TEXT_DOMAIN = 'wppack-mailer';

const parse = ( { provider, fields } ) => ( {
	provider,
	fields: { ...fields },
} );

const getFields = ( { definitions, readonly }, provider ) => [
	{
		id: 'provider',
		label: __( 'Provider', 'wppack-mailer' ),
		type: 'text',
		Edit: 'select',
		elements: definitionElements( definitions, {
			textDomain: TEXT_DOMAIN,
			last: [ 'smtp', 'native', 'dsn' ],
		} ),
		isValid: { required: true },
	},
	...definitionFields( definitions[ provider ]?.fields ?? [], {
		textDomain: TEXT_DOMAIN,
		isDisabled: readonly,
	} ),
];

const describeTest = ( { success, to } ) =>
	success
		? {
				intent: 'success',
				title: sprintf(
					/* translators: %s: Email address. */
					__( 'Test email sent to %s.', 'wppack-mailer' ),
					to
				),
		  }
		: {
				intent: 'error',
				title: __( 'Failed to send test email.', 'wppack-mailer' ),
		  };

export default function App() {
	const settings = useSettings( {
		path: '/wppack/v1/mailer/settings',
		textDomain: TEXT_DOMAIN,
		parse,
		normalize: resetProviderFields,
	} );
	const { response, data, isDirty } = settings;
	const provider = data?.provider;

	const fields = useMemo(
		() => ( response ? getFields( response, provider ) : [] ),
		[ response, provider ]
	);
	const form = useMemo(
		() => ( {
			fields: [
				section(
					'transport',
					__( 'Transport', 'wppack-mailer' ),
					fields.map( ( { id } ) => id )
				),
			],
		} ),
		[ fields ]
	);
	const locked = useMemo(
		() => ( response?.readonly ? { provider: response.source } : {} ),
		[ response ]
	);

	return (
		<SettingsPage
			title={ __( 'Mail Settings', 'wppack-mailer' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
			locked={ locked }
			actions={
				<RequestButton
					settings={ settings }
					request={ { path: '/wppack/v1/mailer/test', method: 'POST' } }
					onSuccess={ describeTest }
					failure={ __( 'Failed to send test email.', 'wppack-mailer' ) }
					disabled={ isDirty || response?.source === 'default' }
				>
					{ __( 'Send Test Email', 'wppack-mailer' ) }
				</RequestButton>
			}
		>
			{ response?.definitions[ provider ]?.capabilities?.includes(
				'suppression'
			) && <SuppressionList settings={ settings } /> }
		</SettingsPage>
	);
}
