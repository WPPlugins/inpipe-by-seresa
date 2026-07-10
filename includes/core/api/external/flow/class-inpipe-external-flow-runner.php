<?php
/**
 * External UTM API — flow runner (drives §2 steps 0→8).
 *
 * Pure orchestration, decoupled from WP route registration so it is unit
 * testable: global ceiling → transport (401) → IP ban (401) → auth (401, with
 * hostile-IP penalty) → gate 1.5–4 (423/403) → rate limit (429) → handler →
 * envelope. Everything above the auth boundary returns an identical 401.
 *
 * @package InPipe
 * @subpackage Core\API\External\Flow
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orchestrates a single external request end to end.
 */
class InPipe_External_Flow_Runner {

	/** Operations whose rate-limit budget is the Read budget. */
	const array READ_LIMIT_OPS = array( 'read', 'status' );

	/**
	 * Constructor.
	 *
	 * @param InPipe_External_Transport_Gate   $transport     Transport gate.
	 * @param InPipe_External_Authenticator    $authenticator Authenticator.
	 * @param InPipe_External_Gatekeeper       $gatekeeper    Gatekeeper.
	 * @param InPipe_External_Rate_Limiter     $rate_limiter  Rate limiter.
	 * @param InPipe_External_IP_Hasher        $ip_hasher     IP hasher.
	 * @param InPipe_External_IP_Throttle      $ip_throttle   IP throttle.
	 * @param InPipe_External_Request_Logger   $logger        Logger.
	 * @param InPipe_External_Response_Factory $responses     Response factory.
	 * @param array<string,object>             $handlers      Operation => handler (each exposes handle($request, $scope)).
	 */
	public function __construct(
		private InPipe_External_Transport_Gate $transport,
		private InPipe_External_Authenticator $authenticator,
		private InPipe_External_Gatekeeper $gatekeeper,
		private InPipe_External_Rate_Limiter $rate_limiter,
		private InPipe_External_IP_Hasher $ip_hasher,
		private InPipe_External_IP_Throttle $ip_throttle,
		private InPipe_External_Request_Logger $logger,
		private InPipe_External_Response_Factory $responses,
		private array $handlers
	) {}

	/**
	 * Run the flow for an operation.
	 *
	 * @param string          $operation 'read' | 'write' | 'delete' | 'status'.
	 * @param WP_REST_Request $request   Request.
	 * @return WP_REST_Response
	 */
	public function run( $operation, $request ) {
		$ip_hash  = $this->ip_hasher->hashed_client_ip();
		$endpoint = $this->endpoint_for( $operation );

		// Site-wide ceiling (cheap DoS floor).
		if ( ! $this->ip_throttle->under_global_ceiling() ) {
			return $this->fail( 'rate_limit', 'Rate limit exceeded', 429, $endpoint, 'strict', $ip_hash, null, array( 'Retry-After' => '60' ) );
		}

		// Step 0 — secure transport. Uniform 401.
		if ( ! $this->transport->is_secure() ) {
			return $this->unauthorized( $endpoint, 'strict', $ip_hash );
		}

		// Pre-auth: a banned IP gets the same uniform 401.
		if ( $this->ip_throttle->is_banned( $ip_hash ) ) {
			return $this->unauthorized( $endpoint, 'strict', $ip_hash );
		}

		// Step 1 — key auth + triage.
		$key  = (string) $request->get_header( 'X-InPipe-Key' );
		$auth = $this->authenticator->authenticate( $key );
		if ( empty( $auth['authenticated'] ) ) {
			$this->ip_throttle->register_failure( $ip_hash, $auth['bucket'] );
			return $this->unauthorized( $endpoint, $auth['bucket'], $ip_hash );
		}
		$scope = $auth['scope'];

		// A proven key clears this IP's accumulated auth-failure counter, so a
		// legitimate caller who fat-fingered the key a couple of times then
		// succeeded is not pushed toward a hostile-IP ban by stale failures.
		$this->ip_throttle->clear_failures( $ip_hash );

		// Steps 1.5–4 — parent gate, master/endpoint toggle, scope.
		$gate = $this->gatekeeper->check( $operation, $scope );
		if ( null !== $gate ) {
			return $this->fail( $gate['code'], $gate['message'], $gate['status'], $endpoint, 'ok', $ip_hash, $scope );
		}

		// Step 5 — rate limit.
		$limit_op = in_array( $operation, self::READ_LIMIT_OPS, true ) ? 'read' : $operation;
		$rl       = $this->rate_limiter->check( $limit_op, $scope );
		if ( empty( $rl['allowed'] ) ) {
			return $this->fail( 'rate_limit', 'Rate limit exceeded', 429, $endpoint, 'ok', $ip_hash, $scope, array( 'Retry-After' => (string) $rl['retry_after'] ) );
		}

		// Steps 6–7 — handler (validation + processing).
		if ( ! isset( $this->handlers[ $operation ] ) ) {
			return $this->fail( 'unsupported', 'Unsupported operation', 400, $endpoint, 'ok', $ip_hash, $scope );
		}
		$handler = $this->handlers[ $operation ];
		$result  = $handler->handle( $request, $scope );

		// Step 8 — envelope.
		$status = ! empty( $result['ok'] )
			? ( isset( $result['status'] ) ? $result['status'] : 200 )
			: ( isset( $result['error']['status'] ) ? $result['error']['status'] : 400 );
		$code   = isset( $result['data']['code'] ) ? $result['data']['code'] : null;

		$this->logger->log(
			array(
				'endpoint' => $endpoint,
				'method'   => $request->get_method(),
				'status'   => $status,
				'bucket'   => 'ok',
				'ip_hash'  => $ip_hash,
				'scope'    => $scope,
				'code'     => $code,
			)
		);

		return $this->responses->from_result( $result, $status );
	}

	/**
	 * Uniform 401.
	 *
	 * @param string $endpoint Endpoint.
	 * @param string $bucket   Threat bucket.
	 * @param string $ip_hash  Hashed IP.
	 * @return WP_REST_Response
	 */
	private function unauthorized( $endpoint, $bucket, $ip_hash ) {
		return $this->fail( 'unauthorized', 'Unauthorized', 401, $endpoint, $bucket, $ip_hash, null );
	}

	/**
	 * Build + log an error response.
	 *
	 * @param string      $code     Error code.
	 * @param string      $message  Message.
	 * @param int         $status   HTTP status.
	 * @param string      $endpoint Endpoint.
	 * @param string      $bucket   Threat bucket.
	 * @param string      $ip_hash  Hashed IP.
	 * @param string|null $scope    Scope, if known.
	 * @param array       $headers  Extra headers.
	 * @return WP_REST_Response
	 */
	private function fail( $code, $message, $status, $endpoint, $bucket, $ip_hash, $scope, array $headers = array() ) {
		$this->logger->log(
			array(
				'endpoint' => $endpoint,
				'status'   => $status,
				'bucket'   => $bucket,
				'ip_hash'  => $ip_hash,
				'scope'    => $scope,
			)
		);
		return $this->responses->error( $code, $message, $status, $headers );
	}

	/**
	 * Endpoint path for an operation (logging only).
	 *
	 * @param string $operation Operation.
	 * @return string
	 */
	private function endpoint_for( $operation ) {
		$map = array(
			'read'   => '/inpipe/v1/ext/utm-list',
			'write'  => '/inpipe/v1/ext/utm-generate',
			'delete' => '/inpipe/v1/ext/utm-delete',
			'status' => '/inpipe/v1/ext/status',
		);
		return isset( $map[ $operation ] ) ? $map[ $operation ] : '/inpipe/v1/ext';
	}
}
