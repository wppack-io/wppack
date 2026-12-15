import { __ } from '@wordpress/i18n';
import { Badge, Stack } from '@wordpress/ui';

/**
 * Reads the values from a map of `{ value, source, readonly }` keyed by
 * field id.
 *
 * @param {Object} settings
 * @return {Object} Values keyed by field id.
 */
export function fieldValues( settings ) {
	return Object.fromEntries(
		Object.entries( settings ).map( ( [ id, { value } ] ) => [ id, value ] )
	);
}

/**
 * Collects the fields whose value comes from the configuration, from a map
 * of `{ value, source, readonly }` keyed by field id.
 *
 * @param {Object} settings
 * @return {Object} Sources keyed by field id.
 */
export function lockedFields( settings ) {
	return Object.fromEntries(
		Object.entries( settings )
			.filter( ( [ , { readonly } ] ) => readonly )
			.map( ( [ id, { source } ] ) => [ id, source ] )
	);
}

function LockedDescription( { description, source, textDomain } ) {
	return (
		<Stack
			render={ <span /> }
			direction="column"
			align="flex-start"
			gap="xs"
		>
			{ description && <span>{ description }</span> }
			<Badge intent="informational">
				{ source === 'env'
					? __( 'Set by an environment variable', textDomain )
					: __( 'Set in the configuration', textDomain ) }
			</Badge>
		</Stack>
	);
}

/**
 * Disables the fields whose value comes from the configuration, and says so.
 *
 * @param {Object[]} fields     DataForm fields.
 * @param {Object}   locked     Sources keyed by field id.
 * @param {string}   textDomain Text domain of the plugin.
 * @return {Object[]} DataForm fields.
 */
export function lockFields( fields, locked, textDomain ) {
	return fields.map( ( field ) =>
		locked[ field.id ]
			? {
					...field,
					isDisabled: true,
					description: (
						<LockedDescription
							description={ field.description }
							source={ locked[ field.id ] }
							textDomain={ textDomain }
						/>
					),
			  }
			: field
	);
}
