<?php
/**
 * External UTM API — read adapter.
 *
 * Turns a `wp_inpipe_utm_codes` row (nested 3-pair custom columns, session-tz
 * timestamps) into the flat §11 envelope: `code`, urls, the six utm_* fields,
 * a reassembled `custom_params[]`, and UTC ISO-8601 timestamps.
 *
 * Pure transformation — no DB, no side effects.
 *
 * @package InPipe
 * @subpackage Core\API\External\Adapter
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Record -> flat envelope.
 */
class InPipe_External_Read_Adapter {

	/**
	 * Build the flat record envelope from a DB row.
	 *
	 * For custom-key records, the envelope additionally carries `custom_key` and
	 * `coded_value`; these two keys are OMITTED for default (auto-coded) records, so
	 * a record's envelope has one of two shapes depending on whether it is a
	 * custom-key record. Consumers must treat those two fields as optional.
	 *
	 * @param array<string,mixed> $row Associative row from inpipe_utm_codes.
	 * @return array<string,mixed>
	 */
	public function to_envelope( array $row ): array {
		$envelope = array(
			'code'          => $this->str( $row, 'id' ),
			'coded_url'     => $this->str( $row, 'coded_url' ),
			'full_url'      => $this->str( $row, 'full_url' ),
			'utm_source'    => $this->str( $row, 'utm_source' ),
			'utm_medium'    => $this->str( $row, 'utm_medium' ),
			'utm_campaign'  => $this->str( $row, 'utm_campaign' ),
			'utm_term'      => $this->str( $row, 'utm_term' ),
			'utm_content'   => $this->str( $row, 'utm_content' ),
			'utm_id'        => $this->str( $row, 'utm_id' ),
			'custom_params' => $this->custom_params( $row ),
			'created_by'    => $this->actor( $this->str( $row, 'created_by' ) ),
			'updated_by'    => $this->actor( $this->str( $row, 'updated_by' ) ),
			'created_at'    => $this->to_utc_iso8601( $this->str( $row, 'created_at' ) ),
			'updated_at'    => $this->to_utc_iso8601( $this->str( $row, 'updated_at' ) ),
		);

		$ck = $this->str( $row, 'custom_key' );
		if ( '' !== $ck ) {
			$envelope['custom_key']  = $ck;
			$envelope['coded_value'] = $this->str( $row, 'coded_value' );
		}

		return $envelope;
	}

	/**
	 * Coarse, privacy-safe actor for the external envelope.
	 *
	 * Collapses the internal 'user:<ID>' token to a bare 'user' so the API never
	 * leaks WordPress user IDs to third-party consumers; 'API' is passed through.
	 *
	 * @param string $actor Stored actor token.
	 * @return string 'API', 'user', or '' when unknown.
	 */
	private function actor( string $actor ): string {
		$actor = trim( $actor );
		if ( '' === $actor ) {
			return '';
		}
		if ( 'API' === $actor ) {
			return 'API';
		}
		if ( 0 === strpos( $actor, 'user:' ) ) {
			return 'user';
		}
		return '';
	}

	/**
	 * Reassemble custom_params[] from the three fixed column pairs.
	 *
	 * Only pairs with a non-empty key are emitted.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<int,array{key:string,value:string}>
	 */
	public function custom_params( array $row ): array {
		$pairs = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$key = $this->str( $row, "utm_custom{$i}_key" );
			if ( '' === $key ) {
				continue;
			}
			$pairs[] = array(
				'key'   => $key,
				'value' => $this->str( $row, "utm_custom{$i}_value" ),
			);
		}
		return $pairs;
	}

	/**
	 * Convert a session-tz MySQL timestamp to UTC ISO-8601 (…Z).
	 *
	 * @param string $ts 'Y-m-d H:i:s' string, or ''.
	 * @return string ISO-8601 in UTC, or '' when the input is empty.
	 */
	private function to_utc_iso8601( string $ts ): string {
		$ts = trim( (string) $ts );
		if ( '' === $ts || '0000-00-00 00:00:00' === $ts ) {
			return '';
		}
		try {
			$site_tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
			$dt      = new DateTime( $ts, $site_tz );
			$dt->setTimezone( new DateTimeZone( 'UTC' ) );
			return $dt->format( 'Y-m-d\TH:i:s\Z' );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * Safe string accessor: missing/null -> ''.
	 *
	 * @param array<string,mixed> $row Row.
	 * @param string              $key Column.
	 * @return string
	 */
	private function str( array $row, string $key ): string {
		return isset( $row[ $key ] ) && null !== $row[ $key ] ? (string) $row[ $key ] : '';
	}
}
