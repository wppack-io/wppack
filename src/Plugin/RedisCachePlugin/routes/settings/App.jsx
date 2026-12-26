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

const TEXT_DOMAIN = 'wppack-cache';

const AWS_ENDPOINT = /\.(cache|memorydb)\.amazonaws\.com/;

const parse = ( { provider, fields, globalOptions } ) => {
	const { readonlyFields, ...options } = globalOptions;

	return {
		provider,
		fields: { ...fields },
		globalOptions: { ...options, maxTtl: options.maxTtl || null },
	};
};

const getLocked = ( { readonly, source, globalOptions } ) => ( {
	...( readonly && { provider: source } ),
	...Object.fromEntries(
		Object.entries( globalOptions.readonlyFields ?? {} )
			.filter( ( [ , isReadonly ] ) => isReadonly )
			.map( ( [ name ] ) => [ `globalOptions.${ name }`, 'constant' ] )
	),
} );

const getProviderFields = ( { definitions, readonly }, provider ) => [
	{
		id: 'provider',
		label: __( 'Provider', 'wppack-cache' ),
		type: 'text',
		Edit: 'select',
		elements: definitionElements( definitions, {
			textDomain: TEXT_DOMAIN,
			last: [ 'apcu', 'dsn' ],
		} ),
		isValid: { required: true },
	},
	...definitionFields( definitions[ provider ]?.fields ?? [], {
		textDomain: TEXT_DOMAIN,
		isDisabled: readonly,
	} ).map( ( field ) =>
		field.id === 'fields.iamAuth' && ! readonly
			? {
					...field,
					description: __(
						'Available for Amazon ElastiCache and MemoryDB endpoints.',
						'wppack-cache'
					),
					isDisabled: ( { item: { fields } } ) =>
						! fields.iamAuth &&
						! AWS_ENDPOINT.test( fields.host ?? fields.nodes ?? '' ),
			  }
			: field
	),
];

const getOptionFields = ( { extensions } ) => {
	const option = ( value, label, extension = value ) => ( {
		value,
		label: extensions[ extension ]
			? label
			: sprintf(
					/* translators: %s: Name of a PHP extension or library. */
					__( '%s (not installed)', 'wppack-cache' ),
					label
			  ),
	} );

	return [
		{
			id: 'globalOptions.prefix',
			label: __( 'Key Prefix', 'wppack-cache' ),
			type: 'text',
		},
		{
			id: 'globalOptions.maxTtl',
			label: __( 'Max TTL', 'wppack-cache' ),
			description: __(
				'Longest time in seconds an entry is kept. Leave empty for no limit.',
				'wppack-cache'
			),
			type: 'integer',
			isValid: { min: 0 },
		},
		{
			id: 'globalOptions.hashAlloptions',
			label: __( 'Hash Alloptions', 'wppack-cache' ),
			description: __(
				'Store the autoloaded options as a hash, so that a change writes a single option.',
				'wppack-cache'
			),
			type: 'boolean',
			Edit: 'toggle',
		},
		{
			id: 'globalOptions.asyncFlush',
			label: __( 'Async Flush', 'wppack-cache' ),
			description: __(
				'Let the server free the memory in the background.',
				'wppack-cache'
			),
			type: 'boolean',
			Edit: 'toggle',
		},
		{
			id: 'globalOptions.compression',
			label: __( 'Compression', 'wppack-cache' ),
			type: 'text',
			elements: [
				{ value: 'none', label: __( 'None', 'wppack-cache' ) },
				option( 'zstd', 'zstd' ),
				option( 'lz4', 'lz4' ),
				option( 'lzf', 'lzf' ),
			],
		},
		{
			id: 'globalOptions.serializer',
			label: __( 'Serializer', 'wppack-cache' ),
			type: 'text',
			elements: [
				{ value: 'none', label: __( 'PHP (default)', 'wppack-cache' ) },
				option( 'igbinary', 'igbinary' ),
				option( 'msgpack', 'msgpack' ),
			],
		},
		{
			id: 'globalOptions.clientLibrary',
			label: __( 'Client Library', 'wppack-cache' ),
			type: 'text',
			elements: [
				{ value: '', label: __( 'Auto-detect', 'wppack-cache' ) },
				option( 'Redis', 'PhpRedis', 'redis' ),
				option( 'Relay\\Relay', 'Relay', 'relay' ),
				option( 'Predis\\Client', 'Predis', 'predis' ),
			],
		},
	];
};

/** Options that only some providers support; the others apply to all. */
const CAPABILITIES = [
	'hashAlloptions',
	'asyncFlush',
	'compression',
	'serializer',
	'clientLibrary',
];

const getForm = ( { definitions }, provider ) => {
	const { fields = [], capabilities = [] } = definitions[ provider ] ?? {};

	return {
		fields: [
			section( 'connection', __( 'Connection', 'wppack-cache' ), [
				'provider',
				...fields.map( ( { name } ) => `fields.${ name }` ),
			] ),
			section( 'options', __( 'Options', 'wppack-cache' ), [
				'globalOptions.prefix',
				'globalOptions.maxTtl',
				...CAPABILITIES.filter( ( name ) =>
					capabilities.includes( name )
				).map( ( name ) => `globalOptions.${ name }` ),
			] ),
		],
	};
};

const describeTest = ( { success } ) =>
	success
		? {
				intent: 'success',
				title: __( 'Connection test passed.', 'wppack-cache' ),
		  }
		: {
				intent: 'error',
				title: __( 'Connection test failed.', 'wppack-cache' ),
		  };

export default function App() {
	const settings = useSettings( {
		path: '/wppack/v1/cache/settings',
		textDomain: TEXT_DOMAIN,
		parse,
		normalize: resetProviderFields,
	} );
	const { response, data, isDirty } = settings;
	const provider = data?.provider;

	const fields = useMemo(
		() =>
			response
				? [
						...getProviderFields( response, provider ),
						...getOptionFields( response ),
				  ]
				: [],
		[ response, provider ]
	);
	const form = useMemo(
		() => ( response ? getForm( response, provider ) : {} ),
		[ response, provider ]
	);
	const locked = useMemo(
		() => ( response ? getLocked( response ) : {} ),
		[ response ]
	);

	return (
		<SettingsPage
			title={ __( 'Cache Settings', 'wppack-cache' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
			locked={ locked }
			actions={
				<RequestButton
					settings={ settings }
					request={ { path: '/wppack/v1/cache/test', method: 'POST' } }
					onSuccess={ describeTest }
					failure={ __( 'Connection test failed.', 'wppack-cache' ) }
					disabled={ isDirty || response?.source === 'default' }
				>
					{ __( 'Test Connection', 'wppack-cache' ) }
				</RequestButton>
			}
		/>
	);
}
