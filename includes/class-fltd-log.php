<?php
/**
 * Run log.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes and reads log lines.
 */
final class Fltd_Log {

	/**
	 * Adds a line.
	 *
	 * @param int    $run_id      Run id (0 for system lines).
	 * @param int    $workflow_id Workflow id.
	 * @param string $kind        Step kind (trigger, condition, email, coupon, webhook...).
	 * @param string $outcome     ok, fail, skip or info.
	 * @param string $message     Plain text for the merchant.
	 * @return int
	 */
	public static function add( $run_id, $workflow_id, $kind, $outcome, $message ) {
		return Fltd_Db::insert(
			'logs',
			array(
				'run_id'      => absint( $run_id ),
				'workflow_id' => absint( $workflow_id ),
				'kind'        => sanitize_key( $kind ),
				'outcome'     => in_array( $outcome, array( 'ok', 'fail', 'skip', 'info' ), true ) ? $outcome : 'info',
				'message'     => wp_strip_all_tags( (string) $message ),
				'created'     => Fltd_Db::now(),
			)
		);
	}

	/**
	 * Searches the log.
	 *
	 * @param array $args search, outcome, workflow_id, run_id, page, per_page.
	 * @return array{rows: array, total: int}
	 */
	public static function search( $args ) {
		$args  = wp_parse_args(
			$args,
			array(
				'search'      => '',
				'outcome'     => '',
				'workflow_id' => 0,
				'run_id'      => 0,
				'page'        => 1,
				'per_page'    => 50,
			)
		);
		$where = array( '1=1' );
		$vals  = array( Fltd_Db::table( 'logs' ) );
		if ( '' !== $args['search'] ) {
			$where[] = 'message LIKE %s';
			$vals[]  = '%' . $GLOBALS['wpdb']->esc_like( $args['search'] ) . '%';
		}
		if ( in_array( $args['outcome'], array( 'ok', 'fail', 'skip', 'info' ), true ) ) {
			$where[] = 'outcome = %s';
			$vals[]  = $args['outcome'];
		}
		if ( $args['workflow_id'] ) {
			$where[] = 'workflow_id = %d';
			$vals[]  = absint( $args['workflow_id'] );
		}
		if ( $args['run_id'] ) {
			$where[] = 'run_id = %d';
			$vals[]  = absint( $args['run_id'] );
		}
		$w     = implode( ' AND ', $where );
		$total = (int) Fltd_Db::value( Fltd_Db::prepare( "SELECT COUNT(*) FROM %i WHERE {$w}", ...$vals ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $w holds only fixed fragments with placeholders.
		$per   = max( 1, min( 200, absint( $args['per_page'] ) ) );
		$off   = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per;
		$rows  = Fltd_Db::rows( Fltd_Db::prepare( "SELECT * FROM %i WHERE {$w} ORDER BY id DESC LIMIT %d OFFSET %d", ...array_merge( $vals, array( $per, $off ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $w holds only fixed fragments with placeholders.
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Deletes old lines.
	 *
	 * @param int $days Keep this many days.
	 */
	public static function prune( $days ) {
		Fltd_Db::query( Fltd_Db::prepare( 'DELETE FROM %i WHERE created < %s', Fltd_Db::table( 'logs' ), Fltd_Db::now( - DAY_IN_SECONDS * absint( $days ) ) ) );
	}
}
