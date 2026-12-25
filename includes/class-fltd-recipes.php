<?php
/**
 * Ready recipes: workflows a shop owner can switch on with one click (Free).
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Recipe library and the one-click "Turn on" action.
 */
class Fltd_Recipes {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_fltd_recipe', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Step helper.
	 *
	 * @param string $type  Step type.
	 * @param int    $value Wait value.
	 * @param string $unit  minutes|hours|days.
	 * @param array  $more  Step fields.
	 * @return array
	 */
	private static function step( $type, $value, $unit, $more ) {
		return array_merge(
			array(
				'type'  => $type,
				'delay' => array(
					'value' => $value,
					'unit'  => $unit,
				),
			),
			$more
		);
	}

	/**
	 * The recipes.
	 *
	 * @return array key => array{title:string, text:string, config:array}
	 */
	public static function all() {
		return array(
			'review_ask'   => array(
				'title'  => __( 'Ask for a review', 'edevrun-customer-lifecycle-automation' ),
				'text'   => __( 'Seven days after an order is completed, email the customer a link to review each product they bought.', 'edevrun-customer-lifecycle-automation' ),
				'config' => array(
					'trigger' => array(
						'type' => 'order_status_changed',
						'from' => 'any',
						'to'   => 'completed',
					),
					'actions' => array(
						self::step(
							'email',
							7,
							'days',
							array(
								'subject' => __( 'How is your order, {customer.first_name}?', 'edevrun-customer-lifecycle-automation' ),
								'heading' => __( 'Tell other shoppers what you think', 'edevrun-customer-lifecycle-automation' ),
								'body'    => __( "Hi {customer.first_name},\n\nYour order #{order.number} from {shop.name} arrived a few days ago. A short review helps other shoppers choose, and it helps us get better.\n\n{review.links}", 'edevrun-customer-lifecycle-automation' ),
								'button'  => __( 'Write a review', 'edevrun-customer-lifecycle-automation' ),
								'link'    => '{review.link}',
							)
						),
					),
				),
			),
			'win_back'     => array(
				'title'  => __( 'Win back', 'edevrun-customer-lifecycle-automation' ),
				'text'   => __( 'When a customer has not ordered for 60 days, create a 15% code only they can use and email it. Change the days in the workflow.', 'edevrun-customer-lifecycle-automation' ),
				'config' => array(
					'trigger' => array(
						'type' => 'customer_inactive',
						'days' => 60,
					),
					'actions' => array(
						self::step(
							'coupon',
							0,
							'hours',
							array(
								'discount_type'  => 'percent',
								'amount'         => '15',
								'expiry_days'    => 14,
								'prefix'         => 'MISSYOU',
								'individual_use' => true,
							)
						),
						self::step(
							'email',
							0,
							'hours',
							array(
								'subject' => __( 'We miss you at {shop.name}', 'edevrun-customer-lifecycle-automation' ),
								'heading' => __( 'It has been a while', 'edevrun-customer-lifecycle-automation' ),
								'body'    => __( "Hi {customer.first_name},\n\nHere is {coupon.amount} off your next order with code {coupon.code}. It is yours until {coupon.expires}.", 'edevrun-customer-lifecycle-automation' ),
								'button'  => __( 'Visit the shop', 'edevrun-customer-lifecycle-automation' ),
								'link'    => '{shop.url}',
							)
						),
					),
				),
			),
			'refer_friend' => array(
				'title'  => __( 'Refer a friend', 'edevrun-customer-lifecycle-automation' ),
				'text'   => __( 'A week after a customer\'s first order, send a 10% code they can share with up to 5 friends, with share by email and WhatsApp links.', 'edevrun-customer-lifecycle-automation' ),
				'config' => array(
					'trigger' => array( 'type' => 'first_order' ),
					'actions' => array(
						self::step(
							'coupon',
							7,
							'days',
							array(
								'discount_type'  => 'percent',
								'amount'         => '10',
								'expiry_days'    => 30,
								'prefix'         => 'FRIEND',
								'individual_use' => true,
								'shareable'      => true,
								'uses'           => 5,
							)
						),
						self::step(
							'email',
							0,
							'hours',
							array(
								'subject' => __( 'A gift for your friends from {shop.name}', 'edevrun-customer-lifecycle-automation' ),
								'heading' => __( 'Share {coupon.amount} off with friends', 'edevrun-customer-lifecycle-automation' ),
								'body'    => __( "Hi {customer.first_name},\n\nThank you for your first order. If you know someone who would like {shop.name}, give them code {coupon.code} for {coupon.amount} off. Up to 5 friends can use it, once each, until {coupon.expires}.\n\n{share.links}", 'edevrun-customer-lifecycle-automation' ),
								'button'  => __( 'Visit the shop', 'edevrun-customer-lifecycle-automation' ),
								'link'    => '{shop.url}',
							)
						),
					),
				),
			),
		);
	}

	/**
	 * The workflow made from a recipe, if any.
	 *
	 * @param string $key Recipe key.
	 * @return array|null
	 */
	public static function workflow( $key ) {
		foreach ( Fltd_Workflows::all() as $wf ) {
			if ( isset( $wf['config']['recipe'] ) && $key === $wf['config']['recipe'] ) {
				return $wf;
			}
		}
		return null;
	}

	/**
	 * Turns a recipe on: creates the workflow (switched on) or switches the existing one back on.
	 *
	 * @param string $key Recipe key.
	 * @return int Workflow id (0 for an unknown recipe).
	 */
	public static function turn_on( $key ) {
		$all = self::all();
		if ( ! isset( $all[ $key ] ) ) {
			return 0;
		}
		$wf = self::workflow( $key );
		if ( $wf ) {
			Fltd_Workflows::set_status( (int) $wf['id'], 'active' );
			return (int) $wf['id'];
		}
		$config           = $all[ $key ]['config'];
		$config['recipe'] = $key;
		return Fltd_Workflows::save( 0, $all[ $key ]['title'], 'active', $config );
	}

	/**
	 * Admin-post handler for the "Turn on" button.
	 */
	public static function handle() {
		check_admin_referer( 'fltd_recipe' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's shop manager capability.
			wp_die( esc_html__( 'You do not have permission to manage automations.', 'edevrun-customer-lifecycle-automation' ), '', array( 'response' => 403 ) );
		}
		$key = isset( $_POST['recipe'] ) ? sanitize_key( wp_unslash( $_POST['recipe'] ) ) : '';
		$id  = self::turn_on( $key );
		wp_safe_redirect( Fltd_Admin::url( 'workflows', array( 'fltd_msg' => $id ? 'recipe' : 'norecipe' ) ) );
		exit;
	}

	/**
	 * Recipe cards (Workflows page and the empty overview).
	 */
	public static function render() {
		$triggers = Fltd_Catalog::triggers();
		echo '<section class="fltd-recipes" aria-labelledby="fltd-recipes-h"><div class="fltd-recipes__head"><h2 id="fltd-recipes-h">' . esc_html__( 'Ready recipes', 'edevrun-customer-lifecycle-automation' ) . '</h2><p>' . esc_html__( 'Proven follow-ups that bring customers back. One click turns a recipe on; you can change its wording and timing afterwards.', 'edevrun-customer-lifecycle-automation' ) . '</p></div><div class="fltd-recipes__grid">';
		foreach ( self::all() as $key => $r ) {
			$wf    = self::workflow( $key );
			$on    = $wf && 'active' === $wf['status'];
			$cfg   = Fltd_Workflows::sanitize_config( $r['config'] );
			$steps = count( $cfg['actions'] );
			echo '<article class="fltd-recipe' . ( $on ? ' is-on' : '' ) . '" data-recipe="' . esc_attr( $key ) . '"><h3>' . esc_html( $r['title'] ) . '</h3><p>' . esc_html( $r['text'] ) . '</p><p class="fltd-wf-meta">' . esc_html( $triggers[ $cfg['trigger']['type'] ][0] ?? '' ) . ' · ';
			/* translators: %d: number of steps */
			echo esc_html( sprintf( _n( '%d step', '%d steps', $steps, 'edevrun-customer-lifecycle-automation' ), $steps ) ) . '</p><div class="fltd-recipe__foot">';
			if ( $on ) {
				echo '<span class="fltd-badge fltd-badge--ok">' . esc_html__( 'On', 'edevrun-customer-lifecycle-automation' ) . '</span><a class="fltd-btn fltd-btn--sm" href="' . esc_url( Fltd_Admin::url( 'edit', array( 'id' => $wf['id'] ) ) ) . '">' . esc_html__( 'Edit', 'edevrun-customer-lifecycle-automation' ) . '</a>';
			} else {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'fltd_recipe' );
				echo '<input type="hidden" name="action" value="fltd_recipe"><input type="hidden" name="recipe" value="' . esc_attr( $key ) . '"><button type="submit" class="fltd-btn fltd-btn--primary fltd-btn--sm">' . esc_html__( 'Turn on', 'edevrun-customer-lifecycle-automation' ) . '</button></form>';
				if ( $wf ) {
					echo '<span class="fltd-wf-meta">' . esc_html__( 'Paused', 'edevrun-customer-lifecycle-automation' ) . '</span>';
				}
			}
			echo '</div></article>';
		}
		echo '</div></section>';
	}
}
