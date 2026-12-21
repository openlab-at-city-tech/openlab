<?php

namespace Imagely\NGG\DataMappers;

use Imagely\NGG\DataMapper\TableDriver;
use Imagely\NGG\Display\I18N;
use Imagely\NGG\Util\Serializable;
use Imagely\NGG\Util\Transient;

/**
 * Album data mapper class.
 *
 * Handles database operations for album entities, including CRUD operations
 * and album-specific functionality.
 */
class Album extends TableDriver {

	/**
	 * Singleton instance of the Album mapper.
	 *
	 * @var Album|null
	 */
	private static $instance = null;

	/**
	 * The model class this mapper handles.
	 *
	 * @var string
	 */
	public $model_class = 'Imagely\NGG\DataTypes\Album';

	/**
	 * The primary key column name.
	 *
	 * @var string
	 */
	public $primary_key_column = 'id';

	/**
	 * Custom post name for legacy compatibility.
	 *
	 * @var string
	 */
	public $custom_post_name = 'mixin_nextgen_table_extras';

	/**
	 * WP object cache group.
	 *
	 * @var string
	 */
	protected $object_cache_group = 'ngg_albums';

	/**
	 * Constructor.
	 *
	 * Defines the database table structure and initializes the mapper.
	 */
	public function __construct() {
		$this->define_column( 'albumdesc', 'TEXT' );
		$this->define_column( 'id', 'BIGINT', 0 );
		$this->define_column( 'name', 'VARCHAR(255)' );
		$this->define_column( 'pageid', 'BIGINT', 0 );
		$this->define_column( 'previewpic', 'BIGINT', 0 );
		$this->define_column( 'slug', 'VARCHAR(255)' );
		$this->define_column( 'sortorder', 'TEXT' );
		$this->define_column( 'extras_post_id', 'BIGINT', 0 );

		// Add date columns
		$this->define_column( 'date_created', 'DATETIME' );
		$this->define_column( 'date_modified', 'DATETIME' );

		// Add display type related columns
		$this->define_column( 'display_type', 'VARCHAR(255)', 'photocrati-nextgen_basic_compact_album' );
		$this->define_column( 'display_type_settings', 'MEDIUMTEXT' );

		$this->add_serialized_column( 'sortorder' );
		$this->add_serialized_column( 'display_type_settings' );

		parent::__construct( 'ngg_album' );
	}

	/**
	 * Gets the singleton instance of the Album mapper.
	 *
	 * @return Album The Album mapper instance.
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new Album();
		}
		return self::$instance;
	}

	/**
	 * Gets an album by its slug.
	 *
	 * @param string $slug The album slug to search for.
	 * @return null|\Imagely\NGG\DataTypes\Album The album entity or null if not found.
	 */
	public function get_by_slug( $slug ) {
		$sanitized_slug = sanitize_title( $slug );

		$results = $this->select()->where( [ 'slug = %s', $sanitized_slug ] )->limit( 1 )->run_query();

		// Slugs can be stored as raw UTF-8 (imports, legacy data, or a slug supplied to
		// save_entity(), which only sanitizes an empty one); sanitize_title() percent-encodes
		// those, so the query above can never match them.
		if ( empty( $results ) ) {
			$decoded = rawurldecode( $slug );
			if ( $decoded !== $sanitized_slug ) {
				$results = $this->select()->where( [ 'slug = %s', $decoded ] )->limit( 1 )->run_query();
			}
		}

		return array_pop( $results );
	}

	/**
	 * Saves an album entity to the database.
	 *
	 * @param \Imagely\NGG\DataTypes\Album $entity The album entity to save.
	 * @return mixed The result of the save operation.
	 */
	public function save_entity( $entity ) {
		// Set dates for new or existing entities
		$current_time = current_time( 'mysql', true );
		if ( empty( $entity->{$entity->id_field} ) ) {
			$entity->date_created = $current_time;
		}
		$entity->date_modified = $current_time;

		// Defaults are not baked into per-album settings here; absent types inherit global at render.
		$retval = parent::save_entity( $entity );

		if ( $retval ) {
			\do_action( 'ngg_album_updated', $entity );
			Transient::flush( 'displayed_gallery_rendering' );
			Transient::flush( 'rest_albums' );
		}

		return $retval;
	}

	/**
	 * Destroys an album entity.
	 *
	 * @param int|\Imagely\NGG\DataTypes\Album $entity The album ID or entity to destroy.
	 * @return bool True if successfully destroyed, false otherwise.
	 */
	public function destroy( $entity ) {
		$album_id = is_object( $entity ) ? (int) $entity->{$this->get_primary_key_column()} : (int) $entity;
		$retval   = parent::destroy( $entity );

		if ( $retval ) {
			// A parent album that kept the deleted album's "a{id}" entry counted it as a member forever (#1305).
			$this->remove_member_from_albums( 'a' . $album_id );
			Transient::flush( 'displayed_gallery_rendering' );
			Transient::flush( 'rest_albums' );
		}

		return $retval;
	}

	/**
	 * Removes a deleted gallery or album from the sortorder of every album that lists it.
	 *
	 * A dangling entry kept counting as a member, and an album holding only dangling entries never
	 * finished loading in the album editor (GH issue #1305).
	 *
	 * @param int|string $member    Gallery ID, or "a{id}" for a nested album.
	 * @param int[]      $image_ids Images of the deleted gallery: an album preview image among them is cleared.
	 * @return int Number of albums updated.
	 */
	public function remove_member_from_albums( $member, array $image_ids = [] ) {
		global $wpdb;

		$member    = (string) $member;
		$image_ids = array_map( 'intval', $image_ids );
		$updated   = 0;

		// sortorder is stored base64-encoded, so SQL cannot match the member: read two columns and decode here.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT `id`, `sortorder`, `previewpic` FROM `{$this->get_table_name()}`" );

		// Saving runs set_defaults(), which would otherwise store a translated name outside wp-admin.
		I18N::suspend_entity_translation();
		try {
			foreach ( (array) $rows as $row ) {
				// The member is already deleted when this runs: one unreadable row must not stop the rest.
				try {
					$sortorder = Serializable::unserialize( $row->sortorder );
				} catch ( \Exception $e ) {
					continue;
				}
				$sortorder = is_array( $sortorder ) ? $sortorder : [];
				$kept      = array_values(
					array_filter(
						$sortorder,
						function ( $entry ) use ( $member ) {
							return (string) $entry !== $member;
						}
					)
				);

				$clear_preview = in_array( (int) $row->previewpic, $image_ids, true );
				if ( count( $kept ) === count( $sortorder ) && ! $clear_preview ) {
					continue;
				}

				$album = $this->find( $row->id );
				if ( ! $album ) {
					continue;
				}

				$album->sortorder = $kept;
				if ( $clear_preview ) {
					$album->previewpic = 0;
				}

				if ( $this->save( $album ) ) {
					++$updated;
				}
			}
		} finally {
			I18N::resume_entity_translation();
		}

		return $updated;
	}

	/**
	 * Gets all available display types and their default settings
	 *
	 * @return array Array of display types and their default settings
	 */
	private function get_all_display_type_defaults() {
		$display_mapper = \Imagely\NGG\DataMappers\DisplayType::get_instance();
		$display_types  = $display_mapper->find_by_entity_type( 'album' );
		$defaults       = [];

		if ( ! $display_types ) {
			return $defaults;
		}

		foreach ( $display_types as $display_type ) {
			if ( ! empty( $display_type->hidden_from_ui ) ) {
				continue;
			}
			$defaults[ $display_type->name ] = $display_type->settings;
		}

		return $defaults;
	}

	/**
	 * Fills missing display types in the given per-album settings with the current global defaults.
	 * Presentation-only (admin UI); never persisted onto the album.
	 *
	 * @param array $settings Stored per-album display type settings keyed by display type name.
	 * @return array Settings with missing display types and untouched keys filled from current global.
	 */
	public function with_display_type_defaults( $settings ) {
		$settings = is_array( $settings ) ? $settings : [];

		foreach ( $this->get_all_display_type_defaults() as $type_name => $defaults ) {
			$sanitized_defaults = array_map(
				static function ( $value ) {
					return is_bool( $value ) ? (int) $value : $value;
				},
				$defaults
			);

			// Fill at the key level so a partially-customized type keeps its stored values but has its
			// untouched keys filled from the current global (not stale client-side defaults).
			$settings[ $type_name ] = isset( $settings[ $type_name ] ) && is_array( $settings[ $type_name ] )
				? array_merge( $sanitized_defaults, $settings[ $type_name ] )
				: $sanitized_defaults;
		}

		return $settings;
	}

	/**
	 * Sets default values for an album entity.
	 *
	 * @param \Imagely\NGG\DataTypes\Album $entity The album entity.
	 */
	public function set_defaults( $entity ) {
		$this->set_default_value( $entity, 'name', '' );
		$this->set_default_value( $entity, 'albumdesc', '' );
		$this->set_default_value( $entity, 'sortorder', [] );
		$this->set_default_value( $entity, 'pageid', 0 );
		$this->set_default_value( $entity, 'previewpic', 0 );
		$this->set_default_value( $entity, 'exclude', 0 );

		// Normalize sortorder to ensure all gallery IDs are integers and album IDs have 'a' prefix
		if ( ! empty( $entity->sortorder ) && is_array( $entity->sortorder ) ) {
			$entity->sortorder = array_map(
				function ( $item ) {
					// If it starts with 'a', it's an album - keep the prefix and sanitize the ID
					if ( is_string( $item ) && strpos( $item, 'a' ) === 0 ) {
							return 'a' . absint( substr( $item, 1 ) );
					}
					// Otherwise it's a gallery ID - convert to integer
					return absint( $item );
				},
				$entity->sortorder
			);
		}

		if ( isset( $entity->name ) && empty( $entity->slug ) ) {
			$entity->slug = \nggdb::get_unique_slug( sanitize_title( $entity->name ), 'album' );
		}

		if ( I18N::should_translate_entity_text() && ! empty( $entity->{$entity->id_field} ) ) {
			I18N::translate_entity_field( $entity, 'name', 'album_' . $entity->{$entity->id_field} . '_name' );
			I18N::translate_entity_field( $entity, 'albumdesc', 'album_' . $entity->{$entity->id_field} . '_description' );

			// these fields are set when the album is a child to another album.
			I18N::translate_entity_field( $entity, 'title', 'album_' . $entity->{$entity->id_field} . '_name' );
			I18N::translate_entity_field( $entity, 'galdesc', 'album_' . $entity->{$entity->id_field} . '_description' );
		}
	}
}
