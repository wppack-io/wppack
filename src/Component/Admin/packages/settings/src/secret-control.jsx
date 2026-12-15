import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	Button,
	InputLayout,
	Stack,
	// eslint-disable-next-line @wordpress/use-recommended-components
	ValidatedInputControl,
	// eslint-disable-next-line @wordpress/use-recommended-components
	ValidatedTextareaControl,
} from '@wordpress/ui';

/** What the REST API sends, and accepts, in place of a stored secret. */
const MASK = '********';

/**
 * A stored secret is never sent to the browser. The control stays empty and
 * shows dots as its placeholder; typing replaces the secret, emptying the
 * control again keeps the stored one, and Remove deletes it.
 */
function useSecret( { data, field, onChange } ) {
	const value = field.getValue( { item: data } ) ?? '';
	const [ isStored, setIsStored ] = useState( value === MASK );

	// A save turns a typed secret into a stored one.
	if ( value === MASK && ! isStored ) {
		setIsStored( true );
	}

	const isMasked = value === MASK;
	const isDisabled = field.isDisabled( { item: data, field } );
	const change = ( next ) =>
		onChange( field.setValue( { item: data, value: next } ) );

	return {
		canRemove: isMasked && ! isDisabled,
		inputProps: {
			label: field.label,
			[ typeof field.description === 'string'
				? 'description'
				: 'details' ]: field.description,
			value: isMasked ? '' : value,
			placeholder: isMasked ? '••••••••' : field.placeholder,
			required: !! field.isValid.required && ! isMasked,
			disabled: isDisabled,
			autoComplete: 'off',
			onValueChange: ( next ) =>
				change( next === '' && isStored ? MASK : next ),
		},
		remove: () => {
			setIsStored( false );
			change( '' );
		},
	};
}

/**
 * Creates the `Edit` of a secret. Like every `Edit`, the result has to be
 * stable between renders: create it outside the component or in a useMemo.
 *
 * @param {string} textDomain   Text domain of the plugin.
 * @param {Object} options
 * @param {number} options.rows Number of lines, for a secret such as a certificate.
 */
export function secretControl( textDomain, { rows } = {} ) {
	return function SecretControl( props ) {
		const { canRemove, inputProps, remove } = useSecret( props );
		const { hideLabelFromVision, markWhenOptional } = props;

		const removeButton = canRemove && (
			<Button
				variant="minimal"
				tone="neutral"
				size="small"
				className="wppack-settings__secret-action"
				onClick={ remove }
			>
				{ __( 'Remove', textDomain ) }
			</Button>
		);

		if ( rows ) {
			return (
				<Stack direction="column" gap="xs">
					<ValidatedTextareaControl
						{ ...inputProps }
						rows={ rows }
						hideLabelFromVision={ hideLabelFromVision }
						markWhenOptional={ markWhenOptional }
					/>
					{ removeButton && <div>{ removeButton }</div> }
				</Stack>
			);
		}

		return (
			<ValidatedInputControl
				{ ...inputProps }
				type="password"
				autoComplete="new-password"
				hideLabelFromVision={ hideLabelFromVision }
				markWhenOptional={ markWhenOptional }
				suffix={
					removeButton && (
						<InputLayout.Slot padding="minimal">
							{ removeButton }
						</InputLayout.Slot>
					)
				}
			/>
		);
	};
}
