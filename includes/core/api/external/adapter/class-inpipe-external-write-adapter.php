<?php
/**
 * External UTM API — write adapter.
 *
 * Owns the flat->nested translation over InPipe_UTM_Decoder::save_utm_url(),
 * plus the URL assembly the browser normally does (ported from generateUrls()/
 * generateCodedUrl()). It does NOT add a second code generator — it mints codes
 * through the decoder's public generate_unique_code() wrapper.
 *
 * Create: mint code -> build full/coded URLs -> nested shape (codedUrl carries
 * the minted code) -> save -> re-fetch -> Read_Adapter envelope.
 *
 * Update: merge-via-prefetch — fetch the row, overlay only caller-provided
 * fields, send the COMPLETE set (so an omitted field is never silently nulled),
 * preserve the existing coded_url, rebuild full_url, then save -> re-fetch.
 *
 * @package InPipe
 * @subpackage Core\API\External\Adapter
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Flat write input -> core save -> flat envelope.
 */
class InPipe_External_Write_Adapter {

	/** Map of nested `params` key => flat/column key. */
	const array PARAM_MAP = array(
		'source'   => 'utm_source',
		'medium'   => 'utm_medium',
		'campaign' => 'utm_campaign',
		'term'     => 'utm_term',
		'content'  => 'utm_content',
		'id'       => 'utm_id',
	);

	/**
	 * Constructor.
	 *
	 * @param object                       $decoder      Decoder exposing generate_unique_code()/save_utm_url().
	 * @param InPipe_External_Record_Store $record_store Correct CHAR(5) by-id reader.
	 * @param InPipe_External_Read_Adapter $read_adapter Record -> envelope builder.
	 */
	public function __construct(
		private readonly object $decoder,
		private readonly InPipe_External_Record_Store $record_store,
		private readonly InPipe_External_Read_Adapter $read_adapter
	) {}

	/**
	 * Create a new record from validated flat input.
	 *
	 * @param array<string,mixed> $v Validated fields (base_url, utm_*, custom_params).
	 * @return array Result envelope (ok/data or error).
	 */
	public function create( array $v ) {
		$is_custom = ! empty( $v['custom'] ) && isset( $v['custom_key'] );

		$code     = (string) $this->decoder->generate_unique_code();
		$params   = $this->extract_params( $v );
		$custom   = isset( $v['custom_params'] ) ? $v['custom_params'] : array();
		$base_url = $this->strip_query( isset( $v['base_url'] ) ? (string) $v['base_url'] : '' );

		if ( $is_custom ) {
			$custom_key = (string) $v['custom_key'];

			// Reserve the key up front so the distinct-key cap is enforced cheaply at
			// the door (no value generation / save happens for a key that can't fit).
			// Track whether WE added it so we can roll the reservation back on any
			// failure below — otherwise a failed create would permanently leak a cap
			// slot that GC (delete-time only) can never reclaim.
			$key_was_new = ! in_array( $custom_key, InPipe_UTM_Decoder::get_custom_keys(), true );

			if ( ! InPipe_UTM_Decoder::register_custom_key( $custom_key ) ) {
				return array(
					'ok'    => false,
					'error' => array(
						'code'    => 'custom_key_limit',
						'message' => 'Custom key limit reached',
						'status'  => 422,
						'detail'  => 'distinct custom key cap (' . INPIPE_CUSTOM_KEY_DISTINCT_CAP . ') exceeded',
					),
				);
			}

			$coded_value = $this->decoder->generate_custom_value( $custom_key );
			if ( is_wp_error( $coded_value ) ) {
				if ( $key_was_new ) {
					InPipe_UTM_Decoder::unregister_custom_key( $custom_key );
				}
				return array(
					'ok'    => false,
					'error' => array(
						'code'    => 'value_generation_failed',
						'message' => 'Failed to generate unique value',
						'status'  => 500,
						'detail'  => $coded_value->get_error_message(),
					),
				);
			}

			$nested = array(
				'params'       => $params,
				'customParams' => $custom,
				'fullUrl'      => $this->build_full_url( $base_url, $params, $custom ),
				'codedUrl'     => $this->build_custom_coded_url( $base_url, $custom_key, $coded_value ),
				'actor'        => 'API',
				'custom_key'   => $custom_key,
				'coded_value'  => $coded_value,
			);

			$result = $this->persist_and_envelope( $nested, $code );

			// Roll back the reservation if the save failed, so only successfully
			// persisted custom keys ever occupy a cap slot.
			if ( empty( $result['ok'] ) && $key_was_new ) {
				InPipe_UTM_Decoder::unregister_custom_key( $custom_key );
			}

			return $result;
		}

		$nested = array(
			'params'       => $params,
			'customParams' => $custom,
			'fullUrl'      => $this->build_full_url( $base_url, $params, $custom ),
			'codedUrl'     => $this->build_coded_url( $base_url, $code ),
			'actor'        => 'API',
		);

		return $this->persist_and_envelope( $nested, $code );
	}

	/**
	 * Update an existing record (merge-via-prefetch).
	 *
	 * @param array<string,mixed> $v Validated fields including `code`.
	 * @return array Result envelope (ok/data, or 404 not_found).
	 */
	public function update( array $v ) {
		$code     = (string) $v['code'];
		$existing = $this->record_store->get_by_code( $code );
		if ( null === $existing ) {
			return $this->not_found();
		}

		$params = $this->merge_params( $v, $existing );
		$custom = array_key_exists( 'custom_params', $v )
			? $v['custom_params']
			: $this->read_adapter->custom_params( $existing );

		$base_url  = isset( $v['base_url'] ) ? $this->strip_query( (string) $v['base_url'] ) : $this->base_from_url( $existing );
		$coded_url = isset( $existing['coded_url'] ) && null !== $existing['coded_url']
			? (string) $existing['coded_url']
			: $this->build_coded_url( $base_url, $code );

		$nested = array(
			'id'           => $code, // force the update branch on the correct CHAR(5) id.
			'params'       => $params,
			'customParams' => $custom,
			'fullUrl'      => $this->build_full_url( $base_url, $params, $custom ),
			'codedUrl'     => $coded_url,
			'actor'        => 'API', // attribute external-API edits as "API".
		);

		// Carry a custom record's identity through the update (unchanged) so save_utm_url
		// keeps the columns intact AND busts the correct decode cache key (custom records
		// cache under custom_key+coded_value, not the id).
		if ( isset( $existing['custom_key'] ) && '' !== (string) $existing['custom_key'] ) {
			$nested['custom_key']  = (string) $existing['custom_key'];
			$nested['coded_value'] = isset( $existing['coded_value'] ) ? (string) $existing['coded_value'] : '';
		}

		// save_utm_url() decides insert-vs-update from a cached existence check
		// (inpipe_utm_exists_<id>, 1h TTL) that it sets to "false" on create and
		// never invalidates. Without busting it, a create-then-update of the same
		// code re-INSERTs and hits a duplicate-PK error. We know the row exists
		// (prefetched above), so clear the stale key to force the UPDATE branch.
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'inpipe_utm_exists_' . $code, 'inpipe_utm_checks' );
		}

		return $this->persist_and_envelope( $nested, $code );
	}

	/**
	 * Save the nested payload, re-fetch the row, and build the envelope.
	 *
	 * @param array  $nested Nested save_utm_url() payload.
	 * @param string $code   Expected short code.
	 * @return array
	 */
	private function persist_and_envelope( array $nested, $code ) {
		$result = $this->decoder->save_utm_url( $nested );
		if ( empty( $result['success'] ) ) {
			return array(
				'ok'    => false,
				'error' => array(
					'code'    => 'invalid_request',
					'message' => 'Invalid request',
					'status'  => 400,
					'detail'  => isset( $result['message'] ) ? $result['message'] : 'save failed',
				),
			);
		}

		$saved_code = isset( $result['utm_id'] ) ? (string) $result['utm_id'] : $code;

		$row = $this->record_store->get_by_code( $saved_code );
		if ( null === $row ) {
			return array(
				'ok'    => false,
				'error' => array(
					'code'    => 'invalid_request',
					'message' => 'Invalid request',
					'status'  => 500,
					'detail'  => 'row vanished after save',
				),
			);
		}

		return array(
			'ok'   => true,
			'data' => $this->read_adapter->to_envelope( $row ),
		);
	}

	/**
	 * Build the nested `params` from flat create input (unprefixed keys).
	 *
	 * @param array $v Validated input.
	 * @return array<string,string>
	 */
	private function extract_params( array $v ) {
		$params = array();
		foreach ( self::PARAM_MAP as $short => $col ) {
			$params[ $short ] = isset( $v[ $col ] ) ? (string) $v[ $col ] : '';
		}
		return $params;
	}

	/**
	 * Merge caller-provided standard fields over the existing row.
	 *
	 * @param array $v        Validated input.
	 * @param array $existing Existing DB row.
	 * @return array<string,string>
	 */
	private function merge_params( array $v, array $existing ) {
		$params = array();
		foreach ( self::PARAM_MAP as $short => $col ) {
			if ( array_key_exists( $col, $v ) ) {
				$params[ $short ] = (string) $v[ $col ];
			} else {
				$params[ $short ] = isset( $existing[ $col ] ) && null !== $existing[ $col ] ? (string) $existing[ $col ] : '';
			}
		}
		return $params;
	}

	/**
	 * Build the human full_url from params + custom pairs.
	 *
	 * Values are already sanitized to a URL-safe charset, so they are appended
	 * verbatim (no double-encoding of the space->'+' substitution).
	 *
	 * @param string $base_url Base URL.
	 * @param array  $params   Nested params (unprefixed).
	 * @param array  $custom   custom_params [{key,value}].
	 * @return string
	 */
	private function build_full_url( $base_url, array $params, array $custom ) {
		$pairs = array();
		foreach ( self::PARAM_MAP as $short => $col ) {
			if ( '' !== $params[ $short ] ) {
				$pairs[] = $col . '=' . $params[ $short ];
			}
		}
		foreach ( $custom as $p ) {
			if ( isset( $p['key'] ) && '' !== $p['key'] ) {
				$pairs[] = $p['key'] . '=' . ( isset( $p['value'] ) ? $p['value'] : '' );
			}
		}
		return empty( $pairs ) ? $base_url : $base_url . '?' . implode( '&', $pairs );
	}

	/**
	 * Build the coded_url: base + '?' + code + '=' + random 8 digits (decoration).
	 *
	 * @param string $base_url Base URL.
	 * @param string $code     5-char short code.
	 * @return string
	 */
	private function build_coded_url( $base_url, $code ) {
		return $base_url . '?' . $code . '=' . random_int( 10000000, 99999999 );
	}

	/**
	 * Build the coded_url for a custom-key record: base + '?' + key + '=' + value.
	 *
	 * @since 2.1.0
	 * @param string $base_url    Base URL.
	 * @param string $custom_key  Lowercased custom key name.
	 * @param string $coded_value 6-char uppercase generated value.
	 * @return string
	 */
	private function build_custom_coded_url( $base_url, $custom_key, $coded_value ) {
		return $base_url . '?' . $custom_key . '=' . $coded_value;
	}

	/**
	 * Derive a base URL (strip query) from an existing row's stored URLs.
	 *
	 * @param array $existing Existing row.
	 * @return string
	 */
	private function base_from_url( array $existing ) {
		$url = '';
		if ( isset( $existing['full_url'] ) && null !== $existing['full_url'] ) {
			$url = (string) $existing['full_url'];
		} elseif ( isset( $existing['coded_url'] ) && null !== $existing['coded_url'] ) {
			$url = (string) $existing['coded_url'];
		}
		return $this->strip_query( $url );
	}

	/**
	 * Strip any existing query string so URL assembly never produces a
	 * double-`?`. The upstream validator escapes base_url but does not
	 * canonicalize away a query, so the adapter normalizes defensively.
	 *
	 * @param string $url URL that may carry a query string.
	 * @return string URL up to (excluding) the first `?`.
	 */
	private function strip_query( $url ) {
		$q = strpos( $url, '?' );
		return false === $q ? $url : substr( $url, 0, $q );
	}

	/**
	 * 404 not_found result.
	 *
	 * @return array
	 */
	private function not_found() {
		return array(
			'ok'    => false,
			'error' => array(
				'code'    => 'not_found',
				'message' => 'Not found',
				'status'  => 404,
			),
		);
	}
}
