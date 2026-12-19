<?php
/**
 * Uninstall: removes the plugin's options. Keys are NOT reverted; run `wp lean-db-indexes disable --all` first for that.
 *
 * @package LeanDbIndexes
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $lean_db_indexes_site ) {
		delete_blog_option( $lean_db_indexes_site, 'lean_db_indexes' );
	}
} else {
	delete_option( 'lean_db_indexes' );
}
