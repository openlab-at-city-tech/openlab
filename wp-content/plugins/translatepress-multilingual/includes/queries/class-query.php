<?php


if ( !defined('ABSPATH' ) )
    exit();

/**
 * Class TRP_Query
 *
 * Queries for translations in custom trp tables.
 *
 */
class TRP_Query{

    protected $table_name;
    public $db;
    protected $settings;
    protected $url_converter;
    protected $translation_render;
    protected $error_manager;
    protected $check_invalid_text;
    protected $tables_exist = array();
    protected $machine_translation_lock_table_checked = null;
    protected $db_sql_version = null;
    protected $gettext_normalized = null;
    protected $gettext_original_lookup_hash_available = null;
    protected $database_column_character_sets = array();
    protected $original_hash_support = array();

    /* gettext query components */
    protected $gettext_table_creation;
    protected $gettext_normalization;
    protected $gettext_insert_update;

    const NOT_TRANSLATED = 0;
    const MACHINE_TRANSLATED = 1;
    const HUMAN_REVIEWED = 2;
    const GETTEXT_TRANSLATED_IN_LANGUAGE_FILE = 4;
    const SIMILAR_TRANSLATED = 3;
    const BLOCK_TYPE_REGULAR_STRING = 0;
    const BLOCK_TYPE_ACTIVE = 1;
    const BLOCK_TYPE_DEPRECATED = 2;

    /**
     * TRP_Query constructor.
     * @param $settings
     */
    public function __construct( $settings ){
        global $wpdb;
        $this->db = $wpdb;
        $this->settings = $settings;

        $this->gettext_normalization = new TRP_Gettext_Normalization($settings);
        $this->gettext_table_creation = new TRP_Gettext_Table_Creation($settings);
        $this->gettext_insert_update = new TRP_Gettext_Insert_Update($settings);
    }

    public function get_query_component( $component ){
        return $this->$component;
    }


	/**
	 * Return an array of all the active translation blocks
	 *
	 * @param $language_code
	 *
	 * @return array|null|object
	 */
    public function get_all_translation_blocks( $language_code ){
        if ( apply_filters( 'trp_enable_translation_blocks_querying', true ) ) {
            $cache_key = 'get_all_translation_blocks_' . md5( $language_code );
            $dictionary = wp_cache_get( $cache_key, 'trp' );

            if ( false === $dictionary ) {
                $query      = "SELECT original, id, block_type, status FROM `" . sanitize_text_field( $this->get_table_name( $language_code ) ) . "` WHERE block_type = " . self::BLOCK_TYPE_ACTIVE . " OR block_type = " . self::BLOCK_TYPE_DEPRECATED;
                $dictionary = $this->db->get_results( $query, OBJECT_K );
                wp_cache_set( $cache_key, $dictionary, 'trp' );
            }
        }else{
            $dictionary = array();
        }
	    return $dictionary;
    }

    /**
     * Returns the translations for the provided strings.
     *
     * Only returns results where there actually is a translation ( != NOT_TRANSLATED )
     *
     * @param array $strings_array      Array of original strings to search for.
     * @param string $language_code     Language code to query for.
     * @return object                   Associative Array of objects with translations where key is original string.
     */
    public function get_existing_translations( $strings_array, $language_code, $block_type = null ){
        if ( !is_array( $strings_array ) || count ( $strings_array ) == 0 || !in_array( $language_code, $this->settings['translation-languages'] ) || $language_code === $this->settings['default-language'] ){
            return array();
        }
        if ( $block_type == null ){
	        $and_block_type = "";
        }else {
	        $and_block_type = " AND block_type = " . $block_type;
        }

        /* Do not add a condition for "translated <> '' because this would cause re-autotranslating. */
        $query = "SELECT original,translated, status FROM `" . sanitize_text_field( $this->get_table_name( $language_code ) ) . "` WHERE status != " . self::NOT_TRANSLATED . $and_block_type . " AND original IN ";

        $placeholders = array();
        $values = array();
        foreach( $strings_array as $string ){
            $placeholders[] = '%s';
            $values[] = $string;
        }

        $query .= "( " . implode ( ", ", $placeholders ) . " )";
	    $prepared_query = $this->db->prepare( $query, $values );
        $results = $this->db->get_results( $prepared_query, OBJECT  );

        if ( !empty( $results ) && is_array( $results ) ) {
            // There are edge cases where we have 2 results for the same original:
            // one with translated as empty string, one with non-empty translation. Keep the one with translation.
            $dictionary = [];
            foreach ( $results as $row ) {
                $key = $row->original;

                // If this key has never been added, simply add it
                if ( !isset( $dictionary[ $key ] ) ) {
                    $dictionary[ $key ] = $row;
                    continue;
                }

                // If current stored entry has empty 'translated'
                // and this new row has non-empty 'translated', replace it
                if (
                    empty( $dictionary[ $key ]->translated ) &&
                    !empty( $row->translated )
                ) {
                    $dictionary[ $key ] = $row;
                }

                // Otherwise do nothing — we keep the existing "better" record
            }
        } else {
            $dictionary = $results;
        }


        if( !$this->check_invalid_text ){
            $trp = TRP_Translate_Press::get_trp_instance();
            $this->check_invalid_text = $trp->get_component( 'check_invalid_text' );
        }
        $dictionary = $this->check_invalid_text->get_existing_translations_without_invalid_text($dictionary, $prepared_query, $strings_array, $language_code, $block_type );

        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_existing_translations()' ) );

        if ($this->db->last_error !== '' && !$this->check_invalid_text->is_invalid_data_error())
            $dictionary = false;

        $dictionary = apply_filters( 'trp_get_existing_translations', $dictionary, $prepared_query, $strings_array, $language_code, $block_type );
        if ( is_array( $dictionary ) && count( $dictionary ) === 0 && !$this->table_exists($this->get_table_name( $language_code )) && !$this->check_invalid_text->is_invalid_data_error()){
            // if table is missing then last_error is empty for the select query
            $this->maybe_record_automatic_translation_error(array( 'details' => 'Missing table ' . $this->get_table_name( $language_code ) . ' . To regenerate tables, try going to Settings->TranslatePress->General tab and Save Settings.'), true );
        }

        return $dictionary;
    }

    /**
     * Return constant used for entries without translations.
     *
     * @return int
     */
    public function get_constant_not_translated(){
        return self::NOT_TRANSLATED;
    }

    /**
     * Return constant used for entries with machine translation.
     *
     * @return int
     */
    public function get_constant_machine_translated(){
        return self::MACHINE_TRANSLATED;
    }

    /**
     * Return constant used for entries edited by humans.
     *
     * @return int
     */
    public function get_constant_human_reviewed(){
        return self::HUMAN_REVIEWED;
    }

    /**
     * Return constant used for gettext rows that mirror language-file translations.
     *
     * @return int
     */
    public function get_constant_gettext_translated_in_language_file(){
        return self::GETTEXT_TRANSLATED_IN_LANGUAGE_FILE;
    }

    /**
     * Return constant used for entries automatically filled by the original being a string similar to another string that has a translation.
     *
     * @return int
     */
    public function get_constant_similar_translated(){
        return self::SIMILAR_TRANSLATED;
    }

	/**
	 * Return constant used for individual strings, not part of a translation block
	 *
	 * @return int
	 */
	public function get_constant_block_type_regular_string(){
		return self::BLOCK_TYPE_REGULAR_STRING;
	}

	/**
	 * Return constant used for a translation block
	 *
	 * @return int
	 */
	public function get_constant_block_type_active(){
		return self::BLOCK_TYPE_ACTIVE;
	}

	/**
	 * Return constant used for a translation block, no longer in use (i.e. after being split )
	 *
	 * @return int
	 */
	public function get_constant_block_type_deprecated(){
		return self::BLOCK_TYPE_DEPRECATED;
	}

	/**
     * Check if table for specific language exists.
     *
     * If the table does not exists it is created.
     *
     * @param string $language_code
     */
    public function check_table( $default_language, $language_code ){
        $table_name = sanitize_text_field( $this->get_table_name( $language_code, $default_language ) );
        if ( ! $this->trp_table_exists_exact( $table_name ) ) {
            // table not in database. Create new table
            $charset_collate = $this->db->get_charset_collate();

            $sql = "CREATE TABLE `" . $table_name . "` (
                                    id bigint(20) AUTO_INCREMENT NOT NULL PRIMARY KEY,
                                    original  longtext NOT NULL,
                                    translated  longtext,
                                    status int(20) DEFAULT " . $this::NOT_TRANSLATED .",
                                    block_type int(20) DEFAULT " . $this::BLOCK_TYPE_REGULAR_STRING .",
                                    original_id bigint(20) DEFAULT NULL,
                                    original_hash char(32) DEFAULT NULL,
                                    UNIQUE KEY id (id),
                                    UNIQUE KEY original_hash_unique (original_hash),
                                    KEY original_id_lookup (original_id) )
                                     $charset_collate;";
            require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
            dbDelta( $sql );

            $sql_index = "CREATE INDEX index_name ON `" . $table_name . "` (original(100));";
            $this->db->query( $sql_index );

            // added index on block_type for performance improvement when creating a new dictionary table
            // for existing tables a function was added in class-upgrade on version 2.7.4
            $sql_index_block_type = "CREATE INDEX block_type ON `" . $table_name . "` (block_type);";
            $this->db->query( $sql_index_block_type );
            $this->reset_original_hash_support( $table_name );

            $this->maybe_record_automatic_translation_error(array( 'details' => 'Error creating regular tables' ) );

            if ( ! $this->trp_table_exists_exact( $table_name ) ) {
                // table still doesn't exist after creation
                $this->maybe_record_automatic_translation_error(array( 'details' => 'Error creating regular strings tables' ), true );
            }else {
                // full text index for original
                $sql_index = "CREATE FULLTEXT INDEX original_fulltext ON `" . $table_name . "`(original);";
                $this->db->query( $sql_index );

                //syncronize all translation blocks.
                $this->copy_all_translation_blocks_into_table($default_language, $language_code);
            }
        }else{
	        $this->check_for_block_type_column( $language_code, $default_language );
	        $this->check_for_original_id_column( $language_code, $default_language );
        }
    }

    /**
     * Check if table for machine translation logs exists.
     *
     * If the table does not exists it is created.
     *
     * @param string $language_code
     */
    public function check_machine_translation_log_table(){
        $table_name = $this->db->prefix . 'trp_machine_translation_log';
        if ( ! $this->trp_table_exists_exact( $table_name ) )
        {
            // table not in database. Create new table
            $charset_collate = $this->db->get_charset_collate();

            $sql = "CREATE TABLE `{$table_name}`(
                                    id bigint(20) AUTO_INCREMENT NOT NULL PRIMARY KEY,
                                    url text,
                                    timestamp datetime DEFAULT '0000-00-00 00:00:00',
                                    strings longtext,
                                    characters text,
                                    response longtext,
                                    lang_source text,
                                    lang_target text,
                                    UNIQUE KEY id (id) )
                                     {$charset_collate};";
            require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
            dbDelta( $sql );

            $this->maybe_record_automatic_translation_error(array( 'details' => 'Error creating machine translation log tables' ) );

            if ( ! $this->trp_table_exists_exact( $table_name ) )
            {
                $this->maybe_record_automatic_translation_error(array( 'details' => 'Error creating machine translation log tables' ), true );
                // something failed. Table still doesn't exist.
                return false;
            }
            // table exists
            return true;
        }
        //table exists
        return true;
    }

    /**
     * Return table name for the machine translation locks table
     *
     * @return string                       Table name.
     */
    public function get_table_name_for_machine_translation_locks(){
        return apply_filters( 'trp_table_name_machine_translation_locks', sanitize_text_field( $this->db->prefix . 'trp_machine_translation_locks' ), $this->db->prefix );
    }

    /**
     * Create the machine translation locks table if it doesn't exist.
     *
     * @return bool     Whether the table is available.
     */
    public function check_machine_translation_lock_table(){
        if ( $this->machine_translation_lock_table_checked !== null ){
            return $this->machine_translation_lock_table_checked;
        }

        $table_name = $this->get_table_name_for_machine_translation_locks();

        if ( $this->table_exists( $table_name ) ){
            $owner_column = $this->db->get_results( "SHOW COLUMNS FROM `" . $table_name . "` LIKE 'owner'" );
            if ( ! empty( $owner_column ) ){
                $this->machine_translation_lock_table_checked = true;
                return true;
            }

            // pre-release version of this table, without the owner column. It only holds short lived locks, safe to recreate
            $this->db->query( "DROP TABLE IF EXISTS `" . $table_name . "`" );
        }

        // IF NOT EXISTS instead of dbDelta() so concurrent requests don't log "table already exists" errors
        $charset_collate = $this->db->get_charset_collate();

        $this->db->query( "CREATE TABLE IF NOT EXISTS `" . $table_name . "`(
                                string_hash char(40) NOT NULL PRIMARY KEY,
                                owner varchar(64) NOT NULL,
                                updated_at datetime NOT NULL,
                                KEY owner (owner),
                                KEY updated_at (updated_at)
                             ) $charset_collate" );

        $this->machine_translation_lock_table_checked = $this->table_exists( $table_name, true );
        if ( ! $this->machine_translation_lock_table_checked ){
            $this->maybe_record_automatic_translation_error( array( 'details' => 'Error creating machine translation locks table' ) );
        }

        return $this->machine_translation_lock_table_checked;
    }

    /**
     * Try to claim a lock for each of the provided string hashes on behalf of the provided owner.
     *
     * Each statement is atomic on its own, so out of any number of concurrent requests every hash is
     * handed to exactly one owner, without transactions.
     *
     * @param array $string_hashes      Array of sha1 string hashes ( see TRP_Machine_Translator ).
     * @param string $lock_owner        UUIDv4 token ( wp_generate_uuid4() ) identifying the claiming request. Used to release.
     * @param int $lock_timeout         Seconds after which a lock is considered abandoned.
     * @return array|false|null         The hashes that were claimed. False if lock contention persists.
     *                                  Null if locking is unavailable or the claims couldn't be read back.
     */
    public function claim_machine_translation_locks( $string_hashes, $lock_owner, $lock_timeout = 50 ){
        $string_hashes = array_values( array_unique( array_filter( (array) $string_hashes ) ) );
        if ( empty( $string_hashes ) || ! is_string( $lock_owner ) || $lock_owner === '' ){
            return array();
        }

        // Acquire overlapping hashes in the same order across concurrent requests.
        sort( $string_hashes, SORT_STRING );

        $table_name     = $this->get_table_name_for_machine_translation_locks();
        $now            = gmdate( 'Y-m-d H:i:s' );
        $expired_before = gmdate( 'Y-m-d H:i:s', time() - (int) $lock_timeout );

        // grab the hashes nobody holds
        $insert_placeholders = implode( ', ', array_fill( 0, count( $string_hashes ), '( %s, %s, %s )' ) );
        $insert_values       = array();
        foreach( $string_hashes as $string_hash ){
            array_push( $insert_values, $string_hash, $lock_owner, $now );
        }
        $insert_query = $this->db->prepare(
            "INSERT IGNORE INTO `" . $table_name . "` ( string_hash, owner, updated_at ) VALUES " . $insert_placeholders,
            $insert_values
        );
        $insert_result = $this->query_machine_translation_locks_with_retry( $insert_query );
        if ( $insert_result !== true ){
            return $insert_result;
        }
        $rows_claimed_by_insert = (int) $this->db->rows_affected;

        // take over expired locks
        $in_placeholders = implode( ', ', array_fill( 0, count( $string_hashes ), '%s' ) );
        $update_query = $this->db->prepare(
            "UPDATE `" . $table_name . "` SET owner = %s, updated_at = %s WHERE updated_at < %s AND string_hash IN ( " . $in_placeholders . " ) ORDER BY string_hash",
            array_merge( array( $lock_owner, $now, $expired_before ), $string_hashes )
        );
        $update_result = $this->query_machine_translation_locks_with_retry( $update_query );
        if ( $update_result !== true ){
            return $update_result;
        }
        $rows_claimed_by_update = (int) $this->db->rows_affected;

        $claimed = $this->db->get_col( $this->db->prepare( "SELECT string_hash FROM `" . $table_name . "` WHERE owner = %s AND string_hash IN ( " . $in_placeholders . " )", array_merge( array( $lock_owner ), $string_hashes ) ) );
        if ( $this->db->last_error !== '' ){
            return null;
        }

        // rows were claimed under this owner but the read-back can't see them: the token was mangled
        // on write (e.g. truncated by the column) or the SELECT hit a lagging replica. Locking is
        // broken, not contended, so report it as unavailable instead of "everything is locked by others"
        if ( empty( $claimed ) && ( $rows_claimed_by_insert > 0 || $rows_claimed_by_update > 0 ) ){
            return null;
        }

        return $claimed;
    }

    /**
     * Retry a lock claim statement after a deadlock, without logging recovered errors.
     *
     * Claims use autocommit, so a deadlock rolls back only the statement being retried.
     *
     * @param string $query Prepared INSERT or UPDATE query.
     * @return bool|null True on success, false on contention, null on another database error.
     */
    protected function query_machine_translation_locks_with_retry( $query ){
        $suppress_errors = $this->db->suppress_errors( true );
        $is_contention   = false;

        try {
            for ( $attempt = 0; $attempt < 3; $attempt++ ) {
                $this->db->query( $query );
                if ( $this->db->last_error === '' ) {
                    return true;
                }

                // Use wpdb's public error text, including with database drop-ins.
                $is_deadlock   = stripos( $this->db->last_error, 'Deadlock found when trying to get lock' ) !== false;
                $is_contention = $is_deadlock || stripos( $this->db->last_error, 'Lock wait timeout exceeded' ) !== false;
                if ( ! $is_deadlock || $attempt === 2 ) {
                    break;
                }

                usleep( wp_rand( 10000, 30000 ) * ( $attempt + 1 ) );
            }
        } finally {
            $this->db->suppress_errors( $suppress_errors );
        }

        // Preserve normal error reporting when retries fail or the error isn't retryable.
        $this->db->print_error( $this->db->last_error );
        return $is_contention ? false : null;
    }

    /**
     * Delete every lock held by the provided owners.
     *
     * Deleting by owner leaves alone the locks that were taken over after this request exceeded the lock timeout.
     *
     * @param array $lock_owners        Array of UUIDv4 owner tokens used when claiming.
     */
    public function delete_machine_translation_locks( $lock_owners ){
        $lock_owners = array_values( array_unique( array_filter( (array) $lock_owners ) ) );
        if ( empty( $lock_owners ) ){
            return;
        }

        $table_name   = $this->get_table_name_for_machine_translation_locks();
        $placeholders = implode( ', ', array_fill( 0, count( $lock_owners ), '%s' ) );

        $this->db->query( $this->db->prepare( "DELETE FROM `" . $table_name . "` WHERE owner IN ( " . $placeholders . " )", $lock_owners ) );
    }

    /**
     * Refresh the timestamp on every lock held by the provided owners.
     *
     * Used instead of releasing after the translations were saved: the locks stay in place until the lock
     * timeout as "recently translated" markers, blocking concurrent requests whose dictionary read predates
     * the save from re-translating the same strings.
     *
     * @param array $lock_owners        Array of UUIDv4 owner tokens used when claiming.
     */
    public function refresh_machine_translation_locks( $lock_owners ){
        $lock_owners = array_values( array_unique( array_filter( (array) $lock_owners ) ) );
        if ( empty( $lock_owners ) ){
            return;
        }

        $table_name   = $this->get_table_name_for_machine_translation_locks();
        $placeholders = implode( ', ', array_fill( 0, count( $lock_owners ), '%s' ) );

        $this->db->query( $this->db->prepare( "UPDATE `" . $table_name . "` SET updated_at = %s WHERE owner IN ( " . $placeholders . " )", array_merge( array( gmdate( 'Y-m-d H:i:s' ) ), $lock_owners ) ) );
    }

    /**
     * Delete expired locks left behind by requests that died before releasing them. Cron safety net.
     *
     * @param int $lock_timeout         Seconds after which a lock is considered abandoned.
     */
    public function cleanup_machine_translation_locks( $lock_timeout = 50 ){
        $table_name = $this->get_table_name_for_machine_translation_locks();
        if ( ! $this->table_exists( $table_name ) ){
            return;
        }

        $expired_before = gmdate( 'Y-m-d H:i:s', time() - (int) $lock_timeout );

        $this->db->query( $this->db->prepare( "DELETE FROM `" . $table_name . "` WHERE updated_at < %s", $expired_before ) );
    }

    public function copy_all_translation_blocks_into_table( $default_language, $language_code ){
    	$all_table_names = $this->get_all_table_names( $default_language, array( $language_code ) );
    	if ( count( $all_table_names ) > 0 ){
		    $source_table_name = $all_table_names[0];

		    // copy translation blocks from table name of this language
		    $source_language = apply_filters( 'trp_source_language_translation_blocks', '', $default_language, $language_code );
		    if ( $source_language != '' ){
			    $source_table_name = $this->get_table_name( $source_language, $default_language );
		    }

		    $destination_table_name = $this->get_table_name( $language_code, $default_language );
		    $hash_support           = $this->get_original_hash_support( $destination_table_name );

		    if ( ! $hash_support['column'] ) {
			    // get all tb from $source_table_name and copy to $destination_table_name
			    $sql = 'INSERT INTO `' . $destination_table_name . '` (id, original, translated, status, block_type) SELECT NULL, original, "", ' . $this::NOT_TRANSLATED . ', block_type FROM `' . $source_table_name . '` WHERE block_type = ' . self::BLOCK_TYPE_ACTIVE . ' OR block_type = ' . self::BLOCK_TYPE_DEPRECATED;
			    $this->db->query( $sql );
			    return;
		    }

		    // copy through PHP so original_hash is computed the same way as on every other write
		    $blocks = $this->db->get_results( 'SELECT original, block_type FROM `' . $source_table_name . '` WHERE block_type = ' . self::BLOCK_TYPE_ACTIVE . ' OR block_type = ' . self::BLOCK_TYPE_DEPRECATED, ARRAY_A );

		    $rows = array();
		    foreach ( $blocks as $block ) {
			    $hash          = $this->get_original_hash( $block['original'] );
			    $rows[ $hash ] = $this->db->prepare( '(%s, %s, %d, %d, %s)', $block['original'], '', self::NOT_TRANSLATED, (int) $block['block_type'], $hash );
		    }

		    ksort( $rows );
		    foreach ( array_chunk( $rows, 200 ) as $chunk ) {
			    $this->db->query( 'INSERT INTO `' . $destination_table_name . '` (original, translated, status, block_type, original_hash) VALUES ' . implode( ', ', $chunk ) . ' ON DUPLICATE KEY UPDATE id = id' );
		    }
	    }
    }

    /**
     * Check if the original string table exists
     *
     * If the table does not exists it is created.
     *
     * @since   1.6.6
     */
    public function check_original_table(){

        $table_name = $this->get_table_name_for_original_strings();
        if ( ! $this->trp_table_exists_exact( $table_name ) ) {
            // table not in database. Create new table
            $charset_collate = $this->db->get_charset_collate();

            $sql = "CREATE TABLE `" . $table_name . "` (
                                    id bigint(20) AUTO_INCREMENT NOT NULL PRIMARY KEY,
                                    original TEXT NOT NULL,
                                    original_hash char(32) DEFAULT NULL,
                                    UNIQUE KEY original_hash_unique (original_hash) )
                                     $charset_collate;";
            require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
            dbDelta( $sql );

            $sql_index = "CREATE INDEX index_original ON `" . $table_name . "` (original(100));";
            $this->db->query( $sql_index );
            $this->reset_original_hash_support( $table_name );
        }
    }

    /**
     * Function that takes care of inserting  original strings from dictionary to original_strings table when updating to version 1.6.6
     */
    public function original_ids_insert( $language_code, $inferior_limit, $batch_size ){

        //don't do anything for default language
        if ( $this->settings['default-language'] === $language_code )
            return 0;

        if( !$this->error_manager ){
            $trp = TRP_Translate_Press::get_trp_instance();
            $this->error_manager = $trp->get_component( 'error_manager' );
        }

        $originals_table = $this->get_table_name_for_original_strings();
        $table_name = sanitize_text_field( $this->get_table_name( $language_code, $this->settings['default-language'] ) );

        $insert_columns = 'original';
        $select_columns = 'DISTINCT ( BINARY t1.original )';
        $on_duplicate   = '';

        // The originals table can already have a unique original_hash (e.g. recreated by the database optimization tool).
        // The SQL hash must match md5() of the original as PHP reads it back, in the connection charset.
        $hash_support = $this->get_original_hash_support( $originals_table );
        if ( $hash_support['column'] ) {
            $connection_charset = isset( $this->db->charset ) ? (string) $this->db->charset : '';
            if ( $connection_charset === '' ) {
                // DB_CHARSET defined as '' leaves $wpdb->charset empty and the server's connection charset in use
                $connection_charset = (string) $this->db->get_var( 'SELECT @@character_set_connection' );
            }
            $target_original_charset = $this->get_database_column_character_set( $originals_table, 'original' );

            if ( $this->db->last_error !== '' || ! preg_match( '/^[a-zA-Z0-9_]+$/', $connection_charset ) || ! preg_match( '/^[a-zA-Z0-9_]+$/', $target_original_charset ) ) {
                if ( $this->db->last_error === '' ) {
                    $this->db->last_error = 'Could not determine safe character sets for the original_hash column.';
                }
                $this->record_error_preserving_last_error( 'last_error_insert_original_strings' );
                return false;
            }

            $insert_columns .= ', original_hash';
            $select_columns .= ", MD5( CONVERT( CONVERT( BINARY t1.original USING $target_original_charset ) USING $connection_charset ) )";
            if ( $hash_support['unique'] ) {
                // qualified, because a plain "id" is ambiguous in INSERT ... SELECT ... JOIN (MySQL error 1052)
                $on_duplicate = " ON DUPLICATE KEY UPDATE `$originals_table`.id = `$originals_table`.id";
            }
        }

        /*
        *  select all string that are in the dictionary table and are not in the original tables and insert them in the original
        */
        $insert_records = $this->db->query( $this->db->prepare( "INSERT INTO `$originals_table` ($insert_columns) SELECT $select_columns FROM `$table_name` t1 LEFT JOIN `$originals_table` t2 ON ( t2.original = BINARY t1.original ) WHERE t2.id IS NULL AND t1.id > %d AND t1.id <= %d AND LENGTH(t1.original) < 20000" . $on_duplicate, $inferior_limit, ($inferior_limit + $batch_size) ) );

        $this->record_error_preserving_last_error( 'last_error_insert_original_strings' );

        return $insert_records;

    }

    /**
     * Function that makes sure we don't have duplicates in original_strings table when updating to version 1.6.6
     * It is executed after we inserted all the strings
     *
     * @return int|false Number of deleted rows, or false on error.
     */
    public function original_ids_cleanup(){
        if( !$this->error_manager ){
            $trp = TRP_Translate_Press::get_trp_instance();
            $this->error_manager = $trp->get_component( 'error_manager' );
        }

        $originals_table = $this->get_table_name_for_original_strings();
        $result = $this->db->query( "DELETE t1 FROM `$originals_table` t1 INNER JOIN `$originals_table` t2 WHERE t1.id > t2.id AND t1.original = BINARY t2.original" );

        $this->record_error_preserving_last_error( 'last_error_cleaning_original_strings' );

        return $result;
    }

    /**
     * Function that takes care of synchronizing the dictionaries with the original table by inserting the original ids in the original_id column
     */
    public function original_ids_reindex( $language_code, $inferior_limit, $batch_size ){

        //don't do anything for default language
        if ( $this->settings['default-language'] === $language_code )
            return 0;

        if( !$this->error_manager ){
            $trp = TRP_Translate_Press::get_trp_instance();
            $this->error_manager = $trp->get_component( 'error_manager' );
        }

        $originals_table = $this->get_table_name_for_original_strings();
        $table_name = sanitize_text_field( $this->get_table_name( $language_code, $this->settings['default-language'] ) );
        /*
        *  perform a UPDATE JOIN with the original table https://www.mysqltutorial.org/mysql-update-join/
        */
        $source_charset = $this->get_database_column_character_set( $table_name, 'original' );

        if ( $this->db->last_error !== '' ) {
            $this->record_error_preserving_last_error( 'last_error_reindex_original_ids' );
            return false;
        }

        $target_charset = $this->get_database_column_character_set( $originals_table, 'original' );

        if ( $this->db->last_error !== '' ) {
            $this->record_error_preserving_last_error( 'last_error_reindex_original_ids' );
            return false;
        }

        $character_sets_differ =
            $source_charset !== '' &&
            $target_charset !== '' &&
            strcasecmp( $source_charset, $target_charset ) !== 0;

        if ( $character_sets_differ ) {
            // Convert only the dictionary value so the originals index remains usable.
            // BINARY keeps identity exact; the round trip rejects utf8mb4 "€" -> latin1 "?".
            $identity_condition = "originals.original = BINARY CONVERT(dictionary.original USING $target_charset)
                AND BINARY dictionary.original = BINARY CONVERT(CONVERT(dictionary.original USING $target_charset) USING $source_charset)";
            // Compare an existing reference with the same target-charset representation.
            $current_original_condition = "current_original.original != BINARY CONVERT(dictionary.original USING $target_charset)";
        } else {
            $identity_condition         = 'originals.original = BINARY dictionary.original';
            $current_original_condition = 'current_original.original != BINARY dictionary.original';
        }

        $update_records = $this->db->query(
            $this->db->prepare(
                "UPDATE `$table_name` AS dictionary INNER JOIN `$originals_table` AS originals ON $identity_condition LEFT JOIN `$originals_table` AS current_original ON current_original.id = dictionary.original_id SET dictionary.original_id = originals.id WHERE ( dictionary.original_id IS NULL OR dictionary.original_id = 0 OR current_original.id IS NULL OR $current_original_condition ) AND dictionary.id > %d AND dictionary.id <= %d",
                $inferior_limit,
                ( $inferior_limit + $batch_size )
            )
        );

        if ( $this->db->last_error !== '' ) {
            $this->record_error_preserving_last_error( 'last_error_reindex_original_ids' );
            return false;
        }

        return $update_records;
    }

    /**
     * Function that makes sure that when new strings are inserted in dictionaries they are also inserted in original_strings table if they don't exist
     *
     * Returns the rows (with ->original and ->id) keyed by original string. The result can be partial: callers must check
     * isset( $result[ $string ] ) and must not drop the other strings when one of them is missing.
     *
     * @param $language_code
     * @param $new_strings
     * @return array
     */
    public function original_strings_sync( $language_code, $new_strings ){
        if ( count($new_strings ) === 0 || $this->settings['default-language'] == $language_code ){
            return array();
        }

        $originals_table = $this->get_table_name_for_original_strings();
        $new_strings     = array_unique( array_map( 'strval', array_values( $new_strings ) ) );
        $hash_support    = $this->get_original_hash_support( $originals_table );

        if ( $hash_support['unique'] ) {
            $original_rows = $this->original_strings_sync_by_hash( $originals_table, $new_strings );

            if ( count( $original_rows ) < count( $new_strings ) ) {
                $this->record_missing_original_ids( count( $new_strings ) - count( $original_rows ) );
            }

            return $original_rows;
        }

        $lookup        = $this->get_original_string_rows( $originals_table, $new_strings );
        $original_rows = $lookup['found'];
        // a string that couldn't be looked up may already exist, so inserting it could add a duplicate
        $lookup_failed = array_flip( $lookup['lookup_failed'] );

        $insert_strings = array();
        foreach ( $new_strings as $string ) {
            if ( !isset( $original_rows[ $string ] ) && !isset( $lookup_failed[ $string ] ) ) {
                // the column exists but is not unique yet while the optimization runs: keep filling it
                $insert_strings[ $string ] = $hash_support['column'] ? $this->db->prepare( "(%s, %s)", $string, $this->get_original_hash( $string ) ) : $this->db->prepare( "(%s)", $string );
            }
        }

        if ( !empty( $insert_strings ) ) {
            $insert_columns = $hash_support['column'] ? 'original, original_hash' : 'original';
            // the unique index can be added by the optimization while this request runs: a concurrent duplicate is then a no-op
            $on_duplicate   = $hash_support['column'] ? ' ON DUPLICATE KEY UPDATE id = id' : '';

            //insert the strings that are missing
            $inserted = $this->db->query( "INSERT INTO `$originals_table` ($insert_columns) VALUES " . implode( ',', $insert_strings ) . $on_duplicate );

            // one string the table rejects (e.g. longer than the TEXT column) fails the whole insert, so retry them one by one
            if ( $inserted === false && count( $insert_strings ) > 1 ) {
                foreach ( $insert_strings as $insert_string ) {
                    $this->db->query( "INSERT INTO `$originals_table` ($insert_columns) VALUES " . $insert_string . $on_duplicate );
                }
            }

            //get the ids for all the new strings (new in dictionary)
            $inserted_lookup = $this->get_original_string_rows( $originals_table, array_keys( $insert_strings ) );
            $original_rows  += $inserted_lookup['found'];
        }

        if ( count( $original_rows ) < count( $new_strings ) ) {
            $this->record_missing_original_ids( count( $new_strings ) - count( $original_rows ) );
        }

        return $original_rows;
    }

    /**
     * Rows of the original strings table that exactly match the given strings, keyed by original string.
     *
     * The comparison happens in two steps on purpose. MySQL looks the strings up with the column collation, which
     * converts the values from the connection character set correctly. Comparing CAST( value AS BINARY ) instead compares
     * the bytes of the value in the connection character set, so non-ASCII strings never matched when the connection
     * character set differed from the column one: the same strings were inserted again on every page load and their
     * machine translations were never saved. The collation match can also return similar rows (other letter case, ß and ss),
     * so the exact match is done in PHP, where the strings are compared byte by byte as PHP sent and received them.
     *
     * A string the column character set can't hold (an emoji in a utf8mb3 table, Cyrillic in a latin1 one) makes the
     * whole query fail ("Illegal mix of collations"). The strings are then looked up one by one, so only that string
     * ends up in 'lookup_failed'. Callers must not insert those strings: the lookup didn't say they are missing.
     *
     * @param string $originals_table
     * @param array  $strings
     * @return array 'found' => rows keyed by original string, 'lookup_failed' => strings that couldn't be looked up
     */
    protected function get_original_string_rows( $originals_table, $strings ){
        $result = array( 'found' => array(), 'lookup_failed' => array() );
        if ( empty( $strings ) ) {
            return $result;
        }
        $strings = array_values( $strings );

        $rows = $this->select_original_string_rows( $originals_table, $strings );
        if ( $rows === false && count( $strings ) > 1 ) {
            $rows                 = array();
            $consecutive_failures = 0;
            foreach ( $strings as $index => $string ) {
                // several failures in a row point to the table or the connection, not to one string, so stop querying
                if ( $consecutive_failures >= 3 ) {
                    $result['lookup_failed'] = array_merge( $result['lookup_failed'], array_slice( $strings, $index ) );
                    break;
                }
                $string_rows = $this->select_original_string_rows( $originals_table, array( $string ) );
                if ( $string_rows === false ) {
                    $result['lookup_failed'][] = $string;
                    $consecutive_failures++;
                } else {
                    $rows                 = array_merge( $rows, $string_rows );
                    $consecutive_failures = 0;
                }
            }
        } elseif ( $rows === false ) {
            $result['lookup_failed'] = $strings;
            $rows                    = array();
        }

        $wanted = array_flip( $strings );
        foreach ( $rows as $row ) {
            $original = (string) $row->original;
            if ( isset( $wanted[ $original ] ) && !isset( $result['found'][ $original ] ) ) {
                $result['found'][ $original ] = $row;
            }
        }

        return $result;
    }

    /**
     * Run the collation lookup of get_original_string_rows().
     *
     * @param string $originals_table
     * @param array  $strings
     * @return array|false Matching rows, or false when the query failed
     */
    protected function select_original_string_rows( $originals_table, $strings ){
        $placeholders = implode( ', ', array_fill( 0, count( $strings ), '%s' ) );
        $rows         = $this->db->get_results( $this->db->prepare( "SELECT MIN(id) AS id, MIN(original) AS original FROM `$originals_table` WHERE original IN ( $placeholders ) GROUP BY CAST( original AS BINARY )", $strings ) );

        // a failed query also returns an empty result, so check the error to tell it apart from "no rows"
        if ( $this->db->last_error !== '' ) {
            return false;
        }

        return (array) $rows;
    }

    /**
     * Record that some strings got no original id, so it shows in the TranslatePress SQL errors page.
     * Automatic translation stays enabled: the dictionary rows are still saved, only without an original_id.
     *
     * @param int $missing_count
     */
    protected function record_missing_original_ids( $missing_count ){
        if ( get_transient( 'trp_missing_original_ids_recorded' ) ) {
            return;
        }
        set_transient( 'trp_missing_original_ids_recorded', true, DAY_IN_SECONDS );

        if ( !$this->error_manager ) {
            $trp = TRP_Translate_Press::get_trp_instance();
            $this->error_manager = $trp->get_component( 'error_manager' );
        }
        $this->error_manager->record_error( array(
            'last_error'                     => $this->db->last_error,
            'details'                        => sprintf( 'Could not find or create original string ids for %d strings in %s. Their translations are saved with original_id 0.', $missing_count, $this->get_table_name_for_original_strings() ),
            'disable_automatic_translations' => false,
        ) );
    }

    /**
     * original_strings_sync() for an originals table with a unique original_hash.
     *
     * Same contract as original_strings_sync(): the result can be partial. A string that can't be resolved (rejected by
     * the column, e.g. an emoji in a utf8mb3 table or an original longer than TEXT, or owned by a row with a stale hash)
     * is left out, the other strings keep their ids.
     *
     * @param string $originals_table Originals table name.
     * @param array  $new_strings     Original strings.
     *
     * @return array Objects with original and id, keyed by original.
     */
    protected function original_strings_sync_by_hash( $originals_table, $new_strings ) {
        $strings_by_hash = array();
        foreach ( $new_strings as $string ) {
            $strings_by_hash[ $this->get_original_hash( $string ) ] = (string) $string;
        }
        // same order in every request, which makes deadlocks between concurrent inserts unlikely
        ksort( $strings_by_hash );

        $found   = $this->get_rows_by_original_hash( $originals_table, $strings_by_hash );
        $missing = array_diff_key( $strings_by_hash, $found );

        if ( ! empty( $missing ) ) {
            $insert_rows = array();
            foreach ( $missing as $hash => $string ) {
                $insert_rows[ $hash ] = $this->db->prepare( '(%s, %s)', $string, $hash );
            }
            // ON DUPLICATE KEY instead of INSERT IGNORE, so invalid-data errors are still reported
            $inserted = $this->db->query( "INSERT INTO `$originals_table` (original, original_hash) VALUES " . implode( ',', $insert_rows ) . ' ON DUPLICATE KEY UPDATE id = id' );

            // one string the table rejects fails the whole insert, so retry them one by one
            if ( $inserted === false && count( $insert_rows ) > 1 ) {
                foreach ( $insert_rows as $insert_row ) {
                    $this->db->query( "INSERT INTO `$originals_table` (original, original_hash) VALUES " . $insert_row . ' ON DUPLICATE KEY UPDATE id = id' );
                }
            }

            $found += $this->get_rows_by_original_hash( $originals_table, $missing );
        }

        $original_ids = array();
        foreach ( $found as $row ) {
            $original_ids[ $row['original'] ] = (object) array( 'original' => $row['original'], 'id' => $row['id'] );
        }

        return $original_ids;
    }

    /**
     * Return the rows whose original exactly matches one of the given originals, keyed by original_hash.
     *
     * @param string $table_name        Originals or dictionary table name.
     * @param array  $originals_by_hash Originals keyed by their original_hash.
     * @param string $columns           Columns to select, must include original.
     *
     * @return array
     */
    public function get_rows_by_original_hash( $table_name, $originals_by_hash, $columns = 'id, original' ) {
        if ( empty( $originals_by_hash ) ) {
            return array();
        }

        $placeholders = implode( ', ', array_fill( 0, count( $originals_by_hash ), '%s' ) );
        $rows         = $this->db->get_results(
            $this->db->prepare( "SELECT $columns, original_hash FROM `$table_name` WHERE original_hash IN ( $placeholders )", array_keys( $originals_by_hash ) ),
            ARRAY_A
        );

        $found = array();
        foreach ( (array) $rows as $row ) {
            if ( $originals_by_hash[ $row['original_hash'] ] === $row['original'] ) {
                $found[ $row['original_hash'] ] = $row;
            }
        }

        return $found;
    }

    /**
     * Return the given ids that exist in a table, as keys.
     *
     * @param string $table_name Table name.
     * @param array  $ids        Ids.
     *
     * @return array
     */
    protected function get_existing_ids( $table_name, $ids ) {
        $ids = array_filter( array_map( 'intval', $ids ) );

        if ( empty( $ids ) ) {
            return array();
        }

        return array_flip( array_map( 'intval', $this->db->get_col( "SELECT id FROM `$table_name` WHERE id IN (" . implode( ',', array_unique( $ids ) ) . ")" ) ) );
    }

    /**
     * Function that adds post_parent_id meta to  original_meta table
     * @param $original_string_ids
     * @param $post_ids
     */
    public function set_original_string_meta_post_id( $original_string_ids, $post_ids ){

        //group the strings in a new array by post_id
        $strings_grouped = array();
        if( !empty( $post_ids ) ){
            foreach( $post_ids as $i => $post_id ){
                $strings_grouped[ $post_id ][] = $original_string_ids[$i];
            }
        }

        if( !empty($strings_grouped) ){
            foreach ( $strings_grouped as $post_id => $original_ids ){

                //remove all empty values from original_ids just in case
                $original_ids = array_filter($original_ids);
                if( !empty( $original_ids ) ) {

                    /*
                     * - select all id's that are in the meta already
                     * - in php compare our $original_ids with the result and leave just the ones that are not in the db
                     * - insert all the remaining ones
                     */

                    $existing_entries = $this->db->get_results($this->db->prepare(
                        "SELECT original_id FROM " . $this->get_table_name_for_original_meta() . " WHERE meta_key = '" . $this->get_meta_key_for_post_parent_id() . "' AND meta_value = '%1d' AND original_id IN ( %2s )",
                        $post_id, implode(', ', $original_ids)
                    ), OBJECT_K);

                    $existing_entries = array_keys($existing_entries);
                    $insert_this = array_unique(array_diff($original_ids, $existing_entries));

                    if (!empty($insert_this)) {
                        $insert_values = array();
                        foreach ($insert_this as $missing_entry) {
                            $insert_values[] = $this->db->prepare("( %d, %s, %d )", $missing_entry, $this->get_meta_key_for_post_parent_id(), $post_id);
                        }

                        $this->db->query("INSERT INTO " . $this->get_table_name_for_original_meta() . " ( original_id, meta_key, meta_value ) VALUES " . implode(', ', $insert_values));
                    }

                }

            }

        }

    }

    /**
     * Check if the original meta table exists
     *
     * If the table does not exists it is created.
     *
     * @since   1.6.6
     */
    public function check_original_meta_table(){

        $table_name = $this->get_table_name_for_original_meta();
        if ( ! $this->trp_table_exists_exact( $table_name ) ) {
            // table not in database. Create new table
            $charset_collate = $this->db->get_charset_collate();

            $sql = "CREATE TABLE `" . $table_name . "`(
                                    meta_id bigint(20) AUTO_INCREMENT NOT NULL PRIMARY KEY,
                                    original_id bigint(20) NOT NULL,
                                    meta_key varchar(255),
                                    meta_value longtext,
                                    UNIQUE KEY meta_id (meta_id) )
                                     $charset_collate;";
            require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
            dbDelta( $sql );

            //create indexes
            $sql_index = "CREATE INDEX index_original_id ON `" . $table_name . "` (original_id);";
            $this->db->query( $sql_index );
            $sql_index = "CREATE INDEX meta_key ON `" . $table_name . "`(meta_key);";
            $this->db->query( $sql_index );
        }
    }


	/**
	 * Add block_type column to dictionary tables, if it doesn't exist.
	 *
	 * Affects all existing tables, including deactivated languages
	 *
	 * @param null $language_code
	 * @param null $default_language
	 */
    public function check_for_block_type_column( $language_code = null, $default_language = null ){
    	if ( $default_language == null ){
		    $default_language = $this->settings['default-language'];
	    }

    	if ( $language_code ){
    		// check only this language
    		$array_of_table_names = array( $this->get_table_name( $language_code, $default_language ) );
	    }else {
		    // check all languages, including deactivated ones
		    $array_of_table_names = $this->get_all_table_names( $default_language, array() );
	    }

	    foreach( $array_of_table_names as $table_name ){
		    if ( ! $this->table_column_exists( $table_name, 'block_type' ) ) {
			    $this->db->query("ALTER TABLE " . $table_name . " ADD block_type INT(20) DEFAULT " . $this::BLOCK_TYPE_REGULAR_STRING );
		    }
	    }
    }


    /**
     * Add original_id column to dictionary tables, if it doesn't exist.
     *
     * Affects all existing tables, including deactivated languages
     *
     * @param null $language_code
     * @param null $default_language
     */
    public function check_for_original_id_column($language_code = null, $default_language = null ){
        if ( $default_language == null ){
            $default_language = $this->settings['default-language'];
        }

        if ( $language_code ){
            // check only this language
            $array_of_table_names = array( $this->get_table_name( $language_code, $default_language ) );
        }else {
            // check all languages, including deactivated ones
            $array_of_table_names = $this->get_all_table_names( $default_language, array() );
        }

        foreach( $array_of_table_names as $table_name ){
            if ( ! $this->table_column_exists( $table_name, 'original_id' ) ) {
                $this->db->query("ALTER TABLE " . $table_name . " ADD original_id BIGINT(20) DEFAULT NULL" );
            }
        }
    }

	/**
	 * Returns true if a database table column exists. Otherwise returns false.
	 *
	 * @link http://stackoverflow.com/a/5943905/2489248
	 * @global wpdb $wpdb
	 *
	 * @param string $table_name Name of table we will check for column existence.
	 * @param string $column_name Name of column we are checking for.
	 *
	 * @return boolean True if column exists. Else returns false.
	 */
	public function table_column_exists( $table_name, $column_name ) {
		$column = $this->db->get_results( $this->db->prepare(
			"SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s ",
			DB_NAME, $table_name, $column_name
		) );
		if ( ! empty( $column ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Returns true if a database table index exists.
	 *
	 * @param string $table_name Database table name.
	 * @param string $index_name Index name.
	 *
	 * @return bool
	 */
	public function table_index_exists( $table_name, $index_name ) {
		$table_name = sanitize_text_field( $table_name );
		$index_name = sanitize_text_field( $index_name );

		if ( empty( $table_name ) || empty( $index_name ) ) {
			return false;
		}

		$index = $this->db->get_results(
			$this->db->prepare(
				"SHOW INDEX FROM `" . $table_name . "` WHERE Key_name = %s",
				$index_name
			)
		);

		return ! empty( $index );
	}

	/**
	 * Update regular (non-gettext) strings in DB
	 *
	 * @param array $update_strings                 Array of strings to update
	 * @param string $language_code                 Language code
	 * @param array $columns_to_update              Array with the name of columns to update id, original, translated, status, block_type, original_id
	 * @param bool $invalidate_cache                False only for automatic first fills, which cannot replace cached positives.
	 * @return bool                                 Whether the strings were written to the DB ( false when nothing was saved or the query failed )
     */

	public function update_strings( $update_strings, $language_code, $columns_to_update = array('id','original', 'translated', 'status', 'block_type', 'original_id'), $invalidate_cache = true ) {
		if ( count( $update_strings ) == 0 ) {
			return false;
		}

		// check_invalid_text retries with the arguments exactly as the caller passed them
		$requested_update_strings = $update_strings;
		$requested_columns        = $columns_to_update;

		$table_name   = sanitize_text_field( $this->get_table_name( $language_code ) );
		$hash_support = $this->get_original_hash_support( $table_name );
		if ( $hash_support['column'] ) {
			$prepared = $this->prepare_update_strings_for_original_hash( $update_strings, $table_name, $columns_to_update, $hash_support['unique'] );
			if ( empty( $prepared['strings'] ) ) {
				// true when everything is already translated (saved first by a concurrent request), so the MT chunk
				// save keeps its locks instead of translating and billing the strings again
				return $prepared['skipped_translated'] > 0;
			}
			$update_strings = $prepared['strings'];
			if ( in_array( 'original', $columns_to_update, true ) ) {
				$columns_to_update[] = 'original_hash';
			}
		}

		$placeholder_array_mapping = array( 'id'=>'%d', 'original'=>'%s', 'translated' => '%s', 'status' => '%d', 'block_type'=>'%d', 'original_id'=>'%d', 'original_hash' => '%s' );
		$columns_query_part = '';
		foreach ( $columns_to_update as $column ) {
			$columns_query_part .= $column . ',';
			$placeholders[] = $placeholder_array_mapping[$column];
		}
		$columns_query_part = rtrim( $columns_query_part, ',' );

		$query = "INSERT INTO `" . $table_name . "` ( " . $columns_query_part . " ) VALUES ";

		$values = array();
		$place_holders = array();

		$placeholders_query_part = '(';
		foreach ( $placeholders as $placeholder ) {
			$placeholders_query_part .= "'" . $placeholder . "',";
		}
		$placeholders_query_part = rtrim( $placeholders_query_part, ',' );
		$placeholders_query_part .= ')';

		foreach ( $update_strings as $string ) {
			foreach( $columns_to_update as $column ) {
				array_push( $values, $string[$column] );
			}
			$place_holders[] = $placeholders_query_part;
		}

		$on_duplicate = ' ON DUPLICATE KEY UPDATE ';
		$key_term_values = $this->is_values_accepted() ? 'VALUES' : 'VALUE';
		$duplicate_columns = $columns_to_update;
		if ( !$invalidate_cache ) {
			// Only the automatic first-fill caller opts out. Preserve a positive row if an
			// editor saved it while the provider was working; assign status last.
			$duplicate_columns = array_diff( $columns_to_update, array( 'status' ) );
			if ( in_array( 'status', $columns_to_update, true ) ) {
				$duplicate_columns[] = 'status';
			}
		}

		foreach ( $duplicate_columns as $column ) {
			if ( $column == 'id' ){
				continue;
			}

			$value = $key_term_values . '(' . $column . ')';
			if ( $column == 'original_id' ){
				// 0 means the original id couldn't be found, so keep the one the row already has
				$value = 'IF(' . $value . ' > 0, ' . $value . ', original_id)';
			}
			if ( !$invalidate_cache ) {
				$value = 'IF(status=0,' . $value . ',' . $column . ')';
			}

			$on_duplicate .= $column . '=' . $value . ',';
		}
		$query .= implode( ', ', $place_holders );

		$on_duplicate = rtrim( $on_duplicate, ',' );
		$query .= $on_duplicate;

		// you cannot insert multiple rows at once using insert() method.
		// but by using prepare you cannot insert NULL values.

		$prepared_query = $this->db->prepare($query . ' ', $values);
		$cache_table    = sanitize_text_field( $this->get_table_name( $language_code ) );
		$cache_update   = TRP_Dynamic_Cache::before_update( $this->db, $cache_table, $update_strings, $columns_to_update, $invalidate_cache );
		$result         = $this->query_with_lock_retry( $prepared_query );
		$cache_changed  = TRP_Dynamic_Cache::after_update( $this->db, $cache_table, $cache_update, $result );
        if( !$this->check_invalid_text ){
            $trp = TRP_Translate_Press::get_trp_instance();
            $this->check_invalid_text = $trp->get_component( 'check_invalid_text' );
        }
        // retried with the arguments exactly as the caller passed them, each retry resolves its rows by hash again
        $this->check_invalid_text->update_translations_without_invalid_text( $requested_update_strings, $language_code, $requested_columns, $invalidate_cache );
        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running update_strings()' ) );

        if ( $cache_changed && $result > 0 ) {
            TRP_Dynamic_Cache::invalidate();
        }

        return false !== $result;
	}

	/**
	 * Prepare update_strings() rows for a dictionary table that has the original_hash column.
	 *
	 * Once the hash is unique, rows are resolved against the row owning their original, then kept at one row per
	 * id and per hash (MySQL 8 rejects a multi-row ON DUPLICATE KEY insert repeating a unique key, error 1869),
	 * in hash order, which makes deadlocks between concurrent requests unlikely (the write retries once if one happens).
	 *
	 * @param array  $update_strings    Rows passed to update_strings().
	 * @param string $table_name        Dictionary table name.
	 * @param array  $columns_to_update Columns written by update_strings().
	 * @param bool   $hash_is_unique    Whether original_hash has its unique index.
	 *
	 * @return array Rows to write ('strings') and the number of rows skipped because they are already translated ('skipped_translated').
	 */
	protected function prepare_update_strings_for_original_hash( $update_strings, $table_name, $columns_to_update, $hash_is_unique ) {
		$originals_by_hash = array();
		foreach ( $update_strings as $key => $string ) {
			if ( isset( $string['original'] ) ) {
				$hash                                    = $this->get_original_hash( $string['original'] );
				$update_strings[ $key ]['original_hash'] = $hash;
				$originals_by_hash[ $hash ]              = (string) $string['original'];
			}
		}

		$writes_original = in_array( 'original', $columns_to_update, true );

		// without the unique index, rows writing the original can only conflict on id
		if ( ! $hash_is_unique && $writes_original ) {
			return array( 'strings' => $update_strings, 'skipped_translated' => 0 );
		}

		$owners   = $this->get_rows_by_original_hash( $table_name, $originals_by_hash, 'id, original, status' );
		$resolved = $writes_original ? $this->resolve_update_strings_by_original( $update_strings, $owners ) : $this->resolve_update_strings_by_id( $update_strings, $owners, $table_name );

		$strings     = array();
		$seen_ids    = array();
		$seen_hashes = array();
		foreach ( $resolved['strings'] as $string ) {
			$id   = empty( $string['id'] ) ? 0 : (int) $string['id'];
			$hash = isset( $string['original_hash'] ) ? $string['original_hash'] : '';

			if ( ( $id && isset( $seen_ids[ $id ] ) ) || ( $hash !== '' && isset( $seen_hashes[ $hash ] ) ) ) {
				continue;
			}

			$seen_ids[ $id ]      = true;
			$seen_hashes[ $hash ] = true;
			$strings[]            = $string;
		}

		usort( $strings, function ( $a, $b ) {
			return strcmp( isset( $a['original_hash'] ) ? $a['original_hash'] : (string) $a['id'], isset( $b['original_hash'] ) ? $b['original_hash'] : (string) $b['id'] );
		} );

		return array( 'strings' => $strings, 'skipped_translated' => $resolved['skipped_translated'] );
	}

	/**
	 * Point rows that write the original (render and machine translation saves) to the row owning their original.
	 *
	 * An untranslated owner is updated in place. A translated owner is never overwritten: the row is skipped. This also
	 * covers rows sent with an id whose new (e.g. sanitized) original belongs to another row.
	 *
	 * @param array $update_strings Rows with original_hash.
	 * @param array $owners         Rows owning the hashes, keyed by hash.
	 *
	 * @return array Rows ('strings', caller ids first) and the number of skipped rows ('skipped_translated').
	 */
	protected function resolve_update_strings_by_original( $update_strings, $owners ) {
		$direct     = array();
		$redirected = array();
		$skipped    = 0;

		foreach ( $update_strings as $string ) {
			$owner = isset( $owners[ $string['original_hash'] ] ) ? $owners[ $string['original_hash'] ] : null;

			if ( ! $owner || ( ! empty( $string['id'] ) && (int) $string['id'] === (int) $owner['id'] ) ) {
				$direct[] = $string;
			} elseif ( (int) $owner['status'] !== self::NOT_TRANSLATED ) {
				$skipped++;
			} else {
				$string['id'] = (int) $owner['id'];
				$redirected[] = $string;
			}
		}

		return array( 'strings' => array_merge( $direct, $redirected ), 'skipped_translated' => $skipped );
	}

	/**
	 * Keep translation editor rows (update by id) on existing rows.
	 *
	 * An id merged away by the duplicate cleanup is redirected to the row owning its original; otherwise the row is
	 * dropped, so a row without original is never inserted.
	 *
	 * @param array  $update_strings Rows with id and, when known, original_hash.
	 * @param array  $owners         Rows owning the hashes, keyed by hash.
	 * @param string $table_name     Dictionary table name.
	 *
	 * @return array Rows ('strings', caller ids first) and 'skipped_translated' (always 0).
	 */
	protected function resolve_update_strings_by_id( $update_strings, $owners, $table_name ) {
		$existing_ids = $this->get_existing_ids( $table_name, wp_list_pluck( $update_strings, 'id' ) );
		$direct       = array();
		$redirected   = array();

		foreach ( $update_strings as $string ) {
			if ( ! empty( $string['id'] ) && isset( $existing_ids[ (int) $string['id'] ] ) ) {
				$direct[] = $string;
			} elseif ( isset( $string['original_hash'], $owners[ $string['original_hash'] ] ) ) {
				$string['id'] = (int) $owners[ $string['original_hash'] ]['id'];
				$redirected[] = $string;
			}
		}

		return array( 'strings' => array_merge( $direct, $redirected ), 'skipped_translated' => 0 );
	}

	/**
	 * Insert new regular strings in DB.
	 *
	 * @param array $new_strings Array of strings for which we do not have a translation. Only inserts original.
	 * @param string $language_code Language code of table where it should be inserted.
	 * @param int $block_type
	 */
	public function insert_strings( $new_strings, $language_code, $block_type = self::BLOCK_TYPE_REGULAR_STRING ) {

        if ( $block_type == null ) {
			$block_type = self::BLOCK_TYPE_REGULAR_STRING;
		}
		if ( count( $new_strings ) == 0 ) {
			return;
		}
		$table_name   = sanitize_text_field( $this->get_table_name( $language_code ) );
		$hash_support = $this->get_original_hash_support( $table_name );
		$hash_column  = $hash_support['column'] ? ', original_hash' : '';
		$query = "INSERT INTO `" . $table_name . "` ( original, translated, status, block_type, original_id" . $hash_column . " ) VALUES ";

        $values = array();
        $new_strings = array_values( array_unique( $new_strings ) );
        $hashes      = array_map( array( $this, 'get_original_hash' ), $new_strings );
        if ( $hash_support['column'] ) {
            // same order in every request, which makes deadlocks between concurrent inserts unlikely
            array_multisort( $hashes, SORT_STRING, $new_strings );
        }

        //make sure we have the same strings in the original table as well
        $original_inserts = $this->original_strings_sync( $language_code, $new_strings );

        foreach ( $new_strings as $i => $string ) {
            $original_id = isset( $original_inserts[ $string ] ) ? $original_inserts[ $string ]->id : 0;
            array_push( $values, $string, NULL, self::NOT_TRANSLATED, $block_type, $original_id );
            if ( $hash_support['column'] ) {
                $values[] = $hashes[ $i ];
            }
        }
        $place_holder = $hash_support['column'] ? "('%s','%s','%d','%d', %d, %s)" : "('%s','%s','%d','%d', %d)";
		$query .= implode( ', ', array_fill( 0, count( $new_strings ), $place_holder ) );

		if ( $hash_support['column'] ) {
			// another request may have inserted the same original meanwhile: keep that row. Also used while the unique
			// index is not there yet, as the optimization can add it during this request (the support check is cached)
			$query .= ' ON DUPLICATE KEY UPDATE id = id';
		}

        // you cannot insert multiple rows at once using insert() method.
        // but by using prepare you cannot insert NULL values.
        $this->query_with_lock_retry( $this->db->prepare($query . ' ', $values) );
        if( !$this->check_invalid_text ){
            $trp = TRP_Translate_Press::get_trp_instance();
            $this->check_invalid_text = $trp->get_component( 'check_invalid_text' );
        }
        $this->check_invalid_text->insert_translations_without_invalid_text($new_strings, $language_code, $block_type);
        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running insert_strings()' ) );
    }

    /**
     * Returns the DB ids of the provided original strings
     *
     * @param array $original_strings       Array of original strings to search for.
     * @param string $language_code         Language code to query for.
     * @return object                       Associative Array of objects with translations where key is original string.
     */
    public function get_string_ids( $original_strings, $language_code, $output = OBJECT_K ){
        if ( !is_array( $original_strings ) || count ( $original_strings ) == 0 ){
            return array();
        }
        $query = "SELECT original,id FROM `" . sanitize_text_field( $this->get_table_name( $language_code ) ) . "` WHERE original IN ";

        $placeholders = array();
        $values = array();
        foreach( $original_strings as $string ){
            $placeholders[] = '%s';
            $values[] = $string;
        }

        $query .= "( " . implode ( ", ", $placeholders ) . " )";
        $dictionary = $this->db->get_results( $this->db->prepare( $query, $values ), $output  );

        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_string_ids()' ) );
        return $dictionary;
    }

    /**
     * Returns the DB ids of the provided original strings
     *
     * @param array $original_strings       Array of original strings to search for.
     * @return array                       Associative Array of objects with translations where key is original string.
     */
    public function get_original_string_ids( $original_strings ){
        if ( !is_array( $original_strings ) || count ( $original_strings ) == 0 ){
            return array();
        }
        // see get_original_string_rows() for why this doesn't compare with BINARY in SQL
        $lookup  = $this->get_original_string_rows( $this->get_table_name_for_original_strings(), array_unique( array_map( 'strval', array_values( $original_strings ) ) ) );
        $results = $lookup['found'];

        $results_ids = array();
        if( !empty( $results ) && !empty( $original_strings ) ){
            foreach( $original_strings as $string ){
                if( !empty( $results[$string] ) && !empty($results[$string]->id) )
                    $results_ids[] = $results[$string]->id;
                else
                    $results_ids[] = null; //this should not happen but if it does we need to keep the same number of result ids as original_strings to have a correlation
            }
        }

        return $results_ids;
    }

    /**
     * Returns the entries for the provided strings.
     *
     * Only returns results where there is no translation ( == NOT_TRANSLATED )
     *
     * @param array $strings_array      Array of original strings to search for.
     * @param string $language_code     Language code to query for.
     * @return object                   Associative Array of objects with translations where key is original string.
     */
    public function get_untranslated_strings( $strings_array, $language_code ){
        if ( !is_array( $strings_array ) || count ( $strings_array ) == 0 ){
            return array();
        }
        $query = "SELECT original,id FROM `" . sanitize_text_field( $this->get_table_name( $language_code ) ) . "` WHERE status = " . self::NOT_TRANSLATED . " AND original IN ";

        $placeholders = array();
        $values = array();
        foreach( $strings_array as $string ){
            $placeholders[] = '%s';
            $values[] = $string;
        }

        $query .= "( " . implode ( ", ", $placeholders ) . " )";
        $dictionary = $this->db->get_results( $this->db->prepare( $query, $values ), OBJECT_K );
        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_untranslated_strings()' ) );
        return $dictionary;
    }

    public function get_language_code_from_table_name( $table_name, $default_language = null ){
	    if ( $default_language == null ) {
		    $default_language = $this->settings['default-language'];
	    }
	    $language_code = str_ireplace($this->db->prefix . 'trp_dictionary_' . strtolower( $default_language ) . '_', '', $table_name );
	    return $language_code;
    }

    /**
     * Return table name for original strings table
     *
     * @return string                       Table name.
     */
    public function get_table_name_for_original_strings(){
        return apply_filters( 'trp_table_name_original_strings', sanitize_text_field( $this->db->prefix . 'trp_original_strings' ), $this->db->prefix );
    }

    /**
     * Return table name for original meta table
     *
     * @return string                       Table name.
     */
    public function get_table_name_for_original_meta(){
        return apply_filters( 'trp_table_name_original_meta', sanitize_text_field( $this->db->prefix . 'trp_original_meta' ), $this->db->prefix );
    }

    /**
     * Return table name for gettext original strings table
     *
     * @return string                       Table name.
     */
    public function get_table_name_for_gettext_original_strings(){
        return sanitize_text_field( $this->db->prefix . 'trp_gettext_original_strings' );
    }

    /**
     * Return a safe prefix length for the gettext originals composite lookup index.
     *
     * MyISAM limits indexes to 1000 bytes. Three 100-character utf8mb4 prefixes
     * can require 1200 bytes, while three 83-character prefixes require at most
     * 996 bytes. InnoDB can keep the more selective 100-character prefixes.
     *
     * @param string $table_name Gettext originals table name.
     *
     * @return int
     */
    public function get_gettext_original_lookup_index_prefix_length( $table_name ) {
        $table_name = sanitize_text_field( $table_name );
        $engine     = $this->db->get_var(
            $this->db->prepare(
                'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
                $table_name
            )
        );

        return strtoupper( (string) $engine ) === 'MYISAM' ? 83 : 100;
    }

    /**
     * Return the identity hash of a regular (non-gettext) original string.
     *
     * @param string $original Original string, exactly as stored.
     *
     * @return string
     */
    public function get_original_hash( $original ) {
        return md5( (string) $original );
    }

    /**
     * Return all dictionary tables, for every default language.
     *
     * Also the live dictionary tables whose name the trp_table_name_dictionary filter moved outside the default prefix.
     *
     * @return array
     */
    public function get_all_dictionary_table_names() {
        $tables = $this->db->get_col( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $this->db->prefix . 'trp_dictionary_' ) . '%' ) );
        $listed = array_flip( array_map( 'strtolower', $tables ) );

        foreach ( array_slice( $this->get_live_regular_strings_table_names(), 1 ) as $table_name ) {
            if ( ! isset( $listed[ strtolower( $table_name ) ] ) && $this->table_exists( $table_name ) ) {
                $tables[]                             = $table_name;
                $listed[ strtolower( $table_name ) ] = true;
            }
        }

        return $tables;
    }

    /**
     * Return the problems of a table's id column that prevent id-cursor batch processing.
     *
     * @param string $table_name Table name.
     *
     * @return array Problems, empty when the id is a NOT NULL AUTO_INCREMENT primary key. False when the id column is missing.
     */
    public function get_table_id_schema_problems( $table_name ) {
        $column = $this->db->get_row(
            $this->db->prepare(
                "SELECT IS_NULLABLE, EXTRA
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'id'",
                $table_name
            ),
            ARRAY_A
        );

        if ( empty( $column ) ) {
            return false;
        }

        $primary_columns = $this->db->get_col(
            $this->db->prepare(
                "SELECT COLUMN_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = 'PRIMARY'
                ORDER BY SEQ_IN_INDEX",
                $table_name
            )
        );

        $problems = array();

        if ( $column['IS_NULLABLE'] !== 'NO' ) {
            $problems[] = 'id must be NOT NULL';
        }

        if ( stripos( $column['EXTRA'], 'auto_increment' ) === false ) {
            $problems[] = 'AUTO_INCREMENT is missing from id';
        }

        if ( $primary_columns !== array( 'id' ) ) {
            $problems[] = 'PRIMARY KEY (id) is missing';
        }

        return $problems;
    }

    /**
     * Return why a regular strings table cannot be given an original_hash by the dictionary optimization.
     *
     * Tables created by TranslatePress have none of these problems. A table can get them from a broken export/import,
     * or be a table matching the dictionary prefix that TranslatePress did not create (e.g. a manual backup copy).
     *
     * @param string $table_name Originals or dictionary table name.
     *
     * @return array Problems, empty when the table can be optimized.
     */
    public function get_original_hash_table_problems( $table_name ) {
        if ( ! preg_match( '/^[a-zA-Z0-9_-]+$/', $table_name ) ) {
            return array( 'the table name contains unsupported characters' );
        }

        // a failed schema query must not read as a broken schema
        $problems = $this->get_table_id_schema_problems( $table_name );
        if ( $this->db->last_error !== '' ) {
            return array( sprintf( 'its schema could not be read (%s)', $this->db->last_error ) );
        }
        if ( $problems === false ) {
            $problems = array( 'the id column is missing' );
        }

        $required = ( $table_name === $this->get_table_name_for_original_strings() ) ? array( 'original' ) : array( 'original', 'translated', 'status', 'block_type' );
        foreach ( $required as $column_name ) {
            $column_exists = $this->table_column_exists( $table_name, $column_name );
            if ( $this->db->last_error !== '' ) {
                return array( sprintf( 'its schema could not be read (%s)', $this->db->last_error ) );
            }
            if ( ! $column_exists ) {
                $problems[] = sprintf( 'the %s column is missing', $column_name );
            }
        }

        return $problems;
    }

    /**
     * Return whether a regular strings table can be given an original_hash by the dictionary optimization.
     *
     * @param string $table_name Originals or dictionary table name.
     *
     * @return bool
     */
    public function original_hash_table_is_eligible( $table_name ) {
        return $this->get_original_hash_table_problems( $table_name ) === array();
    }

    /**
     * Run a dictionary write, retrying it once when InnoDB rolled it back as a deadlock victim.
     *
     * Concurrent page loads, and the dictionary optimization (rows updated in id order while page loads insert in hash
     * order), can deadlock. Without the retry the error would be recorded and could switch automatic translation off.
     * A lock wait timeout is not retried: it already made the visitor wait innodb_lock_wait_timeout seconds.
     *
     * @param string $query Prepared query.
     *
     * @return int|bool Result of wpdb::query().
     */
    protected function query_with_lock_retry( $query ) {
        $result = $this->db->query( $query );

        if ( $result === false && stripos( $this->db->last_error, 'Deadlock found' ) !== false ) {
            usleep( 50000 );
            $result = $this->db->query( $query );
        }

        return $result;
    }

    /**
     * Return the regular strings tables TranslatePress reads and writes with the current settings.
     *
     * The originals table and the dictionary table of every translation language. Other tables matching the
     * dictionary prefix belong to a previous default language or were not created by TranslatePress.
     *
     * @return array Table names, including tables that do not exist yet.
     */
    public function get_live_regular_strings_table_names() {
        $tables = array( $this->get_table_name_for_original_strings() );

        foreach ( $this->settings['translation-languages'] as $language_code ) {
            if ( $language_code !== $this->settings['default-language'] ) {
                $tables[] = $this->get_table_name( $language_code );
            }
        }

        return $tables;
    }

    /**
     * Return whether a regular strings table has the original_hash column ('column') and its unique index ('unique').
     *
     * Checked per table and cached per request, as a table can miss the column even after the optimization
     * finished (e.g. created by an older plugin version). SHOW COLUMNS is used because this runs on write requests.
     *
     * @param string $table_name Originals or dictionary table name.
     *
     * @return array
     */
    public function get_original_hash_support( $table_name ) {
        $table_name = sanitize_text_field( $table_name );

        if ( ! isset( $this->original_hash_support[ $table_name ] ) ) {
            $has_column = (bool) $this->db->get_var( "SHOW COLUMNS FROM `$table_name` LIKE 'original_hash'" );

            $this->original_hash_support[ $table_name ] = array(
                'column' => $has_column,
                'unique' => $has_column && $this->table_index_exists( $table_name, 'original_hash_unique' ),
            );
        }

        return $this->original_hash_support[ $table_name ];
    }

    /**
     * Forget the cached original_hash support, after a table was changed.
     *
     * @param string|null $table_name Table name, or null for all tables.
     */
    public function reset_original_hash_support( $table_name = null ) {
        if ( $table_name === null ) {
            $this->original_hash_support = array();
        } else {
            unset( $this->original_hash_support[ sanitize_text_field( $table_name ) ] );
        }
    }

    /**
     * Return table name for temporary gettext originals deduplication map.
     *
     * @return string
     */
    public function get_table_name_for_gettext_originals_dedup_map() {
        return sanitize_text_field( $this->db->prefix . 'trp_gettext_originals_dedup_map' );
    }

    /**
     * Return the gettext originals lookup-hash column name.
     *
     * @return string
     */
    public function get_gettext_original_lookup_hash_column_name() {
        return 'lookup_hash';
    }

    /**
     * Normalize gettext context before hashing or exact matching.
     *
     * @param string|null $context Context value from runtime or DB.
     *
     * @return string
     */
    public function normalize_gettext_original_context( $context ) {
        return ( $context === null || $context === '' ) ? 'trp_context' : $context;
    }

    /**
     * Build the canonical lookup hash for a gettext original identity.
     *
     * @param string      $original Source original.
     * @param string      $domain   Gettext domain.
     * @param string|null $context  Optional gettext context.
     *
     * @return string
     */
    public function get_gettext_original_lookup_hash( $original, $domain, $context = null ) {
        return md5( $original . "\x1F" . $domain . "\x1F" . $this->normalize_gettext_original_context( $context ) );
    }

    /**
     * Return whether the gettext originals hash migration is complete and usable.
     *
     * Runtime code must not reference lookup_hash until this is true, otherwise
     * existing sites without the column can hit SQL errors before migration.
     *
     * @return bool
     */
    public function gettext_original_lookup_hash_is_available() {
        if ( $this->gettext_original_lookup_hash_available !== null ) {
            return $this->gettext_original_lookup_hash_available;
        }

        $option_value = get_option( 'trp_updated_database_gettext_original_lookup_hash', 'is not set' );
        $table_name   = $this->get_table_name_for_gettext_original_strings();

        $this->gettext_original_lookup_hash_available = (
            $this->table_column_exists( $table_name, $this->get_gettext_original_lookup_hash_column_name() ) &&
            (
                $option_value === 'yes' ||
                ( $option_value === 'is not set' && $this->table_index_exists( $table_name, 'gettext_lookup_hash_unique' ) )
            )
        );

        return $this->gettext_original_lookup_hash_available;
    }

    /**
     * Build a request-local identity key for exact gettext row matching.
     *
     * @param string      $original    Source original.
     * @param string      $domain      Gettext domain.
     * @param string|null $context     Optional gettext context.
     * @param int         $plural_form Plural form.
     *
     * @return string
     */
    public function get_gettext_original_identity_key( $original, $domain, $context, $plural_form ) {
        return $original . "\x1F" . $domain . "\x1F" . $this->normalize_gettext_original_context( $context ) . "\x1F" . (int) $plural_form;
    }

    /**
     * Return table name for gettext original meta table
     *
     * @return string                       Table name.
     */
    public function get_table_name_for_gettext_original_meta(){
        return sanitize_text_field( $this->db->prefix . 'trp_gettext_original_meta' );
    }

    /**
     * Return meta_key for post parent id from meta table
     *
     * @return string                       key name.
     */
    public function get_meta_key_for_post_parent_id(){
        return 'post_parent_id';
    }

    public function get_all_gettext_strings(  $language_code, $inferior_limit = null, $batch_size = null ){
        if ($inferior_limit == null && $batch_size ==null) {
            $dictionary = $this->db->get_results("SELECT tt.id, CASE WHEN ot.original is NULL THEN tt.original ELSE NULL END as tt_original, tt.translated, tt.domain AS tt_domain, tt.plural_form, tt.original_id AS tt_original_id, ot.original, ot.domain, ot.context FROM `" . sanitize_text_field($this->get_gettext_table_name($language_code)) . "` AS tt LEFT JOIN `" . sanitize_text_field($this->get_table_name_for_gettext_original_strings()) . "` AS ot ON tt.original_id = ot.id", ARRAY_A);
        }else{
            $dictionary = $this->db->get_results("SELECT tt.id, CASE WHEN ot.original is NULL THEN tt.original ELSE NULL END as tt_original, tt.translated, tt.domain AS tt_domain, tt.plural_form, tt.original_id AS tt_original_id, ot.original, ot.domain, ot.context FROM `" . sanitize_text_field($this->get_gettext_table_name($language_code)) . "` AS tt LEFT JOIN `" . sanitize_text_field($this->get_table_name_for_gettext_original_strings()) . "` AS ot ON tt.original_id = ot.id LIMIT " . (int) $inferior_limit . ", " . (int) $batch_size, ARRAY_A);
        }
        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_all_gettext_strings()' ) );
        if ( is_array( $dictionary ) && count( $dictionary ) === 0 && !$this->table_exists($this->get_gettext_table_name( $language_code )) ){
            // if table is missing then last_error is empty
            $this->maybe_record_automatic_translation_error(array( 'details' => 'Missing table ' . $this->get_gettext_table_name( $language_code ). ' . To regenerate tables, try going to Settings->TranslatePress->General tab and Save Settings.'), true );
        }
        return $dictionary;
    }

    /**
     * Return the gettext rows with a missing original_id ( NULL or 0 ) inside an id range.
     *
     * Batches by primary key range so every batch costs the same regardless of how far into the table it is.
     *
     * @param string $language_code  Language code of the gettext table.
     * @param int    $inferior_limit Rows with an id strictly greater than this are returned.
     * @param int    $batch_size     Width of the id range.
     *
     * @return array|null
     */
    public function get_gettext_strings_with_missing_original_id( $language_code, $inferior_limit, $batch_size ){
        if( !$this->error_manager ){
            $trp = TRP_Translate_Press::get_trp_instance();
            $this->error_manager = $trp->get_component( 'error_manager' );
        }

        $dictionary = $this->db->get_results(
            $this->db->prepare(
                "SELECT tt.id, tt.original AS tt_original, tt.domain AS tt_domain, tt.original_id AS tt_original_id FROM `" . sanitize_text_field( $this->get_gettext_table_name( $language_code ) ) . "` AS tt WHERE ( tt.original_id IS NULL OR tt.original_id = 0 ) AND tt.id > %d AND tt.id <= %d",
                $inferior_limit,
                ( $inferior_limit + $batch_size )
            ),
            ARRAY_A
        );
        // The updater needs last_error to stop on a failed read, and a failed maintenance read shouldn't disable automatic translation.
        $this->record_error_preserving_last_error( 'last_error_reading_gettext_strings_with_missing_original_id' );

        return $dictionary;
    }

    /**
     * Return gettext rows that are eligible to override gettext output at runtime.
     *
     * Runtime overrides are represented by human-reviewed gettext status 2.
     * Machine translated rows continue to load by status 1. Language-file
     * matches use status 4 and are intentionally left to WordPress gettext.
     *
     * @param string $language_code Target language code.
     *
     * @return array|null
     */
    public function get_runtime_gettext_strings( $language_code ) {
        $gettext_table_name = sanitize_text_field($this->get_gettext_table_name($language_code));

        $dictionary = $this->db->get_results(
            "SELECT tt.id, CASE WHEN ot.original is NULL THEN tt.original ELSE NULL END as tt_original, tt.translated, tt.domain AS tt_domain, tt.plural_form, tt.original_id AS tt_original_id, ot.original, ot.domain, ot.context FROM `" . $gettext_table_name . "` AS tt LEFT JOIN `" . sanitize_text_field($this->get_table_name_for_gettext_original_strings()) . "` AS ot ON tt.original_id = ot.id WHERE tt.translated <> '' AND tt.status != " . self::NOT_TRANSLATED . " AND ( tt.status = " . self::HUMAN_REVIEWED . " OR tt.status = " . self::MACHINE_TRANSLATED . " )",
            ARRAY_A
        );
        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_runtime_gettext_strings()' ) );
        if ( is_array( $dictionary ) && count( $dictionary ) === 0 && !$this->table_exists($this->get_gettext_table_name( $language_code )) ){
            $this->maybe_record_automatic_translation_error(array( 'details' => 'Missing table ' . $this->get_gettext_table_name( $language_code ). ' . To regenerate tables, try going to Settings->TranslatePress->General tab and Save Settings.'), true );
        }
        return $dictionary;
    }

    public function get_all_gettext_translated_strings(  $language_code ){
        $dictionary = $this->db->get_results("SELECT id, original, translated, domain FROM `" . sanitize_text_field( $this->get_gettext_table_name( $language_code ) ) . "` WHERE translated <>'' AND status != " . self::NOT_TRANSLATED, ARRAY_A );
        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_all_gettext_translated_strings()' ) );
        return $dictionary;
    }

    /**
     * Return gettext DB rows matching exact observed gettext storage keys.
     *
     * This is used at shutdown to resolve all observed runtime misses in batches,
     * so existing DB ids can be reused without inserting duplicate rows.
     *
     * @param string $language_code Target language code.
     * @param array  $items         Observed gettext items with original, domain, context and plural_form.
     *
     * @return array|null
     */
    public function get_gettext_rows_by_composite_keys( $language_code, $items ) {
        if ( !is_array( $items ) || count( $items ) === 0 ) {
            return array();
        }

        $normalized_hashes        = array();
        $normalized_plural_forms  = array();
        $normalized_identity_keys = array();
        $legacy_where_clauses     = array();
        $legacy_values            = array();

        foreach ( $items as $item ) {
            if ( empty( $item['original'] ) || !isset( $item['domain'], $item['context'], $item['plural_form'] ) ) {
                continue;
            }

            $context = $this->normalize_gettext_original_context( $item['context'] );
            $normalized_hashes[ $this->get_gettext_original_lookup_hash( $item['original'], $item['domain'], $context ) ] = true;
            $normalized_plural_forms[ (int) $item['plural_form'] ] = true;
            $normalized_identity_keys[ $this->get_gettext_original_identity_key( $item['original'], $item['domain'], $context, $item['plural_form'] ) ] = true;

            if ( $context === 'trp_context' ) {
                $legacy_where_clauses[] = "( ( tt.original_id IS NULL OR tt.original_id = 0 ) AND tt.original = BINARY %s AND tt.domain = %s AND COALESCE( tt.plural_form, 0 ) = %d )";
                array_push(
                    $legacy_values,
                    $item['original'],
                    $item['domain'],
                    (int) $item['plural_form']
                );
            }
        }

        if ( empty( $normalized_hashes ) && empty( $legacy_where_clauses ) ) {
            return array();
        }

        $gettext_table   = sanitize_text_field( $this->get_gettext_table_name( $language_code ) );
        $originals_table = sanitize_text_field( $this->get_table_name_for_gettext_original_strings() );
        $dictionary      = array();

        if ( ! empty( $normalized_hashes ) && $this->gettext_original_lookup_hash_is_available() ) {
            $hash_placeholders   = implode( ', ', array_fill( 0, count( $normalized_hashes ), '%s' ) );
            $plural_placeholders = implode( ', ', array_fill( 0, count( $normalized_plural_forms ), '%d' ) );
            $normalized_values   = array_merge( array_keys( $normalized_hashes ), array_map( 'intval', array_keys( $normalized_plural_forms ) ) );

            $normalized_query = "SELECT tt.id, tt.translated, tt.status, tt.original AS tt_original, tt.domain AS tt_domain, tt.plural_form, tt.original_id AS tt_original_id, ot.id AS ot_id, ot.original, ot.domain, ot.context, ot.original_plural, ot.lookup_hash FROM `$originals_table` AS ot INNER JOIN `$gettext_table` AS tt ON tt.original_id = ot.id WHERE ot.lookup_hash IN ( $hash_placeholders ) AND COALESCE( tt.plural_form, 0 ) IN ( $plural_placeholders )";
            $normalized_rows  = $this->db->get_results( $this->db->prepare( $normalized_query, $normalized_values ), ARRAY_A );
        } elseif ( ! empty( $normalized_identity_keys ) ) {
            $legacy_normalized_clauses = array();
            $legacy_normalized_values  = array();

            foreach ( $items as $item ) {
                if ( empty( $item['original'] ) || !isset( $item['domain'], $item['context'], $item['plural_form'] ) ) {
                    continue;
                }

                $legacy_normalized_clauses[] = "( ot.original = BINARY %s AND ot.domain = %s AND COALESCE( NULLIF( ot.context, '' ), 'trp_context' ) = %s AND COALESCE( tt.plural_form, 0 ) = %d )";
                array_push(
                    $legacy_normalized_values,
                    $item['original'],
                    $item['domain'],
                    $this->normalize_gettext_original_context( $item['context'] ),
                    (int) $item['plural_form']
                );
            }

            if ( ! empty( $legacy_normalized_clauses ) ) {
                $normalized_query = "SELECT tt.id, tt.translated, tt.status, tt.original AS tt_original, tt.domain AS tt_domain, tt.plural_form, tt.original_id AS tt_original_id, ot.id AS ot_id, ot.original, ot.domain, ot.context, ot.original_plural FROM `$originals_table` AS ot INNER JOIN `$gettext_table` AS tt ON tt.original_id = ot.id WHERE " . implode( ' OR ', $legacy_normalized_clauses );
                $normalized_rows  = $this->db->get_results( $this->db->prepare( $normalized_query, $legacy_normalized_values ), ARRAY_A );
            } else {
                $normalized_rows = array();
            }
        } else {
            $normalized_rows = array();
        }

        if ( ! empty( $normalized_rows ) ) {
            foreach ( $normalized_rows as $row ) {
                $identity_key = $this->get_gettext_original_identity_key(
                    $row['original'],
                    $row['domain'],
                    $row['context'],
                    isset( $row['plural_form'] ) ? (int) $row['plural_form'] : 0
                );

                if ( isset( $normalized_identity_keys[ $identity_key ] ) ) {
                    $dictionary[] = $row;
                }
            }
        }

        if ( ! empty( $legacy_where_clauses ) ) {
            $legacy_query = "SELECT tt.id, tt.translated, tt.status, tt.original AS tt_original, tt.domain AS tt_domain, tt.plural_form, tt.original_id AS tt_original_id, NULL AS ot_id, NULL AS original, NULL AS domain, NULL AS context, NULL AS original_plural FROM `$gettext_table` AS tt WHERE " . implode( ' OR ', $legacy_where_clauses );
            $legacy_rows  = $this->db->get_results( $this->db->prepare( $legacy_query, $legacy_values ), ARRAY_A );

            if ( ! empty( $legacy_rows ) ) {
                $dictionary = array_merge( $dictionary, $legacy_rows );
            }
        }

        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_gettext_rows_by_composite_keys()' ) );
        return $dictionary;
    }

    /**
     * Return custom table name for given language code.
     *
     * @param string $language_code         Language code.
     * @param string $default_language      Default language. Defaults to the one from settings.
     * @return string                       Table name.
     */
    public function get_table_name( $language_code, $default_language = null, $only_prefix = false ){
        if ( $default_language == null ) {
            $default_language = $this->settings['default-language'];
        }
        if ( (!trp_is_valid_language_code($language_code) && $only_prefix === false) || !trp_is_valid_language_code($default_language) ){
            /* there's are other checks that display an admin notice for this kind of errors */
            return 'trp_language_code_is_invalid_error';
        }

        return apply_filters( 'trp_table_name_dictionary', $this->db->prefix . 'trp_dictionary_' . strtolower( $default_language ) . '_'. strtolower( $language_code ), $this->db->prefix, $language_code, $default_language );
    }

    public function get_gettext_table_name( $language_code ){
        if ( !trp_is_valid_language_code($language_code) ){
            /* there's are other checks that display an admin notice for this kind of errors */
            return 'trp_language_code_is_invalid_error';
        }
        return apply_filters( 'trp_table_name_gettext', $this->db->prefix . 'trp_gettext_' . strtolower( $language_code ), $this->db->prefix, $language_code );
    }

    /**
     * Return entire rows for given ids or original strings.
     *
     * @param array $id_array Int array of db ids.
     * @param array $original_array String array of originals.
     * @param string $language_code Language code of table.
     * @param string $output Return format
     * @param bool $is_original_id_array Whether the id array refers to the id or original_id column
     * @return object                   Associative Array of objects with translations where key is id.
     */
    public function get_string_rows( $id_array, $original_array, $language_code, $output = OBJECT_K, $is_original_id_array = false ){
        $original_id = ($is_original_id_array) ? ' original_id, ' : '';
        $select_query = "SELECT " . $original_id . "id, original, translated, status, block_type, original_id FROM `" . sanitize_text_field( $this->get_table_name( $language_code ) ) . "` WHERE ";

        $prepared_query1 = '';
        if ( is_array( $original_array ) && count ( $original_array ) > 0 ) {
            $placeholders = array();
            $values = array();
            foreach ($original_array as $string) {
                $placeholders[] = '%s';
                $values[] = $string;
            }

            $query1 = "original IN ( " . implode(", ", $placeholders) . " )";
            $prepared_query1 = $this->db->prepare($query1, $values);
        }

        $prepared_query2 = '';
        if ( is_array( $id_array ) && count ( $id_array ) > 0 ) {
            $placeholders = array();
            $values = array();
            foreach ($id_array as $id) {
                $placeholders[] = '%d';
                $values[] = intval($id);
            }
            $original_or_not = ( $is_original_id_array ) ? 'original_' : '';
            $query2 = $original_or_not . "id IN ( " . implode(", ", $placeholders) . " )";
            $prepared_query2 = $this->db->prepare($query2, $values);
        }


        $query = '';
        if ( empty ( $prepared_query1 ) && empty ( $prepared_query2 ) ){
            return array();
        }
        if ( empty( $prepared_query1 ) ){
            $query = $select_query . $prepared_query2;
        }
        if ( empty( $prepared_query2 ) ){
            $query = $select_query . $prepared_query1;
        }
        if ( !empty ( $prepared_query1 ) && !empty ( $prepared_query2 ) ){
            $query = $select_query . $prepared_query1 . " OR " . $prepared_query2;
        }


        $dictionary = $this->db->get_results( $query, $output );
        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_string_rows()' ) );
        return $dictionary;
    }

    public function get_gettext_string_rows_by_ids( $id_array, $language_code ){
        if ( !is_array( $id_array ) || count ( $id_array ) == 0 ){
            return array();
        }

        $query = "SELECT ot.id as ot_id, tt.id, ot.original, tt.original as tt_original, tt.translated, tt.domain AS tt_domain, tt.plural_form, ot.original, ot.domain, ot.context, ot.original_plural FROM `" . sanitize_text_field( $this->get_gettext_table_name( $language_code ) )  . "` AS tt LEFT JOIN `" . sanitize_text_field( $this->get_table_name_for_gettext_original_strings() ) . "` AS ot ON tt.original_id = ot.id WHERE tt.id IN ";

        $placeholders = array();
        $values = array();
        foreach( $id_array as $id ){
            $placeholders[] = '%d';
            $values[] = intval( $id );
        }

        $query .= "( " . implode ( ", ", $placeholders ) . " )";
        $dictionary = $this->db->get_results( $this->db->prepare( $query, $values ), ARRAY_A );
        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_gettext_string_rows_by_ids()' ) );
        return $dictionary;
    }

    public function get_gettext_string_rows_by_original_id( $original_id_array, $language_code ){
        if ( !is_array( $original_id_array ) || count ( $original_id_array ) == 0 ){
            return array();
        }
        $query = "SELECT tt.id, tt.original AS tt_original, tt.translated, tt.status, tt.domain AS tt_domain, tt.plural_form, ot.id AS ot_id, ot.original, ot.domain, ot.context, ot.original_plural FROM `" . sanitize_text_field( $this->get_table_name_for_gettext_original_strings() ) . "` AS ot LEFT JOIN `" . sanitize_text_field( $this->get_gettext_table_name( $language_code ) ) . "` AS tt ON tt.original_id = ot.id WHERE ot.id IN ";

        $placeholders = array();
        $values = array();
        foreach( $original_id_array as $id ){
            $placeholders[] = '%d';
            $values[] = intval( $id );
        }

        $query .= "( " . implode ( ", ", $placeholders ) . " )";
        $dictionary = $this->db->get_results( $this->db->prepare( $query, $values ), ARRAY_A );
        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_gettext_string_rows_by_original_id()' ) );
        return $dictionary;
    }

    public function get_gettext_string_rows_by_original( $original_array, $language_code ){
        if ( !is_array( $original_array ) || count ( $original_array ) == 0 ){
            return array();
        }
        $query = "SELECT tt.id, tt.original as tt_original, tt.translated, tt.domain AS tt_domain, tt.plural_form, tt.status, ot.original, ot.domain, ot.context FROM `" . sanitize_text_field( $this->get_gettext_table_name( $language_code ) )  . "` AS tt LEFT JOIN `" . sanitize_text_field( $this->get_table_name_for_gettext_original_strings() ) . "` AS ot ON tt.original_id = ot.id WHERE ot.original IN ";

        $placeholders = array();
        $values = array();
        foreach( $original_array as $string ){
            $placeholders[] = '%s';
            $values[] = $string;
        }

        $query .= "( " . implode ( ", ", $placeholders ) . " )";
        $dictionary = $this->db->get_results( $this->db->prepare( $query, $values ), ARRAY_A );
        $this->maybe_record_automatic_translation_error(array( 'details' => 'Error running get_gettext_string_rows_by_original()' ) );
        return $dictionary;
    }

    public function get_all_table_names ( $original_language, $exception_translation_languages = array() ){
	    foreach ( $exception_translation_languages as $key => $language ){
		    $exception_translation_languages[$key] = strtolower( $this->get_table_name( $language, $original_language ) );
	    }
	    $return_tables = array();
	    $table_name = $this->get_table_name( '', null, true  );
	    $table_names = $this->db->get_results( "SHOW TABLES LIKE '$table_name%'", ARRAY_N );
	    foreach ( $table_names as $table_name ){
	    	if ( isset( $table_name[0]) && ! in_array( strtolower( $table_name[0] ), $exception_translation_languages, true ) ) {
			    $return_tables[] = $table_name[0];
		    }
	    }
	    return $return_tables;
    }

    public function get_all_gettext_table_names(){
        global $wpdb;
        $table_name = $wpdb->get_blog_prefix() . 'trp_gettext_';
        $return_tables = array();

        $table_names = $this->db->get_results( "SHOW TABLES LIKE '$table_name%'", ARRAY_N );
        foreach ( $table_names as $table_name ){
            if ( isset( $table_name[0]) &&
                strpos($table_name[0], 'trp_gettext_original_meta') === false &&
                strpos($table_name[0], 'trp_gettext_original_strings') === false &&
                strpos($table_name[0], 'trp_gettext_locale_dedup_map') === false &&
                strpos($table_name[0], 'trp_gettext_originals_dedup_map') === false ) {
                $return_tables[] = $table_name[0];
            }
        }
        return $return_tables;
    }

	public function update_translation_blocks_by_original( $table_names, $original_array, $block_type ) {

		$values = array();
		foreach( $table_names as $table_name ){
			$placeholders = array();
			foreach( $original_array as $string ){
				$placeholders[] = '%s';
				$values[] = trp_full_trim( $string );
			}
		}

		$placeholders = "( " . implode ( ", ", $placeholders ) . " )";
		$query = 'UPDATE `' . implode( '`, `', $table_names ) . '` SET `' . implode( '`.block_type=' . $block_type . ', `', $table_names ) . '`.block_type=' . $block_type . ' WHERE `' . implode( '`.original IN ' . $placeholders . ' AND `', $table_names ) . '`.original IN ' . $placeholders ;

		$result = $this->db->query( $this->db->prepare( $query, $values ) );
		if ( $result > 0 ) {
			TRP_Dynamic_Cache::invalidate();
		}

		return $result;
	}

	/**
	 * Removes duplicate rows of regular strings table
	 *
	 * (original, block_type) have to be identical.
	 * Only the row with the lowest ID remains
	 *
	 *
	 * @param $language_code
     * @param $inferior_limit
     * @param $batch_size
     * @param $extra_params
	 */
	public function remove_duplicate_rows_in_dictionary_table( $language_code, $inferior_limit, $batch_size, $extra_params ) {
        $table_name = $this->get_table_name( $language_code );

        // encoding the original so we don't brake it with sanitize_text_field() inside class-upgrade.php
        $trp_last_original   = isset($extra_params['trp_last_original']) ? $extra_params['trp_last_original'] : '';
        $trp_last_id         = isset($extra_params['trp_last_id']) ? $extra_params['trp_last_id'] : 0;

        if ($this->table_exists($table_name)) {
            $query = $this->db->prepare(
                "SELECT id, original, translated, block_type domain FROM $table_name 
                        WHERE (original > %s OR (original = %s AND id > %d)) 
                        ORDER BY original, id 
                        LIMIT %d",
                $trp_last_original,
                $trp_last_original,
                $trp_last_id,
                $batch_size
            );

            $results = $this->db->get_results($query, ARRAY_A);

            if (!empty($results)){
                $last_row = end($results);
                $trp_last_original = $last_row['original'];
                $trp_last_id = $last_row['id'];

                // Step 2: Use PHP to group IDs by 'original' + 'domain'
                $duplicates = [];

                foreach ($results as $row) {
                    $block_type = !empty($row['block_type']) ? strval($row['block_type']) : '';
                    $key = $row['original'] . $row['domain'] . $block_type;
                    $id = $row['id'];
                    $translated = $row['translated'];

                    if (!isset($duplicates[$key])) {
                        $duplicates[$key] = [];
                    }
                    if (!empty($translated)){
                        // place translated records to the beginning of the array.
                        array_unshift($duplicates[$key], $id);
                    } else {
                        $duplicates[$key][] = $id;
                    }
                }

                // Step 3: Collect IDs to delete, keeping one per duplicate
                $ids_to_delete = [];
                foreach ($duplicates as $ids) {
                    if (count($ids) > 1) {
                        // Keep the first ID, delete the rest
                        array_shift($ids);
                        $ids_to_delete = array_merge($ids_to_delete, $ids);
                    }
                }

                if (!empty($ids_to_delete)) {
                    $ids_string = implode(',', array_map('intval', $ids_to_delete));
                    $delete_query = "DELETE FROM $table_name WHERE id IN ($ids_string)";
                    if ( $this->db->query( $delete_query ) > 0 ) {
                        TRP_Dynamic_Cache::invalidate();
                    }
                }
            }

            $extra_params = array(
                'trp_last_original' => $trp_last_original,
                'trp_last_id' => $trp_last_id
            );

            if ( empty($results) ) {
                $finalize_with_language = true;
            } else {
                $finalize_with_language = false;
            }
        }else{
            $finalize_with_language = true;
        }

        return array(
            'finalize_with_language' => $finalize_with_language,
            'extra_params' => $extra_params
        );
    }

    /**
     * Removes duplicate rows of gettext strings table
     *
     * (original, domain) have to be identical.
     * Only the row with the lowest ID remains
     *
     * @param $language_code
     * @param $inferior_limit 1000, 2000
     * @param $batch_size
     * @param $extra_params
     * @return array
     */
	public function remove_duplicate_rows_in_gettext_table( $language_code, $inferior_limit, $batch_size, $extra_params = array() ){
        $table_name = $this->get_gettext_table_name( $language_code );

        // encoding the original so we don't brake it with sanitize_text_field() inside class-upgrade.php
        $trp_last_original   = isset($extra_params['trp_last_original']) ? $extra_params['trp_last_original'] : '';
        $trp_last_id         = isset($extra_params['trp_last_id']) ? $extra_params['trp_last_id'] : 0;

        if ($this->table_exists($table_name)) {
            $query = $this->db->prepare(
                "SELECT id, original, translated, plural_form, domain FROM $table_name 
                        WHERE (original > %s OR (original = %s AND id > %d)) 
                        ORDER BY original, id 
                        LIMIT %d",
                $trp_last_original,
                $trp_last_original,
                $trp_last_id,
                $batch_size
            );

            $results = $this->db->get_results($query, ARRAY_A);

            if (!empty($results)){
                $last_row = end($results);
                $trp_last_original = $last_row['original'];
                $trp_last_id = $last_row['id'];

                // Step 2: Use PHP to group IDs by 'original' + 'domain'
                $duplicates = [];

                foreach ($results as $row) {
                    $plural = !empty($row['plural_form']) ? strval($row['plural_form']) : '';
                    $key = $row['original'] . $row['domain'] . $plural;
                    $id = $row['id'];
                    $translated = $row['translated'];

                    if (!isset($duplicates[$key])) {
                        $duplicates[$key] = [];
                    }
                    if (!empty($translated)){
                        // place translated records to the beginning of the array.
                        array_unshift($duplicates[$key], $id);
                    } else {
                        $duplicates[$key][] = $id;
                    }
                }

                // Step 3: Collect IDs to delete, keeping one per duplicate
                $ids_to_delete = [];
                foreach ($duplicates as $ids) {
                    if (count($ids) > 1) {
                        // Keep the first ID, delete the rest
                        array_shift($ids);
                        $ids_to_delete = array_merge($ids_to_delete, $ids);
                    }
                }

                if (!empty($ids_to_delete)) {
                    $ids_string = implode(',', array_map('intval', $ids_to_delete));
                    $delete_query = "DELETE FROM $table_name WHERE id IN ($ids_string)";
                    $this->db->query( $delete_query );
                }
            }

            $extra_params = array(
                'trp_last_original' => $trp_last_original,
                'trp_last_id' => $trp_last_id
            );

            if ( empty($results) ) {
                $finalize_with_language = true;
            } else {
                $finalize_with_language = false;
            }
        }else{
            $finalize_with_language = true;
        }

        return array(
            'finalize_with_language' => $finalize_with_language,
            'extra_params' => $extra_params
        );
    }

    /**
     * Removes CDATA from original and dictionary tables.
     * @param $language_code
     * @param $inferior_limit
     * @param $batch_size
     * @return bool
     */
    public function remove_cdata_in_original_and_dictionary_tables($language_code, $inferior_limit, $batch_size){

        if ($language_code == $this->settings['default-language']){
            $table_name = $this->get_table_name_for_original_strings();
            $query = $this->get_remove_cdata_query($table_name, $batch_size);

            $rows_affected = $this->db->query( $query );
            if ( $rows_affected > 0 ) {
                return false;
            }else{
                return true;
            }
        }
        $table_name = $this->get_table_name( $language_code );
        if ($this->table_exists($table_name)) {
            $query = $this->get_remove_cdata_query($table_name, $batch_size);
            $rows_affected = $this->db->query( $query );
            if ( $rows_affected > 0 ) {
                TRP_Dynamic_Cache::invalidate();
                return false;
            }else{
                return true;
            }
        }else{
            return true;
        }
    }

    /**
     * @param $table_name
     * @param $batch_size
     * @return string
     */
    private function get_remove_cdata_query( $table_name, $batch_size ){

        $query = "DELETE FROM " . $table_name . " WHERE original LIKE '<![CDATA[%' LIMIT " . $batch_size;

        return $query;
    }

    /**
     * Removes untranslated links from the dictionary table
     * @param $language_code
     * @param $inferior_limit
     * @param $batch_size
     * @return bool
     */
    public function remove_untranslated_links_in_dictionary_table($language_code, $inferior_limit, $batch_size){
        $table_name = $this->get_table_name( $language_code );
        if ($this->table_exists($table_name)) {
            $query = $this->get_remove_untranslated_links_query($table_name, $batch_size);
            $rows_affected = $this->db->query( $query );
            if ( $rows_affected > 0 ) {
                return false;
            }else{
                return true;
            }
        }else{
            return true;
        }
    }

    /**
     * @param $table_name
     * @return $query
     */
    private function get_remove_untranslated_links_query($table_name, $batch_size){

        $query = "DELETE FROM " . $table_name . " WHERE original LIKE 'http%' AND (translated = '' OR translated IS NULL) LIMIT " . $batch_size;

        return $query;
    }

    /*
     * Get last inserted ID for this table
     *
     * Useful for optimizing database by removing duplicate rows
     */
	public function get_last_id( $table_name ){
		$last_id = $this->db->get_var("SELECT MAX(id) FROM " . $table_name );
		return $last_id;
	}

	/**
	 * Returns a selection of rows from a specific location.
	 * Only id and original are selected.
	 *
	 * Ex. if $inferior_limit = 400 and $batch_size = 10
	 * You will get rows 401 to 411
	 *
	 * @param $language_code
	 * @param $inferior_limit
	 * @param $batch_size
	 *
	 * @return array|null|object
	 */
	public function get_rows_from_location( $language_code, $inferior_limit, $batch_size, $columns_to_retrieve ) {
		$columns_query_part = '';
		foreach ( $columns_to_retrieve as $column ) {
			$columns_query_part .= $column . ',';
		}
		$columns_query_part = rtrim( $columns_query_part, ',' );
		$query = "SELECT " .  $columns_query_part . " FROM `" . sanitize_text_field( $this->get_table_name( $language_code ) ) . "` WHERE status != " . self::NOT_TRANSLATED . " ORDER BY id LIMIT " . $inferior_limit . ", " . $batch_size;
		$dictionary = $this->db->get_results( $query, ARRAY_A );
		return $dictionary;
	}

	/**
	 * Used for updating database
	 *
	 * @param string $language_code     Language code of the table
	 * @param string $limit             How many strings to affect at most
	 *
	 * @return bool|int
	 */
	public function delete_empty_gettext_strings( $language_code, $limit ){
		$limit = (int) $limit;
		$sql = "DELETE FROM `" . sanitize_text_field( $this->get_gettext_table_name( $language_code ) ). "` WHERE (original IS NULL OR original = '') LIMIT " . $limit;
		return $this->db->query( $sql );
	}

	public function maybe_record_automatic_translation_error($error_details = array(), $ignore_last_error = false ){
        if( !$this->check_invalid_text ){
            $trp = TRP_Translate_Press::get_trp_instance();
            $this->check_invalid_text = $trp->get_component( 'check_invalid_text' );
        }

        if ( ( !empty( $this->db->last_error) && !$this->check_invalid_text->is_invalid_data_error() ) || $ignore_last_error ){
            $trp = TRP_Translate_Press::get_trp_instance();
            if( !$this->error_manager ){
                $this->error_manager = $trp->get_component( 'error_manager' );
            }
            if( !$this->url_converter ) {
                $this->url_converter = $trp->get_component( 'url_converter' );
            }

            $default_error_details = array(
                'last_error'  => $this->db->last_error,
                'disable_automatic_translations' => true,
                'url' => $this->url_converter->cur_page_url(),
            );
            $error_details = array_merge( $default_error_details, $error_details );
            $this->error_manager->record_error( $error_details );
        }
    }

    /**
     * Return true if table exists in db, return false otherwise
     *
     * @param $table_name
     * @param $ignore_cache
     * @return bool
     */
    public function table_exists($table_name, $ignore_cache = false ){
        if( !$ignore_cache && in_array( $table_name, $this->tables_exist ) ){
            return true;
        }

	    $table_name = sanitize_text_field($table_name);
        $table_found = strtolower( (string) $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $table_name ) ) ) ) == strtolower( $table_name );
        if ( $table_found ) {
            $this->tables_exist[] = $table_name;
        }
        return $table_found;
    }

    /**
     * Whether a database table exists, matching the name exactly.
     *
     * SHOW TABLES LIKE treats '_' and '%' as wildcards, so an unescaped table name
     * such as wp_trp_dictionary_en_gb_nl_nl can wrongly match a sibling table like
     * wp_trp_dictionary_en_gb_nl-nl. Escaping the name with esc_like() guarantees an
     * exact match. Unlike table_exists(), this performs no caching, so it is safe to
     * use right after creating a table to verify it now exists.
     *
     * @param string $table_name
     * @return bool
     */
    protected function trp_table_exists_exact( $table_name ){
        return strtolower( (string) $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $table_name ) ) ) ) === strtolower( $table_name );
    }

    /**
     * Removes any other strings from DB that have the same original with the provided array
     *
     * Keeps only the rows with the ids specified. Any other rows with the same original (and domain for gettext) are deleted from DB
     *
     * @param $update_string_array
     * @param $language
     * @param $string_type
     * @return bool|int|void
     */
    public function remove_possible_duplicates( $update_string_array, $language, $string_type ){
        if ( !is_array( $update_string_array ) || count ($update_string_array) < 1 ) {
            return;
        }

        $table_name = ( $string_type === 'gettext' ) ? $this->get_gettext_table_name( $language ) : $this->get_table_name( $language );

        if ( $string_type !== 'gettext' ) {
            $hash_support = $this->get_original_hash_support( $table_name );
            if ( $hash_support['unique'] ) {
                // Rows with a hash are unique. Only rows written without one (an older plugin version, third-party code)
                // can still be duplicates. The next plugin update flags the dictionary optimization again when it finds
                // such rows, and the optimization merges them by translation quality. Deleting here could remove the row
                // update_strings() redirected the editor's save to.
                return 0;
            }
        }

        $original_charset = $this->get_database_column_character_set( $table_name, 'original' );

        if ( $this->db->last_error !== '' || ! preg_match( '/^[a-zA-Z0-9_]+$/', $original_charset ) ) {
            return false;
        }

        $domain_charset = '';
        if ( $string_type === 'gettext' ) {
            $domain_charset = $this->get_database_column_character_set( $table_name, 'domain' );

            if ( $this->db->last_error !== '' || ! preg_match( '/^[a-zA-Z0-9_]+$/', $domain_charset ) ) {
                return false;
            }
        }

        if ( $string_type !== 'gettext' ) {
            // keeping an id that no longer exists would delete every row with that original
            $existing_ids        = $this->get_existing_ids( sanitize_text_field( $table_name ), wp_list_pluck( $update_string_array, 'id' ) );
            $update_string_array = array_filter( $update_string_array, function ( $string ) use ( $existing_ids ) {
                return isset( $existing_ids[ (int) $string['id'] ] );
            } );
            if ( empty( $update_string_array ) ) {
                return 0;
            }
        }

        $values = array();
        $place_holders = array();
        foreach( $update_string_array as $string ){
            if ( $string_type === 'gettext' ) {
                array_push( $values, $string['original'], $string['domain'], (int)$string['plural_form'], $string['id'] );
            }else{
                array_push( $values, $string['original'], $string['id'] );
            }
            $domain = ( $string_type === 'gettext') ? "AND domain = BINARY CONVERT('%s' USING $domain_charset) AND plural_form = '%d' " : "";
            $place_holders[] = "(original = BINARY CONVERT('%s' USING $original_charset) " . $domain . "AND id != '%d'  )";
        }

        $sql = "DELETE FROM `" . sanitize_text_field( $table_name ). "` WHERE " . implode( " OR ", $place_holders );
        $query = $this->db->prepare( $sql, $values );
        $result = $this->db->query( $query );
        if ( $string_type !== 'gettext' && $result > 0 ) {
            TRP_Dynamic_Cache::invalidate();
        }

        return $result;
    }

    /**
     * Record the current SQL error without allowing the logging query to erase it.
     *
     * @param string $error_key Error-manager detail key.
     */
    protected function record_error_preserving_last_error( $error_key ) {
        $last_error = $this->db->last_error;

        if ( $last_error === '' ) {
            return;
        }

        $this->error_manager->record_error( array( $error_key => $last_error ) );
        $this->db->last_error = $last_error;
    }

    /**
     * Return the declared character set for a text column.
     *
     * @param string $table_name Database table name.
     * @param string $column_name Database column name.
     *
     * @return string
     */
    protected function get_database_column_character_set( $table_name, $column_name ) {
        $cache_key = $table_name . '.' . $column_name;

        if ( isset( $this->database_column_character_sets[ $cache_key ] ) ) {
            return $this->database_column_character_sets[ $cache_key ];
        }

        $character_set = $this->db->get_var(
            $this->db->prepare(
                "SELECT CHARACTER_SET_NAME
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = %s
                    AND COLUMN_NAME = %s",
                $table_name,
                $column_name
            )
        );

        if ( $this->db->last_error === '' ) {
            $this->database_column_character_sets[ $cache_key ] = is_string( $character_set ) ? $character_set : '';
        }

        return is_string( $character_set ) ? $character_set : '';
    }

    public function rename_originals_table(){
        $new_table_name = sanitize_text_field( $this->get_table_name_for_original_strings() . time() );
        $this->db->query( "ALTER TABLE " . $this->get_table_name_for_original_strings() . " RENAME TO " . $new_table_name );

        $table_to_use_for_recovery = get_option('trp_original_strings_table_for_recovery', '');
        if ( $table_to_use_for_recovery == '' ) {
            // if a previous run of removing original strings duplicates failed, use the old table, not the one created during that failed time
            update_option( 'trp_original_strings_table_for_recovery', $new_table_name );
        }
    }

    public function regenerate_original_meta_table($inferior_limit, $batch_size){

        if( !$this->error_manager ){
            $trp = TRP_Translate_Press::get_trp_instance();
            $this->error_manager = $trp->get_component( 'error_manager' );
        }

        $originals_table = $this->get_table_name_for_original_strings();
        $recovery_originals_table = sanitize_text_field( get_option( 'trp_original_strings_table_for_recovery' ) );
        $originals_meta_table = $this->get_table_name_for_original_meta();
        if ( empty( $recovery_originals_table ) ){
            $this->error_manager->record_error(array('regenerate_original_meta_table' => 'Empty option trp_original_strings_table_for_recovery'));
            return;
        }

        $this->db->query( $this->db->prepare("UPDATE `$originals_meta_table` trp_meta INNER JOIN `$recovery_originals_table` trp_old ON trp_meta.original_id = trp_old.id LEFT JOIN `$originals_table` trp_new ON trp_new.original = trp_old.original set trp_meta.original_id = IF(trp_new.id IS NULL, 0, trp_new.id) WHERE trp_meta.meta_id > %d AND trp_meta.meta_id <= %d AND trp_new.id != trp_old.id", $inferior_limit, ($inferior_limit + $batch_size) ) );

        /* UPDATE `wp_trp_original_meta` trp_meta INNER JOIN `wp_trp_original_strings1608214654` as trp_old ON trp_meta.original_id = trp_old.id
         * LEFT JOIN `wp_trp_original_strings` as trp_new on trp_new.original = trp_old.original  set trp_meta.original_id = IF(trp_new.id IS NULL, 0, trp_new.id)
         * WHERE trp_meta.meta_id > 10 AND trp_meta.meta_id <= 33 AND trp_new.id != trp_old.id*/

        if (!empty($this->db->last_error)) {
            $this->error_manager->record_error(array('last_error_regenerate_original_meta_table' => $this->db->last_error));
        }
    }

    public function clean_original_meta( $limit ){
        $limit = (int) $limit;
        $sql = "DELETE FROM `" . sanitize_text_field( $this->get_table_name_for_original_meta() ). "` WHERE original_id = 0 LIMIT " . $limit;
        return $this->db->query( $sql );
    }

    public function drop_table($table_name){
        $sql = "DROP TABLE `" . sanitize_text_field( $table_name ). "`";
        $result = $this->db->query( $sql );
        if ( $result !== false && strpos( $table_name, $this->db->prefix . 'trp_dictionary_' ) === 0 ) {
            TRP_Dynamic_Cache::invalidate();
        }

        return $result;
    }

    /**
     * Return db sql version
     *
     * Using 'select version()' instead of wpdb->db_server_info because
     * db_server_info returns format 5.5.5-10.3.3-mariadb instead of 10.3.3-mariadb on some setups
     * https://www.php.net/manual/en/mysqli.get-server-info.php#118822
     *
     * @return string|null
     */
    public function get_db_sql_version(){
        if ( $this->db_sql_version === null ){
            $this->db_sql_version = $this->db->get_var( 'select version()' );
            $this->db_sql_version = ( $this->db_sql_version === null ) ? '0' : $this->db_sql_version;
        }
        return $this->db_sql_version;
    }

    /**
     * Whether it is safe to use VALUES() instead of VALUE()
     *
     * Starting with 10.3.3 MariaDB recommends using VALUE() instead of VALUES()
     * Even though they say they still accept the term values for 'on duplicate key update' syntax,
     * some users still report syntax error.
     * https://mariadb.com/kb/en/values-value/
     *
     * MySQL servers marked the use of VALUES deprecated starting with 8.0.20 but have not removed support for it.
     * We can't use the MariaDB approach, their alternative is different and not supported by earlier versions.
     * For now, there is no need to further complicate this SQL query based on DB version and make.
     *
     *
     * @return bool
     */
    public function is_values_accepted(){
        $return = true;
        $db_sql_version = strtolower( $this->get_db_sql_version() );
        if ( strpos( $db_sql_version, 'mariadb' ) !== false ){
            $db_server_array = explode('-', $db_sql_version);
            if( isset( $db_server_array[1] ) && $db_server_array[1] == 'mariadb' && version_compare($db_server_array[0], '10.3.3', '>=') ){
                $return = false;
            }
        }
        return apply_filters('trp_is_sql_values_accepted', $return );
    }

    /**
     * Return true if the dictionary table of $language has at least $minimum_rows with $status
     *
     * @param $language
     * @param $minimum_rows
     * @param $status
     *
     * @return bool
     */
    public function minimum_rows_with_status( $language, $minimum_rows, $status ) {
        $minimum_rows = (int) $minimum_rows;
        $status = (int) $status;

        $sql = "SELECT (COUNT(*) > " . $minimum_rows . ") FROM `" . sanitize_text_field( $this->get_table_name( $language ) ). "` WHERE status = " . $status;
        return $this->db->get_var( $sql );
    }

    public function is_gettext_normalized(){
        if( $this->gettext_normalized === null ){
            $this->gettext_normalized = !( get_option( 'trp_gettext_normalized', '' ) == 'no' );
        }
        return $this->gettext_normalized;
    }
}
