import { TEMPLATES, getBridge } from '../data/bridges';

export const getTemplateKey = ( { bridge, id } ) => `${ bridge }/${ id }`;

export const getTemplate = ( key ) =>
	TEMPLATES.find( ( template ) => getTemplateKey( template ) === key );

/** The item the dialog edits: a provider, and how to create it if it is new. */
export const createDraft = ( key = '' ) => {
	const template = getTemplate( key );

	return {
		template: key,
		dimension: '',
		label: template?.label ?? '',
		bridge: template?.bridge ?? '',
		settings: {
			...( template && getBridge( template.bridge ).defaultSettings ),
		},
		metrics: template ? getMetrics( template, '' ) : [],
	};
};

const getMetrics = ( template, dimension ) =>
	template.metrics.map(
		( {
			metricName,
			label,
			description,
			unit,
			stat,
			period = 300,
			extraDimensions,
		} ) => ( {
			id: `${ template.id }.${ metricName.toLowerCase() }`,
			label,
			description,
			namespace: template.namespace,
			metricName,
			unit,
			stat,
			dimensions: {
				[ template.dimensionKey ]: dimension,
				...extraDimensions,
			},
			periodSeconds: period,
			locked: false,
		} )
	);

/** An id from the label, or from the template when no letter of it is usable. */
const getUniqueId = ( { label }, template, providers ) => {
	const slug =
		label
			.toLowerCase()
			.replace( /[^a-z0-9]+/g, '-' )
			.replace( /^-|-$/g, '' ) || template.id;
	const ids = providers.map( ( { id } ) => id );
	let id = slug;

	for ( let number = 2; ids.includes( id ); number++ ) {
		id = `${ slug }-${ number }`;
	}

	return id;
};

/**
 * @param {Object}   draft     A complete draft.
 * @param {Object[]} providers The existing providers.
 * @return {Object} The provider to create.
 */
export const createProvider = (
	{ template: key, dimension, label, bridge, settings },
	providers
) => {
	const template = getTemplate( key );

	return {
		id: getUniqueId( { label }, template, providers ),
		templateId: template.id,
		label,
		bridge,
		settings,
		metrics: getMetrics( template, dimension ),
		locked: false,
	};
};
