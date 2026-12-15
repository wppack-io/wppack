import { __, sprintf } from '@wordpress/i18n';

const DEFAULT_STYLE = {
	bg: '#f0f0f0',
	text: '#1d2327',
	border: '#dddddd',
	icon: 'original',
};

/**
 * The logo of a provider.
 *
 * @param {Object} props
 * @param {string} props.svg   Markup from the PHP side, never user input.
 * @param {string} props.color A color, or "original" for a logo with colors of its own.
 */
export function ProviderIcon( { svg, color } ) {
	return (
		svg && (
			<span
				className="wppack-oauth-login__icon"
				style={ color === 'original' ? undefined : { color } }
				dangerouslySetInnerHTML={ { __html: svg } }
			/>
		)
	);
}

/**
 * Preview of the button on the login form.
 *
 * @param {Object} props
 * @param {string} props.label   Name of the provider.
 * @param {string} props.svg     Markup of the logo.
 * @param {Object} props.style   Colors of the button.
 * @param {string} props.display "icon-text", "icon-left", "icon-only" or "text-only".
 */
export function LoginButton( { label, svg, style = DEFAULT_STYLE, display } ) {
	const text = sprintf(
		/* translators: %s: Name of a provider. */
		__( 'Login with %s', 'wppack-oauth-login' ),
		label
	);
	const isIconOnly = display === 'icon-only';

	return (
		<span
			className={ `wppack-oauth-login__button is-${ display }` }
			style={ {
				background: style.bg,
				color: style.text,
				borderColor: style.border,
			} }
			{ ...( isIconOnly && { role: 'img', 'aria-label': text } ) }
		>
			{ display !== 'text-only' && (
				<ProviderIcon svg={ svg } color={ style.icon } />
			) }
			{ ! isIconOnly && (
				<span className="wppack-oauth-login__label">{ text }</span>
			) }
		</span>
	);
}
