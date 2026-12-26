import { __ } from '@wordpress/i18n';
import { secretControl } from './secret-control';

const TYPES = {
	boolean: { type: 'boolean', Edit: 'toggle' },
	number: { type: 'integer' },
	textarea: { type: 'text', Edit: { control: 'textarea', rows: 3 } },
};

/**
 * Translates a text of a definition. bin/translations collects those texts
 * from the PHP side, as no tool can find them here.
 *
 * @param {?string} text       English text.
 * @param {string}  textDomain Text domain of the plugin.
 * @return {?string} The translation, if there is one.
 */
export const translateDefinition = ( text, textDomain ) =>
	// eslint-disable-next-line @wordpress/i18n-no-variables, @wordpress/i18n-text-domain
	text && __( text, textDomain );

/**
 * `name` shows a field while the boolean field `name` is on, `!name` while
 * it is off.
 */
function isVisibleWhen( condition, parent ) {
	const isNegated = condition.startsWith( '!' );
	const name = isNegated ? condition.slice( 1 ) : condition;

	return ( item ) => Boolean( item[ parent ]?.[ name ] ) !== isNegated;
}

/**
 * Turns the fields of an adapter, transport or provider definition, as the
 * PHP side describes them, into DataForm fields.
 *
 * @param {Object[]} definitions        Field definitions.
 * @param {Object}   options
 * @param {string}   options.textDomain Text domain of the plugin.
 * @param {string}   options.parent     Key of the edited item that holds the values.
 * @param {boolean}  options.isDisabled Whether the values come from the configuration.
 * @return {Object[]} DataForm fields.
 */
export function definitionFields(
	definitions,
	{ textDomain, parent = 'fields', isDisabled = false }
) {
	return definitions.map( ( definition ) => {
		const { name, label, help, options, required, conditional } =
			definition;

		return {
			id: `${ parent }.${ name }`,
			label: translateDefinition( label, textDomain ),
			description: translateDefinition( help, textDomain ) || undefined,
			type: 'text',
			...TYPES[ definition.type ],
			...( definition.type === 'password' && {
				Edit: secretControl( textDomain ),
			} ),
			...( options && {
				elements: definition.default
					? options
					: [ { value: '', label: '—' }, ...options ],
			} ),
			...( conditional && {
				isVisible: isVisibleWhen( conditional, parent ),
			} ),
			placeholder: definition.default || undefined,
			getValue: ( { item } ) => item[ parent ]?.[ name ],
			isValid: { required },
			isDisabled,
		};
	} );
}

/**
 * Lists definitions as the elements of a select, by label, with the generic
 * ones at the end. A select shows its first element while nothing is
 * selected, so an empty one comes first.
 *
 * @param {Object}   definitions        Definitions keyed by scheme.
 * @param {Object}   options
 * @param {string}   options.textDomain Text domain of the plugin.
 * @param {string[]} options.last       Schemes to list last, in this order.
 * @return {Object[]} DataForm elements.
 */
export function definitionElements( definitions, { textDomain, last = [] } ) {
	const rank = ( { scheme } ) => last.indexOf( scheme );

	return [
		{ value: '', label: '—' },
		...Object.values( definitions )
			.map( ( { scheme, label } ) => ( {
				scheme,
				label: translateDefinition( label, textDomain ),
			} ) )
			.sort(
				( a, b ) =>
					rank( a ) - rank( b ) || a.label.localeCompare( b.label )
			)
			.map( ( { scheme, label } ) => ( { value: scheme, label } ) ),
	];
}

/**
 * The initial values of the fields of a definition.
 *
 * @param {Object[]} definitions Field definitions.
 * @param {Object}   defaults    Defaults that win over the definition's, keyed by field name.
 * @return {Object} Values keyed by field name.
 */
export function definitionDefaults( definitions, defaults = {} ) {
	const values = {};

	for ( const { name, type, default: fallback } of definitions ) {
		const value = defaults[ name ] || fallback;

		if ( value ) {
			values[ name ] = type === 'number' ? Number( value ) : value;
		}
	}

	return values;
}

/**
 * The `normalize` of settings that consist of a provider and its fields:
 * selecting another provider starts over with the defaults of its fields.
 *
 * @param {Object} next     The edited item.
 * @param {Object} previous The item before the edit.
 * @param {Object} response The last response, with the `definitions` and the `awsRegion` of the server.
 * @return {Object} The item to keep.
 */
export function resetProviderFields(
	next,
	previous,
	{ definitions, awsRegion }
) {
	return next.provider === previous.provider
		? next
		: {
				...next,
				fields: definitionDefaults(
					definitions[ next.provider ]?.fields ?? [],
					{ region: awsRegion }
				),
		  };
}
