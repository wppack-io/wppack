import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	RequestButton,
	SettingsPage,
	fieldValues,
	lockedFields,
	secretControl,
	section,
	useSettings,
} from '@wppack/settings';

const TEXT_DOMAIN = 'wppack-saml-login';

const parse = ( { fields } ) => fieldValues( fields );

const textField = ( id, label, options ) => ( {
	id,
	label,
	type: 'text',
	...options,
} );

const toggleField = ( id, label, description ) => ( {
	id,
	label,
	description,
	type: 'boolean',
	Edit: 'toggle',
} );

const pathField = ( id, label, siteUrl ) =>
	textField( id, label, {
		Edit: { control: 'text', prefix: siteUrl },
		isValid: { required: true, pattern: '^/.+' },
	} );

const getIdentityProviderFields = () => [
	textField( 'idpEntityId', __( 'Entity ID', 'wppack-saml-login' ) ),
	textField( 'idpSsoUrl', __( 'SSO URL', 'wppack-saml-login' ), {
		type: 'url',
	} ),
	textField( 'idpSloUrl', __( 'SLO URL', 'wppack-saml-login' ), {
		type: 'url',
		description: __( 'Single Logout URL (optional)', 'wppack-saml-login' ),
	} ),
	textField( 'idpX509Cert', __( 'X.509 Certificate', 'wppack-saml-login' ), {
		description: __( 'PEM format.', 'wppack-saml-login' ),
		Edit: secretControl( TEXT_DOMAIN, { rows: 4 } ),
	} ),
	textField(
		'idpCertFingerprint',
		__( 'Certificate Fingerprint', 'wppack-saml-login' ),
		{ Edit: secretControl( TEXT_DOMAIN ) }
	),
];

const getServiceProviderFields = ( siteUrl ) => [
	textField( 'spEntityId', __( 'Entity ID', 'wppack-saml-login' ), {
		description: __( 'Defaults to site URL if empty.', 'wppack-saml-login' ),
		placeholder: siteUrl,
	} ),
	pathField(
		'metadataPath',
		__( 'Metadata Path', 'wppack-saml-login' ),
		siteUrl
	),
	pathField( 'acsPath', __( 'ACS Path', 'wppack-saml-login' ), siteUrl ),
	pathField( 'sloPath', __( 'SLO Path', 'wppack-saml-login' ), siteUrl ),
	textField( 'spNameIdFormat', __( 'NameID Format', 'wppack-saml-login' ), {
		elements: [
			{
				value: 'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified',
				label: __( 'Unspecified', 'wppack-saml-login' ),
			},
			{
				value: 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
				label: __( 'Email Address', 'wppack-saml-login' ),
			},
			{
				value: 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
				label: __( 'Persistent', 'wppack-saml-login' ),
			},
			{
				value: 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
				label: __( 'Transient', 'wppack-saml-login' ),
			},
		],
	} ),
];

const getSecurityFields = () => [
	toggleField(
		'strict',
		__( 'Strict Mode', 'wppack-saml-login' ),
		__(
			'Reject responses that do not follow the SAML specification.',
			'wppack-saml-login'
		)
	),
	toggleField(
		'wantAssertionsSigned',
		__( 'Require Signed Assertions', 'wppack-saml-login' )
	),
];

const getProvisioningFields = () => [
	toggleField(
		'autoProvision',
		__( 'Auto-create Users', 'wppack-saml-login' ),
		__(
			'Create a WordPress user on the first login.',
			'wppack-saml-login'
		)
	),
	{
		id: 'linkExistingUsers',
		label: __( 'Link Existing Users', 'wppack-saml-login' ),
		description: __(
			'When a login matches a WordPress user by email or login who has not linked a SAML account. Choose "Always" only if your IdP controls those values: anyone who can set them there can take over the account. Users created by SCIM are linked when the NameID is their username. Other users link their account from their profile: with SSO only and "Never", users who existed before SSO cannot log in until they do.',
			'wppack-saml-login'
		),
		type: 'text',
		elements: [
			{
				value: 'never',
				label: __(
					'Never (users link from their profile)',
					'wppack-saml-login'
				),
			},
			{
				value: 'email',
				label: __(
					'Always (the IdP controls the addresses)',
					'wppack-saml-login'
				),
			},
		],
		getValue: ( { item } ) =>
			item.linkExistingUsers === 'email' ? 'email' : 'never',
	},
	textField(
		'emailAttribute',
		__( 'Email Attribute', 'wppack-saml-login' )
	),
	textField(
		'firstNameAttribute',
		__( 'First Name Attribute', 'wppack-saml-login' )
	),
	textField(
		'lastNameAttribute',
		__( 'Last Name Attribute', 'wppack-saml-login' )
	),
	textField(
		'displayNameAttribute',
		__( 'Display Name Attribute', 'wppack-saml-login' )
	),
];

const getAdvancedFields = () => [
	toggleField(
		'ssoOnly',
		__( 'SSO Only Mode', 'wppack-saml-login' ),
		__(
			'Disable WordPress login form and redirect to SAML IdP.',
			'wppack-saml-login'
		)
	),
	toggleField( 'debug', __( 'Debug Mode', 'wppack-saml-login' ) ),
	toggleField(
		'allowRepeatAttributeName',
		__( 'Allow Repeat Attribute Name', 'wppack-saml-login' )
	),
];

/** Returns the fields, and the form that lays them out section by section. */
const describeSettings = ( { siteUrl } ) => {
	const sections = [
		{
			id: 'idp',
			label: __( 'Identity Provider (IdP)', 'wppack-saml-login' ),
			fields: getIdentityProviderFields(),
		},
		{
			id: 'sp',
			label: __( 'Service Provider (SP)', 'wppack-saml-login' ),
			fields: getServiceProviderFields( siteUrl ),
		},
		{
			id: 'security',
			label: __( 'Security', 'wppack-saml-login' ),
			fields: getSecurityFields(),
		},
		{
			id: 'provisioning',
			label: __( 'User Provisioning', 'wppack-saml-login' ),
			fields: getProvisioningFields(),
		},
		{
			id: 'advanced',
			label: __( 'Advanced', 'wppack-saml-login' ),
			fields: getAdvancedFields(),
			collapsed: true,
		},
	];

	return {
		fields: sections.flatMap( ( { fields } ) => fields ),
		form: {
			fields: sections.map( ( { id, label, fields, collapsed } ) =>
				section(
					id,
					label,
					fields.map( ( field ) => field.id ),
					{ collapsed }
				)
			),
		},
	};
};

const downloadMetadata = async ( response ) => {
	const url = URL.createObjectURL( await response.blob() );

	Object.assign( document.createElement( 'a' ), {
		href: url,
		download: 'sp-metadata.xml',
	} ).click();
	URL.revokeObjectURL( url );
};

export default function App() {
	const settings = useSettings( {
		path: '/wppack/v1/saml-login/settings',
		textDomain: TEXT_DOMAIN,
		parse,
	} );
	const { response, isDirty } = settings;

	const { fields, form } = useMemo(
		() => ( response ? describeSettings( response ) : {} ),
		[ response ]
	);
	const locked = useMemo(
		() => ( response ? lockedFields( response.fields ) : {} ),
		[ response ]
	);

	return (
		<SettingsPage
			title={ __( 'SAML Login Settings', 'wppack-saml-login' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
			locked={ locked }
			actions={
				<RequestButton
					settings={ settings }
					request={ {
						path: '/wppack/v1/saml-login/metadata',
						parse: false,
					} }
					onSuccess={ downloadMetadata }
					failure={ __(
						'Failed to download metadata. Ensure SAML is configured.',
						'wppack-saml-login'
					) }
					disabled={ isDirty }
				>
					{ __( 'Download SP Metadata', 'wppack-saml-login' ) }
				</RequestButton>
			}
		/>
	);
}
