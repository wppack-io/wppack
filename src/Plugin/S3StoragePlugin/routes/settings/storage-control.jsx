import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { starFilled } from '@wordpress/icons';
import { Badge } from '@wordpress/ui';
import {
	collectionControl,
	definitionElements,
	definitionFields,
	resetProviderFields,
	translateDefinition,
} from '@wppack/settings';

const TEXT_DOMAIN = 'wppack-storage';

const BUCKET_NAME = '^[a-z0-9][a-z0-9._\\-]*$';

/**
 * Creates the `Edit` of the list of storages.
 *
 * @param {Object} definitions Storage definitions keyed by scheme.
 */
export function createStorageControl( definitions ) {
	const getDefinitions = ( provider ) => definitions[ provider ]?.fields ?? [];

	/** What tells the storages of a provider apart, such as the bucket. */
	const getName = ( { provider, fields } ) =>
		getDefinitions( provider )
			.filter( ( { isIdentifier } ) => isIdentifier )
			.map( ( { name } ) => fields[ name ] )
			.join( '/' );

	const getFields = ( provider, { others, isNew, isReadonly } ) => [
		{
			id: 'provider',
			label: __( 'Provider', 'wppack-storage' ),
			type: 'text',
			elements: definitionElements( definitions, {
				textDomain: TEXT_DOMAIN,
				last: [ 'local' ],
			} ),
			isValid: { required: true },
			isDisabled: ! isNew,
		},
		...definitionFields(
			getDefinitions( provider ).filter(
				( { isIdentifier } ) => isIdentifier
			),
			{ textDomain: TEXT_DOMAIN, isDisabled: ! isNew }
		).map( ( field ) => ( {
			...field,
			isValid: {
				...field.isValid,
				...( field.id === 'fields.bucket' && { pattern: BUCKET_NAME } ),
				custom: ( item ) =>
					others.some(
						( other ) =>
							other.provider === item.provider &&
							getName( other ) === getName( item )
					)
						? __( 'This storage already exists.', 'wppack-storage' )
						: null,
			},
		} ) ),
		...definitionFields(
			getDefinitions( provider ).filter(
				( { isIdentifier } ) => ! isIdentifier
			),
			{ textDomain: TEXT_DOMAIN, isDisabled: isReadonly }
		),
		{
			id: 'cdnUrl',
			label: __( 'CDN URL', 'wppack-storage' ),
			description: __(
				'CDN base URL for public file access.',
				'wppack-storage'
			),
			type: 'url',
			isDisabled: isReadonly,
		},
	];

	function useStorageForm( { provider }, { others, isNew, isReadonly } ) {
		return useMemo( () => {
			const fields = getFields( provider, { others, isNew, isReadonly } );

			return {
				fields,
				form: { fields: fields.map( ( { id } ) => id ) },
				normalize: ( next, previous ) =>
					resetProviderFields( next, previous, { definitions } ),
			};
			// The dialog is modal: the other storages cannot change while it is open.
			// eslint-disable-next-line react-hooks/exhaustive-deps
		}, [ provider, isNew, isReadonly ] );
	}

	return collectionControl( {
		textDomain: TEXT_DOMAIN,
		addLabel: __( 'Add Storage', 'wppack-storage' ),
		emptyLabel: __(
			'No storage yet. Media is kept on this server.',
			'wppack-storage'
		),
		columns: [
			{
				id: 'name',
				label: __( 'Name', 'wppack-storage' ),
				getValue: ( { item } ) => getName( item ),
			},
			{
				id: 'provider',
				label: __( 'Provider', 'wppack-storage' ),
				getValue: ( { item } ) =>
					translateDefinition(
						definitions[ item.provider ]?.label,
						TEXT_DOMAIN
					) ?? item.provider,
			},
			{
				id: 'isPrimary',
				label: __( 'Use', 'wppack-storage' ),
				render: ( { item } ) =>
					item.isPrimary && (
						<Badge intent="stable">
							{ __( 'Primary', 'wppack-storage' ) }
						</Badge>
					),
			},
			{ id: 'cdnUrl', label: __( 'CDN URL', 'wppack-storage' ) },
		],
		createItem: ( { storages } ) => ( {
			provider: '',
			fields: {},
			cdnUrl: '',
			isPrimary: storages.length === 0,
			readonly: false,
		} ),
		useItemForm: useStorageForm,
		isReadonly: ( { readonly } ) => readonly,
		getActions: ( { data, onChange } ) => [
			{
				id: 'make-primary',
				label: __( 'Make primary', 'wppack-storage' ),
				icon: starFilled,
				isEligible: ( { isPrimary } ) => ! isPrimary,
				callback: ( primary ) =>
					onChange( {
						storages: data.storages.map( ( storage ) => ( {
							...storage,
							isPrimary: storage === primary,
						} ) ),
					} ),
			},
		],
	} );
}
