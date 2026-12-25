<?php
/**
 * Tables, secrets and the version upgrade routine.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
final class Fltd_Install {

	const DB_OPTION = 'fltd_db_version';

	/**
	 * Runs the installer when the stored schema version is older than the code.
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_OPTION ) !== FLTD_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Creates or updates tables and secrets.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		$w = Fltd_Db::table( 'workflows' );
		$r = Fltd_Db::table( 'runs' );
		$l = Fltd_Db::table( 'logs' );
		$p = Fltd_Db::table( 'contacts' );
		$k = Fltd_Db::table( 'carts' );
		$d = Fltd_Db::table( 'deliveries' );

		$sql = array(
			"CREATE TABLE {$w} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
title varchar(200) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'paused',
trigger_type varchar(40) NOT NULL DEFAULT '',
config longtext NOT NULL,
runs bigint(20) unsigned NOT NULL DEFAULT 0,
last_run datetime NULL DEFAULT NULL,
created datetime NOT NULL,
updated datetime NOT NULL,
PRIMARY KEY  (id),
KEY status (status),
KEY trigger_type (trigger_type)
) {$c};",
			"CREATE TABLE {$r} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
workflow_id bigint(20) unsigned NOT NULL DEFAULT 0,
trigger_type varchar(40) NOT NULL DEFAULT '',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
dedupe varchar(191) NOT NULL DEFAULT '',
email varchar(191) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'running',
pos int(11) NOT NULL DEFAULT 0,
context longtext NOT NULL,
created datetime NOT NULL,
updated datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY dedupe (dedupe),
KEY workflow_id (workflow_id),
KEY status (status)
) {$c};",
			"CREATE TABLE {$l} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
run_id bigint(20) unsigned NOT NULL DEFAULT 0,
workflow_id bigint(20) unsigned NOT NULL DEFAULT 0,
kind varchar(20) NOT NULL DEFAULT '',
outcome varchar(10) NOT NULL DEFAULT 'info',
message text NOT NULL,
created datetime NOT NULL,
PRIMARY KEY  (id),
KEY run_id (run_id),
KEY kind (kind),
KEY created (created)
) {$c};",
			"CREATE TABLE {$p} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
email varchar(191) NOT NULL DEFAULT '',
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
tags text NOT NULL,
unsubscribed_at datetime NULL DEFAULT NULL,
consent_at datetime NULL DEFAULT NULL,
created datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY email (email),
KEY user_id (user_id)
) {$c};",
			"CREATE TABLE {$k} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
email varchar(191) NOT NULL DEFAULT '',
session_key varchar(64) NOT NULL DEFAULT '',
cart_hash varchar(64) NOT NULL DEFAULT '',
contents longtext NOT NULL,
total decimal(19,4) NOT NULL DEFAULT 0,
currency varchar(10) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'active',
token varchar(64) NOT NULL DEFAULT '',
order_id bigint(20) unsigned NOT NULL DEFAULT 0,
created datetime NOT NULL,
updated datetime NOT NULL,
abandoned_at datetime NULL DEFAULT NULL,
PRIMARY KEY  (id),
KEY session_key (session_key),
KEY status (status),
KEY token (token),
KEY email (email)
) {$c};",
			"CREATE TABLE {$d} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
run_id bigint(20) unsigned NOT NULL DEFAULT 0,
workflow_id bigint(20) unsigned NOT NULL DEFAULT 0,
url text NOT NULL,
payload longtext NOT NULL,
attempts int(11) NOT NULL DEFAULT 0,
code int(11) NOT NULL DEFAULT 0,
outcome varchar(12) NOT NULL DEFAULT 'pending',
response text NOT NULL,
created datetime NOT NULL,
updated datetime NOT NULL,
PRIMARY KEY  (id),
KEY run_id (run_id),
KEY outcome (outcome)
) {$c};",
		);
		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		if ( ! get_option( 'fltd_secret' ) ) {
			update_option( 'fltd_secret', wp_generate_password( 64, true, true ), false );
		}
		if ( ! get_option( 'fltd_webhook_secret' ) ) {
			update_option( 'fltd_webhook_secret', wp_generate_password( 40, false ), false );
		}
		update_option( self::DB_OPTION, FLTD_DB_VERSION, false );
	}
}
