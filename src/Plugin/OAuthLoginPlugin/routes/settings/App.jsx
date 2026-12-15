import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	SettingsPage,
	fieldValues,
	lockedFields,
	section,
	useSettings,
} from '@wppack/settings';
import { createProvidersControl } from './providers-control';

const PATH = '^/.+';

const parse = ( { global, providers } ) => ( {
	...fieldValues( global ),
	providers: Object.entries( providers ).map(
		( [ name, { readonly, fields } ] ) => ( { name, readonly, ...fields } )
	),
} );

const serialize = ( { providers, ...global }, response ) => {
	const names = providers.map( ( { name } ) => name );

	return {
		global,
		providers: Object.fromEntries(
			providers.map( ( { name, readonly, ...fields } ) => [ name, fields ] )
		),
		providerOrder: names,
		deletedProviders: Object.keys( response.providers ).filter(
			( name ) => ! names.includes( name )
		),
	};
};

const pathField = ( id, label, siteUrl ) => ( {
	id,
	label,
	type: 'text',
	Edit: { control: 'text', prefix: siteUrl },
	isValid: { required: true, pattern: PATH },
} );

const getFields = ( response ) => [
	{
		id: 'providers',
		label: __( 'Providers', 'wppack-oauth-login' ),
		Edit: createProvidersControl( response ),
	},
	{
		id: 'ssoOnly',
		label: __( 'SSO Only Mode', 'wppack-oauth-login' ),
		description: __( 'Disable WordPress login form.', 'wppack-oauth-login' ),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'autoProvision',
		label: __( 'Auto-create Users', 'wppack-oauth-login' ),
		description: __(
			'Global default. Can be overridden per provider.',
			'wppack-oauth-login'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'buttonDisplay',
		label: __( 'Button Display', 'wppack-oauth-login' ),
		type: 'text',
		elements: [
			{
				value: 'icon-text',
				label: __( 'Icon + Text', 'wppack-oauth-login' ),
			},
			{
				value: 'icon-left',
				label: __( 'Icon Left + Text', 'wppack-oauth-login' ),
			},
			{
				value: 'icon-only',
				label: __( 'Icon Only', 'wppack-oauth-login' ),
			},
			{
				value: 'text-only',
				label: __( 'Text Only', 'wppack-oauth-login' ),
			},
		],
	},
	pathField(
		'authorizePath',
		__( 'Authorize Path', 'wppack-oauth-login' ),
		response.siteUrl
	),
	pathField(
		'callbackPath',
		__( 'Callback Path', 'wppack-oauth-login' ),
		response.siteUrl
	),
	pathField(
		'verifyPath',
		__( 'Verify Path', 'wppack-oauth-login' ),
		response.siteUrl
	),
];

const getForm = () => ( {
	fields: [
		section(
			'providers-section',
			__( 'Providers', 'wppack-oauth-login' ),
			[ 'providers' ],
			{
				description: __(
					'The login form shows the providers in this order.',
					'wppack-oauth-login'
				),
			}
		),
		section( 'login', __( 'Login', 'wppack-oauth-login' ), [
			'ssoOnly',
			'autoProvision',
			'buttonDisplay',
		] ),
		section(
			'endpoints',
			__( 'Endpoints', 'wppack-oauth-login' ),
			[ 'authorizePath', 'callbackPath', 'verifyPath' ],
			{ collapsed: true }
		),
	],
} );

export default function App() {
	const settings = useSettings( {
		path: '/wppack/v1/oauth-login/settings',
		textDomain: 'wppack-oauth-login',
		parse,
		serialize,
	} );
	const { response } = settings;

	const fields = useMemo(
		() => ( response ? getFields( response ) : [] ),
		[ response ]
	);
	const form = useMemo( getForm, [] );
	const locked = useMemo(
		() => ( response ? lockedFields( response.global ) : {} ),
		[ response ]
	);

	return (
		<SettingsPage
			title={ __( 'OAuth Login Settings', 'wppack-oauth-login' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
			locked={ locked }
		/>
	);
}
