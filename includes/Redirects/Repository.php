<?php
/**
 * Redirect storage, matching, loop detection, CSV.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Redirects;

use RankCraftSEO\Database\Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Redirects repository.
 */
final class Repository {

	public const CODES      = array( 301, 302, 307, 410, 451 );
	/** Match types implemented here. */
	public const CORE_MATCHES = array( 'exact', 'contains', 'starts', 'ends' );
	/** Match types that may be stored (`regex` is implemented by RankCraft SEO Pro). */
	public const MATCHES = array( 'exact', 'contains', 'starts', 'ends', 'regex' );

	/**
	 * Match types usable on this site. Free: exact, contains, starts with, ends with.
	 * RankCraft SEO Pro adds `regex` through `rankcraft_seo_redirect_match_types`.
	 * Rules of a type that is not available are kept but not applied.
	 *
	 * @return string[]
	 */
	public static function allowed_matches(): array {
		$m = (array) apply_filters( 'rankcraft_seo_redirect_match_types', array( 'exact', 'contains', 'starts', 'ends' ) );
		return array_values( array_intersect( self::MATCHES, $m ) );
	}
	public const CACHE_KEY  = 'nxseo_redirect_map';

	/**
	 * Normalize a source path for exact matching: path + sorted query, no host, no trailing slash, lowercase path.
	 *
	 * @param string $url URL or path.
	 */
	public static function normalize( string $url ): string {
		$url   = trim( $url );
		$parts = wp_parse_url( $url );
		$path  = (string) ( $parts['path'] ?? '/' );
		$home  = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '' !== $home && '/' !== $home && 0 === strpos( $path, rtrim( $home, '/' ) . '/' ) ) {
			$path = substr( $path, strlen( rtrim( $home, '/' ) ) ); // Sub-directory installs.
		}
		$path = '/' . ltrim( rawurldecode( $path ), '/' );
		$path = '/' === $path ? '/' : untrailingslashit( $path );
		$path = mb_strtolower( $path );
		if ( ! empty( $parts['query'] ) ) {
			parse_str( (string) $parts['query'], $q );
			ksort( $q );
			$path .= '?' . http_build_query( $q );
		}
		return $path;
	}

	/**
	 * Validate input; return clean row or WP_Error.
	 *
	 * @param array $in Input.
	 * @param int   $id Existing id (for loop/dupe checks).
	 * @return array|\WP_Error
	 */
	public static function validate( array $in, int $id = 0 ) {
		$match = (string) ( $in['match_type'] ?? 'exact' );
		$match = in_array( $match, self::MATCHES, true ) ? $match : 'exact';
		if ( ! in_array( $match, self::allowed_matches(), true ) ) {
			return new \WP_Error( 'nxseo_redirect_match', __( 'Regular-expression redirects are part of RankCraft SEO Pro.', 'rankcraft-seo' ), array( 'status' => 422 ) );
		}
		$code  = (int) ( $in['code'] ?? 301 );
		if ( ! in_array( $code, self::CODES, true ) ) {
			return new \WP_Error( 'nxseo_redirect_code', __( 'Choose 301, 302, 307, 410 or 451.', 'rankcraft-seo' ), array( 'status' => 422 ) );
		}
		$source = trim( (string) ( $in['source'] ?? '' ) );
		if ( '' === $source || strlen( $source ) > 2000 ) {
			return new \WP_Error( 'nxseo_redirect_source', __( 'Enter the source URL or path.', 'rankcraft-seo' ), array( 'status' => 422 ) );
		}
		if ( ! in_array( $match, self::CORE_MATCHES, true ) ) {
			/**
			 * Validate the source of a match type added by an extension.
			 * Return the source to store, or a WP_Error.
			 *
			 * @param string|\WP_Error|null $norm   Null when no extension handles the type.
			 * @param string                $source Raw source.
			 * @param string                $match  Match type.
			 */
			$norm = apply_filters( 'rankcraft_seo_redirect_validate_source', null, $source, $match );
			if ( is_wp_error( $norm ) ) {
				return $norm;
			}
			if ( ! is_string( $norm ) || '' === $norm ) {
				return new \WP_Error( 'nxseo_redirect_match', __( 'This match type is not available on this site.', 'rankcraft-seo' ), array( 'status' => 422 ) );
			}
		} elseif ( 'exact' !== $match ) {
			$norm = strtolower( trim( $source ) );
			if ( '' === $norm || in_array( $norm, array( '/', '/wp-admin', '/wp-login.php', '/wp-json' ), true ) ) {
				return new \WP_Error( 'nxseo_redirect_source', __( 'This pattern would match the whole site or a protected WordPress URL.', 'rankcraft-seo' ), array( 'status' => 422 ) );
			}
		} else {
			$norm = self::normalize( $source );
			if ( 0 === strpos( $norm, '/wp-admin' ) || 0 === strpos( $norm, '/wp-login.php' ) || 0 === strpos( $norm, '/wp-json' ) ) {
				return new \WP_Error( 'nxseo_redirect_protected', __( 'WordPress admin, login and REST URLs cannot be redirected.', 'rankcraft-seo' ), array( 'status' => 422 ) );
			}
		}
		$target = trim( (string) ( $in['target'] ?? '' ) );
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			$target = '';
		} else {
			if ( '' === $target ) {
				return new \WP_Error( 'nxseo_redirect_target', __( 'Enter the destination URL.', 'rankcraft-seo' ), array( 'status' => 422 ) );
			}
			if ( 0 === strpos( $target, '/' ) && 0 !== strpos( $target, '//' ) ) {
				$target = '/' . ltrim( $target, '/' );
			} elseif ( ! preg_match( '#^https?://[^\s/$.?\#].[^\s]*$#i', $target ) ) {
				return new \WP_Error( 'nxseo_redirect_target', __( 'The destination must be a path starting with / or a full http(s) URL.', 'rankcraft-seo' ), array( 'status' => 422 ) );
			}
			$target = esc_url_raw( $target, array( 'http', 'https' ) ) ?: ( 0 === strpos( $target, '/' ) ? $target : '' );
			if ( '' === $target ) {
				return new \WP_Error( 'nxseo_redirect_target', __( 'The destination URL is not valid.', 'rankcraft-seo' ), array( 'status' => 422 ) );
			}
			if ( 'exact' === $match && self::is_local( $target ) && self::normalize( $target ) === $norm ) {
				return new \WP_Error( 'nxseo_redirect_self', __( 'The destination is the same as the source.', 'rankcraft-seo' ), array( 'status' => 422 ) );
			}
		}
		$row = array(
			'source'     => $norm,
			'match_type' => $match,
			'target'     => $target,
			'code'       => $code,
			'status'     => 'inactive' === ( $in['status'] ?? 'active' ) ? 'inactive' : 'active',
			'notes'      => mb_substr( sanitize_text_field( (string) ( $in['notes'] ?? '' ) ), 0, 255 ),
		);
		$dupe = 'exact' === $match ? self::find_exact( $row['source'] ) : self::find_rule( $row['source'], $match );
		if ( $dupe && (int) $dupe['id'] !== $id ) {
			return new \WP_Error( 'nxseo_redirect_dupe', __( 'A redirect for this source already exists.', 'rankcraft-seo' ), array( 'status' => 409, 'existing' => (int) $dupe['id'] ) );
		}
		if ( 'exact' === $match && '' !== $target && self::creates_loop( $row['source'], $target, $id ) ) {
			return new \WP_Error( 'nxseo_redirect_loop', __( 'This redirect would create a loop with existing redirects.', 'rankcraft-seo' ), array( 'status' => 422 ) );
		}
		return $row;
	}

	/**
	 * Is a URL on this site?
	 *
	 * @param string $url URL.
	 */
	public static function is_local( string $url ): bool {
		if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			return true;
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return $host && strtolower( (string) $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Follow exact rules from target; loop if we come back to source (max 20 hops).
	 *
	 * @param string $source Normalized source.
	 * @param string $target Target.
	 * @param int    $ignore Row id being edited.
	 */
	public static function creates_loop( string $source, string $target, int $ignore = 0 ): bool {
		$seen = array( $source => true );
		$next = $target;
		for ( $i = 0; $i < 20; $i++ ) {
			if ( ! self::is_local( $next ) ) {
				return false;
			}
			$key = self::normalize( $next );
			if ( isset( $seen[ $key ] ) ) {
				return true;
			}
			$seen[ $key ] = true;
			$row          = self::find_exact( $key );
			if ( ! $row || (int) $row['id'] === $ignore || 'active' !== $row['status'] || '' === $row['target'] ) {
				return false;
			}
			$next = $row['target'];
		}
		return true; // Chain too long: treat as a loop.
	}

	/**
	 * Find exact row.
	 *
	 * @param string $norm Normalized source.
	 */
	public static function find_exact( string $norm ): ?array {
		global $wpdb;
		$t = Migrator::table( 'redirects' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE source_hash = %s AND match_type = 'exact' AND source = %s LIMIT 1", md5( $norm ), $norm ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Find a non-exact rule with the same source and match type.
	 *
	 * @param string $source Source as stored.
	 * @param string $match  Match type.
	 */
	public static function find_rule( string $source, string $match ): ?array {
		global $wpdb;
		$t = Migrator::table( 'redirects' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE match_type = %s AND source = %s LIMIT 1", $match, $source ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Get by id.
	 *
	 * @param int $id Id.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$t = Migrator::table( 'redirects' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A );
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * Output shape.
	 *
	 * @param array $r Row.
	 */
	public static function shape( array $r ): array {
		return array(
			'id'         => (int) $r['id'],
			'source'     => (string) $r['source'],
			'match_type' => (string) $r['match_type'],
			'target'     => (string) $r['target'],
			'code'       => (int) $r['code'],
			'status'     => (string) $r['status'],
			'hits'       => (int) $r['hits'],
			'last_hit'   => $r['last_hit'] ? gmdate( 'c', (int) strtotime( $r['last_hit'] . ' UTC' ) ) : null,
			'notes'      => (string) $r['notes'],
			'created_at' => gmdate( 'c', (int) strtotime( $r['created_at'] . ' UTC' ) ),
		);
	}

	/**
	 * Create.
	 *
	 * @param array $in Input.
	 * @return array|\WP_Error
	 */
	public static function create( array $in ) {
		global $wpdb;
		$row = self::validate( $in );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert( Migrator::table( 'redirects' ), $row + array( 'source_hash' => md5( $row['source'] ), 'hits' => 0, 'created_at' => $now, 'updated_at' => $now ) );
		$id = (int) $wpdb->insert_id; // Read before any other query resets it.
		self::flush();
		if ( ! $ok || ! $id ) {
			return new \WP_Error( 'nxseo_redirect_db', __( 'The redirect could not be saved.', 'rankcraft-seo' ), array( 'status' => 500 ) );
		}
		return self::get( $id );
	}

	/**
	 * Update.
	 *
	 * @param int   $id Id.
	 * @param array $in Input.
	 * @return array|\WP_Error
	 */
	public static function update( int $id, array $in ) {
		global $wpdb;
		$cur = self::get( $id );
		if ( ! $cur ) {
			return new \WP_Error( 'nxseo_not_found', __( 'Redirect not found.', 'rankcraft-seo' ), array( 'status' => 404 ) );
		}
		$row = self::validate( array_merge( $cur, $in ), $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( Migrator::table( 'redirects' ), $row + array( 'source_hash' => md5( $row['source'] ), 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
		self::flush();
		return self::get( $id );
	}

	/**
	 * Delete.
	 *
	 * @param int[] $ids Ids.
	 */
	public static function delete( array $ids ): int {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$t  = Migrator::table( 'redirects' );
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$n = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE id IN ($in)", ...$ids ) );
		self::flush();
		return $n;
	}

	/**
	 * Set status for many.
	 *
	 * @param int[]  $ids    Ids.
	 * @param string $status Status.
	 */
	public static function set_status( array $ids, string $status ): int {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$t      = Migrator::table( 'redirects' );
		$in     = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$status = 'inactive' === $status ? 'inactive' : 'active';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = %s WHERE id IN ($in)", $status, ...$ids ) );
		self::flush();
		return $n;
	}

	/**
	 * List.
	 *
	 * @param array $q Query args: search, status, match_type, page, per_page, orderby.
	 */
	public static function query( array $q ): array {
		global $wpdb;
		$t      = Migrator::table( 'redirects' );
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $q['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $q['search'] ) . '%';
			$where[]  = '(source LIKE %s OR target LIKE %s OR notes LIKE %s)';
			array_push( $params, $like, $like, $like );
		}
		if ( in_array( $q['status'] ?? '', array( 'active', 'inactive' ), true ) ) {
			$where[]  = 'status = %s';
			$params[] = $q['status'];
		}
		if ( in_array( $q['match_type'] ?? '', self::MATCHES, true ) ) {
			$where[]  = 'match_type = %s';
			$params[] = $q['match_type'];
		}
		$order = match ( $q['orderby'] ?? 'created' ) {
			'hits'     => 'hits DESC',
			'source'   => 'source ASC',
			'last_hit' => 'last_hit DESC',
			default    => 'id DESC',
		};
		$per   = max( 1, min( 200, (int) ( $q['per_page'] ?? 20 ) ) );
		$page  = max( 1, (int) ( $q['page'] ?? 1 ) );
		$w     = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- WHERE is built from fixed column clauses with placeholders only.
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$w}", ...$params ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$w} ORDER BY {$order} LIMIT %d OFFSET %d", ...array_merge( $params, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => array_map( array( self::class, 'shape' ), $rows ?: array() ),
			'total' => $total,
			'pages' => (int) ceil( $total / $per ),
		);
	}

	/**
	 * Active rules, cached: exact map + regex list.
	 */
	public static function active_rules(): array {
		$cached = wp_cache_get( self::CACHE_KEY, 'nexpress_seo' );
		if ( false === $cached ) {
			$cached = get_transient( self::CACHE_KEY );
		}
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$t     = Migrator::table( 'redirects' );
		$rules = array( 'exact' => array(), 'contains' => array(), 'starts' => array(), 'ends' => array() );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $wpdb->get_results( "SELECT id, source, match_type, target, code FROM {$t} WHERE status = 'active'", ARRAY_A ) as $r ) {
			$entry = array( (int) $r['id'], (string) $r['target'], (int) $r['code'], (string) $r['source'] );
			if ( 'exact' === $r['match_type'] ) {
				$rules['exact'][ $r['source'] ] = $entry;
			} elseif ( in_array( $r['match_type'], self::MATCHES, true ) ) {
				$rules[ $r['match_type'] ][] = $entry;
			}
		}
		set_transient( self::CACHE_KEY, $rules, DAY_IN_SECONDS );
		wp_cache_set( self::CACHE_KEY, $rules, 'nexpress_seo' );
		return $rules;
	}

	/**
	 * Clear rule cache.
	 */
	public static function flush(): void {
		delete_transient( self::CACHE_KEY );
		wp_cache_delete( self::CACHE_KEY, 'nexpress_seo' );
	}

	/**
	 * Match a request path. Returns [id, target, code] or null.
	 *
	 * @param string $request_uri Request URI.
	 */
	public static function match( string $request_uri ): ?array {
		$rules = self::active_rules();
		$norm  = self::normalize( $request_uri );
		if ( isset( $rules['exact'][ $norm ] ) ) {
			[ $id, $target, $code ] = $rules['exact'][ $norm ];
			return array( $id, $target, $code );
		}
		$path_only = strtok( $norm, '?' );
		if ( $path_only !== $norm && isset( $rules['exact'][ $path_only ] ) ) {
			[ $id, $target, $code ] = $rules['exact'][ $path_only ];
			return array( $id, $target, $code );
		}
		$path    = strtolower( (string) $path_only );
		$allowed = self::allowed_matches();
		foreach ( array( 'starts', 'ends', 'contains' ) as $type ) {
			if ( ! in_array( $type, $allowed, true ) ) {
				continue;
			}
			foreach ( $rules[ $type ] ?? array() as [ $id, $target, $code, $needle ] ) {
				$hit = ( 'starts' === $type && 0 === strpos( $path, $needle ) )
					|| ( 'ends' === $type && substr( $path, -strlen( $needle ) ) === $needle )
					|| ( 'contains' === $type && false !== strpos( $path, $needle ) );
				if ( $hit && ( '' === $target || self::normalize( $target ) !== $path ) ) {
					return array( $id, $target, $code );
				}
			}
		}
		foreach ( array_diff( $allowed, self::CORE_MATCHES ) as $type ) {
			if ( empty( $rules[ $type ] ) ) {
				continue;
			}
			/**
			 * Match a request against rules of a type added by an extension.
			 *
			 * @param array|null $hit         [id, target, code] or null.
			 * @param array      $rules       Active rules of this type: [id, target, code, source].
			 * @param string     $request_uri Request URI.
			 * @param string     $type        Match type.
			 */
			$hit = apply_filters( 'rankcraft_seo_redirect_match', null, $rules[ $type ], $request_uri, $type );
			if ( is_array( $hit ) && 3 === count( $hit ) ) {
				return array( (int) $hit[0], (string) $hit[1], (int) $hit[2] );
			}
		}
		return null;
	}

	/**
	 * Count a hit.
	 *
	 * @param int $id Id.
	 */
	public static function hit( int $id ): void {
		global $wpdb;
		$t = Migrator::table( 'redirects' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET hits = hits + 1, last_hit = %s WHERE id = %d", current_time( 'mysql', true ), $id ) );
	}

	/**
	 * Stats.
	 */
	public static function stats(): array {
		global $wpdb;
		$t = Migrator::table( 'redirects' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$r = $wpdb->get_row( "SELECT COUNT(*) AS total, SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) AS active, COALESCE(SUM(hits),0) AS hits FROM {$t}", ARRAY_A );
		return array_map( 'intval', (array) $r );
	}

	/**
	 * CSV export (source,target,code,match_type,status,notes,hits).
	 */
	public static function export_csv(): string {
		global $wpdb;
		$t   = Migrator::table( 'redirects' );
		$fh  = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $fh, array( 'source', 'target', 'code', 'match_type', 'status', 'notes', 'hits' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $wpdb->get_results( "SELECT * FROM {$t} ORDER BY id ASC", ARRAY_A ) as $r ) {
			$row = array( $r['source'], $r['target'], $r['code'], $r['match_type'], $r['status'], $r['notes'], $r['hits'] );
			// Neutralize spreadsheet formula injection.
			$row = array_map( static fn( $v ) => preg_match( '/^[=+\-@\t\r]/', (string) $v ) ? "'" . $v : $v, $row );
			fputcsv( $fh, $row );
		}
		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $csv;
	}

	/**
	 * CSV import. Columns by header name; source,target required (code defaults 301).
	 *
	 * @param string $csv CSV text.
	 * @param bool   $update_existing Update rows with the same source.
	 */
	public static function import_csv( string $csv, bool $update_existing ): array {
		$fh = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $fh, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		rewind( $fh );
		$header = fgetcsv( $fh );
		$map    = array();
		foreach ( (array) $header as $i => $h ) {
			$map[ strtolower( trim( (string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF" ) ) ] = $i;
		}
		$result = array( 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array() );
		if ( ! isset( $map['source'] ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$result['errors'][] = __( 'The first row must be a header containing at least "source" and "target".', 'rankcraft-seo' );
			return $result;
		}
		$line = 1;
		while ( false !== ( $cols = fgetcsv( $fh ) ) ) {
			++$line;
			if ( $line > 20001 ) {
				$result['errors'][] = __( 'Stopped after 20,000 rows.', 'rankcraft-seo' );
				break;
			}
			$get = static fn( $k ) => isset( $map[ $k ], $cols[ $map[ $k ] ] ) ? ltrim( (string) $cols[ $map[ $k ] ], "'" ) : '';
			$in  = array(
				'source'     => $get( 'source' ),
				'target'     => $get( 'target' ),
				'code'       => $get( 'code' ) ?: 301,
				'match_type' => $get( 'match_type' ) ?: 'exact',
				'status'     => $get( 'status' ) ?: 'active',
				'notes'      => $get( 'notes' ),
			);
			if ( '' === trim( $in['source'] ) ) {
				continue;
			}
			$existing = 'exact' === $in['match_type'] ? self::find_exact( self::normalize( $in['source'] ) ) : null;
			if ( $existing ) {
				if ( ! $update_existing ) {
					++$result['skipped'];
					continue;
				}
				$r = self::update( (int) $existing['id'], $in );
				is_wp_error( $r ) ? $result['errors'][] = sprintf( 'Line %d: %s', $line, $r->get_error_message() ) : ++$result['updated'];
				continue;
			}
			$r = self::create( $in );
			is_wp_error( $r ) ? $result['errors'][] = sprintf( 'Line %d: %s', $line, $r->get_error_message() ) : ++$result['created'];
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$result['errors'] = array_slice( $result['errors'], 0, 50 );
		return $result;
	}
}
