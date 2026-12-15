import { useId } from '@wordpress/element';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	ValidatedInputControl,
} from '@wordpress/ui';

/**
 * Creates the `Edit` of a text with suggestions, which also takes any other
 * text. Use `elements` for a closed list of values.
 *
 * @param {string[]} suggestions
 */
export function suggestControl( suggestions ) {
	return function SuggestControl( {
		data,
		field,
		onChange,
		hideLabelFromVision,
		markWhenOptional,
	} ) {
		const listId = useId();

		return (
			<>
				<ValidatedInputControl
					label={ field.label }
					description={ field.description }
					placeholder={ field.placeholder }
					value={ field.getValue( { item: data } ) ?? '' }
					onValueChange={ ( value ) =>
						onChange( field.setValue( { item: data, value } ) )
					}
					required={ !! field.isValid.required }
					markWhenOptional={ markWhenOptional }
					disabled={ field.isDisabled( { item: data, field } ) }
					hideLabelFromVision={ hideLabelFromVision }
					list={ listId }
				/>
				<datalist id={ listId }>
					{ suggestions.map( ( suggestion ) => (
						<option key={ suggestion } value={ suggestion } />
					) ) }
				</datalist>
			</>
		);
	};
}
