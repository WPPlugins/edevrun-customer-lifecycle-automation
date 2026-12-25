<?php
/**
 * Contacts: one row per email with tags, unsubscribe and consent state.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Contacts repository.
 */
final class Fltd_Contacts {

	/**
	 * Gets a contact by email.
	 *
	 * @param string $email Email.
	 * @return array|null
	 */
	public static function get( $email ) {
		$email = self::norm( $email );
		if ( ! $email ) {
			return null;
		}
		return Fltd_Db::row( Fltd_Db::prepare( 'SELECT * FROM %i WHERE email = %s', Fltd_Db::table( 'contacts' ), $email ) );
	}

	/**
	 * Gets a contact by id.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public static function by_id( $id ) {
		return Fltd_Db::row( Fltd_Db::prepare( 'SELECT * FROM %i WHERE id = %d', Fltd_Db::table( 'contacts' ), absint( $id ) ) );
	}

	/**
	 * Gets or creates a contact.
	 *
	 * @param string $email   Email.
	 * @param int    $user_id User id.
	 * @return array|null
	 */
	public static function ensure( $email, $user_id = 0 ) {
		$email = self::norm( $email );
		if ( ! $email ) {
			return null;
		}
		$row = self::get( $email );
		if ( $row ) {
			if ( $user_id && ! (int) $row['user_id'] ) {
				Fltd_Db::update( 'contacts', array( 'user_id' => absint( $user_id ) ), array( 'id' => (int) $row['id'] ) );
				$row['user_id'] = $user_id;
			}
			return $row;
		}
		Fltd_Db::insert(
			'contacts',
			array(
				'email'   => $email,
				'user_id' => absint( $user_id ),
				'tags'    => '',
				'created' => Fltd_Db::now(),
			)
		);
		return self::get( $email );
	}

	/**
	 * Normalizes an email.
	 *
	 * @param mixed $email Email.
	 * @return string Empty when not valid.
	 */
	public static function norm( $email ) {
		$email = strtolower( sanitize_email( (string) $email ) );
		return is_email( $email ) ? $email : '';
	}

	/**
	 * Tags of a contact.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function tags( $email ) {
		$row = self::get( $email );
		if ( ! $row || '' === $row['tags'] ) {
			return array();
		}
		return array_values( array_filter( explode( ',', $row['tags'] ) ) );
	}

	/**
	 * Adds or removes a tag.
	 *
	 * @param string $email Email.
	 * @param string $tag   Tag.
	 * @param bool   $add   Add (true) or remove.
	 * @return bool Changed.
	 */
	public static function set_tag( $email, $tag, $add ) {
		$tag = Fltd_Workflows::clean_tag( $tag );
		$row = self::ensure( $email );
		if ( ! $row || '' === $tag ) {
			return false;
		}
		$tags = self::tags( $email );
		$has  = in_array( $tag, $tags, true );
		if ( $add === $has ) {
			return false;
		}
		$tags = $add ? array_merge( $tags, array( $tag ) ) : array_diff( $tags, array( $tag ) );
		Fltd_Db::update( 'contacts', array( 'tags' => implode( ',', array_unique( $tags ) ) ), array( 'id' => (int) $row['id'] ) );
		return true;
	}

	/**
	 * Is the email unsubscribed from marketing?
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public static function is_unsubscribed( $email ) {
		$row = self::get( $email );
		return $row && ! empty( $row['unsubscribed_at'] );
	}

	/**
	 * Has the contact given checkout consent?
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public static function has_consent( $email ) {
		$row = self::get( $email );
		return $row && ! empty( $row['consent_at'] );
	}

	/**
	 * May this contact get marketing messages?
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public static function can_market( $email ) {
		if ( self::is_unsubscribed( $email ) ) {
			return false;
		}
		if ( Fltd_Settings::value( 'consent_checkbox' ) && ! self::has_consent( $email ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Records checkout consent.
	 *
	 * @param string $email   Email.
	 * @param int    $user_id User id.
	 */
	public static function give_consent( $email, $user_id = 0 ) {
		$row = self::ensure( $email, $user_id );
		if ( $row && empty( $row['consent_at'] ) ) {
			Fltd_Db::update( 'contacts', array( 'consent_at' => Fltd_Db::now() ), array( 'id' => (int) $row['id'] ) );
		}
	}

	/**
	 * Unsubscribes (idempotent: the first date is kept).
	 *
	 * @param int $id Contact id.
	 * @return bool True when the contact exists.
	 */
	public static function unsubscribe( $id ) {
		$row = self::by_id( $id );
		if ( ! $row ) {
			return false;
		}
		if ( empty( $row['unsubscribed_at'] ) ) {
			Fltd_Db::update( 'contacts', array( 'unsubscribed_at' => Fltd_Db::now() ), array( 'id' => (int) $row['id'] ) );
		}
		return true;
	}

	/**
	 * Resubscribes (merchant action).
	 *
	 * @param int $id Contact id.
	 */
	public static function resubscribe( $id ) {
		Fltd_Db::query( Fltd_Db::prepare( 'UPDATE %i SET unsubscribed_at = NULL WHERE id = %d', Fltd_Db::table( 'contacts' ), absint( $id ) ) );
	}

	/**
	 * Signature for an unsubscribe link.
	 *
	 * @param array $row Contact row.
	 * @return string
	 */
	public static function signature( $row ) {
		return hash_hmac( 'sha256', 'unsub|' . (int) $row['id'] . '|' . $row['email'], (string) get_option( 'fltd_secret' ) );
	}

	/**
	 * Signed unsubscribe URL.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function unsubscribe_url( $email ) {
		$row = self::ensure( $email );
		if ( ! $row ) {
			return home_url( '/' );
		}
		return add_query_arg(
			array(
				'fltd_unsub' => (int) $row['id'],
				'fltd_sig'   => self::signature( $row ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Verifies an unsubscribe link.
	 *
	 * @param int    $id  Contact id.
	 * @param string $sig Signature.
	 * @return bool
	 */
	public static function verify( $id, $sig ) {
		$row = self::by_id( $id );
		return $row && is_string( $sig ) && hash_equals( self::signature( $row ), $sig );
	}
}
