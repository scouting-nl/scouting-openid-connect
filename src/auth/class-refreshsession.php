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
 * Stores the encrypted SOL refresh token and ID token for one WordPress browser session.
 *
 * @since 2.7.2 Supports rolling WordPress cookies with a fixed SOL refresh deadline.
 */
class RefreshSession {
	/**
	 * Authenticated cipher for SOL tokens.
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
	 * Transient name for the ID token of the same WordPress session.
	 *
	 * @since 2.7.2 Keeps the token when the refresh credential is deleted.
	 * @var string
	 */
	private string $id_token_key;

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
		$session_hash       = hash( 'sha256', $user_id . ':' . $session_token );
		$this->key          = 'scouting_oidc_refresh_' . $session_hash;
		$this->id_token_key = 'scouting_oidc_id_token_' . $session_hash;
	}

	/**
	 * Signs the user in and saves the SOL credentials for this WordPress session.
	 *
	 * @since 2.7.2 Caps automatic renewal at 30 days from sign-in.
	 *
	 * @param int         $user_id WordPress user ID.
	 * @param string      $subject Validated SOL subject.
	 * @param string|null $refresh_token SOL refresh token, if issued.
	 * @param string|null $id_token SOL ID token, if issued.
	 */
	public static function start( int $user_id, string $subject, ?string $refresh_token, ?string $id_token ): void {
		$session_token = '';
		$capture       = static function ( mixed ...$cookie ) use ( &$session_token ): void {
			$session_token = (string) ( $cookie[5] ?? '' );
		};

		// WordPress decides how long the sign-in lasts and passes the new session token to this action.
		add_action( 'set_logged_in_cookie', $capture, 10, 6 );
		wp_set_auth_cookie( $user_id, true );
		remove_action( 'set_logged_in_cookie', $capture );
		if ( '' === $session_token ) {
			Logger::warning( LogComponent::AUTH, 'Could not link the SOL credentials to the WordPress session.', $user_id );
			return;
		}

		$session = new self( $user_id, $session_token );
		if ( null !== $refresh_token && ! $session->save_refresh_token( $subject, $refresh_token ) ) {
			Logger::warning( LogComponent::AUTH, 'Could not store a SOL refresh credential; using a normal WordPress session.', $user_id );
		}
		if ( null !== $id_token && ! $session->save_id_token( $id_token ) ) {
			Logger::warning( LogComponent::AUTH, 'Could not store the SOL ID token; logging out may not end the SOL session.', $user_id );
		}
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
		return $this->decrypt( $this->state['token'] ?? null, $this->binding( $subject ) );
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
		$payload = $this->encrypt( $refresh_token, $this->binding( $subject ) );
		if ( null === $payload ) {
			return false;
		}

		$this->state['token'] = $payload;
		return $this->store();
	}

	/**
	 * Saves the ID token that ends the SOL session at logout.
	 *
	 * @since 2.7.2 Keeps the token for as long as the WordPress session can last.
	 *
	 * @param string $id_token SOL ID token.
	 * @return bool Whether the encrypted token was stored.
	 */
	public function save_id_token( string $id_token ): bool {
		$session   = \WP_Session_Tokens::get_instance( $this->user_id )->get( $this->session_token );
		$remaining = (int) ( $session['expiration'] ?? 0 ) - time();
		$payload   = $remaining > 0 ? $this->encrypt( $id_token, $this->id_token_key ) : null;
		return null !== $payload && set_transient( $this->id_token_key, $payload, $remaining );
	}

	/**
	 * Reads the ID token that ends the SOL session at logout.
	 *
	 * @since 2.7.2 Works after WordPress has destroyed the session.
	 *
	 * @return string|null ID token, or null if unusable.
	 */
	public function get_id_token(): ?string {
		return $this->decrypt( get_transient( $this->id_token_key ), $this->id_token_key );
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
	 * @since 2.7.2 Caps renewal at the refresh deadline without shortening a longer sign-in.
	 *
	 * @param int $current_expiration Expiry of the cookie being renewed.
	 */
	public function send_cookie( int $current_expiration ): void {
		$limit = function ( int $duration, int $user_id, bool $remember ) use ( $current_expiration ): int {
			if ( ! $remember || $this->user_id !== $user_id ) {
				return $duration;
			}
			$now = time();
			return max( $current_expiration, min( $now + $duration, $this->state['expires_at'] ) ) - $now;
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
	 * Deletes this session's ID token.
	 *
	 * @since 2.7.2 Removes the token once logout has used it.
	 */
	public function forget_id_token(): void {
		delete_transient( $this->id_token_key );
	}

	/**
	 * Saves the first refresh token and lets the WordPress session last until the refresh deadline.
	 *
	 * @since 2.7.2 Starts the 30-day renewal period.
	 *
	 * @param string $subject Validated SOL subject.
	 * @param string $refresh_token SOL refresh token.
	 * @return bool Whether the session can be refreshed.
	 */
	private function save_refresh_token( string $subject, string $refresh_token ): bool {
		$manager = \WP_Session_Tokens::get_instance( $this->user_id );
		$session = $manager->get( $this->session_token );
		if ( null === $session ) {
			return false;
		}

		$now         = time();
		$this->state = array(
			'next_attempt' => $now + DAY_IN_SECONDS,
			'expires_at'   => $now + 30 * DAY_IN_SECONDS,
		);
		if ( ! $this->replace_token( $subject, $refresh_token ) ) {
			return false;
		}

		// The signed cookie still expires after the normal remembered duration. A server-side session that
		// already covers the deadline lets renewal reissue the cookie without writing back a revoked session.
		$session['expiration'] = max( (int) $session['expiration'], $this->state['expires_at'] );
		$manager->update( $this->session_token, $session );
		return true;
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
	 * Encrypts a SOL token for storage.
	 *
	 * @since 2.7.2 Encrypts session-bound credentials at rest.
	 *
	 * @param string $token SOL token.
	 * @param string $binding Associated data that must match when decrypting.
	 * @return string|null Encoded nonce, tag, and ciphertext, or null if encryption is unavailable.
	 */
	private function encrypt( string $token, string $binding ): ?string {
		if ( ! function_exists( 'openssl_encrypt' ) || ! in_array( self::CIPHER, openssl_get_cipher_methods(), true ) ) {
			return null;
		}

		try {
			$nonce = random_bytes( 12 );
		} catch ( \Random\RandomException $error ) {
			return null;
		}

		$tag        = '';
		$ciphertext = openssl_encrypt( $token, self::CIPHER, $this->encryption_key(), OPENSSL_RAW_DATA, $nonce, $tag, $binding );
		if ( false === $ciphertext || 16 !== strlen( $tag ) ) {
			return null;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Store the binary authenticated-encryption envelope as text.
		return base64_encode( $nonce . $tag . $ciphertext );
	}

	/**
	 * Decrypts a stored SOL token.
	 *
	 * @since 2.7.2 Rejects data that was changed or belongs to another session.
	 *
	 * @param mixed  $payload Encoded nonce, tag, and ciphertext.
	 * @param string $binding Associated data used when encrypting.
	 * @return string|null SOL token, or null if unusable.
	 */
	private function decrypt( mixed $payload, string $binding ): ?string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode the binary authenticated-encryption envelope.
		$payload = is_string( $payload ) ? base64_decode( $payload, true ) : false;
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
			$binding
		);

		return is_string( $token ) && '' !== $token ? $token : null;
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
