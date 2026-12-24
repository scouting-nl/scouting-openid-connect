<?php
/**
 * Scouting OpenID Connect plugin file
 *
 * @package ScoutingOIDC
 * @since 2.7.2 Adds session-bound SOL refresh tokens.
 */

namespace ScoutingOIDC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores an encrypted SOL refresh token for one WordPress browser session.
 *
 * @since 2.7.2 Supports rolling WordPress cookies with a fixed SOL refresh deadline.
 */
class RefreshSession {
	/**
	 * Authenticated cipher for refresh tokens.
	 *
	 * @since 2.7.2 Encrypts session-bound credentials at rest.
	 */
	private const CIPHER = 'aes-256-gcm';

	/**
	 * Transient name scoped to the WordPress session.
	 *
	 * @since 2.7.2 Stores refresh state only server-side.
	 * @var string
	 */
	private string $key;

	/**
	 * Encrypted refresh token and timestamps.
	 *
	 * @since 2.7.2 Tracks the next attempt and fixed deadline.
	 * @var array{token?: string, next_attempt?: int, expires_at?: int}
	 */
	private array $state = array();

	/**
	 * Binds the refresh state to an existing WordPress session.
	 *
	 * @since 2.7.2 Keeps multiple browser sessions independent.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $session_token WordPress session token from the authenticated cookie.
	 */
	public function __construct( private int $user_id, private string $session_token ) {
		$this->key = 'scouting_oidc_refresh_' . hash( 'sha256', $user_id . ':' . $session_token );
	}

	/**
	 * Starts a refreshable session after a validated interactive sign-in.
	 *
	 * @since 2.7.2 Caps automatic renewal at 30 days from sign-in.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $subject Validated SOL subject.
	 * @param string $refresh_token SOL refresh token.
	 * @return bool Whether a refreshable session was established.
	 */
	public static function start( int $user_id, string $subject, string $refresh_token ): bool {
		$now        = time();
		$expires_at = $now + 30 * DAY_IN_SECONDS;
		$manager    = \WP_Session_Tokens::get_instance( $user_id );

		// The signed cookie still expires after the normal remembered duration. Keeping a fixed
		// server-side deadline lets renewal reissue the cookie without writing back a revoked session.
		$session        = new self( $user_id, $manager->create( $expires_at ) );
		$session->state = array(
			'next_attempt' => $now + DAY_IN_SECONDS,
			'expires_at'   => $expires_at,
		);
		if ( ! $session->replace_token( $subject, $refresh_token ) ) {
			$manager->destroy( $session->session_token );
			Logger::warning( LogComponent::AUTH, 'Could not store a SOL refresh credential; using a normal WordPress session.', $user_id );
			return false;
		}

		$session->send_cookie();
		return true;
	}

	/**
	 * Loads the state and checks whether any provider request is due.
	 *
	 * @since 2.7.2 Avoids provider requests on ordinary page loads.
	 *
	 * @param bool $fresh Recheck shared state after acquiring the refresh lock.
	 * @return bool Whether a refresh is due.
	 */
	public function is_due( bool $fresh = false ): bool {
		if ( $fresh && wp_using_ext_object_cache() ) {
			$state = wp_cache_get( $this->key, 'transient', true );
		} else {
			if ( $fresh ) {
				wp_cache_delete( '_transient_' . $this->key, 'options' );
			}
			$state = get_transient( $this->key );
		}

		$this->state = is_array( $state ) ? $state : array();
		$now         = time();

		return is_string( $this->state['token'] ?? null ) &&
			is_int( $this->state['expires_at'] ?? null ) && $this->state['expires_at'] > $now &&
			is_int( $this->state['next_attempt'] ?? null ) && $this->state['next_attempt'] <= $now;
	}

	/**
	 * Serializes SOL refreshes so parallel requests cannot reuse a rotated token.
	 *
	 * @since 2.7.2 Uses a non-blocking lock per WordPress user.
	 *
	 * @param bool $acquire Whether to acquire or release the lock.
	 * @return bool Whether the operation succeeded.
	 */
	public function lock( bool $acquire ): bool {
		global $wpdb;
		$lock_name = 'scouting_oidc_refresh_' . md5( DB_NAME . ':' . $wpdb->usermeta . ':' . $this->user_id );
		if ( $acquire ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-scoped locks cannot be cached.
			$result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-scoped locks cannot be cached.
			$result = $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
		if ( ( ! $acquire || '0' !== (string) $result ) && '1' !== (string) $result ) {
			Logger::warning( LogComponent::AUTH, 'Could not acquire or release the SOL refresh lock.', $this->user_id );
		}
		return '1' === (string) $result;
	}

	/**
	 * Reads the credential only after the session is authenticated and due.
	 *
	 * @since 2.7.2 Decrypts refresh tokens using the current session and SOL binding.
	 *
	 * @param string $subject SOL subject bound to the WordPress account.
	 * @return string|null Refresh credential, or null if unusable.
	 */
	public function get_token( string $subject ): ?string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode the binary authenticated-encryption envelope.
		$payload = base64_decode( $this->state['token'] ?? '', true );
		if ( false === $payload || strlen( $payload ) <= 28 || ! function_exists( 'openssl_decrypt' ) ) {
			return null;
		}

		$token = openssl_decrypt(
			substr( $payload, 28 ),
			self::CIPHER,
			$this->encryption_key(),
			OPENSSL_RAW_DATA,
			substr( $payload, 0, 12 ),
			substr( $payload, 12, 16 ),
			$this->binding( $subject )
		);

		return is_string( $token ) && '' !== $token ? $token : null;
	}

	/**
	 * Saves a newly issued or rotated refresh token before further provider calls.
	 *
	 * @since 2.7.2 Preserves a rotated credential even if UserInfo fails.
	 *
	 * @param string $subject SOL subject bound to the WordPress account.
	 * @param string $refresh_token SOL refresh token.
	 * @return bool Whether the encrypted credential was stored.
	 */
	public function replace_token( string $subject, string $refresh_token ): bool {
		if ( ! function_exists( 'openssl_encrypt' ) || ! in_array( self::CIPHER, openssl_get_cipher_methods(), true ) ) {
			return false;
		}

		try {
			$nonce = random_bytes( 12 );
		} catch ( \Random\RandomException $error ) {
			return false;
		}

		$tag        = '';
		$ciphertext = openssl_encrypt( $refresh_token, self::CIPHER, $this->encryption_key(), OPENSSL_RAW_DATA, $nonce, $tag, $this->binding( $subject ) );
		if ( false === $ciphertext || 16 !== strlen( $tag ) ) {
			return false;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Store the binary authenticated-encryption envelope as text.
		$this->state['token'] = base64_encode( $nonce . $tag . $ciphertext );
		return $this->store();
	}

	/**
	 * Schedules the next attempt without sliding the absolute deadline.
	 *
	 * @since 2.7.2 Throttles successful refreshes and backs off on errors.
	 *
	 * @param int $delay Number of seconds before trying again.
	 * @return bool Whether the schedule was stored.
	 */
	public function schedule( int $delay ): bool {
		$this->state['next_attempt'] = time() + $delay;
		return $this->store();
	}

	/**
	 * Reissues the remembered cookie without creating another WordPress session.
	 *
	 * @since 2.7.2 Caps the normal WordPress lifetime at the refresh deadline.
	 */
	public function send_cookie(): void {
		$limit = function ( int $duration, int $user_id, bool $remember ): int {
			if ( ! $remember || $this->user_id !== $user_id ) {
				return $duration;
			}
			return min( $duration, max( 0, $this->state['expires_at'] - time() ) );
		};

		add_filter( 'auth_cookie_expiration', $limit, PHP_INT_MAX, 3 );
		try {
			wp_set_auth_cookie( $this->user_id, true, true, $this->session_token );
		} finally {
			remove_filter( 'auth_cookie_expiration', $limit, PHP_INT_MAX );
		}
	}

	/**
	 * Deletes this session's refresh credential.
	 *
	 * @since 2.7.2 Removes credentials on logout or permanent refresh failure.
	 */
	public function forget(): void {
		delete_transient( $this->key );
	}

	/**
	 * Writes the state with a fixed maximum retention period.
	 *
	 * @since 2.7.2 Never persists credentials beyond the refresh deadline.
	 *
	 * @return bool Whether the state was stored.
	 */
	private function store(): bool {
		$remaining = $this->state['expires_at'] - time();
		return $remaining > 0 && set_transient( $this->key, $this->state, $remaining );
	}

	/**
	 * Derives a key that cannot be reconstructed from the database alone.
	 *
	 * @since 2.7.2 Requires the raw session token, not its stored hash.
	 *
	 * @return string Binary encryption key.
	 */
	private function encryption_key(): string {
		return hash_hmac( 'sha256', 'scouting_oidc_refresh:' . $this->session_token, wp_salt( 'auth' ), true );
	}

	/**
	 * Binds the credential to the current account and grant configuration.
	 *
	 * @since 2.7.2 Requires a fresh sign-in after the client or scopes change.
	 *
	 * @param string $subject SOL subject bound to the WordPress account.
	 * @return string Associated data for authenticated encryption.
	 */
	private function binding( string $subject ): string {
		return implode( "\0", array( get_current_blog_id(), $this->user_id, get_option( 'scouting_oidc_client_id' ), get_option( 'scouting_oidc_scopes' ), $subject ) );
	}
}
