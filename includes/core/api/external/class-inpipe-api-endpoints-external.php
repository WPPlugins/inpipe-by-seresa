<?php
/**
 * External UTM API — controller.
 *
 * Registers the four /inpipe/v1/ext/* routes and drives the §2 flow via
 * InPipe_External_Flow_Runner. Extends InPipe_API_Endpoints_Base (house base);
 * auth/rate limiting are this layer's own (NOT the base's transient limiter).
 *
 * Also: registers the cache-bust hook for the UTM-Processing toggle (§16.2),
 * the soft-delete schema guard, and suppresses CORS on this namespace (§3).
 *
 * @package InPipe
 * @subpackage Core\API\External
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The external UTM API controller.
 */
class InPipe_API_Endpoints_External extends InPipe_API_Endpoints_Base {

	const NAMESPACE = 'inpipe/v1';
	const ROUTE_PREFIX = 'ext';

	/**
	 * Flow runner.
	 *
	 * @var InPipe_External_Flow_Runner
	 */
	private InPipe_External_Flow_Runner $flow;

	/**
	 * Settings store.
	 *
	 * @var InPipe_External_Settings
	 */
	private InPipe_External_Settings $settings;

	/**
	 * Constructor — load the subtree, build the graph, register lifecycle hooks.
	 */
	public function __construct() {
		$this->require_subtree();
		$this->settings = new InPipe_External_Settings();
		$this->flow     = $this->build_flow();

		// Cache-bust the UTM-Processing gate when the toggle flips (§16.2, zero core edits).
		add_action( 'inpipe_setting_updated', array( $this, 'on_setting_updated' ), 10, 2 );
	}

	/**
	 * Register the four external routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$base = self::ROUTE_PREFIX;

		// NOTE: `__return_true` is intentional on every route below. This is a
		// server-to-server API with no cookie/capability model; authentication
		// (constant-time key verification, IP ban, uniform 401) is enforced
		// inside InPipe_External_Flow_Runner::run() — §2 step 1, see the
		// authenticator. The REST permission layer is deliberately a pass-through
		// so the flow can own the full 401/423/429 envelope. Do NOT "harden" this
		// to a capability check; there is no logged-in user on these calls.
		register_rest_route(
			self::NAMESPACE,
			'/' . $base . '/utm-generate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'route_write' ),
				'permission_callback' => '__return_true', // Auth enforced in flow runner (see note above).
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/' . $base . '/utm-list',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'route_list' ),
				'permission_callback' => '__return_true', // Auth enforced in flow runner (see note above).
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/' . $base . '/utm-delete',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'route_delete' ),
				'permission_callback' => '__return_true', // Auth enforced in flow runner (see note above).
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/' . $base . '/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'route_status' ),
				'permission_callback' => '__return_true', // Auth enforced in flow runner (see note above).
			)
		);

		// Admin settings routes (cookie + nonce + manage_options) that drive the Vue panel.
		( new InPipe_External_Admin_Controller( $this->settings ) )->register_routes();

		// Suppress permissive CORS on this server-to-server namespace (§3).
		add_filter( 'rest_pre_serve_request', array( $this, 'suppress_cors' ), 11, 4 );
	}

	/** Route callbacks — thin delegations to the flow runner. */

	public function route_write( $request ) {
		return $this->flow->run( 'write', $request );
	}
	public function route_list( $request ) {
		return $this->flow->run( 'read', $request );
	}
	public function route_delete( $request ) {
		return $this->flow->run( 'delete', $request );
	}
	public function route_status( $request ) {
		return $this->flow->run( 'status', $request );
	}

	/**
	 * Bust the UTM-Processing gate cache when its toggle is saved (§16.2).
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value New value.
	 * @return void
	 */
	public function on_setting_updated( $key, $value ) {
		if ( 'utm_processing_enabled' === $key ) {
			wp_cache_delete( 'inpipe_utm_enabled', 'inpipe_core' );
		}
	}

	/**
	 * Remove echoed CORS headers for our namespace (no legitimate browser caller).
	 *
	 * @param bool             $served  Whether already served.
	 * @param WP_HTTP_Response $result  Response.
	 * @param WP_REST_Request  $request Request.
	 * @param WP_REST_Server   $server  Server.
	 * @return bool
	 */
	public function suppress_cors( $served, $result, $request, $server ) {
		if ( ! headers_sent()
			&& is_object( $request ) && method_exists( $request, 'get_route' )
			&& 0 === strpos( (string) $request->get_route(), '/' . self::NAMESPACE . '/' . self::ROUTE_PREFIX )
		) {
			header_remove( 'Access-Control-Allow-Origin' );
			header_remove( 'Access-Control-Allow-Credentials' );
		}
		return $served;
	}

	/**
	 * Build the fully-wired flow runner.
	 *
	 * @return InPipe_External_Flow_Runner
	 */
	private function build_flow() {
		$s             = $this->settings;
		$record_store  = new InPipe_External_Record_Store();
		$read_adapter  = new InPipe_External_Read_Adapter();
		$storage_cap   = new InPipe_External_Storage_Cap( $s );
		$validator     = new InPipe_External_Request_Validator( new InPipe_External_Domain_Guard() );
		$rate_limiter  = new InPipe_External_Rate_Limiter( $s );
		$write_adapter = new InPipe_External_Write_Adapter( InPipe_UTM_Decoder::get_instance(), $record_store, $read_adapter );

		$handlers = array(
			'write'  => new InPipe_External_Write_Handler( $validator, $write_adapter, $storage_cap ),
			'read'   => new InPipe_External_List_Handler( $read_adapter ),
			'delete' => new InPipe_External_Delete_Handler( $validator, $record_store ),
			'status' => new InPipe_External_Status_Handler( $s, $rate_limiter, $storage_cap ),
		);

		return new InPipe_External_Flow_Runner(
			new InPipe_External_Transport_Gate( $s ),
			new InPipe_External_Authenticator( $s ),
			new InPipe_External_Gatekeeper( $s ),
			$rate_limiter,
			new InPipe_External_IP_Hasher( $s ),
			new InPipe_External_IP_Throttle(),
			new InPipe_External_Request_Logger(),
			new InPipe_External_Response_Factory(),
			$handlers
		);
	}

	/**
	 * Require every external class (WP-style manual loading, no PSR-4).
	 *
	 * @return void
	 */
	private function require_subtree() {
		$dir = __DIR__;
		$files = array(
			'/validation/inpipe-external-field-caps.php',
			'/validation/class-inpipe-external-sanitizer.php',
			'/validation/class-inpipe-external-domain-guard.php',
			'/validation/class-inpipe-external-request-validator.php',
			'/class-inpipe-external-settings.php',
			'/class-inpipe-external-request-logger.php',
			'/class-inpipe-external-admin-controller.php',
			'/storage/class-inpipe-external-storage-cap.php',
			'/storage/class-inpipe-external-record-store.php',
			'/adapter/class-inpipe-external-read-adapter.php',
			'/adapter/class-inpipe-external-write-adapter.php',
			'/flow/class-inpipe-external-response-factory.php',
			'/flow/class-inpipe-external-authenticator.php',
			'/flow/class-inpipe-external-gatekeeper.php',
			'/flow/class-inpipe-external-transport-gate.php',
			'/flow/class-inpipe-external-flow-runner.php',
			'/ratelimit/class-inpipe-external-ip-hasher.php',
			'/ratelimit/class-inpipe-external-rate-limiter.php',
			'/ratelimit/class-inpipe-external-ip-throttle.php',
			'/handlers/class-inpipe-external-status-handler.php',
			'/handlers/class-inpipe-external-delete-handler.php',
			'/handlers/class-inpipe-external-write-handler.php',
			'/handlers/class-inpipe-external-list-handler.php',
		);
		foreach ( $files as $file ) {
			if ( file_exists( $dir . $file ) ) {
				require_once $dir . $file;
				continue;
			}
			// A missing class file means a botched deploy; surface it loudly here
			// instead of letting build_flow() fatal with an opaque "class not found".
			if ( function_exists( '_doing_it_wrong' ) ) {
				_doing_it_wrong(
					__METHOD__,
					esc_html(
						sprintf(
							/* translators: %s: expected external class file path. */
							__( 'Missing external API class file: %s', 'inpipe-by-seresa' ),
							$file
						)
					),
					'1.1.2'
				);
			}
		}
	}
}
