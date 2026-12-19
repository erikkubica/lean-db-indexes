<?php
/**
 * WP-CLI commands.
 *
 * @package LeanDbIndexes
 */

namespace LeanDbIndexes;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manage high-performance database keys.
 */
class Cli {

	/**
	 * Shows key status of the managed tables.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Options.
	 */
	public function status( $args, $assoc ) {
		$items = array();
		foreach ( Indexer::status() as $short => $t ) {
			$items[] = array(
				'table'  => $short,
				'rows'   => $t['rows'],
				'size'   => size_format( (float) $t['size'], 1 ),
				'format' => $t['engine'] . '/' . $t['row_format'],
				'status' => $t['state'],
				'note'   => $t['desired'] && $t['desired'] !== $t['state'] ? 'changed since enabled, run repair' : ( $t['detected'] ? 'existing keys adopted' : '' ),
			);
		}
		WP_CLI\Utils\format_items( WP_CLI\Utils\get_flag_value( $assoc, 'format', 'table' ), $items, array( 'table', 'rows', 'size', 'format', 'status', 'note' ) );
	}

	/**
	 * Adds high-performance keys.
	 *
	 * ## OPTIONS
	 *
	 * [<table>...]
	 * : Table names without prefix, e.g. postmeta.
	 *
	 * [--all]
	 * : All managed tables.
	 *
	 * [--dry-run]
	 * : Print the SQL only.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lean-db-indexes enable --all
	 *     wp lean-db-indexes enable postmeta options --dry-run
	 *
	 * @param array $args  Tables.
	 * @param array $assoc Options.
	 */
	public function enable( $args, $assoc ) {
		$this->run( 'fast', $args, $assoc );
	}

	/**
	 * Reverts to the WordPress standard keys.
	 *
	 * ## OPTIONS
	 *
	 * [<table>...]
	 * : Table names without prefix.
	 *
	 * [--all]
	 * : All managed tables.
	 *
	 * [--dry-run]
	 * : Print the SQL only.
	 *
	 * @param array $args  Tables.
	 * @param array $assoc Options.
	 */
	public function disable( $args, $assoc ) {
		$this->run( 'standard', $args, $assoc );
	}

	/**
	 * Converts tables to InnoDB with the DYNAMIC row format (needed for high-performance keys).
	 *
	 * ## OPTIONS
	 *
	 * [<table>...]
	 * : Table names without prefix.
	 *
	 * [--all]
	 * : All managed tables.
	 *
	 * [--dry-run]
	 * : Print the SQL only.
	 *
	 * @param array $args  Tables.
	 * @param array $assoc Options.
	 */
	public function upgrade( $args, $assoc ) {
		$this->run( 'format', $args, $assoc );
	}

	/**
	 * Re-applies high-performance keys on enabled tables that lost them (e.g. after a database upgrade).
	 */
	public function repair() {
		$results = Indexer::repair();
		if ( ! $results ) {
			WP_CLI::success( 'All enabled tables are intact.' );
		}
		array_map( array( $this, 'report' ), $results );
	}

	/**
	 * Runs an action on the selected tables.
	 *
	 * @param string $target 'fast', 'standard' or 'format'.
	 * @param array  $args   Tables.
	 * @param array  $assoc  Options.
	 */
	private function run( $target, $args, $assoc ) {
		$known  = array_keys( Indexer::tables() );
		$tables = WP_CLI\Utils\get_flag_value( $assoc, 'all' ) ? $known : $args;
		$dry    = (bool) WP_CLI\Utils\get_flag_value( $assoc, 'dry-run' );
		if ( ! $tables ) {
			WP_CLI::error( 'Name one or more tables or use --all. Tables: ' . implode( ', ', $known ) );
		}
		foreach ( $tables as $short ) {
			if ( ! in_array( $short, $known, true ) ) {
				WP_CLI::warning( "$short: not a managed table on this site." );
				continue;
			}
			$r = 'format' === $target ? Indexer::upgrade_format( $short, $dry ) : Indexer::apply( $short, $target, $dry );
			if ( $dry && ! $r['error'] ) {
				WP_CLI::line( $r['sql'] ? $r['sql'] : "-- $short: nothing to change" );
				continue;
			}
			$this->report( $r );
		}
	}

	/**
	 * Prints one result.
	 *
	 * @param array $r Result from Indexer.
	 */
	private function report( $r ) {
		if ( $r['error'] ) {
			WP_CLI::warning( "{$r['table']}: {$r['error']}" );
		} elseif ( ! $r['sql'] ) {
			WP_CLI::log( "{$r['table']}: already up to date." );
		} else {
			WP_CLI::success( "{$r['table']}: done in {$r['time']} s." );
		}
	}
}
