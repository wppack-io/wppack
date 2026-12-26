import { useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Stack } from '@wordpress/ui';
import { collectionControl, suggestControl } from '@wppack/settings';
import { createCondition, createConditionsControl } from './conditions-control';
import { getOperators } from './operators';

/**
 * Describes a condition, e.g. "user.email ends with @example.com".
 */
function describeCondition( { field, operator, value }, operators ) {
	const label = operators
		.find( ( other ) => other.value === operator )
		.label.toLowerCase();

	return operator === 'exists'
		? `${ field } ${ label }`
		: sprintf(
				/* translators: 1: Name of a field. 2: Operator, such as "ends with". 3: Value. */
				__( '%1$s %2$s “%3$s”', 'wppack-role-provisioning' ),
				field,
				label,
				value
		  );
}

/**
 * Describes the sites of a rule by their names.
 */
function describeSites( { blogIds }, sites ) {
	return blogIds?.length
		? sites
				.filter( ( { id } ) => blogIds.includes( id ) )
				.map( ( { name } ) => name )
				.join( ', ' )
		: __( 'Site of registration or login', 'wppack-role-provisioning' );
}

/**
 * Creates the `Edit` of the list of rules.
 *
 * @param {Object}   options
 * @param {Object}   options.roles Labels of the roles keyed by slug.
 * @param {Object[]} options.sites Sites of the network, empty on a single site.
 */
export function createRulesControl( { roles, sites } ) {
	const operators = getOperators();
	const siteElements = sites.map( ( { id, name } ) => ( {
		value: String( id ),
		label: `${ name } (#${ id })`,
	} ) );

	const fields = [
		{
			id: 'conditions',
			label: __( 'Conditions', 'wppack-role-provisioning' ),
			Edit: createConditionsControl( operators ),
			isValid: {
				custom: ( { conditions } ) =>
					conditions.every(
						( { field, operator, value } ) =>
							field && ( value || operator === 'exists' )
					)
						? null
						: __(
								'Every condition needs a field and a value.',
								'wppack-role-provisioning'
						  ),
			},
		},
		{
			id: 'role',
			label: __( 'Role', 'wppack-role-provisioning' ),
			description: __(
				'Role name or {{meta.<key>.<path>}} template',
				'wppack-role-provisioning'
			),
			type: 'text',
			Edit: suggestControl( Object.keys( roles ) ),
			isValid: { required: true },
		},
		{
			id: 'blogIds',
			label: __( 'Sites', 'wppack-role-provisioning' ),
			description: __(
				'Leave empty for the site where the user registers or logs in.',
				'wppack-role-provisioning'
			),
			type: 'array',
			elements: siteElements,
			isValid: { elements: true },
			getValue: ( { item } ) => ( item.blogIds ?? [] ).map( String ),
			setValue: ( { value } ) => ( {
				blogIds: value.length > 0 ? value.map( Number ) : null,
			} ),
		},
	];
	const form = {
		fields: [
			'conditions',
			'role',
			...( sites.length > 0 ? [ 'blogIds' ] : [] ),
		],
	};

	return collectionControl( {
		textDomain: 'wppack-role-provisioning',
		addLabel: __( 'Add Rule', 'wppack-role-provisioning' ),
		emptyLabel: __(
			'No rule yet. Users keep the default role.',
			'wppack-role-provisioning'
		),
		isOrdered: true,
		columns: [
			{
				id: 'role',
				label: __( 'Role', 'wppack-role-provisioning' ),
				getValue: ( { item } ) => roles[ item.role ] ?? item.role,
			},
			{
				id: 'conditions',
				label: __( 'Conditions', 'wppack-role-provisioning' ),
				render: ( { item } ) => (
					<Stack
						className="wppack-role-provisioning__cell"
						direction="column"
						gap="xs"
					>
						{ item.conditions.map( ( condition, index ) => (
							<span key={ index }>
								{ describeCondition( condition, operators ) }
							</span>
						) ) }
					</Stack>
				),
			},
			...( sites.length > 0
				? [
						{
							id: 'blogIds',
							label: __( 'Sites', 'wppack-role-provisioning' ),
							render: ( { item } ) => (
								<div className="wppack-role-provisioning__cell">
									{ describeSites( item, sites ) }
								</div>
							),
						},
				  ]
				: [] ),
		],
		createItem: () => ( {
			conditions: [ createCondition() ],
			role: '',
			blogIds: null,
		} ),
		useItemForm: () => useMemo( () => ( { fields, form } ), [] ),
	} );
}
