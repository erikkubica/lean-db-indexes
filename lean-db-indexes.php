<?php
/**
 * Plugin Name:       Lean DB Indexes
 * Plugin URI:        https://github.com/erikkubica/lean-db-indexes
 * Description:       Adds high-performance keys to the WordPress and WooCommerce meta, posts, options, users and comments tables. Status, enable and revert per table, WP-CLI, survives core database upgrades.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Erik Kubica NetLime
 * Author URI:        https://erik-kubica.dev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lean-db-indexes
 * Domain Path:       /languages
 *
 * @package LeanDbIndexes
 */

defined( 'ABSPATH' ) || exit;

define( 'LEAN_DB_INDEXES_VERSION', '1.0.0' );

require_once __DIR__ . '/includes/definitions.php';
require_once __DIR__ . '/includes/class-indexer.php';
require_once __DIR__ . '/includes/class-admin.php';

add_filter( 'dbdelta_create_queries', array( 'LeanDbIndexes\Indexer', 'filter_dbdelta' ) );
add_action( 'upgrader_process_complete', array( 'LeanDbIndexes\Indexer', 'schedule_check' ) );
add_action( 'admin_init', array( 'LeanDbIndexes\Indexer', 'maybe_repair' ) );
add_filter( 'debug_information', array( 'LeanDbIndexes\Admin', 'site_health' ) );

if ( is_admin() ) {
	add_action( 'admin_menu', array( 'LeanDbIndexes\Admin', 'menu' ) );
	add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( 'LeanDbIndexes\Admin', 'action_links' ) );
	add_action( 'admin_post_lean_db_indexes', array( 'LeanDbIndexes\Admin', 'handle' ) );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/class-cli.php';
	WP_CLI::add_command( 'lean-db-indexes', 'LeanDbIndexes\Cli' );
}

// Adopt keys that already exist (for example from Index WP MySQL For Speed) without altering anything.
register_activation_hook( __FILE__, array( 'LeanDbIndexes\Indexer', 'status' ) );
