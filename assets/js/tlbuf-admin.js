( function () {
	'use strict';

	var cfg = window.tlbufRadar;
	var box = document.getElementById( 'tlbuf-radar' );
	var form = document.querySelector( '.wrap form[action="options.php"]' );
	if ( ! cfg || ! box || ! form ) {
		return;
	}

	var HUES = [ '#f59e0b', '#a78bfa', '#f472b6', '#f87171', '#60a5fa', '#34d399', '#22d3ee', '#fb923c', '#c084fc' ];
	var N = cfg.signals.length;
	var CX = 300, CY = 235, R0 = 40, R = 150;

	function esc( s ) {
		return String( s ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /"/g, '&quot;' );
	}
	function clamp( v, a, b ) {
		return Math.max( a, Math.min( b, v ) );
	}
	function num( v ) {
		return Math.round( v * 10 ) / 10;
	}
	function rgb( h ) {
		return [ parseInt( h.substr( 1, 2 ), 16 ), parseInt( h.substr( 3, 2 ), 16 ), parseInt( h.substr( 5, 2 ), 16 ) ];
	}
	function hex( c ) {
		return '#' + c.map( function ( x ) {
			var s = Math.round( clamp( x, 0, 255 ) ).toString( 16 );
			return s.length < 2 ? '0' + s : s;
		} ).join( '' );
	}
	function lerp( a, b, t ) {
		var x = rgb( a ), y = rgb( b );
		return hex( [ x[ 0 ] + ( y[ 0 ] - x[ 0 ] ) * t, x[ 1 ] + ( y[ 1 ] - x[ 1 ] ) * t, x[ 2 ] + ( y[ 2 ] - x[ 2 ] ) * t ] );
	}
	function fmt( s, v ) {
		return String( s ).replace( '%s', v ).replace( '%d', v ).replace( '%%', '%' );
	}

	function read() {
		var w = [], i, el, thr, mode = 'block', radios;
		for ( i = 0; i < N; i++ ) {
			el = form.querySelector( '[name="' + cfg.option + '[w_' + cfg.signals[ i ].key + ']"]' );
			w.push( el ? clamp( parseInt( el.value, 10 ) || 0, 0, 100 ) : 0 );
		}
		el = form.querySelector( '[name="' + cfg.option + '[threshold]"]' );
		thr = el ? clamp( parseInt( el.value, 10 ) || 70, 1, 100 ) : 70;
		radios = form.querySelectorAll( '[name="' + cfg.option + '[mode]"]' );
		for ( i = 0; i < radios.length; i++ ) {
			if ( radios[ i ].checked ) {
				mode = radios[ i ].value;
			}
		}
		return { w: w, thr: thr, mode: mode };
	}

	// Share of single signals and pairs of signals that reach the threshold.
	function strictness( w, thr ) {
		var total = 0, hit = 0, i, j;
		for ( i = 0; i < w.length; i++ ) {
			total++;
			if ( w[ i ] >= thr ) {
				hit++;
			}
			for ( j = i + 1; j < w.length; j++ ) {
				total++;
				if ( w[ i ] + w[ j ] >= thr ) {
					hit++;
				}
			}
		}
		return total ? hit / total : 0;
	}

	// Teal while calm, amber then red as the filter gets stricter.
	function tint( k ) {
		var t = clamp( ( k - 0.7 ) / 0.3, 0, 1 );
		var a = t < 0.5 ? lerp( '#2dd4bf', '#fbbf24', t * 2 ) : lerp( '#fbbf24', '#ef4444', ( t - 0.5 ) * 2 );
		return { a: a, b: lerp( a, '#ffffff', 0.35 ), c: lerp( a, '#000000', 0.2 ), d: lerp( a, '#ffffff', 0.8 ) };
	}

	function point( i, v ) {
		var a = ( -90 + i * 360 / N ) * Math.PI / 180, r = R0 + v / 100 * ( R - R0 );
		return [ CX + r * Math.cos( a ), CY + r * Math.sin( a ) ];
	}

	function defs( s, m ) {
		return '<defs>' +
			'<linearGradient id="tlbuf-sl-' + s + '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#e2e8f0"/><stop offset="1" stop-color="#8b97aa"/></linearGradient>' +
			'<linearGradient id="tlbuf-sr-' + s + '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#7a869b"/><stop offset="1" stop-color="#3a4558"/></linearGradient>' +
			'<filter id="tlbuf-b1-' + s + '" x="-60%" y="-60%" width="220%" height="220%"><feGaussianBlur stdDeviation="3"/></filter>' +
			'<filter id="tlbuf-b2-' + s + '" x="-60%" y="-60%" width="220%" height="220%"><feGaussianBlur stdDeviation="6"/></filter>' +
			'<radialGradient id="tlbuf-hl-' + s + '" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="' + m.a + '" stop-opacity=".14"/><stop offset="1" stop-color="' + m.a + '" stop-opacity="0"/></radialGradient>' +
			'</defs>';
	}

	// Crest on the forehead: a Y whose arms droop to a horizontal cross as the filter gets stricter (arm 0 = Y, 1 = cross).
	function crest( arm ) {
		var len = 23.4, ang = 50.3 * ( 1 - arm ) * Math.PI / 180;
		var dx = len * Math.cos( ang ), dy = len * Math.sin( ang );
		return 'M128 98V64M128 82L' + num( 128 - dx ) + ' ' + num( 82 - dy ) + 'M128 82L' + num( 128 + dx ) + ' ' + num( 82 - dy );
	}

	// The parts of the helmet that light up: visor, crest and circuits.
	function lit( m, t, dim, arm ) {
		var o = dim ? ' opacity=".4"' : '';
		return '<g' + o + '>' +
			'<polygon points="88,' + num( 110 - t ) + ' 128,' + num( 110 + t ) + ' 168,' + num( 110 - t ) + ' 168,' + num( 116 - t ) + ' 128,' + num( 116 + t ) + ' 88,' + num( 116 - t ) + '" fill="' + m.a + '"/>' +
			'<path d="M124 ' + num( 110 + t ) + 'H132V166H124Z" fill="' + m.a + '"/>' +
			'<path d="' + crest( arm ) + '" fill="none" stroke="' + m.b + '" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>' +
			'<g fill="none" stroke="' + m.c + '" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M100 126V150L110 160V190"/><path d="M156 126V150L146 160V190"/><path d="M80 130V146"/><path d="M176 130V146"/></g>' +
			'<g fill="' + m.b + '"><circle cx="100" cy="126" r="4"/><circle cx="110" cy="190" r="4"/><circle cx="156" cy="126" r="4"/><circle cx="146" cy="190" r="4"/><circle cx="80" cy="130" r="3"/><circle cx="176" cy="130" r="3"/></g>' +
			'</g>';
	}

	function helm( s, m, t, dim, x, y, scale, arm ) {
		var tr = 'translate(' + num( x - 128 * scale ) + ' ' + num( y - 135 * scale ) + ') scale(' + scale + ')';
		return '<g transform="' + tr + '">' +
			'<path d="M128 48H78L60 72L64 150L96 206L128 222Z" fill="url(#tlbuf-sl-' + s + ')"/>' +
			'<path d="M128 48H178L196 72L192 150L160 206L128 222Z" fill="url(#tlbuf-sr-' + s + ')"/>' +
			'<path d="M60 72L78 48H178L196 72" fill="none" stroke="' + m.b + '" stroke-width="3" stroke-linejoin="round"/>' +
			'<path d="M64 150L96 206L128 222L160 206L192 150" fill="none" stroke="#0b1220" stroke-opacity=".35" stroke-width="3" stroke-linejoin="round"/>' +
			'<path d="M121 120H135V218.5L128 222L121 218.5Z" fill="#2b364a"/>' +
			'<path d="M84 106H172V120H84Z" fill="#0b1220"/><path d="M120 106H136V172H120Z" fill="#0b1220"/>' +
			lit( m, t, dim, arm ) +
			'<path d="M96 ' + num( 113 - t ) + 'L128 ' + num( 113 + t ) + 'L160 ' + num( 113 - t ) + 'M128 ' + num( 113 + t ) + 'V162" fill="none" stroke="' + m.d + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" opacity=".9"/>' +
			'<g filter="url(#tlbuf-b1-' + s + ')" class="tlbuf-breathe" style="mix-blend-mode:screen">' + lit( m, t, dim, arm ) + '</g>' +
			'</g>';
	}

	function network( m ) {
		var layers = [ [ 40, [ 70, 170, 270, 370, 430 ] ], [ 120, [ 45, 130, 225, 320, 405 ] ], [ 200, [ 85, 185, 285, 380 ] ], [ 280, [ 60, 160, 260, 360, 435 ] ] ];
		var d = '', n = '', i, a, b, p, q;
		for ( i = 0; i < layers.length; i++ ) {
			for ( p = 0; p < layers[ i ][ 1 ].length; p++ ) {
				n += '<circle cx="' + layers[ i ][ 0 ] + '" cy="' + layers[ i ][ 1 ][ p ] + '" r="4" fill="#0a1220" stroke="#2dd4bf" stroke-opacity=".6" stroke-width="1.6"/>';
				if ( i < layers.length - 1 ) {
					for ( q = 0; q < layers[ i + 1 ][ 1 ].length; q++ ) {
						a = layers[ i ]; b = layers[ i + 1 ];
						d += 'M' + a[ 0 ] + ' ' + a[ 1 ][ p ] + 'L' + b[ 0 ] + ' ' + b[ 1 ][ q ];
					}
				}
			}
		}
		return '<svg class="tlbuf-radar__net" viewBox="0 0 320 470" preserveAspectRatio="xMaxYMid slice" aria-hidden="true" focusable="false">' +
			'<defs><linearGradient id="tlbuf-fade" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="140" y2="0"><stop offset="0" stop-color="#000"/><stop offset="1" stop-color="#fff"/></linearGradient><mask id="tlbuf-mask"><rect width="320" height="470" fill="url(#tlbuf-fade)"/></mask></defs>' +
			'<g mask="url(#tlbuf-mask)"><path d="' + d + '" fill="none" stroke="#5eead4" stroke-opacity=".13" stroke-width="1"/>' + n + '</g></svg>';
	}

	function chart( st, k, m, tilt, arm ) {
		var w = st.w, thr = st.thr, i, v, p, x, y, a, anc, dy, o = '', pts = [], summary = [], rad = function ( val ) {
			return R0 + val / 100 * ( R - R0 );
		};
		var dim = 'observe' === st.mode;

		for ( i = 0; i < N; i++ ) {
			p = point( i, w[ i ] );
			pts.push( num( p[ 0 ] ) + ',' + num( p[ 1 ] ) );
			summary.push( cfg.signals[ i ].label + ' ' + w[ i ] );
		}
		o += '<svg viewBox="0 0 600 470" role="img" aria-label="' + esc( cfg.i18n.alt + ' ' + summary.join( ', ' ) + '. ' + fmt( cfg.i18n.flag, thr ) ) + '">';
		o += defs( 'c', m );
		o += '<circle cx="' + CX + '" cy="' + CY + '" r="' + ( R + 30 ) + '" fill="url(#tlbuf-hl-c)"/>';
		[ 25, 50, 75, 100 ].forEach( function ( r ) {
			o += '<circle cx="' + CX + '" cy="' + CY + '" r="' + num( rad( r ) ) + '" fill="none" stroke="#94a3b8" stroke-opacity="' + ( 100 === r ? '.3' : '.12' ) + '"/>';
		} );
		for ( i = 0; i < N; i++ ) {
			p = point( i, 0 ); x = point( i, 100 );
			o += '<line x1="' + num( p[ 0 ] ) + '" y1="' + num( p[ 1 ] ) + '" x2="' + num( x[ 0 ] ) + '" y2="' + num( x[ 1 ] ) + '" stroke="' + HUES[ i ] + '" stroke-opacity=".35"/>';
		}
		o += '<circle cx="' + CX + '" cy="' + CY + '" r="' + num( rad( thr ) ) + '" fill="none" stroke="#f8fafc" stroke-width="1.5" stroke-dasharray="5 5" stroke-opacity=".8"/>';
		o += '<text x="' + num( CX + rad( thr ) * 0.7 + 6 ) + '" y="' + num( CY - rad( thr ) * 0.7 - 4 ) + '" font-size="11" fill="#f8fafc" font-family="inherit">' + esc( fmt( cfg.i18n.flag, thr ) ) + '</text>';
		o += '<polygon points="' + pts.join( ' ' ) + '" fill="none" stroke="#2dd4bf" stroke-width="5" stroke-linejoin="round" filter="url(#tlbuf-b1-c)" class="tlbuf-breathe"/>';
		o += '<polygon points="' + pts.join( ' ' ) + '" fill="#2dd4bf" fill-opacity=".2" stroke="#2dd4bf" stroke-width="2.2" stroke-linejoin="round"/>';
		for ( i = 0; i < N; i++ ) {
			p = point( i, w[ i ] );
			o += '<circle cx="' + num( p[ 0 ] ) + '" cy="' + num( p[ 1 ] ) + '" r="9" fill="' + HUES[ i ] + '" opacity=".35" filter="url(#tlbuf-b1-c)"/><circle cx="' + num( p[ 0 ] ) + '" cy="' + num( p[ 1 ] ) + '" r="5.5" fill="' + HUES[ i ] + '"/>';
		}
		o += '<circle cx="' + CX + '" cy="' + CY + '" r="' + ( R0 - 4 ) + '" fill="#0a1426"/>';
		var circ = 2 * Math.PI * ( R0 - 1 ), total = 0, off = 0, ln;
		for ( i = 0; i < N; i++ ) {
			total += w[ i ];
		}
		if ( total > 0 ) {
			for ( i = 0; i < N; i++ ) {
				ln = Math.max( w[ i ] / total * circ - 2, 0 );
				o += '<circle cx="' + CX + '" cy="' + CY + '" r="' + ( R0 - 1 ) + '" fill="none" stroke="' + HUES[ i ] + '" stroke-width="5" stroke-dasharray="' + num( ln ) + ' ' + num( circ - ln ) + '" stroke-dashoffset="' + num( -off ) + '" transform="rotate(-90 ' + CX + ' ' + CY + ')"/>';
				off += w[ i ] / total * circ;
			}
		}
		o += helm( 'c', m, tilt, dim, CX, CY, 0.27, arm );
		for ( i = 0; i < N; i++ ) {
			a = ( -90 + i * 360 / N ) * Math.PI / 180;
			x = CX + ( R + 22 ) * Math.cos( a );
			y = CY + ( R + 22 ) * Math.sin( a );
			anc = Math.abs( Math.cos( a ) ) < 0.3 ? 'middle' : ( Math.cos( a ) > 0 ? 'start' : 'end' );
			dy = Math.sin( a ) < -0.3 ? -6 : ( Math.sin( a ) > 0.3 ? 16 : 4 );
			o += '<text x="' + num( x ) + '" y="' + num( y + dy - 8 ) + '" text-anchor="' + anc + '" font-size="13" fill="#cbd5e1" font-family="inherit">' + esc( cfg.signals[ i ].label ) + '</text>';
			o += '<text x="' + num( x ) + '" y="' + num( y + dy + 8 ) + '" text-anchor="' + anc + '" font-size="15" font-weight="700" fill="' + HUES[ i ] + '" font-family="inherit">' + w[ i ] + '</text>';
		}
		return o + '</svg>';
	}

	function render() {
		var st = read(), k = strictness( st.w, st.thr ), m = tint( k );
		var tilt = 'observe' === st.mode ? 0 : 1 + 3 * clamp( ( k - 0.4 ) / 0.6, 0, 1 );
		var arm = 'observe' === st.mode ? 0 : clamp( ( k - 0.7 ) / 0.3, 0, 1 );
		var pct = fmt( cfg.i18n.percent, Math.round( k * 100 ) );
		var detail = 'observe' === st.mode ? cfg.i18n.observe : fmt( cfg.i18n.detail, pct );

		box.innerHTML =
			'<div class="tlbuf-radar__chart">' + chart( st, k, m, tilt, arm ) + '</div>' +
			'<div class="tlbuf-radar__side">' + network( m ) +
			'<h2 class="tlbuf-radar__title">' + esc( cfg.i18n.title ) + '</h2>' +
			'<svg class="tlbuf-radar__helm" viewBox="0 0 170 190" aria-hidden="true" focusable="false">' + defs( 's', m ) +
			'<circle cx="85" cy="95" r="80" fill="url(#tlbuf-hl-s)"/>' + helm( 's', m, tilt, 'observe' === st.mode, 85, 95, 0.62, arm ) + '</svg>' +
			'<p class="tlbuf-radar__pct" style="color:' + m.a + '">' + esc( pct ) + '</p>' +
			'<p class="tlbuf-radar__lbl">' + esc( cfg.i18n.strictness ) + '</p>' +
			'<p class="tlbuf-radar__txt">' + esc( cfg.i18n.hint ) + '</p>' +
			'<p class="tlbuf-radar__txt">' + esc( detail ) + '</p></div>';
	}

	form.addEventListener( 'input', render );
	form.addEventListener( 'change', render );
	render();
}() );
