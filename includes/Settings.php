<?php
/**
 * Plugin settings.
 *
 * @package SmokyPost
 */

namespace SmokyPost;

defined( 'ABSPATH' ) || exit;

final class Settings {

	const OPTION = 'smokypost_settings';

	/** Platforms in the free plugin. Add-ons can add more through the "smokypost_platforms" filter. */
	const PLATFORMS = array( 'facebook', 'instagram', 'linkedin', 'bluesky', 'mastodon', 'threads', 'tumblr' );

	const DEFAULT_TEMPLATE = "{title}\n\n{excerpt}\n\n{hashtags}";

	/**
	 * Every platform this site can share to.
	 *
	 * @return string[]
	 */
	public static function platforms() {
		return array_values( array_unique( array_map( 'sanitize_key', (array) apply_filters( 'smokypost_platforms', self::PLATFORMS ) ) ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'post_types'         => array( 'post' ),
			'default_platforms'  => self::platforms(),
			'share_programmatic' => true,
			'import_max_age'     => 24,
			'template'           => self::DEFAULT_TEMPLATE,
			'default_image'      => '',
			'hashtags_from_tags' => true,
			'delete_with_post'   => false,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * @param string $key Setting.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Validate and store the settings form.
	 *
	 * @param array<string, mixed> $input Raw form input (unslashed).
	 */
	public static function save( array $input ) {
		$types   = array_keys( self::shareable_post_types() );
		$clean   = array(
			'post_types'         => array_values( array_intersect( (array) ( $input['post_types'] ?? array() ), $types ) ),
			'default_platforms'  => array_values( array_intersect( (array) ( $input['default_platforms'] ?? array() ), self::platforms() ) ),
			'share_programmatic' => ! empty( $input['share_programmatic'] ),
			'import_max_age'     => max( 0, min( 720, absint( $input['import_max_age'] ?? 24 ) ) ),
			'template'           => self::clean_template( $input['template'] ?? '' ),
			'default_image'      => esc_url_raw( (string) ( $input['default_image'] ?? '' ) ),
			'hashtags_from_tags' => ! empty( $input['hashtags_from_tags'] ),
			'delete_with_post'   => ! empty( $input['delete_with_post'] ),
		);
		if ( '' === $clean['template'] ) {
			$clean['template'] = self::DEFAULT_TEMPLATE;
		}
		update_option( self::OPTION, $clean, false );
	}

	/**
	 * Sites that saved their settings before Bluesky and Mastodon existed get the same
	 * "automatic sharing on" default as the other platforms. Nothing is shared until an
	 * account is chosen.
	 */
	public static function add_fediverse_to_defaults() {
		if ( get_option( 'smokypost_bluesky_mastodon_default' ) ) {
			return;
		}
		$saved = get_option( self::OPTION, null );
		if ( is_array( $saved ) && isset( $saved['default_platforms'] ) ) {
			$saved['default_platforms'] = array_values( array_unique( array_merge( (array) $saved['default_platforms'], array( 'bluesky', 'mastodon' ) ) ) );
			update_option( self::OPTION, $saved, false );
		}
		update_option( 'smokypost_bluesky_mastodon_default', '1', false );
	}

	/**
	 * Same for Threads and Tumblr.
	 */
	public static function add_threads_tumblr_to_defaults() {
		if ( get_option( 'smokypost_threads_tumblr_default' ) ) {
			return;
		}
		$saved = get_option( self::OPTION, null );
		if ( is_array( $saved ) && isset( $saved['default_platforms'] ) ) {
			$saved['default_platforms'] = array_values( array_unique( array_merge( (array) $saved['default_platforms'], array( 'threads', 'tumblr' ) ) ) );
			update_option( self::OPTION, $saved, false );
		}
		update_option( 'smokypost_threads_tumblr_default', '1', false );
	}

	/**
	 * Turn automatic sharing to one platform on or off.
	 *
	 * @param string $platform Platform.
	 * @param bool   $on       On.
	 */
	public static function set_auto( $platform, $on ) {
		$all  = self::all();
		$list = array_diff( (array) $all['default_platforms'], array( $platform ) );
		if ( $on ) {
			$list[] = $platform;
		}
		$all['default_platforms'] = array_values( array_intersect( self::platforms(), $list ) );
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Public post types except attachments.
	 *
	 * @return array<string, string> name => label
	 */
	public static function shareable_post_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$out[ $type->name ] = $type->labels->singular_name;
			}
		}
		return $out;
	}

	/**
	 * Message template for a platform. Add-ons can give a platform its own.
	 *
	 * @param string $platform Platform.
	 */
	public static function template_for( $platform ) {
		$all = self::all();
		return (string) apply_filters( 'smokypost_template', $all['template'], $platform );
	}

	public static function label( $platform ) {
		$labels = array(
			'facebook'  => 'Facebook',
			'instagram' => 'Instagram',
			'linkedin'  => 'LinkedIn',
			'bluesky'   => 'Bluesky',
			'mastodon'  => 'Mastodon',
			'threads'   => 'Threads',
			'tumblr'    => 'Tumblr',
		);
		$labels = (array) apply_filters( 'smokypost_platform_labels', $labels );
		return isset( $labels[ $platform ] ) ? $labels[ $platform ] : ucfirst( $platform );
	}

	/**
	 * @param mixed $value Raw template.
	 */
	private static function clean_template( $value ) {
		$value = sanitize_textarea_field( (string) $value );
		return mb_substr( trim( $value ), 0, 3000 );
	}
}
