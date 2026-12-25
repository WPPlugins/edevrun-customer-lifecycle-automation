<?php
/**
 * Merge tags and the email template.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds and sends emails.
 */
final class Fltd_Mailer {

	/**
	 * Replaces merge tags.
	 *
	 * @param string $text Text with {tags}.
	 * @param array  $ctx  Context.
	 * @param bool   $html Escape values for HTML (true) or return plain text.
	 * @return string
	 */
	public static function merge( $text, $ctx, $html = true ) {
		$text = (string) $text;
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}
		return preg_replace_callback(
			'/\{([a-z_]+\.[a-z_]+)\}/',
			function ( $m ) use ( $ctx, $html ) {
				$value = self::tag_value( $m[1], $ctx, $html );
				return null === $value ? $m[0] : $value;
			},
			$text
		);
	}

	/**
	 * Value of one tag, escaped for the target.
	 *
	 * @param string $tag  Tag without braces.
	 * @param array  $ctx  Context.
	 * @param bool   $html HTML target.
	 * @return string|null Null for unknown tags.
	 */
	public static function tag_value( $tag, $ctx, $html ) {
		$order = Fltd_Engine::order( $ctx );
		$cart  = Fltd_Engine::cart( $ctx );
		$plain = null;
		$link  = null;
		switch ( $tag ) {
			case 'customer.first_name':
				$plain = self::first_name( $ctx, $order );
				break;
			case 'customer.email':
				$plain = (string) ( $ctx['email'] ?? '' );
				break;
			case 'order.number':
				$plain = $order ? (string) $order->get_order_number() : '';
				break;
			case 'order.total':
				$plain = $order ? html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ) : '';
				break;
			case 'order.date':
				$plain = $order && $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '';
				break;
			case 'order.items':
				if ( ! $order ) {
					return '';
				}
				$lines = array();
				foreach ( $order->get_items() as $item ) {
					$lines[] = array( $item->get_name(), $item->get_quantity(), $order->get_formatted_line_subtotal( $item ) );
				}
				return $html ? self::items_table( $lines ) : self::items_text( $lines );
			case 'cart.items':
				if ( ! $cart ) {
					return '';
				}
				$lines = array();
				foreach ( Fltd_Carts::items( $cart ) as $line ) {
					$product = wc_get_product( $line['variation_id'] ? $line['variation_id'] : $line['product_id'] );
					if ( $product ) {
						$lines[] = array( $product->get_name(), (int) $line['quantity'], wc_price( (float) $product->get_price() * (int) $line['quantity'], array( 'currency' => $cart['currency'] ) ) );
					}
				}
				return $html ? self::items_table( $lines ) : self::items_text( $lines );
			case 'cart.total':
				$plain = $cart ? html_entity_decode( wp_strip_all_tags( wc_price( $cart['total'], array( 'currency' => $cart['currency'] ) ) ), ENT_QUOTES, 'UTF-8' ) : '';
				break;
			case 'cart.link':
				$link = $cart ? Fltd_Carts::restore_url( $cart ) : wc_get_cart_url();
				break;
			case 'coupon.code':
				$plain = (string) ( $ctx['coupon']['code'] ?? '' );
				break;
			case 'coupon.amount':
				if ( empty( $ctx['coupon'] ) ) {
					$plain = '';
				} elseif ( 'percent' === $ctx['coupon']['type'] ) {
					$plain = wc_format_localized_decimal( wc_format_decimal( $ctx['coupon']['amount'], '', true ) ) . '%';
				} else {
					$plain = html_entity_decode( wp_strip_all_tags( wc_price( $ctx['coupon']['amount'] ) ), ENT_QUOTES, 'UTF-8' );
				}
				break;
			case 'coupon.expires':
				$plain = ! empty( $ctx['coupon']['expires'] ) ? date_i18n( wc_date_format(), (int) $ctx['coupon']['expires'] ) : '';
				break;
			case 'product.name':
				$product = ! empty( $ctx['product_id'] ) ? wc_get_product( $ctx['product_id'] ) : null;
				$plain   = $product ? $product->get_name() : '';
				break;
			case 'review.link':
				$targets = self::review_targets( $order, $ctx );
				$link    = $targets ? $targets[0][1] : home_url( '/' );
				break;
			case 'review.links':
				$targets = self::review_targets( $order, $ctx );
				if ( ! $targets ) {
					return '';
				}
				if ( ! $html ) {
					$rows = array();
					foreach ( $targets as $t ) {
						$rows[] = $t[0] . ': ' . esc_url_raw( $t[1] );
					}
					return implode( "\n", $rows );
				}
				$out = '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;margin:8px 0 16px">';
				foreach ( $targets as $t ) {
					$out .= '<tr><td style="padding:10px 0;border-bottom:1px solid #e3e8ec;font-size:16px;color:#1b2a33">' . esc_html( $t[0] ) . '</td><td align="right" style="padding:10px 0;border-bottom:1px solid #e3e8ec;font-size:16px;white-space:nowrap"><a href="' . esc_url( $t[1] ) . '" style="color:#1b2a33;font-weight:700;text-decoration:underline">' . esc_html__( 'Write a review', 'edevrun-customer-lifecycle-automation' ) . '</a></td></tr>';
				}
				return $out . '</table>';
			case 'share.links':
				$share = self::share_urls( $ctx );
				if ( ! $html ) {
					return $share['email'] . "\n" . $share['whatsapp'];
				}
				return '<a href="' . esc_url( $share['email'], array( 'mailto' ) ) . '" style="color:#1b2a33;font-weight:700;text-decoration:underline">' . esc_html__( 'Share by email', 'edevrun-customer-lifecycle-automation' ) . '</a> &nbsp;&middot;&nbsp; <a href="' . esc_url( $share['whatsapp'] ) . '" style="color:#1b2a33;font-weight:700;text-decoration:underline">' . esc_html__( 'Share on WhatsApp', 'edevrun-customer-lifecycle-automation' ) . '</a>';
			case 'shop.name':
				$plain = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
				break;
			case 'shop.url':
				$link = home_url( '/' );
				break;
			case 'unsubscribe.link':
				$link = ! empty( $ctx['email'] ) ? Fltd_Contacts::unsubscribe_url( $ctx['email'] ) : home_url( '/' );
				break;
			default:
				return null;
		}
		if ( null !== $link ) {
			return $html ? esc_url( $link ) : esc_url_raw( $link );
		}
		return $html ? esc_html( $plain ) : $plain;
	}

	/**
	 * Products the customer can review: [name, review URL] for each product in the order (or the reviewed product).
	 *
	 * @param WC_Order|null $order Order.
	 * @param array         $ctx   Context.
	 * @return array
	 */
	public static function review_targets( $order, $ctx ) {
		$ids = array();
		if ( $order ) {
			foreach ( $order->get_items() as $item ) {
				if ( is_callable( array( $item, 'get_product_id' ) ) && $item->get_product_id() ) {
					$ids[] = (int) $item->get_product_id();
				}
			}
		} elseif ( ! empty( $ctx['product_id'] ) ) {
			$ids[] = (int) $ctx['product_id'];
		}
		$out = array();
		foreach ( array_slice( array_unique( $ids ), 0, 10 ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product && $product->get_reviews_allowed() && 'publish' === $product->get_status() ) {
				$out[] = array( $product->get_name(), get_permalink( $id ) . '#reviews' );
			}
		}
		return $out;
	}

	/**
	 * Share links for a "refer a friend" email: a mailto and a WhatsApp link with the shop address and the shared code.
	 *
	 * @param array $ctx Context.
	 * @return array{email:string, whatsapp:string}
	 */
	public static function share_urls( $ctx ) {
		$shop = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$url  = home_url( '/' );
		if ( ! empty( $ctx['coupon']['code'] ) ) {
			/* translators: 1: shop name, 2: coupon code, 3: discount, 4: shop address */
			$text = sprintf( __( 'I like shopping at %1$s. Use my code %2$s for %3$s off your first order: %4$s', 'edevrun-customer-lifecycle-automation' ), $shop, $ctx['coupon']['code'], (string) self::tag_value( 'coupon.amount', $ctx, false ), $url );
		} else {
			/* translators: 1: shop name, 2: shop address */
			$text = sprintf( __( 'I like shopping at %1$s: %2$s', 'edevrun-customer-lifecycle-automation' ), $shop, $url );
		}
		return array(
			/* translators: %s: shop name */
			'email'    => 'mailto:?subject=' . rawurlencode( sprintf( __( 'A shop you might like: %s', 'edevrun-customer-lifecycle-automation' ), $shop ) ) . '&body=' . rawurlencode( $text ),
			'whatsapp' => 'https://wa.me/?text=' . rawurlencode( $text ),
		);
	}

	/**
	 * First name from order, account or empty.
	 *
	 * @param array         $ctx   Context.
	 * @param WC_Order|null $order Order.
	 * @return string
	 */
	private static function first_name( $ctx, $order ) {
		if ( $order && $order->get_billing_first_name() ) {
			return $order->get_billing_first_name();
		}
		if ( ! empty( $ctx['user_id'] ) ) {
			$user = get_userdata( $ctx['user_id'] );
			if ( $user && $user->first_name ) {
				return $user->first_name;
			}
		}
		if ( ! empty( $ctx['first_name'] ) ) {
			return (string) $ctx['first_name'];
		}
		return __( 'there', 'edevrun-customer-lifecycle-automation' );
	}

	/**
	 * Items table (HTML, every value escaped).
	 *
	 * @param array $lines [name, qty, price html].
	 * @return string
	 */
	private static function items_table( $lines ) {
		$out = '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;margin:8px 0 16px">';
		foreach ( $lines as $l ) {
			$out .= '<tr><td style="padding:10px 0;border-bottom:1px solid #e3e8ec;font-size:16px;color:#1b2a33">' . esc_html( $l[0] ) . ' <span style="color:#5b6b75">&times; ' . esc_html( (string) $l[1] ) . '</span></td>'
				. '<td align="right" style="padding:10px 0;border-bottom:1px solid #e3e8ec;font-size:16px;color:#1b2a33;white-space:nowrap">' . wp_kses_post( $l[2] ) . '</td></tr>';
		}
		return $out . '</table>';
	}

	/**
	 * Items as text.
	 *
	 * @param array $lines Lines.
	 * @return string
	 */
	private static function items_text( $lines ) {
		$out = array();
		foreach ( $lines as $l ) {
			$out[] = $l[0] . ' x ' . $l[1];
		}
		return implode( ', ', $out );
	}

	/**
	 * Renders the full HTML email.
	 *
	 * @param array $action    Email action.
	 * @param array $ctx       Context.
	 * @param bool  $marketing Add the unsubscribe footer.
	 * @return array{subject:string, html:string}
	 */
	public static function render( $action, $ctx, $marketing ) {
		$subject = wp_strip_all_tags( self::merge( $action['subject'] ?? '', $ctx, false ) );
		$heading = self::merge( esc_html( $action['heading'] ?? '' ), $ctx, true );
		$body    = wpautop( wp_kses_post( self::merge( $action['body'] ?? '', $ctx, true ) ) );
		$button  = self::merge( esc_html( $action['button'] ?? '' ), $ctx, true );
		$link    = (string) ( $action['link'] ?? '' );
		if ( preg_match( '/^\{([a-z_.]+)\}$/', $link, $m ) ) {
			$link = (string) self::tag_value( $m[1], $ctx, false );
		}
		$settings = Fltd_Settings::get();
		$vars     = array(
			'subject'     => $subject,
			'heading'     => $heading,
			'body'        => $body,
			'button'      => $button,
			'link'        => $link,
			'color'       => $settings['brand_color'],
			'shop'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'footer'      => $settings['footer_text'],
			'unsubscribe' => ( $marketing && ! empty( $ctx['email'] ) ) ? Fltd_Contacts::unsubscribe_url( $ctx['email'] ) : '',
			'credit'      => ! empty( $settings['powered_by'] ) ? Fltd_Growth::CREDIT_URL : '',
		);
		ob_start();
		include FLTD_DIR . 'templates/email.php';
		return array(
			'subject' => '' !== $subject ? $subject : $vars['shop'],
			'html'    => (string) ob_get_clean(),
		);
	}

	/**
	 * Sends a rendered email through the WooCommerce mailer.
	 *
	 * @param string $to        Recipient.
	 * @param array  $action    Email action.
	 * @param array  $ctx       Context.
	 * @param bool   $marketing Marketing message.
	 * @return bool
	 */
	public static function send( $to, $action, $ctx, $marketing ) {
		$mail    = self::render( $action, $ctx, $marketing );
		$headers = "Content-Type: text/html\r\n";
		if ( $marketing && ! empty( $ctx['email'] ) ) {
			$headers .= 'List-Unsubscribe: <' . esc_url_raw( Fltd_Contacts::unsubscribe_url( $ctx['email'] ) ) . ">\r\n";
		}
		return (bool) WC()->mailer()->send( $to, $mail['subject'], $mail['html'], $headers );
	}
}
