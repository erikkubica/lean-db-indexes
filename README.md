# Lean DB Indexes

High-performance database keys for WordPress and WooCommerce tables. Enable, check and revert per table. WP-CLI included. No nags.

Requires at least 6.4 · Tested up to 7.2 · Requires PHP 7.4  
License: GPL-2.0-or-later

## Install

Download the [latest release](https://github.com/erikkubica/lean-db-indexes/releases/latest) zip and upload it under Plugins › Add New, or with Composer:

```bash
composer config repositories.lean-db-indexes vcs https://github.com/erikkubica/lean-db-indexes
composer require erikkubica/lean-db-indexes
```

## Description
WordPress ships with keys (indexes) that suit small sites. On sites with many posts, products, orders or users, the meta tables become the bottleneck. This plugin swaps those keys for better ones, one `ALTER TABLE` per table, and can put the WordPress standard keys back at any time.

* Tools › Database indexes: rows, size, engine / row format and key status per table, with Enable / Revert per table and Enable all.
* WP-CLI: `wp lean-db-indexes status|enable|disable|upgrade|repair`, with `--dry-run` to print the SQL.
* Site Health › Info: a "Database indexes" section.
* Online DDL: changes run with `ALGORITHM=INPLACE, LOCK=NONE` where the server supports it, plain `ALTER TABLE` otherwise. Each change is timed.
* Keys added by other plugins (for example WooCommerce's `woo_idx_*` keys) are left alone.
* Switching from Index WP MySQL For Speed is seamless: the definitions are the same, so tables already rekeyed by it are recognised as enabled and nothing is altered.
* No settings to configure, no external requests, no tracking, no ads.

### Tables and keys
Meta tables (`postmeta`, `termmeta`, `usermeta`, `woocommerce_order_itemmeta`, `wc_orders_meta`, `automatewoo_log_meta`):

* Primary key becomes `(object_id, meta_key, meta_id)`. Rows of one object are stored together on disk, so "all meta of post 123" and "meta X of post 123" read a few adjacent pages instead of jumping around the table.
* `meta_id` keeps a UNIQUE key, so it stays a valid AUTO_INCREMENT column and ids remain unique.
* `meta_key` key becomes `(meta_key, meta_value(32), object_id, meta_id)`: lookups by key and value (meta queries, `get_posts( array( 'meta_key' => ... ) )`, WooCommerce SKU lookups) are served from the index alone.
* `meta_value(32), meta_id`: lookups by value alone.
* `meta_key` must not be NULL: the column becomes NOT NULL as part of the primary key. Tables with NULL meta keys are refused with a message.

`posts`: `post_name` without prefix, `post_parent` and `post_author` keys extended with type and status, `type_status_date` covers the author, plus `(post_type, post_status, post_date_gmt)` and `(post_type, post_status, post_modified_gmt)` for feeds, sitemaps and admin lists.

`options`: primary key on `option_name` (every `get_option()` is a primary key lookup), `option_id` kept as UNIQUE.

`comments`: primary key `(comment_post_ID, comment_ID)`, keys extended with `comment_ID` and a covering key for comment lists. `commentmeta`: primary key `(meta_key, comment_id, meta_id)`.

`users`: adds a `display_name` key (user search and admin user lists).

Standard keys are those of the WordPress 7.2 and WooCommerce schemas.

### Requirements
MySQL 5.7+ or MariaDB 10.3+, tables using InnoDB with the DYNAMIC or COMPRESSED row format (needed for keys on full `varchar(255)` columns). Tables in another format are refused with a message and get an "Upgrade to InnoDB / DYNAMIC" button (or `wp lean-db-indexes upgrade <table>`).

### Database upgrades
WordPress and WooCommerce update their tables with `dbDelta()`, which would try to add the standard keys back (duplicating keys such as `postmeta.post_id`). The plugin does two things:

1. It filters `dbdelta_create_queries`: for tables with high-performance keys, key lines that the definitions know about (and the PRIMARY KEY line) are removed from the CREATE TABLE statement before dbDelta compares it. New columns and any new key that core or WooCommerce introduce still pass through. This covers WooCommerce updates, the WooCommerce "Verify base database tables" tool, automatic core updates and `wp core update-db`.
2. The "Database Update Required" screen (`wp-admin/upgrade.php`) runs without plugins, so the filter cannot act there. The plugin remembers `db_version` and `woocommerce_db_version`; when either changes (and after `upgrader_process_complete`), the next admin request re-applies the high-performance keys on tables where they were enabled and dropped. `wp lean-db-indexes repair` does the same on demand.

The plugin never writes to `mu-plugins`, so it works on Bedrock and read-only installs. If you want the filter active during the upgrade screen as well, add a must-use plugin that requires this plugin's main file.

### WP-CLI
* `wp lean-db-indexes status [--format=table|csv|json|yaml]`
* `wp lean-db-indexes enable [<table>...] [--all] [--dry-run]`
* `wp lean-db-indexes disable [<table>...] [--all] [--dry-run]` (revert to standard keys)
* `wp lean-db-indexes upgrade [<table>...] [--all] [--dry-run]` (convert to InnoDB / DYNAMIC)
* `wp lean-db-indexes repair`

Table names are given without prefix, e.g. `postmeta`. Use WP-CLI for tables with millions of rows: no web server timeouts.

### Filters and constants
* `lean_db_indexes_definitions` (array): table => `standard` and `fast` key sets. Add tables or change keys. See `includes/definitions.php` for the format.
* `lean_db_indexes_large_rows` (int, default 1000000): row count above which the screen recommends WP-CLI.
* `lean_db_indexes_auto_repair` (bool) or the constant `LEAN_DB_INDEXES_AUTO_REPAIR` (default true): re-apply keys after database version changes.

### Multisite
Each site manages its own tables on its own Tools screen. The global `users` and `usermeta` tables are shown on the main site only.

### Credits
Key definitions adapted from [Index WP MySQL For Speed](https://wordpress.org/plugins/index-wp-mysql-for-speed/) by Oliver Jones and Rick James (GPL-2.0-or-later).

## Frequently Asked Questions
### Is it safe?
Keys only change how data is found, never the data. Each table is changed in one atomic statement, and every change can be reverted. Take a database backup first anyway, as with any schema change.

### How do I uninstall?
Uninstalling removes the plugin's options but keeps the keys (they keep working without the plugin). To restore the standard keys, run `wp lean-db-indexes disable --all` (or Revert per table) before uninstalling.

## Changelog
### 1.1.0
* Settings link on the Plugins screen.
* Translations for 17 locales.

### 1.0.0
* First release.
