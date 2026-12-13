<?php
/**
 * SEO content analysis engine (Free).
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Analyzer;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\SEO\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Runs weighted checks and produces a score out of 100.
 * Pure function of its input, so the same engine serves the editor, the
 * Content SEO list and the URL analyzer.
 */
final class Analyzer {

	/**
	 * Analyze raw input.
	 *
	 * @param array $in {title, description, keyword, content (HTML), url, slug}.
	 */
	public static function analyze( array $in ): array {
		$in = wp_parse_args(
			$in,
			array(
				'title'       => '',
				'description' => '',
				'keyword'     => '',
				'content'     => '',
				'url'         => '',
				'slug'        => '',
				'post_id'     => 0,
			)
		);

		$cache_key = '';
		if ( Options::get( 'performance.cache_analysis' ) ) {
			$cache_key = 'nxseo_an_' . md5( wp_json_encode( $in ) . RANKCRAFT_SEO_VERSION . wp_json_encode( Options::get( 'analyzer' ) ) );
			$hit       = get_transient( $cache_key );
			if ( is_array( $hit ) ) {
				return $hit;
			}
		}

		$opts    = (array) Options::get( 'analyzer' );
		$html    = (string) $in['content'];
		$doc     = new Document( $html );
		$keyword = trim( (string) $in['keyword'] );
		$kw      = Text::normalize( $keyword );
		$title   = (string) $in['title'];
		$desc    = (string) $in['description'];
		$slug    = '' !== $in['slug'] ? (string) $in['slug'] : (string) basename( (string) wp_parse_url( (string) $in['url'], PHP_URL_PATH ) );
		$words   = $doc->word_count();
		$checks  = array();

		$add = static function ( string $id, string $group, string $status, int $weight, string $label, string $message ) use ( &$checks ) {
			$checks[] = compact( 'id', 'group', 'status', 'weight', 'label', 'message' );
		};

		// ---- Keyword checks.
		if ( '' === $kw ) {
			$add( 'keyword_set', 'keyword', 'warning', 0, __( 'Focus keyword', 'rankcraft-seo' ), __( 'Set a focus keyword to unlock keyword checks.', 'rankcraft-seo' ) );
		} else {
			$in_title = Text::contains( $title, $kw );
			$add( 'keyword_in_title', 'keyword', $in_title ? 'pass' : 'fail', 8, __( 'Keyword in SEO title', 'rankcraft-seo' ), $in_title ? __( 'The focus keyword appears in the SEO title.', 'rankcraft-seo' ) : __( 'Add the focus keyword to the SEO title.', 'rankcraft-seo' ) );

			$starts = $in_title && Text::position( $title, $kw ) <= max( 10, (int) ( mb_strlen( $title ) * 0.4 ) );
			$add( 'keyword_title_start', 'keyword', $starts ? 'pass' : 'warning', 2, __( 'Keyword near title start', 'rankcraft-seo' ), $starts ? __( 'The keyword appears early in the title.', 'rankcraft-seo' ) : __( 'Move the keyword closer to the beginning of the title.', 'rankcraft-seo' ) );

			$in_desc = Text::contains( $desc, $kw );
			$add( 'keyword_in_description', 'keyword', $in_desc ? 'pass' : 'fail', 5, __( 'Keyword in meta description', 'rankcraft-seo' ), $in_desc ? __( 'The meta description contains the focus keyword.', 'rankcraft-seo' ) : __( 'Use the focus keyword in the meta description.', 'rankcraft-seo' ) );

			$slug_norm = str_replace( array( '-', '_' ), ' ', Text::normalize( urldecode( $slug ) ) );
			$in_url    = '' !== $slug_norm && ( false !== mb_strpos( $slug_norm, $kw ) || Text::all_words_in( $kw, $slug_norm ) );
			$add( 'keyword_in_url', 'keyword', $in_url ? 'pass' : 'warning', 5, __( 'Keyword in URL', 'rankcraft-seo' ), $in_url ? __( 'The URL slug contains the focus keyword.', 'rankcraft-seo' ) : __( 'Include the focus keyword in the URL slug.', 'rankcraft-seo' ) );

			$intro    = $doc->intro_text();
			$in_intro = Text::contains( $intro, $kw );
			$add( 'keyword_in_intro', 'keyword', $in_intro ? 'pass' : 'warning', 5, __( 'Keyword in introduction', 'rankcraft-seo' ), $in_intro ? __( 'The keyword appears in the first paragraph.', 'rankcraft-seo' ) : __( 'Mention the keyword in your first paragraph.', 'rankcraft-seo' ) );

			$occ     = Text::count( $doc->text(), $kw );
			$kw_words = max( 1, count( Text::words( $kw ) ) );
			$density = $words > 0 ? round( ( $occ * $kw_words ) / $words * 100, 2 ) : 0;
			if ( $density >= 0.5 && $density <= 2.5 ) {
				$st = 'pass';
				/* translators: 1: density, 2: occurrences */
				$msg = sprintf( __( 'Keyword density is %1$s%% (%2$d times). Nice.', 'rankcraft-seo' ), $density, $occ );
			} elseif ( $density > 2.5 ) {
				$st = 'fail';
				/* translators: 1: density */
				$msg = sprintf( __( 'Keyword density is %1$s%%, which looks like keyword stuffing. Aim for 0.5–2.5%%.', 'rankcraft-seo' ), $density );
			} else {
				$st = $occ > 0 ? 'warning' : 'fail';
				/* translators: 1: density, 2: occurrences */
				$msg = sprintf( __( 'Keyword density is %1$s%% (%2$d times). Aim for 0.5–2.5%%.', 'rankcraft-seo' ), $density, $occ );
			}
			$add( 'keyword_density', 'keyword', $st, 5, __( 'Keyword density', 'rankcraft-seo' ), $msg );

			$in_sub = false;
			foreach ( $doc->headings( array( 2, 3, 4 ) ) as $h ) {
				if ( Text::contains( $h['text'], $kw ) ) {
					$in_sub = true;
					break;
				}
			}
			$add( 'keyword_in_subheading', 'keyword', $in_sub ? 'pass' : 'warning', 4, __( 'Keyword in subheadings', 'rankcraft-seo' ), $in_sub ? __( 'A subheading contains the keyword.', 'rankcraft-seo' ) : __( 'Use the keyword in at least one H2 or H3.', 'rankcraft-seo' ) );

			$imgs   = $doc->images();
			$alt_kw = false;
			foreach ( $imgs as $img ) {
				if ( Text::contains( $img['alt'], $kw ) ) {
					$alt_kw = true;
					break;
				}
			}
			if ( $imgs ) {
				$add( 'keyword_in_alt', 'keyword', $alt_kw ? 'pass' : 'warning', 3, __( 'Keyword in image ALT', 'rankcraft-seo' ), $alt_kw ? __( 'An image ALT attribute contains the keyword.', 'rankcraft-seo' ) : __( 'Add the keyword to at least one image ALT text.', 'rankcraft-seo' ) );
			}
		}

		// ---- Title & description.
		$tlen = mb_strlen( $title );
		$tmin = (int) ( $opts['title_min'] ?? 30 );
		$tmax = (int) ( $opts['title_max'] ?? 60 );
		if ( 0 === $tlen ) {
			$add( 'title_length', 'meta', 'fail', 8, __( 'SEO title length', 'rankcraft-seo' ), __( 'The SEO title is empty.', 'rankcraft-seo' ) );
		} else {
			$ok = $tlen >= $tmin && $tlen <= $tmax;
			/* translators: 1: length, 2: min, 3: max */
			$add( 'title_length', 'meta', $ok ? 'pass' : 'warning', 8, __( 'SEO title length', 'rankcraft-seo' ), sprintf( __( 'The title is %1$d characters. Recommended: %2$d–%3$d.', 'rankcraft-seo' ), $tlen, $tmin, $tmax ) );
		}
		$dlen = mb_strlen( $desc );
		$dmin = (int) ( $opts['description_min'] ?? 120 );
		$dmax = (int) ( $opts['description_max'] ?? 160 );
		if ( 0 === $dlen ) {
			$add( 'description_length', 'meta', 'fail', 8, __( 'Meta description length', 'rankcraft-seo' ), __( 'No meta description. Search engines will pick a snippet themselves.', 'rankcraft-seo' ) );
		} else {
			$ok = $dlen >= $dmin && $dlen <= $dmax;
			/* translators: 1: length, 2: min, 3: max */
			$add( 'description_length', 'meta', $ok ? 'pass' : 'warning', 8, __( 'Meta description length', 'rankcraft-seo' ), sprintf( __( 'The description is %1$d characters. Recommended: %2$d–%3$d.', 'rankcraft-seo' ), $dlen, $dmin, $dmax ) );
		}

		// ---- Content.
		$min = max( 50, (int) ( $opts['min_words'] ?? 300 ) );
		if ( $words >= $min ) {
			$st = 'pass';
		} elseif ( $words >= (int) ( $min * 0.5 ) ) {
			$st = 'warning';
		} else {
			$st = 'fail';
		}
		/* translators: 1: words, 2: minimum */
		$add( 'content_length', 'content', $st, 8, __( 'Content length', 'rankcraft-seo' ), sprintf( __( 'The content has %1$d words. Recommended minimum: %2$d.', 'rankcraft-seo' ), $words, $min ) );

		$h2 = $doc->headings( array( 2 ) );
		$add( 'has_subheadings', 'content', $h2 ? 'pass' : ( $words < 300 ? 'warning' : 'fail' ), 4, __( 'Subheadings', 'rankcraft-seo' ), $h2 ? sprintf( /* translators: %d: count */ _n( '%d H2 subheading found.', '%d H2 subheadings found.', count( $h2 ), 'rankcraft-seo' ), count( $h2 ) ) : __( 'Break the content up with H2 subheadings.', 'rankcraft-seo' ) );

		$h1 = $doc->headings( array( 1 ) );
		$add( 'single_h1', 'content', $h1 ? 'warning' : 'pass', 3, __( 'H1 usage', 'rankcraft-seo' ), $h1 ? __( 'The content contains an H1. Themes print the post title as H1, so use H2 and below in content.', 'rankcraft-seo' ) : __( 'No extra H1 in the content.', 'rankcraft-seo' ) );

		$imgs = $doc->images();
		$add( 'has_images', 'content', $imgs ? 'pass' : 'warning', 3, __( 'Images', 'rankcraft-seo' ), $imgs ? sprintf( /* translators: %d: count */ _n( '%d image found.', '%d images found.', count( $imgs ), 'rankcraft-seo' ), count( $imgs ) ) : __( 'Add at least one image to support the content.', 'rankcraft-seo' ) );
		if ( $imgs ) {
			$missing = count( array_filter( $imgs, static fn( $i ) => '' === trim( $i['alt'] ) ) );
			/* translators: %d: count */
			$add( 'image_alt', 'content', 0 === $missing ? 'pass' : 'fail', 3, __( 'Image ALT text', 'rankcraft-seo' ), 0 === $missing ? __( 'All images have ALT text.', 'rankcraft-seo' ) : sprintf( _n( '%d image is missing ALT text.', '%d images are missing ALT text.', $missing, 'rankcraft-seo' ), $missing ) );
		}

		$links    = $doc->links( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$internal = count( $links['internal'] );
		$external = count( $links['external'] );
		/* translators: %d: count */
		$add( 'internal_links', 'links', $internal > 0 ? 'pass' : 'fail', 5, __( 'Internal links', 'rankcraft-seo' ), $internal > 0 ? sprintf( _n( '%d internal link.', '%d internal links.', $internal, 'rankcraft-seo' ), $internal ) : __( 'Link to related content on your site.', 'rankcraft-seo' ) );
		/* translators: %d: count */
		$add( 'external_links', 'links', $external > 0 ? 'pass' : 'warning', 4, __( 'External links', 'rankcraft-seo' ), $external > 0 ? sprintf( _n( '%d outbound link.', '%d outbound links.', $external, 'rankcraft-seo' ), $external ) : __( 'Link to an authoritative external source.', 'rankcraft-seo' ) );

		$slug_len = mb_strlen( urldecode( $slug ) );
		if ( '' !== $slug ) {
			$ok = $slug_len <= 75 && ! preg_match( '/\d{4,}|_/', $slug );
			/* translators: %d: length */
			$add( 'url_structure', 'meta', $ok ? 'pass' : 'warning', 4, __( 'URL structure', 'rankcraft-seo' ), $ok ? sprintf( __( 'Short, clean slug (%d characters).', 'rankcraft-seo' ), $slug_len ) : __( 'Keep the slug under 75 characters, use hyphens and avoid long numbers.', 'rankcraft-seo' ) );
		}

		// ---- Readability.
		$read = Readability::analyze( $doc );
		if ( $words >= 50 ) {
			$fre = $read['flesch'];
			$st  = $fre >= 60 ? 'pass' : ( $fre >= 30 ? 'warning' : 'fail' );
			/* translators: 1: score, 2: label */
			$add( 'flesch', 'readability', $st, 6, __( 'Flesch reading ease', 'rankcraft-seo' ), sprintf( __( 'Score %1$s (%2$s).', 'rankcraft-seo' ), $fre, $read['flesch_label'] ) );

			$long_pct = $read['long_sentence_pct'];
			/* translators: %s: percent */
			$add( 'sentence_length', 'readability', $long_pct <= 25 ? 'pass' : ( $long_pct <= 40 ? 'warning' : 'fail' ), 4, __( 'Sentence length', 'rankcraft-seo' ), sprintf( __( '%s%% of sentences have more than 20 words (keep it under 25%%).', 'rankcraft-seo' ), $long_pct ) );

			$long_par = $read['long_paragraphs'];
			/* translators: %d: count */
			$add( 'paragraph_length', 'readability', 0 === $long_par ? 'pass' : 'warning', 3, __( 'Paragraph length', 'rankcraft-seo' ), 0 === $long_par ? __( 'Paragraphs are a comfortable length.', 'rankcraft-seo' ) : sprintf( _n( '%d paragraph is longer than 150 words.', '%d paragraphs are longer than 150 words.', $long_par, 'rankcraft-seo' ), $long_par ) );
		}

		/**
		 * Filter checks (Pro adds advanced checks).
		 *
		 * @param array $checks Checks.
		 * @param array $in     Input.
		 * @param Document $doc Parsed document.
		 */
		$checks = apply_filters( 'rankcraft_seo_analysis_checks', $checks, $in, $doc );

		$total = 0;
		$got   = 0.0;
		foreach ( $checks as $c ) {
			$total += (int) $c['weight'];
			if ( 'pass' === $c['status'] ) {
				$got += (int) $c['weight'];
			} elseif ( 'warning' === $c['status'] ) {
				$got += (int) $c['weight'] / 2;
			}
		}
		$score = $total > 0 ? (int) round( $got / $total * 100 ) : 0;

		$result = array(
			'score'   => $score,
			'rating'  => self::rating( $score ),
			'checks'  => $checks,
			'summary' => array(
				'passed'   => count( array_filter( $checks, static fn( $c ) => 'pass' === $c['status'] ) ),
				'warnings' => count( array_filter( $checks, static fn( $c ) => 'warning' === $c['status'] ) ),
				'failed'   => count( array_filter( $checks, static fn( $c ) => 'fail' === $c['status'] ) ),
			),
			'stats'   => array(
				'words'          => $words,
				'internal_links' => $internal,
				'external_links' => $external,
				'images'         => count( $imgs ),
				'headings'       => count( $doc->headings( array( 1, 2, 3, 4, 5, 6 ) ) ),
				'flesch'         => $read['flesch'],
				'reading_time'   => max( 1, (int) ceil( $words / 230 ) ),
			),
		);

		if ( $cache_key ) {
			set_transient( $cache_key, $result, max( 1, (int) Options::get( 'performance.analysis_ttl', 12 ) ) * HOUR_IN_SECONDS );
		}
		return $result;
	}

	/**
	 * Rating label.
	 *
	 * @param int $score Score.
	 */
	public static function rating( int $score ): string {
		if ( $score >= 80 ) {
			return 'good';
		}
		if ( $score >= 50 ) {
			return 'ok';
		}
		return 'poor';
	}

	/**
	 * Analyze a saved post and store its score.
	 *
	 * @param int  $post_id Post.
	 * @param bool $store   Persist score meta.
	 */
	public static function analyze_post( int $post_id, bool $store = true ): ?array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return null;
		}
		$ctx    = Context::for_post( $post_id );
		$result = self::analyze(
			array(
				'title'       => $ctx['title'],
				'description' => $ctx['description'],
				'keyword'     => (string) PostMeta::get( $post_id, 'focus_keyword' ),
				'content'     => self::render_content( $post ),
				'url'         => (string) get_permalink( $post ),
				'slug'        => $post->post_name,
				'post_id'     => $post_id,
			)
		);
		if ( $store ) {
			update_post_meta( $post_id, PostMeta::PREFIX . 'score', $result['score'] );
		}
		return $result;
	}

	/**
	 * Content for analysis: blocks rendered, shortcodes left as text.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render_content( \WP_Post $post ): string {
		$content = (string) $post->post_content;
		if ( function_exists( 'do_blocks' ) && has_blocks( $content ) ) {
			$content = do_blocks( $content );
		}
		/**
		 * Filter the content that is analyzed (page builders, ACF fields).
		 *
		 * @param string   $content Content HTML.
		 * @param \WP_Post $post    Post.
		 */
		return (string) apply_filters( 'rankcraft_seo_analysis_content', $content, $post );
	}

	/**
	 * Analyze a rendered page (same-site URL that is not a post).
	 *
	 * @param string $html    Full HTML.
	 * @param string $url     URL.
	 * @param string $keyword Keyword.
	 */
	public static function analyze_html( string $html, string $url, string $keyword = '' ): array {
		$title = '';
		$desc  = '';
		if ( preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ) {
			$title = html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' );
		}
		if ( preg_match( '#<meta[^>]+name=["\']description["\'][^>]*content=["\']([^"\']*)["\']#i', $html, $m ) ) {
			$desc = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
		}
		$body = $html;
		if ( preg_match( '#<main[^>]*>(.*)</main>#is', $html, $m ) ) {
			$body = $m[1];
		} elseif ( preg_match( '#<body[^>]*>(.*)</body>#is', $html, $m ) ) {
			$body = $m[1];
		}
		$body = preg_replace( '#<(script|style|nav|header|footer|noscript)[^>]*>.*?</\1>#is', '', $body );
		return self::analyze(
			array(
				'title'       => $title,
				'description' => $desc,
				'keyword'     => $keyword,
				'content'     => (string) $body,
				'url'         => $url,
			)
		);
	}
}
