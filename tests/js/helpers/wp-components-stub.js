/**
 * Minimal stand-ins for the `@wordpress/components` bits the admin UI renders. The package is a
 * WordPress runtime external (not installed), and the class names mirror the real markup.
 */
const { createElement: h } = require( 'react' );

const Button = ( { children, onClick, disabled, className, href, label } ) =>
	h(
		href ? 'a' : 'button',
		{
			type: href ? undefined : 'button',
			className,
			onClick,
			disabled,
			href,
			'aria-label': label,
		},
		children
	);

const field = ( type ) => ( props ) =>
	h(
		'label',
		null,
		props.label,
		h( 'input', {
			type,
			value: props.value,
			checked: props.checked,
			disabled: props.disabled,
			onChange: ( e ) =>
				props.onChange(
					type === 'checkbox' ? e.target.checked : e.target.value
				),
		} ),
		props.help
	);

module.exports = {
	Button,
	Notice: ( { status, children } ) =>
		h( 'div', { className: `components-notice is-${ status }` }, children ),
	Spinner: () => h( 'span', { className: 'components-spinner' } ),
	TextControl: field( 'url' ),
	ToggleControl: field( 'checkbox' ),
	SearchControl: field( 'search' ),
	SelectControl: ( { label, value, onChange, options } ) =>
		h(
			'select',
			{
				'aria-label': label,
				value,
				onChange: ( e ) => onChange( e.target.value ),
			},
			options.map( ( o ) =>
				h( 'option', { key: o.value, value: o.value }, o.label )
			)
		),
	FormFileUpload: ( { render } ) => render( { openFileDialog: () => {} } ),
	DropZone: () => null,
	CheckboxControl: field( 'checkbox' ),
	TextareaControl: field( 'text' ),
	Card: ( { children } ) => h( 'div', null, children ),
	CardHeader: ( { children } ) => h( 'div', null, children ),
	CardBody: ( { children } ) => h( 'div', null, children ),
	Modal: ( { title, children } ) =>
		h( 'div', { role: 'dialog', 'aria-label': title }, children ),
};
