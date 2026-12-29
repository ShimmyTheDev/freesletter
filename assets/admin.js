( function ( $ ) {
	const text = window.freesletterAdmin;

	// Ask before actions that cannot be undone.
	document.addEventListener( 'submit', ( event ) => {
		const question = event.submitter?.dataset.confirm || event.target.dataset.confirm;
		if ( question && ! window.confirm( question ) ) {
			event.preventDefault();
		}
	} );

	document.addEventListener( 'click', async ( event ) => {
		const copy = event.target.closest( '[data-copy]' );
		if ( copy ) {
			const field = document.getElementById( copy.dataset.copy );
			field.select();
			try {
				await navigator.clipboard.writeText( field.value );
			} catch ( error ) {
				document.execCommand( 'copy' ); // Sites without HTTPS have no clipboard access.
			}
			copy.textContent = text.copied;
		}
		const media = event.target.closest( '[data-media]' );
		if ( media ) {
			const frame = window.wp.media( { library: { type: 'image' }, multiple: false } );
			frame.on( 'select', () => {
				document.getElementById( media.dataset.media ).value = frame.state().get( 'selection' ).first().toJSON().url;
			} );
			frame.open();
		}
	} );

	// Growth chart: numbers for the day under the pointer.
	document.querySelectorAll( '.freesletter-chart' ).forEach( ( chart ) => {
		const tip = chart.querySelector( '.freesletter-tip' );
		chart.addEventListener( 'pointermove', ( event ) => {
			const day = event.target.closest( '.day' );
			tip.hidden = ! day;
			if ( day ) {
				const box = chart.getBoundingClientRect();
				tip.textContent = day.dataset.tip;
				const half = tip.offsetWidth / 2;
				tip.style.left = Math.min( box.width - half, Math.max( half, event.clientX - box.left ) ) + 'px';
			}
		} );
		chart.addEventListener( 'pointerleave', () => {
			tip.hidden = true;
		} );
	} );

	const form = document.getElementById( 'freesletter-campaign' );
	if ( ! form ) {
		return;
	}

	// Template choice: switch editor, and offer the starting text of the template.
	const plain = ( html ) => html.replace( /<[^>]*>|&nbsp;|\s/g, '' );
	const editor = () => window.tinymce?.get( 'freesletter_content' );
	const area = document.getElementById( 'freesletter_content' );
	const read = () => ( editor() && ! editor().isHidden() ? editor().getContent() : area.value );
	const write = ( html ) => {
		area.value = html;
		editor()?.setContent( html );
	};
	const radios = [ ...form.querySelectorAll( '[name=template]' ) ];
	const showEditor = () => {
		const html = form.querySelector( '[name=template]:checked' ).value === 'html';
		document.getElementById( 'fl-html' ).hidden = ! html;
		document.getElementById( 'fl-rich' ).hidden = html;
	};
	radios.forEach( ( radio ) =>
		radio.addEventListener( 'change', () => {
			showEditor();
			if ( ! radio.dataset.content ) {
				return;
			}
			const now = plain( read() );
			const untouched = ! now || radios.some( ( r ) => plain( r.dataset.content ) === now );
			if ( untouched || window.confirm( text.replace ) ) {
				write( radio.dataset.content );
			}
		} )
	);
	showEditor();

	// Live audience size.
	const audience = document.getElementById( 'fl-audience' );
	let timer;
	audience.addEventListener( 'input', () => {
		clearTimeout( timer );
		timer = setTimeout( () => {
			const data = new URLSearchParams( { action: 'freesletter_audience', nonce: text.nonce } );
			for ( const [ key, value ] of new FormData( form ) ) {
				if ( key.startsWith( 'audience' ) ) {
					data.append( key, value );
				}
			}
			$.post( text.ajax, data.toString() ).done( ( result ) => {
				audience.querySelector( '.freesletter-count strong' ).textContent = result.data;
			} );
		}, 400 );
	} );
} )( window.jQuery );
