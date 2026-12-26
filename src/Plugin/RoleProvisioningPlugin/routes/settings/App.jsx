import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	SettingsPage,
	fieldValues,
	lockedFields,
	section,
	useSettings,
} from '@wppack/settings';
import { createRulesControl } from './rules-control';

const parse = ( { settings } ) => fieldValues( settings );

const getFields = ( { roles, sites } ) => [
	{
		id: 'enabled',
		label: __( 'Enabled', 'wppack-role-provisioning' ),
		description: __(
			'Enable role provisioning rules.',
			'wppack-role-provisioning'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'addUserToBlog',
		label: __( 'Add to Main Site', 'wppack-role-provisioning' ),
		description: __(
			'Also add users to the main site, with the role of the rule, when the rule names no sites.',
			'wppack-role-provisioning'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'syncOnLogin',
		label: __( 'Sync on Login', 'wppack-role-provisioning' ),
		description: __(
			'Re-evaluate the rules at an SSO login when the data from the IdP has changed.',
			'wppack-role-provisioning'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'protectedRoles',
		label: __( 'Protected Roles', 'wppack-role-provisioning' ),
		description: __(
			'These roles will never be changed by provisioning rules.',
			'wppack-role-provisioning'
		),
		type: 'array',
		elements: Object.entries( roles ).map( ( [ value, label ] ) => ( {
			value,
			label,
		} ) ),
		isValid: { elements: true },
	},
	{
		id: 'rules',
		label: __( 'Rules', 'wppack-role-provisioning' ),
		Edit: createRulesControl( { roles, sites } ),
	},
];

const getForm = ( { isMultisite } ) => ( {
	fields: [
		section( 'general', __( 'General', 'wppack-role-provisioning' ), [
			'enabled',
			...( isMultisite ? [ 'addUserToBlog' ] : [] ),
			'syncOnLogin',
			'protectedRoles',
		] ),
		section(
			'rules-section',
			__( 'Rules', 'wppack-role-provisioning' ),
			[ 'rules' ],
			{
				description: __(
					'Rules are evaluated top-down. The first matching rule is applied.',
					'wppack-role-provisioning'
				),
			}
		),
	],
} );

export default function App() {
	const settings = useSettings( {
		path: '/wppack/v1/role-provisioning/settings',
		textDomain: 'wppack-role-provisioning',
		parse,
	} );
	const { response } = settings;

	const fields = useMemo(
		() => ( response ? getFields( response ) : [] ),
		[ response ]
	);
	const form = useMemo(
		() => ( response ? getForm( response ) : {} ),
		[ response ]
	);
	const locked = useMemo(
		() => ( response ? lockedFields( response.settings ) : {} ),
		[ response ]
	);

	return (
		<SettingsPage
			title={ __( 'Role Provisioning', 'wppack-role-provisioning' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
			locked={ locked }
		/>
	);
}
