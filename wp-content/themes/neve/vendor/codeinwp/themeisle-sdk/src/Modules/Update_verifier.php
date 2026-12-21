<?php
/**
 * The signed-update verifier class for ThemeIsle SDK.
 *
 * Verifies update packages of opted-in premium products against the
 * ThemeIsle release catalog before any installed file changes: the package
 * is downloaded by the SDK, its SHA-256 digest and byte size are checked
 * against the immutable catalog record of the exact offered version, and
 * the update is aborted with a WP_Error on any mismatch.
 *
 * @package     ThemeIsleSDK
 * @subpackage  Modules
 * @copyright   Copyright (c) 2026, Marius Cristea
 * @license     http://opensource.org/licenses/gpl-3.0.php GNU Public License
 * @since       3.4.0
 */

namespace ThemeisleSDK\Modules;

use ThemeisleSDK\Common\Abstract_Module;
use ThemeisleSDK\Loader;
use ThemeisleSDK\Product;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signed-update verifier module for ThemeIsle SDK.
 *
 * Runs on `upgrader_pre_download` and only acts on upgrades of its own
 * product — identified from the upgrader's `$hook_extra`, with the update
 * transient's package URL as fallback when the context names nothing:
 * every other package passes through untouched. Verification failures return a
 * WP_Error, which aborts only the affected item in every update surface
 * (single, bulk, auto-update/cron, WP-CLI) without dying or printing.
 */
class Update_Verifier extends Abstract_Module {

	/**
	 * DER-encoded ECDSA P-256 signature over a SHA-256 digest (not JOSE
	 * ES256, which is raw r||s). The label the catalog stores with every
	 * signature entry.
	 */
	const ALG_ECDSA_P256 = 'ecdsa-p256-sha256';

	/**
	 * ML-DSA-65 (FIPS 204) signature over the exact signed bytes, pure mode
	 * with an empty context. Verifiable where PHP's OpenSSL is 3.5 or later;
	 * the bundled known-answer vector decides, per site.
	 */
	const ALG_ML_DSA_65 = 'ml-dsa-65';

	/**
	 * Algorithms every signed release must carry a valid signature for,
	 * whatever this site can verify. Site capability only ever ADDS
	 * algorithms on top of these (see required_algs()), so a host that can
	 * verify nothing fails closed instead of requiring nothing.
	 */
	const MANDATORY_ALGS = [ self::ALG_ECDSA_P256 ];

	/**
	 * Bundled trusted public keys, by key id: algorithm, role and PEM.
	 *
	 * `release-2026a` (ECDSA P-256) and `release-pq-2026a` (ML-DSA-65) are
	 * the active KMS release-signing keys; every signed release carries both.
	 * `recovery-2026` and `recovery-pq-2026` (ML-DSA-65) are the offline
	 * recovery keys: role `recovery` never satisfies an ordinary release
	 * check, they only sign key-revocation / transition statements.
	 */
	const TRUSTED_KEYS = [
		'release-2026a'    => [
			'alg'  => self::ALG_ECDSA_P256,
			'role' => 'release',
			'pem'  => '-----BEGIN PUBLIC KEY-----
MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEXd8TJJKo3OR9Uyg1u+arigQIQUnU
NQ+h7QZkbLqHd2IRi6auTj3qi17riJspDV4EGadaqwwD+UcKTfi2dQ28EQ==
-----END PUBLIC KEY-----',
		],
		'release-pq-2026a' => [
			'alg'  => self::ALG_ML_DSA_65,
			'role' => 'release',
			'pem'  => '-----BEGIN PUBLIC KEY-----
MIIHsjALBglghkgBZQMEAxIDggehACk22yotFPz7s6KTgaF2m8rh97s9hRK11omk
XV+dOFfLKq6gEpRUKZ2BSGpQ2tgL0RYZ07nO79GazO6fmh2j672QWZ4arLvs8IzC
2oa2PrikyiMyCJ7tUAjRl403DqVRnfLQzrV3zgZotr+RIn3V4bwWYmYzO05wyHZS
MPUaj75cFTVlpQE7H/GAWsZ31pKei/3RjwjrG5fgEjuK8i6BFyIhMZyoQ5nW/STC
2RuhbKKOmBi42O3g7FtRK6e2DvyaAy5GLr/jSySAkplCczBEVeosAJt/jLUFA+M1
ofLYlIFrb88Be+pNQqGQuvrMc3xkr9NUAXn4tTjZm8aEf9y1vvKUwXI2JHWQjkDb
4mmgb71IvlUHec9sJ7G5PCiomQ3YtDpNS0Yi9eT+QQ9wGU1P0k6y0ibPhqoWjrD0
dc7W2F1kXN8jg66PmC0sPd73U3OV6+sgJQTe6outlHG2FC8urEf0IEHpVSKmz4MM
3MBzA68XVilXRP6/oqnCHdTgtB/f/GRtRWLkgpc8GKEM/DshRarQOuWOpAND8p2L
Nifesf125DZdnjc5t1EKtgFIm0mcpBWlFSiPK7gmap6HzLutwTzp2H4+AQCQNq+j
V+Gy9iL34bbpOj+8mBix2A4R8t0FwbNdd285iy9ji7WiE4NHblrFF2FLn0xOavcK
T0aY4M+aJPUDRV4sJSiyNIkwCZKDRbHrgoUtDcNKYQvaRXALDRtETtYMCo3UigLi
jGWLgvC/jr2Znw8eZzQdWG2wd6MRoRqU1WlqR8UCFiYLlLOdyvuCRU9wqC9Tr1Lw
Ove4y8Np7P68j5xMJaAXMJD4PGYbFEMs7uxVDFKORdA7mz8mdhzMPNIGw8xgo1lZ
ehHvMGbAHQM+DglJd6vWYZ3N3JT6gFxvl6SaV/iwyGEhBGIG/oga1x8zAXqiMlPk
c+Aed6HqaqtuGHzj3sU1c3+AyWgdn2iEiwWONSGerPFSusv4fDxG6/DwGQb/Sj1C
K0rYX2Lrkq6g10zxwig6rBdXKJ1YZmvKRgza+40gi/u+K9BBLGgUDCadh/r3oA+p
P8yBw8j1gtQ2Bm1HEIVHo32upOzTIgM3vSJqHz1wMy25ZJeqyJBEldtb6PdVCYFH
MDM+CK9QFkLJQxUxGQtE1F9R4vhT9IIm6KOcWF8M9+yBO4LQauCCKwOkDE4ifEi6
Xoedcpy1xHFe5tLDdBUecALPzP6823HYsrgTWX1bx0wCyG5SGojQ0wmNAYnHWKmB
302s7jNfsioNDldZr9up8gpyr/owIbN07yTzDVquypAxfu/KD7G2V7hJ3jvFomxF
4j4psUIlG793M+inbItku2fsH73tFwgco5wMApjbqSIfEYja40QF7Vh/XhrsNkNe
OeOiIHezyl415hXvaK7XMI8zpPpdLcbnvctnAECgFKlofu+Q/NJCPTOpuAG8GSlF
cS2CopvAw5+RuBcapVgEwIcvlSFk1nV73+SPtyAXmf6aA1XAKSp8dBrf57aWWRrp
fDkwFnl6EUpsYRH319skV977Lsg5p2M7GMMnaKXh8SBEp7mh71waYZS4gqEt14m0
zA+ZO7CLjEnNl6QQzeaaC53dmJn11Qv7BvhysPEpjzyfCfuLM1CrK6FPbrvwk+wJ
HqSe4/Iu03VwJ9mpR7zclAmf/Z1oWzGHbhQ+OhOErzT67MerRR6Fh5Bwb7LOsRGZ
Cpp9UIbckL0JSNji1v+W6lOJBsBhA9aVlHU/9hjj8iPwPK8c8Vx3mufoET0hqoIH
aon6Tou1BxobCfF65cI3ZEvMVZnvSW40a8CbqzcD/lS8msISzD838x5Odc+CPo0V
sHI3iNKoFbiUvrKSdEkTrAmLjITypMgv4iQEiSAzHRd4UX+yHhMRZ/3K5p6qK182
d/qr+Gya4SMSK6ayHwCHJN7GOM1pqG6yy6F2JYgONgL7hQ/SV92RNHwGzFoThKT0
UI/S0xg+Q8lAUIb29QyO9vjHrwHBsoPfE+uL17SQXnRg9VkVqqZW+wYZ2NOQrWG5
9JoFYrFSt9y7WYui458lRemXq/pdXM36BeMaDtLoAjF6BJ408ehOs3/GWeRwyMKc
MTuPQMuSTu7xdwtWS9yqOqkL3A/9+CV/Qb6NSkcIQFL+yvQqeUao4ep5QTKEpQ3H
G2m2QAtSU8NFa4OWfaKUQXBDRwbojMVMWh7v6JTOGbNd8X8HDDfnrk2pQ4OR5T34
/U02prDkhZRQwiNwPkAPCzQGY6iYpqY2nYjctT3IpIutLPkp/SoVg3VA6TIHEOwb
4bX3f4+O/LMI7yDz4z3yHejkSUlZCifV/14t0Ymw4ksitCNXCVC+VHGGoEqWLaUU
7s/YhHiuCbt2wYZgHsNlzOonQiP2kc36v11b0AlzNfE4zl9Xq3n+PhjIGUukcP47
OMNbi3YPv5dCPqicy0dMKCkWuJCUT2lIQKylYZR+QBKwFaGAIy2qsYEID85PHtDM
eF6OdF2pDlW1Yalkrwr5nwuANAlmrhjNjiafkJrCyNl1wgxgQVK3YWrlVLHGPx2/
EMoBwfYs7KB98UVFpGXExitrvm8hadRrlG2WHMmnNncNNLZiSG9BfHOE6EcfMSjb
b68lvCr8
-----END PUBLIC KEY-----',
		],
		'recovery-2026'    => [
			'alg'  => self::ALG_ECDSA_P256,
			'role' => 'recovery',
			'pem'  => '-----BEGIN PUBLIC KEY-----
MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEe5Gqu2RC16jGr6G9VzYAKmPXTXDN
BjHUh9rAgQIlYrsa/3oOFVzUoLhhObswXUmtxTdtJIk0YWg8tbVOZ1GJ0g==
-----END PUBLIC KEY-----',
		],
		'recovery-pq-2026' => [
			'alg'  => self::ALG_ML_DSA_65,
			'role' => 'recovery',
			'pem'  => '-----BEGIN PUBLIC KEY-----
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
sFeeOUDx
-----END PUBLIC KEY-----',
		],
	];

	/**
	 * Known-answer vectors proving this site can verify an algorithm beyond
	 * the mandatory ones: alg => [pem, message, sig (base64)]. Only sites
	 * where a vector verifies require that algorithm. The ML-DSA-65 vector
	 * was signed by a throwaway key whose private half was destroyed.
	 */
	const SELF_TEST_VECTORS = [
		self::ALG_ML_DSA_65 => [
			'pem'     => '-----BEGIN PUBLIC KEY-----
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
vghVoiv8
-----END PUBLIC KEY-----',
			'message' => 'ThemeIsle SDK ML-DSA-65 known-answer self-test',
			'sig'     => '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',
		],
	];

	/**
	 * Self-test results for this request, by class and algorithm.
	 *
	 * @var array<string, bool>
	 */
	protected static $capability_cache = [];

	/**
	 * Diagnostic event type sent through the crash-reporter pipeline.
	 */
	const EVENT_TYPE = 'update_verification_failed';

	/**
	 * Lifetime of a cached catalog record, in seconds. Records are
	 * immutable per product+version, the cache only spares the API on
	 * repeated attempts.
	 */
	const RECORD_CACHE_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Timeout of a catalog read, in seconds.
	 */
	const CATALOG_TIMEOUT = 10;

	/**
	 * Should we load this module for the product?
	 *
	 * Free wp.org products are never touched; premium products opt in with
	 * the `Signed Updates: yes` file header, overridable through the
	 * `{product_key}_enable_signed_updates` filter.
	 *
	 * @param Product $product Product to check.
	 *
	 * @return bool Should load?
	 */
	public function can_load( $product ) {
		if ( $product->is_wordpress_available() ) {
			return false;
		}

		/**
		 * Enable or disable signed-update verification for a premium product.
		 *
		 * @param bool $enabled Whether verification runs for this product. Defaults to the `Signed Updates: yes` file header.
		 */
		return (bool) apply_filters( $product->get_key() . '_enable_signed_updates', $product->requires_signed_updates() );
	}

	/**
	 * Bootstrap the module for a product.
	 *
	 * @param Product $product Product to load the module for.
	 *
	 * @return Update_Verifier Module instance.
	 */
	public function load( $product ) {
		$this->product = $product;

		add_filter( 'upgrader_pre_download', [ $this, 'verify_package' ], 10, 4 );

		return $this;
	}

	/**
	 * Verify a package of this product before the upgrader downloads it.
	 *
	 * The upgrade target is identified from `$hook_extra` when it names a
	 * plugin or theme (independent of the update transient, which another
	 * request can invalidate mid-update); the update transient's package
	 * URL is the fallback identification when `$hook_extra` names nothing.
	 *
	 * @param false|string|\WP_Error              $package_reply Whether to bail without returning the package. A path or WP_Error when an earlier hook already decided.
	 * @param string                              $package       Package URL.
	 * @param \WP_Upgrader                        $upgrader      Upgrader instance.
	 * @param array{plugin?:string,theme?:string} $hook_extra    Extra upgrade context: the plugin file or theme slug being upgraded, when known; other keys pass through unused.
	 *
	 * @return false|string|\WP_Error Verified local file path, WP_Error on failure, or the passthrough value.
	 */
	public function verify_package( $package_reply, $package, $upgrader, $hook_extra = [] ) {
		if ( is_wp_error( $package_reply ) && ! $package_reply->get_error_data( 'softfail-filename' ) ) {
			// An ordinary error from an earlier hook already aborts the item;
			// returning before any identification keeps the update transient
			// (and the licenser HTTP lookups behind it) untouched.
			return $package_reply;
		}

		$target = $this->update_target( $hook_extra );
		if ( 'other' === $target ) {
			return $package_reply;
		}

		$offered_version = ( is_string( $package ) && '' !== $package ) ? $this->get_offered_version( $package ) : null;
		if ( 'self' !== $target && null === $offered_version ) {
			return $package_reply;
		}

		if ( is_wp_error( $package_reply ) ) {
			// Core "pretends this error didn't happen" and installs the
			// soft-fail file (WP_Upgrader::run()), which would hand this
			// product unverified bytes: turn it into a hard failure, and
			// clean up the stranded download when it is a disposable temp
			// file (core would neither unpack nor delete it now).
			$softfail_file = $package_reply->get_error_data( 'softfail-filename' );

			return $this->fail( 'download_failed', 'an earlier download hook soft-failed; its package cannot install unverified', self::is_disposable_temp_file( $softfail_file ) ? $softfail_file : null, null === $offered_version ? 'unknown' : $offered_version, (string) $package );
		}
		if ( null === $offered_version ) {
			// The upgrade context names this product but its transient entry
			// is gone (invalidated mid-update) or offers a different package:
			// with no version to verify against, the update cannot proceed.
			return $this->fail( 'offer_missing', 'the update offer no longer matches the update transient; retry the update', null, 'unknown', (string) $package );
		}

		$installed   = $this->product->get_version();
		$is_rollback = false !== get_transient( $this->product->get_key() . '_warning_rollback' );
		if ( ! $is_rollback && version_compare( $offered_version, $installed, '<' ) ) {
			return $this->fail( 'downgrade_rejected', sprintf( 'offered %s is lower than installed %s', $offered_version, $installed ), null, $offered_version, $package );
		}

		$record = $this->get_catalog_record( $offered_version, false );
		if ( is_wp_error( $record ) ) {
			return $this->fail( $record->get_error_code(), $record->get_error_message(), null, $offered_version, $package );
		}

		if ( is_string( $package_reply ) && '' !== $package_reply ) {
			// An earlier hook (a caching or delivery plugin) already supplied
			// a local file for this product. Verify a private copy and hand
			// core that copy: the original could be swapped between the check
			// and the unpack, and core deletes the path it is handed, which
			// is not ours to sacrifice.
			$file = $this->copy_to_private_file( $package_reply );
			if ( is_wp_error( $file ) ) {
				return $this->fail( 'download_failed', $file->get_error_message(), null, $offered_version, $package );
			}

			return $this->conclude( $file, $record, $offered_version, $package );
		}
		if ( false !== $package_reply ) {
			return $package_reply;
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = download_url( $package );
		if ( is_wp_error( $file ) ) {
			return $this->fail( 'download_failed', $file->get_error_message(), null, $offered_version, $package );
		}

		return $this->conclude( $file, $record, $offered_version, $package );
	}

	/**
	 * Final verification step over an SDK-owned local file: verify it
	 * against the record (one uncached refresh allowed on a digest
	 * mismatch, since a stale cached record cannot clear a genuinely
	 * tampered file), then enforce the signed manifest, and either return
	 * the file or fail deleting it.
	 *
	 * @param string $file            SDK-owned local package path.
	 * @param array  $record          Catalog record.
	 * @param string $offered_version Version the update transient offers.
	 * @param string $package         Package URL.
	 *
	 * @return string|\WP_Error The verified file, or the error aborting the item.
	 */
	private function conclude( $file, $record, $offered_version, $package ) {
		$failure = $this->verify_against_record( $file, $record, $offered_version );
		if ( null !== $failure && 'digest_mismatch' === $failure['reason'] ) {
			$fresh = $this->get_catalog_record( $offered_version, true );
			if ( ! is_wp_error( $fresh ) ) {
				$record  = $fresh;
				$failure = $this->verify_against_record( $file, $record, $offered_version );
			}
		}
		if ( null === $failure ) {
			$failure = $this->verify_record_manifest( $record, $offered_version );
		}
		if ( null !== $failure ) {
			return $this->fail( $failure['reason'], $failure['detail'], $file, $offered_version, $package );
		}

		return $file;
	}

	/**
	 * Classify the upgrade target `$hook_extra` names.
	 *
	 * @param array $hook_extra Extra upgrade context.
	 *
	 * @return string `self` when it names this product, `other` when it names a different plugin or theme, `unknown` when it names nothing.
	 */
	private function update_target( $hook_extra ) {
		if ( empty( $hook_extra ) || ! is_array( $hook_extra ) ) {
			return 'unknown';
		}
		if ( ! empty( $hook_extra['plugin'] ) ) {
			return ( $this->product->is_plugin() && in_array( (string) $hook_extra['plugin'], $this->transient_keys(), true ) ) ? 'self' : 'other';
		}
		if ( ! empty( $hook_extra['theme'] ) ) {
			return ( $this->product->is_theme() && in_array( (string) $hook_extra['theme'], $this->transient_keys(), true ) ) ? 'self' : 'other';
		}

		return 'unknown';
	}

	/**
	 * The update-transient keys this product can appear under. Target
	 * detection and offer lookup share this list, so a new identifier
	 * cannot make them disagree.
	 *
	 * @return string[] Transient response keys.
	 */
	private function transient_keys() {
		if ( $this->product->is_plugin() ) {
			return array_unique(
				[
					plugin_basename( $this->product->get_basefile() ),
					$this->product->get_slug() . '/' . $this->product->get_file(),
				]
			);
		}

		return [
			$this->product->get_slug(),
			$this->product->get_slug() . '/style.css',
		];
	}

	/**
	 * Copy a file supplied by an earlier hook into an SDK-owned temp file,
	 * owner-readable only, so the copy never widens access to a premium
	 * package on hosts with a shared temp directory.
	 *
	 * @param string $source Supplied local file.
	 *
	 * @return string|\WP_Error The private copy's path.
	 */
	private function copy_to_private_file( $source ) {
		// PHP's tempnam() creates the file atomically with 0600, so the
		// copy is owner-only from its first byte (wp_tempnam() would leave
		// it at the umask default until a chmod).
		$copy = tempnam( get_temp_dir(), 'ti-sdk-pkg-' ); //phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_tempnam -- Already rooted in get_temp_dir(); wp_tempnam() cannot create the file owner-only.
		if ( false === $copy ) {
			return new \WP_Error( 'copy_failed', 'no temporary file could be created to verify the package supplied by an earlier download hook' );
		}
		// The source can vanish between the earlier hook and here, which is an ordinary failure, not a warning.
		if ( ! @copy( $source, $copy ) ) { //phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Generic.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $copy );

			return new \WP_Error( 'copy_failed', 'the package supplied by an earlier download hook could not be copied for verification' );
		}

		return $copy;
	}

	/**
	 * Is a path a file inside the temp directory, safe to delete as a
	 * stranded download? Guards against error data pointing anywhere else.
	 *
	 * @param mixed $path Path to check.
	 *
	 * @return bool Whether the path may be deleted.
	 */
	private static function is_disposable_temp_file( $path ) {
		if ( ! is_string( $path ) || '' === $path || ! is_file( $path ) ) {
			return false;
		}
		$temp_dir = realpath( get_temp_dir() );
		$real     = realpath( $path );

		return false !== $temp_dir && false !== $real && 0 === strpos( $real, rtrim( $temp_dir, '/\\' ) . DIRECTORY_SEPARATOR );
	}

	/**
	 * Enforce the signed manifest of a record: the version's signature
	 * list must satisfy the per-algorithm release-key policy
	 * (check_signatures()) over the exact manifest bytes, and the signed
	 * manifest must name this product, this version and the record's
	 * digest. The record is not signed, so its own product and version
	 * prove nothing: without the manifest's, a signed release of another
	 * product or version would verify under any label.
	 *
	 * Backfilled `historical_unsigned` records attest the digest only and
	 * carry no signature to enforce. That flag is unsigned too, so it is
	 * honoured only below the installed version, which the downgrade check
	 * lets through for the Rollback flow alone: an upgrade always needs a
	 * signed manifest.
	 *
	 * @param array  $record  Catalog record the file already verified against.
	 * @param string $version Version being verified.
	 *
	 * @return array{reason: string, detail: string}|null Failure, or null when the manifest verifies.
	 */
	private function verify_record_manifest( $record, $version ) {
		if ( ! empty( $record['historical_unsigned'] ) ) {
			if ( version_compare( $version, $this->product->get_version(), '<' ) ) {
				return null;
			}

			return [
				'reason' => 'unsigned_upgrade',
				'detail' => 'an unsigned historical record cannot authorise an upgrade',
			];
		}

		$manifest = $this->fetch_catalog_file( $version, 'manifest' );
		if ( is_wp_error( $manifest ) ) {
			return [
				'reason' => $manifest->get_error_code(),
				'detail' => $manifest->get_error_message(),
			];
		}
		$list = $this->fetch_catalog_file( $version, 'signatures' );
		if ( is_wp_error( $list ) ) {
			return [
				'reason' => $list->get_error_code(),
				'detail' => $list->get_error_message(),
			];
		}
		$decoded = json_decode( $list, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['signatures'] ) || ! is_array( $decoded['signatures'] ) ) {
			return [
				'reason' => 'catalog_unreachable',
				'detail' => 'release catalog returned a malformed signature list',
			];
		}

		$failure = static::check_signatures( $manifest, $decoded['signatures'] );
		if ( null !== $failure ) {
			return $failure;
		}

		$data = json_decode( $manifest, true );
		if ( ! is_array( $data ) || empty( $data['zip_sha256'] ) ) {
			return [
				'reason' => 'bad_signature',
				'detail' => 'signed manifest carries no artifact digest',
			];
		}
		// The release tooling writes the slug under `plugin` or `theme`, by
		// product type. Strict comparisons: a missing or non-string field
		// never matches.
		$named_product = isset( $data['plugin'] ) ? $data['plugin'] : ( isset( $data['theme'] ) ? $data['theme'] : null );
		$names_product = $this->product->get_slug() === $named_product;
		$names_version = isset( $data['version'] ) && $version === $data['version'];
		if ( ! $names_product || ! $names_version ) {
			return [
				'reason' => 'version_mismatch',
				'detail' => 'signed manifest is for another product or version',
			];
		}
		if ( ! hash_equals( strtolower( (string) $data['zip_sha256'] ), strtolower( (string) $record['artifact']['sha256'] ) ) ) {
			return [
				'reason' => 'digest_mismatch',
				'detail' => 'signed manifest digest does not match the catalog record',
			];
		}

		return null;
	}

	/**
	 * Fetch a catalog file of this product at a version: the signed
	 * manifest bytes, or the version's signature list.
	 *
	 * @param string $version Version to look up.
	 * @param string $file    `manifest` or `signatures`.
	 *
	 * @return string|\WP_Error Exact response bytes, or WP_Error with code `manifest_miss` / `catalog_unreachable`.
	 */
	private function fetch_catalog_file( $version, $file ) {
		$url      = sprintf( '%scatalog/%s/%s/%s', Product::API_URL, rawurlencode( $this->product->get_slug() ), rawurlencode( $version ), $file );
		$response = $this->catalog_get( $url );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'catalog_unreachable', 'release catalog is not reachable' );
		}

		$body = wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return new \WP_Error( 'catalog_unreachable', 'release catalog returned an empty file' );
		}
		$decoded = json_decode( $body, true );
		if ( is_array( $decoded ) && array_key_exists( 'found', $decoded ) && false === $decoded['found'] ) {
			return new \WP_Error( 'manifest_miss', sprintf( 'no published %s for version %s', $file, $version ) );
		}

		return $body;
	}

	/**
	 * Resolve the version this product's update transient entry offers for
	 * a package — including the temporary entry the SDK Rollback module
	 * injects. The entry both supplies the offered version and serves as
	 * the fallback product identification when `$hook_extra` names nothing.
	 *
	 * @param string $package Package URL.
	 *
	 * @return string|null Offered version, or null when no entry of this product offers this package.
	 */
	private function get_offered_version( $package ) {
		$transient = get_site_transient( $this->product->is_plugin() ? 'update_plugins' : 'update_themes' );
		if ( empty( $transient ) || ! is_object( $transient ) || empty( $transient->response ) ) {
			return null;
		}

		foreach ( $this->transient_keys() as $key ) {
			if ( ! isset( $transient->response[ $key ] ) ) {
				continue;
			}
			$entry = (array) $transient->response[ $key ];
			if ( isset( $entry['package'], $entry['new_version'] ) && (string) $entry['package'] === $package ) {
				return (string) $entry['new_version'];
			}
		}

		return null;
	}

	/**
	 * Read the immutable catalog record of this product at a version.
	 *
	 * @param string $version       Version to look up.
	 * @param bool   $force_refresh Bypass and replace the cached record.
	 *
	 * @return array|\WP_Error Decoded record, or WP_Error with code `catalog_miss` / `catalog_unreachable`.
	 */
	private function get_catalog_record( $version, $force_refresh ) {
		$cache_key = 'ti_sdk_release_record_' . $this->product->get_key() . '_' . md5( $version );
		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$url      = sprintf( '%scatalog/%s/%s', Product::API_URL, rawurlencode( $this->product->get_slug() ), rawurlencode( $version ) );
		$response = $this->catalog_get( $url );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'catalog_unreachable', 'release catalog is not reachable' );
		}

		$record = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $record ) && array_key_exists( 'found', $record ) && false === $record['found'] ) {
			return new \WP_Error( 'catalog_miss', sprintf( 'no catalog record for version %s', $version ) );
		}
		if ( ! is_array( $record ) || ! isset( $record['schema'], $record['product'], $record['version'] ) || ! isset( $record['artifact']['sha256'], $record['artifact']['bytes'] ) ) {
			return new \WP_Error( 'catalog_unreachable', 'release catalog returned a malformed record' );
		}

		set_transient( $cache_key, $record, self::RECORD_CACHE_TTL );

		return $record;
	}

	/**
	 * Catalog HTTP read with the request args this verifier needs.
	 *
	 * The shared safe_get() drops request args on VIP platforms, whose
	 * helper then applies a 1-second timeout and could reject a slow but
	 * valid catalog read as unreachable; forward them instead (VIP caps
	 * the timeout at 5 seconds). The catalog is this verifier's trust
	 * root, so TLS is always verified: the themeisle_sdk_update_sslverify
	 * kill switch deliberately does not apply here, since a forged record
	 * or manifest would defeat every other check.
	 *
	 * @param string $url Catalog URL.
	 *
	 * @return array|\WP_Error Response or error.
	 */
	private function catalog_get( $url ) {
		$args = [
			'timeout'   => self::CATALOG_TIMEOUT, //phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
			'sslverify' => true,
		];

		return function_exists( 'vip_safe_wp_remote_get' )
			? vip_safe_wp_remote_get( $url, false, 3, 5, 20, $args )
			: wp_remote_get( $url, $args ); //phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get -- Args must reach the request; the VIP helper is used when present.
	}

	/**
	 * Compare a downloaded file against a catalog record.
	 *
	 * @param string $file             Local package path.
	 * @param array  $record           Catalog record.
	 * @param string $expected_version Version the update transient offers.
	 *
	 * @return array{reason: string, detail: string}|null Failure, or null when the file verifies.
	 */
	private function verify_against_record( $file, $record, $expected_version ) {
		if ( (string) $record['product'] !== $this->product->get_slug() ) {
			return [
				'reason' => 'version_mismatch',
				'detail' => sprintf( 'record is for product %s, expected %s', $record['product'], $this->product->get_slug() ),
			];
		}
		if ( (string) $record['version'] !== (string) $expected_version ) {
			return [
				'reason' => 'version_mismatch',
				'detail' => sprintf( 'record is for version %s, offered %s', $record['version'], $expected_version ),
			];
		}

		$size = file_exists( $file ) ? filesize( $file ) : false;
		if ( false === $size || (int) $record['artifact']['bytes'] !== (int) $size ) {
			return [
				'reason' => 'size_mismatch',
				'detail' => sprintf( 'package is %s bytes, record says %d', false === $size ? 'unreadable' : (int) $size, (int) $record['artifact']['bytes'] ),
			];
		}

		$digest = hash_file( 'sha256', $file );
		if ( false === $digest || ! hash_equals( strtolower( (string) $record['artifact']['sha256'] ), strtolower( $digest ) ) ) {
			return [
				'reason' => 'digest_mismatch',
				'detail' => 'package SHA-256 does not match the catalog record',
			];
		}

		return null;
	}

	/**
	 * Enforce the signature policy over a version's signature list.
	 *
	 * Every algorithm in required_algs() needs at least one entry that
	 * verifies under a bundled `release` key of that algorithm. Never "any
	 * one valid signature": an attacker able to forge one algorithm would
	 * otherwise strip the other's entry. Entries over anything but the
	 * manifest, or in algorithms this SDK does not require, are ignored.
	 *
	 * @param string $manifest Exact manifest bytes.
	 * @param array  $entries  Signature entries from the catalog.
	 *
	 * @return array{reason: string, detail: string}|null Failure, or null when every required algorithm verifies.
	 */
	protected static function check_signatures( $manifest, $entries ) {
		$keys = static::get_trusted_keys();
		foreach ( static::required_algs() as $alg ) {
			$saw_trusted   = false;
			$saw_untrusted = false;
			foreach ( $entries as $entry ) {
				if ( ! is_array( $entry ) || ! self::is_string_entry( $entry ) ) {
					continue;
				}
				if ( $alg !== $entry['alg'] || 'manifest' !== $entry['over'] ) {
					continue;
				}
				$key = isset( $keys[ $entry['key_id'] ] ) ? $keys[ $entry['key_id'] ] : null;
				if ( null === $key || 'release' !== $key['role'] || $alg !== $key['alg'] ) {
					$saw_untrusted = true;
					continue;
				}
				$saw_trusted = true;
				if ( static::verify_signature( $alg, $manifest, trim( $entry['sig'] ), $key['pem'] ) ) {
					continue 2;
				}
			}
			if ( $saw_trusted ) {
				return [
					'reason' => 'bad_signature',
					'detail' => sprintf( 'no %s manifest signature verifies under a trusted release key', $alg ),
				];
			}
			if ( $saw_untrusted ) {
				return [
					'reason' => 'unknown_key',
					'detail' => sprintf( 'the %s manifest signatures name keys this SDK does not trust for releases', $alg ),
				];
			}

			return [
				'reason' => 'signature_missing_alg',
				'detail' => sprintf( 'the release carries no %s manifest signature', $alg ),
			];
		}

		return null;
	}

	/**
	 * Whether a signature entry carries all four fields as strings. The
	 * list is remote input: an array or number where a string belongs must
	 * be skipped, not used as an array key or cast.
	 *
	 * @param array $entry Signature entry.
	 *
	 * @return bool Whether every field is a string.
	 */
	private static function is_string_entry( $entry ) {
		foreach ( [ 'key_id', 'alg', 'over', 'sig' ] as $field ) {
			if ( ! isset( $entry[ $field ] ) || ! is_string( $entry[ $field ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Algorithms a release must be signed with on this site: the mandatory
	 * ones, plus every other algorithm a bundled release key uses that this
	 * site has proven it can verify. Never derived from the release itself.
	 *
	 * @return string[] Required algorithms.
	 */
	protected static function required_algs() {
		$required = self::MANDATORY_ALGS;
		foreach ( static::get_trusted_keys() as $key ) {
			if ( 'release' === $key['role'] && ! in_array( $key['alg'], $required, true ) && static::can_verify( $key['alg'] ) ) {
				$required[] = $key['alg'];
			}
		}

		return $required;
	}

	/**
	 * Whether this site can verify an algorithm beyond the mandatory ones:
	 * its bundled known-answer vector must verify here. Version numbers of
	 * PHP or OpenSSL are never consulted, and neither is the release.
	 *
	 * @param string $alg Algorithm label.
	 *
	 * @return bool Whether the self-test passes (cached per request).
	 */
	public static function can_verify( $alg ) {
		$cache_key = static::class . '|' . $alg;
		if ( ! isset( static::$capability_cache[ $cache_key ] ) ) {
			$vectors                                = static::get_self_test_vectors();
			static::$capability_cache[ $cache_key ] = isset( $vectors[ $alg ] )
				&& static::verify_signature( $alg, $vectors[ $alg ]['message'], $vectors[ $alg ]['sig'], $vectors[ $alg ]['pem'] );
		}

		return static::$capability_cache[ $cache_key ];
	}

	/**
	 * Verify one signature in a given algorithm. Algorithms this SDK has no
	 * verifier for never verify.
	 *
	 * @param string $alg            Algorithm label.
	 * @param string $signed_bytes   Exact signed bytes.
	 * @param string $sig_base64     Base64 signature.
	 * @param string $public_key_pem PEM public key.
	 *
	 * @return bool Whether the signature verifies.
	 */
	protected static function verify_signature( $alg, $signed_bytes, $sig_base64, $public_key_pem ) {
		if ( self::ALG_ECDSA_P256 === $alg ) {
			return self::verify_with_key( $signed_bytes, $sig_base64, $public_key_pem );
		}
		if ( self::ALG_ML_DSA_65 === $alg ) {
			return self::verify_ml_dsa( $signed_bytes, $sig_base64, $public_key_pem );
		}

		return false;
	}

	/**
	 * Verify an ML-DSA signature (pure, empty context) against one public
	 * key. Hosts whose OpenSSL predates ML-DSA cannot load the key and
	 * answer false; the digest argument 0 lets OpenSSL use the key's own
	 * scheme, which ML-DSA requires.
	 *
	 * @param string $signed_bytes   Exact signed bytes.
	 * @param string $sig_base64     Base64 signature.
	 * @param string $public_key_pem PEM-encoded ML-DSA public key.
	 *
	 * @return bool Whether the signature verifies.
	 */
	public static function verify_ml_dsa( $signed_bytes, $sig_base64, $public_key_pem ) {
		if ( ! function_exists( 'openssl_verify' ) || ! function_exists( 'openssl_pkey_get_public' ) ) {
			return false;
		}
		$signature = self::decode_signature( $sig_base64 );
		if ( '' === $signature ) {
			return false;
		}
		$public_key = @openssl_pkey_get_public( $public_key_pem ); //phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Generic.PHP.NoSilencedErrors.Discouraged -- An unsupported key type is an expected answer (false), not a warning.
		if ( false === $public_key ) {
			return false;
		}
		try {
			return 1 === @openssl_verify( (string) $signed_bytes, $signature, $public_key, 0 ); //phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Generic.PHP.NoSilencedErrors.Discouraged -- PHP builds that cannot pass no digest warn; that is the incapable answer.
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Known-answer vectors by algorithm. Fixed in code; tests extend it
	 * through a subclass.
	 *
	 * @return array<string, array{pem: string, message: string, sig: string}> Vectors.
	 */
	protected static function get_self_test_vectors() {
		return self::SELF_TEST_VECTORS;
	}

	/**
	 * Verify a detached manifest signature with a bundled trusted key.
	 *
	 * @param string $manifest_bytes Exact manifest file bytes, as stored.
	 * @param string $sig_base64     Base64 signature in the selected key's algorithm (DER ECDSA P-256 / SHA-256, or raw ML-DSA-65).
	 * @param string $key_id         Trust-store key id selecting the public key and algorithm.
	 *
	 * @return bool Whether the signature verifies under a trusted key.
	 */
	public static function verify_manifest_signature( $manifest_bytes, $sig_base64, $key_id ) {
		$keys = static::get_trusted_keys();
		if ( ! is_string( $key_id ) || ! isset( $keys[ $key_id ] ) ) {
			return false;
		}

		return static::verify_signature( $keys[ $key_id ]['alg'], $manifest_bytes, $sig_base64, $keys[ $key_id ]['pem'] );
	}

	/**
	 * The trust store: key entries by key id. Fixed in code; tests extend
	 * it through a subclass.
	 *
	 * @return array<string, array{alg: string, role: string, pem: string}> Trusted keys.
	 */
	protected static function get_trusted_keys() {
		return self::TRUSTED_KEYS;
	}

	/**
	 * Verify a detached signature against one public key.
	 *
	 * @param string $signed_bytes   Exact signed bytes.
	 * @param string $sig_base64     Base64 of the DER-encoded signature.
	 * @param string $public_key_pem PEM-encoded public key.
	 *
	 * @return bool Whether the signature verifies.
	 */
	public static function verify_with_key( $signed_bytes, $sig_base64, $public_key_pem ) {
		if ( ! function_exists( 'openssl_verify' ) || ! function_exists( 'openssl_pkey_get_public' ) ) {
			return false;
		}
		$signature = self::decode_signature( $sig_base64 );
		if ( '' === $signature ) {
			return false;
		}
		$public_key = openssl_pkey_get_public( $public_key_pem );
		if ( false === $public_key ) {
			return false;
		}

		return 1 === openssl_verify( (string) $signed_bytes, $signature, $public_key, OPENSSL_ALGO_SHA256 );
	}

	/**
	 * Decode a strict, padded base64 signature. Theme Check rejects the
	 * PHP base64 functions in any theme file, so the sodium decoder is used;
	 * WordPress ships sodium_compat, so it exists without the extension.
	 *
	 * @param string $sig_base64 Base64 signature.
	 *
	 * @return string The raw signature, or '' when the input is not valid base64.
	 */
	private static function decode_signature( $sig_base64 ) {
		if ( ! function_exists( 'sodium_base642bin' ) ) {
			return '';
		}
		try {
			return sodium_base642bin( (string) $sig_base64, SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( \SodiumException $e ) {
			return '';
		}
	}

	/**
	 * Abort the update: delete the temp file, record the diagnostic and
	 * build the WP_Error the upgrader shows.
	 *
	 * @param string      $reason          Machine reason code.
	 * @param string      $detail          Human detail, appended to the diagnostic.
	 * @param string|null $file            Downloaded temp file to delete, when one exists.
	 * @param string      $offered_version Version the update offered.
	 * @param string      $package         Package URL.
	 *
	 * @return \WP_Error The error aborting this upgrade item.
	 */
	private function fail( $reason, $detail, $file, $offered_version, $package ) {
		if ( is_string( $file ) && '' !== $file && file_exists( $file ) ) {
			if ( function_exists( 'wp_delete_file' ) ) {
				wp_delete_file( $file );
			} else {
				@unlink( $file ); //phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Generic.PHP.NoSilencedErrors.Discouraged, WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_unlink -- Pre-wp_delete_file() fallback for a temp download of ours.
			}
		}

		if ( class_exists( 'ThemeisleSDK\Modules\Crash_Reporter' ) ) {
			Crash_Reporter::report_event(
				$this->product,
				self::EVENT_TYPE,
				sprintf(
					'%s: %s (offered %s, installed %s, package %s)',
					$reason,
					$detail,
					$offered_version,
					$this->product->get_version(),
					self::strip_url_query( $package )
				)
			);
		}

		return new \WP_Error(
			'themeisle_sdk_update_verification_failed',
			sprintf(
				esc_html( Loader::$labels['update_verifier']['blocked'] ),
				esc_html( $this->product->get_friendly_name() ),
				esc_html( $offered_version ),
				esc_html( $reason )
			),
			[ 'reason' => $reason ]
		);
	}

	/**
	 * Strip the query string and fragment from a URL, so download
	 * credentials or license keys never reach diagnostics.
	 *
	 * @param string $url URL to strip.
	 *
	 * @return string URL without query string or fragment.
	 */
	private static function strip_url_query( $url ) {
		$stripped = strtok( (string) $url, '?#' );

		return false === $stripped ? '' : $stripped;
	}
}
