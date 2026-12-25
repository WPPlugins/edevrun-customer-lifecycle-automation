<?php
/**
 * Admin screens: dashboard, workflows, editor, queue, logs, carts, settings.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
final class Fltd_Admin {

	const CAP  = 'manage_woocommerce';
	const PAGE = 'fltd';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_fltd_save_workflow', array( __CLASS__, 'save_workflow' ) );
		add_action( 'admin_post_fltd_workflow_action', array( __CLASS__, 'workflow_action' ) );
		add_action( 'admin_post_fltd_cancel_run', array( __CLASS__, 'cancel_run' ) );
		add_action( 'admin_post_fltd_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_fltd_contact', array( __CLASS__, 'contact_action' ) );
		add_action( 'admin_post_fltd_dismiss_more', array( __CLASS__, 'dismiss_more' ) );
		add_action( 'wp_ajax_fltd_preview', array( __CLASS__, 'ajax_preview' ) );
		add_action( 'wp_ajax_fltd_send_test', array( __CLASS__, 'ajax_send_test' ) );
		add_action( 'wp_ajax_fltd_dry_run', array( __CLASS__, 'ajax_dry_run' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FLTD_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Plugins screen link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Workflows', 'edevrun-customer-lifecycle-automation' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin URL of a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args More args.
	 * @return string
	 */
	public static function url( $tab = 'dashboard', $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Menu under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'eDevRun Customer Lifecycle Automation', 'edevrun-customer-lifecycle-automation' ), __( 'Lifecycle Automation', 'edevrun-customer-lifecycle-automation' ), self::CAP, self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	public static function tabs() {
		$tabs = array(
			'dashboard' => __( 'Overview', 'edevrun-customer-lifecycle-automation' ),
			'workflows' => __( 'Workflows', 'edevrun-customer-lifecycle-automation' ),
			'queue'     => __( 'Queue', 'edevrun-customer-lifecycle-automation' ),
			'logs'      => __( 'Logs', 'edevrun-customer-lifecycle-automation' ),
			'carts'     => __( 'Carts', 'edevrun-customer-lifecycle-automation' ),
			'settings'  => __( 'Settings', 'edevrun-customer-lifecycle-automation' ),
		);
		/**
		 * Filters admin tabs (Pro adds Templates).
		 *
		 * @param array $tabs Tabs.
		 */
		return apply_filters( 'fltd_admin_tabs', $tabs );
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private static function tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		return ( 'edit' === $tab || isset( self::tabs()[ $tab ] ) ) ? $tab : 'dashboard';
	}

	/**
	 * Styles and scripts.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( 'woocommerce_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'fltd-ui', FLTD_URL . 'assets/ui/admin-ui.css', array(), FLTD_VERSION );
		wp_enqueue_style( 'fltd-admin', FLTD_URL . 'assets/css/admin.css', array( 'fltd-ui' ), FLTD_VERSION );
		wp_enqueue_script( 'fltd-ui', FLTD_URL . 'assets/ui/admin-ui.js', array(), FLTD_VERSION, true );
		if ( 'edit' === self::tab() ) {
			wp_enqueue_script( 'fltd-editor', FLTD_URL . 'assets/js/editor.js', array( 'fltd-ui' ), FLTD_VERSION, true );
			wp_localize_script( 'fltd-editor', 'fltdEditor', self::editor_data() );
		}
	}

	/**
	 * Data for the workflow editor.
	 *
	 * @return array
	 */
	private static function editor_data() {
		$opt      = function ( $map, $idx = null ) {
			$out = array();
			foreach ( $map as $value => $label ) {
				$out[] = array(
					'value' => (string) $value,
					'label' => html_entity_decode( wp_strip_all_tags( null === $idx ? (string) $label : (string) $label[ $idx ] ), ENT_QUOTES, 'UTF-8' ),
				);
			}
			return $out;
		};
		$products = array();
		foreach ( wc_get_products(
			array(
				'limit'   => 300,
				'status'  => 'publish',
				'orderby' => 'title',
				'order'   => 'ASC',
			)
		) as $p ) {
			$products[ $p->get_id() ] = $p->get_name();
		}
		$cats      = array();
		$cat_terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 300,
			)
		);
		if ( is_array( $cat_terms ) ) {
			foreach ( $cat_terms as $t ) {
				$cats[ $t->term_id ] = $t->name;
			}
		}
		$gateways = array();
		foreach ( WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array() as $id => $g ) {
			$gateways[ $id ] = $g->get_title() ? $g->get_title() : $id;
		}
		$orders = array();
		foreach ( wc_get_orders(
			array(
				'limit'   => 40,
				'orderby' => 'date',
				'order'   => 'DESC',
				'type'    => 'shop_order',
			)
		) as $o ) {
			/* translators: 1: order number, 2: customer name, 3: total */
			$orders[ $o->get_id() ] = sprintf( __( '#%1$s, %2$s, %3$s', 'edevrun-customer-lifecycle-automation' ), $o->get_order_number(), $o->get_formatted_billing_full_name() ? $o->get_formatted_billing_full_name() : $o->get_billing_email(), html_entity_decode( wp_strip_all_tags( wc_price( $o->get_total(), array( 'currency' => $o->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ) );
		}
		$triggers = array();
		foreach ( Fltd_Catalog::triggers() as $k => $t ) {
			$triggers[] = array(
				'value'   => $k,
				'label'   => $t[0],
				'help'    => $t[1],
				'subject' => $t[2],
			);
		}
		$conditions = array();
		foreach ( Fltd_Catalog::conditions() as $k => $c ) {
			$conditions[] = array(
				'value'    => $k,
				'label'    => $c[0],
				'kind'     => $c[1],
				'subjects' => $c[2],
			);
		}
		$actions = array();
		foreach ( Fltd_Catalog::actions() as $k => $a ) {
			$actions[] = array(
				'value'    => $k,
				'label'    => $a[0],
				'subjects' => $a[1],
			);
		}
		return array(
			'ajax'       => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'fltd_editor' ),
			'pro'        => Fltd_Plugin::pro_active(),
			'currency'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'triggers'   => $triggers,
			'conditions' => $conditions,
			'actions'    => $actions,
			'statuses'   => $opt( Fltd_Catalog::order_statuses() ),
			'products'   => $opt( $products ),
			'categories' => $opt( $cats ),
			'countries'  => $opt( WC()->countries ? WC()->countries->get_countries() : array() ),
			'gateways'   => $opt( $gateways ),
			'orders'     => $opt( $orders ),
			'mergeTags'  => Fltd_Catalog::merge_tags(),
			'adminEmail' => wp_get_current_user()->user_email,
			'i18n'       => self::editor_strings(),
		);
	}

	/**
	 * Editor strings.
	 *
	 * @return array
	 */
	private static function editor_strings() {
		return array(
			'when'          => __( 'When this happens', 'edevrun-customer-lifecycle-automation' ),
			'event'         => __( 'Event', 'edevrun-customer-lifecycle-automation' ),
			'only'          => __( 'Only if', 'edevrun-customer-lifecycle-automation' ),
			'then'          => __( 'Then do this', 'edevrun-customer-lifecycle-automation' ),
			'any'           => __( 'Any status', 'edevrun-customer-lifecycle-automation' ),
			'from'          => __( 'From status', 'edevrun-customer-lifecycle-automation' ),
			'to'            => __( 'To status', 'edevrun-customer-lifecycle-automation' ),
			'days'          => __( 'Days without an order', 'edevrun-customer-lifecycle-automation' ),
			'matchAll'      => __( 'All conditions match', 'edevrun-customer-lifecycle-automation' ),
			'matchAny'      => __( 'Any condition matches', 'edevrun-customer-lifecycle-automation' ),
			'noConditions'  => __( 'No conditions: the workflow runs every time the trigger happens.', 'edevrun-customer-lifecycle-automation' ),
			'addCondition'  => __( 'Add condition', 'edevrun-customer-lifecycle-automation' ),
			'addStep'       => __( 'Add step', 'edevrun-customer-lifecycle-automation' ),
			'noSteps'       => __( 'Add a first step, for example "Send email".', 'edevrun-customer-lifecycle-automation' ),
			'remove'        => __( 'Remove', 'edevrun-customer-lifecycle-automation' ),
			'moveUp'        => __( 'Move up', 'edevrun-customer-lifecycle-automation' ),
			'moveDown'      => __( 'Move down', 'edevrun-customer-lifecycle-automation' ),
			'choose'        => __( 'Choose…', 'edevrun-customer-lifecycle-automation' ),
			'search'        => __( 'Search…', 'edevrun-customer-lifecycle-automation' ),
			'noMatch'       => __( 'Nothing matches that search.', 'edevrun-customer-lifecycle-automation' ),
			'gt'            => __( 'more than', 'edevrun-customer-lifecycle-automation' ),
			'lt'            => __( 'less than', 'edevrun-customer-lifecycle-automation' ),
			'between'       => __( 'between', 'edevrun-customer-lifecycle-automation' ),
			'and'           => __( 'and', 'edevrun-customer-lifecycle-automation' ),
			'addItem'       => __( 'Add…', 'edevrun-customer-lifecycle-automation' ),
			'anyCoupon'     => __( 'Leave empty to match any coupon.', 'edevrun-customer-lifecycle-automation' ),
			'tag'           => __( 'Tag', 'edevrun-customer-lifecycle-automation' ),
			'wait'          => __( 'Wait before this step', 'edevrun-customer-lifecycle-automation' ),
			'noWait'        => __( 'Runs right away', 'edevrun-customer-lifecycle-automation' ),
			'minutes'       => __( 'minutes', 'edevrun-customer-lifecycle-automation' ),
			'hours'         => __( 'hours', 'edevrun-customer-lifecycle-automation' ),
			'daysUnit'      => __( 'days', 'edevrun-customer-lifecycle-automation' ),
			'subject'       => __( 'Subject', 'edevrun-customer-lifecycle-automation' ),
			'heading'       => __( 'Heading', 'edevrun-customer-lifecycle-automation' ),
			'body'          => __( 'Message', 'edevrun-customer-lifecycle-automation' ),
			'button'        => __( 'Button text (optional)', 'edevrun-customer-lifecycle-automation' ),
			'link'          => __( 'Button link', 'edevrun-customer-lifecycle-automation' ),
			'insertTag'     => __( 'Insert a merge tag', 'edevrun-customer-lifecycle-automation' ),
			'preview'       => __( 'Preview', 'edevrun-customer-lifecycle-automation' ),
			'sendTest'      => __( 'Send test to me', 'edevrun-customer-lifecycle-automation' ),
			/* translators: %s: email address */
			'sentTest'      => __( 'Test email sent to %s.', 'edevrun-customer-lifecycle-automation' ),
			'testFailed'    => __( 'The test email could not be sent. Check that your site can send email.', 'edevrun-customer-lifecycle-automation' ),
			'previewWith'   => __( 'Preview with order', 'edevrun-customer-lifecycle-automation' ),
			'sampleData'    => __( 'Sample data', 'edevrun-customer-lifecycle-automation' ),
			'percent'       => __( 'Percent off', 'edevrun-customer-lifecycle-automation' ),
			'fixed'         => __( 'Amount off the cart', 'edevrun-customer-lifecycle-automation' ),
			'amount'        => __( 'Discount', 'edevrun-customer-lifecycle-automation' ),
			'expiry'        => __( 'Expires after (days, 0 = never)', 'edevrun-customer-lifecycle-automation' ),
			'prefix'        => __( 'Code starts with', 'edevrun-customer-lifecycle-automation' ),
			'minSpend'      => __( 'Minimum spend (optional)', 'edevrun-customer-lifecycle-automation' ),
			'individual'    => __( 'Cannot be combined with other coupons', 'edevrun-customer-lifecycle-automation' ),
			'freeShipping'  => __( 'Also gives free shipping', 'edevrun-customer-lifecycle-automation' ),
			'shareable'     => __( 'Share with friends: one code several people can use', 'edevrun-customer-lifecycle-automation' ),
			'uses'          => __( 'How many people can use it', 'edevrun-customer-lifecycle-automation' ),
			'shareHint'     => __( 'One code the customer can pass on. Each person can use it once, up to the number above. Use {coupon.code} and {share.links} in a later email.', 'edevrun-customer-lifecycle-automation' ),
			'couponHint'    => __( 'Each customer gets their own code. It works once, only for their email. Use {coupon.code} in a later email.', 'edevrun-customer-lifecycle-automation' ),
			'note'          => __( 'Note', 'edevrun-customer-lifecycle-automation' ),
			'customerNote'  => __( 'Show the note to the customer', 'edevrun-customer-lifecycle-automation' ),
			'newStatus'     => __( 'New status', 'edevrun-customer-lifecycle-automation' ),
			'webhookUrl'    => __( 'Receiver address (https)', 'edevrun-customer-lifecycle-automation' ),
			'webhookHint'   => __( 'We POST the order, cart or customer as JSON, signed with your webhook secret (Settings). Failed deliveries are sent again up to 4 times.', 'edevrun-customer-lifecycle-automation' ),
			'dryRun'        => __( 'Test against an order', 'edevrun-customer-lifecycle-automation' ),
			'dryRunHint'    => __( 'Checks the conditions with a real order and shows the first email. Nothing is sent or saved.', 'edevrun-customer-lifecycle-automation' ),
			'runTest'       => __( 'Check', 'edevrun-customer-lifecycle-automation' ),
			'pass'          => __( 'This order would start the workflow.', 'edevrun-customer-lifecycle-automation' ),
			'fail'          => __( 'This order would not start the workflow.', 'edevrun-customer-lifecycle-automation' ),
			'optedOut'      => __( 'This customer opted out of marketing, so emails would be skipped.', 'edevrun-customer-lifecycle-automation' ),
			'met'           => __( 'met', 'edevrun-customer-lifecycle-automation' ),
			'notMet'        => __( 'not met', 'edevrun-customer-lifecycle-automation' ),
			'pickOrder'     => __( 'Pick an order first.', 'edevrun-customer-lifecycle-automation' ),
			'noOrders'      => __( 'No orders yet. Place a test order to try this.', 'edevrun-customer-lifecycle-automation' ),
			'closePreview'  => __( 'Close preview', 'edevrun-customer-lifecycle-automation' ),
			/* translators: %d: step number */
			'step'          => __( 'Step %d', 'edevrun-customer-lifecycle-automation' ),
			'notForTrigger' => __( 'This does not apply to the chosen trigger and will be skipped.', 'edevrun-customer-lifecycle-automation' ),
			'unsaved'       => __( 'You have unsaved changes.', 'edevrun-customer-lifecycle-automation' ),
			'smsBody'       => __( 'Text message', 'edevrun-customer-lifecycle-automation' ),
			'smsHint'       => __( 'Sent to the billing phone with your Twilio account (Settings).', 'edevrun-customer-lifecycle-automation' ),
			'ifThis'        => __( 'If', 'edevrun-customer-lifecycle-automation' ),
			'thenSteps'     => __( 'Then', 'edevrun-customer-lifecycle-automation' ),
			'elseSteps'     => __( 'Otherwise', 'edevrun-customer-lifecycle-automation' ),
			'working'       => __( 'Working…', 'edevrun-customer-lifecycle-automation' ),
			'netError'      => __( 'The request did not reach your site. Check your connection and try again.', 'edevrun-customer-lifecycle-automation' ),
		);
	}

	/**
	 * Page router.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to manage automations.', 'edevrun-customer-lifecycle-automation' ) );
		}
		$tab = self::tab();
		echo '<div class="wrap fltd-wrap"><div class="fltd-app">';
		self::header( $tab );
		self::notice();
		Fltd_Growth::review_notice();
		switch ( $tab ) {
			case 'edit':
				self::page_edit();
				break;
			case 'workflows':
				self::page_workflows();
				break;
			case 'queue':
				self::page_queue();
				break;
			case 'logs':
				self::page_logs();
				break;
			case 'carts':
				self::page_carts();
				break;
			case 'settings':
				self::page_settings();
				break;
			case 'dashboard':
				self::page_dashboard();
				break;
			default:
				/**
				 * Renders an extra tab (Pro).
				 *
				 * @param string $tab Tab.
				 */
				do_action( 'fltd_admin_page_' . $tab );
		}
		echo '</div></div>';
	}

	/**
	 * Brand mark (authored SVG: three tide lines rising into a forward arrow).
	 *
	 * @return string
	 */
	public static function mark() {
		return '<svg class="fltd-head__mark" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><defs><linearGradient id="fltdMarkBg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#0f4c5c"/><stop offset="1" stop-color="#1f8a8a"/></linearGradient></defs><rect width="48" height="48" rx="14" fill="url(#fltdMarkBg)"/><path d="M9 31c4.5 0 4.5-4 9-4s4.5 4 9 4 4.5-4 9-4" fill="none" stroke="#9ee6dc" stroke-width="3" stroke-linecap="round"/><path d="M9 23c4.5 0 4.5-4 9-4s4.5 4 9 4" fill="none" stroke="#ffffff" stroke-width="3" stroke-linecap="round"/><path d="M30 14l7 5-7 5" fill="none" stroke="#ffd27a" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/><path d="M9 38h30" stroke="#5cc4b8" stroke-width="2" stroke-linecap="round" opacity=".6"/></svg>';
	}

	/**
	 * Header and tabs.
	 *
	 * @param string $tab Tab.
	 */
	private static function header( $tab ) {
		$intro = array(
			'dashboard' => __( 'Follow-up emails, abandoned cart reminders, coupons and webhooks that run on their own.', 'edevrun-customer-lifecycle-automation' ),
			'workflows' => __( 'Each workflow waits for one event, checks your conditions, then runs its steps in order.', 'edevrun-customer-lifecycle-automation' ),
			'edit'      => __( 'Pick the event, narrow it down with conditions, then add the steps.', 'edevrun-customer-lifecycle-automation' ),
			'queue'     => __( 'Steps that are waiting for their delay. Cancel any that should not go out.', 'edevrun-customer-lifecycle-automation' ),
			'logs'      => __( 'Everything Lifecycle Automation did, step by step. Search by email, order or workflow name.', 'edevrun-customer-lifecycle-automation' ),
			'carts'     => __( 'Carts from shoppers whose email we know, and which ones came back and ordered.', 'edevrun-customer-lifecycle-automation' ),
			'settings'  => __( 'Timing, consent, email look and the webhook secret.', 'edevrun-customer-lifecycle-automation' ),
			'templates' => __( 'Ready-made workflows. Import one, check the wording, then switch it on.', 'edevrun-customer-lifecycle-automation' ),
		);
		echo '<header class="fltd-head">' . self::mark() . '<div class="fltd-head__text"><h1>' . esc_html__( 'eDevRun Customer Lifecycle Automation', 'edevrun-customer-lifecycle-automation' ) . '</h1><p>' . esc_html( $intro[ $tab ] ?? $intro['dashboard'] ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() is a fixed SVG string.
		if ( 'edit' !== $tab ) {
			echo '<a class="fltd-btn fltd-btn--primary" href="' . esc_url( self::url( 'edit' ) ) . '">' . self::icon( 'plus' ) . esc_html__( 'New workflow', 'edevrun-customer-lifecycle-automation' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon() returns fixed SVG.
		}
		echo '</header><nav class="fltd-tabs" aria-label="' . esc_attr__( 'Lifecycle Automation sections', 'edevrun-customer-lifecycle-automation' ) . '">';
		foreach ( self::tabs() as $key => $label ) {
			$current = ( $key === $tab || ( 'edit' === $tab && 'workflows' === $key ) );
			echo '<a href="' . esc_url( self::url( $key ) ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * Small authored icon set (one 1.75 stroke, 20px grid).
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function icon( $name ) {
		$paths = array(
			'plus'   => '<path d="M10 4v12M4 10h12"/>',
			'mail'   => '<rect x="3" y="5" width="14" height="10" rx="2"/><path d="M3.5 6l6.5 5 6.5-5"/>',
			'cart'   => '<path d="M3 4h2l1.6 8.2a1 1 0 0 0 1 .8h6.6a1 1 0 0 0 1-.8L16.5 7H6"/><circle cx="8" cy="16" r="1.2"/><circle cx="14" cy="16" r="1.2"/>',
			'coin'   => '<circle cx="10" cy="10" r="7"/><path d="M12.2 7.6c-.5-.7-1.3-1-2.2-1-1.3 0-2.2.7-2.2 1.7 0 2.3 4.6 1.2 4.6 3.5 0 1-1 1.7-2.4 1.7-1 0-1.9-.4-2.3-1.1M10 5.2v1.4M10 13.4v1.4"/>',
			'alert'  => '<path d="M10 3.5l7 12.5H3z"/><path d="M10 8.5v3.5M10 14.2v.1"/>',
			'flow'   => '<circle cx="5" cy="5" r="2"/><circle cx="15" cy="15" r="2"/><path d="M7 5h4a3 3 0 0 1 3 3v5"/>',
			'clock'  => '<circle cx="10" cy="10" r="7"/><path d="M10 6v4l2.5 2"/>',
			'search' => '<circle cx="9" cy="9" r="5"/><path d="M13 13l4 4"/>',
		);
		$p     = $paths[ $name ] ?? $paths['flow'];
		return '<svg class="fltd-icon" viewBox="0 0 20 20" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
	}

	/**
	 * Notice after a redirect.
	 */
	private static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, value checked against an allow-list.
		$code = isset( $_GET['fltd_msg'] ) ? sanitize_key( wp_unslash( $_GET['fltd_msg'] ) ) : '';
		$map  = array(
			'saved'       => array( 'ok', __( 'Workflow saved.', 'edevrun-customer-lifecycle-automation' ) ),
			'activated'   => array( 'ok', __( 'Workflow switched on. It reacts to new events from now on.', 'edevrun-customer-lifecycle-automation' ) ),
			'paused'      => array( 'ok', __( 'Workflow paused. Steps already waiting still go out unless you cancel them in the Queue.', 'edevrun-customer-lifecycle-automation' ) ),
			'deleted'     => array( 'ok', __( 'Workflow deleted and its waiting steps cancelled.', 'edevrun-customer-lifecycle-automation' ) ),
			'duplicated'  => array( 'ok', __( 'Copy created. It is paused until you switch it on.', 'edevrun-customer-lifecycle-automation' ) ),
			'cancelled'   => array( 'ok', __( 'Waiting steps cancelled.', 'edevrun-customer-lifecycle-automation' ) ),
			'settings'    => array( 'ok', __( 'Settings saved.', 'edevrun-customer-lifecycle-automation' ) ),
			'secret'      => array( 'warn', __( 'New webhook secret created. Update it in every service that checks the signature.', 'edevrun-customer-lifecycle-automation' ) ),
			'imported'    => array( 'ok', __( 'Template imported as a paused workflow. Check the wording, then switch it on.', 'edevrun-customer-lifecycle-automation' ) ),
			'badurl'      => array( 'bad', __( 'A webhook step has an address we cannot use. Use a public https:// address.', 'edevrun-customer-lifecycle-automation' ) ),
			'resubscribe' => array( 'ok', __( 'Customer will get marketing emails again.', 'edevrun-customer-lifecycle-automation' ) ),
			'recipe'      => array( 'ok', __( 'Recipe switched on. It reacts to new events from now on; edit it any time to change the wording.', 'edevrun-customer-lifecycle-automation' ) ),
			'norecipe'    => array( 'bad', __( 'That recipe does not exist.', 'edevrun-customer-lifecycle-automation' ) ),
		);
		if ( isset( $map[ $code ] ) ) {
			echo '<div class="fltd-note fltd-note--' . esc_attr( $map[ $code ][0] ) . '" role="status">' . esc_html( $map[ $code ][1] ) . '</div>';
		}
	}

	/**
	 * "How it works" box.
	 *
	 * @param string[] $lines Lines.
	 */
	private static function help( $lines ) {
		echo '<section class="fltd-help" aria-labelledby="fltd-help-h"><h2 id="fltd-help-h">' . esc_html__( 'How it works', 'edevrun-customer-lifecycle-automation' ) . '</h2><ol>';
		foreach ( $lines as $l ) {
			echo '<li>' . esc_html( $l ) . '</li>';
		}
		echo '</ol></section>';
	}

	/**
	 * Date in site time.
	 *
	 * @param string|null $mysql_gmt UTC date.
	 * @return string
	 */
	private static function when( $mysql_gmt ) {
		if ( empty( $mysql_gmt ) ) {
			return '–';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $mysql_gmt . ' UTC' ) );
	}

	/**
	 * Stats for the last N days.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public static function stats( $days = 30 ) {
		$since     = Fltd_Db::now( - DAY_IN_SECONDS * $days );
		$emails    = (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE kind = %s AND outcome = %s AND created >= %s', Fltd_Db::table( 'logs' ), 'email', 'ok', $since ) );
		$abandoned = (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE abandoned_at >= %s', Fltd_Db::table( 'carts' ), $since ) );
		$failures  = (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE outcome = %s AND updated >= %s', Fltd_Db::table( 'deliveries' ), 'failed', $since ) );
		$retrying  = (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE outcome = %s', Fltd_Db::table( 'deliveries' ), 'retrying' ) );
		$ids       = Fltd_Db::col( Fltd_Db::prepare( 'SELECT order_id FROM %i WHERE status = %s AND updated >= %s LIMIT 1000', Fltd_Db::table( 'carts' ), 'recovered', $since ) );
		$revenue   = 0.0;
		foreach ( $ids as $oid ) {
			$o = wc_get_order( (int) $oid );
			if ( $o && ! $o->has_status( array( 'cancelled', 'failed', 'refunded' ) ) ) {
				$revenue += (float) $o->get_total() - (float) $o->get_total_refunded();
			}
		}
		return array(
			'emails'    => $emails,
			'abandoned' => $abandoned,
			'recovered' => count( $ids ),
			'revenue'   => round( $revenue, wc_get_price_decimals() ),
			'failures'  => $failures,
			'retrying'  => $retrying,
		);
	}

	/**
	 * Overview.
	 */
	private static function page_dashboard() {
		$s      = self::stats( 30 );
		$active = (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Fltd_Db::table( 'workflows' ), 'active' ) );
		$total  = (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i', Fltd_Db::table( 'workflows' ) ) );
		$rate   = $s['abandoned'] ? min( 100, round( 100 * $s['recovered'] / $s['abandoned'] ) ) : 0;

		echo '<section class="fltd-hero" aria-labelledby="fltd-rev"><div class="fltd-hero__main"><p class="fltd-hero__label">' . esc_html__( 'Revenue from recovered carts, last 30 days', 'edevrun-customer-lifecycle-automation' ) . '</p>';
		echo '<p class="fltd-hero__value" id="fltd-rev">' . wp_kses_post( wc_price( $s['revenue'] ) ) . '</p>';
		/* translators: 1: recovered carts, 2: abandoned carts, 3: percent */
		echo '<p class="fltd-hero__sub">' . esc_html( sprintf( __( '%1$d of %2$d abandoned carts came back and ordered (%3$d%%).', 'edevrun-customer-lifecycle-automation' ), $s['recovered'], $s['abandoned'], $rate ) ) . '</p></div>';
		echo '<div class="fltd-hero__tide" aria-hidden="true"><svg viewBox="0 0 320 120" preserveAspectRatio="none"><path d="M0 70c40 0 40-22 80-22s40 22 80 22 40-22 80-22 40 22 80 22v50H0z" fill="rgba(255,255,255,.10)"/><path d="M0 88c40 0 40-16 80-16s40 16 80 16 40-16 80-16 40 16 80 16v32H0z" fill="rgba(255,255,255,.16)"/></svg></div></section>';

		echo '<div class="fltd-kpis">';
		self::kpi( 'mail', __( 'Emails sent', 'edevrun-customer-lifecycle-automation' ), number_format_i18n( $s['emails'] ), __( 'last 30 days', 'edevrun-customer-lifecycle-automation' ), '' );
		self::kpi( 'flow', __( 'Workflows on', 'edevrun-customer-lifecycle-automation' ), number_format_i18n( $active ), sprintf( /* translators: %d: total workflows */ __( 'of %d', 'edevrun-customer-lifecycle-automation' ), $total ), '' );
		self::kpi( 'cart', __( 'Carts abandoned', 'edevrun-customer-lifecycle-automation' ), number_format_i18n( $s['abandoned'] ), __( 'last 30 days', 'edevrun-customer-lifecycle-automation' ), '' );
		self::kpi( 'alert', __( 'Webhook failures', 'edevrun-customer-lifecycle-automation' ), number_format_i18n( $s['failures'] ), $s['retrying'] ? sprintf( /* translators: %d: deliveries waiting for retry */ __( '%d waiting to retry', 'edevrun-customer-lifecycle-automation' ), $s['retrying'] ) : __( 'last 30 days', 'edevrun-customer-lifecycle-automation' ), $s['failures'] ? 'bad' : '' );
		echo '</div>';

		if ( ! $total ) {
			echo '<section class="fltd-card fltd-empty-state"><h2>' . esc_html__( 'Start with your first workflow', 'edevrun-customer-lifecycle-automation' ) . '</h2><p>' . esc_html__( 'A good first one: when a cart is abandoned, wait one hour, then send a friendly reminder with the cart link.', 'edevrun-customer-lifecycle-automation' ) . '</p><div class="fltd-actions"><a class="fltd-btn fltd-btn--primary" href="' . esc_url( self::url( 'edit' ) ) . '">' . esc_html__( 'Create a workflow', 'edevrun-customer-lifecycle-automation' ) . '</a>';
			if ( Fltd_Plugin::pro_active() ) {
				echo '<a class="fltd-btn" href="' . esc_url( self::url( 'templates' ) ) . '">' . esc_html__( 'Browse templates', 'edevrun-customer-lifecycle-automation' ) . '</a>';
			}
			echo '</div></section>';
		}

		$log = Fltd_Log::search( array( 'per_page' => 8 ) );
		echo '<section class="fltd-card"><div class="fltd-card__head"><h2>' . esc_html__( 'Latest activity', 'edevrun-customer-lifecycle-automation' ) . '</h2><a href="' . esc_url( self::url( 'logs' ) ) . '">' . esc_html__( 'All logs', 'edevrun-customer-lifecycle-automation' ) . '</a></div>';
		if ( ! $log['rows'] ) {
			echo '<p class="fltd-muted">' . esc_html__( 'Nothing has run yet. Activity shows here as soon as a workflow reacts to an order, cart or customer.', 'edevrun-customer-lifecycle-automation' ) . '</p>';
		} else {
			self::log_table( $log['rows'], self::workflow_names() );
		}
		echo '</section>';
		self::help(
			array(
				__( 'Create a workflow: pick the event (for example "Order completed"), add conditions if needed, then add steps such as emails, coupons or webhooks.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Give a step a delay to send it later: 1 hour after a cart is left, or 7 days after delivery to ask for a review.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Each event starts a workflow once. Waiting steps are listed in the Queue, and every step is written to the Logs.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Marketing emails carry a one-click unsubscribe link. People who use it never get marketing workflows again.', 'edevrun-customer-lifecycle-automation' ),
			)
		);
	}

	/**
	 * One KPI tile.
	 *
	 * @param string $icon  Icon.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $sub   Small line.
	 * @param string $tone  '' or bad.
	 */
	private static function kpi( $icon, $label, $value, $sub, $tone ) {
		echo '<div class="fltd-kpi' . ( $tone ? ' fltd-kpi--' . esc_attr( $tone ) : '' ) . '"><span class="fltd-kpi__icon">' . self::icon( $icon ) . '</span><div><p class="fltd-kpi__label">' . esc_html( $label ) . '</p><p class="fltd-kpi__value">' . esc_html( $value ) . '</p><p class="fltd-kpi__sub">' . esc_html( $sub ) . '</p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon() returns fixed SVG.
	}

	/**
	 * Workflow id => title.
	 *
	 * @return array
	 */
	private static function workflow_names() {
		$out = array();
		foreach ( Fltd_Db::rows( Fltd_Db::prepare( 'SELECT id, title FROM %i', Fltd_Db::table( 'workflows' ) ) ) as $r ) {
			$out[ (int) $r['id'] ] = $r['title'];
		}
		return $out;
	}

	/**
	 * Log table.
	 *
	 * @param array $rows  Rows.
	 * @param array $names Workflow names.
	 */
	private static function log_table( $rows, $names ) {
		$badge = array(
			'ok'   => array( 'ok', __( 'Done', 'edevrun-customer-lifecycle-automation' ) ),
			'fail' => array( 'bad', __( 'Failed', 'edevrun-customer-lifecycle-automation' ) ),
			'skip' => array( 'warn', __( 'Skipped', 'edevrun-customer-lifecycle-automation' ) ),
			'info' => array( '', __( 'Note', 'edevrun-customer-lifecycle-automation' ) ),
		);
		echo '<div class="fltd-table-wrap"><table class="fltd-table"><thead><tr><th scope="col">' . esc_html__( 'When', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Workflow', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Outcome', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'What happened', 'edevrun-customer-lifecycle-automation' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$b = $badge[ $r['outcome'] ] ?? $badge['info'];
			echo '<tr><td class="fltd-nowrap">' . esc_html( self::when( $r['created'] ) ) . '</td><td>' . esc_html( $names[ (int) $r['workflow_id'] ] ?? ( (int) $r['workflow_id'] ? __( 'Deleted workflow', 'edevrun-customer-lifecycle-automation' ) : __( 'System', 'edevrun-customer-lifecycle-automation' ) ) );
			if ( (int) $r['run_id'] ) {
				/* translators: %d: run number */
				echo '<br><a class="fltd-small" href="' . esc_url( self::url( 'logs', array( 'run' => (int) $r['run_id'] ) ) ) . '">' . esc_html( sprintf( __( 'Run %d', 'edevrun-customer-lifecycle-automation' ), (int) $r['run_id'] ) ) . '</a>';
			}
			echo '</td><td><span class="fltd-badge' . ( $b[0] ? ' fltd-badge--' . esc_attr( $b[0] ) : '' ) . '">' . esc_html( $b[1] ) . '</span></td><td>' . esc_html( $r['message'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Workflows list.
	 */
	private static function page_workflows() {
		$all      = Fltd_Workflows::all();
		$triggers = Fltd_Catalog::triggers();
		Fltd_Recipes::render();
		echo '<section class="fltd-card">';
		if ( ! $all ) {
			echo '<div class="fltd-empty"><h2>' . esc_html__( 'No workflows yet', 'edevrun-customer-lifecycle-automation' ) . '</h2><p>' . esc_html__( 'Create one to send a review request after delivery, win back quiet customers, or remind shoppers about their cart.', 'edevrun-customer-lifecycle-automation' ) . '</p><a class="fltd-btn fltd-btn--primary" href="' . esc_url( self::url( 'edit' ) ) . '">' . esc_html__( 'Create a workflow', 'edevrun-customer-lifecycle-automation' ) . '</a></div>';
		} else {
			echo '<div class="fltd-table-wrap"><table class="fltd-table fltd-table--wf"><thead><tr><th scope="col">' . esc_html__( 'Workflow', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Status', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Runs', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Last run', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col"><span class="fltd-sr">' . esc_html__( 'Actions', 'edevrun-customer-lifecycle-automation' ) . '</span></th></tr></thead><tbody>';
			foreach ( $all as $wf ) {
				$on    = 'active' === $wf['status'];
				$steps = count( $wf['config']['actions'] );
				echo '<tr><td><a class="fltd-wf-title" href="' . esc_url( self::url( 'edit', array( 'id' => $wf['id'] ) ) ) . '">' . esc_html( $wf['title'] ) . '</a><span class="fltd-wf-meta">' . esc_html( $triggers[ $wf['trigger_type'] ][0] ?? $wf['trigger_type'] ) . ' · ';
				/* translators: %d: number of steps */
				echo esc_html( sprintf( _n( '%d step', '%d steps', $steps, 'edevrun-customer-lifecycle-automation' ), $steps ) ) . '</span></td>';
				echo '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'fltd_workflow_action' );
				echo '<input type="hidden" name="action" value="fltd_workflow_action"><input type="hidden" name="id" value="' . esc_attr( (string) $wf['id'] ) . '"><input type="hidden" name="do" value="' . ( $on ? 'pause' : 'activate' ) . '">';
				echo '<button type="submit" class="fltd-toggle" role="switch" aria-checked="' . ( $on ? 'true' : 'false' ) . '"><span class="fltd-toggle__track" aria-hidden="true"></span><span>' . ( $on ? esc_html__( 'On', 'edevrun-customer-lifecycle-automation' ) : esc_html__( 'Paused', 'edevrun-customer-lifecycle-automation' ) ) . '</span></button></form></td>';
				echo '<td class="fltd-num" data-label="' . esc_attr__( 'Runs', 'edevrun-customer-lifecycle-automation' ) . '">' . esc_html( number_format_i18n( $wf['runs'] ) ) . '</td><td class="fltd-nowrap" data-label="' . esc_attr__( 'Last run', 'edevrun-customer-lifecycle-automation' ) . '">' . esc_html( self::when( $wf['last_run'] ) ) . '</td><td class="fltd-row-actions">';
				echo '<a class="fltd-btn fltd-btn--sm" href="' . esc_url( self::url( 'edit', array( 'id' => $wf['id'] ) ) ) . '">' . esc_html__( 'Edit', 'edevrun-customer-lifecycle-automation' ) . '</a>';
				foreach ( array( 'duplicate', 'delete' ) as $do ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
					wp_nonce_field( 'fltd_workflow_action' );
					echo '<input type="hidden" name="action" value="fltd_workflow_action"><input type="hidden" name="id" value="' . esc_attr( (string) $wf['id'] ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
					if ( 'delete' === $do ) {
						echo '<button type="submit" class="fltd-btn fltd-btn--sm fltd-btn--danger" data-fltd-confirm="' . esc_attr__( 'Delete this workflow and cancel its waiting steps?', 'edevrun-customer-lifecycle-automation' ) . '" data-fltd-yes="' . esc_attr__( 'Delete', 'edevrun-customer-lifecycle-automation' ) . '" data-fltd-no="' . esc_attr__( 'Keep', 'edevrun-customer-lifecycle-automation' ) . '">' . esc_html__( 'Delete', 'edevrun-customer-lifecycle-automation' ) . '</button>';
					} else {
						echo '<button type="submit" class="fltd-btn fltd-btn--sm">' . esc_html__( 'Duplicate', 'edevrun-customer-lifecycle-automation' ) . '</button>';
					}
					echo '</form>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</section>';
		self::help(
			array(
				__( 'Switch a workflow on to let it react to new events. Paused workflows ignore events.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Runs counts how many times the trigger matched and the conditions were met.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Duplicate a workflow to try a new wording without touching the one that works.', 'edevrun-customer-lifecycle-automation' ),
			)
		);
	}

	/**
	 * Workflow editor shell (the form is drawn by editor.js from the JSON in the hidden field).
	 */
	private static function page_edit() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$wf = $id ? Fltd_Workflows::get( $id ) : null;
		if ( $id && ! $wf ) {
			echo '<div class="fltd-note fltd-note--warn">' . esc_html__( 'That workflow was not found. It may have been deleted.', 'edevrun-customer-lifecycle-automation' ) . '</div>';
			return;
		}
		$config = $wf ? $wf['config'] : Fltd_Workflows::blank();
		if ( ! $wf ) {
			$config['actions'] = array(
				array(
					'type'    => 'email',
					'delay'   => array(
						'value' => 0,
						'unit'  => 'hours',
					),
					'subject' => __( 'Thanks for your order, {customer.first_name}', 'edevrun-customer-lifecycle-automation' ),
					'heading' => __( 'Thank you!', 'edevrun-customer-lifecycle-automation' ),
					'body'    => __( "Hi {customer.first_name},\n\nThanks for shopping with {shop.name}. Here is what you ordered:\n\n{order.items}", 'edevrun-customer-lifecycle-automation' ),
					'button'  => '',
					'link'    => '',
				),
			);
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fltd-editor" id="fltd-editor">';
		wp_nonce_field( 'fltd_save_workflow' );
		echo '<input type="hidden" name="action" value="fltd_save_workflow"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		echo '<input type="hidden" name="config" id="fltd-config" value="' . esc_attr( (string) wp_json_encode( $config ) ) . '">';
		echo '<div class="fltd-editor__top"><div class="fltd-field fltd-field--title"><label for="fltd-title">' . esc_html__( 'Workflow name', 'edevrun-customer-lifecycle-automation' ) . '</label><input type="text" id="fltd-title" name="title" maxlength="200" required value="' . esc_attr( $wf ? $wf['title'] : '' ) . '" placeholder="' . esc_attr__( 'For example: Review request after delivery', 'edevrun-customer-lifecycle-automation' ) . '"></div>';
		echo '<div class="fltd-editor__switches"><label class="fltd-switch"><input type="checkbox" name="status" value="active"' . checked( $wf && 'active' === $wf['status'], true, false ) . '><span class="fltd-switch__track"></span><span class="fltd-switch__text"><strong>' . esc_html__( 'Workflow on', 'edevrun-customer-lifecycle-automation' ) . '</strong><span>' . esc_html__( 'Reacts to new events after saving.', 'edevrun-customer-lifecycle-automation' ) . '</span></span></label>';
		echo '<label class="fltd-switch"><input type="checkbox" id="fltd-transactional"' . checked( ! empty( $config['transactional'] ), true, false ) . '><span class="fltd-switch__track"></span><span class="fltd-switch__text"><strong>' . esc_html__( 'Order-related messages only', 'edevrun-customer-lifecycle-automation' ) . '</strong><span>' . esc_html__( 'Turn on only for messages about an order the customer placed (no offers). These still reach people who unsubscribed from marketing.', 'edevrun-customer-lifecycle-automation' ) . '</span></span></label></div></div>';
		echo '<div id="fltd-builder" class="fltd-builder" aria-live="polite"><p class="fltd-muted">' . esc_html__( 'Loading the editor…', 'edevrun-customer-lifecycle-automation' ) . '</p></div>';
		echo '<div class="fltd-savebar"><button type="submit" class="fltd-btn fltd-btn--primary">' . esc_html__( 'Save workflow', 'edevrun-customer-lifecycle-automation' ) . '</button><a class="fltd-btn" href="' . esc_url( self::url( 'workflows' ) ) . '">' . esc_html__( 'Back to workflows', 'edevrun-customer-lifecycle-automation' ) . '</a><span class="fltd-savebar__state" id="fltd-dirty" hidden></span></div>';
		echo '</form>';
		echo '<section class="fltd-card fltd-dryrun" id="fltd-dryrun"></section>';
		echo '<div class="fltd-preview" id="fltd-preview" hidden><div class="fltd-preview__sheet" role="dialog" aria-modal="true" aria-labelledby="fltd-preview-h"><div class="fltd-preview__bar"><h2 id="fltd-preview-h">' . esc_html__( 'Email preview', 'edevrun-customer-lifecycle-automation' ) . '</h2><button type="button" class="fltd-btn fltd-btn--sm" id="fltd-preview-close">' . esc_html__( 'Close preview', 'edevrun-customer-lifecycle-automation' ) . '</button></div><iframe title="' . esc_attr__( 'Email preview', 'edevrun-customer-lifecycle-automation' ) . '" id="fltd-preview-frame" sandbox=""></iframe></div></div>';
		self::help(
			array(
				__( 'The trigger is the event that starts the workflow. Each event starts it once.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Conditions narrow it down. With "All" every condition must match; with "Any" one is enough.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Steps run from top to bottom. A wait on a step counts from the step before it.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Use merge tags like {customer.first_name} in emails. They are filled in for each customer and made safe for email.', 'edevrun-customer-lifecycle-automation' ),
			)
		);
	}

	/**
	 * Queue page: runs waiting for a delayed step.
	 */
	private static function page_queue() {
		$rows  = Fltd_Db::rows( Fltd_Db::prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT 200', Fltd_Db::table( 'runs' ), 'waiting' ) );
		$names = self::workflow_names();
		$acts  = Fltd_Catalog::actions();
		echo '<section class="fltd-card">';
		if ( ! $rows ) {
			echo '<div class="fltd-empty"><h2>' . esc_html__( 'Nothing is waiting', 'edevrun-customer-lifecycle-automation' ) . '</h2><p>' . esc_html__( 'Steps with a delay appear here until they run. Add a wait to a step, for example "3 days", to see it here.', 'edevrun-customer-lifecycle-automation' ) . '</p></div>';
		} else {
			echo '<div class="fltd-table-wrap"><table class="fltd-table"><thead><tr><th scope="col">' . esc_html__( 'Runs at', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Workflow', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Next step', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Customer', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col"><span class="fltd-sr">' . esc_html__( 'Actions', 'edevrun-customer-lifecycle-automation' ) . '</span></th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$ctx  = json_decode( (string) $r['context'], true );
				$step = $ctx['_steps'][ (int) $r['pos'] ] ?? array();
				$next = as_next_scheduled_action( 'fltd_run_step', array( (int) $r['id'], (int) $r['pos'] ), 'edevrun-customer-lifecycle-automation' );
				echo '<tr><td class="fltd-nowrap">' . esc_html( is_int( $next ) ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) : __( 'Any moment now', 'edevrun-customer-lifecycle-automation' ) ) . '</td><td>' . esc_html( $names[ (int) $r['workflow_id'] ] ?? '' ) . '</td><td>' . esc_html( $acts[ $step['type'] ?? '' ][0] ?? '' ) . '</td><td>' . esc_html( $r['email'] ) . '</td><td>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'fltd_cancel_run' );
				echo '<input type="hidden" name="action" value="fltd_cancel_run"><input type="hidden" name="run" value="' . esc_attr( (string) $r['id'] ) . '"><button type="submit" class="fltd-btn fltd-btn--sm fltd-btn--danger" data-fltd-confirm="' . esc_attr__( 'Cancel the remaining steps for this customer?', 'edevrun-customer-lifecycle-automation' ) . '" data-fltd-yes="' . esc_attr__( 'Cancel steps', 'edevrun-customer-lifecycle-automation' ) . '" data-fltd-no="' . esc_attr__( 'Keep', 'edevrun-customer-lifecycle-automation' ) . '">' . esc_html__( 'Cancel', 'edevrun-customer-lifecycle-automation' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</section>';
		self::help(
			array(
				__( 'When a step has a wait, the run pauses here until the time comes. WooCommerce runs it in the background.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Abandoned cart follow-ups stop by themselves when the shopper places the order.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Cancel stops every remaining step of that run. Steps already done stay done.', 'edevrun-customer-lifecycle-automation' ),
			)
		);
	}

	/**
	 * Logs page.
	 */
	private static function page_logs() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$outcome = isset( $_GET['outcome'] ) ? sanitize_key( wp_unslash( $_GET['outcome'] ) ) : '';
		$run     = isset( $_GET['run'] ) ? absint( $_GET['run'] ) : 0;
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$res = Fltd_Log::search(
			array(
				'search'  => $search,
				'outcome' => $outcome,
				'run_id'  => $run,
				'page'    => $page,
			)
		);
		echo '<form method="get" class="fltd-filters" role="search"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="logs">';
		echo '<div class="fltd-searchbox">' . self::icon( 'search' ) . '<label class="fltd-sr" for="fltd-log-s">' . esc_html__( 'Search logs', 'edevrun-customer-lifecycle-automation' ) . '</label><input type="search" id="fltd-log-s" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Email, order number, coupon…', 'edevrun-customer-lifecycle-automation' ) . '"></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		echo '<fieldset class="fltd-choices"><legend class="fltd-sr">' . esc_html__( 'Outcome', 'edevrun-customer-lifecycle-automation' ) . '</legend>';
		foreach ( array(
			''     => __( 'All', 'edevrun-customer-lifecycle-automation' ),
			'ok'   => __( 'Done', 'edevrun-customer-lifecycle-automation' ),
			'fail' => __( 'Failed', 'edevrun-customer-lifecycle-automation' ),
			'skip' => __( 'Skipped', 'edevrun-customer-lifecycle-automation' ),
		) as $k => $l ) {
			echo '<label class="fltd-choice"><input type="radio" name="outcome" value="' . esc_attr( $k ) . '"' . checked( $outcome, $k, false ) . ' onchange="this.form.submit()"><span>' . esc_html( $l ) . '</span></label>';
		}
		echo '</fieldset><button type="submit" class="fltd-btn">' . esc_html__( 'Search', 'edevrun-customer-lifecycle-automation' ) . '</button>';
		if ( $run ) {
			/* translators: %d: run number */
			echo '<a class="fltd-btn" href="' . esc_url( self::url( 'logs' ) ) . '">' . esc_html( sprintf( __( 'Showing run %d. Show all', 'edevrun-customer-lifecycle-automation' ), $run ) ) . '</a>';
		}
		echo '</form><section class="fltd-card">';
		if ( ! $res['rows'] ) {
			echo '<div class="fltd-empty"><h2>' . esc_html__( 'No log lines found', 'edevrun-customer-lifecycle-automation' ) . '</h2><p>' . ( '' !== $search || $outcome ? esc_html__( 'Try a shorter search or pick "All".', 'edevrun-customer-lifecycle-automation' ) : esc_html__( 'Lines appear here when a workflow runs.', 'edevrun-customer-lifecycle-automation' ) ) . '</p></div>';
		} else {
			self::log_table( $res['rows'], self::workflow_names() );
			self::pager( $res['total'], 50, $page );
		}
		echo '</section>';
		self::help(
			array(
				__( 'Every trigger, condition check and step writes one line here.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Skipped means Lifecycle Automation decided not to act, for example because the customer unsubscribed or already ordered.', 'edevrun-customer-lifecycle-automation' ),
				/* translators: %d: days */
				sprintf( __( 'Lines older than %d days are removed each night (change this in Settings).', 'edevrun-customer-lifecycle-automation' ), (int) Fltd_Settings::value( 'log_days' ) ),
			)
		);
	}

	/**
	 * Pager.
	 *
	 * @param int $total Total.
	 * @param int $per   Per page.
	 * @param int $page  Page.
	 */
	private static function pager( $total, $per, $page ) {
		$pages = (int) ceil( $total / $per );
		if ( $pages < 2 ) {
			return;
		}
		echo '<nav class="fltd-pager" aria-label="' . esc_attr__( 'Pages', 'edevrun-customer-lifecycle-automation' ) . '">';
		if ( $page > 1 ) {
			echo '<a class="fltd-btn fltd-btn--sm" href="' . esc_url( add_query_arg( 'paged', $page - 1 ) ) . '">' . esc_html__( 'Newer', 'edevrun-customer-lifecycle-automation' ) . '</a>';
		}
		/* translators: 1: page, 2: pages */
		echo '<span>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'edevrun-customer-lifecycle-automation' ), $page, $pages ) ) . '</span>';
		if ( $page < $pages ) {
			echo '<a class="fltd-btn fltd-btn--sm" href="' . esc_url( add_query_arg( 'paged', $page + 1 ) ) . '">' . esc_html__( 'Older', 'edevrun-customer-lifecycle-automation' ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * Carts page.
	 */
	private static function page_carts() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$res    = Fltd_Carts::list_rows( $status, $page );
		$labels = array(
			'active'    => array( '', __( 'Shopping', 'edevrun-customer-lifecycle-automation' ) ),
			'abandoned' => array( 'warn', __( 'Abandoned', 'edevrun-customer-lifecycle-automation' ) ),
			'recovered' => array( 'ok', __( 'Recovered', 'edevrun-customer-lifecycle-automation' ) ),
			'ordered'   => array( 'brand', __( 'Ordered', 'edevrun-customer-lifecycle-automation' ) ),
		);
		echo '<form method="get" class="fltd-filters"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="carts"><fieldset class="fltd-choices"><legend class="fltd-sr">' . esc_html__( 'Cart status', 'edevrun-customer-lifecycle-automation' ) . '</legend>';
		echo '<label class="fltd-choice"><input type="radio" name="status" value=""' . checked( $status, '', false ) . ' onchange="this.form.submit()"><span>' . esc_html__( 'All', 'edevrun-customer-lifecycle-automation' ) . '</span></label>';
		foreach ( $labels as $k => $l ) {
			echo '<label class="fltd-choice"><input type="radio" name="status" value="' . esc_attr( $k ) . '"' . checked( $status, $k, false ) . ' onchange="this.form.submit()"><span>' . esc_html( $l[1] ) . '</span></label>';
		}
		echo '</fieldset><noscript><button type="submit" class="fltd-btn">' . esc_html__( 'Filter', 'edevrun-customer-lifecycle-automation' ) . '</button></noscript></form><section class="fltd-card">';
		if ( ! $res['rows'] ) {
			echo '<div class="fltd-empty"><h2>' . esc_html__( 'No carts here yet', 'edevrun-customer-lifecycle-automation' ) . '</h2><p>' . esc_html__( 'Carts are saved when a signed-in customer adds products, or when a guest types their email at checkout.', 'edevrun-customer-lifecycle-automation' ) . '</p></div>';
		} else {
			echo '<div class="fltd-table-wrap"><table class="fltd-table"><thead><tr><th scope="col">' . esc_html__( 'Customer', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Value', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Items', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Status', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Last change', 'edevrun-customer-lifecycle-automation' ) . '</th></tr></thead><tbody>';
			foreach ( $res['rows'] as $c ) {
				$qty = 0;
				foreach ( Fltd_Carts::items( $c ) as $line ) {
					$qty += (int) $line['quantity'];
				}
				$l = $labels[ $c['status'] ] ?? array( '', $c['status'] );
				echo '<tr><td>' . esc_html( $c['email'] ) . ( (int) $c['user_id'] ? ' <span class="fltd-badge">' . esc_html__( 'Account', 'edevrun-customer-lifecycle-automation' ) . '</span>' : '' ) . '</td><td class="fltd-num">' . wp_kses_post( wc_price( $c['total'], array( 'currency' => $c['currency'] ) ) ) . '</td><td class="fltd-num">' . esc_html( number_format_i18n( $qty ) ) . '</td><td><span class="fltd-badge' . ( $l[0] ? ' fltd-badge--' . esc_attr( $l[0] ) : '' ) . '">' . esc_html( $l[1] ) . '</span>';
				if ( (int) $c['order_id'] ) {
					$o = wc_get_order( (int) $c['order_id'] );
					if ( $o ) {
						/* translators: %s: order number */
						echo '<br><a class="fltd-small" href="' . esc_url( $o->get_edit_order_url() ) . '">' . esc_html( sprintf( __( 'Order #%s', 'edevrun-customer-lifecycle-automation' ), $o->get_order_number() ) ) . '</a>';
					}
				}
				echo '</td><td class="fltd-nowrap">' . esc_html( self::when( $c['updated'] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
			self::pager( $res['total'], 50, $page );
		}
		echo '</section>';
		self::help(
			array(
				/* translators: %d: minutes */
				sprintf( __( 'A cart counts as abandoned after %d minutes without an order (change this in Settings).', 'edevrun-customer-lifecycle-automation' ), (int) Fltd_Settings::value( 'abandon_minutes' ) ),
				__( 'Use {cart.link} in an email: it refills the cart and opens the checkout.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Recovered means the shopper came back through that link and ordered. Ordered means they bought without the link.', 'edevrun-customer-lifecycle-automation' ),
			)
		);
	}

	/**
	 * Settings page.
	 */
	private static function page_settings() {
		$s = Fltd_Settings::get();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fltd-settings">';
		wp_nonce_field( 'fltd_save_settings' );
		echo '<input type="hidden" name="action" value="fltd_save_settings">';

		echo '<section class="fltd-card"><h2>' . esc_html__( 'Abandoned carts', 'edevrun-customer-lifecycle-automation' ) . '</h2>';
		self::number_field( 'abandon_minutes', __( 'Minutes before a cart counts as abandoned', 'edevrun-customer-lifecycle-automation' ), $s['abandon_minutes'], __( 'Between 15 and 4320. One hour is a common choice.', 'edevrun-customer-lifecycle-automation' ) );
		self::number_field( 'cart_days', __( 'Keep unconverted carts for (days)', 'edevrun-customer-lifecycle-automation' ), $s['cart_days'], __( 'Older carts that never became orders are deleted.', 'edevrun-customer-lifecycle-automation' ) );
		echo '</section>';

		echo '<section class="fltd-card"><h2>' . esc_html__( 'Marketing consent', 'edevrun-customer-lifecycle-automation' ) . '</h2>';
		echo '<label class="fltd-switch"><input type="checkbox" name="consent_checkbox" value="1"' . checked( $s['consent_checkbox'], true, false ) . '><span class="fltd-switch__track"></span><span class="fltd-switch__text"><strong>' . esc_html__( 'Ask for consent at checkout', 'edevrun-customer-lifecycle-automation' ) . '</strong><span>' . esc_html__( 'Adds an unticked checkbox to the block and classic checkout. While this is on, marketing workflows only reach customers who ticked it.', 'edevrun-customer-lifecycle-automation' ) . '</span></span></label>';
		echo '<div class="fltd-field"><label for="fltd-consent-label">' . esc_html__( 'Checkbox text', 'edevrun-customer-lifecycle-automation' ) . '</label><input type="text" id="fltd-consent-label" name="consent_label" value="' . esc_attr( $s['consent_label'] ) . '"></div>';
		echo '<p class="fltd-field__hint">' . esc_html__( 'Every marketing email has a one-click unsubscribe link. Check the rules that apply to your shop with your own adviser.', 'edevrun-customer-lifecycle-automation' ) . '</p></section>';

		echo '<section class="fltd-card"><h2>' . esc_html__( 'Email look', 'edevrun-customer-lifecycle-automation' ) . '</h2>';
		echo '<div class="fltd-field"><label for="fltd-color">' . esc_html__( 'Accent colour (hex)', 'edevrun-customer-lifecycle-automation' ) . '</label><div class="fltd-colorfield"><span class="fltd-swatch" style="background:' . esc_attr( $s['brand_color'] ) . '" aria-hidden="true"></span><input type="text" id="fltd-color" name="brand_color" value="' . esc_attr( $s['brand_color'] ) . '" pattern="#[0-9a-fA-F]{6}" maxlength="7" class="fltd-input" inputmode="text"></div><p class="fltd-field__hint">' . esc_html__( 'Used for the top bar and buttons. Pick a dark enough colour so white button text stays readable.', 'edevrun-customer-lifecycle-automation' ) . '</p></div>';
		echo '<div class="fltd-field"><label for="fltd-footer">' . esc_html__( 'Footer text', 'edevrun-customer-lifecycle-automation' ) . '</label><textarea id="fltd-footer" name="footer_text" rows="3" placeholder="' . esc_attr__( 'Shop address or a short sign-off', 'edevrun-customer-lifecycle-automation' ) . '">' . esc_textarea( $s['footer_text'] ) . '</textarea></div>';
		echo '<label class="fltd-switch"><input type="checkbox" name="powered_by" value="1"' . checked( $s['powered_by'], true, false ) . '><span class="fltd-switch__track"></span><span class="fltd-switch__text"><strong>' . esc_html__( "Show a small 'Powered by eDevRun Lifecycle Automation' link to help others find it", 'edevrun-customer-lifecycle-automation' ) . '</strong><span>' . esc_html__( 'Off by default. When on, one small line appears at the very bottom of the emails Lifecycle Automation sends.', 'edevrun-customer-lifecycle-automation' ) . '</span></span></label></section>';

		echo '<section class="fltd-card"><h2>' . esc_html__( 'Webhooks', 'edevrun-customer-lifecycle-automation' ) . '</h2><p>' . esc_html__( 'Every webhook carries an X-Edevrun-Signature header: sha256= followed by the HMAC-SHA256 of "timestamp.body" with this secret. The timestamp is in X-Edevrun-Timestamp.', 'edevrun-customer-lifecycle-automation' ) . '</p>';
		echo '<div class="fltd-field"><label for="fltd-secret">' . esc_html__( 'Webhook secret', 'edevrun-customer-lifecycle-automation' ) . '</label><input type="text" id="fltd-secret" readonly class="fltd-mono" value="' . esc_attr( (string) get_option( 'fltd_webhook_secret' ) ) . '"></div>';
		echo '<label class="fltd-switch"><input type="checkbox" name="regen_secret" value="1"><span class="fltd-switch__track"></span><span class="fltd-switch__text"><strong>' . esc_html__( 'Create a new secret when I save', 'edevrun-customer-lifecycle-automation' ) . '</strong><span>' . esc_html__( 'Receivers using the old secret will reject new webhooks until you update them.', 'edevrun-customer-lifecycle-automation' ) . '</span></span></label></section>';

		/**
		 * Extra settings sections (Pro: Twilio).
		 *
		 * @param array $s Settings.
		 */
		do_action( 'fltd_settings_sections', $s );

		echo '<section class="fltd-card"><h2>' . esc_html__( 'Data', 'edevrun-customer-lifecycle-automation' ) . '</h2>';
		self::number_field( 'log_days', __( 'Keep log lines for (days)', 'edevrun-customer-lifecycle-automation' ), $s['log_days'], '' );
		echo '<label class="fltd-switch"><input type="checkbox" name="delete_data" value="1"' . checked( $s['delete_data'], true, false ) . '><span class="fltd-switch__track"></span><span class="fltd-switch__text"><strong>' . esc_html__( 'Delete all Lifecycle Automation data when the plugin is deleted', 'edevrun-customer-lifecycle-automation' ) . '</strong><span>' . esc_html__( 'Removes workflows, logs, carts and contacts. Orders, products and coupons are never touched.', 'edevrun-customer-lifecycle-automation' ) . '</span></span></label></section>';

		echo '<div class="fltd-savebar"><button type="submit" class="fltd-btn fltd-btn--primary">' . esc_html__( 'Save settings', 'edevrun-customer-lifecycle-automation' ) . '</button></div></form>';

		$unsub = Fltd_Db::rows( Fltd_Db::prepare( 'SELECT * FROM %i WHERE unsubscribed_at IS NOT NULL ORDER BY unsubscribed_at DESC LIMIT 50', Fltd_Db::table( 'contacts' ) ) );
		echo '<section class="fltd-card"><h2>' . esc_html__( 'Unsubscribed customers', 'edevrun-customer-lifecycle-automation' ) . '</h2>';
		if ( ! $unsub ) {
			echo '<p class="fltd-muted">' . esc_html__( 'Nobody has unsubscribed. People who click the link in a marketing email are listed here.', 'edevrun-customer-lifecycle-automation' ) . '</p>';
		} else {
			echo '<div class="fltd-table-wrap"><table class="fltd-table"><thead><tr><th scope="col">' . esc_html__( 'Email', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col">' . esc_html__( 'Since', 'edevrun-customer-lifecycle-automation' ) . '</th><th scope="col"><span class="fltd-sr">' . esc_html__( 'Actions', 'edevrun-customer-lifecycle-automation' ) . '</span></th></tr></thead><tbody>';
			foreach ( $unsub as $c ) {
				echo '<tr><td>' . esc_html( $c['email'] ) . '</td><td>' . esc_html( self::when( $c['unsubscribed_at'] ) ) . '</td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'fltd_contact' );
				echo '<input type="hidden" name="action" value="fltd_contact"><input type="hidden" name="contact" value="' . esc_attr( (string) $c['id'] ) . '"><button type="submit" class="fltd-btn fltd-btn--sm" data-fltd-confirm="' . esc_attr__( 'Only do this if the customer asked to get marketing emails again.', 'edevrun-customer-lifecycle-automation' ) . '" data-fltd-yes="' . esc_attr__( 'Resubscribe', 'edevrun-customer-lifecycle-automation' ) . '" data-fltd-no="' . esc_attr__( 'Cancel', 'edevrun-customer-lifecycle-automation' ) . '">' . esc_html__( 'Resubscribe', 'edevrun-customer-lifecycle-automation' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</section>';
		self::help(
			array(
				__( 'Background jobs run through WooCommerce\'s scheduler (Tools > Scheduled Actions, group "edevrun-customer-lifecycle-automation").', 'edevrun-customer-lifecycle-automation' ),
				__( 'Webhook receivers should compare the signature with their own HMAC of the timestamp, a dot and the raw body.', 'edevrun-customer-lifecycle-automation' ),
				__( 'Turning the consent checkbox on does not affect order-related workflows.', 'edevrun-customer-lifecycle-automation' ),
			)
		);
		if ( ! Fltd_Plugin::pro_active() && ! get_user_meta( get_current_user_id(), 'fltd_more_dismissed', true ) ) {
			echo '<form class="fltd-more" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><a href="https://edevrun.com/" target="_blank" rel="noopener">' . esc_html__( 'More features: if/else branches, SMS and a template library', 'edevrun-customer-lifecycle-automation' ) . '</a>';
			wp_nonce_field( 'fltd_dismiss_more' );
			echo '<input type="hidden" name="action" value="fltd_dismiss_more"><button type="submit" class="fltd-btn fltd-btn--sm">' . esc_html__( 'Hide this link', 'edevrun-customer-lifecycle-automation' ) . '</button></form>';
		}
	}

	/**
	 * Number field (text input with numeric keyboard, no spinner).
	 *
	 * @param string $name  Name.
	 * @param string $label Label.
	 * @param int    $value Value.
	 * @param string $hint  Hint.
	 */
	private static function number_field( $name, $label, $value, $hint ) {
		echo '<div class="fltd-field"><label for="fltd-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label><input type="text" inputmode="numeric" pattern="[0-9]*" id="fltd-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		if ( $hint ) {
			echo '<p class="fltd-field__hint">' . esc_html( $hint ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Capability check for every write (the nonce is checked first in each handler).
	 */
	private static function require_cap() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to manage automations.', 'edevrun-customer-lifecycle-automation' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Redirect with a message.
	 *
	 * @param string $tab  Tab.
	 * @param string $msg  Message code.
	 * @param array  $args More args.
	 */
	private static function back( $tab, $msg, $args = array() ) {
		wp_safe_redirect( self::url( $tab, array_merge( $args, array( 'fltd_msg' => $msg ) ) ) );
		exit;
	}

	/**
	 * Saves a workflow (admin-post).
	 */
	public static function save_workflow() {
		check_admin_referer( 'fltd_save_workflow' );
		self::require_cap();
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$title  = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$status = ( isset( $_POST['status'] ) && 'active' === $_POST['status'] ) ? 'active' : 'paused';
		// The JSON is decoded and every field passes Fltd_Workflows::sanitize_config() with allow-lists.
		$raw    = isset( $_POST['config'] ) ? json_decode( wp_unslash( $_POST['config'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field in sanitize_config().
		$config = Fltd_Workflows::sanitize_config( is_array( $raw ) ? $raw : array() );
		$bad    = false;
		foreach ( self::flatten_actions( $config['actions'] ) as $a ) {
			if ( 'webhook' === $a['type'] && true !== Fltd_Webhooks::validate_url( $a['url'] ) ) {
				$bad = true;
			}
		}
		if ( $bad ) {
			$status = 'paused';
		}
		$id = Fltd_Workflows::save( $id, $title, $status, $config );
		self::back( 'edit', $bad ? 'badurl' : 'saved', array( 'id' => $id ) );
	}

	/**
	 * Actions including those inside branches.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function flatten_actions( $actions ) {
		$out = array();
		foreach ( $actions as $a ) {
			$out[] = $a;
			foreach ( array( 'then', 'else' ) as $k ) {
				if ( ! empty( $a[ $k ] ) && is_array( $a[ $k ] ) ) {
					$out = array_merge( $out, self::flatten_actions( $a[ $k ] ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Toggle, duplicate or delete (admin-post).
	 */
	public static function workflow_action() {
		check_admin_referer( 'fltd_workflow_action' );
		self::require_cap();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		switch ( $do ) {
			case 'activate':
				Fltd_Workflows::set_status( $id, 'active' );
				self::back( 'workflows', 'activated' );
				break;
			case 'pause':
				Fltd_Workflows::set_status( $id, 'paused' );
				self::back( 'workflows', 'paused' );
				break;
			case 'duplicate':
				Fltd_Workflows::duplicate( $id );
				self::back( 'workflows', 'duplicated' );
				break;
			case 'delete':
				Fltd_Workflows::delete( $id );
				self::back( 'workflows', 'deleted' );
				break;
		}
		self::back( 'workflows', '' );
	}

	/**
	 * Cancels a waiting run (admin-post).
	 */
	public static function cancel_run() {
		check_admin_referer( 'fltd_cancel_run' );
		self::require_cap();
		$run = isset( $_POST['run'] ) ? absint( $_POST['run'] ) : 0;
		Fltd_Engine::cancel_run( $run );
		self::back( 'queue', 'cancelled' );
	}

	/**
	 * Resubscribes a contact (admin-post).
	 */
	public static function contact_action() {
		check_admin_referer( 'fltd_contact' );
		self::require_cap();
		$id = isset( $_POST['contact'] ) ? absint( $_POST['contact'] ) : 0;
		Fltd_Contacts::resubscribe( $id );
		self::back( 'settings', 'resubscribe' );
	}

	/**
	 * Hides the "More features" link for this user (admin-post).
	 */
	public static function dismiss_more() {
		check_admin_referer( 'fltd_dismiss_more' );
		self::require_cap();
		update_user_meta( get_current_user_id(), 'fltd_more_dismissed', 1 );
		self::back( 'settings', 'settings' );
	}

	/**
	 * Saves settings (admin-post).
	 */
	public static function save_settings() {
		check_admin_referer( 'fltd_save_settings' );
		self::require_cap();
		$in = array();
		foreach ( array( 'abandon_minutes', 'cart_days', 'log_days', 'consent_label', 'brand_color', 'twilio_sid', 'twilio_token', 'twilio_from' ) as $k ) {
			if ( isset( $_POST[ $k ] ) ) {
				$in[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ) );
			}
		}
		$in['footer_text']      = isset( $_POST['footer_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['footer_text'] ) ) : '';
		$in['consent_checkbox'] = ! empty( $_POST['consent_checkbox'] );
		$in['delete_data']      = ! empty( $_POST['delete_data'] );
		$in['powered_by']       = ! empty( $_POST['powered_by'] );
		Fltd_Settings::save( $in );
		if ( ! empty( $_POST['regen_secret'] ) ) {
			update_option( 'fltd_webhook_secret', wp_generate_password( 40, false ), false );
			self::back( 'settings', 'secret' );
		}
		self::back( 'settings', 'settings' );
	}

	/**
	 * AJAX guard.
	 */
	private static function ajax_guard() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'edevrun-customer-lifecycle-automation' ) ), 403 );
		}
	}

	/**
	 * Context for previews: a chosen order or sample data.
	 *
	 * @param int    $order_id Order id (0 = sample).
	 * @param string $trigger  Trigger.
	 * @return array
	 */
	private static function preview_context( $order_id, $trigger ) {
		$ctx = $order_id ? Fltd_Engine::build_context( $trigger, array( 'order_id' => $order_id ) ) : null;
		if ( ! $ctx ) {
			$user = wp_get_current_user();
			$ctx  = array(
				'trigger'    => $trigger,
				'subject'    => Fltd_Catalog::subject( $trigger ),
				'email'      => Fltd_Contacts::norm( $user->user_email ),
				'user_id'    => 0,
				'first_name' => $user->first_name ? $user->first_name : __( 'Alex', 'edevrun-customer-lifecycle-automation' ),
			);
		}
		$ctx['coupon'] = array(
			'code'    => 'SAMPLE-7K2P9QX',
			'amount'  => '10',
			'type'    => 'percent',
			'expires' => time() + 14 * DAY_IN_SECONDS,
		);
		return $ctx;
	}

	/**
	 * Email action from the request.
	 *
	 * @return array
	 */
	private static function posted_email_action() {
		$raw     = isset( $_POST['step'] ) ? json_decode( wp_unslash( $_POST['step'] ), true ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- called only after check_ajax_referer() in the AJAX handlers; sanitized by sanitize_actions().
		$raw     = is_array( $raw ) ? $raw : array();
		$actions = Fltd_Workflows::sanitize_actions( array( array_merge( $raw, array( 'type' => 'email' ) ) ) );
		return $actions[0];
	}

	/**
	 * AJAX: email preview HTML.
	 */
	public static function ajax_preview() {
		check_ajax_referer( 'fltd_editor', 'nonce' );
		self::ajax_guard();
		$order   = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		$trigger = isset( $_POST['trigger'] ) ? sanitize_key( wp_unslash( $_POST['trigger'] ) ) : 'order_created';
		$mkt     = empty( $_POST['transactional'] );
		$mail    = Fltd_Mailer::render( self::posted_email_action(), self::preview_context( $order, $trigger ), $mkt );
		wp_send_json_success( $mail );
	}

	/**
	 * AJAX: test email to the current admin.
	 */
	public static function ajax_send_test() {
		check_ajax_referer( 'fltd_editor', 'nonce' );
		self::ajax_guard();
		$order   = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		$trigger = isset( $_POST['trigger'] ) ? sanitize_key( wp_unslash( $_POST['trigger'] ) ) : 'order_created';
		$to      = wp_get_current_user()->user_email;
		$action  = self::posted_email_action();
		/* translators: %s: subject */
		$action['subject'] = sprintf( __( '[Test] %s', 'edevrun-customer-lifecycle-automation' ), $action['subject'] );
		$ok                = Fltd_Mailer::send( $to, $action, self::preview_context( $order, $trigger ), empty( $_POST['transactional'] ) );
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'The test email could not be sent. Check that your site can send email.', 'edevrun-customer-lifecycle-automation' ) ) );
		}
		wp_send_json_success( array( 'to' => $to ) );
	}

	/**
	 * AJAX: dry run against an order.
	 */
	public static function ajax_dry_run() {
		check_ajax_referer( 'fltd_editor', 'nonce' );
		self::ajax_guard();
		$order = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		$raw   = isset( $_POST['config'] ) ? json_decode( wp_unslash( $_POST['config'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_config().
		$wf    = array(
			'id'     => 0,
			'title'  => '',
			'config' => Fltd_Workflows::sanitize_config( is_array( $raw ) ? $raw : array() ),
		);
		$out   = Fltd_Engine::dry_run( $wf, $order );
		if ( isset( $out['error'] ) ) {
			wp_send_json_error( array( 'message' => $out['error'] ) );
		}
		wp_send_json_success( $out );
	}
}
