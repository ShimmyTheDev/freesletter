<?php
/**
 * Signup form: block, shortcode, widget and registration checkbox.
 *
 * @package Freesletter
 */

namespace Freesletter\Frontend;

use Freesletter\Consent;
use Freesletter\Lists;
use Freesletter\Settings;
use Freesletter\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the form and handles what it sends.
 */
final class SignupForm {

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
		add_action( 'widgets_init', static fn() => register_widget( Widget::class ) );
		add_action( 'rest_api_init', array( self::class, 'rest' ) );
		add_action( 'register_form', array( self::class, 'registration_field' ) );
		add_action( 'woocommerce_register_form', array( self::class, 'registration_field' ) );
		add_action( 'user_register', array( self::class, 'registered' ) );
	}

	/**
	 * Register shortcode, block and assets.
	 */
	public static function init(): void {
		wp_register_style( 'freesletter-form', FREESLETTER_URL . 'assets/form.css', array(), FREESLETTER_VERSION );
		wp_register_script(
			'freesletter-form',
			FREESLETTER_URL . 'assets/form.js',
			array(),
			FREESLETTER_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_register_script(
			'freesletter-block',
			FREESLETTER_URL . 'blocks/signup/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			FREESLETTER_VERSION,
			true
		);
		wp_set_script_translations( 'freesletter-block', 'freesletter', FREESLETTER_DIR . 'languages' );
		wp_add_inline_script(
			'freesletter-block',
			'window.freesletterLists = ' . wp_json_encode(
				is_admin() ? array_map(
					static fn( $l ) => array(
						'id'   => (int) $l->id,
						'name' => $l->name,
					),
					Lists::all()
				) : array(),
				JSON_HEX_TAG
			) . ';',
			'before'
		);
		register_block_type( FREESLETTER_DIR . 'blocks/signup', array( 'render_callback' => array( self::class, 'block' ) ) );
		add_shortcode( 'freesletter', array( self::class, 'shortcode' ) );
	}

	/**
	 * Render the block.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function block( $attributes ): string {
		return '<div ' . get_block_wrapper_attributes() . '>' . self::html(
			array(
				'lists'       => (array) $attributes['lists'],
				'choose'      => (bool) $attributes['choose'],
				'heading'     => '' === $attributes['heading'] ? null : $attributes['heading'],
				'description' => $attributes['description'],
				'source'      => 'block',
			)
		) . '</div>';
	}

	/**
	 * Render the shortcode: [freesletter lists="1,2" choose="yes" heading="..." description="..."].
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'lists'       => '',
				'choose'      => 'no',
				'heading'     => null,
				'description' => '',
			),
			$atts,
			'freesletter'
		);
		return self::html(
			array(
				'lists'  => wp_parse_id_list( $atts['lists'] ),
				'choose' => in_array( strtolower( $atts['choose'] ), array( 'yes', '1', 'true' ), true ),
				'source' => 'shortcode',
			) + $atts
		);
	}

	/**
	 * Proof that the site itself put these lists in the form.
	 *
	 * @param string $lists Comma-separated ids.
	 */
	private static function sign( string $lists ): string {
		return substr( hash_hmac( 'sha256', 'lists|' . $lists, Settings::secret() ), 0, 32 );
	}

	/**
	 * Form markup.
	 *
	 * @param array $args Keys: lists, choose, heading, description, source.
	 */
	public static function html( array $args ): string {
		wp_enqueue_style( 'freesletter-form' );
		wp_enqueue_script( 'freesletter-form' );

		$uid     = wp_unique_id( 'freesletter-' );
		$heading = $args['heading'] ?? Settings::get( 'form_heading' );
		$lists   = implode( ',', Lists::valid_ids( $args['lists'] ?? array() ) );
		$choices = empty( $args['choose'] ) ? array() : Lists::all( true );
		if ( $choices && $lists ) {
			$choices = array_filter( $choices, static fn( $l ) => in_array( $l->id, explode( ',', $lists ), false ) ); // phpcs:ignore WordPress.PHP.StrictInArray -- Both numeric strings.
		}
		ob_start();
		?>
<form class="freesletter-form" method="post" action="<?php echo esc_url( Pages::url( 'subscribe' ) ); ?>" data-endpoint="<?php echo esc_url( rest_url( 'freesletter/v1/subscribe' ) ); ?>" style="--freesletter-brand:<?php echo esc_attr( Settings::get( 'brand_color' ) ); ?>;--freesletter-on-brand:<?php echo esc_attr( \Freesletter\Renderer::text_on( Settings::get( 'brand_color' ) ) ); ?>">
		<?php if ( $heading ) : ?>
	<h3 class="freesletter-heading"><?php echo esc_html( $heading ); ?></h3>
		<?php endif; ?>
		<?php if ( ! empty( $args['description'] ) ) : ?>
	<p><?php echo esc_html( $args['description'] ); ?></p>
		<?php endif; ?>
	<div class="freesletter-fields">
		<?php if ( Settings::get( 'form_ask_name' ) ) : ?>
		<p><label for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'First name', 'freesletter' ); ?></label>
		<input id="<?php echo esc_attr( $uid ); ?>-name" type="text" name="first_name" maxlength="100" autocomplete="given-name"></p>
		<?php endif; ?>
		<p><label for="<?php echo esc_attr( $uid ); ?>-email"><?php esc_html_e( 'Email address', 'freesletter' ); ?></label>
		<input id="<?php echo esc_attr( $uid ); ?>-email" type="email" name="email" maxlength="190" autocomplete="email" required></p>
	</div>
		<?php if ( $choices ) : ?>
	<fieldset><legend><?php esc_html_e( 'What would you like to receive?', 'freesletter' ); ?></legend>
			<?php foreach ( $choices as $list ) : ?>
		<label class="freesletter-check"><input type="checkbox" name="lists[]" value="<?php echo (int) $list->id; ?>"> <span><?php echo esc_html( $list->name ); ?></span></label>
		<?php endforeach; ?>
	</fieldset>
		<?php elseif ( $lists ) : ?>
	<input type="hidden" name="fixed_lists" value="<?php echo esc_attr( $lists ); ?>">
	<input type="hidden" name="fixed_key" value="<?php echo esc_attr( self::sign( $lists ) ); ?>">
		<?php endif; ?>
	<p class="freesletter-extra" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
	<input type="hidden" name="source" value="<?php echo esc_attr( $args['source'] ?? 'form' ); ?>">
	<label class="freesletter-check"><input type="checkbox" name="consent" value="1" required> <span><?php echo esc_html( Settings::get( 'consent_text' ) ); ?></span></label>
	<button type="submit" class="wp-element-button freesletter-button"><?php echo esc_html( Settings::get( 'form_button' ) ); ?></button>
	<p class="freesletter-message" role="status" aria-live="polite" data-error="<?php esc_attr_e( 'Something went wrong. Please try again.', 'freesletter' ); ?>"></p>
</form>
		<?php
		return ob_get_clean();
	}

	/**
	 * Register the endpoint used by the form's script.
	 */
	public static function rest(): void {
		register_rest_route(
			'freesletter/v1',
			'/subscribe',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true', // Public form; limits are in handle().
				'callback'            => static function ( \WP_REST_Request $request ) {
					$result = self::handle( $request->get_params() );
					if ( is_wp_error( $result ) ) {
						$result->add_data( array( 'status' => 'freesletter_rate' === $result->get_error_code() ? 429 : 400 ) );
						return $result;
					}
					return array( 'message' => $result );
				},
			)
		);
	}

	/**
	 * Handle a sent form.
	 *
	 * The answer is the same for new and existing addresses, so the form does not reveal
	 * who is subscribed.
	 *
	 * @param array $input Unslashed input.
	 * @return string|\WP_Error Message for the visitor.
	 */
	public static function handle( array $input ) {
		$text = static fn( $key ) => isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
		if ( '' !== $text( 'website' ) ) {
			return (string) Settings::get( 'success_message' ); // Hidden field filled in: a bot.
		}
		if ( ! self::allow() ) {
			return new \WP_Error( 'freesletter_rate', __( 'Too many tries. Please wait an hour and try again.', 'freesletter' ) );
		}
		if ( empty( $input['consent'] ) ) {
			return new \WP_Error( 'freesletter_consent', __( 'Please tick the box to agree.', 'freesletter' ) );
		}
		$fixed = $text( 'fixed_lists' );
		$lists = $fixed && hash_equals( self::sign( $fixed ), $text( 'fixed_key' ) )
			? Lists::valid_ids( explode( ',', $fixed ) )
			: Lists::valid_ids( $input['lists'] ?? array(), true );
		$done  = Subscribers::signup(
			array(
				'email'        => $text( 'email' ),
				'first_name'   => $text( 'first_name' ),
				'last_name'    => $text( 'last_name' ),
				'lists'        => $lists,
				'source'       => in_array( $text( 'source' ), array( 'block', 'shortcode', 'widget' ), true ) ? $text( 'source' ) : 'form',
				'consent_text' => (string) Settings::get( 'consent_text' ),
			)
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return Settings::get( 'double_optin' ) ? (string) Settings::get( 'success_message' ) : __( 'Thank you! You are on the list.', 'freesletter' );
	}

	/**
	 * Limit signups per visitor per hour.
	 */
	private static function allow(): bool {
		$key   = 'freesletter_rate_' . substr( hash_hmac( 'sha256', Consent::ip(), Settings::secret() ), 0, 24 );
		$entry = get_transient( $key );
		if ( ! is_array( $entry ) || $entry['until'] <= time() ) {
			$entry = array(
				'count' => 0,
				'until' => time() + HOUR_IN_SECONDS,
			);
		}
		if ( $entry['count'] >= (int) Settings::get( 'rate_limit' ) ) {
			return false;
		}
		++$entry['count'];
		set_transient( $key, $entry, max( 1, $entry['until'] - time() ) );
		return true;
	}

	/**
	 * Checkbox on the registration forms. Never ticked in advance.
	 */
	public static function registration_field(): void {
		if ( Settings::get( 'registration_optin' ) ) {
			echo '<p class="form-row"><label><input type="checkbox" name="freesletter_register_optin" value="1"> ' . esc_html( Settings::get( 'checkout_label' ) ) . '</label></p>';
		}
	}

	/**
	 * Sign up a newly registered user who ticked the box.
	 *
	 * @param int $user_id User id.
	 */
	public static function registered( $user_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification -- Runs inside WordPress's own registration, which did its checks.
		if ( ! Settings::get( 'registration_optin' ) || empty( $_POST['freesletter_register_optin'] ) ) {
			return;
		}
		$user = get_userdata( $user_id );
		Subscribers::signup(
			array(
				'email'        => $user->user_email,
				'first_name'   => $user->first_name,
				'last_name'    => $user->last_name,
				'lists'        => self::shop_lists(),
				'source'       => 'registration',
				'consent_text' => (string) Settings::get( 'checkout_label' ),
			)
		);
	}

	/**
	 * List for checkout and registration signups.
	 */
	public static function shop_lists(): array {
		return Lists::valid_ids( array( (int) Settings::get( 'shop_list' ) ) );
	}
}
