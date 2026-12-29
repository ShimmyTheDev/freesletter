// Sends the signup form without leaving the page. Without JavaScript the form still works.
document.addEventListener( 'submit', async ( event ) => {
	const form = event.target;
	if ( ! form.matches( '.freesletter-form' ) ) {
		return;
	}
	event.preventDefault();
	const button = form.querySelector( '[type=submit]' );
	const message = form.querySelector( '.freesletter-message' );
	const show = ( text, ok ) => {
		message.textContent = text;
		message.className = 'freesletter-message ' + ( ok ? 'is-ok' : 'is-error' );
	};
	button.disabled = true;
	try {
		const response = await fetch( form.dataset.endpoint, { method: 'POST', body: new FormData( form ), credentials: 'omit' } );
		const data = await response.json();
		show( data.message || message.dataset.error, response.ok );
		if ( response.ok ) {
			form.reset();
		}
	} catch ( error ) {
		show( message.dataset.error, false );
	}
	button.disabled = false;
} );
