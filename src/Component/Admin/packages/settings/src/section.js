/**
 * A titled card of a settings form.
 *
 * @param {string}                id       Unique id of the section.
 * @param {string}                label    Title of the card.
 * @param {Array<string|Object>}  children Field ids or form fields.
 * @param {Object}                options
 * @param {string}                options.description Text below the title.
 * @param {boolean}               options.collapsed   Renders the card collapsed, for settings most sites never touch.
 * @return {Object} A DataForm form field.
 */
export function section(
	id,
	label,
	children,
	{ description, collapsed = false } = {}
) {
	return {
		id,
		label,
		description,
		children,
		layout: {
			type: 'card',
			isCollapsible: collapsed,
			isOpened: ! collapsed,
		},
	};
}
