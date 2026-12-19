<?php
/**
 * Statistics table repository.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Statistics storage.
 */
class Resanyar_Stats {

	const DB_VERSION = '1.0.0';
	const DB_OPTION  = 'resanyar_db_version';
	const PER_PAGE   = 20;

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'resanyar_stats';
	}

	/**
	 * Create or update the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		$table           = self::table();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			post_id BIGINT(20) UNSIGNED NOT NULL,
			platform VARCHAR(50) NOT NULL,
			status VARCHAR(20) NOT NULL,
			error_message TEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY platform (platform),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( self::DB_OPTION, self::DB_VERSION );
	}

	/**
	 * Create the table when needed (e.g. after an update).
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( get_option( self::DB_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Record one send attempt.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $platform Platform key.
	 * @param string $status   success|error.
	 * @param string $error    Error message.
	 * @return void
	 */
	public static function add( $post_id, $platform, $status, $error = '' ) {
		global $wpdb;

		$wpdb->insert(
			self::table(),
			array(
				'post_id'       => absint( $post_id ),
				'platform'      => sanitize_key( $platform ),
				'status'        => sanitize_key( $status ),
				'error_message' => sanitize_textarea_field( $error ),
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Query log rows.
	 *
	 * @param array $args Arguments: platform, status, per_page, page.
	 * @return array
	 */
	public static function query( array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'platform' => '',
				'status'   => '',
				'per_page' => self::PER_PAGE,
				'page'     => 1,
			)
		);

		$where  = array( '1=1' );
		$params = array();

		if ( $args['platform'] ) {
			$where[]  = 'platform = %s';
			$params[] = sanitize_key( $args['platform'] );
		}

		if ( $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( $args['status'] );
		}

		$where_sql = implode( ' AND ', $where );
		$table     = self::table();

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );

		$per_page = max( 1, absint( $args['per_page'] ) );
		$page     = max( 1, absint( $args['page'] ) );
		$offset   = ( $page - 1 ) * $per_page;

		$list_sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$list_args = array_merge( $params, array( $per_page, $offset ) );
		$rows      = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_args ), ARRAY_A );

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Totals grouped by platform and status.
	 *
	 * @return array<string, array<string, int>>
	 */
	public static function summary() {
		global $wpdb;

		$table = self::table();
		$rows  = $wpdb->get_results( "SELECT platform, status, COUNT(*) AS total FROM {$table} GROUP BY platform, status", ARRAY_A );

		$summary = array();
		if ( ! is_array( $rows ) ) {
			return $summary;
		}

		foreach ( $rows as $row ) {
			$platform = $row['platform'];
			if ( ! isset( $summary[ $platform ] ) ) {
				$summary[ $platform ] = array(
					'success' => 0,
					'error'   => 0,
				);
			}
			$summary[ $platform ][ $row['status'] ] = (int) $row['total'];
		}

		return $summary;
	}

	/**
	 * Overall totals.
	 *
	 * @return array{success:int,error:int}
	 */
	public static function totals() {
		$totals = array(
			'success' => 0,
			'error'   => 0,
		);

		foreach ( self::summary() as $row ) {
			$totals['success'] += isset( $row['success'] ) ? $row['success'] : 0;
			$totals['error']   += isset( $row['error'] ) ? $row['error'] : 0;
		}

		return $totals;
	}

	/**
	 * Recent rows.
	 *
	 * @param int $limit Number of rows.
	 * @return array
	 */
	public static function recent( $limit = 5 ) {
		$result = self::query( array( 'per_page' => absint( $limit ), 'page' => 1 ) );
		return $result['rows'];
	}

	/**
	 * Delete all rows.
	 *
	 * @return void
	 */
	public static function delete_all() {
		global $wpdb;

		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from $wpdb->prefix.
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}
}
