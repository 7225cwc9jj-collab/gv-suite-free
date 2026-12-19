/* SPDX-License-Identifier: GPL-2.0-or-later */
( () => {
	'use strict';

	// A full-page cache can serve the same hidden UUID to different visitors.
	// Keep the server's key on a retry or in browsers without Web Crypto.
	document.querySelectorAll( '.gvs-form input[data-gvs-fresh]' ).forEach( ( input ) => {
		if ( window.crypto?.randomUUID ) {
			input.value = window.crypto.randomUUID();
		} else if ( window.crypto?.getRandomValues ) {
			const bytes = window.crypto.getRandomValues( new Uint8Array( 16 ) );
			bytes[ 6 ] = ( bytes[ 6 ] & 15 ) | 64;
			bytes[ 8 ] = ( bytes[ 8 ] & 63 ) | 128;
			input.value = Array.from( bytes, ( byte, i ) =>
				( [ 4, 6, 8, 10 ].includes( i ) ? '-' : '' ) + byte.toString( 16 ).padStart( 2, '0' )
			).join( '' );
		}
	} );

	const editor = document.querySelector( '.gvs-wrap .gvs-form-editor' );
	if ( ! editor ) {
		return;
	}

	const copy = editor.querySelector( '.gvs-copy' );
	const shortcode = editor.querySelector( 'input[readonly]' );
	copy.hidden = false;
	copy.addEventListener( 'click', async () => {
		const status = copy.parentElement.querySelector( '[role="status"]' );
		try {
			await navigator.clipboard.writeText( shortcode.value );
			status.textContent = copy.dataset.copied;
		} catch {
			shortcode.select();
			status.textContent = copy.dataset.selected;
		}
	} );

	const preview = editor.querySelector( '.gvs-fields' );
	const rows = Array.from( editor.querySelectorAll( '.gvs-editor-field' ) );
	const control = row => preview.querySelector( '[data-gvs-key="' + row.dataset.gvsKey + '"]' );
	rows.forEach( ( row ) => {
		const label = row.querySelector( 'input[type="text"]' );
		const position = row.querySelector( 'select' );
		const required = row.querySelector( 'input[type="checkbox"]' );
		required?.addEventListener( 'change', () => {
			control( row ).querySelector( 'input' ).required = required.checked;
			control( row ).querySelector( 'small' ).hidden = required.checked;
		} );
		label.addEventListener( 'input', () => {
			control( row ).querySelector( 'label span' ).textContent = label.value;
		} );
		position.addEventListener( 'change', () => {
			rows.splice( rows.indexOf( row ), 1 );
			rows.splice( Number( position.value ) - 1, 0, row );
			rows.forEach( ( field, index ) => {
				field.querySelector( 'select' ).value = String( index + 1 );
				preview.appendChild( control( field ) );
			} );
		} );
	} );
} )();
