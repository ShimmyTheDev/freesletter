<?php
/**
 * Test site only: deliver all mail to the local mail catcher.
 */
add_action(
	'phpmailer_init',
	function ( $mailer ) {
		if ( defined( 'WP_TESTS_DOMAIN' ) ) {
			return;
		}
		$mailer->isSMTP();
		$mailer->Host        = 'mail';
		$mailer->Port        = 1025;
		$mailer->SMTPAutoTLS = false;
	},
	99
);
add_filter( 'wp_mail_from', fn( $from ) => str_ends_with( $from, '@localhost' ) ? 'shop@example.com' : $from );
