<?php

if ( ! defined( 'ABSPATH' ) ) exit;

// Zip creation and extraction, entry-name validation, manifest and JSONL reading.
class TRP_Import_Export_Archive {

    const FORMAT_VERSION        = 1;
    const MANIFEST              = 'manifest.json';
    const SETTINGS              = 'settings.json';
    // For people who open the export; never read on import.
    const README                = 'README.txt';
    const FIXED_ENTRIES         = array( self::MANIFEST, self::SETTINGS, self::README, 'original-meta.jsonl', 'gettext-original-meta.jsonl', 'slugs.jsonl' );
    const JSON_DEPTH            = 16;
    const MAX_LINE_LENGTH       = 1048576;
    const MAX_JSON_SIZE         = 8388608;
    const MAX_BATCH_BYTES       = 4194304;
    const MAX_UNCOMPRESSED_SIZE = 2147483648;
    const MAX_ENTRIES           = 500;
    // Room for the folder entries and the __MACOSX copies of a zip packed on a Mac.
    const MAX_ZIP_ENTRIES       = 2000;
    // Contents may be at most this many times the zip's size, so a zip bomb stops early.
    const MAX_COMPRESSION_RATIO = 100;

    // A zip entry name made safe to show: valid UTF-8, no control characters, at most 120 characters.
    public static function display_name( $name ) {
        $name = preg_replace( '/[\x00-\x1F\x7F]/', '?', wp_check_invalid_utf8( (string) $name, true ) );
        return ( mb_strlen( $name ) > 120 ) ? mb_substr( $name, 0, 119 ) . '…' : $name;
    }

    // Code a web server could run or a browser could load; refused anywhere in the zip, also as an inner extension (x.php.txt).
    protected static function is_code_file( $name ) {
        $base = substr( $name, strrpos( '/' . $name, '/' ) );
        // Windows drops trailing dots and spaces, and a NUL or an NTFS stream (":") ends the name for some tools.
        $base = rtrim( strtok( $base . "\0", "\0:" ), " .~_\xA0\xC2\r\n\t" );
        if ( in_array( strtolower( $base ), array( '.htaccess', '.user.ini' ), true ) ) {
            return true;
        }
        return (bool) preg_match( '/\.(php\d*|phpt|phtml?|phar|pht|phps|inc|js|mjs|cjs|jsx|html?|xht|xhtml|shtml?|hta|svg)([^a-z0-9]|$)/i', $base );
    }

    // $files: the entry names a code_file, duplicate_file, encoding, json_file or damaged error is about.
    protected static function error( $kind, $files = array() ) {
        $files = (array) $files;
        if ( $kind === 'damaged' && $files ) {
            $kind = 'damaged_file';
        }
        $list  = implode( ', ', array_map( array( __CLASS__, 'display_name' ), array_slice( $files, 0, 5 ) ) ) . ( count( $files ) > 5 ? ', …' : '' );

        $messages = array(
            'code_file'      => sprintf(
                /* translators: %s is a list of file names inside a .zip file, e.g. index.php, script.js. */
                _n( 'The .zip file contains a file that isn\'t allowed: %s. Remove it and try again.', 'The .zip file contains files that aren\'t allowed: %s. Remove them and try again.', count( $files ), 'translatepress-multilingual' ),
                $list
            ),
            /* translators: %s is a file name inside a .zip file, e.g. dictionary/fr_FR.jsonl. */
            'duplicate_file' => sprintf( __( 'The .zip file contains %s more than once. Keep one copy and try again.', 'translatepress-multilingual' ), $list ),
            /* translators: %s is a file name inside a .zip file, e.g. dictionary/fr_FR.jsonl. */
            'encoding'       => sprintf( __( '%s can\'t be read. It must be UTF-8 text with one JSON object per line.', 'translatepress-multilingual' ), $list ),
            /* translators: %s is a file name inside a .zip file, e.g. settings.json. */
            'json_file'      => sprintf( __( '%s can\'t be read. It must be valid JSON.', 'translatepress-multilingual' ), $list ),
            'manifest'       => __( 'manifest.json can\'t be read. It must be valid JSON with a default_language.', 'translatepress-multilingual' ),
            'not_export'     => __( 'This isn\'t a TranslatePress export file.', 'translatepress-multilingual' ),
            'not_zip'        => __( 'This file can\'t be opened. It may be damaged or not a real .zip file.', 'translatepress-multilingual' ),
            'damaged'        => __( 'The .zip file is damaged, possibly while it was downloaded or uploaded. Export it again, or zip the files again if you edited them.', 'translatepress-multilingual' ),
            /* translators: %s is a file name inside a .zip file, e.g. dictionary/fr_FR.jsonl. */
            'damaged_file'   => sprintf( __( '%s is damaged in the .zip file, possibly while it was downloaded or uploaded. Export again, or zip the files again if you edited them.', 'translatepress-multilingual' ), $list ),
            'incomplete'     => __( 'A file of this import is no longer on the server, so the import can\'t go on. Upload the .zip file again.', 'translatepress-multilingual' ),
            'too_large'      => __( 'This file is too large to import.', 'translatepress-multilingual' ),
            /* translators: %s is a number, e.g. 2,000. */
            'too_many_files' => sprintf( __( 'The .zip file contains more than %s files. Remove the files that aren\'t part of the export and try again.', 'translatepress-multilingual' ), number_format_i18n( self::MAX_ZIP_ENTRIES ) ),
            'two_exports'    => __( 'The .zip file contains more than one export. Keep one and try again.', 'translatepress-multilingual' ),
            'encrypted'      => __( 'The .zip file is password-protected. Zip the files again without a password.', 'translatepress-multilingual' ),
            'upload'         => __( 'The uploaded file is no longer on the server. Please try again.', 'translatepress-multilingual' ),
            'unpack'         => __( 'The file couldn\'t be unpacked. Check that the server has free space and the uploads folder is writable.', 'translatepress-multilingual' ),
            'create'         => __( 'The export file could not be created. Check that the uploads folder is writable.', 'translatepress-multilingual' ),
        );
        return new WP_Error( 'trp_ie_' . $kind, $messages[ $kind ] );
    }

    // An eighth of max_allowed_packet (escaping can double a row, a batch can go one line over), capped at MAX_BATCH_BYTES.
    public static function get_max_batch_bytes() {
        global $wpdb;
        $packet = (int) $wpdb->get_var( 'SELECT @@max_allowed_packet' );
        return ( $packet > 0 ) ? min( self::MAX_BATCH_BYTES, max( 65536, (int) floor( $packet / 8 ) ) ) : 1048576;
    }

    protected function get_extraction_cap( $zip_path ) {
        $compressed = (int) @filesize( $zip_path );//phpcs:ignore
        return ( $compressed > 0 ) ? (int) min( self::MAX_UNCOMPRESSED_SIZE, $compressed * self::MAX_COMPRESSION_RATIO ) : self::MAX_UNCOMPRESSED_SIZE;
    }

    // Only the entry names the exporter produces.
    public static function is_allowed_entry_name( $name ) {
        $name = (string) $name;
        if ( $name === '' || strlen( $name ) > 255 ) {
            return false;
        }
        if ( strpos( $name, '..' ) !== false || strpos( $name, '\\' ) !== false || strpos( $name, "\0" ) !== false ) {
            return false;
        }
        if ( $name[0] === '/' || preg_match( '#^[A-Za-z]:#', $name ) ) {
            return false;
        }
        if ( in_array( $name, self::FIXED_ENTRIES, true ) ) {
            return true;
        }
        $code = self::get_language_from_entry_name( $name );
        return $code !== '' && trp_is_valid_language_code( $code );
    }

    // Empty string when the name is not a per-language file.
    public static function get_language_from_entry_name( $name ) {
        return preg_match( '#^(dictionary|gettext)/([A-Za-z0-9\-_]+)\.jsonl$#', (string) $name, $matches ) ? $matches[2] : '';
    }

    // Files that zip tools, operating systems and office programs add on their own; skipped wherever they are.
    protected static function is_system_file( $name ) {
        if ( preg_match( '#(^|/)(__MACOSX|\.git|\.svn|\.Spotlight-V100|\.fseventsd|\.Trashes)/#i', $name ) ) {
            return true;
        }
        $base = substr( $name, strrpos( '/' . $name, '/' ) );
        return strpos( $base, '._' ) === 0 || strpos( $base, '~$' ) === 0 || preg_match( '/^\.~lock\..*#$/', $base ) || $base === "Icon\r"
            || in_array( strtolower( $base ), array( '.ds_store', 'thumbs.db', 'desktop.ini' ), true );
    }

    // One separator style, without the "./" and "//" some zip tools write; ".." is left for the checks to refuse.
    protected static function normalize_entry_name( $name ) {
        $name = preg_replace( '#/{2,}#', '/', str_replace( '\\', '/', (string) $name ) );
        while ( strpos( $name, './' ) === 0 ) {
            $name = substr( $name, 2 );
        }
        return $name;
    }

    // The name below the export's folder, spelled as the exporter does (Dictionary/x.JSONL, MANIFEST.JSON); the language code keeps its case.
    protected static function to_export_name( $name, $prefix ) {
        if ( strncasecmp( $name, $prefix, strlen( $prefix ) ) !== 0 ) {
            return '';
        }
        $name = substr( $name, strlen( $prefix ) );
        if ( preg_match( '#^(dictionary|gettext)/([^/]+)\.jsonl$#i', $name, $matches ) ) {
            return strtolower( $matches[1] ) . '/' . $matches[2] . '.jsonl';
        }
        foreach ( self::FIXED_ENTRIES as $fixed ) {
            if ( strcasecmp( $name, $fixed ) === 0 ) {
                return $fixed;
            }
        }
        return $name;
    }

    // array( 'entries' => zip entry => export name, 'folder' => the export's folder or '' ); other files are ignored, code files refused.
    public function validate_zip( $zip_path ) {
        if ( ! file_exists( $zip_path ) ) {
            return self::error( 'upload' );
        }

        // Same cap as the extraction, so an archive that declares its bomb is turned away here.
        $max_size = $this->get_extraction_cap( $zip_path );
        $list     = array();
        if ( class_exists( 'ZipArchive' ) ) {
            $zip = new ZipArchive();
            if ( $zip->open( $zip_path ) !== true ) {
                return self::error( 'not_zip' );
            }
            if ( $zip->numFiles > self::MAX_ZIP_ENTRIES ) {
                $zip->close();
                return self::error( 'too_many_files' );
            }
            for ( $i = 0; $i < $zip->numFiles; $i++ ) {
                $stat = $zip->statIndex( $i );
                if ( ! is_array( $stat ) || ! isset( $stat['name'] ) ) {
                    $zip->close();
                    return self::error( 'damaged' );
                }
                // PclZip can't read encrypted entries either, but doesn't say so; there they fail the CRC check as damaged.
                if ( ! empty( $stat['encryption_method'] ) ) {
                    $zip->close();
                    return self::error( 'encrypted' );
                }
                $list[] = array( 'name' => (string) $stat['name'], 'size' => isset( $stat['size'] ) ? (int) $stat['size'] : 0, 'folder' => substr( $stat['name'], -1 ) === '/' );
            }
            $zip->close();
        } else {
            require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
            $archive = new PclZip( $zip_path );
            $content = $archive->listContent();
            if ( ! is_array( $content ) ) {
                return self::error( 'not_zip' );
            }
            if ( count( $content ) > self::MAX_ZIP_ENTRIES ) {
                return self::error( 'too_many_files' );
            }
            foreach ( $content as $item ) {
                $list[] = array( 'name' => isset( $item['filename'] ) ? (string) $item['filename'] : '', 'size' => isset( $item['size'] ) ? (int) $item['size'] : 0, 'folder' => ! empty( $item['folder'] ) );
            }
        }

        $files = array();
        $code  = array();
        foreach ( $list as $item ) {
            $name = self::normalize_entry_name( $item['name'] );
            // Checked first, so neither a folder flag, a trailing "/" on a file nor a system-file name hides a code file.
            if ( self::is_code_file( $item['size'] > 0 ? rtrim( $name, '/.' ) : $name ) ) {
                $code[] = $item['name'];
                continue;
            }
            // Folders have no content of their own; system files are not the person's.
            if ( $item['folder'] || $name === '' || substr( $name, -1 ) === '/' || self::is_system_file( $name ) ) {
                continue;
            }
            $files[] = array( 'raw' => $item['name'], 'name' => $name, 'size' => $item['size'] );
        }
        if ( $code ) {
            return self::error( 'code_file', $code );
        }

        // The export's folder: a manifest with data files next to it wins, then the one with the fewest folders above it.
        $candidates = array();
        foreach ( $files as $file ) {
            if ( preg_match( '#(^|/)' . preg_quote( self::MANIFEST, '#' ) . '$#i', $file['name'] ) ) {
                $folder = substr( $file['name'], 0, -strlen( self::MANIFEST ) );
                $data   = false;
                foreach ( $files as $other ) {
                    if ( preg_match( '#^(dictionary|gettext)/[^/]+\.jsonl$#i', (string) substr( $other['name'], strlen( $folder ) ) ) && strncasecmp( $other['name'], $folder, strlen( $folder ) ) === 0 ) {
                        $data = true;
                        break;
                    }
                }
                $candidates[ $folder ] = array( $data ? 0 : 1, substr_count( $folder, '/' ) );
            }
        }
        $prefix = null;
        if ( $candidates ) {
            asort( $candidates );
            $ranked = array_keys( $candidates );
            if ( count( $ranked ) > 1 && $candidates[ $ranked[0] ] === $candidates[ $ranked[1] ] ) {
                return self::error( 'two_exports' );
            }
            $prefix = (string) $ranked[0];
        }
        if ( $prefix === null ) {
            return self::error( 'not_export' );
        }

        $entries = array();
        $total   = 0;
        foreach ( $files as $file ) {
            $name = self::to_export_name( $file['name'], $prefix );
            if ( ! self::is_allowed_entry_name( $name ) ) {
                continue;
            }
            if ( in_array( $name, $entries, true ) ) {
                return self::error( 'duplicate_file', $file['name'] );
            }
            $total += $file['size'];
            if ( $total > $max_size ) {
                return self::error( 'too_large' );
            }
            $entries[ $file['raw'] ] = $name;
        }
        if ( count( $entries ) > self::MAX_ENTRIES ) {
            return self::error( 'too_large' );
        }
        return array( 'entries' => $entries, 'folder' => rtrim( $prefix, '/' ) );
    }

    // Extract the entries validate_zip() returned, each under its export name; on an error nothing is left behind.
    public function extract( $zip_path, $destination, $entries ) {
        $destination = trailingslashit( $destination );
        $result      = class_exists( 'ZipArchive' ) ? $this->extract_with_ziparchive( $zip_path, $destination, $entries ) : $this->extract_with_pclzip( $zip_path, $destination, $entries );
        if ( is_wp_error( $result ) ) {
            $this->delete_extracted_files( $destination, $entries );
        }
        return $result;
    }

    protected function extract_with_ziparchive( $zip_path, $destination, $entries ) {
        $max_size = $this->get_extraction_cap( $zip_path );
        $total    = 0;
        $zip      = new ZipArchive();
        if ( $zip->open( $zip_path ) !== true ) {
            return self::error( 'not_zip' );
        }
        foreach ( $entries as $raw => $name ) {
            $target = $this->prepare_target( $destination, $name );
            if ( is_wp_error( $target ) ) {
                $zip->close();
                return $target;
            }
            $stat   = $zip->statName( (string) $raw );
            $stream = $zip->getStream( (string) $raw );
            if ( ! is_array( $stat ) || ! is_resource( $stream ) ) {
                $zip->close();
                return self::error( 'damaged', $raw );
            }
            $out = fopen( $target, 'wb' );//phpcs:ignore
            if ( ! is_resource( $out ) ) {
                fclose( $stream );//phpcs:ignore
                $zip->close();
                return self::error( 'unpack' );
            }
            $error   = '';
            $written = 0;
            // libzip doesn't check the CRC of a stored entry, so a damaged one would read back without an error.
            $crc     = hash_init( 'crc32b' );
            while ( ! feof( $stream ) ) {
                // A CRC or inflate error ends the stream with false and a warning.
                $chunk = @fread( $stream, 262144 );//phpcs:ignore
                if ( $chunk === false ) {
                    $error = 'damaged';
                    break;
                }
                if ( $chunk === '' ) {
                    break;
                }
                // Only the bytes actually written count, not the declared sizes.
                $written += strlen( $chunk );
                if ( $total + $written > $max_size ) {
                    $error = 'too_large';
                    break;
                }
                if ( fwrite( $out, $chunk ) === false ) {//phpcs:ignore
                    $error = 'unpack';
                    break;
                }
                hash_update( $crc, $chunk );
            }
            fclose( $out );//phpcs:ignore
            fclose( $stream );//phpcs:ignore
            if ( $error === '' && ( $written !== (int) $stat['size'] || hash_final( $crc ) !== self::crc_hex( $stat['crc'] ) ) ) {
                $error = 'damaged';
            }
            if ( $error !== '' ) {
                $zip->close();
                return self::error( $error, $raw );
            }
            $total += $written;
        }
        $zip->close();
        return true;
    }

    // PclZip inflates an entry in memory, so a bomb can only be stopped on the declared sizes, before it runs.
    protected function extract_with_pclzip( $zip_path, $destination, $entries ) {
        require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
        $max_size = $this->get_extraction_cap( $zip_path );
        $archive  = new PclZip( $zip_path );
        $list     = $archive->listContent();
        if ( ! is_array( $list ) ) {
            return self::error( 'not_zip' );
        }
        $wanted   = array();
        $declared = 0;
        foreach ( $list as $item ) {
            $raw = isset( $item['filename'] ) ? (string) $item['filename'] : '';
            if ( empty( $item['folder'] ) && isset( $entries[ $raw ] ) && ! isset( $wanted[ $raw ] ) ) {
                $wanted[ $raw ] = array( (int) $item['index'], isset( $item['crc'] ) ? $item['crc'] : 0 );
                $declared      += isset( $item['size'] ) ? (int) $item['size'] : 0;
            }
        }
        if ( $declared > $max_size ) {
            return self::error( 'too_large' );
        }
        $total = 0;
        foreach ( $wanted as $raw => $item ) {
            $target = $this->prepare_target( $destination, $entries[ $raw ] );
            if ( is_wp_error( $target ) ) {
                return $target;
            }
            $result = $archive->extractByIndex( $item[0], PCLZIP_OPT_EXTRACT_AS_STRING );
            // PclZip doesn't check the CRC either.
            if ( ! is_array( $result ) || ! isset( $result[0]['content'] ) || ( isset( $result[0]['status'] ) && $result[0]['status'] !== 'ok' ) || hash( 'crc32b', $result[0]['content'] ) !== self::crc_hex( $item[1] ) ) {
                return self::error( 'damaged', $raw );
            }
            $total += strlen( $result[0]['content'] );
            if ( $total > $max_size ) {
                return self::error( 'too_large' );
            }
            if ( file_put_contents( $target, $result[0]['content'] ) === false ) {//phpcs:ignore
                return self::error( 'unpack' );
            }
        }
        return true;
    }

    // A zip's CRC-32 as hash( 'crc32b' ) writes it; the zip libraries give it as a signed or unsigned integer.
    protected static function crc_hex( $crc ) {
        return sprintf( '%08x', (int) $crc & 0xFFFFFFFF );
    }

    // The path an entry is written to, with its folder made and no link in its place.
    protected function prepare_target( $destination, $name ) {
        $target = $destination . $name;
        if ( ! self::is_allowed_entry_name( $name ) || ! wp_mkdir_p( dirname( $target ) ) ) {
            return self::error( 'unpack' );
        }
        if ( is_link( $target ) ) {
            @unlink( $target );//phpcs:ignore
        }
        return $target;
    }

    protected function delete_extracted_files( $destination, $entries ) {
        foreach ( $entries as $name ) {
            if ( self::is_allowed_entry_name( $name ) && is_file( $destination . $name ) ) {
                @unlink( $destination . $name );//phpcs:ignore
            }
        }
    }

    // $files: entry name => absolute path.
    // Creates the zip, or adds to the one that is there.
    public function add_to_zip( $zip_path, $files ) {
        if ( class_exists( 'ZipArchive' ) ) {
            $zip = new ZipArchive();
            if ( $zip->open( $zip_path, ZipArchive::CREATE ) !== true ) {
                return self::error( 'create' );
            }
            foreach ( $files as $entry_name => $path ) {
                $zip->addFile( $path, $entry_name );
                // Level 3 of 9: about a third of the default's time for a file about 13% larger.
                $zip->setCompressionName( $entry_name, ZipArchive::CM_DEFLATE, 3 );
            }
            return $zip->close() ? true : self::error( 'create' );
        }

        require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
        $archive = new PclZip( $zip_path );
        $list    = array();
        foreach ( $files as $entry_name => $path ) {
            $list[] = array( PCLZIP_ATT_FILE_NAME => $path, PCLZIP_ATT_FILE_NEW_FULL_NAME => $entry_name );
        }
        return ( $archive->add( $list ) === 0 ) ? self::error( 'create' ) : true;
    }

    public function read_manifest( $dir ) {
        $path = trailingslashit( $dir ) . self::MANIFEST;
        if ( ! file_exists( $path ) ) {
            return self::error( 'not_export' );
        }
        $manifest = $this->read_json_file( $path, 'manifest' );
        if ( is_wp_error( $manifest ) ) {
            return $manifest;
        }
        if ( empty( $manifest['default_language'] ) || ! is_string( $manifest['default_language'] ) || ! trp_is_valid_language_code( $manifest['default_language'] ) ) {
            return self::error( 'manifest' );
        }
        if ( ! isset( $manifest['files'] ) || ! is_array( $manifest['files'] ) ) {
            $manifest['files'] = array();
        }
        return $manifest;
    }

    // $invalid: the error kind for contents that aren't a JSON object.
    public function read_json_file( $path, $invalid = 'json_file' ) {
        $size = @filesize( $path );//phpcs:ignore
        if ( $size !== false && $size > self::MAX_JSON_SIZE ) {
            return self::error( 'too_large' );
        }
        $handle   = self::open_data_file( $path );
        $contents = $handle ? stream_get_contents( $handle ) : false;
        if ( $handle ) {
            fclose( $handle );//phpcs:ignore
        }
        $data = ( $contents === false ) ? null : json_decode( $contents, true, self::JSON_DEPTH );
        return is_array( $data ) ? $data : self::error( $invalid, basename( $path ) );
    }

    // Opened past a UTF-8 byte order mark, which Notepad and Excel write and JSON doesn't allow.
    public static function open_data_file( $path ) {
        $handle = @fopen( $path, 'rb' );//phpcs:ignore
        if ( ! is_resource( $handle ) ) {
            return false;
        }
        if ( fread( $handle, 3 ) !== "\xEF\xBB\xBF" ) {//phpcs:ignore
            rewind( $handle );
        }
        return $handle;
    }

    public static function encode_line( $row ) {
        return wp_json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    }

    // Non-blank lines of a JSONL file; an over-long line counts once, the reader rejects it.
    public static function count_lines( $path ) {
        $handle = self::open_data_file( $path );
        if ( ! $handle ) {
            return 0;
        }
        $count = 0;
        while ( ( $line = fgets( $handle, self::MAX_LINE_LENGTH ) ) !== false ) {//phpcs:ignore
            if ( ! self::line_is_complete( $line, $handle ) ) {
                $count++;
                self::skip_rest_of_line( $handle );
            } elseif ( trim( $line ) !== '' ) {
                $count++;
            }
        }
        fclose( $handle );//phpcs:ignore
        return $count;
    }

    // An error when none of the first lines decode: a file saved as UTF-16 or ANSI, or with curly quotes, whose rows would all be skipped.
    public function check_data_file( $path, $name ) {
        $handle = self::open_data_file( $path );
        if ( ! $handle ) {
            return true;
        }
        $head = (string) fread( $handle, 2 );//phpcs:ignore
        if ( $head === "\xFF\xFE" || $head === "\xFE\xFF" ) {
            fclose( $handle );//phpcs:ignore
            return self::error( 'encoding', $name );
        }
        fseek( $handle, -strlen( $head ), SEEK_CUR );
        $tried = 0;
        $valid = false;
        while ( $tried < 20 && ( $line = fgets( $handle, self::MAX_LINE_LENGTH ) ) !== false ) {//phpcs:ignore
            if ( ! self::line_is_complete( $line, $handle ) ) {
                $tried++;
                self::skip_rest_of_line( $handle );
                continue;
            }
            $line = trim( $line );
            if ( $line === '' ) {
                continue;
            }
            $tried++;
            if ( is_array( json_decode( $line, true, self::JSON_DEPTH ) ) ) {
                $valid = true;
                break;
            }
        }
        fclose( $handle );//phpcs:ignore
        return ( $tried > 0 && ! $valid ) ? self::error( 'encoding', $name ) : true;
    }

    // False when fgets() returned only the head of an over-long line.
    protected static function line_is_complete( $line, $handle ) {
        return ( substr( $line, -1 ) === "\n" || feof( $handle ) );
    }

    protected static function skip_rest_of_line( $handle ) {
        while ( ( $chunk = fgets( $handle, self::MAX_LINE_LENGTH ) ) !== false ) {//phpcs:ignore
            if ( self::line_is_complete( $chunk, $handle ) ) {
                return;
            }
        }
    }

    // Up to $max_rows decoded rows from a byte offset; stops after $max_bytes, but always reads at least one line.
    public function read_jsonl( $path, $offset, $max_rows, $max_bytes ) {
        if ( ! file_exists( $path ) ) {
            return self::error( 'incomplete' );
        }
        $handle = ( $offset > 0 ) ? fopen( $path, 'rb' ) : self::open_data_file( $path );//phpcs:ignore
        if ( ! is_resource( $handle ) || ( $offset > 0 && fseek( $handle, $offset ) !== 0 ) ) {
            if ( is_resource( $handle ) ) {
                fclose( $handle );//phpcs:ignore
            }
            return self::error( 'incomplete' );
        }

        $rows    = array();
        $read    = 0;
        $invalid = 0;
        $bytes   = 0;
        while ( $read < $max_rows && $bytes < $max_bytes && ( $line = fgets( $handle, self::MAX_LINE_LENGTH ) ) !== false ) {//phpcs:ignore
            $bytes += strlen( $line );
            if ( ! self::line_is_complete( $line, $handle ) ) {
                $read++;
                $invalid++;
                self::skip_rest_of_line( $handle );
                continue;
            }
            $line = trim( $line );
            if ( $line === '' ) {
                continue;
            }
            $read++;
            $decoded = json_decode( $line, true, self::JSON_DEPTH );
            if ( is_array( $decoded ) ) {
                $rows[] = $decoded;
            } else {
                $invalid++;
            }
        }
        $new_offset = ftell( $handle );
        $eof        = feof( $handle );
        fclose( $handle );//phpcs:ignore

        return array(
            'rows'    => $rows,
            'offset'  => ( $new_offset === false ) ? $offset : (int) $new_offset,
            'eof'     => $eof,
            'read'    => $read,
            'invalid' => $invalid,
        );
    }
}
