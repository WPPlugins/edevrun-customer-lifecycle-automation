<?php
/**
 * Main plugin class.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Boots the plugin.
 */
final class Fltd_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Fltd_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the instance.
	 *
	 * @return Fltd_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
	}

	/**
	 * Starts once WooCommerce is loaded.
	 */
	public function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		Fltd_Install::maybe_upgrade();
		Fltd_Engine::init();
		Fltd_Triggers::init();
		Fltd_Carts::init();
		Fltd_Frontend::init();
		Fltd_Abilities::init();
		Fltd_Growth::init();
		if ( is_admin() ) {
			Fltd_Admin::init();
			Fltd_Recipes::init();
		}
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'fltd_daily', array( __CLASS__, 'housekeeping' ) );
		/**
		 * Fires after Lifecycle Automation has loaded (Pro hooks in here).
		 */
		do_action( 'fltd_loaded' );
	}

	/**
	 * Is the Pro part active? Pro code ships only in the Pro build and is switched on by this filter.
	 *
	 * @return bool
	 */
	public static function pro_active() {
		/**
		 * Switches Pro features on.
		 *
		 * @param bool $active Active.
		 */
		return class_exists( 'Fltd_Pro' ) && (bool) apply_filters( 'fltd_pro_active', false );
	}

	/**
	 * Makes sure the recurring jobs exist.
	 */
	public static function schedule() {
		if ( ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( 'fltd_scan_carts', array(), 'edevrun-customer-lifecycle-automation' ) ) {
			as_schedule_recurring_action( time() + 5 * MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS, 'fltd_scan_carts', array(), 'edevrun-customer-lifecycle-automation' );
		}
		if ( ! as_has_scheduled_action( 'fltd_daily', array(), 'edevrun-customer-lifecycle-automation' ) ) {
			as_schedule_recurring_action( strtotime( 'tomorrow 03:00' ), DAY_IN_SECONDS, 'fltd_daily', array(), 'edevrun-customer-lifecycle-automation' );
		}
	}

	/**
	 * Daily cleanup of old log lines and finished deliveries.
	 */
	public static function housekeeping() {
		$days = (int) Fltd_Settings::value( 'log_days' );
		Fltd_Log::prune( $days );
		Fltd_Db::query( Fltd_Db::prepare( 'DELETE FROM %i WHERE outcome IN (%s, %s) AND updated < %s', Fltd_Db::table( 'deliveries' ), 'ok', 'failed', Fltd_Db::now( - DAY_IN_SECONDS * $days ) ) );
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		Fltd_Install::install();
	}

	/**
	 * Deactivation: stops every scheduled Lifecycle Automation job.
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'edevrun-customer-lifecycle-automation' );
		}
		// Waiting follow-ups cannot resume after their jobs are gone; mark them so the log tells the truth.
		Fltd_Db::query( Fltd_Db::prepare( 'UPDATE %i SET status = %s WHERE status = %s', Fltd_Db::table( 'runs' ), 'cancelled', 'waiting' ) );
	}
}
