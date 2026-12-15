import { Modal } from '@wordpress/components';
import { DataForm, DataViews, useFormValidity } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { arrowDown, arrowUp, pencil, seen, trash } from '@wordpress/icons';
import { Button, Stack, Text } from '@wordpress/ui';
import { mergeEdits } from './merge-edits';

const never = () => false;

// DataViews works on copies of its data. The rows keep the items themselves,
// so that they can be told apart by identity.
const toRows = ( items ) => items.map( ( item, id ) => ( { id, item } ) );

const toRowField = ( { getValue, render, ...column } ) => ( {
	enableSorting: false,
	enableHiding: false,
	filterBy: false,
	...column,
	getValue: ( { item: { item } } ) =>
		getValue ? getValue( { item } ) : item[ column.id ],
	...( render && {
		render: ( { item: { item }, ...props } ) =>
			render( { item, ...props } ),
	} ),
} );

const toRowAction = ( { isEligible, callback, ...action } ) => ( {
	...action,
	...( isEligible && {
		isEligible: ( { item } ) => isEligible( item ),
	} ),
	...( callback && { callback: ( [ { item } ] ) => callback( item ) } ),
} );

function ItemForm( {
	item,
	context,
	useItemForm,
	submitLabel,
	textDomain,
	onSubmit,
	onClose,
} ) {
	const [ draft, setDraft ] = useState( item );
	const { isReadonly } = context;
	const { fields, form, normalize } = useItemForm( draft, context );
	const { validity, isValid } = useFormValidity( draft, fields, form );

	return (
		<form
			onSubmit={ ( event ) => {
				event.preventDefault();
				// The dialog is inside the settings form as far as React is concerned.
				event.stopPropagation();
				onSubmit( draft );
				onClose();
			} }
		>
			<Stack direction="column" gap="xl">
				<DataForm
					data={ draft }
					fields={ fields }
					form={ form }
					validity={ validity }
					onChange={ ( edits ) =>
						setDraft( ( current ) => {
							const next = mergeEdits( current, edits );
							return normalize ? normalize( next, current ) : next;
						} )
					}
				/>
				<Stack justify="flex-end" gap="sm">
					<Button variant="minimal" tone="neutral" onClick={ onClose }>
						{ isReadonly
							? __( 'Close', textDomain )
							: __( 'Cancel', textDomain ) }
					</Button>
					{ ! isReadonly && (
						<Button type="submit" disabled={ ! isValid }>
							{ submitLabel }
						</Button>
					) }
				</Stack>
			</Stack>
		</form>
	);
}

/**
 * Creates the `Edit` of a list of objects: a table of the items, and a
 * dialog with a form to add and edit them. Like every `Edit`, the result
 * has to be stable between renders.
 *
 * @param {Object}   options
 * @param {string}   options.textDomain  Text domain of the plugin.
 * @param {string}   options.addLabel    Label of the add button and title of its dialog.
 * @param {string}   options.emptyLabel  Shown in place of an empty table.
 * @param {Object[]} options.columns     DataViews fields, the first one being the title.
 * @param {Function} options.createItem  Returns a new item, given the edited data.
 * @param {Function} options.useItemForm Hook that returns the memoized `fields` and `form` of the dialog, given the draft and `{ data, others, isNew, isReadonly }`: the edited data, the other items and the state of the item, and optionally `normalize( next, previous )`.
 * @param {Function} options.isReadonly  Whether an item comes from the configuration.
 * @param {boolean}  options.isOrdered   Whether the order matters, which adds actions to move the items.
 * @param {Function} options.getActions  Returns additional DataViews actions, given the props of the `Edit`. Their callbacks receive the item.
 */
export function collectionControl( {
	textDomain,
	addLabel,
	emptyLabel,
	columns,
	createItem,
	useItemForm,
	isReadonly = never,
	isOrdered = false,
	getActions = () => [],
} ) {
	const view = {
		type: 'table',
		titleField: columns[ 0 ].id,
		fields: columns.slice( 1 ).map( ( { id } ) => id ),
		layout: { enableMoving: false },
	};
	const rowFields = columns.map( toRowField );

	return function CollectionControl( props ) {
		const { data, field, onChange } = props;
		const items = field.getValue( { item: data } );
		const [ isAdding, setIsAdding ] = useState( false );

		const change = ( next ) =>
			onChange( field.setValue( { item: data, value: next } ) );

		const dialog = ( { items: [ { item } ], closeModal } ) => (
			<ItemForm
				item={ item }
				context={ {
					data,
					others: items.filter( ( other ) => other !== item ),
					isNew: false,
					isReadonly: isReadonly( item ),
				} }
				useItemForm={ useItemForm }
				submitLabel={ __( 'Apply', textDomain ) }
				textDomain={ textDomain }
				onSubmit={ ( next ) =>
					change(
						items.map( ( other ) => ( other === item ? next : other ) )
					)
				}
				onClose={ closeModal }
			/>
		);

		const move = ( item, offset ) => {
			const next = items.filter( ( other ) => other !== item );
			next.splice( items.indexOf( item ) + offset, 0, item );
			change( next );
		};

		const actions = [
			{
				id: 'edit',
				label: __( 'Edit', textDomain ),
				icon: pencil,
				isPrimary: true,
				isEligible: ( item ) => ! isReadonly( item ),
				RenderModal: dialog,
			},
			{
				id: 'view',
				label: __( 'View', textDomain ),
				icon: seen,
				isPrimary: true,
				isEligible: isReadonly,
				RenderModal: dialog,
			},
			...getActions( props ),
			...( isOrdered
				? [
						{
							id: 'move-up',
							label: __( 'Move up', textDomain ),
							icon: arrowUp,
							isEligible: ( item ) => items.indexOf( item ) > 0,
							callback: ( item ) => move( item, -1 ),
						},
						{
							id: 'move-down',
							label: __( 'Move down', textDomain ),
							icon: arrowDown,
							isEligible: ( item ) =>
								items.indexOf( item ) < items.length - 1,
							callback: ( item ) => move( item, 1 ),
						},
				  ]
				: [] ),
			{
				id: 'remove',
				label: __( 'Remove', textDomain ),
				icon: trash,
				isEligible: ( item ) => ! isReadonly( item ),
				callback: ( item ) =>
					change( items.filter( ( other ) => other !== item ) ),
			},
		];

		const paginationInfo = useMemo(
			() => ( { totalItems: items.length, totalPages: 1 } ),
			[ items.length ]
		);

		return (
			<Stack direction="column" align="flex-start" gap="lg">
				{ items.length > 0 ? (
					<div className="wppack-settings__collection">
						<DataViews
							view={ view }
							onChangeView={ () => {} }
							fields={ rowFields }
							actions={ actions.map( toRowAction ) }
							data={ toRows( items ) }
							getItemId={ ( { id } ) => String( id ) }
							paginationInfo={ paginationInfo }
							defaultLayouts={ { table: true } }
							isItemClickable={ never }
						>
							<DataViews.Layout />
						</DataViews>
					</div>
				) : (
					<Text className="wppack-settings__empty">{ emptyLabel }</Text>
				) }
				<Button
					variant="outline"
					tone="neutral"
					onClick={ () => setIsAdding( true ) }
				>
					{ addLabel }
				</Button>
				{ isAdding && (
					<Modal
						title={ addLabel }
						size="medium"
						onRequestClose={ () => setIsAdding( false ) }
					>
						<ItemForm
							item={ createItem( data ) }
							context={ {
								data,
								others: items,
								isNew: true,
								isReadonly: false,
							} }
							useItemForm={ useItemForm }
							submitLabel={ __( 'Add', textDomain ) }
							textDomain={ textDomain }
							onSubmit={ ( item ) => change( [ ...items, item ] ) }
							onClose={ () => setIsAdding( false ) }
						/>
					</Modal>
				) }
			</Stack>
		);
	};
}
