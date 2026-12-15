import { Page } from '@wordpress/admin-ui';
import { DataForm, useFormValidity } from '@wordpress/dataviews';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Spinner, Stack } from '@wordpress/ui';
import { lockFields } from './locked-fields';
import { PageNotice } from './page-notice';
import './style.css';

const NO_LOCKED_FIELDS = {};

function Layout( { title, settings, actions, children } ) {
	const { notice, setNotice, textDomain } = settings;

	return (
		<Page title={ title } actions={ actions } hasPadding>
			<Stack direction="column" gap="lg" className="wppack-settings">
				<PageNotice
					notice={ notice }
					onDismiss={ () => setNotice( null ) }
					textDomain={ textDomain }
				/>
				{ children }
			</Stack>
		</Page>
	);
}

function SettingsForm( {
	title,
	settings,
	fields,
	form,
	locked = NO_LOCKED_FIELDS,
	actions,
	children,
} ) {
	const { data, edit, save, isDirty, isSaving, textDomain } = settings;
	const formFields = useMemo(
		() => lockFields( fields, locked, textDomain ),
		[ fields, locked, textDomain ]
	);
	const { validity, isValid } = useFormValidity( data, formFields, form );

	return (
		<Layout
			title={ title }
			settings={ settings }
			actions={
				<>
					{ actions }
					<Button
						size="compact"
						onClick={ save }
						loading={ isSaving }
						loadingAnnouncement={ __( 'Saving', textDomain ) }
						disabled={ ! isDirty || ! isValid }
					>
						{ __( 'Save', textDomain ) }
					</Button>
				</>
			}
		>
			<DataForm
				data={ data }
				fields={ formFields }
				form={ form }
				onChange={ edit }
				validity={ validity }
			/>
			{ children }
		</Layout>
	);
}

/**
 * A settings screen: the page header with the save button, the notices and
 * the form.
 *
 * `fields` and `form` have to be memoized; the controls lose focus when the
 * fields change identity on every key press.
 *
 * @param {Object}    props
 * @param {string}    props.title    Title of the page.
 * @param {Object}    props.settings The return value of useSettings().
 * @param {Object[]}  props.fields   DataForm fields.
 * @param {Object}    props.form     DataForm form.
 * @param {Object}    props.locked   Sources of the fields set in the configuration, keyed by field id.
 * @param {ReactNode} props.actions  Buttons before the save button.
 * @param {ReactNode} props.children Content below the form.
 */
export function SettingsPage( props ) {
	const { title, settings } = props;

	if ( ! settings.data ) {
		return (
			<Layout title={ title } settings={ settings }>
				{ settings.isLoading && (
					<Stack justify="center">
						<Spinner />
					</Stack>
				) }
			</Layout>
		);
	}

	return <SettingsForm { ...props } />;
}
