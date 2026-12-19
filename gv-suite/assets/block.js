/* SPDX-License-Identifier: GPL-2.0-or-later */
( function ( wp, config ) {
	'use strict';

	// Editors outside the standard WordPress hooks might skip the selector data.
	if ( ! config || ! Array.isArray( config.options ) ) {
		return;
	}
	const el = wp.element.createElement;
	const { Notice, Placeholder, SelectControl } = wp.components;

	wp.blocks.registerBlockType( 'gv-suite/form', {
		apiVersion: 3,
		title: config.title,
		description: config.description,
		category: 'widgets',
		icon: 'feedback',
		attributes: { type: { type: 'string', default: '' } },
		supports: { html: false, customClassName: false, className: false },
		edit( { attributes, setAttributes } ) {
			const current = attributes.type;
			const active = config.options.some( ( option ) => option.value === current );
			const warning = ! config.options.length ? config.paused :
				( current && ! active ? config.missing : '' );

			return el( 'div', wp.blockEditor.useBlockProps(),
				el( Placeholder, { icon: 'feedback', label: config.title },
					warning && el( Notice, { status: 'warning', isDismissible: false }, warning ),
					config.options.length > 0 && el( SelectControl, {
						__next40pxDefaultSize: true,
						__nextHasNoMarginBottom: true,
						label: config.field,
						help: config.help,
						value: active ? current : '',
						options: [ { label: config.choose, value: '' }, ...config.options ],
						onChange: ( type ) => setAttributes( { type } ),
					} )
				)
			);
		},
		// The post contains only the selected slug, never form HTML or a nonce.
		save() {
			return null;
		},
	} );
} )( window.wp, window.gvSuiteFormEditor );
