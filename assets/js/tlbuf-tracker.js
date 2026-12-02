( function () {
	'use strict';

	var cfg = window.tlbufConfig;
	if ( ! cfg || ! window.fetch ) {
		return;
	}

	var stats = { m: 0, k: 0, t: 0, s: 0, f: 0, u: 0 };
	var webdriver = navigator.webdriver ? 1 : 0;
	var headless = ( 0 === window.outerWidth && 0 === window.outerHeight ) ? 1 : 0;
	var token = '';
	var requested = false;

	function bump( key ) {
		if ( stats[ key ] < 99 ) {
			stats[ key ]++;
		}
	}

	// Only events produced by the browser count as human. Events fired by a script go to "u".
	function count( key, event ) {
		bump( event.isTrusted ? key : 'u' );
	}

	function sameOrigin( form ) {
		try {
			return new URL( form.action, window.location.href ).origin === window.location.origin;
		} catch ( e ) {
			return false;
		}
	}

	// Only POST forms of this site: nothing is added to a form that sends its data elsewhere (payment, newsletter embeds).
	function isPostForm( form ) {
		return form && 'FORM' === form.tagName && 'post' === String( form.getAttribute( 'method' ) || '' ).toLowerCase() && sameOrigin( form );
	}

	function fetchToken() {
		if ( requested ) {
			return;
		}
		requested = true;
		var url = cfg.endpoint + ( cfg.endpoint.indexOf( '?' ) > -1 ? '&' : '?' ) + '_=' + Date.now();
		fetch( url, { credentials: 'omit', cache: 'no-store' } )
			.then( function ( response ) {
				return response.ok ? response.json() : null;
			} )
			.then( function ( data ) {
				if ( data && data.t ) {
					token = data.t;
				}
			} )
			.catch( function () {
				requested = false;
			} );
	}

	function put( form, name, value ) {
		var field = form.querySelector( 'input[name="' + name + '"]' );
		if ( ! field ) {
			field = document.createElement( 'input' );
			field.type = 'hidden';
			field.name = name;
			form.appendChild( field );
		}
		field.value = value;
	}

	function fill( form ) {
		var elapsed = window.performance && performance.now ? Math.min( 99999, Math.round( performance.now() / 100 ) ) : 99999;
		put( form, 'tlbuf_token', token );
		put( form, 'tlbuf_b', 'm' + stats.m + '.k' + stats.k + '.t' + stats.t + '.s' + stats.s + '.f' + stats.f + '.u' + stats.u + '.w' + webdriver + '.h' + headless + '.e' + elapsed );
	}

	function init() {
		var i;
		for ( i = 0; i < document.forms.length; i++ ) {
			if ( isPostForm( document.forms[ i ] ) ) {
				fetchToken();
				break;
			}
		}
	}

	document.addEventListener( 'mousemove', function ( event ) { count( 'm', event ); }, { passive: true } );
	document.addEventListener( 'keydown', function ( event ) { count( 'k', event ); }, { passive: true } );
	document.addEventListener( 'touchstart', function ( event ) { count( 't', event ); }, { passive: true } );
	window.addEventListener( 'scroll', function ( event ) { count( 's', event ); }, { passive: true } );

	document.addEventListener( 'focusin', function ( event ) {
		if ( event.target && event.target.form ) {
			count( 'f', event );
			fetchToken();
		}
	} );

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( isPostForm( form ) ) {
			fill( form );
		}
	}, true );

	// Keep the fields current while the visitor types, for scripts that submit without a submit event.
	[ 'input', 'change' ].forEach( function ( name ) {
		document.addEventListener( name, function ( event ) {
			var form = event.target && event.target.form;
			if ( isPostForm( form ) ) {
				fill( form );
			}
		}, true );
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
