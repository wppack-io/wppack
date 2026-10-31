import { Page } from '@wordpress/admin-ui';
import { Link } from '@wordpress/route';
import { __ } from '@wordpress/i18n';
import './style.css';

// Section links navigate inside the boot router instead of reloading.
function RouterLink( { href, ...props } ) {
	return <Link to={ href } { ...props } />;
}

/**
 * Shared frame of the Monitoring screens.
 *
 * @param {Object}          props
 * @param {string}          props.current  Route path of the screen being shown.
 * @param {React.ReactNode} props.children Screen content.
 */
export default function MonitoringPage( { current, children } ) {
	return (
		<Page
			title={ __( 'Infrastructure Monitoring', 'wppack-monitoring' ) }
			hasPadding
			navigation={ {
				items: [
					{ label: __( 'Dashboard', 'wppack-monitoring' ), href: '/' },
					{ label: __( 'Settings', 'wppack-monitoring' ), href: '/settings' },
				],
				currentHref: current,
			} }
			components={ { link: RouterLink } }
		>
			{ children }
		</Page>
	);
}
