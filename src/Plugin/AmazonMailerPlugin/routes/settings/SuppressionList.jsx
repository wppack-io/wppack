import apiFetch from '@wordpress/api-fetch';
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { trash } from '@wordpress/icons';
import { Card, Text } from '@wordpress/ui';

const DEFAULT_VIEW = {
	type: 'table',
	page: 1,
	perPage: 20,
	search: '',
	titleField: 'email',
	fields: [],
};

const getFields = () => [
	{
		id: 'email',
		label: __( 'Email', 'wppack-mailer' ),
		type: 'email',
		enableGlobalSearch: true,
		enableHiding: false,
		filterBy: false,
	},
];

/**
 * The addresses that bounced or complained.
 *
 * @param {Object} props
 * @param {Object} props.settings The return value of useSettings().
 */
export function SuppressionList( { settings } ) {
	const { response, setResponse, setNotice } = settings;
	const [ view, setView ] = useState( DEFAULT_VIEW );
	const fields = useMemo( getFields, [] );
	const { data, paginationInfo } = useMemo(
		() =>
			filterSortAndPaginate(
				( response.suppression ?? [] ).map( ( email ) => ( { email } ) ),
				view,
				fields
			),
		[ response.suppression, view, fields ]
	);

	const remove = async ( { email } ) => {
		try {
			await apiFetch( {
				path: `/wppack/v1/mailer/suppression/${ encodeURIComponent(
					email
				) }`,
				method: 'DELETE',
			} );
			setResponse( ( current ) => ( {
				...current,
				suppression: current.suppression.filter(
					( other ) => other !== email
				),
			} ) );
		} catch ( error ) {
			setNotice( {
				intent: 'error',
				title: sprintf(
					/* translators: %s: Email address. */
					__( 'Failed to remove %s.', 'wppack-mailer' ),
					email
				),
				description: error?.message,
			} );
		}
	};

	const actions = [
		{
			id: 'remove',
			label: __( 'Remove', 'wppack-mailer' ),
			icon: trash,
			isPrimary: true,
			callback: ( [ item ] ) => remove( item ),
		},
	];

	return (
		<Card.Root>
			<Card.Header>
				<Card.Title>
					{ __( 'Suppression List', 'wppack-mailer' ) }
				</Card.Title>
			</Card.Header>
			<Card.Content>
				{ response.suppression?.length ? (
					<DataViews
						view={ view }
						onChangeView={ setView }
						fields={ fields }
						data={ data }
						actions={ actions }
						getItemId={ ( { email } ) => email }
						paginationInfo={ paginationInfo }
						defaultLayouts={ { table: {} } }
						empty={ <p>{ __( 'No addresses found.', 'wppack-mailer' ) }</p> }
					/>
				) : (
					<Text className="wppack-settings__empty">
						{ __(
							'Addresses that bounced or complained are listed here. To stop sending to them, enable the account-level suppression list of Amazon SES.',
							'wppack-mailer'
						) }
					</Text>
				) }
			</Card.Content>
		</Card.Root>
	);
}
