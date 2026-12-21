<?php // phpcs:disable Squiz.Commenting,Generic.Commenting

namespace Imagely\NGG\DataMappers;

use Imagely\NGG\DataMappers\Album as AlbumMapper;
use Imagely\NGG\DataMappers\Image as ImageMapper;
use Imagely\NGG\DataStorage\Manager as StorageManager;
use Imagely\NGG\DataTypes\Gallery as GalleryType;

use Imagely\NGG\DataMapper\TableDriver;
use Imagely\NGG\Display\I18N;
use Imagely\NGG\PrivateGalleries\ClientPage;
use Imagely\NGG\PrivateGalleries\Registry as PrivateGalleries;
use Imagely\NGG\Settings\Settings;
use Imagely\NGG\Util\Transient;

/**
 * Gallery data mapper class.
 *
 * Handles database operations for gallery entities, including CRUD operations
 * and gallery-specific functionality.
 */
class Gallery extends TableDriver {

	/**
	 * Per-gallery display type setting keys the admin form saved under the wrong name, mapped to the
	 * key the display type reads: [ display type => [ legacy key => key ] ].
	 */
	const LEGACY_SETTING_KEYS = [
		'photocrati-nextgen_pro_blog_gallery' => [ 'image_spacing' => 'spacing' ],
	];

	/**
	 * Singleton instance of the Gallery mapper.
	 *
	 * @var Gallery|null
	 */
	private static $instance = null;

	/**
	 * The model class this mapper handles.
	 *
	 * @var string
	 */
	public $model_class = 'Imagely\NGG\DataTypes\Gallery';

	/**
	 * The primary key column name.
	 *
	 * @var string
	 */
	public $primary_key_column = 'gid';

	/**
	 * Custom post name for legacy compatibility.
	 *
	 * @var string
	 */
	public $custom_post_name = 'mixin_nextgen_table_extras';

	/**
	 * @var string
	 */
	protected $object_cache_group = 'ngg_galleries';

	/**
	 * Constructor.
	 *
	 * Defines the database table structure and initializes the mapper.
	 */
	public function __construct() {
		$this->define_column( 'author', 'INT', 0 );
		$this->define_column( 'extras_post_id', 'BIGINT', 0 );
		$this->define_column( 'galdesc', 'MEDIUMTEXT' );
		$this->define_column( 'gid', 'BIGINT', 0 );
		$this->define_column( 'name', 'VARCHAR(255)' );
		$this->define_column( 'pageid', 'INT', 0 );
		$this->define_column( 'path', 'TEXT' );
		$this->define_column( 'previewpic', 'INT', 0 );
		$this->define_column( 'slug', 'VARCHAR(255)' );
		$this->define_column( 'title', 'TEXT' );

		// Add date columns
		$this->define_column( 'date_created', 'DATETIME' );
		$this->define_column( 'date_modified', 'DATETIME' );

		// Add display type related columns
		$this->define_column( 'display_type', 'VARCHAR(255)', 'photocrati-nextgen_basic_thumbnails' );
		$this->define_column( 'display_type_settings', 'MEDIUMTEXT' );
		$this->define_column( 'external_source', 'MEDIUMTEXT' );
		$this->define_column( 'is_private', 'TINYINT', 0 );

		$this->define_column( 'is_ecommerce_enabled', 'TINYINT', 0 );

		// Client page unlocks by logged-out visitors; written only by PrivateGalleries\Gate.
		$this->define_column( 'access_count', 'INT', 0 );
		$this->define_column( 'last_access_at', 'DATETIME' );

		if ( \C_NextGEN_Bootstrap::get_pro_api_version() < 4.0 ) {
			$this->define_column( 'pricelist_id', 'BIGINT', 0, true );
		}

		// Add serialized column for display type settings and external source
		$this->add_serialized_column( 'display_type_settings' );
		$this->add_serialized_column( 'external_source' );

		apply_filters( 'ngg_gallery_mapper_columns', $this );

		parent::__construct( 'ngg_gallery' );
	}

	/**
	 * Gets the singleton instance of the Gallery mapper.
	 *
	 * @return Gallery|\Imagely\NGGPro\Commerce\DataMappers\Gallery The Gallery mapper instance.
	 */
	public static function get_instance() {
		if ( ! self::$instance ) {
			$class          = apply_filters( 'ngg_datamapper_client_gallery', __CLASS__ );
			self::$instance = new $class();
		}
		return self::$instance;
	}

	/**
	 * Gets a gallery by its slug.
	 *
	 * @param string $slug The gallery slug to search for.
	 * @return GalleryType|null The gallery entity or null if not found.
	 */
	public function get_by_slug( $slug ) {
		$sanitized_slug = sanitize_title( $slug );

		// Try finding the gallery by slug first; if nothing is found assume that the user passed a gallery id.
		$retval = $this->select()->where( [ 'slug = %s', $sanitized_slug ] )->limit( 1 )->run_query();

		// NextGen used to turn "This & That" into "this-&amp;-that" when assigning gallery slugs.
		// Retry once; recursing never ended (str_replace() re-adds '&').
		if ( empty( $retval ) && strpos( $slug, '&' ) !== false ) {
			$escaped = sanitize_title( str_replace( '&', '&amp;', $slug ) );
			$retval  = $this->select()->where( [ 'slug = %s', $escaped ] )->limit( 1 )->run_query();
		}

		// Slugs can be stored as raw UTF-8 (imports, legacy data, a sanitize_title filter),
		// which sanitize_title() percent-encodes, so the query above can never match them.
		if ( empty( $retval ) ) {
			$decoded = rawurldecode( $slug );
			if ( $decoded !== $sanitized_slug ) {
				$retval = $this->select()->where( [ 'slug = %s', $decoded ] )->limit( 1 )->run_query();
			}
		}

		return reset( $retval );
	}

	/**
	 * Sets the preview image for a gallery.
	 *
	 * @param int|GalleryType $gallery       The gallery ID or gallery entity.
	 * @param int|object      $image         The image ID or image entity to set as preview.
	 * @param bool            $only_if_empty Whether to only set if no preview exists. Default false.
	 * @return bool True if the preview image was set successfully, false otherwise.
	 */
	public function set_preview_image( $gallery, $image, $only_if_empty = false ) {
		$retval = false;

		// We need the gallery object.
		if ( is_numeric( $gallery ) ) {
			$gallery = $this->find( $gallery );
		}

		// We need the image id.
		if ( ! is_numeric( $image ) ) {
			if ( method_exists( $image, 'id' ) ) {
				$image = $image->id();
			} else {
				$image = $image->{$image->id_field};
			}
		}

		if ( $gallery && $image ) {
			if ( ( $only_if_empty && ! $gallery->previewpic ) || ! $only_if_empty ) {
				$gallery->previewpic = $image;
				$retval              = $this->save( $gallery );
			}
		}

		return $retval;
	}

	/**
	 * Uses the title property as the post title when the Custom Post driver is used.
	 *
	 * @param GalleryType $entity The gallery entity.
	 * @return string The post title.
	 */
	public function get_post_title( $entity ) {
		return $entity->title;
	}

	/**
	 * Gets all available display types and their default settings
	 *
	 * @return array Array of display types and their default settings
	 */
	private function get_all_display_type_defaults() {
		$display_mapper = \Imagely\NGG\DataMappers\DisplayType::get_instance();
		$display_types  = $display_mapper->find_all();
		$defaults       = [];

		foreach ( $display_types as $display_type ) {
			if ( ! empty( $display_type->hidden_from_ui ) ) {
				continue;
			}
			$defaults[ $display_type->name ] = $display_type->settings;
		}

		return $defaults;
	}

	/**
	 * Moves a per-gallery setting stored under a key the admin form used by mistake to the key the
	 * display type reads. The Customize tab saved Pro Blog spacing as image_spacing, which the Pro Blog
	 * renderer never reads (nextgen-gallery-pro#554). The form now saves spacing, so a stored
	 * image_spacing is always the value the user entered there.
	 *
	 * @param string $type_name Display type name.
	 * @param array  $settings  Stored settings for that display type on one gallery.
	 * @return array
	 */
	public static function normalize_display_type_settings( $type_name, $settings ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}

		foreach ( self::LEGACY_SETTING_KEYS[ $type_name ] ?? [] as $legacy_key => $key ) {
			if ( array_key_exists( $legacy_key, $settings ) ) {
				$settings[ $key ] = $settings[ $legacy_key ];
				unset( $settings[ $legacy_key ] );
			}
		}

		return $settings;
	}

	/**
	 * Fills missing display types in the given per-gallery settings with the current global defaults.
	 * Presentation-only (admin UI); never persisted onto the gallery.
	 *
	 * @param array $settings Stored per-gallery display type settings keyed by display type name.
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

			// is_ecommerce_enabled is a gallery-level column, not a per-display-type setting.
			unset( $sanitized_defaults['is_ecommerce_enabled'] );

			// A misnamed key left in the global settings is dropped rather than moved: moving it would
			// overwrite the gallery's own value for the real key.
			foreach ( array_keys( self::LEGACY_SETTING_KEYS[ $type_name ] ?? [] ) as $legacy_key ) {
				unset( $sanitized_defaults[ $legacy_key ] );
			}

			// Fill at the key level: a partially-customized type keeps its stored values but has its
			// untouched keys filled from the current global, so the admin UI shows live global values
			// (not stale client-side defaults) for keys the migration stripped as default-equal.
			$settings[ $type_name ] = isset( $settings[ $type_name ] ) && is_array( $settings[ $type_name ] )
				? array_merge( $sanitized_defaults, self::normalize_display_type_settings( $type_name, $settings[ $type_name ] ) )
				: $sanitized_defaults;
		}

		return $settings;
	}

	/**
	 * Leaves the access counters out of updates, so a save never overwrites a newer count.
	 *
	 * @param object $entity Gallery entity.
	 * @return array
	 */
	public function _convert_to_table_data( $entity ) {
		$data = parent::_convert_to_table_data( $entity );

		if ( ! empty( $data['gid'] ) ) {
			unset( $data['access_count'], $data['last_access_at'] );
		}

		return $data;
	}

	public function save_entity( $entity ) {
		$storage = StorageManager::get_instance();

		// Only PrivateGalleries\ClientPage may change the page or the flag of a set up private gallery.
		$gid = (int) ( $entity->{$this->get_primary_key_column()} ?? 0 );
		if ( $gid > 0 && ! ClientPage::is_writing() && PrivateGalleries::is_private( $gid ) ) {
			$entity->pageid     = PrivateGalleries::page_for( $gid );
			$entity->is_private = 1;
		}

		// Set dates using WordPress functions.
		$current_time = current_time( 'mysql', true );

		// Only set date_created for new galleries.
		if ( empty( $entity->{$entity->id_field} ) ) {
			$entity->date_created = $current_time;
		}

		// Always update modified date.
		$entity->date_modified = $current_time;

		// Defaults are not baked into per-gallery settings here; absent types inherit global at render.

		// A bug in NGG 2.1.24 allowed galleries to be created with spaces in the directory name, unreplaced by dashes
		// This causes a few problems everywhere, so we here allow users a way to fix those galleries by just re-saving.
		if ( false !== strpos( $entity->path, ' ' ) ) {
			$abspath = $storage->get_gallery_abspath( $entity->{$entity->id_field} );

			$pre_path = $entity->path;

			$entity->path = str_replace( ' ', '-', $entity->path );

			$new_abspath = str_replace( $pre_path, $entity->path, $abspath );

			// Begin adding -1, -2, etc. until we have a safe target: rename() will overwrite existing directories.
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( @file_exists( $new_abspath ) ) {
				$max_count         = 100;
				$count             = 0;
				$corrected_abspath = $new_abspath;
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				while ( @file_exists( $corrected_abspath ) && $count <= $max_count ) {
					++$count;
					$corrected_abspath = $new_abspath . '-' . $count;
				}
				$new_abspath  = $corrected_abspath;
				$entity->path = $entity->path . '-' . $count;
			}

			if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			}
			$wpfs = new \WP_Filesystem_Direct( null );
			$wpfs->move( $abspath, $new_abspath );
		}

		$slug = $entity->slug;

		$entity->slug = str_replace( ' ', '-', $entity->slug );
		$entity->slug = sanitize_title( $entity->slug );

		if ( $slug != $entity->slug ) {
			$entity->slug = \nggdb::get_unique_slug( $entity->slug, 'gallery' );
		}

		$retval = parent::save_entity( $entity );

		if ( $retval ) {
			$path = $storage->get_gallery_abspath( $entity );
			if ( ! file_exists( $path ) ) {
				wp_mkdir_p( $path );
				do_action( 'ngg_created_new_gallery', $entity->{$entity->id_field} );
			}

			/**
			 * Fires after every successful gallery save, new or existing; mirrors ngg_album_updated.
			 * ngg_created_new_gallery only fires when the gallery directory is first made, so a
			 * rename never reached it and WPML kept the title from creation time (#1243).
			 *
			 * @param \Imagely\NGG\DataTypes\Gallery $entity The saved gallery.
			 */
			do_action( 'ngg_gallery_updated', $entity );

			Transient::flush( 'displayed_gallery_rendering' );
			Transient::flush( 'rest_galleries' );
			PrivateGalleries::rebuild();
		}

		return $retval;
	}

	/**
	 * Destroys a gallery entity and optionally its dependencies.
	 *
	 * @param int|GalleryType $entity             The gallery ID or entity to destroy.
	 * @param bool            $with_dependencies Whether to also delete associated images and files. Default false.
	 * @return bool True if the gallery was successfully destroyed, false otherwise.
	 */
	public function destroy( $entity, $with_dependencies = false ) {
		$retval = false;

		if ( $entity ) {
			if ( is_numeric( $entity ) ) {
				$gallery_id = $entity;
				$entity     = $this->find( $gallery_id );
			} else {
				$gallery_id = $entity->{$entity->id_field};
			}

			// Read before the image rows go: an album preview image from this gallery is cleared with it (#1305).
			global $wpdb;
			$image_mapper = ImageMapper::get_instance();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$image_ids = $wpdb->get_col( $wpdb->prepare( "SELECT `pid` FROM `{$image_mapper->get_table_name()}` WHERE `galleryid` = %d", $gallery_id ) );

			// TODO: Look into making this operation more efficient.
			if ( $with_dependencies ) {
				// Delete the image files from the filesystem.
				$settings = Settings::get_instance();
				// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( $settings->deleteImg ) {
					$storage = StorageManager::get_instance();
					$storage->delete_gallery( $entity );
				}

				// Delete the image records from the DB.
				foreach ( $image_mapper->find_all_for_gallery( $gallery_id ) as $image ) {
					$image_mapper->destroy( $image );
				}

				$image_key   = $image_mapper->get_primary_key_column();
				$image_table = $image_mapper->get_table_name();

				// Delete tag associations no longer needed. The following SQL statement deletes all tag associates for
				// images that no longer exist.
				global $wpdb;

				// $wpdb->prepare() cannot be used just yet as it only supported the %i placeholder for column names as of
				// WordPress 6.2 which is newer than NextGEN's current minimum WordPress version.
				//
				// TODO: Once NextGEN's minimum WP version is 6.2 or higher use wpdb->prepare() here.
				//
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->query(
					"
                    DELETE wptr.* FROM {$wpdb->term_relationships} wptr
                    INNER JOIN {$wpdb->term_taxonomy} wptt
                    ON wptt.term_taxonomy_id = wptr.term_taxonomy_id
                    WHERE wptt.term_taxonomy_id = wptr.term_taxonomy_id
                    AND wptt.taxonomy = 'ngg_tag'
                    AND wptr.object_id NOT IN (SELECT {$image_key} FROM {$image_table})"
				);
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}

			$retval = parent::destroy( $entity );

			if ( $retval ) {
				// An album that kept the deleted gallery's ID never finished loading in the album editor (#1305).
				AlbumMapper::get_instance()->remove_member_from_albums( (int) $gallery_id, $image_ids );
				do_action( 'ngg_delete_gallery', $entity );
				Transient::flush( 'displayed_gallery_rendering' );
				Transient::flush( 'rest_galleries' );
				PrivateGalleries::rebuild();
			}
		}

		return $retval;
	}

	/**
	 * Sets default values for a gallery entity.
	 *
	 * @param GalleryType $entity The gallery entity to set defaults for.
	 */
	public function set_defaults( $entity ) {
		// If author is missing, then set to the current user id.
		$this->set_default_value( $entity, 'author', get_current_user_id() );
		$this->set_default_value( $entity, 'pageid', 0 );
		$this->set_default_value( $entity, 'previewpic', 0 );

		if ( I18N::should_translate_entity_text() && ! empty( $entity->{$entity->id_field} ) ) {
			I18N::translate_entity_field( $entity, 'title', 'gallery_' . $entity->{$entity->id_field} . '_name' );
			I18N::translate_entity_field( $entity, 'galdesc', 'gallery_' . $entity->{$entity->id_field} . '_description' );
		}
	}
}
