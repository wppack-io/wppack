import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	SettingsPage,
	lockedFields,
	secretControl,
	section,
	useSettings,
} from '@wppack/settings';

const TEXT_DOMAIN = 'wppack-scim';

const ENDPOINTS = [
	'Users',
	'Groups',
	'ServiceProviderConfig',
	'Schemas',
	'ResourceTypes',
];

const parse = ( { settings } ) =>
	Object.fromEntries(
		Object.entries( settings ).map( ( [ id, { value } ] ) => [ id, value ] )
	);

const getFields = ( { baseUrl, roles } ) => [
	{
		id: 'bearerToken',
		label: __( 'Bearer Token', 'wppack-scim' ),
		description: __( 'Token for SCIM API authentication.', 'wppack-scim' ),
		type: 'text',
		Edit: secretControl( TEXT_DOMAIN ),
	},
	{
		id: 'autoProvision',
		label: __( 'Auto Provision', 'wppack-scim' ),
		description: __(
			'Automatically create WordPress users from SCIM requests.',
			'wppack-scim'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'defaultRole',
		label: __( 'Default Role', 'wppack-scim' ),
		type: 'text',
		Edit: 'select',
		elements: Object.entries( roles ).map( ( [ value, label ] ) => ( {
			value,
			label,
		} ) ),
	},
	{
		id: 'allowGroupManagement',
		label: __( 'Allow Group Management', 'wppack-scim' ),
		description: __(
			'Allow SCIM to manage WordPress roles as groups.',
			'wppack-scim'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'allowUserDeletion',
		label: __( 'Allow User Deletion', 'wppack-scim' ),
		description: __(
			'Allow SCIM DELETE requests to remove WordPress users.',
			'wppack-scim'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'maxResults',
		label: __( 'Max Results', 'wppack-scim' ),
		description: __(
			'Maximum number of resources returned per list request (1-1000).',
			'wppack-scim'
		),
		type: 'integer',
		isValid: { required: true, min: 1, max: 1000 },
	},
	...ENDPOINTS.map( ( name ) => ( {
		id: `endpoint${ name }`,
		label: name,
		type: 'text',
		readOnly: true,
		getValue: () => `${ baseUrl }/scim/v2/${ name }`,
	} ) ),
];

const getForm = () => ( {
	fields: [
		section( 'authentication', __( 'Authentication', 'wppack-scim' ), [
			'bearerToken',
		] ),
		section( 'provisioning', __( 'Provisioning', 'wppack-scim' ), [
			'autoProvision',
			'defaultRole',
			'allowGroupManagement',
			'allowUserDeletion',
			'maxResults',
		] ),
		section(
			'endpoints',
			__( 'SCIM Endpoints', 'wppack-scim' ),
			ENDPOINTS.map( ( name ) => ( {
				id: `endpoint${ name }`,
				layout: { type: 'regular', labelPosition: 'side' },
			} ) )
		),
	],
} );

export default function App() {
	const settings = useSettings( {
		path: '/wppack/v1/scim/settings',
		textDomain: TEXT_DOMAIN,
		parse,
	} );
	const { response } = settings;

	const fields = useMemo(
		() => ( response ? getFields( response ) : [] ),
		[ response ]
	);
	const form = useMemo( getForm, [] );
	const locked = useMemo(
		() => ( response ? lockedFields( response.settings ) : {} ),
		[ response ]
	);

	return (
		<SettingsPage
			title={ __( 'SCIM Settings', 'wppack-scim' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
			locked={ locked }
		/>
	);
}
