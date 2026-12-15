import { Page } from '@wordpress/admin-ui';
import { Link } from '@wordpress/route';
import { __ } from '@wordpress/i18n';
import { Stack } from '@wordpress/ui';
import { PageNotice } from '@wppack/settings';
import './style.css';

// Section links navigate inside the boot router instead of reloading.
function RouterLink( { href, ...props } ) {
	return <Link to={ href } { ...props } />;
}

const COMPONENTS = { link: RouterLink };

/**
 * Shared frame of the Monitoring screens.
 *
 * @param {Object}    props
 * @param {string}    props.current         Route path of the screen being shown.
 * @param {ReactNode} props.actions         Controls in the header.
 * @param {Object}    props.notice          Result of the last request.
 * @param {Function}  props.onDismissNotice
 * @param {ReactNode} props.children        Screen content.
 */
export function MonitoringPage( {
	current,
	actions,
	notice,
	onDismissNotice,
	children,
} ) {
	return (
		<Page
			title={ __( 'Infrastructure Monitoring', 'wppack-monitoring' ) }
			hasPadding
			actions={ actions }
			navigation={ {
				items: [
					{ label: __( 'Dashboard', 'wppack-monitoring' ), href: '/' },
					{
						label: __( 'Settings', 'wppack-monitoring' ),
						href: '/settings',
					},
				],
				currentHref: current,
			} }
			components={ COMPONENTS }
		>
			<Stack direction="column" gap="lg">
				<PageNotice
					notice={ notice }
					onDismiss={ onDismissNotice }
					textDomain="wppack-monitoring"
				/>
				{ children }
			</Stack>
		</Page>
	);
}
