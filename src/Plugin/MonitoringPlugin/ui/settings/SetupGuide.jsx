import { __ } from '@wordpress/i18n';
import { copy } from '@wordpress/icons';
import { IconButton, Stack, Text } from '@wordpress/ui';

const BLOCKS = {
	paragraph: ( { text } ) => <Text render={ <p /> }>{ text }</Text>,
	note: ( { text } ) => (
		<Text render={ <p /> } className="wppack-monitoring__muted">
			{ text }
		</Text>
	),
	heading: ( { text } ) => (
		<Text variant="heading-md" render={ <h3 /> }>
			{ text }
		</Text>
	),
	code: ( { code, copyable } ) => (
		<div className="wppack-monitoring__code">
			<pre>{ code }</pre>
			{ copyable && (
				<IconButton
					icon={ copy }
					label={ __( 'Copy', 'wppack-monitoring' ) }
					variant="minimal"
					tone="neutral"
					size="small"
					onClick={ () => window.navigator.clipboard.writeText( code ) }
				/>
			) }
		</div>
	),
	steps: ( { items } ) => (
		<ol className="wppack-monitoring__steps">
			{ items.map( ( item ) => (
				// The markup comes from the bridge package, never from a user.
				<li key={ item } dangerouslySetInnerHTML={ { __html: item } } />
			) ) }
		</ol>
	),
};

/**
 * How to prepare the service that provides the metrics.
 *
 * @param {Object}   props
 * @param {Object[]} props.content Blocks of the guide.
 */
export function SetupGuide( { content } ) {
	return (
		<Stack direction="column" gap="md" className="wppack-monitoring__guide">
			{ content.map( ( { type, ...props }, index ) => {
				const Block = BLOCKS[ type ];

				return Block && <Block key={ index } { ...props } />;
			} ) }
		</Stack>
	);
}
