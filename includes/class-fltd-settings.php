<?php
/**
 * Settings storage and sanitizing.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin settings (one option).
 */
final class Fltd_Settings {

	const OPTION = 'fltd_settings';

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'abandon_minutes'  => 60,
			'cart_days'        => 60,
			'log_days'         => 90,
			'consent_checkbox' => false,
			'consent_label'    => __( 'Email me offers and news. I can unsubscribe at any time.', 'edevrun-customer-lifecycle-automation' ),
			'brand_color'      => '#1f6f78',
			'footer_text'      => '',
			'delete_data'      => false,
			'powered_by'       => false,
			'twilio_sid'       => '',
			'twilio_token'     => '',
			'twilio_from'      => '',
		);
	}

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( array_merge( self::defaults(), is_array( $saved ) ? $saved : array() ) );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function value( $key ) {
		$all = self::get();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Saves settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function save( $input ) {
		$clean = self::sanitize( array_merge( self::get(), is_array( $input ) ? $input : array() ) );
		update_option( self::OPTION, $clean, false );
		return $clean;
	}

	/**
	 * Sanitizes.
	 *
	 * @param array $in Input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$d   = self::defaults();
		$out = array();

		$out['abandon_minutes'] = min( 4320, max( 15, absint( $in['abandon_minutes'] ?? $d['abandon_minutes'] ) ) );
		$out['cart_days']       = min( 730, max( 7, absint( $in['cart_days'] ?? $d['cart_days'] ) ) );
		$out['log_days']        = min( 730, max( 7, absint( $in['log_days'] ?? $d['log_days'] ) ) );

		foreach ( array( 'consent_checkbox', 'delete_data', 'powered_by' ) as $flag ) {
			$v            = $in[ $flag ] ?? false;
			$out[ $flag ] = ( true === $v || '1' === $v || 1 === $v || 'yes' === $v );
		}

		$label                = sanitize_text_field( (string) ( $in['consent_label'] ?? '' ) );
		$out['consent_label'] = '' !== $label ? $label : $d['consent_label'];

		$color              = sanitize_hex_color( (string) ( $in['brand_color'] ?? '' ) );
		$out['brand_color'] = $color ? $color : $d['brand_color'];

		$out['footer_text'] = sanitize_textarea_field( (string) ( $in['footer_text'] ?? '' ) );

		$out['twilio_sid']   = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $in['twilio_sid'] ?? '' ) );
		$out['twilio_token'] = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $in['twilio_token'] ?? '' ) );
		$out['twilio_from']  = preg_replace( '/[^0-9+]/', '', (string) ( $in['twilio_from'] ?? '' ) );

		return $out;
	}
}
