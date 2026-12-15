import apiFetch from '@wordpress/api-fetch';
import { DataForm, DataViews, useFormValidity } from '@wordpress/dataviews';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { pencil, trash } from '@wordpress/icons';
import { Button, Notice, Spinner, Stack, Text } from '@wordpress/ui';
import { createPasskey } from './webauthn';

const CREDENTIALS = '/wppack/v1/passkey/credentials';

const VIEW = {
	type: 'table',
	titleField: 'deviceName',
	fields: [ 'backupEligible', 'createdAt', 'lastUsedAt' ],
	layout: { enableMoving: false },
};

const getFields = () =>
	[
		{
			id: 'deviceName',
			label: __( 'Name', 'wppack-passkey-login' ),
			type: 'text',
			getValue: ( { item } ) =>
				item.deviceName || __( 'Unnamed', 'wppack-passkey-login' ),
		},
		{
			id: 'backupEligible',
			label: __( 'Type', 'wppack-passkey-login' ),
			getValue: ( { item } ) =>
				item.backupEligible
					? __( 'Synced', 'wppack-passkey-login' )
					: __( 'Device-bound', 'wppack-passkey-login' ),
		},
		{
			id: 'createdAt',
			label: __( 'Registered', 'wppack-passkey-login' ),
			type: 'date',
		},
		{
			id: 'lastUsedAt',
			label: __( 'Last Used', 'wppack-passkey-login' ),
			type: 'date',
		},
	].map( ( field ) => ( {
		enableSorting: false,
		enableHiding: false,
		filterBy: false,
		...field,
	} ) );

const RENAME_FORM = { fields: [ 'deviceName' ] };

const getRenameFields = () => [
	{
		id: 'deviceName',
		label: __( 'Name', 'wppack-passkey-login' ),
		type: 'text',
		isValid: { required: true },
	},
];

function DialogActions( { children, onCancel } ) {
	return (
		<Stack justify="flex-end" gap="sm">
			<Button variant="minimal" tone="neutral" onClick={ onCancel }>
				{ __( 'Cancel', 'wppack-passkey-login' ) }
			</Button>
			{ children }
		</Stack>
	);
}

function RenameDialog( { passkey, onSubmit, onClose } ) {
	const [ data, setData ] = useState( {
		deviceName: passkey.deviceName ?? '',
	} );
	const fields = useMemo( getRenameFields, [] );
	const { validity, isValid } = useFormValidity( data, fields, RENAME_FORM );

	return (
		<form
			onSubmit={ ( event ) => {
				event.preventDefault();
				onSubmit( data );
				onClose();
			} }
		>
			<Stack direction="column" gap="xl">
				<DataForm
					data={ data }
					fields={ fields }
					form={ RENAME_FORM }
					validity={ validity }
					onChange={ setData }
				/>
				<DialogActions onCancel={ onClose }>
					<Button type="submit" disabled={ ! isValid }>
						{ __( 'Save', 'wppack-passkey-login' ) }
					</Button>
				</DialogActions>
			</Stack>
		</form>
	);
}

function DeleteDialog( { onConfirm, onClose } ) {
	return (
		<Stack direction="column" gap="xl">
			<Text>
				{ __(
					'Are you sure you want to delete this passkey? This action cannot be undone.',
					'wppack-passkey-login'
				) }
			</Text>
			<DialogActions onCancel={ onClose }>
				<Button
					onClick={ () => {
						onConfirm();
						onClose();
					} }
				>
					{ __( 'Delete', 'wppack-passkey-login' ) }
				</Button>
			</DialogActions>
		</Stack>
	);
}

/**
 * The passkeys of the current user.
 *
 * @param {Object} props
 * @param {number} props.maxPasskeys How many passkeys a user can register.
 */
export default function App( { maxPasskeys } ) {
	const [ passkeys, setPasskeys ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ isRegistering, setIsRegistering ] = useState( false );
	const fields = useMemo( getFields, [] );

	const load = useCallback( async () => {
		try {
			setPasskeys( await apiFetch( { path: CREDENTIALS } ) );
		} catch {
			setPasskeys( ( current ) => current ?? [] );
			setNotice( {
				intent: 'error',
				title: __( 'Failed to load passkeys.', 'wppack-passkey-login' ),
			} );
		}
	}, [] );

	useEffect( () => {
		load();
	}, [ load ] );

	/** Runs a change, reports its result and shows the new state. */
	const change = async ( request, success, getFailure ) => {
		setNotice( null );
		try {
			await request();
			setNotice( success && { intent: 'success', title: success } );
			await load();
		} catch ( error ) {
			setNotice( { intent: 'error', title: getFailure( error ) } );
		}
	};

	const register = async () => {
		setIsRegistering( true );
		await change(
			async () => {
				const options = await apiFetch( {
					path: '/wppack/v1/passkey/register/options',
					method: 'POST',
				} );

				await apiFetch( {
					path: '/wppack/v1/passkey/register/verify',
					method: 'POST',
					data: await createPasskey( options ),
				} );
			},
			__( 'Passkey registered successfully.', 'wppack-passkey-login' ),
			( { name } ) =>
				name === 'NotAllowedError'
					? __(
							'Registration was cancelled.',
							'wppack-passkey-login'
					  )
					: __(
							'Failed to register passkey.',
							'wppack-passkey-login'
					  )
		);
		setIsRegistering( false );
	};

	const actions = [
		{
			id: 'rename',
			label: __( 'Rename', 'wppack-passkey-login' ),
			icon: pencil,
			isPrimary: true,
			modalHeader: __( 'Edit Passkey Name', 'wppack-passkey-login' ),
			modalSize: 'small',
			RenderModal: ( { items: [ passkey ], closeModal } ) => (
				<RenameDialog
					passkey={ passkey }
					onSubmit={ ( data ) =>
						change(
							() =>
								apiFetch( {
									path: `${ CREDENTIALS }/${ passkey.id }`,
									method: 'PUT',
									data,
								} ),
							null,
							() =>
								__(
									'Failed to rename passkey.',
									'wppack-passkey-login'
								)
						)
					}
					onClose={ closeModal }
				/>
			),
		},
		{
			id: 'delete',
			label: __( 'Delete', 'wppack-passkey-login' ),
			icon: trash,
			isPrimary: true,
			modalHeader: __( 'Delete Passkey', 'wppack-passkey-login' ),
			modalSize: 'small',
			RenderModal: ( { items: [ passkey ], closeModal } ) => (
				<DeleteDialog
					onConfirm={ () =>
						change(
							() =>
								apiFetch( {
									path: `${ CREDENTIALS }/${ passkey.id }`,
									method: 'DELETE',
								} ),
							__( 'Passkey deleted.', 'wppack-passkey-login' ),
							() =>
								__(
									'Failed to delete passkey.',
									'wppack-passkey-login'
								)
						)
					}
					onClose={ closeModal }
				/>
			),
		},
	];

	if ( ! passkeys ) {
		return <Spinner />;
	}

	return (
		<Stack direction="column" align="flex-start" gap="lg">
			{ notice && (
				<Notice.Root intent={ notice.intent }>
					<Notice.Title>{ notice.title }</Notice.Title>
					<Notice.CloseIconButton
						label={ __( 'Dismiss', 'wppack-passkey-login' ) }
						onClick={ () => setNotice( null ) }
					/>
				</Notice.Root>
			) }
			{ passkeys.length > 0 ? (
				<div className="wppack-passkey-profile__list">
					<DataViews
						view={ VIEW }
						onChangeView={ () => {} }
						fields={ fields }
						actions={ actions }
						data={ passkeys }
						getItemId={ ( { id } ) => String( id ) }
						paginationInfo={ {
							totalItems: passkeys.length,
							totalPages: 1,
						} }
						defaultLayouts={ { table: true } }
					>
						<DataViews.Layout />
					</DataViews>
				</div>
			) : (
				<Text>
					{ __(
						'No passkeys registered yet. Add one to enable passwordless login.',
						'wppack-passkey-login'
					) }
				</Text>
			) }
			<Button
				variant="outline"
				onClick={ register }
				loading={ isRegistering }
				loadingAnnouncement={ __(
					'Registering',
					'wppack-passkey-login'
				) }
				disabled={ passkeys.length >= maxPasskeys }
			>
				{ __( 'Add Passkey', 'wppack-passkey-login' ) }
			</Button>
		</Stack>
	);
}
