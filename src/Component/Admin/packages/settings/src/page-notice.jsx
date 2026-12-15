import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
import './style.css';

/**
 * The result of the last request, at the top of a page.
 *
 * @param {Object}   props
 * @param {Object}   props.notice     `{ intent, title, description }`, or null.
 * @param {Function} props.onDismiss
 * @param {string}   props.textDomain Text domain of the plugin.
 */
export function PageNotice( { notice, onDismiss, textDomain } ) {
	return (
		<Notice.List className="wppack-settings__notices">
			{ notice && (
				<Notice.Root intent={ notice.intent }>
					<Notice.Title>{ notice.title }</Notice.Title>
					{ notice.description && (
						<Notice.Description>
							{ notice.description }
						</Notice.Description>
					) }
					<Notice.CloseIconButton
						label={ __( 'Dismiss', textDomain ) }
						onClick={ onDismiss }
					/>
				</Notice.Root>
			) }
		</Notice.List>
	);
}
