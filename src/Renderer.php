<?php
/**
 * Turns templates, content and merge tags into finished emails.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Email rendering. Shared parts are built once per campaign, personal parts per reader.
 */
final class Renderer {

	/**
	 * Available templates with the content a new campaign starts with.
	 */
	public static function templates(): array {
		$hello = '<p>' . __( 'Hi {first_name|there},', 'freesletter' ) . '</p>';
		$list  = array(
			'announcement' => array(
				'label'   => __( 'Announcement', 'freesletter' ),
				'help'    => __( 'Coloured header with a large headline.', 'freesletter' ),
				'content' => $hello . '<p>' . __( 'Write your news here.', 'freesletter' ) . '</p><p>{button:' . __( 'Read more', 'freesletter' ) . '|{site_url}}</p>',
			),
			'digest'       => array(
				'label'   => __( 'Digest', 'freesletter' ),
				'help'    => __( 'Your latest posts with pictures and summaries.', 'freesletter' ),
				'content' => $hello . '<p>' . __( 'Here is what we published recently.', 'freesletter' ) . '</p><p>{latest_posts:3}</p>',
			),
			'promo'        => array(
				'label'   => __( 'Product promo', 'freesletter' ),
				'help'    => __( 'Products from your WooCommerce shop.', 'freesletter' ),
				'content' => $hello . '<p>' . __( 'New in our shop:', 'freesletter' ) . '</p><p>{latest_products:4}</p>',
			),
			'coupon'       => array(
				'label'   => __( 'Coupon', 'freesletter' ),
				'help'    => __( 'A discount code in a highlighted box.', 'freesletter' ),
				'content' => $hello . '<p>' . __( 'Enjoy a discount on your next order.', 'freesletter' ) . '</p><p>{coupon}</p><p>{button:' . __( 'Shop now', 'freesletter' ) . '|{site_url}}</p>',
			),
			'plain'        => array(
				'label'   => __( 'Plain', 'freesletter' ),
				'help'    => __( 'Looks like a personal email.', 'freesletter' ),
				'content' => $hello . '<p>' . __( 'Write your message here.', 'freesletter' ) . '</p>',
			),
			'html'         => array(
				'label'   => __( 'Custom HTML', 'freesletter' ),
				'help'    => __( 'Your own complete HTML. An unsubscribe link is added if you leave it out.', 'freesletter' ),
				'content' => '',
			),
		);
		return (array) apply_filters( 'freesletter_templates', $list );
	}

	/**
	 * Start content of each template, in the language of the site.
	 */
	public static function starters(): array {
		return Plugin::in_site_language( static fn() => wp_list_pluck( self::templates(), 'content' ) );
	}

	/**
	 * Merge tags with descriptions, for the help panel.
	 */
	public static function tags(): array {
		$tags = array(
			'{first_name|there}'      => __( 'First name, or the word after the line if unknown', 'freesletter' ),
			'{last_name}'             => __( 'Last name', 'freesletter' ),
			'{email}'                 => __( 'Email address', 'freesletter' ),
			'{site_name}'             => __( 'Name of your site', 'freesletter' ),
			'{site_url}'              => __( 'Address of your site', 'freesletter' ),
			'{button:Label|https://}' => __( 'Button', 'freesletter' ),
			'{latest_posts:3}'        => __( 'Latest posts', 'freesletter' ),
			'{unsubscribe_url}'       => __( 'Unsubscribe link', 'freesletter' ),
			'{preferences_url}'       => __( 'Preferences link', 'freesletter' ),
		);
		if ( Plugin::has_woo() ) {
			$tags += array(
				'{latest_products:4}' => __( 'Latest products', 'freesletter' ),
				'{products:12,34}'    => __( 'Chosen products, by ID', 'freesletter' ),
				'{coupon}'            => __( 'Coupon box: the code of this campaign, or the reader\'s signup coupon', 'freesletter' ),
				'{coupon_code}'       => __( 'Only the coupon code', 'freesletter' ),
			);
		}
		return $tags;
	}

	/**
	 * Build the part of an email that is the same for everyone.
	 *
	 * @param string $template  Template name.
	 * @param string $content   HTML content with merge tags.
	 * @param string $heading   Headline.
	 * @param string $preheader Preview text.
	 */
	public static function build( string $template, string $content, string $heading = '', string $preheader = '' ): string {
		return Plugin::in_site_language( static fn() => self::build_now( $template, $content, $heading, $preheader ) );
	}

	/**
	 * Build it in the current language.
	 *
	 * @param string $template  Template name.
	 * @param string $content   HTML content with merge tags.
	 * @param string $heading   Headline.
	 * @param string $preheader Preview text.
	 */
	private static function build_now( string $template, string $content, string $heading, string $preheader ): string {
		// The rich-text editor puts http:// in front of tags used as links.
		$content = preg_replace( '#https?://(\{(?:unsubscribe|preferences|site)_url\})#', '$1', $content );
		$content = self::shared_tags( $content );

		if ( 'html' === $template ) {
			if ( ! str_contains( $content, '{unsubscribe_url}' ) ) {
				$footer  = self::footer();
				$content = preg_match( '#</body>#i', $content ) ? preg_replace( '#</body>#i', addcslashes( $footer, '\\$' ) . '</body>', $content, 1 ) : $content . $footer;
			}
			return $content;
		}

		$vars = array(
			'template'   => $template,
			'content'    => self::style( $content ),
			'heading'    => esc_html( self::shared_tags( $heading ) ),
			'preheader'  => esc_html( self::shared_tags( $preheader ) ),
			'footer'     => self::footer(),
			'brand'      => Settings::get( 'brand_color' ),
			'on_brand'   => self::text_on( Settings::get( 'brand_color' ) ),
			'background' => Settings::get( 'background_color' ),
			'logo'       => Settings::get( 'logo_url' ),
			'site_name'  => get_bloginfo( 'name', 'display' ),
		);

		$file = 'freesletter/' . sanitize_file_name( $template ) . '.php';
		$file = locate_template( $file );
		if ( ! $file ) {
			$file = FREESLETTER_DIR . 'templates/email/layout.php';
		}
		ob_start();
		( static function ( $freesletter_file, $vars ) {
			extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract -- Fixed set of names for templates.
			include $freesletter_file;
		} )( $file, $vars );
		return ob_get_clean();
	}

	/**
	 * Fill in the personal parts.
	 *
	 * @param string $html        Result of build().
	 * @param object $subscriber  Subscriber row.
	 * @param int    $campaign_id Campaign id, or 0 for system emails, previews and tests.
	 * @param string $coupon      Coupon code to show.
	 */
	public static function personalize( string $html, object $subscriber, int $campaign_id = 0, string $coupon = '' ): string {
		$html = self::personal_tags( $html, $subscriber, $campaign_id, $coupon, true );
		if ( ! $campaign_id ) {
			return $html;
		}
		$id = (int) $subscriber->id;
		if ( Settings::get( 'track_clicks' ) ) {
			$own  = Frontend\Pages::url( '' );
			$tags = new \WP_HTML_Tag_Processor( $html );
			while ( $tags->next_tag( 'a' ) ) {
				$href = $tags->get_attribute( 'href' );
				if ( is_string( $href ) && preg_match( '#^https?://#i', $href ) && ! str_starts_with( $href, $own ) ) {
					$tags->set_attribute( 'href', Events::click_url( $campaign_id, $id, $href ) );
				}
			}
			$html = $tags->get_updated_html();
		}
		if ( Settings::get( 'track_opens' ) ) {
			$pixel = '<img src="' . esc_url( Events::open_url( $campaign_id, $id ) ) . '" width="1" height="1" alt="" style="display:block;border:0">';
			$html  = preg_match( '#</body>#i', $html ) ? preg_replace( '#</body>#i', addcslashes( $pixel, '\\$' ) . '</body>', $html, 1 ) : $html . $pixel;
		}
		return $html;
	}

	/**
	 * Fill in a subject line.
	 *
	 * @param string $subject    Subject with tags.
	 * @param object $subscriber Subscriber row.
	 * @param string $coupon     Coupon code.
	 */
	public static function subject( string $subject, object $subscriber, string $coupon = '' ): string {
		return self::personal_tags( self::shared_tags( $subject ), $subscriber, 0, $coupon, false );
	}

	/**
	 * Replace personal merge tags in one pass, so values can never contain working tags.
	 *
	 * @param string $text        Text with tags.
	 * @param object $subscriber  Subscriber row.
	 * @param int    $campaign_id Campaign id.
	 * @param string $coupon      Coupon code.
	 * @param bool   $is_html     Whether to escape for HTML.
	 */
	private static function personal_tags( string $text, object $subscriber, int $campaign_id, string $coupon, bool $is_html ): string {
		$c = $campaign_id ? array( 'c' => $campaign_id ) : array();
		return preg_replace_callback(
			'/\{(first_name|last_name|email|unsubscribe_url|preferences_url|coupon_code|coupon)(?:\|([^{}]*))?\}/',
			static function ( $m ) use ( $subscriber, $coupon, $is_html, $c ) {
				switch ( $m[1] ) {
					case 'coupon':
						return $is_html ? self::coupon_box( $coupon ) : $coupon;
					case 'coupon_code':
						$value = $coupon;
						break;
					case 'unsubscribe_url':
						$value = Frontend\Pages::url( 'unsubscribe', array( 't' => $subscriber->token ) + $c );
						break;
					case 'preferences_url':
						$value = Frontend\Pages::url( 'preferences', array( 't' => $subscriber->token ) );
						break;
					default:
						$value = (string) $subscriber->{$m[1]};
				}
				if ( '' === $value ) {
					return $m[2] ?? ''; // The fallback was written by the site owner and is already part of the text.
				}
				return $is_html ? esc_html( $value ) : $value;
			},
			$text
		);
	}

	/**
	 * Replace tags that are the same for every reader.
	 *
	 * @param string $text Text with tags.
	 */
	private static function shared_tags( string $text ): string {
		$text = strtr(
			$text,
			array(
				'{site_name}' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'{site_url}'  => home_url( '/' ),
			)
		);
		$text = preg_replace_callback(
			'/\{button:([^|{}]+)\|([^{}]+)\}/',
			static fn( $m ) => self::button( wp_strip_all_tags( $m[1] ), wp_strip_all_tags( $m[2] ) ),
			$text
		);
		// Blocks may not sit inside a paragraph.
		$text = preg_replace( '#<p[^>]*>\s*(\{(?:latest_posts|latest_products|products|coupon)(?::[\d,\s]*)?\})\s*</p>#', '$1', $text );
		return preg_replace_callback(
			'/\{(latest_posts|latest_products|products)(?::([\d,\s]*))?\}/',
			static function ( $m ) {
				$arg = $m[2] ?? '';
				if ( 'latest_posts' === $m[1] ) {
					return self::posts( min( 20, max( 1, (int) $arg ) ) );
				}
				if ( ! Plugin::has_woo() ) {
					return '';
				}
				return self::products( 'products' === $m[1] ? wp_parse_id_list( $arg ) : array(), min( 20, max( 1, (int) $arg ) ) );
			},
			$text
		);
	}

	/**
	 * Button.
	 *
	 * @param string $label Label.
	 * @param string $url   Address; may be a merge tag's value.
	 */
	public static function button( string $label, string $url ): string {
		$brand = Settings::get( 'brand_color' );
		return sprintf(
			'<a href="%1$s" data-button="1" style="display:inline-block;background:%2$s;color:%3$s;text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:6px">%4$s</a>',
			esc_url( html_entity_decode( trim( $url ) ) ),
			esc_attr( $brand ),
			esc_attr( self::text_on( $brand ) ),
			esc_html( html_entity_decode( $label, ENT_QUOTES ) )
		);
	}

	/**
	 * Highlighted coupon code.
	 *
	 * @param string $code Coupon code.
	 */
	public static function coupon_box( string $code ): string {
		if ( '' === $code ) {
			return '';
		}
		return sprintf(
			'<div style="margin:24px 0;padding:20px;border:2px dashed %s;border-radius:8px;text-align:center;font-size:24px;font-weight:bold;letter-spacing:2px">%s</div>',
			esc_attr( Settings::get( 'brand_color' ) ),
			esc_html( $code )
		);
	}

	/**
	 * Latest posts.
	 *
	 * @param int $count How many.
	 */
	private static function posts( int $count ): string {
		$html  = '';
		$posts = get_posts(
			array(
				'numberposts'  => $count,
				'has_password' => false,
			)
		);
		foreach ( $posts as $post ) {
			$image = get_the_post_thumbnail_url( $post, 'medium_large' );
			$html .= '<div style="margin:0 0 28px">'
				. ( $image ? sprintf( '<a href="%s"><img src="%s" alt="" width="536" style="width:100%%;max-width:536px;height:auto;border-radius:6px"></a>', esc_url( get_permalink( $post ) ), esc_url( $image ) ) : '' )
				. sprintf( '<h2><a href="%s">%s</a></h2>', esc_url( get_permalink( $post ) ), esc_html( wp_strip_all_tags( get_the_title( $post ) ) ) )
				. '<p>' . esc_html( wp_trim_words( wp_strip_all_tags( get_the_excerpt( $post ) ), 35 ) ) . '</p></div>';
		}
		return self::no_tags( $html );
	}

	/**
	 * Products, two per row.
	 *
	 * @param int[] $ids   Chosen products; empty for the latest.
	 * @param int   $count How many when none are chosen.
	 */
	private static function products( array $ids, int $count ): string {
		$products = $ids
			? array_filter( array_map( 'wc_get_product', array_slice( $ids, 0, 20 ) ), static fn( $p ) => $p && 'publish' === $p->get_status() )
			: wc_get_products(
				array(
					'limit'      => $count,
					'status'     => 'publish',
					'visibility' => 'catalog',
					'orderby'    => 'date',
					'order'      => 'DESC',
				)
			);
		$html     = '';
		foreach ( array_chunk( $products, 2 ) as $row ) {
			$html .= '<tr>';
			foreach ( $row as $product ) {
				$image = $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) : '';
				$html .= sprintf(
					'<td width="50%%" valign="top" style="padding:0 8px 24px;text-align:center">%2$s<p><a href="%1$s">%3$s</a><br>%4$s</p></td>',
					esc_url( $product->get_permalink() ),
					$image ? sprintf( '<a href="%s"><img src="%s" alt="" width="250" style="width:100%%;max-width:250px;height:auto;border-radius:6px"></a>', esc_url( $product->get_permalink() ), esc_url( $image ) ) : '',
					esc_html( $product->get_name() ),
					wp_kses(
						$product->get_price_html(),
						array(
							'del'  => array(),
							'ins'  => array(),
							'span' => array(),
						)
					)
				);
			}
			$html .= '</tr>';
		}
		return self::no_tags( $html ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $html . '</table>' : '' );
	}

	/**
	 * Stop post or product text from being read as merge tags.
	 *
	 * @param string $html HTML.
	 */
	private static function no_tags( string $html ): string {
		return strtr(
			$html,
			array(
				'{' => '&#123;',
				'}' => '&#125;',
			)
		);
	}

	/**
	 * Footer with the postal address and the required links.
	 */
	public static function footer(): string {
		$address = trim( (string) Settings::get( 'postal_address' ) );
		return '<div style="padding:24px 16px;text-align:center;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#6b7280">'
			. '<strong>' . esc_html( get_bloginfo( 'name' ) ) . '</strong><br>'
			. ( $address ? nl2br( esc_html( $address ) ) . '<br>' : '' )
			. '<a href="{preferences_url}" style="color:#6b7280">' . esc_html__( 'Change my preferences', 'freesletter' ) . '</a> &middot; '
			. '<a href="{unsubscribe_url}" style="color:#6b7280">' . esc_html__( 'Unsubscribe', 'freesletter' ) . '</a></div>';
	}

	/**
	 * Put basic styles directly on elements, because many mail apps ignore style sheets.
	 *
	 * @param string $html Content.
	 */
	private static function style( string $html ): string {
		$styles = array(
			'P'          => 'margin:0 0 16px',
			'H1'         => 'margin:0 0 16px;font-size:28px;line-height:1.25',
			'H2'         => 'margin:16px 0 12px;font-size:22px;line-height:1.3',
			'H3'         => 'margin:16px 0 8px;font-size:18px;line-height:1.3',
			'UL'         => 'margin:0 0 16px;padding-left:24px',
			'OL'         => 'margin:0 0 16px;padding-left:24px',
			'BLOCKQUOTE' => 'margin:0 0 16px;padding-left:16px;border-left:4px solid #d1d5db',
			'A'          => 'color:' . Settings::get( 'brand_color' ),
			'IMG'        => 'max-width:100%;height:auto;border:0',
		);
		$tags   = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$style = $styles[ $tags->get_tag() ] ?? '';
			if ( $style && ! $tags->get_attribute( 'data-button' ) ) {
				$own = $tags->get_attribute( 'style' );
				$tags->set_attribute( 'style', $style . ( is_string( $own ) && '' !== $own ? ';' . $own : '' ) );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Black or white, whichever is easier to read on the given colour.
	 *
	 * @param string $hex Background colour.
	 */
	public static function text_on( string $hex ): string {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$linear            = static function ( $part ) {
			$v = hexdec( $part ) / 255;
			return $v <= 0.04045 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
		};
		list( $r, $g, $b ) = array_map( $linear, str_split( $hex, 2 ) );
		return ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b ) > 0.179 ? '#111827' : '#ffffff';
	}
}
