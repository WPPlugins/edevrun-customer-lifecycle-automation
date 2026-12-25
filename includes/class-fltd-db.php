<?php
/**
 * Thin access layer for the plugin's own tables.
 *
 * Every query that reaches this class was built with $wpdb->prepare() by the caller (table names through %i),
 * so the direct-query sniffs are silenced here once, with the reason, instead of at every call site.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Database helper.
 */
final class Fltd_Db {

	/**
	 * Full table name for a short name.
	 *
	 * @param string $name Short name: workflows, runs, logs, contacts, carts, deliveries.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'fltd_' . $name;
	}

	/**
	 * Prepares SQL.
	 *
	 * @param string $sql  SQL with placeholders.
	 * @param mixed  ...$args Values.
	 * @return string
	 */
	public static function prepare( $sql, ...$args ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- this is the prepare wrapper itself.
		return $wpdb->prepare( $sql, ...$args );
	}

	/**
	 * Rows as arrays.
	 *
	 * @param string $prepared Prepared SQL.
	 * @return array
	 */
	public static function rows( $prepared ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, SQL prepared by the caller, live data must not be cached.
		$out = $wpdb->get_results( $prepared, ARRAY_A );
		return is_array( $out ) ? $out : array();
	}

	/**
	 * One row as array.
	 *
	 * @param string $prepared Prepared SQL.
	 * @return array|null
	 */
	public static function row( $prepared ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, SQL prepared by the caller, live data must not be cached.
		$out = $wpdb->get_row( $prepared, ARRAY_A );
		return is_array( $out ) ? $out : null;
	}

	/**
	 * One value.
	 *
	 * @param string $prepared Prepared SQL.
	 * @return string|null
	 */
	public static function value( $prepared ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, SQL prepared by the caller, live data must not be cached.
		return $wpdb->get_var( $prepared );
	}

	/**
	 * One column.
	 *
	 * @param string $prepared Prepared SQL.
	 * @return array
	 */
	public static function col( $prepared ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, SQL prepared by the caller, live data must not be cached.
		$out = $wpdb->get_col( $prepared );
		return is_array( $out ) ? $out : array();
	}

	/**
	 * Inserts a row.
	 *
	 * @param string $name Short table name.
	 * @param array  $data Column => value.
	 * @return int Insert id, 0 on failure.
	 */
	public static function insert( $name, $data ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
		$ok = $wpdb->insert( self::table( $name ), $data );
		$wpdb->suppress_errors( $suppress );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Updates rows.
	 *
	 * @param string $name  Short table name.
	 * @param array  $data  Column => value.
	 * @param array  $where Column => value.
	 * @return int|false
	 */
	public static function update( $name, $data, $where ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->update( self::table( $name ), $data, $where );
	}

	/**
	 * Deletes rows.
	 *
	 * @param string $name  Short table name.
	 * @param array  $where Column => value.
	 * @return int|false
	 */
	public static function delete( $name, $where ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->delete( self::table( $name ), $where );
	}

	/**
	 * Runs a prepared statement.
	 *
	 * @param string $prepared Prepared SQL.
	 * @return int|bool
	 */
	public static function query( $prepared ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, SQL prepared by the caller.
		return $wpdb->query( $prepared );
	}

	/**
	 * Current UTC time in MySQL format.
	 *
	 * @param int $offset Seconds to add.
	 * @return string
	 */
	public static function now( $offset = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() + (int) $offset );
	}
}
