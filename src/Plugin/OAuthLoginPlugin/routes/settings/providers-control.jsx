import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Badge, Stack } from '@wordpress/ui';
import {
	collectionControl,
	definitionElements,
	secretControl,
} from '@wppack/settings';
import { LoginButton, ProviderIcon } from './login-button';

const TEXT_DOMAIN = 'wppack-oauth-login';

const SLUG = '^[a-z0-9]+(-[a-z0-9]+)*$';

const getStyleLabels = () => ( {
	light: __( 'Light', 'wppack-oauth-login' ),
	dark: __( 'Dark', 'wppack-oauth-login' ),
	neutral: __( 'Neutral', 'wppack-oauth-login' ),
	white: __( 'White', 'wppack-oauth-login' ),
	black: __( 'Black', 'wppack-oauth-login' ),
	brand: __( 'Brand', 'wppack-oauth-login' ),
	blurple: __( 'Blurple', 'wppack-oauth-login' ),
	purple: __( 'Purple', 'wppack-oauth-login' ),
} );

const getUniqueName = ( type, providers ) => {
	const names = providers.map( ( { name } ) => name );
	let name = type;

	for ( let number = 1; names.includes( name ); number++ ) {
		name = `${ type }-${ number }`;
	}

	return name;
};

/** Fields that only some types of providers have. */
const getTypeFields = () => [
	{
		id: 'tenant_id',
		label: __( 'Tenant ID', 'wppack-oauth-login' ),
		type: 'text',
	},
	{
		id: 'domain',
		label: __( 'Domain', 'wppack-oauth-login' ),
		type: 'text',
	},
	{
		id: 'discovery_url',
		label: __( 'Discovery URL', 'wppack-oauth-login' ),
		type: 'url',
	},
	{
		id: 'hosted_domain',
		label: __( 'Hosted Domain', 'wppack-oauth-login' ),
		description: __(
			'Restrict to Google Workspace domain.',
			'wppack-oauth-login'
		),
		type: 'text',
	},
];

/**
 * Creates the `Edit` of the list of providers.
 *
 * @param {Object} response             What the REST API sent.
 * @param {string} response.siteUrl     URL of the site.
 * @param {Object} response.definitions Provider definitions keyed by type.
 * @param {Object} response.icons       Logos keyed by type.
 * @param {Object} response.styles      Button styles keyed by type.
 */
export function createProvidersControl( {
	siteUrl,
	definitions,
	icons,
	styles,
	global: { autoProvision },
} ) {
	const styleLabels = getStyleLabels();
	const types = definitionElements(
		Object.fromEntries(
			Object.entries( definitions ).map(
				( [ type, { dropdownLabel } ] ) => [
					type,
					{ scheme: type, label: dropdownLabel },
				]
			)
		),
		[ 'oidc' ]
	);

	const getStyle = ( { type, button_style: style } ) =>
		styles[ type ]?.[ style ] ?? Object.values( styles[ type ] ?? {} )[ 0 ];

	const getFields = ( type, { others, isNew, isReadonly, data } ) => {
		const {
			requiredFields = [],
			optionalFields = [],
			defaultScopes = [],
		} = definitions[ type ] ?? {};

		return [
			{
				id: 'type',
				label: __( 'Type', 'wppack-oauth-login' ),
				type: 'text',
				Edit: 'select',
				elements: types,
				isValid: { required: true },
				isDisabled: ! isNew,
			},
			{
				id: 'name',
				label: __( 'Name', 'wppack-oauth-login' ),
				description: __(
					'Provider identifier used in URLs. It cannot be changed later.',
					'wppack-oauth-login'
				),
				type: 'text',
				isValid: {
					required: true,
					pattern: SLUG,
					custom: ( { name } ) =>
						others.some( ( other ) => other.name === name )
							? __(
									'Another provider has this name.',
									'wppack-oauth-login'
							  )
							: null,
				},
				isDisabled: ! isNew,
			},
			{
				id: 'callbackUrl',
				label: __( 'Callback URL', 'wppack-oauth-login' ),
				description: __(
					'Register this URL with the provider.',
					'wppack-oauth-login'
				),
				type: 'text',
				readOnly: true,
				getValue: ( { item: { name } } ) =>
					siteUrl + data.callbackPath.replace( '{provider}', name ),
			},
			{
				id: 'client_id',
				label: __( 'Client ID', 'wppack-oauth-login' ),
				type: 'text',
				isValid: { required: true },
			},
			{
				id: 'client_secret',
				label: __( 'Client Secret', 'wppack-oauth-login' ),
				type: 'text',
				Edit: secretControl( TEXT_DOMAIN ),
			},
			...getTypeFields()
				.filter( ( { id } ) =>
					[ ...requiredFields, ...optionalFields ].includes( id )
				)
				.map( ( field ) => ( {
					...field,
					isValid: { required: requiredFields.includes( field.id ) },
				} ) ),
			{
				id: 'scopes',
				label: __( 'Scopes', 'wppack-oauth-login' ),
				description: __(
					'Space-separated. Leave empty for defaults.',
					'wppack-oauth-login'
				),
				type: 'text',
				placeholder: defaultScopes.join( ' ' ),
			},
			{
				id: 'auto_provision',
				label: __( 'Auto-create Users', 'wppack-oauth-login' ),
				type: 'boolean',
				Edit: 'toggle',
			},
			{
				id: 'link_existing_users',
				label: __( 'Link Existing Users by Email', 'wppack-oauth-login' ),
				description: __(
					'When a login matches a WordPress user by email who has not linked this provider. Users can always link an account from their profile. With SSO only, users who existed before SSO (or were created by SCIM) cannot log in until they do: choose "Always" for a provider whose addresses your organisation controls (Entra ID with your tenant ID sends no verified flag).',
					'wppack-oauth-login'
				),
				type: 'text',
				elements: [
					{
						value: 'verified_email',
						label: __(
							'Only when the provider verified the email',
							'wppack-oauth-login'
						),
					},
					{
						value: 'email',
						label: __(
							'Always (the provider controls the addresses)',
							'wppack-oauth-login'
						),
					},
					{
						value: 'never',
						label: __(
							'Never (link from the profile)',
							'wppack-oauth-login'
						),
					},
				],
				getValue: ( { item } ) =>
					item.link_existing_users || 'verified_email',
			},
			{
				id: 'label',
				label: __( 'Label', 'wppack-oauth-login' ),
				type: 'text',
			},
			...( styles[ type ]
				? [
						{
							id: 'button_style',
							label: __( 'Button Style', 'wppack-oauth-login' ),
							type: 'text',
							elements: Object.keys( styles[ type ] ).map(
								( value ) => ( {
									value,
									label: styleLabels[ value ] ?? value,
								} )
							),
							getValue: ( { item } ) =>
								item.button_style ||
								Object.keys( styles[ type ] )[ 0 ],
						},
				  ]
				: [] ),
			{
				id: 'preview',
				label: __( 'Login Button Preview', 'wppack-oauth-login' ),
				readOnly: true,
				getValue: ( { item } ) => item.label || item.name,
				render: ( { item } ) => (
					<LoginButton
						label={ item.label || item.name }
						svg={ icons[ item.type ] }
						style={ getStyle( item ) }
						display={ data.buttonDisplay }
					/>
				),
			},
		].map( ( field ) =>
			isReadonly ? { ...field, isDisabled: true } : field
		);
	};

	const normalize = ( next, previous, others ) =>
		next.type === previous.type
			? next
			: {
					...next,
					name: next.type && getUniqueName( next.type, others ),
					label: definitions[ next.type ]?.label ?? '',
					button_style: null,
			  };

	function useProviderForm( { type }, { data, others, isNew, isReadonly } ) {
		return useMemo( () => {
			const fields = getFields( type, {
				data,
				others,
				isNew,
				isReadonly,
			} );

			return {
				fields,
				form: {
					fields: type ? fields.map( ( { id } ) => id ) : [ 'type' ],
				},
				normalize: ( next, previous ) =>
					normalize( next, previous, others ),
			};
			// The dialog is modal: the rest of the page cannot change while it is open.
			// eslint-disable-next-line react-hooks/exhaustive-deps
		}, [ type, isNew, isReadonly ] );
	}

	return collectionControl( {
		textDomain: TEXT_DOMAIN,
		addLabel: __( 'Add Provider', 'wppack-oauth-login' ),
		emptyLabel: __(
			'No provider yet. Add one to let users log in with it.',
			'wppack-oauth-login'
		),
		isOrdered: true,
		columns: [
			{
				id: 'label',
				label: __( 'Label', 'wppack-oauth-login' ),
				getValue: ( { item } ) => item.label || item.name,
				render: ( { item } ) => (
					<Stack align="center" gap="sm">
						<ProviderIcon
							svg={ icons[ item.type ] }
							color={ Object.values( styles[ item.type ] ?? {} )[ 0 ]?.icon }
						/>
						{ item.label || item.name }
					</Stack>
				),
			},
			{
				id: 'type',
				label: __( 'Type', 'wppack-oauth-login' ),
				getValue: ( { item } ) =>
					definitions[ item.type ]?.dropdownLabel ?? item.type,
			},
			{
				id: 'name',
				label: __( 'Name', 'wppack-oauth-login' ),
				render: ( { item } ) => (
					<Stack align="center" gap="sm">
						{ item.name }
						{ item.readonly && (
							<Badge intent="informational">
								{ __(
									'Set in the configuration',
									'wppack-oauth-login'
								) }
							</Badge>
						) }
					</Stack>
				),
			},
		],
		createItem: () => ( {
			name: '',
			type: '',
			client_id: '',
			client_secret: '',
			label: '',
			scopes: '',
			auto_provision: autoProvision.value,
			link_existing_users: 'verified_email',
		} ),
		useItemForm: useProviderForm,
		isReadonly: ( { readonly } ) => Boolean( readonly ),
	} );
}
