<?php
/**
 * Import SEO data from Yoast SEO, Rank Math and All in One SEO.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Integrations;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Database\Migrator;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\Metadata\TermMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the other plugins' data straight from the database (they do not need
 * to be active). Every overwritten value is backed up per batch so the import
 * can be rolled back.
 */
final class Importer {

	public const BATCH_SIZE = 200;

	/**
	 * Supported sources.
	 */
	public static function sources(): array {
		return array(
			'yoast'    => 'Yoast SEO',
			'rankmath' => 'Rank Math SEO',
			'aioseo'   => 'All in One SEO',
			'seopress' => 'SEOPress',
		);
	}

	/**
	 * Post meta key maps: source key => RankCraft field.
	 *
	 * @param string $source Source.
	 */
	private static function post_map( string $source ): array {
		switch ( $source ) {
			case 'yoast':
				return array(
					'_yoast_wpseo_title'                 => 'title',
					'_yoast_wpseo_metadesc'              => 'description',
					'_yoast_wpseo_focuskw'               => 'focus_keyword',
					'_yoast_wpseo_canonical'             => 'canonical',
					'_yoast_wpseo_meta-robots-noindex'   => 'noindex',
					'_yoast_wpseo_meta-robots-nofollow'  => 'nofollow',
					'_yoast_wpseo_meta-robots-adv'       => '__robots_adv',
					'_yoast_wpseo_opengraph-title'       => 'og_title',
					'_yoast_wpseo_opengraph-description' => 'og_description',
					'_yoast_wpseo_opengraph-image'       => 'og_image',
					'_yoast_wpseo_twitter-title'         => 'twitter_title',
					'_yoast_wpseo_twitter-description'   => 'twitter_description',
					'_yoast_wpseo_twitter-image'         => 'twitter_image',
					'_yoast_wpseo_bctitle'               => 'breadcrumb_title',
					'_yoast_wpseo_schema_article_type'   => 'schema_type',
				);
			case 'rankmath':
				return array(
					'rank_math_title'                => 'title',
					'rank_math_description'          => 'description',
					'rank_math_focus_keyword'        => 'focus_keyword',
					'rank_math_canonical_url'        => 'canonical',
					'rank_math_robots'               => '__robots_list',
					'rank_math_facebook_title'       => 'og_title',
					'rank_math_facebook_description' => 'og_description',
					'rank_math_facebook_image'       => 'og_image',
					'rank_math_twitter_title'        => 'twitter_title',
					'rank_math_twitter_description'  => 'twitter_description',
					'rank_math_twitter_image'        => 'twitter_image',
					'rank_math_breadcrumb_title'     => 'breadcrumb_title',
				);
			case 'seopress':
				return array(
					'_seopress_titles_title'         => 'title',
					'_seopress_titles_desc'          => 'description',
					'_seopress_analysis_target_kw'   => 'focus_keyword',
					'_seopress_robots_canonical'     => 'canonical',
					'_seopress_robots_index'         => '__sp_noindex',
					'_seopress_robots_follow'        => '__sp_nofollow',
					'_seopress_robots_archive'       => '__sp_noarchive',
					'_seopress_robots_snippet'       => '__sp_nosnippet',
					'_seopress_robots_imageindex'    => '__sp_noimageindex',
					'_seopress_social_fb_title'      => 'og_title',
					'_seopress_social_fb_desc'       => 'og_description',
					'_seopress_social_fb_img'        => 'og_image',
					'_seopress_social_twitter_title' => 'twitter_title',
					'_seopress_social_twitter_desc'  => 'twitter_description',
					'_seopress_social_twitter_img'   => 'twitter_image',
					'_seopress_robots_breadcrumbs'   => 'breadcrumb_title',
				);
		}
		return array();
	}

	/**
	 * Is source data present?
	 *
	 * @param string $source Source.
	 */
	public static function detected( string $source ): bool {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( 'aioseo' === $source ) {
			$table = $wpdb->prefix . 'aioseo_posts';
			return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		}
		$keys = array_keys( self::post_map( $source ) );
		if ( ! $keys ) {
			return false;
		}
		$in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> '' LIMIT 1", $keys ) )
			|| ( 'yoast' === $source && (bool) get_option( 'wpseo_taxonomy_meta' ) )
			|| ( 'rankmath' === $source && (bool) get_option( 'rank-math-options-titles' ) )
			|| ( 'seopress' === $source && (bool) get_option( 'seopress_titles_option_name' ) );
		// phpcs:enable
	}

	/**
	 * Object IDs holding source data.
	 *
	 * @param string $source Source.
	 * @return int[]
	 */
	private static function post_ids( string $source ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( 'aioseo' === $source ) {
			if ( ! self::detected( 'aioseo' ) ) {
				return array();
			}
			$table = $wpdb->prefix . 'aioseo_posts';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT a.post_id FROM {$table} a INNER JOIN {$wpdb->posts} p ON p.ID = a.post_id ORDER BY a.post_id" ) );
		}
		$keys = array_keys( self::post_map( $source ) );
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ($in) AND m.meta_value <> '' ORDER BY m.post_id", $keys ) ) );
		// phpcs:enable
	}

	/**
	 * Term data: term_id => [field => value].
	 *
	 * @param string $source Source.
	 */
	private static function term_data( string $source ): array {
		global $wpdb;
		$out = array();
		if ( 'yoast' === $source ) {
			$map = array(
				'wpseo_title'                 => 'title',
				'wpseo_desc'                  => 'description',
				'wpseo_focuskw'               => 'focus_keyword',
				'wpseo_canonical'             => 'canonical',
				'wpseo_noindex'               => 'noindex',
				'wpseo_opengraph-title'       => 'og_title',
				'wpseo_opengraph-description' => 'og_description',
				'wpseo_opengraph-image'       => 'og_image',
				'wpseo_bctitle'               => 'breadcrumb_title',
			);
			foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) {
				foreach ( (array) $terms as $term_id => $data ) {
					foreach ( $map as $from => $to ) {
						if ( isset( $data[ $from ] ) && '' !== $data[ $from ] && 'default' !== $data[ $from ] ) {
							$value = $data[ $from ];
							if ( 'noindex' === $to ) {
								$value = 'noindex' === $value ? '1' : ( 'index' === $value ? '0' : '' );
							} else {
								$value = self::convert_vars( 'yoast', (string) $value );
							}
							$out[ (int) $term_id ][ $to ] = $value;
						}
					}
				}
			}
		} elseif ( 'rankmath' === $source || 'seopress' === $source ) {
			$keys = array_keys( self::post_map( $source ) );
			$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key IN ($in) AND meta_value <> ''", $keys ) );
			$map  = self::post_map( $source );
			foreach ( (array) $rows as $r ) {
				foreach ( self::map_value( $source, $map[ $r->meta_key ], $r->meta_value ) as $field => $value ) {
					if ( in_array( $field, TermMeta::keys(), true ) ) {
						$out[ (int) $r->term_id ][ $field ] = $value;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Collect RankCraft values for a post from a source.
	 *
	 * @param string $source  Source.
	 * @param int    $post_id Post.
	 */
	private static function post_values( string $source, int $post_id ): array {
		global $wpdb;
		$out = array();
		if ( 'aioseo' === $source ) {
			$table = $wpdb->prefix . 'aioseo_posts';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d", $post_id ), ARRAY_A );
			if ( ! $row ) {
				return array();
			}
			$simple = array(
				'title'               => 'title',
				'description'         => 'description',
				'canonical_url'       => 'canonical',
				'og_title'            => 'og_title',
				'og_description'      => 'og_description',
				'og_image_custom_url' => 'og_image',
				'twitter_title'       => 'twitter_title',
				'twitter_description' => 'twitter_description',
				'twitter_image_custom_url' => 'twitter_image',
			);
			foreach ( $simple as $col => $field ) {
				if ( isset( $row[ $col ] ) && '' !== (string) $row[ $col ] ) {
					$out[ $field ] = self::convert_vars( 'aioseo', (string) $row[ $col ] );
				}
			}
			if ( ! empty( $row['keyphrases'] ) ) {
				$kp = json_decode( (string) $row['keyphrases'], true );
				if ( ! empty( $kp['focus']['keyphrase'] ) ) {
					$out['focus_keyword'] = (string) $kp['focus']['keyphrase'];
				}
			}
			if ( isset( $row['robots_default'] ) && ! (int) $row['robots_default'] ) {
				if ( ! empty( $row['robots_noindex'] ) ) {
					$out['noindex'] = '1';
				}
				foreach ( array( 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' ) as $flag ) {
					if ( ! empty( $row[ 'robots_' . $flag ] ) ) {
						$out[ $flag ] = true;
					}
				}
			}
			return $out;
		}
		$map = self::post_map( $source );
		foreach ( $map as $key => $field ) {
			$raw = get_post_meta( $post_id, $key, true );
			if ( '' === $raw || null === $raw || array() === $raw ) {
				continue;
			}
			foreach ( self::map_value( $source, $field, $raw ) as $f => $v ) {
				$out[ $f ] = $v;
			}
		}
		if ( 'rankmath' === $source ) {
			$schema = self::rankmath_schema( $post_id );
			if ( '' !== $schema ) {
				$out['schema'] = $schema;
			}
		}
		return $out;
	}

	/**
	 * Map Rank Math's per-post schema (rank_math_schema_{Type} meta) to the Free
	 * per-post schema when the type is one RankCraft offers. Properties with the
	 * same schema.org name are copied; anything still required shows as missing
	 * in the editor and the schema is not printed until completed.
	 *
	 * @param int $post_id Post.
	 */
	private static function rankmath_schema( int $post_id ): string {
		$types = array_keys( \RankCraftSEO\Schema\Types::available() );
		foreach ( (array) get_post_meta( $post_id ) as $key => $values ) {
			if ( 0 !== strpos( (string) $key, 'rank_math_schema_' ) ) {
				continue;
			}
			$data = maybe_unserialize( $values[0] ?? '' );
			$type = is_array( $data ) ? (string) ( $data['@type'] ?? substr( (string) $key, 17 ) ) : '';
			$type = 'Music' === $type || 'MusicGroup' === $type ? 'MusicAlbum' : $type;
			if ( ! is_array( $data ) || ! in_array( $type, $types, true ) ) {
				continue;
			}
			$mapped = array();
			foreach ( $data as $prop => $value ) {
				if ( is_string( $value ) || is_numeric( $value ) ) {
					$mapped[ (string) $prop ] = self::convert_vars( 'rankmath', (string) $value );
				}
			}
			if ( isset( $data['image']['url'] ) ) {
				$mapped['image'] = (string) $data['image']['url'];
			}
			if ( isset( $data['headline'] ) && ! isset( $mapped['name'] ) ) {
				$mapped['name'] = self::convert_vars( 'rankmath', (string) $data['headline'] );
			}
			return (string) wp_json_encode( array( 'type' => $type, 'data' => $mapped ) );
		}
		return '';
	}

	/**
	 * Convert one source value to RankCraft field(s).
	 *
	 * @param string $source Source.
	 * @param string $field  Target or pseudo field.
	 * @param mixed  $raw    Raw value.
	 */
	private static function map_value( string $source, string $field, $raw ): array {
		switch ( $field ) {
			case 'noindex':
				// Yoast: 1 = noindex, 2 = index, 0/'' = default.
				return '1' === (string) $raw ? array( 'noindex' => '1' ) : ( '2' === (string) $raw ? array( 'noindex' => '0' ) : array() );
			case 'nofollow':
				return '1' === (string) $raw ? array( 'nofollow' => true ) : array();
			case '__robots_adv':
				$out = array();
				foreach ( explode( ',', (string) $raw ) as $flag ) {
					$flag = trim( $flag );
					if ( in_array( $flag, array( 'noarchive', 'nosnippet', 'noimageindex' ), true ) ) {
						$out[ $flag ] = true;
					}
				}
				return $out;
			case '__robots_list':
				$list = maybe_unserialize( $raw );
				$out  = array();
				foreach ( (array) $list as $flag ) {
					if ( 'noindex' === $flag ) {
						$out['noindex'] = '1';
					} elseif ( in_array( $flag, array( 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' ), true ) ) {
						$out[ $flag ] = true;
					}
				}
				return $out;
			case '__sp_noindex':
				return 'yes' === (string) $raw ? array( 'noindex' => '1' ) : array();
			case '__sp_nofollow':
			case '__sp_noarchive':
			case '__sp_nosnippet':
			case '__sp_noimageindex':
				return 'yes' === (string) $raw ? array( substr( $field, 5 ) => true ) : array();
			case 'focus_keyword':
				$kw = trim( explode( ',', (string) $raw )[0] );
				return '' !== $kw ? array( 'focus_keyword' => $kw ) : array();
			case 'schema_type':
				$type = preg_replace( '/[^A-Za-z]/', '', (string) $raw );
				return in_array( $type, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) ? array( 'schema_type' => $type ) : array();
			default:
				return array( $field => self::convert_vars( $source, (string) $raw ) );
		}
	}

	/**
	 * Translate template variables to RankCraft syntax.
	 *
	 * @param string $source Source.
	 * @param string $text   Text.
	 */
	public static function convert_vars( string $source, string $text ): string {
		if ( 'yoast' === $source ) {
			$text = str_replace( array( '%%primary_category%%', '%%focuskw%%', '%%sitedesc%%', '%%pagenumber%%', '%%currentdate%%', '%%name%%', '%%term_title%%', '%%category_description%%', '%%tag_description%%' ), array( '%%category%%', '%%focus_keyword%%', '%%tagline%%', '%%page%%', '%%date%%', '%%author%%', '%%term%%', '%%term_description%%', '%%term_description%%' ), $text );
			return (string) preg_replace( '/%%cf_([A-Za-z0-9_\-]+)%%/', '%%custom_field:$1%%', $text );
		}
		if ( 'rankmath' === $source ) {
			$map = array(
				'%title%' => '%%title%%', '%sitename%' => '%%sitename%%', '%sitedesc%' => '%%tagline%%', '%sep%' => '%%sep%%',
				'%excerpt%' => '%%excerpt%%', '%category%' => '%%category%%', '%primary_category%' => '%%category%%', '%focuskw%' => '%%focus_keyword%%',
				'%page%' => '%%page%%', '%term%' => '%%term%%', '%term_description%' => '%%term_description%%', '%name%' => '%%author%%',
				'%date%' => '%%date%%', '%modified%' => '%%modified%%', '%currentyear%' => '%%currentyear%%', '%search_query%' => '%%searchphrase%%',
				'%seo_title%' => '%%title%%', '%seo_description%' => '%%excerpt%%',
			);
			$text = strtr( $text, $map );
			return (string) preg_replace( '/(?<!%)%customfield\(([A-Za-z0-9_\-]+)\)%(?!%)/', '%%custom_field:$1%%', $text );
		}
		if ( 'seopress' === $source ) {
			$map = array(
				'%%post_title%%' => '%%title%%', '%%sitetitle%%' => '%%sitename%%', '%%sitedesc%%' => '%%tagline%%', '%%tagline%%' => '%%tagline%%',
				'%%post_excerpt%%' => '%%excerpt%%', '%%post_category%%' => '%%category%%', '%%_category_title%%' => '%%term%%', '%%term_title%%' => '%%term%%',
				'%%tag_title%%' => '%%term%%', '%%_category_description%%' => '%%term_description%%', '%%term_description%%' => '%%term_description%%',
				'%%tag_description%%' => '%%term_description%%', '%%current_pagination%%' => '%%page%%', '%%page%%' => '%%page%%', '%%post_author%%' => '%%author%%',
				'%%post_date%%' => '%%date%%', '%%target_keyword%%' => '%%focus_keyword%%', '%%search_keywords%%' => '%%searchphrase%%', '%%currentyear%%' => '%%currentyear%%',
			);
			return strtr( $text, $map );
		}
		if ( 'aioseo' === $source ) {
			$map = array(
				'#post_title' => '%%title%%', '#site_title' => '%%sitename%%', '#tagline' => '%%tagline%%', '#separator_sa' => '%%sep%%',
				'#post_excerpt_only' => '%%excerpt%%', '#post_excerpt' => '%%excerpt%%', '#post_content' => '%%excerpt%%', '#taxonomy_title' => '%%term%%', '#taxonomy_description' => '%%term_description%%',
				'#current_year' => '%%currentyear%%', '#author_name' => '%%author%%', '#author_first_name' => '%%author%%', '#post_date' => '%%date%%', '#page_number' => '%%page%%',
				'#categories' => '%%category%%', '#search_term' => '%%searchphrase%%',
			);
			uksort( $map, static fn( $a, $b ) => strlen( $b ) - strlen( $a ) );
			return strtr( $text, $map );
		}
		return $text;
	}

	/**
	 * Preview counts and duplicates.
	 *
	 * @param string $source Source.
	 */
	public static function preview( string $source ): array {
		$ids        = self::post_ids( $source );
		$duplicates = 0;
		$sample     = array();
		foreach ( $ids as $i => $id ) {
			$values = self::post_values( $source, $id );
			if ( ! $values ) {
				continue;
			}
			$existing = PostMeta::all( $id );
			foreach ( $values as $field => $v ) {
				if ( ! empty( $existing[ $field ] ) && $existing[ $field ] !== $v ) {
					++$duplicates;
					break;
				}
			}
			if ( count( $sample ) < 5 ) {
				$sample[] = array(
					'id'     => $id,
					'title'  => get_the_title( $id ),
					'values' => $values,
				);
			}
			if ( $i > 5000 ) {
				break; // Bound the preview cost on huge sites.
			}
		}
		$terms = self::term_data( $source );
		return array(
			'source'     => $source,
			'label'      => self::sources()[ $source ] ?? $source,
			'detected'   => self::detected( $source ),
			'posts'      => count( $ids ),
			'terms'      => count( $terms ),
			'duplicates' => $duplicates,
			'settings'   => in_array( $source, array( 'yoast', 'rankmath' ), true ),
			'sample'     => $sample,
		);
	}

	/**
	 * Import one batch. Call repeatedly with increasing $offset until done.
	 *
	 * @param string $source    Source.
	 * @param string $batch     Batch id ('' to start a new one).
	 * @param int    $offset    Offset into the post id list.
	 * @param bool   $overwrite Overwrite existing RankCraft values.
	 * @param bool   $settings  Import settings (first batch only).
	 */
	public static function run( string $source, string $batch, int $offset, bool $overwrite, bool $settings ): array {
		if ( '' === $batch ) {
			$batch = gmdate( 'YmdHis' ) . '-' . $source . '-' . wp_generate_password( 6, false, false );
			$batch = sanitize_key( $batch );
			ActivityLog::add( 'import', sprintf( /* translators: %s: plugin */ __( 'Import from %s started', 'rankcraft-seo' ), self::sources()[ $source ] ?? $source ), array( 'batch' => $batch ) );
		}
		$ids      = self::post_ids( $source );
		$slice    = array_slice( $ids, $offset, self::BATCH_SIZE );
		$imported = 0;
		$skipped  = 0;
		$errors   = array();

		foreach ( $slice as $post_id ) {
			try {
				$values   = self::post_values( $source, $post_id );
				$existing = PostMeta::all( $post_id );
				$changed  = false;
				foreach ( $values as $field => $value ) {
					$has = ! empty( $existing[ $field ] );
					if ( $has && ! $overwrite ) {
						continue;
					}
					self::backup( $batch, 'post', $post_id, PostMeta::PREFIX . $field );
					PostMeta::set( $post_id, $field, $value );
					$changed = true;
				}
				$changed ? ++$imported : ++$skipped;
			} catch ( \Throwable $e ) {
				$errors[] = sprintf( '#%d: %s', $post_id, $e->getMessage() );
			}
		}

		$done        = $offset + self::BATCH_SIZE >= count( $ids );
		$terms_count = 0;
		if ( $done ) {
			foreach ( self::term_data( $source ) as $term_id => $values ) {
				if ( ! term_exists( (int) $term_id ) ) {
					continue;
				}
				foreach ( $values as $field => $value ) {
					$current = TermMeta::get( (int) $term_id, $field );
					if ( '' !== $current && ! $overwrite ) {
						continue;
					}
					self::backup( $batch, 'term', (int) $term_id, PostMeta::PREFIX . $field );
					TermMeta::set( (int) $term_id, $field, $value );
				}
				++$terms_count;
			}
			if ( $settings ) {
				self::import_settings( $source, $batch );
			}
			ActivityLog::add(
				'import',
				sprintf( /* translators: %s: plugin */ __( 'Import from %s finished', 'rankcraft-seo' ), self::sources()[ $source ] ?? $source ),
				array( 'batch' => $batch, 'posts' => count( $ids ), 'terms' => $terms_count )
			);
			self::remember_batch( $batch, $source, count( $ids ), $terms_count );
		}

		return array(
			'batch'     => $batch,
			'offset'    => $offset + count( $slice ),
			'total'     => count( $ids ),
			'imported'  => $imported,
			'skipped'   => $skipped,
			'terms'     => $terms_count,
			'errors'    => $errors,
			'done'      => $done,
		);
	}

	/**
	 * Map title settings.
	 *
	 * @param string $source Source.
	 * @param string $batch  Batch.
	 */
	private static function import_settings( string $source, string $batch ): void {
		$new = array();
		if ( 'yoast' === $source ) {
			$t = (array) get_option( 'wpseo_titles', array() );
			$seps = array( 'sc-dash' => '-', 'sc-ndash' => '–', 'sc-mdash' => '—', 'sc-middot' => '·', 'sc-bull' => '•', 'sc-star' => '*', 'sc-smstar' => '⋆', 'sc-pipe' => '|', 'sc-tilde' => '~', 'sc-laquo' => '«', 'sc-raquo' => '»', 'sc-lt' => '<', 'sc-gt' => '>' );
			if ( ! empty( $t['separator'] ) && isset( $seps[ $t['separator'] ] ) ) {
				$new['general']['separator'] = $seps[ $t['separator'] ];
			}
			if ( ! empty( $t['title-home-wpseo'] ) ) {
				$new['general']['home_title'] = self::convert_vars( 'yoast', $t['title-home-wpseo'] );
			}
			if ( ! empty( $t['metadesc-home-wpseo'] ) ) {
				$new['general']['home_description'] = self::convert_vars( 'yoast', $t['metadesc-home-wpseo'] );
			}
			foreach ( Options::public_post_types() as $pt ) {
				if ( ! empty( $t[ 'title-' . $pt ] ) ) {
					$new['post_types'][ $pt ]['title'] = self::convert_vars( 'yoast', $t[ 'title-' . $pt ] );
				}
				if ( ! empty( $t[ 'metadesc-' . $pt ] ) ) {
					$new['post_types'][ $pt ]['description'] = self::convert_vars( 'yoast', $t[ 'metadesc-' . $pt ] );
				}
				if ( isset( $t[ 'noindex-' . $pt ] ) ) {
					$new['post_types'][ $pt ]['noindex'] = (bool) $t[ 'noindex-' . $pt ];
				}
			}
			foreach ( Options::public_taxonomies() as $tax ) {
				if ( ! empty( $t[ 'title-tax-' . $tax ] ) ) {
					$new['taxonomies'][ $tax ]['title'] = self::convert_vars( 'yoast', $t[ 'title-tax-' . $tax ] );
				}
				if ( isset( $t[ 'noindex-tax-' . $tax ] ) ) {
					$new['taxonomies'][ $tax ]['noindex'] = (bool) $t[ 'noindex-tax-' . $tax ];
				}
			}
			if ( ! empty( $t['company_name'] ) ) {
				$new['general']['org_name'] = $t['company_name'];
			}
		} elseif ( 'rankmath' === $source ) {
			$t = (array) get_option( 'rank-math-options-titles', array() );
			if ( ! empty( $t['title_separator'] ) ) {
				$new['general']['separator'] = html_entity_decode( $t['title_separator'], ENT_QUOTES, 'UTF-8' );
			}
			if ( ! empty( $t['homepage_title'] ) ) {
				$new['general']['home_title'] = self::convert_vars( 'rankmath', $t['homepage_title'] );
			}
			if ( ! empty( $t['homepage_description'] ) ) {
				$new['general']['home_description'] = self::convert_vars( 'rankmath', $t['homepage_description'] );
			}
			foreach ( Options::public_post_types() as $pt ) {
				if ( ! empty( $t[ 'pt_' . $pt . '_title' ] ) ) {
					$new['post_types'][ $pt ]['title'] = self::convert_vars( 'rankmath', $t[ 'pt_' . $pt . '_title' ] );
				}
				if ( ! empty( $t[ 'pt_' . $pt . '_description' ] ) ) {
					$new['post_types'][ $pt ]['description'] = self::convert_vars( 'rankmath', $t[ 'pt_' . $pt . '_description' ] );
				}
			}
			foreach ( Options::public_taxonomies() as $tax ) {
				if ( ! empty( $t[ 'tax_' . $tax . '_title' ] ) ) {
					$new['taxonomies'][ $tax ]['title'] = self::convert_vars( 'rankmath', $t[ 'tax_' . $tax . '_title' ] );
				}
			}
			if ( ! empty( $t['knowledgegraph_name'] ) ) {
				$new['general']['org_name'] = $t['knowledgegraph_name'];
			}
		} elseif ( 'seopress' === $source ) {
			$t = (array) get_option( 'seopress_titles_option_name', array() );
			if ( ! empty( $t['seopress_titles_sep'] ) ) {
				$new['general']['separator'] = html_entity_decode( (string) $t['seopress_titles_sep'], ENT_QUOTES, 'UTF-8' );
			}
			if ( ! empty( $t['seopress_titles_home_site_title'] ) ) {
				$new['general']['home_title'] = self::convert_vars( 'seopress', (string) $t['seopress_titles_home_site_title'] );
			}
			if ( ! empty( $t['seopress_titles_home_site_desc'] ) ) {
				$new['general']['home_description'] = self::convert_vars( 'seopress', (string) $t['seopress_titles_home_site_desc'] );
			}
			foreach ( Options::public_post_types() as $pt ) {
				$cfg = (array) ( $t['seopress_titles_single_titles'][ $pt ] ?? array() );
				if ( ! empty( $cfg['title'] ) ) {
					$new['post_types'][ $pt ]['title'] = self::convert_vars( 'seopress', (string) $cfg['title'] );
				}
				if ( ! empty( $cfg['description'] ) ) {
					$new['post_types'][ $pt ]['description'] = self::convert_vars( 'seopress', (string) $cfg['description'] );
				}
				if ( isset( $cfg['noindex'] ) ) {
					$new['post_types'][ $pt ]['noindex'] = (bool) $cfg['noindex'];
				}
			}
			foreach ( Options::public_taxonomies() as $tax ) {
				$cfg = (array) ( $t['seopress_titles_tax_titles'][ $tax ] ?? array() );
				if ( ! empty( $cfg['title'] ) ) {
					$new['taxonomies'][ $tax ]['title'] = self::convert_vars( 'seopress', (string) $cfg['title'] );
				}
				if ( isset( $cfg['noindex'] ) ) {
					$new['taxonomies'][ $tax ]['noindex'] = (bool) $cfg['noindex'];
				}
			}
		}
		if ( $new ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				Migrator::table( 'migration_backup' ),
				array(
					'batch'       => $batch,
					'object_type' => 'option',
					'object_id'   => 0,
					'meta_key'    => Options::OPTION, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'had_value'   => 1,
					'old_value'   => maybe_serialize( get_option( Options::OPTION, array() ) ),
				)
			);
			Options::update( $new );
		}
	}

	/**
	 * Back up a meta value once per batch.
	 *
	 * @param string $batch Batch.
	 * @param string $type  post|term.
	 * @param int    $id    Object ID.
	 * @param string $key   Meta key.
	 */
	private static function backup( string $batch, string $type, int $id, string $key ): void {
		global $wpdb;
		$exists = 'post' === $type ? metadata_exists( 'post', $id, $key ) : metadata_exists( 'term', $id, $key );
		$value  = $exists ? ( 'post' === $type ? get_post_meta( $id, $key, true ) : get_term_meta( $id, $key, true ) ) : null;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Migrator::table( 'migration_backup' ),
			array(
				'batch'       => $batch,
				'object_type' => $type,
				'object_id'   => $id,
				'meta_key'    => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'had_value'   => $exists ? 1 : 0,
				'old_value'   => $exists ? maybe_serialize( $value ) : null,
			),
			array( '%s', '%s', '%d', '%s', '%d', '%s' )
		);
	}

	/**
	 * Record a completed batch for the history list.
	 *
	 * @param string $batch  Batch.
	 * @param string $source Source.
	 * @param int    $posts  Posts.
	 * @param int    $terms  Terms.
	 */
	private static function remember_batch( string $batch, string $source, int $posts, int $terms ): void {
		$history = (array) get_option( 'nexpress_seo_import_history', array() );
		array_unshift(
			$history,
			array(
				'batch'       => $batch,
				'source'      => $source,
				'posts'       => $posts,
				'terms'       => $terms,
				'date'        => time(),
				'rolled_back' => false,
			)
		);
		update_option( 'nexpress_seo_import_history', array_slice( $history, 0, 20 ), false );
	}

	/**
	 * Import history.
	 */
	public static function history(): array {
		return array_values( (array) get_option( 'nexpress_seo_import_history', array() ) );
	}

	/**
	 * Restore every value backed up for a batch, newest first.
	 *
	 * @param string $batch Batch.
	 */
	public static function rollback( string $batch ): array {
		global $wpdb;
		$table = Migrator::table( 'migration_backup' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch = %s ORDER BY id DESC", $batch ) );
		$restored = 0;
		foreach ( (array) $rows as $r ) {
			$old = null === $r->old_value ? null : maybe_unserialize( $r->old_value );
			if ( 'option' === $r->object_type ) {
				update_option( Options::OPTION, $old, true );
				Options::flush();
			} elseif ( 'post' === $r->object_type ) {
				$r->had_value ? update_post_meta( (int) $r->object_id, $r->meta_key, $old ) : delete_post_meta( (int) $r->object_id, $r->meta_key );
			} else {
				$r->had_value ? update_term_meta( (int) $r->object_id, $r->meta_key, $old ) : delete_term_meta( (int) $r->object_id, $r->meta_key );
			}
			++$restored;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'batch' => $batch ), array( '%s' ) );
		$history = self::history();
		foreach ( $history as &$h ) {
			if ( $h['batch'] === $batch ) {
				$h['rolled_back'] = true;
			}
		}
		unset( $h );
		update_option( 'nexpress_seo_import_history', $history, false );
		ActivityLog::add( 'import', __( 'Import rolled back', 'rankcraft-seo' ), array( 'batch' => $batch, 'restored' => $restored ) );
		return array( 'restored' => $restored );
	}
}
