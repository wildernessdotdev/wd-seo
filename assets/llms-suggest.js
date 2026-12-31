( function () {
	'use strict';

	var cfg = window.wdSeoLlmsSuggest || {};
	if ( ! cfg.url ) {
		return;
	}

	var buttons = document.querySelectorAll( '[data-wd-seo-fill]' );
	var status = document.getElementById( 'wd-seo-fill-status' );
	var busy = false;

	function hasContent( fields ) {
		return fields.some( function ( field ) {
			return '' !== field.value.trim();
		} );
	}

	function setBusy( value ) {
		busy = value;
		buttons.forEach( function ( button ) {
			button.disabled = value;
		} );
	}

	buttons.forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			if ( busy ) {
				return;
			}
			var target = button.getAttribute( 'data-wd-seo-fill' );
			var keys = 'all' === target ? cfg.fields : [ target ];
			var fields = keys.map( function ( key ) {
				return document.getElementById( 'wd_seo_' + key );
			} ).filter( Boolean );

			fetch( cfg.url, {
				method: 'GET',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: { 'X-WP-Nonce': cfg.nonce }
			} ).then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'request failed' );
				}
				return response.json();
			} ).then( function ( data ) {
				var available = fields.filter( function ( field ) {
					var key = field.id.replace( /^wd_seo_/, '' );
					return typeof data[ key ] === 'string' && '' !== data[ key ];
				} );
				if ( ! available.length ) {
					status.textContent = cfg.i18n.empty;
					return;
				}
				if ( hasContent( available ) && ! window.confirm( cfg.i18n.confirm ) ) {
					status.textContent = '';
					return;
				}
				available.forEach( function ( field ) {
					field.value = data[ field.id.replace( /^wd_seo_/, '' ) ];
					field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
					field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				} );
				status.textContent = available.length < fields.length ? cfg.i18n.partial : cfg.i18n.filled;
			} ).catch( function () {
				status.textContent = cfg.i18n.failed;
			} ).then( function () {
				setBusy( false );
			} );

			status.textContent = cfg.i18n.loading;
			setBusy( true );
		} );
	} );
} )();
