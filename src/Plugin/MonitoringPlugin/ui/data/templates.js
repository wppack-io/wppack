/**
 * Metric templates built dynamically from bridge metadata.
 *
 * Bridge packages define their templates in PHP via MetricProviderInterface::getTemplates().
 * MonitoringDashboardPage passes them to JS as script module data.
 */
import { PAGE_DATA } from './pageData';

const bridgeData = PAGE_DATA.bridges ?? {};

export const METRIC_TEMPLATES = Object.entries( bridgeData )
	.filter( ( [ name ] ) => ! name.startsWith( 'mock-' ) )
	.flatMap( ( [ bridge, meta ] ) =>
		( meta.templates || [] ).map( ( t ) => ( { ...t, bridge } ) )
	);
