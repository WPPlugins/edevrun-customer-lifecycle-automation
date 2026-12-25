<?php
/**
 * AI assistants: Lifecycle Automation abilities for the WordPress Abilities API (WordPress 6.9+).
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers list-workflows, get-workflow-stats and set-workflow-active. Each one reuses the admin's own service code.
 */
class Fltd_Abilities {

	const CAP = 'manage_woocommerce';

	/**
	 * Hooks (only when the Abilities API exists; older WordPress keeps working without it).
	 */
	public static function init() {
		if ( ! function_exists( 'wp_register_ability' ) || ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Category = plugin slug.
	 */
	public static function register_category() {
		wp_register_ability_category(
			'edevrun-customer-lifecycle-automation',
			array(
				'label'       => __( 'eDevRun Customer Lifecycle Automation', 'edevrun-customer-lifecycle-automation' ),
				'description' => __( 'Follow-up email workflows, abandoned cart recovery and their results in this WooCommerce shop.', 'edevrun-customer-lifecycle-automation' ),
			)
		);
	}

	/**
	 * Only shop managers.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::CAP ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's shop manager capability.
	}

	/**
	 * Common args: permission, exposure and (WordPress 7.2+) required capabilities.
	 *
	 * @param array $args        Ability args.
	 * @param array $annotations Annotations.
	 * @return array
	 */
	private static function args( $args, $annotations ) {
		$args['category']            = 'edevrun-customer-lifecycle-automation';
		$args['permission_callback'] = array( __CLASS__, 'can_manage' );
		$args['meta']                = array(
			'annotations'  => $annotations,
			'public'       => true,
			'show_in_rest' => true,
		);
		if ( version_compare( get_bloginfo( 'version' ), '7.2', '>=' ) ) {
			$args['required_capabilities'] = array( self::CAP );
		}
		return $args;
	}

	/**
	 * Workflow shape shared by the schemas.
	 *
	 * @return array
	 */
	private static function workflow_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'            => array( 'type' => 'integer' ),
				'title'         => array( 'type' => 'string' ),
				'status'        => array(
					'type' => 'string',
					'enum' => array( 'active', 'paused' ),
				),
				'trigger'       => array( 'type' => 'string' ),
				'trigger_label' => array( 'type' => 'string' ),
				'steps'         => array( 'type' => 'integer' ),
				'runs'          => array( 'type' => 'integer' ),
				'last_run'      => array( 'type' => array( 'string', 'null' ) ),
				'recipe'        => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * Registers the abilities.
	 */
	public static function register() {
		wp_register_ability(
			'edevrun-customer-lifecycle-automation/list-workflows',
			self::args(
				array(
					'label'            => __( 'List Lifecycle Automation workflows', 'edevrun-customer-lifecycle-automation' ),
					'description'      => __( 'Lists the automation workflows in this shop: id, name, on/off status, the event that starts it, number of steps, how many times it ran and when it last ran. Use it to answer "which follow-ups are running?" or to find a workflow id before changing it. Read-only.', 'edevrun-customer-lifecycle-automation' ),
					'input_schema'     => array(
						'type'                 => 'object',
						'default'              => array( 'status' => 'all' ),
						'properties'           => array(
							'status' => array(
								'type'        => 'string',
								'enum'        => array( 'all', 'active', 'paused' ),
								'default'     => 'all',
								'description' => __( 'Only workflows that are switched on (active), switched off (paused), or all.', 'edevrun-customer-lifecycle-automation' ),
							),
						),
						'additionalProperties' => false,
					),
					'output_schema'    => array(
						'type'  => 'array',
						'items' => self::workflow_schema(),
					),
					'execute_callback' => array( __CLASS__, 'list_workflows' ),
				),
				array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				)
			)
		);

		wp_register_ability(
			'edevrun-customer-lifecycle-automation/get-workflow-stats',
			self::args(
				array(
					'label'            => __( 'Get Lifecycle Automation results', 'edevrun-customer-lifecycle-automation' ),
					'description'      => __( 'Returns the results Lifecycle Automation brought in a period: emails sent, carts abandoned, carts recovered and the revenue of those recovered orders, webhook failures, and workflows switched on. Pass workflow_id to get the numbers of one workflow instead (runs started, steps still waiting, emails sent). Read-only; contains no customer personal data.', 'edevrun-customer-lifecycle-automation' ),
					'input_schema'     => array(
						'type'                 => 'object',
						'default'              => array( 'days' => 30 ),
						'properties'           => array(
							'days'        => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'maximum'     => 365,
								'default'     => 30,
								'description' => __( 'Length of the period in days, counting back from now.', 'edevrun-customer-lifecycle-automation' ),
							),
							'workflow_id' => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => __( 'Optional. One workflow id from list-workflows.', 'edevrun-customer-lifecycle-automation' ),
							),
						),
						'additionalProperties' => false,
					),
					'output_schema'    => array(
						'type'       => 'object',
						'properties' => array(
							'days'              => array( 'type' => 'integer' ),
							'currency'          => array( 'type' => 'string' ),
							'emails_sent'       => array( 'type' => 'integer' ),
							'carts_abandoned'   => array( 'type' => 'integer' ),
							'carts_recovered'   => array( 'type' => 'integer' ),
							'recovered_revenue' => array( 'type' => 'number' ),
							'webhook_failures'  => array( 'type' => 'integer' ),
							'workflows_on'      => array( 'type' => 'integer' ),
							'workflow'          => self::workflow_schema(),
							'runs_started'      => array( 'type' => 'integer' ),
							'steps_waiting'     => array( 'type' => 'integer' ),
						),
					),
					'execute_callback' => array( __CLASS__, 'get_stats' ),
				),
				array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				)
			)
		);

		wp_register_ability(
			'edevrun-customer-lifecycle-automation/set-workflow-active',
			self::args(
				array(
					'label'            => __( 'Switch a Lifecycle Automation workflow on or off', 'edevrun-customer-lifecycle-automation' ),
					'description'      => __( 'Switches one workflow on (active: it reacts to new events from now on) or off (paused: it ignores new events; steps already waiting still go out). Same action as the switch in the Workflows list. Does not delete anything. Get the id from list-workflows first.', 'edevrun-customer-lifecycle-automation' ),
					'input_schema'     => array(
						'type'                 => 'object',
						'required'             => array( 'workflow_id', 'active' ),
						'properties'           => array(
							'workflow_id' => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => __( 'Workflow id from list-workflows.', 'edevrun-customer-lifecycle-automation' ),
							),
							'active'      => array(
								'type'        => 'boolean',
								'description' => __( 'true to switch the workflow on, false to pause it.', 'edevrun-customer-lifecycle-automation' ),
							),
						),
						'additionalProperties' => false,
					),
					'output_schema'    => self::workflow_schema(),
					'execute_callback' => array( __CLASS__, 'set_active' ),
				),
				array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => true,
				)
			)
		);
	}

	/**
	 * Workflow as ability output.
	 *
	 * @param array $wf Workflow.
	 * @return array
	 */
	private static function shape( $wf ) {
		$triggers = Fltd_Catalog::triggers();
		return array(
			'id'            => (int) $wf['id'],
			'title'         => (string) $wf['title'],
			'status'        => 'active' === $wf['status'] ? 'active' : 'paused',
			'trigger'       => (string) $wf['trigger_type'],
			'trigger_label' => (string) ( $triggers[ $wf['trigger_type'] ][0] ?? $wf['trigger_type'] ),
			'steps'         => count( $wf['config']['actions'] ),
			'runs'          => (int) $wf['runs'],
			'last_run'      => $wf['last_run'] ? gmdate( 'c', strtotime( $wf['last_run'] . ' UTC' ) ) : null,
			'recipe'        => (string) ( $wf['config']['recipe'] ?? '' ),
		);
	}

	/**
	 * Lists workflows.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function list_workflows( $input = array() ) {
		$status = is_array( $input ) && isset( $input['status'] ) ? $input['status'] : 'all';
		$out    = array();
		foreach ( Fltd_Workflows::all() as $wf ) {
			if ( 'all' === $status || $status === $wf['status'] ) {
				$out[] = self::shape( $wf );
			}
		}
		return $out;
	}

	/**
	 * Results, shop-wide or for one workflow.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function get_stats( $input = array() ) {
		$days = is_array( $input ) && isset( $input['days'] ) ? (int) $input['days'] : 30;
		if ( ! empty( $input['workflow_id'] ) ) {
			$wf = Fltd_Workflows::get( (int) $input['workflow_id'] );
			if ( ! $wf ) {
				return new WP_Error( 'fltd_not_found', __( 'There is no workflow with that id.', 'edevrun-customer-lifecycle-automation' ), array( 'status' => 404 ) );
			}
			$since = Fltd_Db::now( - DAY_IN_SECONDS * $days );
			return array(
				'days'          => $days,
				'workflow'      => self::shape( $wf ),
				'runs_started'  => (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE workflow_id = %d AND created >= %s', Fltd_Db::table( 'runs' ), (int) $wf['id'], $since ) ),
				'steps_waiting' => (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE workflow_id = %d AND status = %s', Fltd_Db::table( 'runs' ), (int) $wf['id'], 'waiting' ) ),
				'emails_sent'   => (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE workflow_id = %d AND kind = %s AND outcome = %s AND created >= %s', Fltd_Db::table( 'logs' ), (int) $wf['id'], 'email', 'ok', $since ) ),
			);
		}
		$s = Fltd_Admin::stats( $days );
		return array(
			'days'              => $days,
			'currency'          => get_woocommerce_currency(),
			'emails_sent'       => (int) $s['emails'],
			'carts_abandoned'   => (int) $s['abandoned'],
			'carts_recovered'   => (int) $s['recovered'],
			'recovered_revenue' => (float) $s['revenue'],
			'webhook_failures'  => (int) $s['failures'],
			'workflows_on'      => (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Fltd_Db::table( 'workflows' ), 'active' ) ),
		);
	}

	/**
	 * Switches a workflow on or off.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function set_active( $input ) {
		$wf = Fltd_Workflows::get( (int) ( $input['workflow_id'] ?? 0 ) );
		if ( ! $wf ) {
			return new WP_Error( 'fltd_not_found', __( 'There is no workflow with that id.', 'edevrun-customer-lifecycle-automation' ), array( 'status' => 404 ) );
		}
		Fltd_Workflows::set_status( (int) $wf['id'], ! empty( $input['active'] ) ? 'active' : 'paused' );
		return self::shape( Fltd_Workflows::get( (int) $wf['id'] ) );
	}
}
