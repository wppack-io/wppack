import { useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	SettingsPage,
	fieldValues,
	lockedFields,
	section,
	useSettings,
} from '@wppack/settings';

const parse = ( { settings } ) => fieldValues( settings );

const getRequirements = () => [
	{
		value: 'required',
		label: __( 'Required', 'wppack-passkey-login' ),
	},
	{
		value: 'preferred',
		label: __( 'Preferred', 'wppack-passkey-login' ),
	},
	{
		value: 'discouraged',
		label: __( 'Discouraged', 'wppack-passkey-login' ),
	},
];

/** COSE algorithm identifiers as elements, the recommended ones first. */
const getAlgorithms = () => {
	const limited = ( name ) =>
		sprintf(
			/* translators: %s: Name of an algorithm. */
			__( '%s (limited support)', 'wppack-passkey-login' ),
			name
		);
	const discouraged = ( name ) =>
		sprintf(
			/* translators: %s: Name of an algorithm. */
			__( '%s (not recommended)', 'wppack-passkey-login' ),
			name
		);

	return [
		{ value: '-7', label: 'ES256' },
		{ value: '-257', label: 'RS256' },
		{ value: '-8', label: 'EdDSA' },
		{ value: '-35', label: limited( 'ES384' ) },
		{ value: '-36', label: limited( 'ES512' ) },
		{ value: '-258', label: discouraged( 'RS384' ) },
		{ value: '-259', label: discouraged( 'RS512' ) },
	];
};

const getFields = () => [
	{
		id: 'enabled',
		label: __( 'Enabled', 'wppack-passkey-login' ),
		description: __(
			'Enable passkey authentication on the login page.',
			'wppack-passkey-login'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'rpName',
		label: __( 'Relying Party Name', 'wppack-passkey-login' ),
		description: __(
			'Display name shown in the passkey prompt (e.g. your site name).',
			'wppack-passkey-login'
		),
		type: 'text',
	},
	{
		id: 'rpId',
		label: __( 'Relying Party ID', 'wppack-passkey-login' ),
		description: __(
			'Leave empty to auto-detect. For multisite, the main site domain is used and authentication is performed on the main site, so passkeys work across all subsites regardless of domain.',
			'wppack-passkey-login'
		),
		type: 'text',
	},
	{
		id: 'buttonDisplay',
		label: __( 'Button Display', 'wppack-passkey-login' ),
		description: __(
			'Controls how the passkey login button is displayed.',
			'wppack-passkey-login'
		),
		type: 'text',
		elements: [
			{
				value: 'icon-text',
				label: __( 'Icon + Text', 'wppack-passkey-login' ),
			},
			{
				value: 'icon-left',
				label: __( 'Icon Left + Text', 'wppack-passkey-login' ),
			},
			{
				value: 'icon-only',
				label: __( 'Icon Only', 'wppack-passkey-login' ),
			},
			{
				value: 'text-only',
				label: __( 'Text Only', 'wppack-passkey-login' ),
			},
		],
	},
	{
		id: 'allowSignup',
		label: __( 'Allow Signup', 'wppack-passkey-login' ),
		description: __(
			'Prompt new users to set up a passkey during account activation.',
			'wppack-passkey-login'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'requireUserVerification',
		label: __( 'User Verification', 'wppack-passkey-login' ),
		description: __(
			'Controls whether biometric/PIN verification is required.',
			'wppack-passkey-login'
		),
		type: 'text',
		elements: getRequirements(),
	},
	{
		id: 'maxCredentialsPerUser',
		label: __( 'Max Passkeys per User', 'wppack-passkey-login' ),
		description: __(
			'Maximum number of passkeys a user can register (1–20).',
			'wppack-passkey-login'
		),
		type: 'integer',
		isValid: { required: true, min: 1, max: 20 },
	},
	{
		id: 'algorithms',
		label: __( 'COSE Algorithms', 'wppack-passkey-login' ),
		description: __(
			'Select which COSE algorithms to accept for credential registration.',
			'wppack-passkey-login'
		),
		type: 'array',
		elements: getAlgorithms(),
		getValue: ( { item } ) => item.algorithms.map( String ),
		setValue: ( { value } ) => ( { algorithms: value.map( Number ) } ),
		isValid: { required: true, elements: true },
	},
	{
		id: 'attestation',
		label: __( 'Attestation Conveyance', 'wppack-passkey-login' ),
		description: __(
			'Controls whether the authenticator provides an attestation statement. Enterprise attestation requires pre-registration with the authenticator vendor.',
			'wppack-passkey-login'
		),
		type: 'text',
		elements: [
			{ value: 'none', label: __( 'None', 'wppack-passkey-login' ) },
			{
				value: 'indirect',
				label: __( 'Indirect', 'wppack-passkey-login' ),
			},
			{ value: 'direct', label: __( 'Direct', 'wppack-passkey-login' ) },
			{
				value: 'enterprise',
				label: __( 'Enterprise', 'wppack-passkey-login' ),
			},
		],
	},
	{
		id: 'authenticatorAttachment',
		label: __( 'Authenticator Attachment', 'wppack-passkey-login' ),
		description: __(
			'Restrict which authenticator types are allowed.',
			'wppack-passkey-login'
		),
		type: 'text',
		elements: [
			{ value: '', label: __( 'Any', 'wppack-passkey-login' ) },
			{
				value: 'platform',
				label: __(
					'Platform (built-in biometrics)',
					'wppack-passkey-login'
				),
			},
			{
				value: 'cross-platform',
				label: __(
					'Cross-platform (security keys)',
					'wppack-passkey-login'
				),
			},
		],
	},
	{
		id: 'timeout',
		label: __( 'Ceremony Timeout', 'wppack-passkey-login' ),
		description: __(
			'Timeout in milliseconds (1000 - 300000).',
			'wppack-passkey-login'
		),
		type: 'integer',
		isValid: { required: true, min: 1000, max: 300000 },
	},
	{
		id: 'residentKey',
		label: __( 'Resident Key', 'wppack-passkey-login' ),
		description: __(
			'Controls whether a discoverable credential (resident key) is required. Passkeys may not work when it is discouraged.',
			'wppack-passkey-login'
		),
		type: 'text',
		elements: getRequirements(),
	},
];

const getForm = () => ( {
	fields: [
		section( 'general', __( 'General', 'wppack-passkey-login' ), [
			'enabled',
			'rpName',
			'rpId',
			'buttonDisplay',
		] ),
		section( 'security', __( 'Security', 'wppack-passkey-login' ), [
			'allowSignup',
			'requireUserVerification',
			'maxCredentialsPerUser',
		] ),
		section(
			'advanced',
			__( 'Advanced', 'wppack-passkey-login' ),
			[
				'algorithms',
				'attestation',
				'authenticatorAttachment',
				'timeout',
				'residentKey',
			],
			{ collapsed: true }
		),
	],
} );

export default function App() {
	const settings = useSettings( {
		path: '/wppack/v1/passkey-login/settings',
		textDomain: 'wppack-passkey-login',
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
			title={ __( 'Passkey Login Settings', 'wppack-passkey-login' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
			locked={ locked }
		/>
	);
}
