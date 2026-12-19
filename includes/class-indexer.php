<?php
/**
 * Reads key status and changes keys.
 *
 * Table names never come from input: they come from the definitions whitelist mapped to $wpdb names.
 * Key and column names come from the (filterable) definitions and are validated before they reach SQL.
 *
 * @package LeanDbIndexes
 */

namespace LeanDbIndexes;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Schema inspection and changes have no API and must not be cached.

/**
 * Key status and changes.
 */
class Indexer {

	const OPTION = 'lean_db_indexes';

	/**
	 * Filtered definitions.
	 *
	 * @var array|null
	 */
	private static $defs;

	/**
	 * Key definitions, filtered.
	 *
	 * @return array
	 */
	public static function definitions() {
		if ( null === self::$defs ) {
			/**
			 * Filters the key definitions: table (without prefix) => array( 'standard' => keys, 'fast' => keys ).
			 *
			 * @param array $definitions Definitions, see includes/definitions.php.
			 */
			self::$defs = (array) apply_filters( 'lean_db_indexes_definitions', lean_db_indexes_default_definitions() );
		}
		return self::$defs;
	}

	/**
	 * Managed tables that exist on this site, with size and storage info.
	 *
	 * @return array<string, array> Short name => info (name, rows, size, engine, row_format).
	 */
	public static function tables() {
		global $wpdb;
		$names = array();
		foreach ( array_keys( self::definitions() ) as $short ) {
			if ( ! preg_match( '/^\w+$/', $short ) ) {
				continue;
			}
			if ( in_array( $short, array( 'users', 'usermeta' ), true ) ) {
				if ( is_main_site() ) {
					$names[ $wpdb->$short ] = $short;
				}
			} else {
				$names[ $wpdb->prefix . $short ] = $short;
			}
		}
		if ( ! $names ) {
			return array();
		}
		$in   = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in holds only %s placeholders.
			$wpdb->prepare( "SELECT TABLE_NAME AS name, TABLE_ROWS AS `rows`, DATA_LENGTH + INDEX_LENGTH AS size, ENGINE AS engine, ROW_FORMAT AS row_format FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)", array_keys( $names ) ),
			ARRAY_A
		);
		$found = array_column( (array) $rows, null, 'name' );
		$out   = array();
		foreach ( $names as $full => $short ) {
			if ( isset( $found[ $full ] ) ) {
				$out[ $short ] = $found[ $full ];
			}
		}
		return $out;
	}

	/**
	 * Current keys of a table, as name => normalized definition. FULLTEXT and SPATIAL keys are left out.
	 *
	 * @param string $table Full table name from tables().
	 * @return array<string, string>
	 */
	public static function current_keys( $table ) {
		global $wpdb;
		$keys = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ), ARRAY_A ) as $r ) {
			if ( in_array( $r['Index_type'], array( 'FULLTEXT', 'SPATIAL' ), true ) ) {
				continue;
			}
			$name = $r['Key_name'];
			if ( ! isset( $keys[ $name ] ) ) {
				$type          = 'PRIMARY' === $name ? 'PRIMARY KEY' : ( $r['Non_unique'] ? 'KEY' : 'UNIQUE KEY' );
				$keys[ $name ] = array( $type, array() );
			}
			$keys[ $name ][1][ (int) $r['Seq_in_index'] ] = $r['Column_name'] . ( null !== $r['Sub_part'] ? '(' . $r['Sub_part'] . ')' : '' );
		}
		foreach ( $keys as $name => $key ) {
			ksort( $key[1] );
			$keys[ $name ] = $key[0] . ' (' . implode( ', ', $key[1] ) . ')';
		}
		return $keys;
	}

	/**
	 * Normalizes a key definition for comparison.
	 *
	 * @param string $def Definition.
	 * @return string
	 */
	private static function norm( $def ) {
		return strtolower( preg_replace( '/\s+/', '', (string) $def ) );
	}

	/**
	 * Key state of a table: 'fast', 'standard' or 'custom'. Unknown keys (added by other plugins) are ignored.
	 *
	 * @param string $short Table name without prefix.
	 * @param array  $keys  Current keys.
	 * @return string
	 */
	public static function state( $short, array $keys ) {
		$def   = self::definitions()[ $short ];
		$known = $def['standard'] + $def['fast'];
		foreach ( array( 'fast', 'standard' ) as $set ) {
			$ok = true;
			foreach ( $known as $name => $unused ) {
				$want = isset( $def[ $set ][ $name ] ) ? self::norm( $def[ $set ][ $name ] ) : null;
				$have = isset( $keys[ $name ] ) ? self::norm( $keys[ $name ] ) : null;
				$ok   = $ok && $want === $have;
			}
			if ( $ok ) {
				return $set;
			}
		}
		return 'custom';
	}

	/**
	 * Full status of all managed tables.
	 *
	 * @return array<string, array> Short name => info + keys, state, desired, detected.
	 */
	public static function status() {
		$opt    = self::option();
		$status = array();
		foreach ( self::tables() as $short => $info ) {
			$info['keys']  = self::current_keys( $info['name'] );
			$info['state'] = self::state( $short, $info['keys'] );
			if ( ! isset( $opt['desired'][ $short ] ) && 'fast' === $info['state'] ) {
				// Keys already there (for example from Index WP MySQL For Speed): adopt them, no ALTER needed.
				$opt['desired'][ $short ]  = 'fast';
				$opt['detected'][ $short ] = time();
				self::save( $opt );
			}
			$info['desired']  = isset( $opt['desired'][ $short ] ) ? $opt['desired'][ $short ] : '';
			$info['detected'] = ! empty( $opt['detected'][ $short ] );
			$status[ $short ] = $info;
		}
		return $status;
	}

	/**
	 * Why the server or a table cannot take high-performance keys, or '' when it can.
	 *
	 * @param array $info Table info from status().
	 * @return string
	 */
	public static function blocker( array $info ) {
		global $wpdb;
		$maria = false !== stripos( $wpdb->db_server_info(), 'mariadb' );
		if ( version_compare( $wpdb->db_version(), $maria ? '10.3' : '5.7', '<' ) ) {
			/* translators: %s: database server version. */
			return sprintf( __( 'High-performance keys need MySQL 5.7+ or MariaDB 10.3+ (this server: %s).', 'lean-db-indexes' ), $wpdb->db_version() );
		}
		if ( ! self::format_ok( $info ) ) {
			/* translators: 1: storage engine, 2: row format. */
			return sprintf( __( 'The table uses %1$s / %2$s. High-performance keys need InnoDB with the DYNAMIC or COMPRESSED row format: upgrade the table first.', 'lean-db-indexes' ), $info['engine'], $info['row_format'] );
		}
		return '';
	}

	/**
	 * Whether the table is InnoDB with a row format that allows long key prefixes.
	 *
	 * @param array $info Table info.
	 * @return bool
	 */
	public static function format_ok( array $info ) {
		return 'innodb' === strtolower( (string) $info['engine'] ) && in_array( strtolower( (string) $info['row_format'] ), array( 'dynamic', 'compressed' ), true );
	}

	/**
	 * ALTER clauses that bring a table to a target key set. Keys unknown to the definitions are kept.
	 *
	 * @param string $short  Table name without prefix.
	 * @param string $target 'fast' or 'standard'.
	 * @param array  $keys   Current keys.
	 * @return string[]
	 */
	public static function plan( $short, $target, array $keys ) {
		$def   = self::definitions()[ $short ];
		$want  = $def[ $target ];
		$known = $def['standard'] + $def['fast'];
		$drops = array();
		$adds  = array();
		foreach ( $keys as $name => $have ) {
			if ( isset( $want[ $name ] ) ? self::norm( $have ) !== self::norm( $want[ $name ] ) : isset( $known[ $name ] ) ) {
				$drops[] = 'PRIMARY' === $name ? 'DROP PRIMARY KEY' : 'DROP KEY `' . $name . '`';
			}
		}
		foreach ( $want as $name => $def_sql ) {
			if ( ! isset( $keys[ $name ] ) || self::norm( $keys[ $name ] ) !== self::norm( $def_sql ) ) {
				$adds[] = self::add_clause( $name, $def_sql );
			}
		}
		return array_merge( $drops, $adds );
	}

	/**
	 * Builds a validated ADD clause.
	 *
	 * @param string $name Key name.
	 * @param string $def  Definition.
	 * @return string
	 * @throws \InvalidArgumentException On an invalid definition.
	 */
	private static function add_clause( $name, $def ) {
		if ( ! preg_match( '/^(PRIMARY KEY|UNIQUE KEY|KEY)\s*\(([\w\s,()]+)\)$/i', trim( $def ), $m ) || ! preg_match( '/^\w+$/', $name ) ) {
			throw new \InvalidArgumentException( esc_html( "Invalid key definition: $name" ) );
		}
		$cols = array_map( 'trim', explode( ',', $m[2] ) );
		foreach ( $cols as $col ) {
			if ( ! preg_match( '/^\w+(\(\d+\))?$/', $col ) ) {
				throw new \InvalidArgumentException( esc_html( "Invalid key column: $col" ) );
			}
		}
		$type = strtoupper( $m[1] );
		return 'ADD ' . ( 'PRIMARY KEY' === $type ? $type : $type . ' `' . $name . '`' ) . ' (' . implode( ', ', $cols ) . ')';
	}

	/**
	 * Changes one table's keys with a single ALTER TABLE.
	 *
	 * @param string $short  Table name without prefix.
	 * @param string $target 'fast' or 'standard'.
	 * @param bool   $dry    Only return the SQL.
	 * @return array{table: string, target: string, sql: string, time: float, error: string}
	 */
	public static function apply( $short, $target, $dry = false ) {
		global $wpdb;
		$status = self::status();
		$result = array(
			'table'  => $short,
			'target' => $target,
			'sql'    => '',
			'time'   => 0.0,
			'error'  => '',
		);
		if ( ! isset( $status[ $short ] ) || ! in_array( $target, array( 'fast', 'standard' ), true ) ) {
			$result['error'] = __( 'Unknown table.', 'lean-db-indexes' );
			return $result;
		}
		$info = $status[ $short ];
		try {
			$clauses = self::plan( $short, $target, $info['keys'] );
		} catch ( \InvalidArgumentException $e ) {
			$result['error'] = $e->getMessage();
			return $result;
		}
		$result['error'] = 'fast' === $target && $clauses ? self::blocker( $info ) : '';
		if ( ! $clauses || $result['error'] ) {
			return $result;
		}
		$sql           = 'ALTER TABLE `' . $info['name'] . '` ' . implode( ', ', $clauses );
		$result['sql'] = $sql . ';';
		if ( $dry ) {
			return $result;
		}
		$result['error'] = self::null_check( $info['name'], self::definitions()[ $short ][ $target ] );
		if ( $result['error'] ) {
			return $result;
		}

		self::prepare_long_query();
		$suppress = $wpdb->suppress_errors( true );
		$start    = microtime( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Whitelisted table, validated key clauses.
		$ok = $wpdb->query( $sql . ', ALGORITHM=INPLACE, LOCK=NONE' );
		if ( false === $ok && preg_match( '/ALGORITHM|LOCK/i', $wpdb->last_error ) ) {
			$ok = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- As above, server lacks online DDL for this change.
		}
		$result['time']  = round( microtime( true ) - $start, 2 );
		$result['error'] = false === $ok ? $wpdb->last_error : '';
		if ( false !== $ok ) {
			$wpdb->query( $wpdb->prepare( 'ANALYZE TABLE %i', $info['name'] ) );
			$opt                      = self::option();
			$opt['desired'][ $short ] = $target;
			unset( $opt['detected'][ $short ] );
			self::save( $opt );
		}
		$wpdb->suppress_errors( $suppress );
		return $result;
	}

	/**
	 * Primary key columns must be NOT NULL. Refuse when a nullable one holds NULLs (the ALTER would fail).
	 *
	 * @param string $table Full table name.
	 * @param array  $keys  Target keys.
	 * @return string Error or ''.
	 */
	private static function null_check( $table, array $keys ) {
		global $wpdb;
		if ( empty( $keys['PRIMARY'] ) || ! preg_match( '/\((.*)\)/', $keys['PRIMARY'], $m ) ) {
			return '';
		}
		foreach ( array_map( 'trim', explode( ',', $m[1] ) ) as $col ) {
			$col = preg_replace( '/\(\d+\)$/', '', $col );
			if ( $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE %i IS NULL LIMIT 1', $table, $col ) ) ) {
				/* translators: %s: column name. */
				return sprintf( __( 'Column %s contains NULL values and cannot be part of the primary key. Clean them up first.', 'lean-db-indexes' ), $col );
			}
		}
		return '';
	}

	/**
	 * Converts a table to InnoDB / DYNAMIC.
	 *
	 * @param string $short Table name without prefix.
	 * @param bool   $dry   Only return the SQL.
	 * @return array Same shape as apply().
	 */
	public static function upgrade_format( $short, $dry = false ) {
		global $wpdb;
		$tables = self::tables();
		$result = array(
			'table'  => $short,
			'target' => 'format',
			'sql'    => '',
			'time'   => 0.0,
			'error'  => isset( $tables[ $short ] ) ? '' : __( 'Unknown table.', 'lean-db-indexes' ),
		);
		if ( $result['error'] || self::format_ok( $tables[ $short ] ) ) {
			return $result;
		}
		$result['sql'] = 'ALTER TABLE `' . $tables[ $short ]['name'] . '` ENGINE=InnoDB, ROW_FORMAT=DYNAMIC;';
		if ( ! $dry ) {
			self::prepare_long_query();
			$start           = microtime( true );
			$ok              = $wpdb->query( $result['sql'] ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Whitelisted table name.
			$result['time']  = round( microtime( true ) - $start, 2 );
			$result['error'] = false === $ok ? $wpdb->last_error : '';
		}
		return $result;
	}

	/**
	 * Lifts PHP and MariaDB statement time limits for a long ALTER.
	 */
	private static function prepare_long_query() {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Large ALTERs can take minutes.
		}
		if ( false !== stripos( $wpdb->db_server_info(), 'mariadb' ) ) {
			$wpdb->query( 'SET SESSION max_statement_time = 0' );
		}
	}

	/**
	 * Re-applies high-performance keys on tables where they were enabled but are no longer intact
	 * (for example after a database upgrade that ran while this plugin was not loaded).
	 *
	 * @return array[] Results of apply().
	 */
	public static function repair() {
		$results = array();
		foreach ( self::status() as $short => $info ) {
			if ( 'fast' === $info['desired'] && 'fast' !== $info['state'] ) {
				$results[] = self::apply( $short, 'fast' );
			}
		}
		return $results;
	}

	/**
	 * After a WordPress or WooCommerce database version change, repairs keys once (admin_init).
	 */
	public static function maybe_repair() {
		$version = get_option( 'db_version' ) . '|' . get_option( 'woocommerce_db_version', '' );
		$opt     = self::option();
		if ( $opt['version'] === $version ) {
			return;
		}
		$opt['version'] = $version;
		self::save( $opt );
		$auto = ! defined( 'LEAN_DB_INDEXES_AUTO_REPAIR' ) || LEAN_DB_INDEXES_AUTO_REPAIR;
		/**
		 * Filters whether keys are re-applied automatically after a database version change.
		 *
		 * @param bool $auto Default true, or the LEAN_DB_INDEXES_AUTO_REPAIR constant.
		 */
		if ( apply_filters( 'lean_db_indexes_auto_repair', $auto ) ) {
			self::repair();
		}
	}

	/**
	 * Forces a repair check on the next admin request (upgrader_process_complete).
	 */
	public static function schedule_check() {
		$opt            = self::option();
		$opt['version'] = '';
		self::save( $opt );
	}

	/**
	 * Hides key definitions of high-performance tables from dbDelta (dbdelta_create_queries), so core and
	 * WooCommerce schema upgrades neither re-add standard keys nor fail on changed primary keys. Columns
	 * and keys unknown to the definitions pass through untouched.
	 *
	 * @param string[] $queries Table name => CREATE TABLE query.
	 * @return string[]
	 */
	public static function filter_dbdelta( $queries ) {
		$opt = self::option();
		$map = array();
		foreach ( self::tables() as $short => $info ) {
			$map[ $info['name'] ] = $short;
		}
		foreach ( (array) $queries as $table => $query ) {
			if ( ! is_string( $table ) || ! isset( $map[ $table ] ) || ! is_string( $query ) ) {
				continue;
			}
			$short = $map[ $table ];
			$def   = self::definitions()[ $short ];
			$fast  = isset( $opt['desired'][ $short ] ) ? 'fast' === $opt['desired'][ $short ] : 'fast' === self::state( $short, self::current_keys( $table ) );
			if ( ! $fast ) {
				continue;
			}
			$known = $def['standard'] + $def['fast'];
			$lines = explode( "\n", $query );
			foreach ( $lines as $i => $line ) {
				if ( preg_match( '/^\s*PRIMARY\s+KEY\b/i', $line )
					|| ( preg_match( '/^\s*(?:UNIQUE\s+)?(?:KEY|INDEX)\s+`?(\w+)`?/i', $line, $m ) && isset( $known[ $m[1] ] ) ) ) {
					unset( $lines[ $i ] );
				}
			}
			$queries[ $table ] = implode( "\n", $lines );
		}
		return $queries;
	}

	/**
	 * Stored state.
	 *
	 * @return array{desired: array, detected: array, version: string}
	 */
	public static function option() {
		return wp_parse_args(
			(array) get_option( self::OPTION, array() ),
			array(
				'desired'  => array(),
				'detected' => array(),
				'version'  => '',
			)
		);
	}

	/**
	 * Saves state (not autoloaded: only admin, CLI and upgrades read it).
	 *
	 * @param array $opt State.
	 */
	private static function save( array $opt ) {
		update_option( self::OPTION, $opt, false );
	}
}
