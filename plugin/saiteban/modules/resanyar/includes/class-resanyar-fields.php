<?php
/**
 * Collects the content of a post based on the configured field mapping.
 *
 * Works with regular post fields, custom fields and ACF fields, so the plugin
 * can be used on news, movie, music, blog or shop websites alike.
 *
 * @package Resanyar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post data collector.
 */
class Resanyar_Fields {

	/**
	 * ACF field lookup cache for the current request.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static $acf_index = array();

	/**
	 * Collect all template values for a post.
	 *
	 * @param int         $post_id   Post ID.
	 * @param string|null $site_type Optional site type key.
	 * @return array
	 */
	public static function collect( $post_id, $site_type = null ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return array();
		}

		$mapping   = Resanyar_Settings::fields();
		$general   = Resanyar_Settings::general();
		$site_type = null === $site_type || '' === $site_type ? Resanyar_Settings::site_type() : Resanyar_Settings::resolve_site_type( $site_type );

		$title       = self::resolve_title( $post, $mapping['title'], $site_type );
		$description = self::resolve_description( $post, $mapping['description'], absint( $general['max_description'] ) );
		$image_url   = self::resolve_image( $post, $mapping['image'] );

		$terms      = self::collect_terms( $post );
		$categories = implode( '، ', $terms['categories'] );
		$tags       = implode( '، ', $terms['tags'] );

		$author_id   = (int) $post->post_author;
		$author_name = $author_id ? get_the_author_meta( 'display_name', $author_id ) : '';
		$permalink   = get_permalink( $post );

		// ACF / custom field aliases used by the movie template.
		$fa_title    = self::meta_alias( array( 'fa_title', 'title_fa', 'movie_title', 'نام فارسی' ), $post->ID );
		$released    = self::meta_alias( array( 'released', 'release_year', 'year', 'سال تولید', 'سال انتشار' ), $post->ID );
		$imdb_rating = self::meta_alias( array( 'imdbRating', 'imdb_rating', 'imdb', 'IMDb', 'امتیاز IMDb', 'امتیاز' ), $post->ID );
		$duration    = self::meta_alias( array( 'time', 'duration', 'runtime', 'مدت زمان' ), $post->ID );
		$about       = self::meta_alias( array( 'about', 'description', 'story', 'synopsis', 'خلاصه داستان' ), $post->ID );
		$singer      = self::meta_alias( array( 'singer', 'artist', 'artist_name', 'خواننده', 'خواننده اصلی' ), $post->ID );
		$song        = self::meta_alias( array( 'song', 'track', 'music', 'آهنگ', 'نام آهنگ' ), $post->ID );
		$album       = self::meta_alias( array( 'album', 'آلبوم' ), $post->ID );
		$price       = self::resolve_price( $post );

		if ( '' === $title && '' !== $fa_title ) {
			$title = $fa_title;
		}

		$website_setting = isset( $general['website_url'] ) ? trim( (string) $general['website_url'] ) : '';
		$site_url        = '' !== $website_setting ? untrailingslashit( $website_setting ) : untrailingslashit( home_url() );
		$link_format     = isset( $general['link_format'] ) ? (string) $general['link_format'] : 'site_id';

		if ( 'permalink' === $link_format ) {
			$post_link = $permalink;
		} elseif ( 'wp_short' === $link_format ) {
			// WordPress default numeric short link: https://example.com/?p=16663
			$post_link = add_query_arg( 'p', (int) $post->ID, home_url( '/' ) );
		} else {
			// Short site address + numeric post ID: https://example.com/16663
			$post_link = $site_url . '/' . (int) $post->ID;
		}

		if ( ! isset( $general['send_image'] ) || ! $general['send_image'] ) {
			$image_url = '';
		}

		$data = array(
			'post_id'     => (int) $post->ID,
			'post_type'   => $post->post_type,
			'site_type'   => $site_type,
			'title'       => $title,
			'fa_title'    => '' !== $fa_title ? $fa_title : $title,
			'description' => $description,
			'about'       => '' !== $about ? $about : $description,
			'released'    => $released,
			'imdb_rating' => $imdb_rating,
			'duration'    => $duration,
			'singer'      => $singer,
			'song'        => $song,
			'album'       => $album,
			'price'       => $price,
			'link'        => $permalink,
			'post_link'   => $post_link,
			'site_url'    => untrailingslashit( home_url() ),
			'website_url' => $site_url,
			'site_name'   => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'date'        => get_the_date( '', $post ),
			'author'      => (string) $author_name,
			'categories'  => $categories,
			'tags'        => $tags,
			'footer'      => trim( (string) $general['footer_text'] ),
			'footer_text' => trim( (string) $general['footer_text'] ),
			'image_url'   => $image_url,
		);

		/**
		 * Filter collected values before rendering the caption.
		 *
		 * @param array   $data    Collected data.
		 * @param WP_Post $post    Post object.
		 */
		return apply_filters( 'resanyar_post_data', $data, $post );
	}

	/**
	 * Resolve the title value.
	 *
	 * @param WP_Post $post      Post.
	 * @param array   $mapping   Mapping row.
	 * @param string  $site_type Site type key.
	 * @return string
	 */
	protected static function resolve_title( $post, $mapping, $site_type ) {
		$source = isset( $mapping['source'] ) ? $mapping['source'] : 'auto';

		if ( 'meta' === $source && ! empty( $mapping['meta_key'] ) ) {
			$value = self::clean_text( self::meta_value( $mapping['meta_key'], $post->ID ) );
			if ( '' !== $value ) {
				return $value;
			}
		}

		$title = self::clean_text( get_the_title( $post ) );

		$prefer_acf = ( 'auto' === $source ) || '' === $title;
		if ( 'meta' !== $source && $prefer_acf ) {
			$acf_title = self::meta_alias( array( 'fa_title', 'title_fa', 'movie_title', 'song_title' ), $post->ID );
			if ( '' !== $acf_title ) {
				return $acf_title;
			}
		}

		if ( '' === $title ) {
			$title = self::meta_alias( array( 'title', 'name' ), $post->ID );
		}

		return $title;
	}

	/**
	 * Resolve the description value.
	 *
	 * @param WP_Post $post     Post.
	 * @param array   $mapping  Mapping row.
	 * @param int     $max_char Maximum characters (0 = unlimited).
	 * @return string
	 */
	protected static function resolve_description( $post, $mapping, $max_char ) {
		$source = isset( $mapping['source'] ) ? $mapping['source'] : 'auto';
		$value  = '';

		$about_keys = array( 'about', 'description', 'story', 'synopsis', 'خلاصه داستان' );

		if ( 'meta' === $source && ! empty( $mapping['meta_key'] ) ) {
			$value = self::clean_text( self::meta_value( $mapping['meta_key'], $post->ID ) );
		}

		if ( '' === $value && 'post_content' === $source ) {
			$value = resanyar_html_to_text( $post->post_content );
			if ( '' === $value ) {
				$value = self::meta_alias( $about_keys, $post->ID );
			}
		}

		if ( '' === $value && 'post_excerpt' === $source ) {
			$value = self::clean_text( $post->post_excerpt );
			if ( '' === $value ) {
				$value = self::meta_alias( $about_keys, $post->ID );
			}
			if ( '' === $value ) {
				$value = resanyar_html_to_text( $post->post_content );
			}
		}

		if ( '' === $value ) {
			// Auto (and fallback for empty mappings): ACF description, excerpt, content.
			$value = self::meta_alias( $about_keys, $post->ID );
			if ( '' === $value ) {
				$value = self::clean_text( $post->post_excerpt );
			}
			if ( '' === $value ) {
				$value = resanyar_html_to_text( $post->post_content );
			}
		}

		if ( $max_char > 0 && mb_strlen( $value ) > $max_char ) {
			$value = rtrim( mb_substr( $value, 0, $max_char ) ) . '…';
		}

		return $value;
	}

	/**
	 * Resolve the image URL.
	 *
	 * @param WP_Post $post    Post.
	 * @param array   $mapping Mapping row.
	 * @return string
	 */
	protected static function resolve_image( $post, $mapping ) {
		$source = isset( $mapping['source'] ) ? $mapping['source'] : 'auto';

		if ( 'none' === $source ) {
			return '';
		}

		if ( 'meta' === $source ) {
			$value = self::meta_value( isset( $mapping['meta_key'] ) ? $mapping['meta_key'] : '', $post->ID );
			return self::image_from_value( $value );
		}

		$url = get_the_post_thumbnail_url( $post, 'full' );
		if ( $url ) {
			return esc_url_raw( $url );
		}

		// Fall back to common ACF image fields when no featured image is set.
		foreach ( array( 'poster', 'image', 'thumbnail', 'cover', 'movie_poster', 'product_image', 'عکس' ) as $key ) {
			$raw = self::meta_value( $key, $post->ID );
			$url = self::image_from_value( $raw );
			if ( '' !== $url ) {
				return $url;
			}
		}

		return '';
	}

	/**
	 * Resolve a price (WooCommerce or ACF/meta).
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	protected static function resolve_price( $post ) {
		$price = self::meta_alias( array( 'price', 'قیمت' ), $post->ID );

		if ( 'product' === $post->post_type ) {
			$raw = get_post_meta( $post->ID, '_price', true );
			if ( '' !== $raw && '' === $price ) {
				if ( function_exists( 'wc_price' ) ) {
					$price = resanyar_html_to_text( wc_price( $raw ) );
				} else {
					$price = number_format_i18n( (float) $raw );
				}
			}
		}

		return $price;
	}

	/**
	 * Collect category and tag names from all public taxonomies of the post type.
	 *
	 * @param WP_Post $post Post.
	 * @return array{categories:string[],tags:string[]}
	 */
	protected static function collect_terms( $post ) {
		$categories = array();
		$tags       = array();

		$taxonomies = get_object_taxonomies( $post->post_type, 'objects' );
		if ( ! is_array( $taxonomies ) ) {
			$taxonomies = array();
		}

		foreach ( $taxonomies as $taxonomy => $object ) {
			if ( 'post_format' === $taxonomy || empty( $object->public ) ) {
				continue;
			}

			$terms = wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'names' ) );
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}

			$terms = array_map( 'wp_strip_all_tags', $terms );
			$is_tag = in_array( $taxonomy, array( 'post_tag', 'product_tag', 'tag', 'tags' ), true ) || false !== strpos( $taxonomy, 'tag' );

			if ( $is_tag ) {
				$tags = array_merge( $tags, $terms );
			} else {
				$categories = array_merge( $categories, $terms );
			}
		}

		return array(
			'categories' => array_values( array_unique( $categories ) ),
			'tags'       => array_values( array_unique( $tags ) ),
		);
	}

	/**
	 * Convert a meta value (URL, attachment ID, ACF array) to an image URL.
	 *
	 * @param mixed $value Meta value.
	 * @return string
	 */
	public static function image_from_value( $value ) {
		if ( is_array( $value ) ) {
			if ( ! empty( $value['url'] ) && is_string( $value['url'] ) ) {
				return esc_url_raw( $value['url'] );
			}
			if ( ! empty( $value['sizes'] ) && is_array( $value['sizes'] ) ) {
				foreach ( array( 'full', 'large', 'medium_large', 'medium' ) as $size ) {
					if ( ! empty( $value['sizes'][ $size ] ) ) {
						return esc_url_raw( $value['sizes'][ $size ] );
					}
				}
			}
			if ( ! empty( $value['ID'] ) ) {
				$url = wp_get_attachment_url( (int) $value['ID'] );
				return $url ? esc_url_raw( $url ) : '';
			}
			if ( ! empty( $value['id'] ) && is_numeric( $value['id'] ) ) {
				$url = wp_get_attachment_url( (int) $value['id'] );
				return $url ? esc_url_raw( $url ) : '';
			}
			return '';
		}

		if ( is_numeric( $value ) ) {
			$url = wp_get_attachment_url( (int) $value );
			return $url ? esc_url_raw( $url ) : '';
		}

		if ( is_string( $value ) && '' !== trim( $value ) ) {
			return esc_url_raw( trim( $value ) );
		}

		return '';
	}

	/**
	 * Read a custom field value; uses ACF when available.
	 *
	 * Accepts an ACF field name, field key or field label.
	 *
	 * @param string $key     Meta key / ACF field name or label.
	 * @param int    $post_id Post ID.
	 * @return mixed
	 */
	public static function meta_value( $key, $post_id ) {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			return '';
		}

		if ( function_exists( 'get_field' ) ) {
			$value = get_field( $key, $post_id );
			if ( self::has_value( $value ) ) {
				return $value;
			}

			$resolved = self::resolve_acf_field_name( $key, $post_id );
			if ( '' !== $resolved && $resolved !== $key ) {
				$value = get_field( $resolved, $post_id );
				if ( self::has_value( $value ) ) {
					return $value;
				}
			}
		}

		$value = get_post_meta( $post_id, $key, true );
		if ( self::has_value( $value ) ) {
			return $value;
		}

		// Last attempt: resolve an ACF label to its meta name.
		$resolved = self::resolve_acf_field_name( $key, $post_id );
		if ( '' !== $resolved && $resolved !== $key ) {
			$value = get_post_meta( $post_id, $resolved, true );
			if ( self::has_value( $value ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Whether a value is considered non-empty.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	protected static function has_value( $value ) {
		if ( null === $value || false === $value ) {
			return false;
		}
		if ( is_string( $value ) ) {
			return '' !== trim( $value );
		}
		if ( is_array( $value ) ) {
			return ! empty( $value );
		}
		return true;
	}

	/**
	 * Resolve an ACF field label (or key) to its field name for a post.
	 *
	 * @param string $needle  Field label, name or key.
	 * @param int    $post_id Post ID.
	 * @return string Field name or empty string.
	 */
	protected static function resolve_acf_field_name( $needle, $post_id ) {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
			return '';
		}

		$post_type = get_post_type( $post_id );
		$cache_key = (string) $post_type;
		$index     = self::acf_index( $cache_key, $post_type );
		$lookup    = mb_strtolower( trim( (string) $needle ) );

		if ( isset( $index[ $lookup ] ) ) {
			return $index[ $lookup ];
		}

		return '';
	}

	/**
	 * Build (and cache) a lowercase label/name/key → field name index for a post type.
	 *
	 * @param string $cache_key Cache key.
	 * @param string $post_type Post type.
	 * @return array<string, string>
	 */
	protected static function acf_index( $cache_key, $post_type ) {
		if ( isset( self::$acf_index[ $cache_key ] ) ) {
			return self::$acf_index[ $cache_key ];
		}

		$index  = array();
		$groups = acf_get_field_groups( array( 'post_type' => $post_type ) );
		if ( is_array( $groups ) ) {
			foreach ( $groups as $group ) {
				$fields = acf_get_fields( $group );
				if ( is_array( $fields ) ) {
					self::index_fields( $fields, $index );
				}
			}
		}

		self::$acf_index[ $cache_key ] = $index;
		return $index;
	}

	/**
	 * Recursively index ACF fields by name, key and label.
	 *
	 * @param array $fields Field list.
	 * @param array $index  Index (by reference).
	 * @return void
	 */
	protected static function index_fields( array $fields, array &$index ) {
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || empty( $field['name'] ) ) {
				continue;
			}
			$name = (string) $field['name'];
			foreach ( array( 'name', 'key', 'label' ) as $prop ) {
				if ( ! empty( $field[ $prop ] ) ) {
					$lookup = mb_strtolower( trim( (string) $field[ $prop ] ) );
					if ( '' !== $lookup && ! isset( $index[ $lookup ] ) ) {
						$index[ $lookup ] = $name;
					}
				}
			}
			if ( ! empty( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
				self::index_fields( $field['sub_fields'], $index );
			}
		}
	}

	/**
	 * Return the first non-empty formatted value from a list of field keys.
	 *
	 * @param string[] $keys    Candidate field keys/labels.
	 * @param int      $post_id Post ID.
	 * @return string
	 */
	public static function meta_alias( array $keys, $post_id ) {
		foreach ( $keys as $key ) {
			$value = self::meta_value( $key, $post_id );
			if ( self::has_value( $value ) ) {
				$text = self::format_value( $value );
				if ( '' !== $text ) {
					return $text;
				}
			}
		}

		return '';
	}

	/**
	 * Convert any scalar/array/ACF value to a clean plain-text string.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function format_value( $value ) {
		if ( null === $value || false === $value ) {
			return '';
		}

		if ( true === $value ) {
			return __( 'بله', 'resanyar' );
		}

		if ( is_object( $value ) ) {
			if ( $value instanceof WP_Post ) {
				return self::clean_plain( (string) $value->post_title );
			}
			if ( $value instanceof WP_Term ) {
				return self::clean_plain( (string) $value->name );
			}
			if ( method_exists( $value, '__toString' ) ) {
				return self::clean_plain( (string) $value );
			}
			return '';
		}

		if ( is_array( $value ) ) {
			// ACF image / file / link arrays.
			if ( isset( $value['url'] ) && is_string( $value['url'] ) && '' !== $value['url'] ) {
				return esc_url_raw( $value['url'] );
			}
			if ( isset( $value['ID'] ) && is_numeric( $value['ID'] ) ) {
				$url = wp_get_attachment_url( (int) $value['ID'] );
				if ( $url ) {
					return esc_url_raw( $url );
				}
			}
			if ( isset( $value['title'] ) && is_string( $value['title'] ) && '' !== $value['title'] ) {
				return self::clean_plain( $value['title'] );
			}
			if ( isset( $value['name'] ) && is_string( $value['name'] ) && '' !== $value['name'] ) {
				return self::clean_plain( $value['name'] );
			}
			if ( isset( $value['label'] ) && is_string( $value['label'] ) && '' !== $value['label'] ) {
				return self::clean_plain( $value['label'] );
			}

			$parts = array();
			foreach ( $value as $item ) {
				$text = self::format_value( $item );
				if ( '' !== $text ) {
					$parts[] = $text;
				}
			}

			return implode( '، ', array_values( array_unique( $parts ) ) );
		}

		if ( is_scalar( $value ) ) {
			return self::clean_plain( (string) $value );
		}

		return '';
	}

	/**
	 * Convert any scalar/array value to a clean plain-text string.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	protected static function clean_text( $value ) {
		return self::format_value( $value );
	}

	/**
	 * Clean a plain-text value.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	protected static function clean_plain( $value ) {
		$value = (string) $value;
		if ( false !== strpos( $value, '<' ) ) {
			$value = resanyar_html_to_text( $value );
		} else {
			$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$value = resanyar_normalize_text( $value );
		}

		return $value;
	}
}
