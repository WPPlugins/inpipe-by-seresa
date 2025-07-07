<?php
/**
 * InPipe Install Manager
 *
 * Handles premium installation, validation, and rollback operations
 *
 * @package InPipe
 * @author Seresa
 * @license GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class InPipe_Install_Manager
 *
 * Manages premium installation operations including validation and rollback
 *
 * @since 1.0.0
 */
class InPipe_Install_Manager {

    /**
     * WordPress Filesystem instance.
     *
     * @since 1.0.0
     * @var WP_Filesystem_Base
     */
    protected $wp_filesystem;

    /**
     * Initialize WordPress Filesystem
     *
     * @since 1.0.0
     * @return bool True if filesystem is available, false otherwise.
     */
    private function init_wp_filesystem() {
        if ( ! $this->wp_filesystem ) {
            global $wp_filesystem;
            
            if ( ! $wp_filesystem ) {
                if ( ! function_exists( 'WP_Filesystem' ) ) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                }
                WP_Filesystem();
            }
            
            $this->wp_filesystem = $wp_filesystem;
        }
        
        return $this->wp_filesystem instanceof WP_Filesystem_Base;
    }

    /**
     * Validates premium installation
     *
     * Performs comprehensive validation of premium components to ensure they're properly installed and functional
     * before marking the installation as complete.
     *
     * @since 1.0.0
     * @return bool|WP_Error True if validation passed, WP_Error on failure.
     */
    public function validate_premium_installation() {
        // Initialize WordPress Filesystem
        if ( ! $this->init_wp_filesystem() ) {
            return new WP_Error( 'filesystem_error', __( 'WordPress filesystem is not available', 'inpipe-by-seresa' ) );
        }

        // debug log removed for production
        
        $plugin_dir = plugin_dir_path( INPIPE_FILE );
        $issues = array();
        
        // Check 1: Verify critical premium directories exist
        $required_directories = array(
            $plugin_dir . 'includes/premium', // This is critical and must exist
        );
        
        // Additional directories that should exist but aren't critical
        $recommended_directories = array(
            $plugin_dir . 'dist', // The complete dist directory - overwritten during upgrades
        );
        
        // debug log removed for production
        
        // Check required directories first - these are critical
        foreach ( $required_directories as $step_index => $dir ) {
            
            // debug log removed for production
            
            if ( ! $this->wp_filesystem->is_dir( $dir ) ) {
                // debug log removed for production
                // translators: %s is the path of the missing premium directory (e.g., vendor/module-name).
                $issues[] = sprintf( __( 'Missing critical premium directory: %s', 'inpipe-by-seresa' ), basename( dirname( $dir ) ) . '/' . basename( $dir ) );
            }
        }
        
        // debug log removed for production
        
        // Check 2: Verify at least one premium file exists
        $premium_files = array(
            $plugin_dir . 'includes/premium/class-event-usage-manager.php',
        );
        
        // debug log removed for production
        
        $found_at_least_one_file = false;
        foreach ( $premium_files as $file ) {
            if ( $this->wp_filesystem->exists( $file ) ) {
                $found_at_least_one_file = true;
                // debug log removed for production
                break;
            }
        }
        
        if ( ! $found_at_least_one_file ) {
            // debug log removed for production
            $issues[] = __( 'No premium files found in premium directory', 'inpipe-by-seresa' );
        }
        
        // Check 3: Try to load critical premium classes
        // Check 3: Simple scan for premium classes that might be available
        // We'll look for key premium features or any class with 'Premium' in the name
        // debug log removed for production
        
        $declared_classes = get_declared_classes();
        $premium_class_count = 0;
        $potential_premium_classes = array();
        
        foreach ( $declared_classes as $class_name ) {
            // Look for classes that are likely premium
            if ( false !== stripos( $class_name, 'premium' ) || false !== stripos( $class_name, 'inpipe_p' ) ) {
                $premium_class_count++;
                $potential_premium_classes[] = $class_name;
                
                // debug log removed for production
            }
        }
        
        // Check if we found at least one premium class
        if ( 0 === $premium_class_count ) {
            // debug log removed for production
            $issues[] = __( 'No premium classes found', 'inpipe-by-seresa' );
        }
        
        // Check 4: Check if any of the found classes have a get_instance method
        // debug log removed for production
        
        $has_singleton = false;
        foreach ( $potential_premium_classes as $class_name ) {
            if ( method_exists( $class_name, 'get_instance' ) ) {
                $has_singleton = true;
                // debug log removed for production
                
                // Try to instantiate
                try {
                    // Verify method exists before calling (redundant but safer)
                    if ( method_exists( $class_name, 'get_instance' ) ) {
                        // Instantiate the class to test functionality
                        $instance = call_user_func( array( $class_name, 'get_instance' ) );
                        
                        // debug log removed for production
                    }
                } catch ( Exception $e ) {
                    // Increment a counter but don't add to issues as this might be expected for some classes
                    $test_failures = isset( $test_failures ) ? $test_failures + 1 : 1;
                    
                    // debug log removed for production
                }
            }
        }
        
        // Check 5: Verify premium directory has actual PHP files using WP Filesystem
        // Ensure plugin_dir is defined and has a trailing slash
        $plugin_dir = isset( $plugin_dir ) ? trailingslashit( $plugin_dir ) : plugin_dir_path( INPIPE_FILE );
        $premium_dir = $plugin_dir . 'includes/premium/';
        
        if ( $this->wp_filesystem->is_dir( $premium_dir ) ) {
            // Check if the directory is readable
            if ( $this->wp_filesystem->is_readable( $premium_dir ) ) {
                // Get directory contents
                $files = $this->wp_filesystem->dirlist( $premium_dir );
                $php_file_count = 0;
            
                // Count PHP files in the premium directory.
                if ( is_array( $files ) ) {
                    foreach ( $files as $file => $file_data ) {
                        // SECURITY: Only consider files (not directories or symlinks).
                        if ( 'f' === $file_data['type'] ) {
                            // SECURITY: Check for PHP files using strict suffix match.
                            if ( str_ends_with( $file, '.php' ) ) {
                                $php_file_count++;

                                // debug log removed for production
                            }
                        }
                    }
                }
                
                // Check if we found any PHP files
                if ( 0 === $php_file_count ) {
                    // debug log removed for production
                    $issues[] = __( 'Premium directory exists but contains no PHP files', 'inpipe-by-seresa' );
                }
            } else {
                // debug log removed for production
                $issues[] = __( 'Premium directory exists but is not readable', 'inpipe-by-seresa' );
            }
        }
        
        // Check if we found any issues
        if ( ! empty( $issues ) ) {
            // debug log removed for production
            
            // Return detailed error with all issues
            $issues_text = implode( '; ', $issues );
            return new WP_Error( 'premium_validation_failed', $issues_text );
        }
        
        // All validations passed
        // debug log removed for production
        
        return true;
    }
    
    /**
     * Rollback premium installation
     *
     * Attempts to rollback a failed premium installation by using the backup manager
     *
     * @since 1.0.0
     * @param string $error_message The error message explaining why rollback is needed
     * @return bool|WP_Error True if rollback successful, WP_Error on failure
     */
    public function rollback_premium_installation( $error_message = '' ) {
        // debug log removed for production
        
        if ( ! class_exists( 'InPipe_Backup_Manager' ) ) {
            // debug log removed for production
            return new WP_Error( 'rollback_failed', __( 'Backup manager not found for rollback', 'inpipe-by-seresa' ) );
        }
        
        try {
            // Get backup manager instance
            $backup_manager = InPipe_Backup_Manager::get_instance();
            
            // debug log removed for production
            
            // Restore from backup
            $result = $backup_manager->restore_from_backup();
            
            if ( is_wp_error( $result ) ) {
                // debug log removed for production
                return $result;
            }
            
            // Clean up subscription status
            $subscription = get_option( 'inpipe_subscription', array() );
            if ( isset( $subscription['installed'] ) ) {
                // debug log removed for production
                
                // Reset installed flag
                $subscription['installed'] = false;
                
                // Add rollback info
                $subscription['rollback_time'] = current_time( 'mysql' );
                $subscription['rollback_reason'] = $error_message;
                
                // Update the option
                update_option( 'inpipe_subscription', $subscription, false );
            }
            
            // debug log removed for production
            
            return true;
            
        } catch ( Exception $e ) {
            // debug log removed for production
            
            // translators: %s is the exception message returned during rollback.
            return new WP_Error( 'rollback_exception', sprintf( __( 'Rollback exception: %s', 'inpipe-by-seresa' ), $e->getMessage() ) );
        }
    }
}
