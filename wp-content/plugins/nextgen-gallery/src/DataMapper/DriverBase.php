<?php

namespace Imagely\NGG\DataMapper;

use Imagely\NGG\Display\I18N;
use Imagely\NGG\Util\Transient;

/**
 * Abstract base driver class for data mappers.
 *
 * Provides common functionality for database operations and entity management.
 */
abstract class DriverBase {

	/**
	 * Object name for this driver.
	 *
	 * @var string
	 */
	public $_object_name;

	/**
	 * Column definitions.
	 *
	 * @var array
	 */
	public $_columns = [];

	/**
	 * Table columns cache.
	 *
	 * @var array
	 */
	public $_table_columns = [];

	/**
	 * Serialized columns list.
	 *
	 * @var array
	 */
	public $_serialized_columns = [];

	/**
	 * Primary key column name.
	 *
	 * @var string
	 */
	public $primary_key_column = '';

	/**
	 * Whether to use cache.
	 *
	 * @var bool
	 */
	public $use_cache;

	/**
	 * Cache array.
	 *
	 * @var array
	 */
	public $cache = [];

	/**
	 * WP object cache group. Set in subclasses to enable cross-request caching.
	 *
	 * @var string
	 */
	protected $object_cache_group = '';

	/**
	 * Memoized cache version for this request; reset by flush_query_cache().
	 *
	 * @var string|null
	 */
	private ?string $cache_version_memo = null; // phpcs:ignore PHPCompatibility.Classes.NewTypedProperties.Found -- Plugin requires PHP 7.4 (nggallery.php header), which supports typed properties.

	/**
	 * TTL in seconds for WP object cache entries.
	 *
	 * @var int
	 */
	protected $object_cache_ttl = DAY_IN_SECONDS;

	/**
	 * Model class name.
	 *
	 * @var string
	 */
	public $model_class = '';

	/**
	 * Constructor.
	 *
	 * @param string $object_name The object name.
	 */
	public function __construct( $object_name = '' ) {
		$this->_object_name = $object_name;
		$this->lookup_columns();
	}

	abstract public function add_where_clause( $where_clauses, $join );
	abstract public function save_entity( $entity );
	abstract public function select( $fields = null );

	/**
	 * Appends a raw SQL fragment directly to the WHERE clause list, bypassing
	 * _parse_where_clause(). Use for conditions the parameterized system cannot
	 * express, such as OR predicates or IS NULL checks.
	 *
	 * Only supported by TableDriver. Drivers that do not use direct SQL (e.g.
	 * WPPostDriver) will throw a BadMethodCallException at runtime.
	 *
	 * The caller is responsible for ensuring the SQL is safe (no user input).
	 *
	 * @param string $sql Raw SQL condition, e.g. 'exclude = 0 OR exclude IS NULL'.
	 *
	 * @phpcs:ignore Squiz.Commenting.FunctionComment.InvalidNoReturn -- This base stub always throws; @return documents the contract TableDriver implements.
	 * @return self
	 * @throws \BadMethodCallException When called on a driver that does not support raw SQL.
	 */
	public function where_raw( $sql ) {
		throw new \BadMethodCallException(
			static::class . ' does not support where_raw(). Use TableDriver-based mappers for raw SQL conditions.'
		);
	}

	/**
	 * Gets the object name.
	 *
	 * @return string The object name.
	 */
	public function get_object_name() {
		return $this->_object_name;
	}

	/**
	 * Gets the table name.
	 *
	 * @global string $table_prefix
	 * @return string The table name.
	 */
	public function get_table_name() {
		global $table_prefix;
		global $wpdb;

		$prefix = $table_prefix;

		if ( null !== $wpdb && null !== $wpdb->prefix ) {
			$prefix = $wpdb->prefix;
		}

		return \apply_filters( 'ngg_datamapper_table_name', $prefix . $this->_object_name, $this->_object_name );
	}

	/**
	 * Looks up using SQL the columns existing in the database.
	 *
	 * Result is cached.
	 *
	 * @return array Array of column names.
	 */
	public function lookup_columns() {
		// Avoid doing multiple SHOW COLUMNS if we can help it.
		$key                  = Transient::create_key( 'col_in_' . $this->get_table_name(), 'columns' );
		$this->_table_columns = Transient::fetch( $key, false );

		if ( ! $this->_table_columns ) {
			$this->update_columns_cache();
		}

		return $this->_table_columns;
	}

	/**
	 * Looks up using SQL the columns existing in the database.
	 *
	 * @return void
	 */
	public function update_columns_cache() {
		global $wpdb;

		$key = Transient::create_key( 'col_in_' . $this->get_table_name(), 'columns' );

		$this->_table_columns = [];

		// $wpdb->prepare() cannot be used just yet as it only supported the %i placeholder for column names as of
		// WordPress 6.2 which is newer than NextGEN's current minimum WordPress version.
		//
		// TODO: Once NextGEN's minimum WP version is 6.2 or higher use wpdb->prepare() here.
		//
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
		foreach ( $wpdb->get_results( "SHOW COLUMNS FROM {$this->get_table_name()}" ) as $row ) {
			$this->_table_columns[] = $row->Field;
		}

		Transient::update( $key, $this->_table_columns );
	}

	/**
	 * Checks if a column exists in the table.
	 *
	 * @param string $column_name The column name to check.
	 * @return bool True if the column exists, false otherwise.
	 */
	public function has_column( $column_name ) {
		if ( empty( $this->_table_columns ) ) {
			$this->lookup_columns();
		}
	  // phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
		return array_search( $column_name, $this->_table_columns ) !== false;
	}

	/**
	 * Gets the primary key column name.
	 *
	 * @return string
	 */
	public function get_primary_key_column() {
		return $this->primary_key_column;
	}

	/**
	 * Returns the current version token for this mapper's WP object cache group.
	 * Creates one on first call; UUID ensures no collision with entries from prior version tokens.
	 */
	private function get_cache_version(): string {
		if ( $this->cache_version_memo !== null ) {
			return $this->cache_version_memo;
		}
		$ver = wp_cache_get( $this->object_cache_group . '_ver', $this->object_cache_group );
		if ( false === $ver ) {
			$ver = wp_generate_uuid4();
			if ( ! wp_cache_add( $this->object_cache_group . '_ver', $ver, $this->object_cache_group, $this->object_cache_ttl ) ) {
				// Another request won the race; use the version it stored.
				$stored = wp_cache_get( $this->object_cache_group . '_ver', $this->object_cache_group );
				if ( false !== $stored ) {
					$ver = $stored;
				}
				// If $stored is still false (evicted immediately), keep the locally generated UUID —
				// those entries will be orphaned until TTL but cause no data corruption.
			}
		}
		$this->cache_version_memo = (string) $ver;
		return $this->cache_version_memo;
	}

	public function cache( $key, $results ) {
		if ( $this->use_cache ) {
			$this->cache[ $key ] = $results;
			if ( ! empty( $this->object_cache_group ) ) {
				$version = $this->get_cache_version();
				wp_cache_set( md5( $key ) . '_v' . $version, $results, $this->object_cache_group, $this->object_cache_ttl );
			}
		}
	}

	public function get_from_cache( $key, $default_value = null ) {
		if ( $this->use_cache ) {
			if ( isset( $this->cache[ $key ] ) ) {
				return $this->cache[ $key ];
			}
			if ( ! empty( $this->object_cache_group ) ) {
				$version = $this->get_cache_version();
				$cached  = wp_cache_get( md5( $key ) . '_v' . $version, $this->object_cache_group );
				if ( false !== $cached && ( is_array( $cached ) || is_object( $cached ) ) ) {
					$this->cache[ $key ] = $cached;
					return $cached;
				}
			}
		}
		return $default_value;
	}

	public function flush_query_cache() {
		$this->cache              = [];
		$this->cache_version_memo = null;
		if ( ! empty( $this->object_cache_group ) ) {
			wp_cache_set(
				$this->object_cache_group . '_ver',
				wp_generate_uuid4(),
				$this->object_cache_group,
				$this->object_cache_ttl
			);
		}
	}

	/**
	 * Used to clean column or table names in a SQL query
	 *
	 * @param string $val
	 * @return string
	 */
	public function _clean_column( $val ) {
		// Security fix (SQLi): replace blacklist with identifier whitelist. Only allow [A-Za-z0-9_] to prevent injection into ORDER BY/column contexts.
		return preg_replace( '/[^A-Za-z0-9_]/', '', (string) $val );
	}

	/**
	 * Notes that a particular columns is serialized, and should be deserialized when converted to an entity
	 *
	 * @param string $column
	 */
	public function add_serialized_column( $column ) {
		$this->_serialized_columns[] = $column;
	}

	/**
	 * Deserializes columns for an object
	 *
	 * @param object $obj
	 * @throws \Exception When deserialization fails
	 */
	public function deserialize_columns( $obj ) {
		foreach ( $this->_serialized_columns as $column ) {
			if ( isset( $obj->$column ) && is_string( $obj->$column ) ) {
				$obj->$column = \Imagely\NGG\Util\Serializable::unserialize( $obj->$column );
			}
		}
	}

	/**
	 * Finds the first entity matching the conditions.
	 *
	 * @param array $conditions (optional)
	 * @return null|object
	 */
	public function find_first( $conditions = [] ) {
		$results = $this->select()->where_and( $conditions )->limit( 1, 0 )->run_query();
		if ( $results ) {
			return $this->convert_to_model( $results[0] );
		} else {
			return null;
		}
	}

	/**
	 * Finds all entities matching the conditions.
	 *
	 * @param array $conditions (optional)
	 * @return array
	 */
	public function find_all( $conditions = [] ) {
		$results = $this->select()->where_and( $conditions )->run_query();
		if ( $results ) {
			foreach ( $results as &$result ) {
				$result = $this->convert_to_model( $result );
			}
		}

		return $results;
	}

	/**
	 * Filters the query:
	 * array("post_title = %s", "Foo")
	 * OR
	 * array(
	 *     array("post_title = %s", "Foo")
	 * )
	 *
	 * @param array $conditions (optional)
	 * @return self
	 */
	public function where_and( $conditions = [] ) {
		return $this->_where( $conditions, 'AND' );
	}

	/**
	 * Adds WHERE conditions to the query.
	 *
	 * @param array $conditions (optional)
	 * @return self
	 */
	public function where( $conditions = [] ) {
		return $this->_where( $conditions, 'AND' );
	}

	/**
	 * Parses the where clauses. They could look like the following:
	 * array(
	 *  "post_id = 1"
	 *  array("post_id = %d", 1),
	 * )
	 *
	 * Or simply "post_id = 1"
	 *
	 * @param array|string $conditions
	 * @param string       $operator
	 * @return self
	 */
	public function _where( $conditions, $operator ) {
		$where_clauses = [];

		// If conditions is not an array, make it one.
		if ( ! is_array( $conditions ) ) {
			$conditions = [ $conditions ];
		} elseif ( ! empty( $conditions ) && ! is_array( $conditions[0] ) ) {
			// Just a single condition was passed, but with a bind.
			$conditions = [ $conditions ];
		}

		// Iterate through each condition.
		foreach ( $conditions as $condition ) {
			if ( is_string( $condition ) ) {
				$clause = $this->_parse_where_clause( $condition );
				if ( $clause ) {
					$where_clauses[] = $clause;
				}
			} else {
				$clause = array_shift( $condition );
				$clause = $this->_parse_where_clause( $clause, $condition );
				if ( $clause ) {
					$where_clauses[] = $clause;
				}
			}
		}

		// Add where clause to query.
		if ( $where_clauses ) {
			$this->add_where_clause( $where_clauses, $operator );
		}

		return $this;
	}

	/**
	 * Parses a where clause and returns an associative array
	 * representing the query
	 *
	 * E.g. parse_where_clause("post_title = %s", "Foo Bar")
	 *
	 * @global wpdb $wpdb
	 * @param string $condition
	 * @return array
	 */
	public function _parse_where_clause( $condition ) {
		$column   = '';
		$operator = '';
		$value    = '';
		$numeric  = true;

		// Substitute any placeholders.
		global $wpdb;
		$binds = func_get_args();
		$binds = isset( $binds[1] ) ? $binds[1] : []; // first argument is the condition.

		// Multi-value binds (the IN / BETWEEN forms) are pre-quoted below, so the un-escaping
		// step further down must skip them.
		$has_list_bind = false;

		foreach ( $binds as &$bind ) {

			// A bind could be an array, used for the 'IN' operator
			// or a simple scalar value. We need to convert arrays
			// into scalar values.
			if ( is_object( $bind ) ) {
				$bind = (array) $bind;
			}

			if ( is_array( $bind ) && ! empty( $bind ) ) {
				$has_list_bind = true;
				foreach ( $bind as &$val ) {
					if ( ! is_numeric( $val ) ) {
						$val     = '"' . addslashes( $val ) . '"';
						$numeric = false;
					}
				}
				$bind = implode( ',', $bind );
			} elseif ( is_array( $bind ) && empty( $bind ) ) {
				$bind = 'NULL';
			} elseif ( ! is_numeric( $bind ) ) {
				$numeric = false;
			}
		}

		if ( $binds ) {
			// PHP-CS triggers a false positive on this; $condition is a string that contains the placeholders.
			//
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$condition = $wpdb->prepare( $condition, $binds );
		}

		// Parse the where clause. The column and operator are removed by offset rather than with
		// str_replace(): the value is already interpolated into $condition by this point, so an
		// unbounded replace also strips the column name and the operator out of the value itself.
		if ( preg_match( '/^[^\s]+/', $condition, $match ) ) {
			$column    = trim( $match[0] );
			$condition = substr( $condition, strlen( $match[0] ) );
		}

		if ( preg_match( '/(NOT )?IN|(NOT )?LIKE|(NOT )?BETWEEN|[=!<>]+/i', $condition, $match, PREG_OFFSET_CAPTURE ) ) {
			$matched_operator = $match[0][0];
			$operator_offset  = $match[0][1];
			$operator         = strtolower( trim( $matched_operator ) );
			$condition        = substr( $condition, 0, $operator_offset )
				. substr( $condition, $operator_offset + strlen( $matched_operator ) );
			$value            = trim( $condition );
		}

		// Values will automatically be quoted, so remove them
		// If the value is part of an IN clause or BETWEEN clause and
		// has multiple values, we attempt to split the values apart into an
		// array and iterate over them individually.
		// 'not in' / 'not between' must split too — otherwise the multi-value bind reaches
		// add_where_clause() as the single string "v1,v2,v3" and gets cast to (float) v1,
		// silently producing `col NOT IN (v1)` and losing every value past the first comma.
		if ( 'in' === $operator || 'not in' === $operator ) {
			$values = preg_split( "/'?\s?(,)\s?'?/i", $value );
		} elseif ( 'between' === $operator || 'not between' === $operator ) {
			$values = preg_split( "/'?\s?(AND)\s?'?/i", $value );
		}

		// If there's a single value, treat it as an array so that we can still iterate.
		if ( empty( $values ) ) {
			$values = [ $value ];
		}

		// A single scalar bind still carries the escaping prepare() applied above. Drivers that
		// escape again when they build SQL have to undo that first pass, so flag it for them
		// rather than un-escaping here: drivers that hand the value to WP_Query instead need it
		// left exactly as prepare() produced it.
		$prepared = ! empty( $binds ) && ! $has_list_bind;

		foreach ( $values as $index => $value ) {
			$value            = preg_replace( "/^(\()?'/", '', $value );
			$value            = preg_replace( "/'(\))?$/", '', $value );
			$values[ $index ] = $value;
		}

		if ( count( $values ) > 1 ) {
			$value = $values;
		}

		// Return the WP Query meta query parameters.
		$retval = [
			'column'   => $column,
			'value'    => $value,
			'compare'  => strtoupper( $operator ),
			'type'     => $numeric ? 'numeric' : 'string',
			'prepared' => $prepared,
		];

		return $retval;
	}

	/**
	 * Strips slashes from a string, object, or array recursively.
	 *
	 * @param mixed $stdObject_or_array_or_string The value to strip slashes from.
	 * @return mixed The value with slashes stripped.
	 */
	public function strip_slashes( $stdObject_or_array_or_string ) {
		/**
		 * Some objects have properties that are recursive objects. To avoid this we have to keep track of what objects
		 * we've already processed when we're running this method recursively.
		 */
		static $level             = 0;
		static $processed_objects = [];

		++$level;
		$processed_objects[] = $stdObject_or_array_or_string;

		if ( is_string( $stdObject_or_array_or_string ) ) {
			$stdObject_or_array_or_string = str_replace( "\\'", "'", str_replace( '\"', '"', str_replace( '\\\\', '\\', $stdObject_or_array_or_string ) ) );
		} elseif ( is_object( $stdObject_or_array_or_string ) ) {
			// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
			if ( ! in_array( $stdObject_or_array_or_string, $processed_objects ) ) {
				foreach ( get_object_vars( $stdObject_or_array_or_string ) as $key => $val ) {
					if ( $stdObject_or_array_or_string !== $val && '_mapper' !== $key ) {
						$stdObject_or_array_or_string->$key = $this->strip_slashes( $val );
					}
				}
				$processed_objects[] = $stdObject_or_array_or_string;
			}
		} elseif ( is_array( $stdObject_or_array_or_string ) ) {
			foreach ( $stdObject_or_array_or_string as $key => $val ) {
				if ( '_mixins' !== $key ) {
					$stdObject_or_array_or_string[ $key ] = $this->strip_slashes( $val );
				}
			}
		}

		--$level;
		if ( 0 === $level ) {
			$processed_objects = [];
		}

		return $stdObject_or_array_or_string;
	}

	/**
	 * Converts a stdObject entity to a model
	 *
	 * @param object      $stdObject
	 * @param string|bool $context (optional)
	 * @return object
	 * @throws \E_InvalidEntityException When entity conversion fails
	 */
	public function convert_to_model( $stdObject, $context = false ) {
		try {
			$this->_convert_to_entity( $stdObject );
		} catch ( \Exception $ex ) {
			throw new \E_InvalidEntityException( esc_html( $ex->getMessage() ) );
		}

		return $this->create( $stdObject );
	}

	/**
	 * Determines whether an object is actually a model
	 *
	 * @param mixed $obj
	 * @return bool
	 */
	public function is_model( $obj ) {
		return is_subclass_of( $obj, '\Imagely\NGG\DataMapper\Model' );
	}

	/**
	 * If a field has no value, then use the default value.
	 *
	 * @param mixed ...$args Variable arguments: first argument must be \stdClass|Model object.
	 * @throws \E_InvalidEntityException When object is not an object
	 */
	public function set_default_value( ...$args ) {
		$array         = null;
		$field         = null;
		$default_value = null;
		$obj           = $args[0] ?? null;

		// The first argument MUST be an object.
		if ( ! is_object( $obj ) ) {
			throw new \E_InvalidEntityException();
		}

		// Handle #1.
		if ( count( $args ) == 4 ) {
			list($obj, $array, $field, $default_value) = $args;
			if ( ! isset( $obj->{$array} ) || ! is_array( $obj->{$array} ) ) {
				$obj->{$array}           = [];
				$obj->{$array}[ $field ] = null;
			} else {
				$arr = &$obj->{$array};
				if ( ! isset( $arr[ $field ] ) ) {
					$arr[ $field ] = null;
				}
			}
			$array = &$obj->{$array};
			$value = &$array[ $field ];
			if ( $value === '' || is_null( $value ) ) {
				$value = $default_value;
			}
		} else {
			// Handle #2.
			list($obj, $field, $default_value) = $args;
			if ( ! isset( $obj->$field ) ) {
				$obj->$field = null;
			}
			$value = $obj->$field;
			if ( $value === '' || is_null( $value ) ) {
				$obj->$field = $default_value;
			}
		}
	}

	public function has_defined_column( $name ) {
		$columns = $this->_columns;
		return isset( $columns[ $name ] );
	}

	public function cast_columns( $entity ) {
		foreach ( $this->_columns as $key => $properties ) {
			$value         = property_exists( $entity, $key ) ? $entity->$key : null;
			$default_value = $properties['default_value'];
			if ( ! is_null( $value ) && $value !== $default_value ) {
				$column_type = $this->_columns[ $key ]['type'];
				if ( preg_match( '/varchar|text/i', $column_type ) ) {
					if ( ! is_array( $value ) && ! is_object( $value ) ) {
						$entity->$key = strval( $value );
					}
				} elseif ( preg_match( '/decimal|numeric|double|float/i', $column_type ) ) {
					$entity->$key = floatval( $value );
				} elseif ( preg_match( '/int/i', $column_type ) ) {
					$entity->$key = intval( $value );
				} elseif ( preg_match( '/bool/i', $column_type ) ) {
					$entity->$key = ( $value ? true : false );
				}
			} else {
				// Add property and default value.
				$entity->$key = $default_value;
			}
		}
		return $entity;
	}

	/**
	 * Finds a particular entry by id
	 *
	 * @param int|\stdClass|Model $entity
	 * @return null|object|Model
	 */
	public function find( $entity ) {
		$retval = null;

		// Get primary key of the entity.
		$pkey = $this->get_primary_key_column();
		if ( ! is_numeric( $entity ) ) {
			$entity = isset( $entity->$pkey ) ? intval( $entity->$pkey ) : false;
		}

		// If we have an entity ID, then get the record.
		if ( $entity ) {
			$results = $this->select()->where_and( [ "{$pkey} = %d", $entity ] )->limit( 1, 0 )->run_query();

			if ( $results ) {
				$retval = $this->convert_to_model( $results[0] );
			}
		}

		return $retval;
	}

	/**
	 * Converts a stdObject to an Entity
	 *
	 * @param \stdClass $entity
	 * @return object
	 */
	public function _convert_to_entity( $entity ) {
		// Add extra columns to entity.
		if ( isset( $entity->extras ) ) {
			$extras = $entity->extras;
			unset( $entity->extras );
			foreach ( explode( ',', $extras ) as $extra ) {
				if ( $extra ) {
					$parts = explode( '@@', $extra );
					if ( count( $parts ) === 2 ) { // Ensure we have exactly two parts.
						list( $key, $value ) = $parts;
						if ( $this->has_defined_column( $key ) && ! isset( $entity->$key ) && $key !== 'extras_post_id' ) {
							$entity->$key = $value;
						}
					}
				}
			}
		}

		// Cast custom_post_id as integer.
		if ( isset( $entity->extras_post_id ) ) {
			$entity->extras_post_id = intval( $entity->extras_post_id );
		} else {
			$entity->extras_post_id = 0;
		}

		// Add name of the id_field to the entity, and convert the ID to an integer.
		$entity->id_field = $this->get_primary_key_column();

		// Cast columns to their appropriate data type.
		$this->cast_columns( $entity );

		// Strip slashes.
		$this->strip_slashes( $entity );

		// Deserialize columns.
		$this->deserialize_columns( $entity );

		return $entity;
	}

	/**
	 * Creates a new model
	 *
	 * @param array $properties (optional)
	 * @return object
	 */
	public function create( $properties = [] ) {
		$entity = new \stdClass();
		foreach ( $properties as $key => $value ) {
			$entity->$key = $value;
		}

		return new $this->model_class( $entity );
	}

	/**
	 * Saves an entity
	 *
	 * @param \stdClass|Model $entity
	 * @return bool|int Resulting ID or false upon failure
	 * @throws \E_InvalidEntityException When entity is an array instead of object
	 */
	public function save( $entity ) {
		$retval = false;
		$model  = $entity;

		$this->flush_query_cache();

		if ( is_array( $entity ) ) {
			throw new \E_InvalidEntityException();
		} elseif ( ! $this->is_model( $entity ) ) {
			// We can work with what we have. But we need to ensure that we've got a model.
			$model = $this->convert_to_model( $entity );
		}

		/*
		 * Translating gallery, album and image text is a display concern, but a display request
		 * can still be the one that writes the row -- dynamic thumbnail generation loads an image
		 * on the front end, adds a size to its meta_data and saves the whole entity back
		 * (GH #1264). Whatever hydration translated is put back as the row stores it for the
		 * duration of the write, then restored to the entity the caller is holding.
		 */
		$restored_text = I18N::restore_untranslated_entity_text( $model );

		try {
			if ( ! is_array( $model->validation() ) ) {
				$retval = $this->save_entity( $model );
			}
		} finally {
			I18N::reapply_entity_translation( $model, $restored_text );
		}

		$this->flush_query_cache();

		return $retval;
	}

	/**
	 * Gets validation errors for the entity
	 *
	 * @param \stdClass|Model $entity
	 * @return array
	 */
	public function get_errors( $entity ) {
		$model = $entity;
		if ( ! $this->is_model( $entity ) ) {
			$model = $this->convert_to_model( $entity );
		}

		return $model->validation();
	}

	/**
	 * Sets default values for an entity.
	 *
	 * @param object $entity The entity object.
	 */
	public function set_defaults( $entity ) {}

	/**
	 * Defines a column for this mapper.
	 *
	 * @param string        $name          The column name.
	 * @param string        $type          The column type.
	 * @param string|number $default_value The default value.
	 * @param bool          $extra         Whether this is an extra column.
	 * @return void
	 */
	public function define_column( $name, $type, $default_value = null, $extra = false ) {
		$this->_columns[ $name ] = [
			'type'          => $type,
			'default_value' => $default_value,
			'extra'         => $extra,
		];
	}
}
