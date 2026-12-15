import { DataForm, useFormValidity } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Notice, Stack } from '@wordpress/ui';
import { mergeEdits, secretControl } from '@wppack/settings';
import { TEMPLATES, getBridge, getBridgeLabel } from '../data/bridges';
import { translate } from '../data/translate';
import { MetricsTable } from './MetricsTable';
import { createDraft, getTemplate, getTemplateKey } from './provider';

const Secret = secretControl( 'wppack-monitoring' );

const getTemplateField = () => ( {
	id: 'template',
	label: __( 'Template', 'wppack-monitoring' ),
	type: 'text',
	elements: TEMPLATES.map( ( template ) => ( {
		value: getTemplateKey( template ),
		label: `${ template.bridgeLabel } – ${ template.label }`,
	} ) ),
	isValid: { required: true },
} );

/** The credentials and options of a bridge, such as the region. */
const getSettingsFields = ( bridge ) => {
	const { formFields, requiredFields } = getBridge( bridge );

	return formFields.map( ( { id, label, description, type, elements } ) => ( {
		id,
		label: translate( label ),
		description: translate( description ),
		type: 'text',
		...( type === 'password' && { Edit: Secret } ),
		elements,
		isValid: { required: requiredFields.includes( id ) },
	} ) );
};

/** What the metrics of an existing provider are about, such as the instance. */
const getDimensionFields = ( { bridge, metrics } ) =>
	Object.entries( metrics[ 0 ]?.dimensions ?? {} ).map(
		( [ name, value ] ) => ( {
			id: `dimension-${ name }`,
			label: translate(
				getBridge( bridge ).dimensionLabels[ name ] ?? name
			),
			type: 'text',
			readOnly: true,
			getValue: () => value,
		} )
	);

/** A locked provider is for reading: no controls, and nothing about secrets. */
const getReadOnlyFields = ( item ) =>
	getFields( item )
		.filter( ( { Edit } ) => Edit !== Secret )
		.map( ( field ) => ( { ...field, isValid: undefined, readOnly: true } ) );

const getFields = ( item ) => {
	const isNew = ! item.id;
	const template = isNew && getTemplate( item.template );

	if ( isNew && ! template ) {
		return [ getTemplateField() ];
	}

	return [
		...( isNew ? [ getTemplateField() ] : [] ),
		{
			id: 'label',
			label: __( 'Label', 'wppack-monitoring' ),
			type: 'text',
			isValid: { required: true },
		},
		...( isNew
			? [
					{
						id: 'dimension',
						label: template.dimensionLabel,
						type: 'text',
						placeholder: template.dimensionPlaceholder,
						isValid: { required: true },
					},
			  ]
			: [
					{
						id: 'bridge',
						label: __( 'Provider', 'wppack-monitoring' ),
						type: 'text',
						readOnly: true,
						getValue: () => getBridgeLabel( item.bridge ),
					},
					...getDimensionFields( item ),
			  ] ),
		...getSettingsFields( item.bridge ),
	];
};

/**
 * The form to add, edit or view a provider.
 *
 * @param {Object}   props
 * @param {Object}   props.item     A provider, or a draft of a new one.
 * @param {Function} props.onSubmit Receives the edited item. Returns a promise of whether it was saved.
 * @param {Function} props.onClose
 */
export function ProviderForm( { item, onSubmit, onClose } ) {
	const [ data, setData ] = useState( item );
	const [ isSaving, setIsSaving ] = useState( false );
	const fields = useMemo(
		() => ( data.locked ? getReadOnlyFields : getFields )( data ),
		// The fields depend on the kind of provider, not on the values.
		// eslint-disable-next-line react-hooks/exhaustive-deps
		[ data.template, data.id ]
	);
	const form = useMemo(
		() => ( { fields: fields.map( ( { id } ) => id ) } ),
		[ fields ]
	);
	const { validity, isValid } = useFormValidity( data, fields, form );

	const edit = ( edits ) =>
		setData( ( current ) =>
			'template' in edits
				? createDraft( edits.template )
				: mergeEdits( current, edits )
		);

	const submit = async ( event ) => {
		event.preventDefault();
		setIsSaving( true );

		if ( await onSubmit( data ) ) {
			onClose();
		} else {
			setIsSaving( false );
		}
	};

	return (
		<form onSubmit={ submit }>
			<Stack direction="column" gap="xl">
				{ data.locked && (
					<Notice.Root intent="info">
						<Notice.Description>
							{ __(
								'This provider is managed by a plugin and cannot be edited.',
								'wppack-monitoring'
							) }
						</Notice.Description>
					</Notice.Root>
				) }
				<DataForm
					data={ data }
					fields={ fields }
					form={ form }
					validity={ validity }
					onChange={ edit }
				/>
				{ data.metrics.length > 0 && (
					<MetricsTable metrics={ data.metrics } />
				) }
				<Stack justify="flex-end" gap="sm">
					<Button variant="minimal" tone="neutral" onClick={ onClose }>
						{ data.locked
							? __( 'Close', 'wppack-monitoring' )
							: __( 'Cancel', 'wppack-monitoring' ) }
					</Button>
					{ ! data.locked && (
						<Button
							type="submit"
							disabled={ ! isValid }
							loading={ isSaving }
							loadingAnnouncement={ __(
								'Saving',
								'wppack-monitoring'
							) }
						>
							{ __( 'Save', 'wppack-monitoring' ) }
						</Button>
					) }
				</Stack>
			</Stack>
		</form>
	);
}
