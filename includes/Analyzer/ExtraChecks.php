<?php
/**
 * Additional analysis checks (title readability, uniqueness, TOC).
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Analyzer;

defined( 'ABSPATH' ) || exit;

/**
 * Adds:
 * - Focus keyword used before (another post already targets the same keyword).
 * - Number in the title; power word and sentiment word in the title (English sites).
 * - Table of contents on long content.
 */
final class ExtraChecks {

	private const POWER = array( 'amazing', 'best', 'boost', 'complete', 'definitive', 'easy', 'essential', 'exclusive', 'expert', 'fast', 'free', 'guaranteed', 'guide', 'hack', 'insider', 'instant', 'killer', 'little-known', 'master', 'powerful', 'proven', 'quick', 'remarkable', 'secret', 'simple', 'smart', 'stunning', 'surprising', 'ultimate', 'unbelievable', 'unique', 'urgent', 'vital', 'warning', 'proven', 'effortless', 'epic', 'genius', 'mistakes', 'tips', 'tricks' );

	private const POSITIVE = array( 'amazing', 'awesome', 'beautiful', 'best', 'better', 'brilliant', 'easy', 'effective', 'excellent', 'fantastic', 'fun', 'great', 'happy', 'love', 'perfect', 'powerful', 'success', 'successful', 'win', 'wonderful', 'top', 'improve', 'proven', 'safe' );

	private const NEGATIVE = array( 'avoid', 'bad', 'danger', 'dangerous', 'fail', 'failure', 'horrible', 'mistake', 'mistakes', 'never', 'problem', 'risk', 'stop', 'terrible', 'ugly', 'warning', 'worst', 'wrong', 'disaster', 'scary' );

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'rankcraft_seo_analysis_checks', array( $this, 'checks' ), 5, 3 );
	}

	/**
	 * Add checks.
	 *
	 * @param array    $checks Checks.
	 * @param array    $in     Input (title, keyword, post_id, …).
	 * @param Document $doc    Document.
	 */
	public function checks( $checks, $in, $doc ): array {
		$checks = (array) $checks;
		$title  = (string) ( $in['title'] ?? '' );
		$kw     = trim( mb_strtolower( (string) ( $in['keyword'] ?? '' ) ) );

		if ( '' !== $kw ) {
			$used = self::keyword_used_elsewhere( $kw, (int) ( $in['post_id'] ?? 0 ) );
			$checks[] = array(
				'id'      => 'keyword_unique',
				'group'   => 'keyword',
				'status'  => $used ? 'warning' : 'pass',
				'weight'  => 2,
				'label'   => __( 'Focus keyword not used before', 'rankcraft-seo' ),
				/* translators: %s: post title */
				'message' => $used ? sprintf( __( 'This keyword is already the focus of "%s". Pick a different keyword so pages do not compete.', 'rankcraft-seo' ), $used ) : __( 'No other content targets this focus keyword.', 'rankcraft-seo' ),
			);
		}

		if ( '' !== $title ) {
			$has_number = (bool) preg_match( '/\d/', $title );
			$checks[]   = array(
				'id'      => 'title_number',
				'group'   => 'title',
				'status'  => $has_number ? 'pass' : 'warning',
				'weight'  => 1,
				'label'   => __( 'Number in title', 'rankcraft-seo' ),
				'message' => $has_number ? __( 'The title contains a number.', 'rankcraft-seo' ) : __( 'Titles with a number (e.g. "7 ways…") often get more clicks.', 'rankcraft-seo' ),
			);
			if ( 0 === strpos( get_locale(), 'en' ) ) {
				$words    = preg_split( '/[^a-z\-]+/', mb_strtolower( $title ) ) ?: array();
				$power    = (bool) array_intersect( $words, self::POWER );
				$checks[] = array(
					'id'      => 'title_power_word',
					'group'   => 'title',
					'status'  => $power ? 'pass' : 'warning',
					'weight'  => 1,
					'label'   => __( 'Power word in title', 'rankcraft-seo' ),
					'message' => $power ? __( 'The title uses a power word.', 'rankcraft-seo' ) : __( 'Add a power word (e.g. "proven", "essential", "ultimate") to draw attention.', 'rankcraft-seo' ),
				);
				$sentiment = (bool) array_intersect( $words, array_merge( self::POSITIVE, self::NEGATIVE ) );
				$checks[]  = array(
					'id'      => 'title_sentiment',
					'group'   => 'title',
					'status'  => $sentiment ? 'pass' : 'warning',
					'weight'  => 1,
					'label'   => __( 'Sentiment in title', 'rankcraft-seo' ),
					'message' => $sentiment ? __( 'The title has a positive or negative sentiment.', 'rankcraft-seo' ) : __( 'Titles with a clear positive or negative sentiment tend to get more clicks.', 'rankcraft-seo' ),
				);
			}
		}

		if ( $doc instanceof Document && $doc->word_count() >= 1500 ) {
			$html     = $doc->html();
			$has_toc  = (bool) preg_match( '/wp-block-table-of-contents|class="[^"]*\b(toc|ez-toc|lwptoc|rank-math-toc|nxseo-toc)\b|id="(toc|table-of-contents)"|\[toc\]/i', $html );
			$checks[] = array(
				'id'      => 'table_of_contents',
				'group'   => 'readability',
				'status'  => $has_toc ? 'pass' : 'warning',
				'weight'  => 1,
				'label'   => __( 'Table of contents', 'rankcraft-seo' ),
				'message' => $has_toc ? __( 'Long content with a table of contents. Easy to navigate.', 'rankcraft-seo' ) : __( 'This is long content: add a table of contents (e.g. the core Table of Contents block) to help readers jump to sections.', 'rankcraft-seo' ),
			);
		}
		return $checks;
	}

	/**
	 * Title of another published post with the same focus keyword, if any.
	 *
	 * @param string $kw      Keyword (lowercase).
	 * @param int    $post_id Current post.
	 */
	private static function keyword_used_elsewhere( string $kw, int $post_id ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Single indexed meta lookup during analysis.
		$other = $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_nxseo_focus_keyword' AND LOWER(m.meta_value) = %s AND p.ID <> %d AND p.post_status = 'publish' LIMIT 1", $kw, $post_id ) );
		return $other ? wp_strip_all_tags( get_the_title( (int) $other ) ) : '';
	}
}
