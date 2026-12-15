import { __ } from '@wordpress/i18n';

export const getOperators = () => [
	{
		value: 'equals',
		label: __( 'Equals', 'wppack-role-provisioning' ),
	},
	{
		value: 'not_equals',
		label: __( 'Not equals', 'wppack-role-provisioning' ),
	},
	{
		value: 'contains',
		label: __( 'Contains', 'wppack-role-provisioning' ),
	},
	{
		value: 'starts_with',
		label: __( 'Starts with', 'wppack-role-provisioning' ),
	},
	{
		value: 'ends_with',
		label: __( 'Ends with', 'wppack-role-provisioning' ),
	},
	{
		value: 'matches',
		label: __( 'Matches (regex)', 'wppack-role-provisioning' ),
	},
	{
		value: 'exists',
		label: __( 'Exists', 'wppack-role-provisioning' ),
	},
];
