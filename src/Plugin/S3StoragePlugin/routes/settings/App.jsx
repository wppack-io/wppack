import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
import { SettingsPage, section, useSettings } from '@wppack/settings';
import { createStorageControl } from './storage-control';

const TEXT_DOMAIN = 'wppack-storage';

// PHP encodes a storage without field values as a list.
const parse = ( { storages, uploadsPath, malwareScan } ) => ( {
	storages: storages.map( ( storage ) => ( {
		...storage,
		fields: { ...storage.fields },
	} ) ),
	uploadsPath,
	malwareScan: { ...malwareScan },
} );

const getLocked = ( { uploadsPathReadonly, malwareScanReadonlyFields } ) => ( {
	...( uploadsPathReadonly && { uploadsPath: 'constant' } ),
	...Object.fromEntries(
		Object.entries( malwareScanReadonlyFields ?? {} )
			.filter( ( [ , isReadonly ] ) => isReadonly )
			.map( ( [ name ] ) => [ `malwareScan.${ name }`, 'constant' ] )
	),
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
	{
		id: 'malwareScan.enabled',
		label: __( 'Require Malware Scan', 'wppack-storage' ),
		description: __(
			'Upload files under the staging prefix and move them into the uploads path only after Amazon GuardDuty Malware Protection for S3 has scanned them clean. Protect the staging prefix with a malware protection plan that tags objects first.',
			'wppack-storage'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'malwareScan.stagingPrefix',
		label: __( 'Staging Prefix', 'wppack-storage' ),
		description: __(
			'Key prefix, from the bucket root, that files are uploaded under until they are scanned. It must be outside the uploads path and must not overlap the quarantine prefix.',
			'wppack-storage'
		),
		type: 'text',
		isDisabled: ( { item } ) => ! item.malwareScan?.enabled,
	},
	{
		id: 'malwareScan.infectedAction',
		label: __( 'Infected Files', 'wppack-storage' ),
		type: 'text',
		elements: [
			{
				value: 'quarantine',
				label: __( 'Move to quarantine', 'wppack-storage' ),
			},
			{ value: 'delete', label: __( 'Delete', 'wppack-storage' ) },
		],
		isDisabled: ( { item } ) => ! item.malwareScan?.enabled,
	},
	{
		id: 'malwareScan.quarantinePrefix',
		label: __( 'Quarantine Prefix', 'wppack-storage' ),
		description: __(
			'Key prefix, from the bucket root and outside the uploads path, that infected files are moved under.',
			'wppack-storage'
		),
		type: 'text',
		isDisabled: ( { item } ) =>
			! item.malwareScan?.enabled ||
			item.malwareScan?.infectedAction === 'delete',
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
		section(
			'malware-scan',
			__( 'Malware Scan', 'wppack-storage' ),
			[
				'malwareScan.enabled',
				'malwareScan.stagingPrefix',
				'malwareScan.infectedAction',
				'malwareScan.quarantinePrefix',
			]
		),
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
		() => ( response ? getLocked( response ) : {} ),
		[ response ]
	);

	return (
		<SettingsPage
			title={ __( 'Storage Settings', 'wppack-storage' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
			locked={ locked }
		>
			{ response?.malwareScanError && (
				<Notice.Root intent="error">
					<Notice.Title>
						{ __(
							'Direct uploads are refused: the malware scan settings would let unscanned files into the uploads path.',
							'wppack-storage'
						) }
					</Notice.Title>
					<Notice.Description>
						{ response.malwareScanError }
					</Notice.Description>
				</Notice.Root>
			) }
		</SettingsPage>
	);
}
