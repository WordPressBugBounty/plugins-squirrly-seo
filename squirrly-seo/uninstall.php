<?php defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' );

/**
 * Called on plugin uninstall
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit();
}

try {

	/* Call config files */
	// config.php already loads paths.php; loading it a second time logged ~20 "Constant already defined" warnings on delete
	include_once dirname( __FILE__ ) . '/config/config.php';
	include_once _SQ_CLASSES_DIR_ . 'ObjController.php';

	/* Delete the record from database */
	SQ_Classes_ObjController::getClass( 'SQ_Classes_Helpers_Tools' );

	//The Google service account key is a secret: it never stays in the database after the plugin is deleted
	//(on a multisite: on every site of the network, with the saved access token)
	global $wpdb;
	$sq_gi_sites = ( is_multisite() && function_exists( 'get_sites' ) ) ? get_sites( array( 'fields' => 'ids', 'number' => 1000 ) ) : array( 0 );
	foreach ( $sq_gi_sites as $sq_gi_site ) {
		if ( $sq_gi_site ) {
			switch_to_blog( $sq_gi_site );
		}
		delete_option( 'sq_google_indexing_key' );
		delete_option( 'sq_google_indexing_log' );
		delete_option( 'sq_google_indexing_usage' );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_sq\_gi\_%' OR option_name LIKE '\_transient\_timeout\_sq\_gi\_%'" ); // phpcs:ignore
		if ( $sq_gi_site ) {
			restore_current_blog();
		}
	}
	if ( SQ_Classes_Helpers_Tools::getOption( 'sq_complete_uninstall' ) ) {
		delete_option( SQ_OPTION );
		delete_option( SQ_ML_PATTERNS );
		delete_option( SQ_TASKS );

		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS `" . $wpdb->prefix . _SQ_DB_ . "`" );
		$wpdb->query( "DROP TABLE IF EXISTS `" . $wpdb->prefix . "qss_searches`" );
		$wpdb->query( "DROP TABLE IF EXISTS `" . $wpdb->prefix . "qss_searches_visitors`" );
	}

} catch ( Exception $e ) {
}
