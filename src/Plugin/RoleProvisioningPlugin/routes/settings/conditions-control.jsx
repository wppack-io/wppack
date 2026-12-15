import { DataForm } from '@wordpress/dataviews';
import { __ } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import { Button, IconButton, Stack, Text } from '@wordpress/ui';
import { suggestControl } from '@wppack/settings';

const FIELD_SUGGESTIONS = [
	'user.email',
	'user.login',
	'meta._wppack_sso_source',
	'meta._wppack_sso_provider',
	'meta._wppack_saml_attributes',
	'meta._wppack_saml_attributes.groups',
	'meta._wppack_oauth_claims_google',
	'meta._wppack_oauth_claims_azure',
	'meta._wppack_oauth_claims_github',
];

export const createCondition = () => ( {
	field: '',
	operator: 'equals',
	value: '',
} );

/**
 * Creates the `Edit` of the conditions of a rule: a row of fields for each
 * of them, all of which have to hold.
 *
 * @param {Object[]} operators DataForm elements.
 */
export function createConditionsControl( operators ) {
	const fields = [
		{
			id: 'field',
			label: __( 'Field', 'wppack-role-provisioning' ),
			type: 'text',
			Edit: suggestControl( FIELD_SUGGESTIONS ),
		},
		{
			id: 'operator',
			label: __( 'Operator', 'wppack-role-provisioning' ),
			type: 'text',
			elements: operators,
		},
		{
			id: 'value',
			label: __( 'Value', 'wppack-role-provisioning' ),
			type: 'text',
			isVisible: ( { operator } ) => operator !== 'exists',
		},
	];
	const form = {
		layout: { type: 'regular' },
		fields: [
			{
				id: 'condition',
				layout: {
					type: 'row',
					alignment: 'start',
					styles: {
						field: { flex: 3 },
						operator: { flex: 2 },
						value: { flex: 2 },
					},
				},
				children: [ 'field', 'operator', 'value' ],
			},
		],
	};

	return function ConditionsControl( { data, field, onChange } ) {
		const conditions = field.getValue( { item: data } );
		const change = ( value ) =>
			onChange( field.setValue( { item: data, value } ) );

		return (
			<Stack direction="column" align="stretch" gap="md">
				<Text variant="heading-sm">
					{ __( 'Conditions (AND)', 'wppack-role-provisioning' ) }
				</Text>
				{ conditions.map( ( condition, index ) => (
					<Stack key={ index } align="flex-end" gap="xs">
						<div className="wppack-role-provisioning__condition">
							<DataForm
								data={ condition }
								fields={ fields }
								form={ form }
								onChange={ ( edits ) =>
									change(
										conditions.map( ( other, position ) =>
											position === index
												? { ...other, ...edits }
												: other
										)
									)
								}
							/>
						</div>
						{ conditions.length > 1 && (
							<IconButton
								icon={ closeSmall }
								label={ __(
									'Remove condition',
									'wppack-role-provisioning'
								) }
								variant="minimal"
								tone="neutral"
								onClick={ () =>
									change(
										conditions.filter(
											( _, position ) =>
												position !== index
										)
									)
								}
							/>
						) }
					</Stack>
				) ) }
				<div>
					<Button
						variant="outline"
						tone="neutral"
						size="compact"
						onClick={ () =>
							change( [ ...conditions, createCondition() ] )
						}
					>
						{ __( 'Add Condition', 'wppack-role-provisioning' ) }
					</Button>
				</div>
			</Stack>
		);
	};
}
