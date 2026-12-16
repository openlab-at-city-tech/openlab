<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit();
}

class TRP_Dictionary_Tables_Optimization {

    const ROW_BATCH_SIZE             = 500;
    const GROUP_BATCH_SIZE           = 500;
    const GROUP_ROWS_BATCH_SIZE      = 5000;
    const ORIGINALS_GROUP_BATCH_SIZE = 10000;
    const SCAN_WINDOW_SIZE           = 50000;
    const DDL_LOCK_WAIT_TIMEOUT      = 5;
    const MAX_LOCK_RETRIES           = 30;
    const MAX_DISCARDED_ALTERS       = 3;

    protected $db;
    protected $trp_query;
    protected $originals_table   = null;
    protected $dictionary_tables = null;
    // whether the last ALTER ran (e.g. rebuilt the table) before it timed out waiting for the final table lock
    protected $alter_work_discarded = false;
    // stored variants given the hash of their own stored text during the current step (see rehash_read_identical_variants())
    protected $rehashed_variants = array();

    public function __construct() {
        global $wpdb;

        $this->db = $wpdb;

        $trp             = TRP_Translate_Press::get_trp_instance();
        $this->trp_query = $trp->get_component( 'query' );
    }

    /**
     * Build the single resumable dictionary optimization item.
     *
     * @return array
     */
    public function build_todo_list() {
        return array(
            array(
                'status'              => 'not_completed',
                'phase'               => 'originals',
                'step'                => 'prepare',
                'table_index'         => 0,
                'last_id'             => 0,
                'last_hash'           => '',
                'backfill_only_null'  => false,
                'originals_batch'     => array(),
                'repoint_table_index' => 0,
                'originals_merged'    => false,
                'verify_cycles'       => 0,
                'unique_attempts'     => 0,
                'completion_rechecks' => 0,
                'tables_validated'    => false,
                'skipped_tables'      => array(),
                'rehashed_variants'   => array(),
                'large_group'         => array(),
                'lock_retries'        => 0,
                'discarded_alters'    => 0,
                'stats'               => array(
                    'duplicate_originals'  => 0,
                    'duplicate_dictionary' => 0,
                ),
                'error'               => null,
            ),
        );
    }

    /**
     * Execute one batch step.
     *
     * @param array $item Todo item.
     *
     * @return array
     */
    public function execute( $item ) {
        $item = $this->normalize_item( $item );
        $this->alter_work_discarded = false;
        $this->rehashed_variants    = array();

        try {
            $result = $this->execute_step( $item );
        } catch ( Exception $exception ) {
            $lock_error = (bool) preg_match( '/Deadlock found|Lock wait timeout exceeded/i', $exception->getMessage() );

            // An ALTER that timed out only after running has rebuilt the table for nothing, with writes blocked meanwhile.
            // Repeating that indefinitely (e.g. behind a backup's long transaction) would keep blocking the site.
            if ( $lock_error && $this->alter_work_discarded ) {
                $item['discarded_alters']++;

                if ( $item['discarded_alters'] >= self::MAX_DISCARDED_ALTERS ) {
                    $message = sprintf( 'A database table change was rolled back %d times because another connection kept the table in use (for example a long-running backup or query). Retry when the site is less busy. Last error: %s', $item['discarded_alters'], $exception->getMessage() );

                    return $this->error_result( $item, $message );
                }
            }

            // Every step can run again. A deadlock with page loads or a busy table (the ALTERs wait for the table's
            // metadata lock only DDL_LOCK_WAIT_TIMEOUT seconds) is retried instead of failing the whole optimization.
            if ( $lock_error && $item['lock_retries'] < self::MAX_LOCK_RETRIES ) {
                $item['lock_retries']++;
                usleep( 250000 );

                return $this->continue_result( $item, __( 'Waiting for the database to be less busy...', 'translatepress-multilingual' ) );
            }

            return $this->error_result( $item, $exception->getMessage() );
        }

        if ( isset( $result['item'] ) && $result['status'] !== 'failed' ) {
            $result['item'] = $this->reset_lock_counters( $result['item'] );

            // reported in the completion message; a failed step is repeated, so only completed steps count
            if ( ! empty( $this->rehashed_variants ) ) {
                $result['item']['rehashed_variants'] = array_slice( array_values( array_unique( array_merge( $result['item']['rehashed_variants'], $this->rehashed_variants ) ) ), 0, 50 );
            }
        }

        return $result;
    }

    /**
     * Give a Retry the full attempt budgets.
     *
     * The batch processor keeps the item the failed step started from, so without this a Retry would start with the
     * counters that made it fail (e.g. verify_cycles at its limit) and fail again at once.
     *
     * @param array $item Todo item of the failed task.
     *
     * @return array
     */
    public function prepare_retry_item( $item ) {
        $item                        = $this->reset_lock_counters( $this->normalize_item( $item ) );
        $item['verify_cycles']       = 0;
        $item['unique_attempts']     = 0;
        $item['completion_rechecks'] = 0;

        return $item;
    }

    /**
     * Reset the lock retry budgets after a step succeeded.
     *
     * @param array $item Todo item.
     *
     * @return array
     */
    protected function reset_lock_counters( $item ) {
        $item['lock_retries']     = 0;
        $item['discarded_alters'] = 0;

        return $item;
    }

    /**
     * Run one step of the current phase.
     *
     * @param array $item Todo item.
     *
     * @return array
     */
    protected function execute_step( $item ) {
        if ( ! $item['tables_validated'] ) {
            $check = $this->check_ineligible_tables();

            if ( $check['error'] === '' ) {
                $check['error'] = $this->validate_ids();
            }

            if ( $check['error'] !== '' ) {
                return $this->error_result( $item, $check['error'] );
            }

            foreach ( $check['skipped'] as $table_name => $problems ) {
                error_log( sprintf( 'TranslatePress: the dictionary optimization skipped table %1$s, which TranslatePress does not use with the current settings: %2$s.', $table_name, implode( '; ', $problems ) ) );
            }

            $item['skipped_tables']   = array_keys( $check['skipped'] );
            $item['tables_validated'] = true;
        }

        if ( $item['phase'] === 'originals' ) {
            if ( $this->get_originals_table() === '' ) {
                return $this->continue_result( $this->start_phase( $item, 'dictionary_tables' ), __( 'Optimizing dictionary tables...', 'translatepress-multilingual' ) );
            }

            return $this->execute_table_step( $item, $this->get_originals_table(), 'originals' );
        }

        if ( $item['phase'] === 'dictionary_tables' ) {
            $tables = $this->get_dictionary_tables();

            if ( ! isset( $tables[ $item['table_index'] ] ) ) {
                $item['phase'] = 'complete';
                return $this->continue_result( $item, __( 'Finishing dictionary database optimization...', 'translatepress-multilingual' ) );
            }

            return $this->execute_table_step( $item, $tables[ $item['table_index'] ], 'dictionary' );
        }

        if ( $item['phase'] === 'complete' ) {
            return $this->complete( $item );
        }

        return $this->error_result( $item, 'Unknown dictionary optimization phase: ' . $item['phase'] );
    }

    /**
     * Run the current step for one table.
     *
     * @param array  $item Todo item.
     * @param string $table_name Table name.
     * @param string $type 'originals' or 'dictionary'.
     *
     * @return array
     */
    protected function execute_table_step( $item, $table_name, $type ) {
        if ( $item['step'] === 'prepare' ) {
            return $this->prepare_table( $item, $table_name, $type );
        }

        if ( $item['step'] === 'repair_original_ids' ) {
            return $this->repair_dangling_original_ids( $item, $table_name );
        }

        if ( $item['step'] === 'backfill' ) {
            return $this->backfill_hashes( $item, $table_name, $type );
        }

        if ( $item['step'] === 'dedup' ) {
            return ( $type === 'originals' ) ? $this->deduplicate_originals( $item, $table_name ) : $this->deduplicate_dictionary( $item, $table_name );
        }

        if ( $item['step'] === 'verify' ) {
            return $this->verify_table( $item, $table_name );
        }

        if ( $item['step'] === 'unique_index' ) {
            return $this->add_unique_index( $item, $table_name, $type );
        }

        return $this->error_result( $item, 'Unknown dictionary optimization step: ' . $item['step'] );
    }

    /**
     * Finish only when every table has the unique original_hash and no row without a hash.
     *
     * @param array $item Todo item.
     *
     * @return array
     */
    protected function complete( $item ) {
        // tables may have been added or removed while the task ran
        $this->originals_table   = null;
        $this->dictionary_tables = null;

        $pending = $this->find_unfinished_table();

        if ( $pending !== null ) {
            $item['completion_rechecks']++;

            if ( $item['completion_rechecks'] > 3 ) {
                return $this->error_result( $item, sprintf( 'Table %s did not reach the final original_hash schema after several attempts.', $pending['table'] ) );
            }

            $item                = $this->start_phase( $item, $pending['type'] === 'originals' ? 'originals' : 'dictionary_tables' );
            $item['table_index'] = $pending['index'];

            return $this->continue_result( $item, sprintf( __( 'Rechecking table %s...', 'translatepress-multilingual' ), $pending['table'] ) );
        }

        update_option( 'trp_updated_database_dictionary_tables_optimization', 'yes' );
        $this->trp_query->reset_original_hash_support();

        // merged rows can carry another translation than the one browsers cached
        if ( $item['stats']['duplicate_dictionary'] > 0 && class_exists( 'TRP_Dynamic_Cache' ) ) {
            TRP_Dynamic_Cache::invalidate();
        }

        $message = __( 'Dictionary database optimization completed.', 'translatepress-multilingual' );
        if ( ! empty( $item['skipped_tables'] ) ) {
            /* translators: %s: comma-separated database table names */
            $message .= ' ' . sprintf( __( 'Skipped tables that TranslatePress does not use: %s.', 'translatepress-multilingual' ), implode( ', ', $item['skipped_tables'] ) );
        }
        if ( ! empty( $item['rehashed_variants'] ) ) {
            /* translators: %s: table names and row ids */
            $message .= ' ' . sprintf( __( 'Some strings are stored with characters the database connection cannot read; they were kept separate with their translations (%s). Check that DB_CHARSET in wp-config.php matches the database tables (usually utf8mb4).', 'translatepress-multilingual' ), implode( '; ', $item['rehashed_variants'] ) );
        }

        return array(
            'status'        => 'completed',
            'affected_rows' => (int) $item['stats']['duplicate_originals'] + (int) $item['stats']['duplicate_dictionary'],
            'item'          => $item,
            'progress'      => array(
                'message' => $message,
            ),
        );
    }

    /**
     * Return the first table without the unique original_hash or with rows without a hash.
     *
     * @return array|null Table name, type and index, or null when every table is finished.
     */
    protected function find_unfinished_table() {
        $candidates = array();

        if ( $this->get_originals_table() !== '' ) {
            $candidates[] = array( 'type' => 'originals', 'index' => 0, 'table' => $this->get_originals_table() );
        }

        foreach ( $this->get_dictionary_tables() as $index => $table_name ) {
            $candidates[] = array( 'type' => 'dictionary', 'index' => $index, 'table' => $table_name );
        }

        foreach ( $candidates as $candidate ) {
            $table_name = $candidate['table'];

            $this->trp_query->reset_original_hash_support( $table_name );
            $hash_support = $this->trp_query->get_original_hash_support( $table_name );

            if ( ! $hash_support['unique'] ) {
                return $candidate;
            }

            // a failed query must not count as "no rows without a hash"
            $null_hash = $this->db->get_var( "SELECT 1 FROM `$table_name` WHERE original_hash IS NULL LIMIT 1" );
            $this->fail_on_db_error( sprintf( 'checking the final schema of %s', $table_name ) );

            if ( $null_hash !== null ) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Add the nullable original_hash column and a temporary lookup index (and the original_id index of a dictionary).
     *
     * Adding a column rebuilds the table. With the FULLTEXT index of the dictionary tables, no server can do that without
     * blocking writes to the table meanwhile (MySQL even copies it), so everything the table needs is added in this one
     * ALTER. The other ALTERs (original_id index, unique index) run online.
     *
     * @param array  $item Todo item.
     * @param string $table_name Table name.
     * @param string $type 'originals' or 'dictionary'.
     *
     * @return array
     */
    protected function prepare_table( $item, $table_name, $type ) {
        $hash_support = $this->trp_query->get_original_hash_support( $table_name );
        $changes      = array();

        if ( ! $hash_support['column'] ) {
            $changes[] = 'ADD original_hash CHAR(32) NULL DEFAULT NULL';
        }

        if ( ! $hash_support['unique'] && ! $this->trp_query->table_index_exists( $table_name, 'original_hash_lookup' ) ) {
            $changes[] = 'ADD INDEX original_hash_lookup (original_hash)';
        }

        // same index as new tables get from TRP_Query::check_table()
        if ( $type === 'dictionary' && $this->trp_query->table_column_exists( $table_name, 'original_id' ) ) {
            $index_name = $this->get_missing_original_id_index_name( $table_name );
            if ( $index_name !== '' ) {
                $changes[] = "ADD INDEX `$index_name` (original_id)";
            }
        }

        if ( ! empty( $changes ) ) {
            $this->alter_table( $table_name, $changes );
            $this->fail_on_db_error( sprintf( 'adding the original_hash column to %s', $table_name ) );
            $this->trp_query->reset_original_hash_support( $table_name );
        }

        $item['verify_cycles']   = 0;
        $item['unique_attempts'] = 0;

        if ( $type === 'dictionary' && $item['originals_merged'] && $this->trp_query->table_column_exists( $table_name, 'original_id' ) ) {
            $next_step = 'repair_original_ids';
        } else {
            $next_step = $hash_support['unique'] ? 'verify' : 'backfill';
        }

        return $this->continue_result( $this->set_step( $item, $next_step ), sprintf( __( 'Preparing table %s...', 'translatepress-multilingual' ), $table_name ) );
    }

    /**
     * Point original_id values left on removed duplicate originals to the surviving original.
     *
     * Only rows written by a concurrent request during the originals merge are affected.
     *
     * @param array  $item Todo item.
     * @param string $table_name Dictionary table name.
     *
     * @return array
     */
    protected function repair_dangling_original_ids( $item, $table_name ) {
        $originals_table = $this->get_originals_table();
        $window_end      = (int) $item['last_id'] + self::SCAN_WINDOW_SIZE;

        // scan a bounded id range per step, dangling ids are rare so an unbounded LIMIT query would read the whole table
        $rows = ( $originals_table === '' ) ? array() : $this->db->get_results(
            $this->db->prepare(
                "SELECT d.id, d.original
                FROM `$table_name` AS d
                LEFT JOIN `$originals_table` AS o ON o.id = d.original_id
                WHERE d.id > %d AND d.id <= %d AND d.original_id > 0 AND o.id IS NULL
                ORDER BY d.id
                LIMIT %d",
                (int) $item['last_id'],
                $window_end,
                self::ROW_BATCH_SIZE
            ),
            ARRAY_A
        );
        $this->fail_on_db_error( sprintf( 'selecting dangling original ids in %s', $table_name ) );

        if ( empty( $rows ) ) {
            $more_rows = ( $originals_table === '' ) ? null : $this->db->get_var( $this->db->prepare( "SELECT 1 FROM `$table_name` WHERE id > %d LIMIT 1", $window_end ) );
            $this->fail_on_db_error( sprintf( 'checking for more rows in %s', $table_name ) );

            if ( $more_rows !== null ) {
                $item['last_id'] = $window_end;
                return $this->continue_result( $item, sprintf( __( 'Repairing original ids in %s...', 'translatepress-multilingual' ), $table_name ) );
            }

            $hash_support = $this->trp_query->get_original_hash_support( $table_name );
            return $this->continue_result( $this->set_step( $item, $hash_support['unique'] ? 'verify' : 'backfill' ), sprintf( __( 'Preparing table %s...', 'translatepress-multilingual' ), $table_name ) );
        }

        $originals_by_hash = array();
        foreach ( $rows as $row ) {
            $originals_by_hash[ $this->trp_query->get_original_hash( $row['original'] ) ] = $row['original'];
        }

        $originals = $this->trp_query->get_rows_by_original_hash( $originals_table, $originals_by_hash );
        $this->fail_on_db_error( sprintf( 'resolving original ids for %s', $table_name ) );

        $case_rows = array();
        foreach ( $rows as $row ) {
            $hash = $this->trp_query->get_original_hash( $row['original'] );
            // NULL is treated as a missing original id by original_ids_reindex()
            $case_rows[] = isset( $originals[ $hash ] ) ? $this->db->prepare( 'WHEN %d THEN %d', (int) $row['id'], (int) $originals[ $hash ]['id'] ) : $this->db->prepare( 'WHEN %d THEN NULL', (int) $row['id'] );
        }

        $ids_sql = implode( ',', array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) );
        $this->db->query( "UPDATE `$table_name` SET original_id = CASE id " . implode( ' ', $case_rows ) . " END WHERE id IN ($ids_sql)" );
        $this->fail_on_db_error( sprintf( 'repairing original ids in %s', $table_name ) );

        // a partial batch means the rest of the window is clean
        $item['last_id'] = ( count( $rows ) < self::ROW_BATCH_SIZE ) ? $window_end : (int) end( $rows )['id'];

        return $this->continue_result( $item, sprintf( __( 'Repairing original ids in %s...', 'translatepress-multilingual' ), $table_name ), count( $rows ) );
    }

    /**
     * Compute original_hash in PHP for a batch of rows.
     *
     * The first pass checks every row. Passes started by verification only read rows without a hash.
     *
     * @param array  $item Todo item.
     * @param string $table_name Table name.
     * @param string $type 'originals' or 'dictionary'.
     *
     * @return array
     */
    protected function backfill_hashes( $item, $table_name, $type ) {
        $only_null = $item['backfill_only_null'] ? 'original_hash IS NULL AND' : '';
        $rows      = $this->db->get_results(
            $this->db->prepare(
                "SELECT id, original, original_hash FROM `$table_name` WHERE $only_null id > %d ORDER BY id LIMIT %d",
                (int) $item['last_id'],
                self::ROW_BATCH_SIZE
            ),
            ARRAY_A
        );
        $this->fail_on_db_error( sprintf( 'selecting rows for the original_hash backfill in %s', $table_name ) );

        if ( empty( $rows ) ) {
            return $this->continue_result( $this->set_step( $item, 'dedup' ), sprintf( __( 'Removing duplicate strings from %s...', 'translatepress-multilingual' ), $table_name ) );
        }

        $hashes = array();
        foreach ( $rows as $row ) {
            $hash = $this->trp_query->get_original_hash( $row['original'] );

            if ( $row['original_hash'] !== $hash ) {
                $hashes[ (int) $row['id'] ] = $hash;
            }
        }

        $hash_support = $this->trp_query->get_original_hash_support( $table_name );
        if ( ! empty( $hashes ) && $hash_support['unique'] ) {
            $hashes = $this->merge_rows_into_hash_owners( $table_name, $hashes, $type );
        }

        if ( ! empty( $hashes ) ) {
            $case_rows = array();
            foreach ( $hashes as $id => $hash ) {
                $case_rows[] = $this->db->prepare( 'WHEN %d THEN %s', $id, $hash );
            }

            $this->db->query( "UPDATE `$table_name` SET original_hash = CASE id " . implode( ' ', $case_rows ) . " END WHERE id IN (" . implode( ',', array_keys( $hashes ) ) . ")" );
            $this->fail_on_db_error( sprintf( 'backfilling original_hash in %s', $table_name ) );
        }

        $item['last_id'] = (int) end( $rows )['id'];

        if ( count( $rows ) < self::ROW_BATCH_SIZE ) {
            $item = $this->set_step( $item, 'dedup' );
        }

        return $this->continue_result( $item, sprintf( __( 'Computing string hashes for %s...', 'translatepress-multilingual' ), $table_name ), count( $hashes ) );
    }

    /**
     * Merge rows whose hash is already owned by another row, once the unique index exists.
     *
     * Such rows are written without a hash by an older plugin version or by third-party code.
     *
     * @param string $table_name Table name.
     * @param array  $hashes Hashes to write, keyed by row id.
     * @param string $type 'originals' or 'dictionary'.
     *
     * @return array Hashes that can still be written, keyed by row id.
     */
    protected function merge_rows_into_hash_owners( $table_name, $hashes, $type ) {
        $placeholders = implode( ', ', array_fill( 0, count( $hashes ), '%s' ) );
        $owner_ids    = $this->db->get_results(
            $this->db->prepare( "SELECT original_hash, id FROM `$table_name` WHERE original_hash IN ( $placeholders )", array_values( $hashes ) ),
            OBJECT_K
        );
        $this->fail_on_db_error( sprintf( 'checking original_hash owners in %s', $table_name ) );

        $owner_of = array();
        foreach ( $owner_ids as $hash => $owner ) {
            $owner_of[ $hash ] = (int) $owner->id;
        }

        foreach ( $hashes as $id => $hash ) {
            if ( ! isset( $owner_of[ $hash ] ) ) {
                $owner_of[ $hash ] = $id;
                continue;
            }

            if ( $owner_of[ $hash ] !== $id ) {
                if ( $this->merge_into_hash_owner( $table_name, $id, $owner_of[ $hash ], $hash, $type ) ) {
                    unset( $hashes[ $id ] );
                } else {
                    // the owner's hash was cleared, this row takes the hash
                    $owner_of[ $hash ] = $id;
                }
            }
        }

        return $hashes;
    }

    /**
     * Merge a row into the row that owns the same original, then delete it.
     *
     * Only rows whose stored originals are identical are merged. If the owner reads back as a different string, its
     * stored hash is stale: it is cleared and recomputed by a later backfill, or it is an MD5 collision, which stops the
     * optimization. Rows that differ in the database but read back as the same string are kept apart, each with the
     * hash of its own stored text (see rehash_read_identical_variants()).
     *
     * @param string $table_name Table name.
     * @param int    $id Row to merge.
     * @param int    $owner_id Row owning the original_hash, stored or about to be written by the same backfill batch.
     * @param string $hash The original_hash both rows have or are about to get.
     * @param string $type 'originals' or 'dictionary'.
     *
     * @return bool True when the row needs no further hash (merged, no longer exists, or given the hash of its stored
     *              text), false when it takes $hash because the owner left it (stale, or rehashed to its stored text).
     */
    protected function merge_into_hash_owner( $table_name, $id, $owner_id, $hash, $type ) {
        $row   = $this->db->get_row( $this->db->prepare( "SELECT *, SHA1(original) AS identity FROM `$table_name` WHERE id = %d", $id ), ARRAY_A );
        $owner = $this->db->get_row( $this->db->prepare( "SELECT *, SHA1(original) AS identity FROM `$table_name` WHERE id = %d", $owner_id ), ARRAY_A );
        $this->fail_on_db_error( sprintf( 'resolving a duplicate row in %s', $table_name ) );

        if ( empty( $row ) ) {
            return true;
        }

        if ( empty( $owner ) ) {
            return false;
        }

        if ( $owner['original'] !== $row['original'] ) {
            // the owner really has this hash (stored, or computed by this batch before it is written): an MD5 collision
            if ( $this->trp_query->get_original_hash( $owner['original'] ) === $hash ) {
                throw new Exception( esc_html( $this->get_collision_error( $table_name, $hash, array( $owner_id, $id ) ) ) );
            }

            $this->db->update( $table_name, array( 'original_hash' => null ), array( 'id' => $owner_id ) );
            $this->fail_on_db_error( sprintf( 'clearing a stale original_hash in %s', $table_name ) );

            return false;
        }

        // stored differently, read back identically: each keeps its row and gets the hash of its own stored text
        if ( $owner['identity'] !== $row['identity'] ) {
            $moves = $this->rehash_read_identical_variants( $table_name, $hash, array( $owner['identity'] => (int) $owner_id, $row['identity'] => (int) $id ) );

            // the row's stored text is the read-back text: it takes the shared hash, which the owner left
            if ( ! isset( $moves[ $row['identity'] ] ) ) {
                return false;
            }

            // an exact copy of the row already has the hash of its stored text: merge into it
            $holder = (int) $this->db->get_var( $this->db->prepare( "SELECT id FROM `$table_name` WHERE original_hash = %s AND id <> %d LIMIT 1", $moves[ $row['identity'] ], $id ) );
            $this->fail_on_db_error( sprintf( 'resolving a duplicate row in %s', $table_name ) );

            return $holder > 0 ? $this->merge_into_hash_owner( $table_name, $id, $holder, $moves[ $row['identity'] ], $type ) : true;
        }

        if ( $type === 'originals' ) {
            foreach ( $this->get_dictionary_tables_with_original_id() as $dictionary_table ) {
                // rare (rows written without a hash after the optimization), the index is added once per table
                $this->add_original_id_index( $dictionary_table );
                $this->repoint_original_ids( $dictionary_table, array( $id => $owner_id ) );
            }
            $this->delete_duplicate_originals( $table_name, array( $id => $owner_id ) );
            return true;
        }

        $row['has_translation']   = ( $row['translated'] !== null && $row['translated'] !== '' );
        $owner['has_translation'] = ( $owner['translated'] !== null && $owner['translated'] !== '' );

        $changes = array( 'block_type' => $this->get_strongest_block_type( array( $row, $owner ) ) );
        if ( $this->get_dictionary_row_score( $row ) > $this->get_dictionary_row_score( $owner ) ) {
            $changes['translated'] = $row['translated'];
            $changes['status']     = (int) $row['status'];
        }
        if ( empty( $owner['original_id'] ) && ! empty( $row['original_id'] ) ) {
            $changes['original_id'] = (int) $row['original_id'];
        }

        $this->db->update( $table_name, $changes, array( 'id' => $owner_id ) );
        $this->fail_on_db_error( sprintf( 'merging a duplicate row in %s', $table_name ) );

        $this->db->delete( $table_name, array( 'id' => $id ), array( '%d' ) );
        $this->fail_on_db_error( sprintf( 'deleting a duplicate row from %s', $table_name ) );

        return true;
    }

    /**
     * Merge one batch of duplicate dictionary rows.
     *
     * @param array  $item Todo item.
     * @param string $table_name Dictionary table name.
     *
     * @return array
     */
    protected function deduplicate_dictionary( $item, $table_name ) {
        // a group too large to load: its survivor was chosen once, each step deletes the next rows
        if ( ! empty( $item['large_group'] ) ) {
            $deleted = $this->delete_large_dictionary_group_rows( $table_name, $item['large_group'] );
            $item['stats']['duplicate_dictionary'] += $deleted['removed'];

            if ( $deleted['done'] ) {
                // the cursor still points before this hash: the next batch sees what is left of the group, if anything
                $item['large_group'] = array();
            }

            return $this->continue_result( $item, sprintf( __( 'Removing duplicate strings from %s...', 'translatepress-multilingual' ), $table_name ), $deleted['removed'] );
        }

        $batch = $this->get_duplicate_hash_batch( $table_name, $item['last_hash'], self::GROUP_BATCH_SIZE, self::GROUP_ROWS_BATCH_SIZE );

        if ( $batch['large_hash'] !== '' ) {
            $item['large_group'] = $this->prepare_large_dictionary_group( $table_name, $batch['large_hash'] );

            return $this->continue_result( $item, sprintf( __( 'Removing duplicate strings from %s...', 'translatepress-multilingual' ), $table_name ) );
        }

        if ( empty( $batch['hashes'] ) ) {
            return $this->continue_result( $this->set_step( $item, 'verify' ), sprintf( __( 'Verifying table %s...', 'translatepress-multilingual' ), $table_name ) );
        }

        $groups  = $this->get_duplicate_groups( $table_name, $batch['hashes'], "id, status, block_type, original_id, ( translated IS NOT NULL AND translated <> '' ) AS has_translation" );
        $removed = $this->merge_duplicate_dictionary_rows( $table_name, $groups );

        $item['stats']['duplicate_dictionary'] += $removed;
        $item['last_hash'] = $batch['last_hash'];

        if ( $batch['complete'] ) {
            $item = $this->set_step( $item, 'verify' );
        }

        return $this->continue_result( $item, sprintf( __( 'Removing duplicate strings from %s...', 'translatepress-multilingual' ), $table_name ), $removed );
    }

    /**
     * Merge duplicate originals batch by batch.
     *
     * The duplicate to survivor map of a batch is stored in the item. Each step then repoints one dictionary table,
     * and the last step repoints the meta and deletes the duplicates.
     *
     * @param array  $item Todo item.
     * @param string $table_name Originals table name.
     *
     * @return array
     */
    protected function deduplicate_originals( $item, $table_name ) {
        if ( empty( $item['originals_batch'] ) ) {
            $limit = self::ORIGINALS_GROUP_BATCH_SIZE * 2;

            if ( empty( $item['large_group'] ) ) {
                $batch = $this->get_duplicate_hash_batch( $table_name, $item['last_hash'], self::ORIGINALS_GROUP_BATCH_SIZE, $limit );

                if ( empty( $batch['hashes'] ) && $batch['large_hash'] === '' ) {
                    return $this->continue_result( $this->set_step( $item, 'verify' ), sprintf( __( 'Verifying table %s...', 'translatepress-multilingual' ), $table_name ) );
                }

                if ( $batch['large_hash'] !== '' ) {
                    // checked and its survivor (lowest id) chosen once, then merged batch by batch
                    $item['large_group'] = $this->prepare_large_originals_group( $table_name, $batch['large_hash'] );
                }
            } else {
                // the cursor stays before the large group until it is merged
                $batch = array( 'hashes' => array(), 'last_hash' => $item['last_hash'], 'complete' => false );
            }

            $survivor_of     = array();
            $ends_large_group = false;
            if ( ! empty( $item['large_group'] ) ) {
                $survivor_of      = $this->get_large_originals_group_duplicates( $table_name, $item['large_group'], $limit );
                $ends_large_group = count( $survivor_of ) < $limit;
            } elseif ( ! empty( $batch['hashes'] ) ) {
                foreach ( $this->get_duplicate_groups( $table_name, $batch['hashes'], 'id' ) as $group ) {
                    foreach ( array_slice( $group, 1 ) as $row ) {
                        $survivor_of[ (int) $row['id'] ] = (int) $group[0]['id'];
                    }
                }
            }

            // e.g. the duplicates were removed meanwhile, or only had stale hashes
            if ( empty( $survivor_of ) ) {
                $item['large_group'] = array();
                $item['last_hash']   = $batch['last_hash'];

                if ( $batch['complete'] ) {
                    $item = $this->set_step( $item, 'verify' );
                }

                return $this->continue_result( $item, sprintf( __( 'Removing duplicate strings from %s...', 'translatepress-multilingual' ), $table_name ) );
            }

            $item['originals_batch'] = array(
                'survivor_of'      => $survivor_of,
                'last_hash'        => $batch['last_hash'],
                'complete'         => $batch['complete'],
                'ends_large_group' => $ends_large_group,
            );
            // set before anything is deleted, so the repair step also runs after an interrupted merge
            $item['originals_merged'] = true;

            return $this->continue_result( $item, sprintf( __( 'Merging %d duplicate originals...', 'translatepress-multilingual' ), count( $survivor_of ) ) );
        }

        $survivor_of = array_map( 'intval', $item['originals_batch']['survivor_of'] );
        $tables      = $this->get_dictionary_tables_with_original_id();

        if ( isset( $tables[ $item['repoint_table_index'] ] ) ) {
            $dictionary_table = $tables[ $item['repoint_table_index'] ];

            // the index is its own step, the same table is repointed by the next step
            if ( $this->add_original_id_index( $dictionary_table ) ) {
                return $this->continue_result( $item, sprintf( __( 'Indexing original ids in %s...', 'translatepress-multilingual' ), $dictionary_table ) );
            }

            $repointed = $this->repoint_original_ids( $dictionary_table, $survivor_of );
            $item['repoint_table_index']++;

            return $this->continue_result( $item, sprintf( __( 'Merging duplicate originals (%s)...', 'translatepress-multilingual' ), $dictionary_table ), $repointed );
        }

        $removed  = $this->delete_duplicate_originals( $table_name, $survivor_of );
        $complete = $item['originals_batch']['complete'];

        if ( ! empty( $item['originals_batch']['ends_large_group'] ) ) {
            $item['large_group'] = array();
        }

        $item['stats']['duplicate_originals'] += $removed;
        $item['last_hash']           = $item['originals_batch']['last_hash'];
        $item['originals_batch']     = array();
        $item['repoint_table_index'] = 0;

        if ( $complete ) {
            $item = $this->set_step( $item, 'verify' );
        }

        return $this->continue_result( $item, sprintf( __( 'Removing duplicate strings from %s...', 'translatepress-multilingual' ), $table_name ), $removed );
    }

    /**
     * Select the next duplicate hashes, limited by group count and by row count.
     *
     * A first group with more rows than the limit is returned alone as 'large_hash': it is checked and its survivor
     * chosen once, then reduced in bounded steps without loading its rows (see prepare_large_dictionary_group() and
     * prepare_large_originals_group()). The cursor stays before it until it is merged.
     *
     * @param string $table_name Table name.
     * @param string $last_hash Last processed hash.
     * @param int    $group_limit Maximum number of groups.
     * @param int    $row_limit Maximum number of rows.
     *
     * @return array Hashes, an oversized hash, the new cursor and whether no duplicates remain after them.
     */
    protected function get_duplicate_hash_batch( $table_name, $last_hash, $group_limit, $row_limit ) {
        $groups = $this->db->get_results(
            $this->db->prepare(
                "SELECT original_hash, COUNT(*) AS row_count FROM `$table_name` WHERE original_hash IS NOT NULL AND original_hash > %s GROUP BY original_hash HAVING COUNT(*) > 1 ORDER BY original_hash LIMIT %d",
                $last_hash,
                $group_limit
            ),
            ARRAY_A
        );
        $this->fail_on_db_error( sprintf( 'selecting duplicate strings in %s', $table_name ) );

        $hashes = array();
        $rows   = 0;
        foreach ( $groups as $group ) {
            if ( $rows + (int) $group['row_count'] > $row_limit ) {
                if ( empty( $hashes ) ) {
                    return array(
                        'hashes'     => array(),
                        'large_hash' => $group['original_hash'],
                        'last_hash'  => $last_hash,
                        'complete'   => false,
                    );
                }
                break;
            }

            $hashes[] = $group['original_hash'];
            $rows    += (int) $group['row_count'];
        }

        return array(
            'hashes'     => $hashes,
            'large_hash' => '',
            'last_hash'  => empty( $hashes ) ? $last_hash : end( $hashes ),
            'complete'   => count( $hashes ) === count( $groups ) && count( $groups ) < $group_limit,
        );
    }

    /**
     * Return the stored variants of one hash group: SHA1 of the stored original, its lowest id and row count.
     *
     * @param string $table_name Table name.
     * @param string $hash Original hash.
     *
     * @return array Rows with identity, id and row_count.
     */
    protected function get_hash_identities( $table_name, $hash ) {
        $identities = $this->db->get_results(
            $this->db->prepare( "SELECT SHA1(original) AS identity, MIN(id) AS id, COUNT(*) AS row_count FROM `$table_name` WHERE original_hash = %s GROUP BY identity", $hash ),
            ARRAY_A
        );
        $this->fail_on_db_error( sprintf( 'selecting the stored variants of a duplicate string in %s', $table_name ) );

        return $identities;
    }

    /**
     * Resolve a hash shared by originals stored with different bytes.
     *
     * The hash is computed on the original as PHP reads it. A variant that reads back with another hash has a stale one:
     * the hash is cleared, verification sends the table back to the backfill to recompute it. Variants that still share
     * the hash are never merged, as merging would delete distinct strings for good:
     * - read back identically (the database connection cannot represent their characters, e.g. a DB_CHARSET that does
     *   not match the tables): each gets the hash of its own stored text (see rehash_read_identical_variants());
     * - read back differently with the same MD5 (a collision): the optimization stops and says so.
     *
     * @param string $table_name Table name.
     * @param string $hash Original hash.
     * @param array  $representatives One row id per stored variant, keyed by its SHA1 identity.
     *
     * @return array Identities that no longer have this hash (cleared or moved to the hash of their stored text).
     */
    protected function resolve_hash_identities( $table_name, $hash, $representatives ) {
        $ids       = implode( ',', array_map( 'intval', $representatives ) );
        $originals = $this->db->get_results( "SELECT id, original FROM `$table_name` WHERE id IN ($ids)", OBJECT_K );
        $this->fail_on_db_error( sprintf( 'reading the stored variants of a duplicate string in %s', $table_name ) );

        $stale       = array();
        $same_hash   = array();
        $read_backs  = array();
        foreach ( $representatives as $identity => $id ) {
            if ( ! isset( $originals[ $id ] ) ) {
                continue;
            }

            if ( $this->trp_query->get_original_hash( $originals[ $id ]->original ) !== $hash ) {
                $this->db->query( $this->db->prepare( "UPDATE `$table_name` SET original_hash = NULL WHERE original_hash = %s AND SHA1(original) = %s", $hash, $identity ) );
                $this->fail_on_db_error( sprintf( 'clearing a stale original_hash in %s', $table_name ) );
                $stale[] = $identity;
                continue;
            }

            $same_hash[ $identity ]                    = (int) $id;
            $read_backs[ $originals[ $id ]->original ] = true;
        }

        if ( count( $same_hash ) < 2 ) {
            return $stale;
        }

        if ( count( $read_backs ) > 1 ) {
            throw new Exception( esc_html( $this->get_collision_error( $table_name, $hash, $same_hash ) ) );
        }

        $moved = $this->rehash_read_identical_variants( $table_name, $hash, $same_hash );

        return array_merge( $stale, array_keys( $moved ) );
    }

    /**
     * Give stored variants that the connection reads back as the same text the hash of their own stored text.
     *
     * That is md5() of the text as a utf8mb4 connection reads it, computed by the database: the hash PHP computes once
     * the connection can represent the characters. The current connection cannot reach these rows by their text anyway
     * (it reads and writes the lossy version), so nothing at runtime looks them up under the new hash. A variant whose
     * stored text is the read-back text keeps the shared hash. Nothing is merged or deleted.
     *
     * Rows of a variant that already have the shared hash, and the given representative row, are updated. The variants
     * are logged and reported in the completion message.
     *
     * @param string $table_name Table name.
     * @param string $hash Shared original hash.
     * @param array  $variants One row id per stored variant, keyed by its SHA1 identity.
     *
     * @return array New hash, keyed by the identity of each variant moved off the shared hash.
     * @throws Exception When the variants cannot be told apart by their stored text either.
     */
    protected function rehash_read_identical_variants( $table_name, $hash, $variants ) {
        $ids  = implode( ',', array_map( 'intval', $variants ) );
        $rows = $this->db->get_results( "SELECT id, SHA1(original) AS identity, MD5(CONVERT(original USING utf8mb4)) AS stored_hash FROM `$table_name` WHERE id IN ($ids)", ARRAY_A );
        $this->fail_on_db_error( sprintf( 'hashing the stored variants of a duplicate string in %s', $table_name ) );

        $stored_hashes = array();
        foreach ( $rows as $row ) {
            $stored_hashes[ $row['identity'] ] = $row['stored_hash'];
        }

        $moves = array();
        foreach ( $variants as $identity => $id ) {
            if ( isset( $stored_hashes[ $identity ] ) && $stored_hashes[ $identity ] !== $hash ) {
                $moves[ $identity ] = $stored_hashes[ $identity ];
            }
        }

        // the stored texts must be distinct, and their hashes free or held by the same stored text
        $unresolvable = count( $stored_hashes ) !== count( $variants ) || count( array_unique( $stored_hashes ) ) !== count( $stored_hashes );
        if ( ! $unresolvable && ! empty( $moves ) ) {
            $placeholders = implode( ', ', array_fill( 0, count( $moves ), '%s' ) );
            $holders      = $this->db->get_results( $this->db->prepare( "SELECT original_hash, SHA1(original) AS identity FROM `$table_name` WHERE original_hash IN ( $placeholders )", array_values( $moves ) ), ARRAY_A );
            $this->fail_on_db_error( sprintf( 'checking the hashes of the stored variants of a duplicate string in %s', $table_name ) );

            $identity_of = array_flip( $moves );
            foreach ( $holders as $holder ) {
                if ( $identity_of[ $holder['original_hash'] ] !== $holder['identity'] ) {
                    $unresolvable = true;
                }
            }
        }

        if ( $unresolvable ) {
            throw new Exception( esc_html( $this->get_unresolvable_variants_error( $table_name, $hash, $variants ) ) );
        }

        foreach ( $moves as $identity => $stored_hash ) {
            $this->db->query( $this->db->prepare( "UPDATE `$table_name` SET original_hash = %s WHERE original_hash = %s AND SHA1(original) = %s", $stored_hash, $hash, $identity ) );
            $this->fail_on_db_error( sprintf( 'rehashing a stored variant of a duplicate string in %s', $table_name ) );

            // the representative may have no hash yet (written without one after the unique index was added); when an
            // exact copy already holds the hash, the caller merges the representative into it instead
            $holder = $this->db->get_var( $this->db->prepare( "SELECT id FROM `$table_name` WHERE original_hash = %s LIMIT 1", $stored_hash ) );
            $this->fail_on_db_error( sprintf( 'rehashing a stored variant of a duplicate string in %s', $table_name ) );
            if ( $holder === null ) {
                $this->db->query( $this->db->prepare( "UPDATE `$table_name` SET original_hash = %s WHERE id = %d AND original_hash IS NULL", $stored_hash, (int) $variants[ $identity ] ) );
                $this->fail_on_db_error( sprintf( 'rehashing a stored variant of a duplicate string in %s', $table_name ) );
            }
        }

        if ( ! empty( $moves ) ) {
            $report = sprintf( '%1$s rows %2$s', $table_name, implode( ', ', array_map( 'intval', $variants ) ) );
            error_log( sprintf( 'TranslatePress: the dictionary optimization kept separate strings that the database connection reads back as the same text (%s). Each keeps its translation and got the hash of its own stored text. Check that DB_CHARSET in wp-config.php can represent them (usually utf8mb4).', $report ) );
            $this->rehashed_variants[] = $report;
        }

        return $moves;
    }

    /**
     * Error for an MD5 collision: different strings, as the connection reads them, with the same hash.
     *
     * @param string $table_name Table name.
     * @param string $hash Shared original hash.
     * @param array  $ids Ids of rows holding the different originals.
     *
     * @return string
     */
    protected function get_collision_error( $table_name, $hash, $ids ) {
        return sprintf( 'Table %1$s holds different strings with the same original_hash %2$s (rows %3$s). This is an MD5 collision, which only happens with text crafted for it. Nothing was changed. Delete the row that should not be there, then retry.', $table_name, $hash, implode( ', ', array_map( 'intval', $ids ) ) );
    }

    /**
     * Error for stored variants that cannot be told apart, neither as the connection reads them nor by their stored text.
     *
     * @param string $table_name Table name.
     * @param string $hash Shared original hash.
     * @param array  $ids Ids of rows holding the variants.
     *
     * @return string
     */
    protected function get_unresolvable_variants_error( $table_name, $hash, $ids ) {
        return sprintf( 'Table %1$s holds strings stored differently that cannot be told apart (rows %2$s, original_hash %3$s): the database connection reads them back as the same text and their stored text converts to the same text too, which usually means invalid characters were stored. Nothing was changed. Check the character set of the table and DB_CHARSET in wp-config.php, or delete the rows that should not be there, then retry.', $table_name, implode( ', ', array_map( 'intval', $ids ) ), $hash );
    }

    /**
     * Load the duplicate rows of the given hashes, one group per hash.
     *
     * The stored original is compared through SHA1() so long translation blocks are not loaded in PHP. A hash with
     * several stored variants is resolved by resolve_hash_identities().
     *
     * @param string $table_name Table name.
     * @param array  $hashes Duplicate hashes.
     * @param string $columns Columns to select, must include id.
     *
     * @return array Groups of at least two rows, ordered by id.
     */
    protected function get_duplicate_groups( $table_name, $hashes, $columns ) {
        $placeholders = implode( ', ', array_fill( 0, count( $hashes ), '%s' ) );
        $rows         = $this->db->get_results(
            $this->db->prepare( "SELECT $columns, original_hash, SHA1(original) AS identity FROM `$table_name` WHERE original_hash IN ( $placeholders ) ORDER BY id", $hashes ),
            ARRAY_A
        );
        $this->fail_on_db_error( sprintf( 'selecting duplicate rows in %s', $table_name ) );

        $by_hash = array();
        foreach ( $rows as $row ) {
            $by_hash[ $row['original_hash'] ][ $row['identity'] ][] = $row;
        }

        $groups = array();
        foreach ( $by_hash as $hash => $identities ) {
            if ( count( $identities ) > 1 ) {
                $representatives = array();
                foreach ( $identities as $identity => $identity_rows ) {
                    $representatives[ $identity ] = (int) $identity_rows[0]['id'];
                }

                $identities = array_diff_key( $identities, array_flip( $this->resolve_hash_identities( $table_name, (string) $hash, $representatives ) ) );
            }

            $group = array();
            foreach ( $identities as $identity_rows ) {
                $group = array_merge( $group, $identity_rows );
            }

            if ( count( $group ) > 1 ) {
                usort( $group, function ( $a, $b ) {
                    return (int) $a['id'] <=> (int) $b['id'];
                } );
                $groups[] = $group;
            }
        }

        return $groups;
    }

    /**
     * Add an index on original_id, so repointing does not scan and lock the whole dictionary table.
     *
     * Kept after the optimization: later merges (e.g. rows written by a downgraded plugin) repoint again.
     *
     * @param string $table_name Dictionary table name.
     *
     * @return bool Whether the index was added.
     */
    protected function add_original_id_index( $table_name ) {
        $index_name = $this->get_missing_original_id_index_name( $table_name );

        if ( $index_name === '' ) {
            return false;
        }

        // online (no table rebuild), unlike adding the original_hash column
        $this->alter_table( $table_name, array( "ADD INDEX `$index_name` (original_id)" ) );
        $this->fail_on_db_error( sprintf( 'adding the original_id index to %s', $table_name ) );

        return true;
    }

    /**
     * Return a free name for the original_id index, or '' when the table already has an index starting with original_id.
     *
     * @param string $table_name Dictionary table name.
     *
     * @return string
     */
    protected function get_missing_original_id_index_name( $table_name ) {
        $indexes = $this->db->get_results( $this->db->prepare( "SHOW INDEX FROM `$table_name` WHERE Seq_in_index = 1 AND Column_name = %s", 'original_id' ) );
        $this->fail_on_db_error( sprintf( 'checking the original_id index of %s', $table_name ) );

        if ( ! empty( $indexes ) ) {
            return '';
        }

        $index_name = 'original_id_lookup';
        for ( $suffix = 2; $this->trp_query->table_index_exists( $table_name, $index_name ); $suffix++ ) {
            if ( $suffix > 10 ) {
                throw new Exception( esc_html( sprintf( 'Could not find a free name for the original_id index of %s.', $table_name ) ) );
            }
            $index_name = 'original_id_lookup_' . $suffix;
        }

        return $index_name;
    }

    /**
     * Run an ALTER TABLE that waits at most DDL_LOCK_WAIT_TIMEOUT seconds for the table's metadata lock.
     *
     * An ALTER waiting for that lock (e.g. behind a long-running query) blocks every new query on the table, reads
     * included, for as long as it waits (lock_wait_timeout defaults to a year). Giving up quickly fails the step with a
     * lock wait timeout, which execute() retries. The ALTER itself is not limited by this timeout.
     *
     * @param string $table_name Table name.
     * @param array  $changes ALTER TABLE clauses.
     *
     * @return void The outcome is in $wpdb->last_error.
     */
    protected function alter_table( $table_name, $changes ) {
        $previous_timeout = (int) $this->db->get_var( 'SELECT @@SESSION.lock_wait_timeout' );
        $this->db->query( 'SET SESSION lock_wait_timeout = ' . (int) self::DDL_LOCK_WAIT_TIMEOUT );

        $started = microtime( true );
        $this->db->query( "ALTER TABLE `$table_name` " . implode( ', ', $changes ) );
        $error = $this->db->last_error;

        // waiting for the lock at the start fails after about DDL_LOCK_WAIT_TIMEOUT seconds; failing later means the
        // ALTER ran (a table copy, for adding the column) and timed out waiting for the lock it needs to finish
        $this->alter_work_discarded = $error !== '' && ( microtime( true ) - $started ) > self::DDL_LOCK_WAIT_TIMEOUT + 2;

        if ( $previous_timeout > 0 ) {
            $this->db->query( 'SET SESSION lock_wait_timeout = ' . $previous_timeout );
        }
        $this->db->last_error = $error;
    }

    /**
     * Point original_id values from duplicate originals to their survivors.
     *
     * @param string $table_name Dictionary or original meta table name.
     * @param array  $survivor_of Surviving original id, keyed by duplicate original id.
     *
     * @return int Number of updated rows.
     */
    protected function repoint_original_ids( $table_name, $survivor_of ) {
        $case_rows = array();
        foreach ( $survivor_of as $duplicate_id => $survivor_id ) {
            $case_rows[] = 'WHEN ' . (int) $duplicate_id . ' THEN ' . (int) $survivor_id;
        }

        $duplicate_sql = implode( ',', array_map( 'intval', array_keys( $survivor_of ) ) );
        $this->db->query( "UPDATE `$table_name` SET original_id = CASE original_id " . implode( ' ', $case_rows ) . " END WHERE original_id IN ($duplicate_sql)" );
        $this->fail_on_db_error( sprintf( 'repointing original ids in %s', $table_name ) );

        return (int) $this->db->rows_affected;
    }

    /**
     * Repoint the original meta to the survivors, then delete the duplicate originals.
     *
     * @param string $originals_table Originals table name.
     * @param array  $survivor_of Surviving original id, keyed by duplicate original id.
     *
     * @return int Number of deleted originals.
     */
    protected function delete_duplicate_originals( $originals_table, $survivor_of ) {
        $meta_table = sanitize_text_field( $this->trp_query->get_table_name_for_original_meta() );

        if ( $this->trp_query->table_exists( $meta_table ) ) {
            $this->repoint_original_ids( $meta_table, $survivor_of );

            // the survivor may now have the same meta pair more than once
            $survivor_sql = implode( ',', array_unique( $survivor_of ) );
            $this->db->query(
                "DELETE newer FROM `$meta_table` AS newer
                INNER JOIN `$meta_table` AS older
                    ON older.original_id = newer.original_id AND older.meta_key = newer.meta_key AND older.meta_value = newer.meta_value AND older.meta_id < newer.meta_id
                WHERE newer.original_id IN ($survivor_sql)"
            );
            $this->fail_on_db_error( 'removing duplicate original meta' );
        }

        $this->db->query( "DELETE FROM `$originals_table` WHERE id IN (" . implode( ',', array_map( 'intval', array_keys( $survivor_of ) ) ) . ")" );
        $this->fail_on_db_error( 'deleting duplicate originals' );

        return (int) $this->db->rows_affected;
    }

    /**
     * Merge duplicate dictionary rows into the row holding the best translation.
     *
     * A duplicate is only deleted if its status and translation did not change since it was selected.
     *
     * @param string $table_name Dictionary table name.
     * @param array  $groups Groups of duplicate rows.
     *
     * @return int Number of deleted rows.
     */
    protected function merge_duplicate_dictionary_rows( $table_name, $groups ) {
        $delete_ids = array();

        foreach ( $groups as $group ) {
            $survivor = $this->choose_dictionary_survivor( $group );
            $changes  = array();

            $block_type = $this->get_strongest_block_type( $group );
            if ( (int) $survivor['block_type'] !== $block_type ) {
                $changes['block_type'] = $block_type;
            }

            if ( empty( $survivor['original_id'] ) ) {
                $original_ids = array_filter( wp_list_pluck( $group, 'original_id' ) );
                if ( ! empty( $original_ids ) ) {
                    $changes['original_id'] = (int) reset( $original_ids );
                }
            }

            if ( ! empty( $changes ) ) {
                $this->db->update( $table_name, $changes, array( 'id' => (int) $survivor['id'] ) );
                $this->fail_on_db_error( sprintf( 'merging duplicate rows in %s', $table_name ) );
            }

            foreach ( $group as $row ) {
                if ( (int) $row['id'] !== (int) $survivor['id'] ) {
                    $delete_ids[ ( $row['status'] === null ? 'NULL' : (int) $row['status'] ) . ':' . (int) $row['has_translation'] ][] = (int) $row['id'];
                }
            }
        }

        $removed = 0;
        foreach ( $delete_ids as $state => $ids ) {
            list( $status, $has_translation ) = explode( ':', $state );
            $status_sql      = ( $status === 'NULL' ) ? 'status IS NULL' : 'status = ' . (int) $status;
            $translation_sql = $has_translation ? "translated IS NOT NULL AND translated <> ''" : "( translated IS NULL OR translated = '' )";

            $this->db->query( "DELETE FROM `$table_name` WHERE id IN (" . implode( ',', $ids ) . ") AND $status_sql AND $translation_sql" );
            $this->fail_on_db_error( sprintf( 'deleting duplicate rows from %s', $table_name ) );
            $removed += (int) $this->db->rows_affected;
        }

        return $removed;
    }

    /**
     * Check a dictionary duplicate group too large to load, choose its survivor and merge into it, once.
     *
     * Same rules as merge_duplicate_dictionary_rows(): the best scored row survives and inherits the strongest block
     * type and a valid original_id. The following steps only delete the other rows (delete_large_dictionary_group_rows()),
     * so the whole group is not read again on every step.
     *
     * @param string $table_name Dictionary table name.
     * @param string $hash Original hash of the group.
     *
     * @return array Group state ('hash', 'survivor', 'score'), empty when no row is left.
     */
    protected function prepare_large_dictionary_group( $table_name, $hash ) {
        $identities = $this->get_hash_identities( $table_name, $hash );

        if ( count( $identities ) > 1 ) {
            $this->resolve_hash_identities( $table_name, $hash, wp_list_pluck( $identities, 'id', 'identity' ) );
        }

        $score_sql = $this->get_dictionary_row_score_sql();
        $survivor  = $this->db->get_row(
            $this->db->prepare( "SELECT id, block_type, original_id, $score_sql AS score FROM `$table_name` WHERE original_hash = %s ORDER BY score DESC, id LIMIT 1", $hash ),
            ARRAY_A
        );
        $this->fail_on_db_error( sprintf( 'selecting the surviving row of a large duplicate group in %s', $table_name ) );

        if ( empty( $survivor ) ) {
            return array();
        }

        $block_types = $this->db->get_col( $this->db->prepare( "SELECT DISTINCT block_type FROM `$table_name` WHERE original_hash = %s", $hash ) );
        $this->fail_on_db_error( sprintf( 'selecting block types of a large duplicate group in %s', $table_name ) );

        $changes    = array();
        $block_type = $this->get_strongest_block_type( array_map( function ( $block_type ) {
            return array( 'block_type' => $block_type );
        }, $block_types ) );

        if ( (int) $survivor['block_type'] !== $block_type ) {
            $changes['block_type'] = $block_type;
        }

        if ( empty( $survivor['original_id'] ) ) {
            $original_id = (int) $this->db->get_var( $this->db->prepare( "SELECT original_id FROM `$table_name` WHERE original_hash = %s AND original_id > 0 ORDER BY id LIMIT 1", $hash ) );
            $this->fail_on_db_error( sprintf( 'selecting an original id of a large duplicate group in %s', $table_name ) );

            if ( $original_id > 0 ) {
                $changes['original_id'] = $original_id;
            }
        }

        if ( ! empty( $changes ) ) {
            $this->db->update( $table_name, $changes, array( 'id' => (int) $survivor['id'] ) );
            $this->fail_on_db_error( sprintf( 'merging a large duplicate group in %s', $table_name ) );
        }

        return array(
            'hash'     => $hash,
            'survivor' => (int) $survivor['id'],
            'score'    => (int) $survivor['score'],
        );
    }

    /**
     * Delete the next rows of a large dictionary duplicate group, cost bounded by the batch size.
     *
     * Rows scored higher than the survivor (translated meanwhile) are kept; verification merges them. If the survivor
     * is gone (e.g. deleted from the editor), nothing is deleted and the group is prepared again.
     *
     * @param string $table_name Dictionary table name.
     * @param array  $group Group state from prepare_large_dictionary_group().
     *
     * @return array 'removed' rows and whether the group is 'done'.
     */
    protected function delete_large_dictionary_group_rows( $table_name, $group ) {
        $survivor_hash = $this->db->get_var( $this->db->prepare( "SELECT original_hash FROM `$table_name` WHERE id = %d", $group['survivor'] ) );
        $this->fail_on_db_error( sprintf( 'checking the surviving row of a large duplicate group in %s', $table_name ) );

        if ( $survivor_hash !== $group['hash'] ) {
            return array( 'removed' => 0, 'done' => true );
        }

        $score_sql = $this->get_dictionary_row_score_sql();
        $this->db->query(
            $this->db->prepare(
                "DELETE FROM `$table_name` WHERE original_hash = %s AND id <> %d AND $score_sql <= %d LIMIT %d",
                $group['hash'],
                $group['survivor'],
                $group['score'],
                self::GROUP_ROWS_BATCH_SIZE
            )
        );
        $this->fail_on_db_error( sprintf( 'deleting rows of a large duplicate group from %s', $table_name ) );
        $removed = (int) $this->db->rows_affected;

        return array( 'removed' => $removed, 'done' => $removed < self::GROUP_ROWS_BATCH_SIZE );
    }

    /**
     * Check an originals duplicate group too large to load and choose its survivor (lowest id), once.
     *
     * @param string $table_name Originals table name.
     * @param string $hash Original hash of the group.
     *
     * @return array Group state ('hash', 'survivor'), empty when no row is left.
     */
    protected function prepare_large_originals_group( $table_name, $hash ) {
        $identities = $this->get_hash_identities( $table_name, $hash );

        if ( count( $identities ) > 1 ) {
            $this->resolve_hash_identities( $table_name, $hash, wp_list_pluck( $identities, 'id', 'identity' ) );
        }

        $survivor_id = (int) $this->db->get_var( $this->db->prepare( "SELECT MIN(id) FROM `$table_name` WHERE original_hash = %s", $hash ) );
        $this->fail_on_db_error( sprintf( 'selecting the surviving original of a large duplicate group in %s', $table_name ) );

        return ( $survivor_id > 0 ) ? array( 'hash' => $hash, 'survivor' => $survivor_id ) : array();
    }

    /**
     * Return the next duplicates of a large originals group, mapped to its survivor, cost bounded by $limit.
     *
     * @param string $table_name Originals table name.
     * @param array  $group Group state from prepare_large_originals_group().
     * @param int    $limit Maximum number of duplicates.
     *
     * @return array Surviving original id, keyed by duplicate original id. Empty when the group is merged or its survivor is gone.
     */
    protected function get_large_originals_group_duplicates( $table_name, $group, $limit ) {
        $survivor_hash = $this->db->get_var( $this->db->prepare( "SELECT original_hash FROM `$table_name` WHERE id = %d", $group['survivor'] ) );
        $this->fail_on_db_error( sprintf( 'checking the surviving original of a large duplicate group in %s', $table_name ) );

        if ( $survivor_hash !== $group['hash'] ) {
            return array();
        }

        $duplicate_ids = $this->db->get_col( $this->db->prepare( "SELECT id FROM `$table_name` WHERE original_hash = %s AND id > %d ORDER BY id LIMIT %d", $group['hash'], $group['survivor'], $limit ) );
        $this->fail_on_db_error( sprintf( 'selecting duplicates of a large group in %s', $table_name ) );

        return array_fill_keys( array_map( 'intval', $duplicate_ids ), $group['survivor'] );
    }

    /**
     * SQL version of get_dictionary_row_score(), for groups too large to load.
     *
     * @return string
     */
    protected function get_dictionary_row_score_sql() {
        return sprintf(
            "( IF( translated IS NOT NULL AND translated <> '', 10, 0 ) + CASE status WHEN %d THEN 5 WHEN %d THEN 4 WHEN %d THEN 3 ELSE 0 END )",
            TRP_Query::HUMAN_REVIEWED,
            TRP_Query::MACHINE_TRANSLATED,
            TRP_Query::SIMILAR_TRANSLATED
        );
    }

    /**
     * Choose which duplicate dictionary row survives.
     *
     * @param array $rows Duplicate rows.
     *
     * @return array
     */
    protected function choose_dictionary_survivor( $rows ) {
        usort( $rows, function ( $a, $b ) {
            $a_score = $this->get_dictionary_row_score( $a );
            $b_score = $this->get_dictionary_row_score( $b );

            if ( $a_score !== $b_score ) {
                return ( $a_score > $b_score ) ? -1 : 1;
            }

            return (int) $a['id'] <=> (int) $b['id'];
        } );

        return $rows[0];
    }

    /**
     * Score dictionary rows for duplicate survivor selection.
     *
     * @param array $row Dictionary row.
     *
     * @return int
     */
    protected function get_dictionary_row_score( $row ) {
        $status = isset( $row['status'] ) ? (int) $row['status'] : TRP_Query::NOT_TRANSLATED;
        $score  = empty( $row['has_translation'] ) ? 0 : 10;

        if ( $status === TRP_Query::HUMAN_REVIEWED ) {
            $score += 5;
        } elseif ( $status === TRP_Query::MACHINE_TRANSLATED ) {
            $score += 4;
        } elseif ( $status === TRP_Query::SIMILAR_TRANSLATED ) {
            $score += 3;
        }

        return $score;
    }

    /**
     * Return the block type the merged row keeps: active block, then deprecated block, then regular string.
     *
     * @param array $rows Duplicate rows.
     *
     * @return int
     */
    protected function get_strongest_block_type( $rows ) {
        $block_types = array_map( 'intval', wp_list_pluck( $rows, 'block_type' ) );

        if ( in_array( TRP_Query::BLOCK_TYPE_ACTIVE, $block_types, true ) ) {
            return TRP_Query::BLOCK_TYPE_ACTIVE;
        }

        if ( in_array( TRP_Query::BLOCK_TYPE_DEPRECATED, $block_types, true ) ) {
            return TRP_Query::BLOCK_TYPE_DEPRECATED;
        }

        return TRP_Query::BLOCK_TYPE_REGULAR_STRING;
    }

    /**
     * Verify a table can receive the unique index, otherwise go back to the step that fixes it.
     *
     * @param array  $item Todo item.
     * @param string $table_name Table name.
     *
     * @return array
     */
    protected function verify_table( $item, $table_name ) {
        $item['verify_cycles']++;

        if ( $item['verify_cycles'] > 10 ) {
            return $this->error_result( $item, sprintf( 'Table %s kept receiving duplicate strings or strings without a hash during the optimization. Retry when the site is less busy.', $table_name ) );
        }

        $null_hash = $this->db->get_var( "SELECT 1 FROM `$table_name` WHERE original_hash IS NULL LIMIT 1" );
        $this->fail_on_db_error( sprintf( 'verifying original_hash values in %s', $table_name ) );

        if ( $null_hash !== null ) {
            $item                       = $this->set_step( $item, 'backfill' );
            $item['backfill_only_null'] = true;
            return $this->continue_result( $item, sprintf( __( 'Computing string hashes for %s...', 'translatepress-multilingual' ), $table_name ) );
        }

        $duplicate_hash = $this->db->get_var( "SELECT original_hash FROM `$table_name` GROUP BY original_hash HAVING COUNT(*) > 1 LIMIT 1" );
        $this->fail_on_db_error( sprintf( 'verifying duplicate strings in %s', $table_name ) );

        if ( $duplicate_hash !== null ) {
            return $this->continue_result( $this->set_step( $item, 'dedup' ), sprintf( __( 'Removing duplicate strings from %s...', 'translatepress-multilingual' ), $table_name ) );
        }

        return $this->continue_result( $this->set_step( $item, 'unique_index' ), sprintf( __( 'Adding the unique index to %s...', 'translatepress-multilingual' ), $table_name ) );
    }

    /**
     * Add the unique index and drop the temporary one.
     *
     * @param array  $item Todo item.
     * @param string $table_name Table name.
     * @param string $type 'originals' or 'dictionary'.
     *
     * @return array
     */
    protected function add_unique_index( $item, $table_name, $type ) {
        $changes = array();

        if ( ! $this->trp_query->table_index_exists( $table_name, 'original_hash_unique' ) ) {
            $changes[] = 'ADD UNIQUE INDEX original_hash_unique (original_hash)';
        }

        if ( $this->trp_query->table_index_exists( $table_name, 'original_hash_lookup' ) ) {
            $changes[] = 'DROP INDEX original_hash_lookup';
        }

        if ( ! empty( $changes ) ) {
            $this->alter_table( $table_name, $changes );

            // a busy table is retried by execute(), without counting as a failed attempt
            if ( preg_match( '/Lock wait timeout exceeded|Deadlock found/i', $this->db->last_error ) ) {
                $this->fail_on_db_error( sprintf( 'adding the unique index to %s', $table_name ) );
            }

            if ( $this->db->last_error !== '' ) {
                $error                = $this->db->last_error;
                $this->db->last_error = '';
                $item['unique_attempts']++;

                // usually a duplicate written by a concurrent request after verification
                if ( $item['unique_attempts'] <= 5 ) {
                    $item['verify_cycles'] = 0;
                    return $this->continue_result( $this->set_step( $item, 'verify' ), sprintf( __( 'Rechecking table %s...', 'translatepress-multilingual' ), $table_name ) );
                }

                return $this->error_result( $item, sprintf( 'Could not add the unique original_hash index to %1$s: %2$s', $table_name, $error ) );
            }
        }

        $this->trp_query->reset_original_hash_support( $table_name );

        if ( $type === 'originals' ) {
            $item = $this->start_phase( $item, 'dictionary_tables' );
        } else {
            $item['table_index']++;
            $item = $this->set_step( $item, 'prepare' );
        }

        return $this->continue_result( $item, sprintf( __( 'Finished table %s.', 'translatepress-multilingual' ), $table_name ) );
    }

    /**
     * Refuse to start when a table TranslatePress uses cannot be optimized.
     *
     * @return string Empty when the task can start, otherwise an actionable error.
     */
    public function validate_before_start() {
        $check = $this->check_ineligible_tables();

        return $check['error'];
    }

    /**
     * Find the tables the optimization cannot give an original_hash.
     *
     * A table TranslatePress uses must be repaired first, otherwise it would silently never be protected against
     * duplicates. Other tables matching the dictionary prefix (previous default language, manual copies) are skipped.
     *
     * @return array 'error' (empty when the task can run) and 'skipped' (problems keyed by table name).
     */
    protected function check_ineligible_tables() {
        // lowercase, as SHOW TABLES returns lowercase names when lower_case_table_names is set
        $live_tables     = array_map( 'strtolower', $this->trp_query->get_live_regular_strings_table_names() );
        $tables          = $this->trp_query->get_all_dictionary_table_names();
        $originals_table = sanitize_text_field( $this->trp_query->get_table_name_for_original_strings() );

        if ( $this->trp_query->table_exists( $originals_table, true ) ) {
            array_unshift( $tables, $originals_table );
        }

        $skipped = array();
        foreach ( $tables as $table_name ) {
            $problems = $this->trp_query->get_original_hash_table_problems( $table_name );

            if ( empty( $problems ) ) {
                continue;
            }

            if ( in_array( strtolower( $table_name ), $live_tables, true ) ) {
                return array(
                    'error'   => sprintf( 'Dictionary optimization cannot start because table %1$s cannot be optimized: %2$s. Repair the table schema and retry.', $table_name, implode( '; ', $problems ) ),
                    'skipped' => array(),
                );
            }

            $skipped[ $table_name ] = $problems;
        }

        return array(
            'error'   => '',
            'skipped' => $skipped,
        );
    }

    /**
     * Verify no table contains ids an id cursor cannot reach.
     *
     * @return string Empty when valid, otherwise an actionable error.
     */
    protected function validate_ids() {
        $tables = $this->get_dictionary_tables();

        if ( $this->get_originals_table() !== '' ) {
            array_unshift( $tables, $this->get_originals_table() );
        }

        foreach ( $tables as $table_name ) {
            $invalid_id = $this->db->get_var( "SELECT id FROM `$table_name` WHERE id <= 0 LIMIT 1" );

            if ( $this->db->last_error !== '' ) {
                return sprintf( 'Could not validate IDs in %1$s: %2$s', $table_name, $this->db->last_error );
            }

            if ( $invalid_id !== null ) {
                return sprintf( 'Dictionary optimization cannot start because table %s contains an id of zero or less. Repair the affected rows and retry.', $table_name );
            }
        }

        return '';
    }

    /**
     * Return the originals table, or an empty string when it is missing or cannot be optimized.
     *
     * @return string
     */
    protected function get_originals_table() {
        if ( $this->originals_table === null ) {
            $table_name            = sanitize_text_field( $this->trp_query->get_table_name_for_original_strings() );
            $this->originals_table = ( $this->trp_query->table_exists( $table_name, true ) && $this->trp_query->original_hash_table_is_eligible( $table_name ) ) ? $table_name : '';
        }

        return $this->originals_table;
    }

    /**
     * Return the dictionary tables that can be optimized, for every default language, in a stable order.
     *
     * @return array
     */
    protected function get_dictionary_tables() {
        if ( $this->dictionary_tables === null ) {
            $this->dictionary_tables = array_values( array_filter( $this->trp_query->get_all_dictionary_table_names(), array( $this->trp_query, 'original_hash_table_is_eligible' ) ) );
            sort( $this->dictionary_tables );
        }

        return $this->dictionary_tables;
    }

    /**
     * Return the dictionary tables that have an original_id column.
     *
     * @return array
     */
    protected function get_dictionary_tables_with_original_id() {
        return array_values( array_filter( $this->get_dictionary_tables(), function ( $table_name ) {
            return $this->trp_query->table_column_exists( $table_name, 'original_id' );
        } ) );
    }

    /**
     * Move to the first table of a phase.
     *
     * @param array  $item Todo item.
     * @param string $phase Phase name.
     *
     * @return array
     */
    protected function start_phase( $item, $phase ) {
        $item['phase']       = $phase;
        $item['table_index'] = 0;

        return $this->set_step( $item, 'prepare' );
    }

    /**
     * Move to a step and reset its cursors.
     *
     * @param array  $item Todo item.
     * @param string $step Step name.
     *
     * @return array
     */
    protected function set_step( $item, $step ) {
        $item['step']                = $step;
        $item['last_id']             = 0;
        $item['last_hash']           = '';
        $item['backfill_only_null']  = false;
        $item['originals_batch']     = array();
        $item['repoint_table_index'] = 0;
        $item['large_group']         = array();

        return $item;
    }

    /**
     * Abort the step if the last query failed.
     *
     * @param string $action Human-readable action.
     *
     * @return void
     * @throws Exception
     */
    protected function fail_on_db_error( $action ) {
        if ( $this->db->last_error !== '' ) {
            throw new Exception( esc_html( sprintf( 'Dictionary optimization failed while %1$s: %2$s', $action, $this->db->last_error ) ) );
        }
    }

    /**
     * Normalize item defaults.
     *
     * @param array $item Todo item.
     *
     * @return array
     */
    protected function normalize_item( $item ) {
        $defaults = $this->build_todo_list();

        return array_merge( $defaults[0], is_array( $item ) ? $item : array() );
    }

    /**
     * Return an in-progress execution result.
     *
     * @param array  $item Todo item.
     * @param string $message Progress message.
     * @param int    $affected_rows Affected row count.
     *
     * @return array
     */
    protected function continue_result( $item, $message, $affected_rows = 0 ) {
        return array(
            'status'        => 'not_completed',
            'affected_rows' => $affected_rows,
            'item'          => $item,
            'progress'      => array(
                'message' => $message,
            ),
        );
    }

    /**
     * Return a failed execution result.
     *
     * @param array  $item Todo item.
     * @param string $message Error message.
     *
     * @return array
     */
    protected function error_result( $item, $message ) {
        update_option( 'trp_updated_database_dictionary_tables_optimization', 'no', false );

        return array(
            'status'   => 'failed',
            'error'    => $message,
            'item'     => $item,
            'progress' => array(
                'message' => $message,
            ),
        );
    }
}
