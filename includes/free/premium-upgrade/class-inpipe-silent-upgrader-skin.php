<?php
/**
 * Silent Upgrader Skin.
 *
 * A special skin for the WordPress upgrader that doesn't output anything.
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Only define the class if WP_Upgrader_Skin exists and our class doesn't.
if ( ! class_exists( 'InPipe_Silent_Upgrader_Skin' ) && class_exists( 'WP_Upgrader_Skin' ) ) {
	/**
	 * Class InPipe_Silent_Upgrader_Skin
	 *
	 * A silent skin for the WordPress upgrader that doesn't output anything.
	 */
	class InPipe_Silent_Upgrader_Skin extends WP_Upgrader_Skin {
		/**
		 * Suppresses all feedback messages during the upgrade process.
		 * This is intentionally empty to prevent any output during silent upgrades.
		 * @since 1.0.0
		 * @param string $message The feedback message to suppress.
		 * @param mixed  ...$args Additional arguments passed to the feedback message.
		 * @return void
		 */
		public function feedback( $message, ...$args ) {
			// Intentionally empty to suppress all feedback.
		}

		/**
		 * Suppresses the header output during the upgrade process.
		 * This is intentionally empty to prevent any output during silent upgrades.
		 * @since 1.0.0
		 * @return void
		 */
		public function header() {
			// Intentionally empty to suppress header output.
		}

		/**
		 * Suppresses the footer output during the upgrade process.
		 * This is intentionally empty to prevent any output during silent upgrades.
		 * @since 1.0.0
		 * @return void
		 */
		public function footer() {
			// Intentionally empty to suppress footer output.
		}

		/**
		 * Handles error messages during the upgrade process.
		 * Instead of outputting errors, they are stored in the result object.
		 * @since 1.0.0
		 * @param WP_Error|string|array $errors The error(s) to handle.
		 * @return void
		 */
		public function error( $errors ) {
			if ( is_wp_error( $errors ) && $this->result ) {
				$this->result->add( $errors->get_error_code(), $errors->get_error_message() );
			}
		}
	}
}
