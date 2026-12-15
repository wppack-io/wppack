import { translate } from './translate';

/**
 * The metric providers, as the bridge packages describe them in PHP.
 *
 * MonitoringDashboardPage::getScriptData() passes the descriptions, and core
 * prints them as script module data.
 */
const { bridges = {} } = JSON.parse(
	document.getElementById( 'wp-script-module-data-wppack-monitoring' )
		?.textContent || '{}'
);

const isMock = ( { name } ) => name.startsWith( 'mock-' );

const REAL_BRIDGES = Object.values( bridges ).filter(
	( bridge ) => ! isMock( bridge )
);

/** The metrics of a template stay in English: they are stored that way. */
export const TEMPLATES = REAL_BRIDGES.flatMap( ( { name, label, templates } ) =>
	templates.map( ( template ) => ( {
		...template,
		label: translate( template.label ),
		dimensionLabel: translate( template.dimensionLabel ),
		bridge: name,
		bridgeLabel: translate( label ),
	} ) )
);

export const SETUP_GUIDES = REAL_BRIDGES.filter(
	( { setupGuide } ) => setupGuide
).map( ( { name, setupGuide } ) => ( {
	name,
	buttonLabel: translate( setupGuide.buttonLabel ),
	title: translate( setupGuide.title ),
	content: setupGuide.content.map( ( block ) => ( {
		...block,
		text: translate( block.text ),
		items: block.items?.map( translate ),
	} ) ),
} ) );

export const getBridgeLabel = ( name ) => translate( bridges[ name ]?.label ?? name );

/**
 * A mock bridge has no fields of its own; it shows those of the first real one.
 *
 * @param {string} name
 * @return {Object} Description of the bridge.
 */
export const getBridge = ( name ) =>
	bridges[ name ]?.formFields.length
		? bridges[ name ]
		: REAL_BRIDGES[ 0 ] ?? {
				formFields: [],
				requiredFields: [],
				dimensionLabels: {},
		  };
