<?php
/**
 * Tools › Database indexes screen and Site Health info.
 *
 * @package LeanDbIndexes
 */

namespace LeanDbIndexes;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen.
 */
class Admin {

	const SLUG = 'lean-db-indexes';


	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'lean-db-indexes' ) . '</a>' );
		return $links;
	}

	/**
	 * Registers the Tools submenu page.
	 */
	public static function menu() {
		add_management_page( __( 'Database indexes', 'lean-db-indexes' ), __( 'Database indexes', 'lean-db-indexes' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Human label of a key state.
	 *
	 * @param string $state State.
	 * @return string
	 */
	public static function label( $state ) {
		$labels = array(
			'fast'     => __( 'High-performance', 'lean-db-indexes' ),
			'standard' => __( 'WordPress standard', 'lean-db-indexes' ),
			'custom'   => __( 'Custom / partial', 'lean-db-indexes' ),
		);
		return isset( $labels[ $state ] ) ? $labels[ $state ] : $state;
	}

	/**
	 * Row count above which a table counts as large.
	 *
	 * @return int
	 */
	public static function large_rows() {
		/**
		 * Filters the row count above which the screen recommends WP-CLI for a table.
		 *
		 * @param int $rows Default 1,000,000.
		 */
		return (int) apply_filters( 'lean_db_indexes_large_rows', 1000000 );
	}

	/**
	 * Handles the form post (admin-post.php), then redirects back with a result notice.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'lean-db-indexes' ), 403 );
		}
		check_admin_referer( 'lean_db_indexes' );
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$parts  = explode( '-', $do, 2 );
		$op     = $parts[0];
		$table  = isset( $parts[1] ) ? $parts[1] : '';
		$tables = Indexer::tables();
		$names  = 'all' === $table ? array_keys( $tables ) : array_intersect( array( $table ), array_keys( $tables ) );
		$out    = array();
		foreach ( $names as $short ) {
			if ( 'upgrade' === $op ) {
				$out[] = Indexer::upgrade_format( $short );
			} elseif ( in_array( $op, array( 'enable', 'disable' ), true ) ) {
				$out[] = Indexer::apply( $short, 'enable' === $op ? 'fast' : 'standard' );
			}
		}
		set_transient( 'lean_db_indexes_result_' . get_current_user_id(), $out, MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'done', 1, admin_url( 'tools.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Prints result notices from the last action.
	 */
	private static function notices() {
		$key     = 'lean_db_indexes_result_' . get_current_user_id();
		$results = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $results ) ) {
			return;
		}
		$done = array(
			/* translators: %s: seconds. */
			'fast'     => __( 'High-performance keys added in %s s.', 'lean-db-indexes' ),
			/* translators: %s: seconds. */
			'standard' => __( 'Reverted to the standard keys in %s s.', 'lean-db-indexes' ),
			/* translators: %s: seconds. */
			'format'   => __( 'Converted to InnoDB / DYNAMIC in %s s.', 'lean-db-indexes' ),
		);
		$noop = array();
		foreach ( $results as $r ) {
			if ( ! $r['error'] && ! $r['sql'] ) {
				$noop[] = $r['table'];
				continue;
			}
			$class = $r['error'] ? 'notice-error' : 'notice-success';
			$msg   = $r['error'] ? $r['error'] : sprintf( $done[ $r['target'] ], number_format_i18n( $r['time'], 2 ) );
			printf( '<div class="notice %1$s is-dismissible"><p><strong>%2$s</strong> %3$s</p></div>', esc_attr( $class ), esc_html( $r['table'] ), esc_html( $msg ) );
		}
		if ( $noop || ! $results ) {
			/* translators: %s: table names. */
			printf( '<div class="notice notice-info is-dismissible"><p>%s</p></div>', esc_html( sprintf( __( 'Nothing to change: %s', 'lean-db-indexes' ), implode( ', ', $noop ) ) ) );
		}
	}

	/**
	 * Renders the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$status = Indexer::status();
		$large  = self::large_rows();
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Database indexes', 'lean-db-indexes' ); ?></h1>
			<hr class="wp-header-end">
			<?php self::notices(); ?>
			<p><?php esc_html_e( 'High-performance keys make meta, option and post lookups use better indexes. Each change runs as one ALTER TABLE per table and can be reverted to the WordPress standard keys at any time. Keys added by other plugins are left alone.', 'lean-db-indexes' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="lean_db_indexes">
				<?php wp_nonce_field( 'lean_db_indexes' ); ?>
				<p><button type="submit" class="button button-primary" name="do" value="enable-all"><?php esc_html_e( 'Enable all', 'lean-db-indexes' ); ?></button></p>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Table', 'lean-db-indexes' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Rows', 'lean-db-indexes' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Size', 'lean-db-indexes' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Engine / format', 'lean-db-indexes' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Keys', 'lean-db-indexes' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Action', 'lean-db-indexes' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $status as $short => $t ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $t['name'] ); ?></strong></td>
							<td><?php echo esc_html( number_format_i18n( (float) $t['rows'] ) ); ?></td>
							<td><?php echo esc_html( size_format( (float) $t['size'], 1 ) ); ?></td>
							<td><?php echo esc_html( $t['engine'] . ' / ' . $t['row_format'] ); ?></td>
							<td>
								<strong><?php echo esc_html( self::label( $t['state'] ) ); ?></strong>
								<?php if ( $t['detected'] ) : ?>
									<br><span class="description"><?php esc_html_e( 'Existing keys recognised, no change was needed.', 'lean-db-indexes' ); ?></span>
								<?php endif; ?>
								<details><summary><?php esc_html_e( 'Current keys', 'lean-db-indexes' ); ?></summary>
									<?php foreach ( $t['keys'] as $name => $def ) : ?>
										<code><?php echo esc_html( $name . ': ' . $def ); ?></code><br>
									<?php endforeach; ?>
								</details>
							</td>
							<td>
								<?php
								if ( ! Indexer::format_ok( $t ) ) {
									printf( '<button type="submit" class="button" name="do" value="upgrade-%s">%s</button>', esc_attr( $short ), esc_html__( 'Upgrade to InnoDB / DYNAMIC', 'lean-db-indexes' ) );
								} elseif ( 'fast' === $t['state'] ) {
									printf( '<button type="submit" class="button" name="do" value="disable-%s">%s</button>', esc_attr( $short ), esc_html__( 'Revert to standard', 'lean-db-indexes' ) );
								} else {
									printf( '<button type="submit" class="button button-primary" name="do" value="enable-%s">%s</button>', esc_attr( $short ), esc_html__( 'Enable', 'lean-db-indexes' ) );
								}
								if ( (float) $t['rows'] > $large ) {
									/* translators: %s: WP-CLI command. */
									printf( '<p class="description">%s</p>', sprintf( esc_html__( 'Large table: the change may take several minutes. Consider running %s instead.', 'lean-db-indexes' ), '<code>wp lean-db-indexes enable ' . esc_html( $short ) . '</code>' ) );
								}
								?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</form>
		</div>
		<?php
	}

	/**
	 * Site Health › Info section.
	 *
	 * @param array $info Debug info.
	 * @return array
	 */
	public static function site_health( $info ) {
		$fields = array();
		foreach ( Indexer::status() as $t ) {
			$fields[ $t['name'] ] = array(
				'label' => $t['name'],
				'value' => self::label( $t['state'] ) . ' (' . $t['engine'] . ' / ' . $t['row_format'] . ')',
				'debug' => $t['state'],
			);
		}
		$info['lean-db-indexes'] = array(
			'label'  => __( 'Database indexes', 'lean-db-indexes' ),
			'fields' => $fields,
		);
		return $info;
	}
}
