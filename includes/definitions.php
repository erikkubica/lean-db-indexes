<?php
/**
 * Key definitions: table => 'standard' (WordPress / WooCommerce schema) and 'fast' (high-performance) keys.
 *
 * Adapted from Index WP MySQL For Speed 1.6 (GPL-2.0-or-later, Oliver Jones and Rick James), so tables
 * already rekeyed by that plugin are recognised as enabled without any ALTER.
 *
 * Format: key name => 'PRIMARY KEY (cols)' | 'UNIQUE KEY (cols)' | 'KEY (cols)'. The primary key is named
 * 'PRIMARY'. A column may carry a prefix length: meta_value(32). When a compound primary key replaces an
 * AUTO_INCREMENT primary key, the id column keeps its own UNIQUE KEY so it stays a valid AUTO_INCREMENT key.
 *
 * @package LeanDbIndexes
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.SlowDBQuery -- Key definitions, not queries.

/**
 * Default key definitions. Filter with `lean_db_indexes_definitions`.
 *
 * @return array<string, array{standard: array<string, string>, fast: array<string, string>}>
 */
function lean_db_indexes_default_definitions() {
	$meta = static function ( $object_col, $id_col, $meta_key_len = 191 ) {
		return array(
			'standard' => array(
				'PRIMARY'   => "PRIMARY KEY ($id_col)",
				$object_col => "KEY ($object_col)",
				'meta_key'  => "KEY (meta_key($meta_key_len))",
			),
			'fast'     => array(
				$id_col      => "UNIQUE KEY ($id_col)",
				'PRIMARY'    => "PRIMARY KEY ($object_col, meta_key, $id_col)",
				'meta_key'   => "KEY (meta_key, meta_value(32), $object_col, $id_col)",
				'meta_value' => "KEY (meta_value(32), $id_col)",
			),
		);
	};

	return array(
		'posts'                      => array(
			'standard' => array(
				'PRIMARY'            => 'PRIMARY KEY (ID)',
				'post_name'          => 'KEY (post_name(191))',
				'type_status_date'   => 'KEY (post_type, post_status, post_date, ID)',
				'post_parent'        => 'KEY (post_parent)',
				'post_author'        => 'KEY (post_author)',
				'type_status_author' => 'KEY (post_type, post_status, post_author)',
			),
			'fast'     => array(
				'PRIMARY'                       => 'PRIMARY KEY (ID)',
				'post_name'                     => 'KEY (post_name)',
				'post_parent'                   => 'KEY (post_parent, post_type, post_status)',
				'type_status_date'              => 'KEY (post_type, post_status, post_date, post_author)',
				'post_author'                   => 'KEY (post_author, post_type, post_status, post_date)',
				'type_status_post_date_gmt'     => 'KEY (post_type, post_status, post_date_gmt)',
				'type_status_modified_date_gmt' => 'KEY (post_type, post_status, post_modified_gmt)',
			),
		),
		'postmeta'                   => $meta( 'post_id', 'meta_id' ),
		'termmeta'                   => $meta( 'term_id', 'meta_id' ),
		'usermeta'                   => $meta( 'user_id', 'umeta_id' ),
		'woocommerce_order_itemmeta' => $meta( 'order_item_id', 'meta_id', 32 ),
		'automatewoo_log_meta'       => $meta( 'log_id', 'meta_id' ),
		'wc_orders_meta'             => array(
			'standard' => array(
				'PRIMARY'                      => 'PRIMARY KEY (id)',
				'meta_key_value'               => 'KEY (meta_key(50), meta_value(20))',
				'order_id_meta_key_meta_value' => 'KEY (order_id, meta_key(100), meta_value(82))',
			),
			'fast'     => array(
				'id'             => 'UNIQUE KEY (id)',
				'PRIMARY'        => 'PRIMARY KEY (order_id, meta_key, id)',
				'meta_key_value' => 'KEY (meta_key, meta_value(32), order_id, id)',
			),
		),
		'options'                    => array(
			'standard' => array(
				'PRIMARY'     => 'PRIMARY KEY (option_id)',
				'option_name' => 'UNIQUE KEY (option_name)',
				'autoload'    => 'KEY (autoload)',
			),
			'fast'     => array(
				'option_id' => 'UNIQUE KEY (option_id)',
				'PRIMARY'   => 'PRIMARY KEY (option_name)',
				'autoload'  => 'KEY (autoload)',
			),
		),
		'comments'                   => array(
			'standard' => array(
				'PRIMARY'                   => 'PRIMARY KEY (comment_ID)',
				'comment_post_ID'           => 'KEY (comment_post_ID)',
				'comment_approved_date_gmt' => 'KEY (comment_approved, comment_date_gmt)',
				'comment_date_gmt'          => 'KEY (comment_date_gmt)',
				'comment_parent'            => 'KEY (comment_parent)',
				'comment_author_email'      => 'KEY (comment_author_email(10))',
			),
			'fast'     => array(
				'comment_ID'                   => 'UNIQUE KEY (comment_ID)',
				'PRIMARY'                      => 'PRIMARY KEY (comment_post_ID, comment_ID)',
				'comment_approved_date_gmt'    => 'KEY (comment_approved, comment_date_gmt, comment_ID)',
				'comment_date_gmt'             => 'KEY (comment_date_gmt, comment_ID)',
				'comment_parent'               => 'KEY (comment_parent, comment_ID)',
				'comment_author_email'         => 'KEY (comment_author_email, comment_post_ID, comment_ID)',
				'comment_post_parent_approved' => 'KEY (comment_post_ID, comment_parent, comment_approved, comment_type, user_id, comment_date_gmt, comment_ID)',
			),
		),
		'commentmeta'                => array(
			'standard' => array(
				'PRIMARY'    => 'PRIMARY KEY (meta_id)',
				'comment_id' => 'KEY (comment_id)',
				'meta_key'   => 'KEY (meta_key(191))',
			),
			'fast'     => array(
				'meta_id'    => 'UNIQUE KEY (meta_id)',
				'PRIMARY'    => 'PRIMARY KEY (meta_key, comment_id, meta_id)',
				'comment_id' => 'KEY (comment_id, meta_key, meta_value(32))',
				'meta_value' => 'KEY (meta_value(32))',
			),
		),
		'users'                      => array(
			'standard' => array(
				'PRIMARY'        => 'PRIMARY KEY (ID)',
				'user_login_key' => 'KEY (user_login)',
				'user_nicename'  => 'KEY (user_nicename)',
				'user_email'     => 'KEY (user_email)',
			),
			'fast'     => array(
				'PRIMARY'        => 'PRIMARY KEY (ID)',
				'user_login_key' => 'KEY (user_login)',
				'user_nicename'  => 'KEY (user_nicename)',
				'user_email'     => 'KEY (user_email)',
				'display_name'   => 'KEY (display_name)',
			),
		),
	);
}
