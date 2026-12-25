<?php
/**
 * Outgoing webhooks: URL checks, HMAC signature, retries with backoff, delivery log.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhook sender.
 */
final class Fltd_Webhooks {

	const MAX_ATTEMPTS = 5;

	/**
	 * Wait before attempt 2, 3, 4 and 5 (seconds).
	 *
	 * @return int[]
	 */
	public static function backoff() {
		return array( MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS, 2 * HOUR_IN_SECONDS );
	}

	/**
	 * Local or private addresses allowed (only for testing on a local machine).
	 *
	 * @return bool
	 */
	public static function allow_local() {
		return defined( 'FLTD_ALLOW_LOCAL_WEBHOOKS' ) && FLTD_ALLOW_LOCAL_WEBHOOKS;
	}

	/**
	 * Checks a merchant URL.
	 *
	 * @param string $url URL.
	 * @return true|string True or a message for the merchant.
	 */
	public static function validate_url( $url ) {
		$url    = trim( (string) $url );
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( '' === $url ) {
			return __( 'Add the address that should receive the webhook.', 'edevrun-customer-lifecycle-automation' );
		}
		if ( 'https' !== $scheme && ! ( self::allow_local() && 'http' === $scheme ) ) {
			return __( 'Use an https:// address so the data travels encrypted.', 'edevrun-customer-lifecycle-automation' );
		}
		$allow = function () {
			return true;
		};
		if ( self::allow_local() ) {
			add_filter( 'http_request_host_is_external', $allow );
		}
		$ok = wp_http_validate_url( $url );
		if ( self::allow_local() ) {
			remove_filter( 'http_request_host_is_external', $allow );
		}
		if ( $ok && ! self::allow_local() ) {
			// wp_http_validate_url() lets the site's own host through; a webhook must never call back into the shop.
			$host = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) );
			$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			if ( $host === $home || 'localhost' === $host ) {
				$ok = false;
			} elseif ( filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				$ok = false;
			}
		}
		if ( ! $ok ) {
			return __( 'This address cannot be reached from the shop, or it points to a private network. Use a public https:// address.', 'edevrun-customer-lifecycle-automation' );
		}
		return true;
	}

	/**
	 * Signature header value for a body.
	 *
	 * @param string $body      Raw JSON body.
	 * @param int    $timestamp Unix time sent in X-Edevrun-Timestamp.
	 * @return string
	 */
	public static function sign( $body, $timestamp ) {
		return 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $body, (string) get_option( 'fltd_webhook_secret' ) );
	}

	/**
	 * Creates a delivery and makes the first attempt.
	 *
	 * @param int    $run_id      Run id.
	 * @param int    $workflow_id Workflow id.
	 * @param string $url         URL.
	 * @param array  $payload     Data.
	 * @return array{0:string,1:string} [outcome, message].
	 */
	public static function queue( $run_id, $workflow_id, $url, $payload ) {
		$id = Fltd_Db::insert(
			'deliveries',
			array(
				'run_id'      => absint( $run_id ),
				'workflow_id' => absint( $workflow_id ),
				'url'         => esc_url_raw( $url ),
				'payload'     => wp_json_encode( $payload ),
				'attempts'    => 0,
				'outcome'     => 'pending',
				'response'    => '',
				'created'     => Fltd_Db::now(),
				'updated'     => Fltd_Db::now(),
			)
		);
		return self::attempt( $id );
	}

	/**
	 * One delivery attempt (also the retry hook).
	 *
	 * @param int $delivery_id Delivery id.
	 * @return array{0:string,1:string}
	 */
	public static function attempt( $delivery_id ) {
		$d = Fltd_Db::row( Fltd_Db::prepare( 'SELECT * FROM %i WHERE id = %d', Fltd_Db::table( 'deliveries' ), absint( $delivery_id ) ) );
		if ( ! $d || in_array( $d['outcome'], array( 'ok', 'failed' ), true ) ) {
			return array( 'skip', __( 'Webhook already finished.', 'edevrun-customer-lifecycle-automation' ) );
		}
		$attempt = (int) $d['attempts'] + 1;
		$valid   = self::validate_url( $d['url'] );
		$code    = 0;
		if ( true !== $valid ) {
			$response = $valid;
			$final    = true;
		} else {
			$ts   = time();
			$body = (string) $d['payload'];
			$res  = wp_remote_post(
				$d['url'],
				array(
					'body'               => $body,
					'timeout'            => 10,
					'redirection'        => 0,
					'reject_unsafe_urls' => ! self::allow_local(),
					'user-agent'         => 'eDevRun-Lifecycle-Automation/' . FLTD_VERSION . '; ' . home_url( '/' ),
					'headers'            => array(
						'Content-Type'        => 'application/json; charset=utf-8',
						'X-Edevrun-Event'     => (string) ( json_decode( $body, true )['event'] ?? '' ),
						'X-Edevrun-Delivery'  => (string) $d['id'],
						'X-Edevrun-Timestamp' => (string) $ts,
						'X-Edevrun-Signature' => self::sign( $body, $ts ),
					),
				)
			);
			if ( is_wp_error( $res ) ) {
				$response = $res->get_error_message();
			} else {
				$code     = (int) wp_remote_retrieve_response_code( $res );
				$response = mb_substr( wp_strip_all_tags( (string) wp_remote_retrieve_body( $res ) ), 0, 300 );
			}
			$final = false;
		}
		$ok = $code >= 200 && $code < 300;
		if ( $ok ) {
			$outcome = 'ok';
		} elseif ( $final || $attempt >= self::MAX_ATTEMPTS ) {
			$outcome = 'failed';
		} else {
			$outcome = 'retrying';
			$wait    = self::backoff()[ min( $attempt - 1, 3 ) ];
			as_schedule_single_action( time() + $wait, 'fltd_webhook_retry', array( (int) $d['id'] ), 'edevrun-customer-lifecycle-automation' );
		}
		Fltd_Db::update(
			'deliveries',
			array(
				'attempts' => $attempt,
				'code'     => $code,
				'outcome'  => $outcome,
				'response' => (string) $response,
				'updated'  => Fltd_Db::now(),
			),
			array( 'id' => (int) $d['id'] )
		);
		$host = (string) wp_parse_url( $d['url'], PHP_URL_HOST );
		if ( $ok ) {
			/* translators: 1: host, 2: HTTP status, 3: attempt number */
			$msg = sprintf( __( 'Webhook to %1$s delivered (status %2$d, attempt %3$d).', 'edevrun-customer-lifecycle-automation' ), $host, $code, $attempt );
		} elseif ( 'retrying' === $outcome ) {
			/* translators: 1: host, 2: attempt number, 3: what the receiver said */
			$msg = sprintf( __( 'Webhook to %1$s not accepted on attempt %2$d (%3$s). It will be sent again.', 'edevrun-customer-lifecycle-automation' ), $host, $attempt, $code ? (string) $code : $response );
		} else {
			/* translators: 1: host, 2: attempt number, 3: what the receiver said */
			$msg = sprintf( __( 'Webhook to %1$s gave up after attempt %2$d (%3$s).', 'edevrun-customer-lifecycle-automation' ), $host, $attempt, $code ? (string) $code : $response );
		}
		Fltd_Log::add( (int) $d['run_id'], (int) $d['workflow_id'], 'webhook', $ok ? 'ok' : ( 'retrying' === $outcome ? 'info' : 'fail' ), $msg );
		return array( $ok ? 'ok' : ( 'retrying' === $outcome ? 'info' : 'fail' ), $msg );
	}
}
