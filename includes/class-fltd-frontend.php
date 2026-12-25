<?php
/**
 * Shopper-facing parts: checkout consent checkbox (block + classic), email capture script, unsubscribe page.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front end.
 */
final class Fltd_Frontend {

	const FIELD = 'edevrun-customer-lifecycle-automation/marketing-consent';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_init', array( __CLASS__, 'register_block_field' ) );
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'classic_checkbox' ) );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'classic_save' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'block_save' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'scripts' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_unsubscribe' ), 1 );
	}

	/**
	 * Block checkout consent field (Additional Checkout Fields API).
	 */
	public static function register_block_field() {
		if ( ! Fltd_Settings::value( 'consent_checkbox' ) || ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'                         => self::FIELD,
				'label'                      => Fltd_Settings::value( 'consent_label' ),
				'optionalLabel'              => Fltd_Settings::value( 'consent_label' ),
				'location'                   => 'order',
				'type'                       => 'checkbox',
				'required'                   => false,
				'show_in_order_confirmation' => false,
			)
		);
	}

	/**
	 * Classic checkout consent checkbox.
	 */
	public static function classic_checkbox() {
		if ( ! Fltd_Settings::value( 'consent_checkbox' ) ) {
			return;
		}
		echo '<p class="form-row fltd-consent"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">'
			. '<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="fltd_consent" value="1" /> '
			. '<span>' . esc_html( Fltd_Settings::value( 'consent_label' ) ) . '</span></label></p>';
	}

	/**
	 * Saves classic consent.
	 *
	 * @param int      $order_id Order id.
	 * @param array    $posted   Posted data.
	 * @param WC_Order $order    Order.
	 */
	public static function classic_save( $order_id, $posted, $order ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce before this hook.
		if ( Fltd_Settings::value( 'consent_checkbox' ) && ! empty( $_POST['fltd_consent'] ) && $order instanceof WC_Order ) {
			self::record( $order );
		}
	}

	/**
	 * Saves block consent.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function block_save( $order ) {
		if ( Fltd_Settings::value( 'consent_checkbox' ) && $order instanceof WC_Order && wc_string_to_bool( (string) $order->get_meta( '_wc_other/' . self::FIELD ) ) ) {
			self::record( $order );
		}
	}

	/**
	 * Records consent on the order and the contact.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function record( $order ) {
		$order->update_meta_data( '_fltd_consent', gmdate( 'c' ) );
		$order->save();
		Fltd_Contacts::give_consent( $order->get_billing_email(), $order->get_customer_id() );
	}

	/**
	 * Email capture script on the checkout for guests.
	 */
	public static function scripts() {
		if ( is_user_logged_in() || ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		wp_enqueue_script( 'fltd-capture', FLTD_URL . 'assets/js/capture.js', array(), FLTD_VERSION, true );
		wp_localize_script(
			'fltd-capture',
			'fltdCapture',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( Fltd_Carts::nonce_action( 'fltd_capture' ) ),
			)
		);
	}

	/**
	 * Signed unsubscribe link handler. Idempotent: a second click shows the same page.
	 */
	public static function maybe_unsubscribe() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the HMAC signature in the link is the credential.
		if ( ! isset( $_GET['fltd_unsub'], $_GET['fltd_sig'] ) ) {
			return;
		}
		$id  = absint( wp_unslash( $_GET['fltd_unsub'] ) );
		$sig = sanitize_text_field( wp_unslash( $_GET['fltd_sig'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$ok = self::process_unsubscribe( $id, $sig );
		nocache_headers();
		status_header( $ok ? 200 : 400 );
		self::page( $ok );
		exit;
	}

	/**
	 * Checks the signature and unsubscribes.
	 *
	 * @param int    $id  Contact id.
	 * @param string $sig Signature from the link.
	 * @return bool
	 */
	public static function process_unsubscribe( $id, $sig ) {
		return Fltd_Contacts::verify( $id, $sig ) && Fltd_Contacts::unsubscribe( $id );
	}

	/**
	 * Small standalone confirmation page.
	 *
	 * @param bool $ok Unsubscribed.
	 */
	public static function page( $ok ) {
		$shop  = get_bloginfo( 'name' );
		$color = Fltd_Settings::value( 'brand_color' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( $ok ? __( 'You are unsubscribed', 'edevrun-customer-lifecycle-automation' ) : __( 'This link did not work', 'edevrun-customer-lifecycle-automation' ) ); ?></title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#eef3f4;font-family:"Atkinson Hyperlegible Next",Inter,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;font-size:17px;line-height:1.6;color:#1b2a33;padding:20px;box-sizing:border-box}
.fltd-u{max-width:480px;width:100%;background:#fff;border:1px solid #dbe4e7;border-radius:16px;overflow:hidden}
.fltd-u__bar{height:6px;background:<?php echo esc_attr( $color ); ?>}
.fltd-u__in{padding:32px}
.fltd-u__shop{font-size:15px;font-weight:700;color:<?php echo esc_attr( $color ); ?>;margin:0 0 8px}
h1{font-size:26px;line-height:1.25;margin:0 0 12px;color:#10222b}
p{margin:0 0 16px;color:#2b3d47}
a{display:inline-block;padding:12px 22px;border-radius:10px;background:<?php echo esc_attr( $color ); ?>;color:#fff;font-weight:700;text-decoration:none}
@media (prefers-color-scheme: dark){body{background:#0f1a1f;color:#e6eef0}.fltd-u{background:#16242a;border-color:#2a3a41}h1{color:#f2f7f8}p{color:#c7d4d8}.fltd-u__shop{color:#9ee6dc}}
</style>
</head>
<body>
<main class="fltd-u">
	<div class="fltd-u__bar"></div>
	<div class="fltd-u__in">
		<p class="fltd-u__shop"><?php echo esc_html( $shop ); ?></p>
		<?php if ( $ok ) : ?>
			<h1><?php esc_html_e( 'You are unsubscribed', 'edevrun-customer-lifecycle-automation' ); ?></h1>
			<p><?php esc_html_e( 'We will not send you offers or reminders any more. You will still get messages about orders you place, like receipts and shipping updates.', 'edevrun-customer-lifecycle-automation' ); ?></p>
		<?php else : ?>
			<h1><?php esc_html_e( 'This link did not work', 'edevrun-customer-lifecycle-automation' ); ?></h1>
			<p><?php esc_html_e( 'The link may be incomplete. Open it again from the email, or reply to the email and we will take you off the list.', 'edevrun-customer-lifecycle-automation' ); ?></p>
		<?php endif; ?>
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to the shop', 'edevrun-customer-lifecycle-automation' ); ?></a>
	</div>
</main>
</body>
</html>
		<?php
	}
}
