<?php
/**
 * Scouting OpenID Connect plugin file
 *
 * @package ScoutingOIDC
 * @since Unreleased
 */

namespace ScoutingOIDC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides which sign-in methods an account may use.
 *
 * @since Unreleased
 */
class AccountAccess {
	/**
	 * Whether the current check belongs to a SOL sign-in.
	 *
	 * @since Unreleased
	 * @var bool
	 */
	private static bool $sol_login = false;

	/**
	 * Checks whether WordPress or another plugin blocks an account.
	 *
	 * WordPress only runs these checks for password sign-ins.
	 *
	 * @since Unreleased
	 *
	 * @param int $user_id WordPress user ID.
	 * @return true|\WP_Error True when the account may sign in with SOL.
	 */
	public static function scouting_oidc_account_access_check( int $user_id ): true|\WP_Error {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return true;
		}

		self::$sol_login = true;
		try {
			$refusal = self::scouting_oidc_account_access_get_refusal( $user );
			if ( null !== $refusal && self::scouting_oidc_account_access_refuses_everyone( $refusal ) ) {
				Logger::debug( LogComponent::AUTH, "Ignored a sign-in check that refuses every account in this request: {$refusal->get_error_code()}", $user_id );
				$refusal = null;
			}
		} finally {
			self::$sol_login = false;
		}

		if ( null === $refusal ) {
			return true;
		}

		Logger::warning( LogComponent::AUTH, "SOL sign-in refused because WordPress or another plugin blocks this account: {$refusal->get_error_code()}", $user_id );

		// WordPress and other plugins start the message with a bold "Error:", which the login page also adds.
		$message = trim( wp_strip_all_tags( (string) preg_replace( '/^\s*<strong>.*?<\/strong>:?/is', '', $refusal->get_error_message() ) ) );

		return new \WP_Error( 'account_blocked', '' !== $message ? $message : __( 'This account is blocked. Please contact the site administrator.', 'scouting-openid-connect' ) );
	}

	/**
	 * Ends all WordPress sessions of an account.
	 *
	 * @since Unreleased
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public static function scouting_oidc_account_access_end_sessions( int $user_id ): void {
		\WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		if ( get_current_user_id() === $user_id ) {
			wp_clear_auth_cookie();
		}
	}

	/**
	 * Checks whether an account can only sign in with SOL.
	 *
	 * @since Unreleased
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool Whether the setting is enabled and the account is linked to SOL.
	 */
	public static function scouting_oidc_account_access_requires_sol( int $user_id ): bool {
		return (bool) get_option( 'scouting_oidc_user_require_sol_login', false ) && 'true' === get_user_meta( $user_id, 'scouting_oidc_user', true );
	}

	/**
	 * Refuses the WordPress password of an account that can only sign in with SOL.
	 *
	 * @since Unreleased
	 *
	 * @param mixed $user User or the error of an earlier check.
	 * @return mixed Unchanged value, or an error when the account must use SOL.
	 */
	public static function scouting_oidc_account_access_filter_password_login( mixed $user ): mixed {
		if ( self::$sol_login || ! $user instanceof \WP_User || ! self::scouting_oidc_account_access_requires_sol( $user->ID ) ) {
			return $user;
		}

		return new \WP_Error( 'scouting_oidc_sol_login_required', __( 'This account can only sign in with Scouts Online.', 'scouting-openid-connect' ) );
	}

	/**
	 * Refuses a password reset for an account that can only sign in with SOL.
	 *
	 * @since Unreleased
	 *
	 * @param mixed $allow Whether the reset is allowed, or an error.
	 * @param int   $user_id WordPress user ID.
	 * @return mixed Unchanged value, or an error when the account must use SOL.
	 */
	public static function scouting_oidc_account_access_filter_password_reset( mixed $allow, int $user_id ): mixed {
		if ( ! self::scouting_oidc_account_access_requires_sol( $user_id ) ) {
			return $allow;
		}

		return new \WP_Error( 'scouting_oidc_sol_login_required', __( 'This account can only sign in with Scouts Online, so its WordPress password cannot be reset.', 'scouting-openid-connect' ) );
	}

	/**
	 * Turns off application passwords for an account that can only sign in with SOL.
	 *
	 * @since Unreleased
	 *
	 * @param mixed    $available Whether application passwords are available for the user.
	 * @param \WP_User $user User to check.
	 * @return mixed Unchanged value, or false when the account must use SOL.
	 */
	public static function scouting_oidc_account_access_filter_application_passwords( mixed $available, \WP_User $user ): mixed {
		return self::scouting_oidc_account_access_requires_sol( $user->ID ) ? false : $available;
	}

	/**
	 * Runs the account checks that WordPress does for a password sign-in.
	 *
	 * @since Unreleased
	 *
	 * @param \WP_User $user User to check.
	 * @return \WP_Error|null Reason to refuse the account, or null when it may sign in.
	 */
	private static function scouting_oidc_account_access_get_refusal( \WP_User $user ): ?\WP_Error {
		$result = wp_authenticate_spam_check( $user );
		if ( ! is_wp_error( $result ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter that plugins use to block accounts.
			$result = apply_filters( 'wp_authenticate_user', $user, '' );
		}

		return is_wp_error( $result ) ? $result : null;
	}

	/**
	 * Checks whether a refusal is about the request instead of the account.
	 *
	 * Captcha plugins use the same filter and refuse every sign-in without a login
	 * form. They also refuse the administrators, while a block is about one account.
	 *
	 * @since Unreleased
	 *
	 * @param \WP_Error $refusal Reason the account was refused.
	 * @return bool Whether all checked administrators get the same refusal.
	 */
	private static function scouting_oidc_account_access_refuses_everyone( \WP_Error $refusal ): bool {
		$administrators = get_users(
			array(
				'role'   => 'administrator',
				'number' => 10,
			)
		);
		foreach ( $administrators as $administrator ) {
			$other = self::scouting_oidc_account_access_get_refusal( $administrator );
			if ( null === $other || $other->get_error_code() !== $refusal->get_error_code() ) {
				return false;
			}
		}

		return ! empty( $administrators );
	}
}
