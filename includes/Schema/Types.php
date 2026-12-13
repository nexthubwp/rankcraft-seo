<?php
/**
 * Advanced schema type definitions: form fields, JSON-LD builders and validation.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Types.
 */
final class Types {

	/**
	 * Field definitions for the builder UI.
	 * Field types: text, textarea, url, number, date, datetime, duration, select, bool, list (strings), pairs (objects with sub-fields).
	 */
	/**
	 * Types offered per post in RankCraft SEO Free (the Rank Math Free set).
	 * RankCraft SEO Pro adds the rest (FAQ, HowTo, Review, ItemList, …), multiple
	 * schemas per post, conditional templates and custom JSON-LD.
	 */
	public const FREE_TYPES = array( 'Book', 'Course', 'Event', 'JobPosting', 'MusicAlbum', 'Person', 'Product', 'Recipe', 'Restaurant', 'Service', 'SoftwareApplication', 'VideoObject' );

	/**
	 * Types available in the per-post selector on this site.
	 *
	 * @return array<string,array>
	 */
	public static function available(): array {
		/**
		 * Filter the schema types offered per post.
		 *
		 * @param string[] $types Type keys.
		 */
		$types = (array) apply_filters( 'rankcraft_seo_schema_types', self::FREE_TYPES );
		return array_intersect_key( self::definitions(), array_flip( $types ) );
	}

	/**
	 * All type definitions.
	 *
	 * @return array<string,array>
	 */
	public static function definitions(): array {
		$currency  = array( 'key' => 'currency', 'label' => __( 'Currency (ISO 4217)', 'rankcraft-seo' ), 'type' => 'text', 'placeholder' => 'USD' );
		$rating    = array( 'key' => 'ratingValue', 'label' => __( 'Average rating (1–5)', 'rankcraft-seo' ), 'type' => 'number' );
		$reviews   = array( 'key' => 'reviewCount', 'label' => __( 'Number of reviews', 'rankcraft-seo' ), 'type' => 'number' );
		$image     = array( 'key' => 'image', 'label' => __( 'Image URL', 'rankcraft-seo' ), 'type' => 'url', 'placeholder' => '%%featured_image%%' );
		$name      = array( 'key' => 'name', 'label' => __( 'Name', 'rankcraft-seo' ), 'type' => 'text', 'required' => true, 'placeholder' => '%%title%%' );
		$desc      = array( 'key' => 'description', 'label' => __( 'Description', 'rankcraft-seo' ), 'type' => 'textarea', 'placeholder' => '%%excerpt%%' );
		$address   = array(
			array( 'key' => 'street', 'label' => __( 'Street address', 'rankcraft-seo' ), 'type' => 'text' ),
			array( 'key' => 'city', 'label' => __( 'City', 'rankcraft-seo' ), 'type' => 'text' ),
			array( 'key' => 'region', 'label' => __( 'Region / state', 'rankcraft-seo' ), 'type' => 'text' ),
			array( 'key' => 'postal', 'label' => __( 'Postal code', 'rankcraft-seo' ), 'type' => 'text' ),
			array( 'key' => 'country', 'label' => __( 'Country code', 'rankcraft-seo' ), 'type' => 'text', 'placeholder' => 'US' ),
		);
		$availability = array( 'key' => 'availability', 'label' => __( 'Availability', 'rankcraft-seo' ), 'type' => 'select', 'options' => array( 'InStock', 'OutOfStock', 'PreOrder', 'BackOrder', 'Discontinued', 'LimitedAvailability', 'OnlineOnly', 'SoldOut' ) );

		$defs = array(
			'FAQPage'             => array( 'label' => 'FAQ', 'fields' => array(
				array( 'key' => 'questions', 'label' => __( 'Questions', 'rankcraft-seo' ), 'type' => 'pairs', 'required' => true, 'sub' => array( array( 'key' => 'question', 'label' => __( 'Question', 'rankcraft-seo' ), 'type' => 'text' ), array( 'key' => 'answer', 'label' => __( 'Answer', 'rankcraft-seo' ), 'type' => 'textarea' ) ) ),
			) ),
			'HowTo'               => array( 'label' => 'How-to', 'fields' => array(
				$name, $desc, $image,
				array( 'key' => 'totalTime', 'label' => __( 'Total time (ISO 8601, e.g. PT30M)', 'rankcraft-seo' ), 'type' => 'duration' ),
				array( 'key' => 'supply', 'label' => __( 'Supplies', 'rankcraft-seo' ), 'type' => 'list' ),
				array( 'key' => 'tool', 'label' => __( 'Tools', 'rankcraft-seo' ), 'type' => 'list' ),
				array( 'key' => 'steps', 'label' => __( 'Steps', 'rankcraft-seo' ), 'type' => 'pairs', 'required' => true, 'sub' => array( array( 'key' => 'name', 'label' => __( 'Step name', 'rankcraft-seo' ), 'type' => 'text' ), array( 'key' => 'text', 'label' => __( 'Instructions', 'rankcraft-seo' ), 'type' => 'textarea' ) ) ),
			) ),
			'Product'             => array( 'label' => __( 'Product', 'rankcraft-seo' ), 'fields' => array(
				$name, $desc, $image,
				array( 'key' => 'sku', 'label' => 'SKU', 'type' => 'text' ),
				array( 'key' => 'gtin', 'label' => 'GTIN / EAN / UPC', 'type' => 'text' ),
				array( 'key' => 'brand', 'label' => __( 'Brand', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'price', 'label' => __( 'Price', 'rankcraft-seo' ), 'type' => 'number', 'required' => true ),
				$currency + array( 'required' => true ), $availability, $rating, $reviews,
			) ),
			'SoftwareApplication' => array( 'label' => __( 'Software app', 'rankcraft-seo' ), 'fields' => array(
				$name, $desc,
				array( 'key' => 'applicationCategory', 'label' => __( 'Category', 'rankcraft-seo' ), 'type' => 'select', 'required' => true, 'options' => array( 'BusinessApplication', 'DeveloperApplication', 'EducationalApplication', 'EntertainmentApplication', 'FinanceApplication', 'GameApplication', 'HealthApplication', 'LifestyleApplication', 'MultimediaApplication', 'ProductivityApplication', 'SecurityApplication', 'UtilitiesApplication' ) ),
				array( 'key' => 'operatingSystem', 'label' => __( 'Operating system', 'rankcraft-seo' ), 'type' => 'text', 'required' => true ),
				array( 'key' => 'price', 'label' => __( 'Price (0 for free)', 'rankcraft-seo' ), 'type' => 'number', 'required' => true ),
				$currency + array( 'required' => true ), $rating, $reviews,
			) ),
			'Service'             => array( 'label' => __( 'Service', 'rankcraft-seo' ), 'fields' => array(
				$name, $desc,
				array( 'key' => 'serviceType', 'label' => __( 'Service type', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'areaServed', 'label' => __( 'Area served', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'price', 'label' => __( 'Price', 'rankcraft-seo' ), 'type' => 'number' ), $currency,
			) ),
			'Event'               => array( 'label' => __( 'Event', 'rankcraft-seo' ), 'fields' => array_merge( array(
				$name, $desc, $image,
				array( 'key' => 'startDate', 'label' => __( 'Start', 'rankcraft-seo' ), 'type' => 'datetime', 'required' => true ),
				array( 'key' => 'endDate', 'label' => __( 'End', 'rankcraft-seo' ), 'type' => 'datetime' ),
				array( 'key' => 'attendance', 'label' => __( 'Attendance', 'rankcraft-seo' ), 'type' => 'select', 'options' => array( 'OfflineEventAttendanceMode', 'OnlineEventAttendanceMode', 'MixedEventAttendanceMode' ) ),
				array( 'key' => 'eventStatus', 'label' => __( 'Status', 'rankcraft-seo' ), 'type' => 'select', 'options' => array( 'EventScheduled', 'EventPostponed', 'EventRescheduled', 'EventMovedOnline', 'EventCancelled' ) ),
				array( 'key' => 'locationName', 'label' => __( 'Venue name', 'rankcraft-seo' ), 'type' => 'text' ),
			), $address, array(
				array( 'key' => 'onlineUrl', 'label' => __( 'Online event URL', 'rankcraft-seo' ), 'type' => 'url' ),
				array( 'key' => 'organizer', 'label' => __( 'Organizer', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'performer', 'label' => __( 'Performer', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'price', 'label' => __( 'Ticket price', 'rankcraft-seo' ), 'type' => 'number' ), $currency,
				array( 'key' => 'offerUrl', 'label' => __( 'Ticket URL', 'rankcraft-seo' ), 'type' => 'url' ), $availability,
			) ) ),
			'Course'              => array( 'label' => __( 'Course', 'rankcraft-seo' ), 'fields' => array(
				$name, $desc + array( 'required' => true ),
				array( 'key' => 'provider', 'label' => __( 'Provider (organization)', 'rankcraft-seo' ), 'type' => 'text', 'placeholder' => '%%sitename%%' ),
			) ),
			'Book'                => array( 'label' => __( 'Book', 'rankcraft-seo' ), 'fields' => array(
				$name,
				array( 'key' => 'author', 'label' => __( 'Author', 'rankcraft-seo' ), 'type' => 'text', 'required' => true ),
				array( 'key' => 'isbn', 'label' => 'ISBN', 'type' => 'text' ),
				array( 'key' => 'bookFormat', 'label' => __( 'Format', 'rankcraft-seo' ), 'type' => 'select', 'options' => array( 'Hardcover', 'Paperback', 'EBook', 'AudiobookFormat', 'GraphicNovel' ) ),
				array( 'key' => 'datePublished', 'label' => __( 'Published', 'rankcraft-seo' ), 'type' => 'date' ),
				array( 'key' => 'publisher', 'label' => __( 'Publisher', 'rankcraft-seo' ), 'type' => 'text' ),
				$image, $desc,
			) ),
			'Recipe'              => array( 'label' => __( 'Recipe', 'rankcraft-seo' ), 'fields' => array(
				$name, $image + array( 'required' => true ), $desc,
				array( 'key' => 'prepTime', 'label' => __( 'Prep time (PT15M)', 'rankcraft-seo' ), 'type' => 'duration' ),
				array( 'key' => 'cookTime', 'label' => __( 'Cook time (PT1H)', 'rankcraft-seo' ), 'type' => 'duration' ),
				array( 'key' => 'totalTime', 'label' => __( 'Total time', 'rankcraft-seo' ), 'type' => 'duration' ),
				array( 'key' => 'recipeYield', 'label' => __( 'Yield', 'rankcraft-seo' ), 'type' => 'text', 'placeholder' => '4 servings' ),
				array( 'key' => 'recipeCategory', 'label' => __( 'Category', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'recipeCuisine', 'label' => __( 'Cuisine', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'keywords', 'label' => __( 'Keywords', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'calories', 'label' => __( 'Calories', 'rankcraft-seo' ), 'type' => 'text', 'placeholder' => '270 calories' ),
				array( 'key' => 'ingredients', 'label' => __( 'Ingredients', 'rankcraft-seo' ), 'type' => 'list', 'required' => true ),
				array( 'key' => 'steps', 'label' => __( 'Instructions', 'rankcraft-seo' ), 'type' => 'pairs', 'required' => true, 'sub' => array( array( 'key' => 'name', 'label' => __( 'Step name', 'rankcraft-seo' ), 'type' => 'text' ), array( 'key' => 'text', 'label' => __( 'Instructions', 'rankcraft-seo' ), 'type' => 'textarea' ) ) ),
				$rating, $reviews,
			) ),
			'VideoObject'         => array( 'label' => __( 'Video', 'rankcraft-seo' ), 'fields' => array(
				$name, $desc + array( 'required' => true ),
				array( 'key' => 'thumbnailUrl', 'label' => __( 'Thumbnail URL', 'rankcraft-seo' ), 'type' => 'url', 'required' => true ),
				array( 'key' => 'uploadDate', 'label' => __( 'Upload date', 'rankcraft-seo' ), 'type' => 'date', 'required' => true, 'placeholder' => '%%date%%' ),
				array( 'key' => 'duration', 'label' => __( 'Duration (PT2M30S)', 'rankcraft-seo' ), 'type' => 'duration' ),
				array( 'key' => 'contentUrl', 'label' => __( 'Video file URL', 'rankcraft-seo' ), 'type' => 'url' ),
				array( 'key' => 'embedUrl', 'label' => __( 'Embed URL', 'rankcraft-seo' ), 'type' => 'url' ),
			) ),
			'JobPosting'          => array( 'label' => __( 'Job posting', 'rankcraft-seo' ), 'fields' => array_merge( array(
				array( 'key' => 'title', 'label' => __( 'Job title', 'rankcraft-seo' ), 'type' => 'text', 'required' => true, 'placeholder' => '%%title%%' ),
				array( 'key' => 'description', 'label' => __( 'Description', 'rankcraft-seo' ), 'type' => 'textarea', 'required' => true ),
				array( 'key' => 'datePosted', 'label' => __( 'Date posted', 'rankcraft-seo' ), 'type' => 'date', 'required' => true, 'placeholder' => '%%date%%' ),
				array( 'key' => 'validThrough', 'label' => __( 'Valid through', 'rankcraft-seo' ), 'type' => 'datetime' ),
				array( 'key' => 'employmentType', 'label' => __( 'Employment type', 'rankcraft-seo' ), 'type' => 'select', 'options' => array( 'FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'TEMPORARY', 'INTERN', 'VOLUNTEER', 'PER_DIEM', 'OTHER' ) ),
				array( 'key' => 'hiringOrganization', 'label' => __( 'Hiring organization', 'rankcraft-seo' ), 'type' => 'text', 'placeholder' => '%%sitename%%' ),
				array( 'key' => 'remote', 'label' => __( 'Remote job', 'rankcraft-seo' ), 'type' => 'bool' ),
			), $address, array(
				array( 'key' => 'salaryMin', 'label' => __( 'Salary from', 'rankcraft-seo' ), 'type' => 'number' ),
				array( 'key' => 'salaryMax', 'label' => __( 'Salary to', 'rankcraft-seo' ), 'type' => 'number' ),
				$currency,
				array( 'key' => 'salaryUnit', 'label' => __( 'Per', 'rankcraft-seo' ), 'type' => 'select', 'options' => array( 'HOUR', 'DAY', 'WEEK', 'MONTH', 'YEAR' ) ),
			) ) ),
			'Review'              => array( 'label' => __( 'Review', 'rankcraft-seo' ), 'fields' => array(
				array( 'key' => 'itemName', 'label' => __( 'Item reviewed', 'rankcraft-seo' ), 'type' => 'text', 'required' => true ),
				array( 'key' => 'itemType', 'label' => __( 'Item type', 'rankcraft-seo' ), 'type' => 'select', 'options' => array( 'Product', 'Book', 'Course', 'Event', 'LocalBusiness', 'Movie', 'Organization', 'Recipe', 'SoftwareApplication', 'Game', 'CreativeWorkSeason' ) ),
				array( 'key' => 'ratingValue', 'label' => __( 'Rating', 'rankcraft-seo' ), 'type' => 'number', 'required' => true ),
				array( 'key' => 'bestRating', 'label' => __( 'Best possible rating', 'rankcraft-seo' ), 'type' => 'number', 'placeholder' => '5' ),
				array( 'key' => 'author', 'label' => __( 'Review author', 'rankcraft-seo' ), 'type' => 'text', 'required' => true, 'placeholder' => '%%author%%' ),
				array( 'key' => 'reviewBody', 'label' => __( 'Review text', 'rankcraft-seo' ), 'type' => 'textarea' ),
			) ),
			'ItemList'            => array( 'label' => __( 'Item list', 'rankcraft-seo' ), 'fields' => array(
				array( 'key' => 'items', 'label' => __( 'Items', 'rankcraft-seo' ), 'type' => 'pairs', 'required' => true, 'sub' => array( array( 'key' => 'name', 'label' => __( 'Name', 'rankcraft-seo' ), 'type' => 'text' ), array( 'key' => 'url', 'label' => 'URL', 'type' => 'url' ) ) ),
			) ),
			'ProfilePage'         => array( 'label' => __( 'Profile page', 'rankcraft-seo' ), 'fields' => array(
				array( 'key' => 'name', 'label' => __( 'Person name', 'rankcraft-seo' ), 'type' => 'text', 'required' => true, 'placeholder' => '%%author%%' ),
				array( 'key' => 'jobTitle', 'label' => __( 'Job title', 'rankcraft-seo' ), 'type' => 'text' ),
				$desc, $image,
				array( 'key' => 'sameAs', 'label' => __( 'Profile URLs', 'rankcraft-seo' ), 'type' => 'list' ),
			) ),
			'LocalBusiness'       => array( 'label' => __( 'Local business', 'rankcraft-seo' ), 'fields' => array_merge( array( $name, $desc, $image, array( 'key' => 'telephone', 'label' => __( 'Phone', 'rankcraft-seo' ), 'type' => 'text' ), array( 'key' => 'priceRange', 'label' => __( 'Price range', 'rankcraft-seo' ), 'type' => 'text', 'placeholder' => '$$' ) ), $address ) ),
			'Person'              => array( 'label' => __( 'Person', 'rankcraft-seo' ), 'fields' => array(
				$name,
				array( 'key' => 'jobTitle', 'label' => __( 'Job title', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'email', 'label' => __( 'Email', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'url', 'label' => __( 'Website', 'rankcraft-seo' ), 'type' => 'url', 'placeholder' => '%%url%%' ),
				$image, $desc,
				array( 'key' => 'sameAs', 'label' => __( 'Profiles (sameAs)', 'rankcraft-seo' ), 'type' => 'list' ),
			) ),
			'MusicAlbum'          => array( 'label' => __( 'Music album', 'rankcraft-seo' ), 'fields' => array(
				$name,
				array( 'key' => 'byArtist', 'label' => __( 'Artist', 'rankcraft-seo' ), 'type' => 'text', 'required' => true ),
				array( 'key' => 'datePublished', 'label' => __( 'Release date', 'rankcraft-seo' ), 'type' => 'date' ),
				array( 'key' => 'genre', 'label' => __( 'Genre', 'rankcraft-seo' ), 'type' => 'text' ),
				array( 'key' => 'numTracks', 'label' => __( 'Number of tracks', 'rankcraft-seo' ), 'type' => 'number' ),
				$image, $desc,
			) ),
			'Restaurant'          => array( 'label' => __( 'Restaurant', 'rankcraft-seo' ), 'fields' => array_merge( array( $name, $desc, $image, array( 'key' => 'telephone', 'label' => __( 'Phone', 'rankcraft-seo' ), 'type' => 'text' ), array( 'key' => 'priceRange', 'label' => __( 'Price range', 'rankcraft-seo' ), 'type' => 'text' ), array( 'key' => 'servesCuisine', 'label' => __( 'Cuisine', 'rankcraft-seo' ), 'type' => 'text' ), array( 'key' => 'menu', 'label' => __( 'Menu URL', 'rankcraft-seo' ), 'type' => 'url' ), array( 'key' => 'acceptsReservations', 'label' => __( 'Accepts reservations', 'rankcraft-seo' ), 'type' => 'bool' ) ), $address ) ),
			'Custom'              => array( 'label' => __( 'Custom JSON-LD', 'rankcraft-seo' ), 'fields' => array(
				array( 'key' => 'json', 'label' => __( 'JSON-LD object (with @type, without @context)', 'rankcraft-seo' ), 'type' => 'code', 'required' => true ),
			) ),
		);
		/**
		 * Register more schema types (RankCraft SEO Pro adds Dataset, ClaimReview, Movie, …).
		 * Each needs a label and fields; unknown field types are dropped. Build the node with
		 * `rankcraft_seo_schema_build`.
		 *
		 * @param array $defs Type => {label, fields}.
		 */
		$extra = (array) apply_filters( 'rankcraft_seo_schema_definitions', array() );
		foreach ( $extra as $type => $def ) {
			if ( isset( $defs[ $type ] ) || ! preg_match( '/^[A-Z][A-Za-z]{1,60}$/', (string) $type ) || ! is_array( $def ) || empty( $def['label'] ) ) {
				continue; // Built-in types cannot be replaced; type names must be schema.org-style.
			}
			$fields = array_values( array_filter( (array) ( $def['fields'] ?? array() ), static fn( $f ) => is_array( $f ) && isset( $f['key'], $f['label'], $f['type'] ) && in_array( $f['type'], self::FIELD_TYPES, true ) ) );
			$defs[ (string) $type ] = array( 'label' => (string) $def['label'], 'fields' => $fields );
		}
		return $defs;
	}

	/** Types built by this class (others come from `rankcraft_seo_schema_build`). */
	public const BUILT_IN = array( 'Article', 'BlogPosting', 'NewsArticle', 'FAQPage', 'HowTo', 'Product', 'SoftwareApplication', 'Service', 'Event', 'Course', 'Person', 'MusicAlbum', 'Book', 'Recipe', 'VideoObject', 'JobPosting', 'Review', 'ItemList', 'ProfilePage', 'LocalBusiness', 'Restaurant', 'Custom' );

	/** Field types the builder supports. */
	public const FIELD_TYPES = array( 'text', 'textarea', 'number', 'url', 'date', 'datetime', 'duration', 'select', 'bool', 'list', 'pairs', 'code' );

	/**
	 * Clean user data for a type (keeps only known fields, typed).
	 *
	 * @param string $type Type.
	 * @param array  $data Data.
	 * @return array|\WP_Error
	 */
	public static function clean( string $type, array $data ) {
		$defs = self::definitions();
		if ( ! isset( $defs[ $type ] ) ) {
			return new \WP_Error( 'nxseo_schema_type', __( 'Unknown schema type.', 'rankcraft-seo' ), array( 'status' => 422 ) );
		}
		$out = array();
		foreach ( $defs[ $type ]['fields'] as $f ) {
			$v = $data[ $f['key'] ] ?? null;
			switch ( $f['type'] ) {
				case 'list':
					$out[ $f['key'] ] = array_values( array_filter( array_map( static fn( $x ) => \RankCraftSEO\Core\Text::line( (string) $x ), (array) $v ), 'strlen' ) );
					break;
				case 'pairs':
					$rows = array();
					foreach ( (array) $v as $row ) {
						if ( ! is_array( $row ) ) {
							continue;
						}
						$clean = array();
						foreach ( $f['sub'] as $sf ) {
							$sv                  = (string) ( $row[ $sf['key'] ] ?? '' );
							$clean[ $sf['key'] ] = 'textarea' === $sf['type'] ? wp_kses_post( $sv ) : ( 'url' === $sf['type'] ? esc_url_raw( $sv ) : \RankCraftSEO\Core\Text::line( $sv ) );
						}
						if ( implode( '', $clean ) !== '' ) {
							$rows[] = $clean;
						}
					}
					$out[ $f['key'] ] = $rows;
					break;
				case 'bool':
					$out[ $f['key'] ] = ! empty( $v );
					break;
				case 'code':
					$raw     = is_string( $v ) ? $v : wp_json_encode( $v );
					$decoded = json_decode( (string) $raw, true );
					if ( ! is_array( $decoded ) || empty( $decoded['@type'] ) ) {
						return new \WP_Error( 'nxseo_schema_json', __( 'Custom schema must be a JSON object with an "@type".', 'rankcraft-seo' ), array( 'status' => 422 ) );
					}
					unset( $decoded['@context'] );
					$out[ $f['key'] ] = self::clean_json( $decoded );
					break;
				case 'textarea':
					$out[ $f['key'] ] = \RankCraftSEO\Core\Text::area( (string) $v );
					break;
				case 'url':
					$s                = (string) $v;
					$out[ $f['key'] ] = false !== strpos( $s, '%%' ) ? \RankCraftSEO\Core\Text::line( $s ) : esc_url_raw( $s );
					break;
				default:
					$out[ $f['key'] ] = \RankCraftSEO\Core\Text::line( (string) $v );
			}
		}
		return $out;
	}

	/**
	 * Recursively clean custom JSON (strings stripped of tags; depth-limited).
	 *
	 * @param mixed $v     Value.
	 * @param int   $depth Depth.
	 * @return mixed
	 */
	private static function clean_json( $v, int $depth = 0 ) {
		if ( $depth > 8 ) {
			return null;
		}
		if ( is_array( $v ) ) {
			$o = array();
			foreach ( $v as $k => $x ) {
				$o[ is_int( $k ) ? $k : preg_replace( '/[^A-Za-z0-9@_:\-]/', '', (string) $k ) ] = self::clean_json( $x, $depth + 1 );
			}
			return $o;
		}
		if ( is_string( $v ) ) {
			return wp_strip_all_tags( $v );
		}
		return is_scalar( $v ) || null === $v ? $v : null;
	}

	/**
	 * Build a JSON-LD node.
	 *
	 * @param string $type Type.
	 * @param array  $d    Data (template variables already resolved).
	 * @param array  $ctx  {url, page_id, org_id}.
	 */
	public static function build( string $type, array $d, array $ctx ): array {
		$n    = static fn( $v ) => is_numeric( $v ) ? $v + 0 : null;
		$set  = static function ( array $node ) {
			return array_filter( $node, static fn( $v ) => ! ( null === $v || '' === $v || array() === $v ) );
		};
		$addr = static fn( $d ) => $set( array( '@type' => 'PostalAddress', 'streetAddress' => $d['street'] ?? '', 'addressLocality' => $d['city'] ?? '', 'addressRegion' => $d['region'] ?? '', 'postalCode' => $d['postal'] ?? '', 'addressCountry' => $d['country'] ?? '' ) );
		$agg  = static function ( $d ) use ( $n ) {
			return ( $n( $d['ratingValue'] ?? null ) && $n( $d['reviewCount'] ?? null ) ) ? array( '@type' => 'AggregateRating', 'ratingValue' => $n( $d['ratingValue'] ), 'reviewCount' => (int) $d['reviewCount'], 'bestRating' => 5 ) : null;
		};
		$offer = static function ( $d ) use ( $n, $set, $ctx ) {
			if ( null === $n( $d['price'] ?? null ) ) {
				return null;
			}
			return $set( array( '@type' => 'Offer', 'price' => (string) $d['price'], 'priceCurrency' => strtoupper( (string) ( $d['currency'] ?? '' ) ), 'availability' => ! empty( $d['availability'] ) ? 'https://schema.org/' . $d['availability'] : '', 'url' => $d['offerUrl'] ?? ( $ctx['url'] ?? '' ) ) );
		};
		$steps = static fn( $rows ) => array_values( array_map( static fn( $r, $i ) => array_filter( array( '@type' => 'HowToStep', 'position' => $i + 1, 'name' => $r['name'] ?? '', 'text' => wp_strip_all_tags( $r['text'] ?? '' ) ) ), (array) $rows, array_keys( (array) $rows ) ) );
		$base = array( '@type' => $type );

		if ( ! in_array( $type, self::BUILT_IN, true ) ) {
			/**
			 * Build the node for a type added through `rankcraft_seo_schema_definitions`.
			 *
			 * @param array|null $node Node or null.
			 * @param string     $type Type.
			 * @param array      $d    Resolved data.
			 * @param array      $ctx  {url, page_id, org_id, author}.
			 */
			$base = apply_filters( 'rankcraft_seo_schema_build', null, $type, $d, $ctx );
			if ( ! is_array( $base ) ) {
				return array();
			}
			$base['@type'] = $base['@type'] ?? $type;
		}

		switch ( $type ) {
			case 'FAQPage':
				$base['mainEntity'] = array_map( static fn( $q ) => array( '@type' => 'Question', 'name' => $q['question'], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $q['answer'] ) ), array_filter( (array) ( $d['questions'] ?? array() ), static fn( $q ) => '' !== ( $q['question'] ?? '' ) && '' !== ( $q['answer'] ?? '' ) ) );
				$base['mainEntity'] = array_values( $base['mainEntity'] );
				break;
			case 'HowTo':
				$base += array( 'name' => $d['name'] ?? '', 'description' => $d['description'] ?? '', 'image' => $d['image'] ?? '', 'totalTime' => $d['totalTime'] ?? '', 'supply' => array_map( static fn( $s ) => array( '@type' => 'HowToSupply', 'name' => $s ), (array) ( $d['supply'] ?? array() ) ), 'tool' => array_map( static fn( $s ) => array( '@type' => 'HowToTool', 'name' => $s ), (array) ( $d['tool'] ?? array() ) ), 'step' => $steps( $d['steps'] ?? array() ) );
				break;
			case 'Product':
				$base += array( 'name' => $d['name'] ?? '', 'description' => $d['description'] ?? '', 'image' => $d['image'] ?? '', 'sku' => $d['sku'] ?? '', 'gtin' => $d['gtin'] ?? '', 'brand' => ! empty( $d['brand'] ) ? array( '@type' => 'Brand', 'name' => $d['brand'] ) : null, 'offers' => $offer( $d ), 'aggregateRating' => $agg( $d ) );
				break;
			case 'SoftwareApplication':
				$base += array( 'name' => $d['name'] ?? '', 'description' => $d['description'] ?? '', 'applicationCategory' => $d['applicationCategory'] ?? '', 'operatingSystem' => $d['operatingSystem'] ?? '', 'offers' => $offer( $d ), 'aggregateRating' => $agg( $d ) );
				break;
			case 'Service':
				$base += array( 'name' => $d['name'] ?? '', 'description' => $d['description'] ?? '', 'serviceType' => $d['serviceType'] ?? '', 'areaServed' => $d['areaServed'] ?? '', 'provider' => ! empty( $ctx['org_id'] ) ? array( '@id' => $ctx['org_id'] ) : null, 'offers' => $offer( $d ) );
				break;
			case 'Event':
				$online = 'OnlineEventAttendanceMode' === ( $d['attendance'] ?? '' );
				$place  = $set( array( '@type' => 'Place', 'name' => $d['locationName'] ?? '', 'address' => $addr( $d ) ) );
				$loc    = $online ? array( '@type' => 'VirtualLocation', 'url' => $d['onlineUrl'] ?? '' ) : ( count( $place ) > 1 ? $place : null );
				$base  += array(
					'name' => $d['name'] ?? '', 'description' => $d['description'] ?? '', 'image' => $d['image'] ?? '', 'startDate' => self::iso( $d['startDate'] ?? '' ), 'endDate' => self::iso( $d['endDate'] ?? '' ),
					'eventAttendanceMode' => ! empty( $d['attendance'] ) ? 'https://schema.org/' . $d['attendance'] : '', 'eventStatus' => ! empty( $d['eventStatus'] ) ? 'https://schema.org/' . $d['eventStatus'] : '',
					'location' => $loc, 'organizer' => ! empty( $d['organizer'] ) ? array( '@type' => 'Organization', 'name' => $d['organizer'] ) : null,
					'performer' => ! empty( $d['performer'] ) ? array( '@type' => 'PerformingGroup', 'name' => $d['performer'] ) : null, 'offers' => $offer( $d ),
				);
				break;
			case 'Course':
				$base += array( 'name' => $d['name'] ?? '', 'description' => $d['description'] ?? '', 'provider' => array( '@type' => 'Organization', 'name' => '' !== ( $d['provider'] ?? '' ) ? $d['provider'] : wp_strip_all_tags( get_bloginfo( 'name' ) ), 'sameAs' => home_url( '/' ) ) );
				break;
			case 'Person':
				$base += array( 'name' => $d['name'] ?? '', 'jobTitle' => $d['jobTitle'] ?? '', 'email' => $d['email'] ?? '', 'url' => $d['url'] ?? '', 'image' => $d['image'] ?? '', 'description' => $d['description'] ?? '', 'sameAs' => array_values( (array) ( $d['sameAs'] ?? array() ) ) );
				break;
			case 'MusicAlbum':
				$base += array( 'name' => $d['name'] ?? '', 'byArtist' => ! empty( $d['byArtist'] ) ? array( '@type' => 'MusicGroup', 'name' => $d['byArtist'] ) : null, 'datePublished' => $d['datePublished'] ?? '', 'genre' => $d['genre'] ?? '', 'numTracks' => $n( $d['numTracks'] ?? null ), 'image' => $d['image'] ?? '', 'description' => $d['description'] ?? '', 'url' => $ctx['url'] ?? '' );
				break;
			case 'Book':
				$base += array( 'name' => $d['name'] ?? '', 'author' => ! empty( $d['author'] ) ? array( '@type' => 'Person', 'name' => $d['author'] ) : null, 'isbn' => $d['isbn'] ?? '', 'bookFormat' => ! empty( $d['bookFormat'] ) ? 'https://schema.org/' . $d['bookFormat'] : '', 'datePublished' => $d['datePublished'] ?? '', 'publisher' => ! empty( $d['publisher'] ) ? array( '@type' => 'Organization', 'name' => $d['publisher'] ) : null, 'image' => $d['image'] ?? '', 'description' => $d['description'] ?? '', 'url' => $ctx['url'] ?? '' );
				break;
			case 'Recipe':
				$base += array(
					'name' => $d['name'] ?? '', 'image' => $d['image'] ?? '', 'description' => $d['description'] ?? '', 'prepTime' => $d['prepTime'] ?? '', 'cookTime' => $d['cookTime'] ?? '', 'totalTime' => $d['totalTime'] ?? '',
					'recipeYield' => $d['recipeYield'] ?? '', 'recipeCategory' => $d['recipeCategory'] ?? '', 'recipeCuisine' => $d['recipeCuisine'] ?? '', 'keywords' => $d['keywords'] ?? '',
					'recipeIngredient' => array_values( (array) ( $d['ingredients'] ?? array() ) ), 'recipeInstructions' => $steps( $d['steps'] ?? array() ),
					'nutrition' => ! empty( $d['calories'] ) ? array( '@type' => 'NutritionInformation', 'calories' => $d['calories'] ) : null, 'aggregateRating' => $agg( $d ),
					'author' => ! empty( $ctx['author'] ) ? array( '@type' => 'Person', 'name' => $ctx['author'] ) : null,
				);
				break;
			case 'VideoObject':
				$base += array( 'name' => $d['name'] ?? '', 'description' => $d['description'] ?? '', 'thumbnailUrl' => $d['thumbnailUrl'] ?? '', 'uploadDate' => $d['uploadDate'] ?? '', 'duration' => $d['duration'] ?? '', 'contentUrl' => $d['contentUrl'] ?? '', 'embedUrl' => $d['embedUrl'] ?? '' );
				break;
			case 'JobPosting':
				$salary = null;
				if ( $n( $d['salaryMin'] ?? null ) || $n( $d['salaryMax'] ?? null ) ) {
					$salary = array( '@type' => 'MonetaryAmount', 'currency' => strtoupper( (string) ( $d['currency'] ?? '' ) ), 'value' => $set( array( '@type' => 'QuantitativeValue', 'minValue' => $n( $d['salaryMin'] ?? null ), 'maxValue' => $n( $d['salaryMax'] ?? null ), 'unitText' => $d['salaryUnit'] ?? 'YEAR' ) ) );
				}
				$base += array(
					'title' => $d['title'] ?? '', 'description' => $d['description'] ?? '', 'datePosted' => $d['datePosted'] ?? '', 'validThrough' => self::iso( $d['validThrough'] ?? '' ), 'employmentType' => $d['employmentType'] ?? '',
					'hiringOrganization' => array( '@type' => 'Organization', 'name' => '' !== ( $d['hiringOrganization'] ?? '' ) ? $d['hiringOrganization'] : wp_strip_all_tags( get_bloginfo( 'name' ) ), 'sameAs' => home_url( '/' ) ),
					'jobLocationType' => ! empty( $d['remote'] ) ? 'TELECOMMUTE' : '', 'jobLocation' => count( $addr( $d ) ) > 1 ? array( '@type' => 'Place', 'address' => $addr( $d ) ) : null, 'baseSalary' => $salary,
				);
				break;
			case 'Review':
				$base += array( 'itemReviewed' => array( '@type' => ( $d['itemType'] ?? '' ) ?: 'Thing', 'name' => $d['itemName'] ?? '' ), 'reviewRating' => $set( array( '@type' => 'Rating', 'ratingValue' => $n( $d['ratingValue'] ?? null ), 'bestRating' => $n( $d['bestRating'] ?? null ) ?? 5 ) ), 'author' => array( '@type' => 'Person', 'name' => $d['author'] ?? '' ), 'reviewBody' => $d['reviewBody'] ?? '' );
				break;
			case 'ItemList':
				$base['itemListElement'] = array_values( array_map( static fn( $r, $i ) => array_filter( array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $r['name'] ?? '', 'url' => $r['url'] ?? '' ) ), (array) ( $d['items'] ?? array() ), array_keys( (array) ( $d['items'] ?? array() ) ) ) );
				break;
			case 'ProfilePage':
				$base += array( 'mainEntity' => $set( array( '@type' => 'Person', 'name' => $d['name'] ?? '', 'jobTitle' => $d['jobTitle'] ?? '', 'description' => $d['description'] ?? '', 'image' => $d['image'] ?? '', 'sameAs' => array_values( (array) ( $d['sameAs'] ?? array() ) ) ) ) );
				break;
			case 'LocalBusiness':
			case 'Restaurant':
				$base += array( 'name' => $d['name'] ?? '', 'description' => $d['description'] ?? '', 'image' => $d['image'] ?? '', 'telephone' => $d['telephone'] ?? '', 'priceRange' => $d['priceRange'] ?? '', 'address' => $addr( $d ), 'servesCuisine' => $d['servesCuisine'] ?? '', 'menu' => $d['menu'] ?? '', 'acceptsReservations' => isset( $d['acceptsReservations'] ) && 'Restaurant' === $type ? (bool) $d['acceptsReservations'] : null, 'url' => $ctx['url'] ?? '' );
				break;
			case 'Custom':
				$base = (array) ( $d['json'] ?? array() );
				break;
		}
		if ( 'Custom' !== $type && ! in_array( (string) ( $base['@type'] ?? $type ), array( 'FAQPage', 'ProfilePage', 'ItemList', 'QAPage' ), true ) && ! empty( $ctx['page_id'] ) && ! isset( $base['mainEntityOfPage'] ) ) {
			$base['mainEntityOfPage'] = array( '@id' => $ctx['page_id'] );
		}
		/**
		 * Filter any built node (RankCraft SEO Pro adds about/mentions, speakable and custom properties).
		 *
		 * @param array  $node Node.
		 * @param string $type Type.
		 * @param array  $d    Resolved data.
		 * @param array  $ctx  Context.
		 */
		return self::prune( (array) apply_filters( 'rankcraft_seo_schema_node', $base, $type, $d, $ctx ) );
	}

	/**
	 * Remove empty values from a node (for extensions).
	 *
	 * @param array $node Node.
	 */
	public static function tidy( array $node ): array {
		return (array) self::prune( $node );
	}

	/**
	 * ISO 8601 with the site timezone (for extensions).
	 *
	 * @param mixed $v Value.
	 */
	public static function to_iso( $v ): string {
		return self::iso( $v );
	}

	/**
	 * Remove empty values recursively.
	 *
	 * @param mixed $v Value.
	 * @return mixed
	 */
	private static function prune( $v ) {
		if ( ! is_array( $v ) ) {
			return $v;
		}
		$out = array();
		foreach ( $v as $k => $x ) {
			$x = self::prune( $x );
			if ( null === $x || '' === $x || array() === $x ) {
				continue;
			}
			$out[ $k ] = $x;
		}
		return array_is_list( $v ) ? array_values( $out ) : $out;
	}

	/**
	 * Validate required fields of the builder data.
	 *
	 * @param string $type Type.
	 * @param array  $d    Resolved data.
	 * @return string[] Missing labels.
	 */
	public static function missing( string $type, array $d ): array {
		$missing = array();
		foreach ( self::definitions()[ $type ]['fields'] ?? array() as $f ) {
			if ( empty( $f['required'] ) ) {
				continue;
			}
			$v = $d[ $f['key'] ] ?? null;
			if ( null === $v || '' === $v || array() === $v ) {
				$missing[] = $f['label'];
			}
		}
		return $missing;
	}

	/**
	 * Add the site's UTC offset to a local "YYYY-MM-DDTHH:MM" value (Google expects a timezone).
	 *
	 * @param mixed $v Value.
	 */
	private static function iso( $v ): string {
		$v = (string) $v;
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $v ) ) {
			return ( new \DateTimeImmutable( $v, wp_timezone() ) )->format( 'c' );
		}
		return $v;
	}
}
