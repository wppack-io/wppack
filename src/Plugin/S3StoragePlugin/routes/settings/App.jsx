import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { SettingsPage, section, useSettings } from '@wppack/settings';
import { createStorageControl } from './storage-control';

const TEXT_DOMAIN = 'wppack-storage';

// PHP encodes a storage without field values as a list.
const parse = ( { storages, uploadsPath } ) => ( {
	storages: storages.map( ( storage ) => ( {
		...storage,
		fields: { ...storage.fields },
	} ) ),
	uploadsPath,
} );

const getFields = ( { definitions } ) => [
	{
		id: 'storages',
		label: __( 'Storages', 'wppack-storage' ),
		Edit: createStorageControl( definitions ),
	},
	{
		id: 'uploadsPath',
		label: __( 'Uploads Path', 'wppack-storage' ),
		description: __(
			'Path prefix for uploaded files (e.g. wp-content/uploads).',
			'wppack-storage'
		),
		type: 'text',
	},
];

const getForm = () => ( {
	fields: [
		section(
			'storages-section',
			__( 'Storages', 'wppack-storage' ),
			[ 'storages' ],
			{
				description: __(
					'The primary storage is used for WordPress media uploads.',
					'wppack-storage'
				),
			}
		),
		section( 'uploads', __( 'Uploads', 'wppack-storage' ), [
			'uploadsPath',
		] ),
	],
} );

export default function App() {
	const settings = useSettings( {
		path: '/wppack/v1/storage/settings',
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
		() =>
			response?.uploadsPathReadonly ? { uploadsPath: 'constant' } : {},
		[ response ]
	);

	return (
		<SettingsPage
			title={ __( 'Storage Settings', 'wppack-storage' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
			locked={ locked }
		/>
	);
}
