<?php
/**
 * Scouting OpenID Connect plugin file
 *
 * @package ScoutingOIDC
 * @since 1.0.0
 */

namespace ScoutingOIDC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once plugin_dir_path( __FILE__ ) . 'class-openidconnectclient.php';
require_once plugin_dir_path( __FILE__ ) . '../../src/user/class-user.php';
require_once plugin_dir_path( __FILE__ ) . '../../src/utilities/class-errorhandler.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

/**
 * Load the refresh state handler.
 *
 * @since 2.7.2 Supports refreshable SOL sessions.
 */
require_once plugin_dir_path( __FILE__ ) . 'class-refreshsession.php';

/**
 * Load the account checks.
 *
 * @since Unreleased
 */
require_once plugin_dir_path( __FILE__ ) . 'class-accountaccess.php';

use ScoutingOIDC\AccountAccess;
use ScoutingOIDC\User;
use ScoutingOIDC\ErrorHandler;
use ScoutingOIDC\RolesAuthorization;
use ScoutingOIDC\RolesSync;

/**
 * Handles Scouting OpenID Connect authentication.
 *
 * @since 1.0.0
 */
class Auth {
	/**
	 * WordPress login action used for the OIDC authorization flow.
	 *
	 * @since 2.6.1 Handles OIDC before the WordPress login form is rendered.
	 */
	private const LOGIN_ACTION = 'scouting_oidc';

	/**
	 * Query argument used to carry a shortcode post-login redirect.
	 *
	 * @since 2.6.1 Preserves redirect_back through the local OIDC login URL.
	 */
	private const REDIRECT_AFTER_LOGIN_QUERY_ARG = 'scouting_oidc_redirect_after_login';

	/**
	 * The OIDC client.
	 *
	 * @since 1.0.0
	 * @var OpenIDConnectClient OpenID Connect client.
	 */
	private $oidc_client;

	/**
	 * Initializes the OIDC authentication client.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->oidc_client = new OpenIDConnectClient(
			sanitize_text_field( get_option( 'scouting_oidc_client_id' ) ),
			sanitize_text_field( get_option( 'scouting_oidc_client_secret' ) ),
			home_url(),
			'https://login.scouting.nl'
		);
	}

	/**
	 * Adds the OpenID Connect button to the login form.
	 *
	 * @since 1.0.0
	 * @since 2.6.1 Defers OIDC request creation until the button is activated.
	 */
	public function scouting_oidc_auth_login_form(): void {
		// Check if the client ID and client secret are empty.
		if ( empty( get_option( 'scouting_oidc_client_id' ) ) || empty( get_option( 'scouting_oidc_client_secret' ) ) ) {
			Logger::warning( LogComponent::AUTH, 'Client ID or Client Secret are missing in the configuration, login button will not be rendered on the login form' );
			return;
		}

		$login_url = $this->scouting_oidc_auth_login_url();

		// Add divider to the login form to separate the default login form from the OpenID Connect button.
		echo '<hr id="scouting-oidc-divider" style="border-top: 2px solid #8c8f94; border-radius: 4px;"/>';

		// Button style.
		$button_style = 'display: -webkit-box; display: -ms-flexbox; display: -webkit-flex; display: flex; justify-content: center; align-items: center; background-color: #4CAF50; color: #ffffff; border: none; border-radius: 4px; text-decoration: none; font-weight: bold; width: 100%; height: 100%; text-align: center;';

		// Add the OpenID Connect button to the login form.
		echo '<div id="scouting-oidc-login-div" style="margin: 16px 0px; width: 100%; height: 40px;">';
		echo '<a id="scouting-oidc-login-link" href="' . esc_url( $login_url ) . '" style="' . esc_attr( $button_style ) . '">';
		echo wp_kses( $this->scouting_oidc_auth_icon(), $this->scouting_oidc_auth_icon_wp_kses_allowed_svg() );
		echo '<span id="scouting-oidc-login-text">' . esc_html__( 'Login with Scouts Online', 'scouting-openid-connect' ) . '</span>';
		echo '</a></div>';
	}

	/**
	 * Creates shortcode with a login button.
	 *
	 * @since 1.0.0
	 * @since 2.3.0 Made the `$atts` parameter optional. Updated the method signature.
	 * @since 2.4.0 Added redirect_back support for the login button shortcode.
	 * @since 2.6.1 Defers OIDC request creation until the button is activated.
	 *
	 * @param array $atts Optional. The shortcode attributes for customizing the button (width, height, background_color,
	 *                       text_color, hide_logo). Default empty array.
	 * @return string The HTML for the login/logout button, or an empty string if the button cannot be
	 *               rendered due to missing configuration or errors.
	 */
	public function scouting_oidc_auth_login_button_shortcode( array $atts = array() ): string {
		$default_background_color = '#4CAF50';
		$default_text_color       = '#ffffff';

		// Extract shortcode attributes (if any).
		$atts = shortcode_atts(
			array(
				'width'            => '250',
				'height'           => '40',
				'background_color' => $default_background_color,
				'text_color'       => $default_text_color,
				'hide_logo'        => 'false',
				'redirect_back'    => 'false',
			),
			$atts,
			'scouting_oidc_button'
		);

		// Ensure minimal button dimensions and sanitize.
		$atts['width']            = max( 120, intval( $atts['width'] ) );
		$atts['height']           = max( 40, intval( $atts['height'] ) );
		$background_color         = sanitize_hex_color( $atts['background_color'] );
		$text_color               = sanitize_hex_color( $atts['text_color'] );
		$atts['background_color'] = $background_color ? $background_color : $default_background_color;
		$atts['text_color']       = $text_color ? $text_color : $default_text_color;

		// Parse boolean-like shortcode attributes (true/false, 1/0, yes/no, on/off).
		$hide_logo     = filter_var( (string) $atts['hide_logo'], FILTER_VALIDATE_BOOLEAN );
		$redirect_back = filter_var( (string) ( $atts['redirect_back'] ?? 'false' ), FILTER_VALIDATE_BOOLEAN );

		$button_container_id = wp_unique_id( 'scouting-oidc-login-div-' );
		$button_link_id      = wp_unique_id( 'scouting-oidc-login-link-' );
		$button_text_id      = wp_unique_id( 'scouting-oidc-login-text-' );
		$button_icon_id      = wp_unique_id( 'scouting-oidc-login-img-' );

		if ( is_user_logged_in() ) {
			// Use the standard WP logout URL, plugin logout hook will forward to OIDC provider logout endpoint.
			$button_url  = wp_logout_url( home_url() );
			$button_text = esc_html__( 'Logout', 'scouting-openid-connect' );
		} else {
			// Check if the client ID and client secret are empty.
			if ( empty( get_option( 'scouting_oidc_client_id' ) ) || empty( get_option( 'scouting_oidc_client_secret' ) ) ) {
				Logger::critical( LogComponent::AUTH, 'Client ID or Client Secret are missing in the configuration, shortcode button will not be rendered' );
				return '';
			}

			// If redirect_back is requested, include the current page in the local OIDC login URL.
			if ( $redirect_back ) {
				$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
				$current_url = home_url( $request_uri );
				$login_url   = $this->scouting_oidc_auth_login_url( $current_url );
			} else {
				$login_url = $this->scouting_oidc_auth_login_url();
			}

			$button_url  = $login_url;
			$button_text = esc_html__( 'Login with Scouts Online', 'scouting-openid-connect' );
		}

		// Button style.
		$button_style = 'display: flex; justify-content: center; align-items: center; background-color: ' . esc_attr( $atts['background_color'] ) . '; color: ' . esc_attr( $atts['text_color'] ) . '; border: none; border-radius: 4px; text-decoration: none; font-size: 13px; font-weight: bold; width: 100%; height: 100%; text-align: center;';

		$button_html  = '<div id="' . esc_attr( $button_container_id ) . '" class="scouting-oidc-login-div" style="min-width: 120px; width: ' . esc_attr( $atts['width'] ) . 'px; min-height: 40px; height: ' . esc_attr( $atts['height'] ) . 'px;">';
		$button_html .= '<a id="' . esc_attr( $button_link_id ) . '" class="scouting-oidc-login-link" href="' . esc_url( $button_url ) . '" style="' . esc_attr( $button_style ) . '">';
		// Show logo only when explicitly allowed and there is enough width.
		if ( ! $hide_logo && intval( $atts['width'] ) >= 225 ) {
			$button_html .= wp_kses( $this->scouting_oidc_auth_icon( $button_icon_id ), $this->scouting_oidc_auth_icon_wp_kses_allowed_svg() );
		}
		$button_html .= '<span id="' . esc_attr( $button_text_id ) . '" class="scouting-oidc-login-text">' . $button_text . '</span>';
		$button_html .= '</a></div>';

		return $button_html;
	}

	/**
	 * Creates shortcode with the OpenID Authentication URL.
	 *
	 * @since 1.0.0
	 * @since 2.4.0 Added the `$atts` parameter.
	 * @since 2.6.1 Returns a local OIDC login URL handled before form output.
	 *
	 * @param array $atts Optional. Shortcode attributes. Default empty array.
	 * @return string the local OIDC login URL or an error URL if the client is not configured.
	 */
	public function scouting_oidc_auth_login_url_shortcode( array $atts = array() ): string {
		// Allow a `redirect_back` attribute for the link shortcode as well.
		$atts = shortcode_atts(
			array(
				'redirect_back' => 'false',
			),
			$atts,
			'scouting_oidc_link'
		);

		$redirect_back = filter_var( (string) ( $atts['redirect_back'] ?? 'false' ), FILTER_VALIDATE_BOOLEAN );

		// If the user is already logged in, return the logout URL instead of the login URL.
		if ( is_user_logged_in() ) {
			return esc_url( wp_logout_url( home_url() ) );
		}

		// Check if the client ID and client secret are empty.
		if ( empty( get_option( 'scouting_oidc_client_id' ) ) || empty( get_option( 'scouting_oidc_client_secret' ) ) ) {
			Logger::critical( LogComponent::AUTH, 'Client ID or Client Secret are missing in the configuration, shortcode login URL will be rendered as an login error URL' );
			return ErrorHandler::login_error_url( 'init', __( 'Client ID or Client Secret are missing in the configuration', 'scouting-openid-connect' ), 'init_error' );
		}

		if ( $redirect_back ) {
			$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			$current_url = home_url( $request_uri );
			$login_url   = $this->scouting_oidc_auth_login_url( $current_url );
		} else {
			$login_url = $this->scouting_oidc_auth_login_url();
		}
		return esc_url( $login_url );
	}

	/**
	 * Handles the OIDC authorization flow before the WordPress login form renders.
	 *
	 * @since 2.6.1 Moves session-cookie creation before login page output.
	 */
	public function scouting_oidc_auth_login(): void {
		if ( empty( get_option( 'scouting_oidc_client_id' ) ) || empty( get_option( 'scouting_oidc_client_secret' ) ) ) {
			Logger::critical( LogComponent::AUTH, 'Client ID or Client Secret are missing in the configuration, OIDC login cannot be started' );
			ErrorHandler::redirect_to_login_error(
				'init',
				__( 'Client ID or Client Secret are missing in the configuration.', 'scouting-openid-connect' ),
				'init_error'
			);
		}

		$response_type        = 'code';
		$scopes               = array_map( 'sanitize_text_field', explode( ' ', get_option( 'scouting_oidc_scopes' ) ) );
		$redirect_after_login = $this->scouting_oidc_auth_get_redirect_after_login_from_request();
		$this->oidc_client->redirect_to_authentication( $response_type, $scopes, $redirect_after_login );
	}

	/**
	 * Handles login with OpenID Connect.
	 *
	 * @since 1.0.0
	 * @since 2.5.0 Retrieved profile claims from the UserInfo endpoint after subject binding.
	 * @since 2.7.1 Handles standard OIDC errors only for a pending authorization request.
	 * @since 2.7.2 Establishes refresh state only after the account and roles are authorized.
	 * @since Unreleased Refuses an account that WordPress or another plugin blocks.
	 */
	public function scouting_oidc_auth_callback(): void {
		// Check if we're on the front page.
		if ( ! is_front_page() ) {
			return;
		}

		// Check if user is logged in.
		if ( is_user_logged_in() ) {
			return;
		}

		// All raw $_GET reads collected here.
		$param_error_description_raw = filter_input( INPUT_GET, 'error_description', FILTER_UNSAFE_RAW );
		$param_hint_raw              = filter_input( INPUT_GET, 'hint', FILTER_UNSAFE_RAW );
		$param_error_raw             = filter_input( INPUT_GET, 'error', FILTER_UNSAFE_RAW );
		$param_message_raw           = filter_input( INPUT_GET, 'message', FILTER_UNSAFE_RAW );
		$param_state_raw             = filter_input( INPUT_GET, 'state', FILTER_UNSAFE_RAW );
		$param_code_raw              = filter_input( INPUT_GET, 'code', FILTER_UNSAFE_RAW );

		// All parameters are sanitized as they may contain untrusted data.
		$param_error_description = is_string( $param_error_description_raw ) ? sanitize_text_field( $param_error_description_raw ) : null;
		$param_hint              = is_string( $param_hint_raw ) ? sanitize_text_field( $param_hint_raw ) : null;
		$param_error             = is_string( $param_error_raw ) ? sanitize_text_field( $param_error_raw ) : null;
		$param_message           = is_string( $param_message_raw ) ? sanitize_text_field( $param_message_raw ) : null;
		$param_state             = is_string( $param_state_raw ) ? sanitize_text_field( $param_state_raw ) : null;
		$param_code              = is_string( $param_code_raw ) ? sanitize_text_field( $param_code_raw ) : null;

		// Handle error callback parameters and forward them to wp-login.
		if ( ! empty( $param_error ) || ( filter_has_var( INPUT_GET, 'error_description' ) && filter_has_var( INPUT_GET, 'hint' ) ) ) {
			if ( empty( $param_state ) || ! $this->oidc_client->has_state( $param_state ) ) {
				Logger::warning( LogComponent::AUTH, 'Ignored error parameters without a matching pending OIDC authorization state.' );
				return;
			}

			$this->oidc_client->unset_states_and_nonce();

			$message = $param_message ?? ( $param_error ?? 'error' );

			ErrorHandler::redirect_to_login_error( $param_error_description ?? '', $param_hint ?? $param_error_description ?? $param_error ?? '', $message, $param_error );
		}

		// Check if 'state' parameter is set in the URL.
		if ( ! filter_has_var( INPUT_GET, 'state' ) ) {
			return;
		}

		// Verify state parameter for security.
		$state = $param_state ?? '';

		// If the state is invalid, unset states and nonce, then redirect to login page with an error message.
		if ( ! $this->oidc_client->has_state( $state ) ) {
			$this->oidc_client->unset_states_and_nonce();
			ErrorHandler::redirect_to_login_error( 'error', __( 'State is invalid', 'scouting-openid-connect' ), 'state_invalid' );
		}

		// Check if 'code' parameter is set in the URL.
		if ( ! filter_has_var( INPUT_GET, 'code' ) ) {
			$this->oidc_client->unset_states_and_nonce();
			ErrorHandler::redirect_to_login_error( 'error', __( 'Code is missing', 'scouting-openid-connect' ), 'code_missing' );
		}

		// Validate that the 'code' parameter is a non-empty string.
		$param_code = is_string( $param_code ?? null ) ? trim( $param_code ) : '';
		if ( '' === $param_code ) {
			$this->oidc_client->unset_states_and_nonce();
			ErrorHandler::redirect_to_login_error( 'error', __( 'Code is missing', 'scouting-openid-connect' ), 'code_missing' );
		}

		// Fetch nonce bound to this specific state before retrieve_tokens clears session data.
		$stored_nonce = $this->oidc_client->get_nonce_for_state( $state );

		// Retrieve tokens from the OpenID Connect server using the validated 'code' parameter.
		$this->oidc_client->retrieve_tokens( $param_code, $state );

		// Validate the ID token, passing the stored nonce for claim verification.
		$id_token_claims = $this->oidc_client->validate_tokens( $stored_nonce );

		// Retrieve current user claims from the discovered UserInfo endpoint.
		$user_info = $this->oidc_client->retrieve_user_info( $id_token_claims['sub'] );

		$user    = new User( $user_info );
		$profile = $user->scouting_oidc_user_validate();
		if ( is_wp_error( $profile ) ) {
			ErrorHandler::redirect_to_login_error( 'error', $profile->get_error_message(), $profile->get_error_code() );
			return;
		}

		Logger::info( LogComponent::AUTH, "User '{$user->get_display_name()}' is being checked for login or account creation", null, $user->get_username() );

		$new_user = false;
		if ( $user->scouting_oidc_user_check_if_exist() ) {
			Logger::info( LogComponent::AUTH, "User '{$user->get_display_name()}' has an existing account, updating user information and logging in", null, $user->get_username() );
			$user_id = $user->scouting_oidc_user_update();
		} elseif ( get_option( 'scouting_oidc_user_auto_create' ) ) {
			Logger::info( LogComponent::AUTH, "User '{$user->get_display_name()}' does not have an account, auto-creation is enabled, creating account and logging in", null, $user->get_username() );
			$user_id  = $user->scouting_oidc_user_create();
			$new_user = true;
		} else {
			Logger::warning( LogComponent::AUTH, "User '{$user->get_display_name()}' does not have an account and auto-creation is disabled, redirecting to login page with an error message", null, $user->get_username() );
			ErrorHandler::redirect_to_login_error( 'error', __( 'Webmaster disabled creation of new accounts', 'scouting-openid-connect' ), 'disabled_auto_create' );
			return;
		}

		if ( is_wp_error( $user_id ) ) {
			ErrorHandler::redirect_to_login_error( 'error', $user_id->get_error_message(), $user_id->get_error_code() );
			return;
		}
		$mapping = $this->scouting_oidc_auth_sync_role_mapping( $user_id, $user_info, $new_user );
		if ( is_wp_error( $mapping ) ) {
			$this->scouting_oidc_auth_redirect_access_error( $mapping );
			return;
		}

		$access = AccountAccess::scouting_oidc_account_access_check( $user_id );
		if ( is_wp_error( $access ) ) {
			$this->scouting_oidc_auth_redirect_access_error( $access );
			return;
		}

		// Promote the redirect only after successful callback validation and right before login.
		$this->oidc_client->apply_redirect_for_state_to_session( $state );
		// The configured redirect ends the request, so it runs after all login actions instead of inside wp_login.
		remove_action( 'wp_login', array( $this, 'scouting_oidc_auth_queue_login_redirect' ), PHP_INT_MIN );
		$user->scouting_oidc_user_login( $this->oidc_client->get_refresh_token(), $this->oidc_client->get_id_token() );
		$this->scouting_oidc_auth_login_redirect( $user->get_username() );

		// Clean OIDC callback parameters for the default flow.
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	/**
	 * Refreshes an active WordPress browser session when its SOL data is due.
	 *
	 * @since 2.7.2 Uses the first eligible page visit after the refresh interval.
	 */
	public function scouting_oidc_auth_refresh_session(): void {
		if ( ! is_ssl() || headers_sent() || 'GET' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ||
			wp_doing_ajax() || wp_doing_cron() || 'admin-post.php' === ( $GLOBALS['pagenow'] ?? '' )
		) {
			return;
		}

		$user_id = get_current_user_id();
		if ( $user_id <= 0 || 'true' !== get_user_meta( $user_id, 'scouting_oidc_user', true ) ) {
			return;
		}

		$cookie = wp_parse_auth_cookie( '', 'logged_in' );
		if ( ! $cookie || '' === $cookie['token'] || (int) $cookie['expiration'] <= time() ) {
			return;
		}
		if ( ! \WP_Session_Tokens::get_instance( $user_id )->verify( $cookie['token'] ) ) {
			return;
		}

		$refresh = new RefreshSession( $user_id, $cookie['token'] );
		if ( ! $refresh->is_due() || ! $refresh->lock( true ) ) {
			return;
		}

		$capabilities = wp_get_current_user()->allcaps;
		try {
			if ( ! $refresh->is_due( true ) || wp_validate_auth_cookie( '', 'logged_in' ) !== $user_id ) {
				return;
			}
			$result = $this->scouting_oidc_auth_refresh_current_user( $refresh, $user_id, (int) $cookie['expiration'] );
		} finally {
			$refresh->lock( false );
		}

		if ( is_wp_error( $result ) ) {
			Logger::warning( LogComponent::AUTH, 'SOL session refresh did not renew the WordPress login: ' . $result->get_error_code(), $user_id );
			if ( in_array( $result->get_error_code(), array( 'roles_not_allowed', 'account_blocked' ), true ) ) {
				wp_set_current_user( 0 );
				$this->scouting_oidc_auth_redirect_access_error( $result );
			}
		}

		// WordPress checked access to this page before the refresh. Load it again when the capabilities changed.
		if ( wp_get_current_user()->allcaps !== $capabilities && ! headers_sent() ) {
			$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			// WooCommerce has already handled its add-to-cart link at this point.
			wp_safe_redirect( remove_query_arg( 'add-to-cart', $request_uri ) );
			exit;
		}
	}

	/**
	 * Exchanges the saved token and synchronizes the already bound account.
	 *
	 * @since 2.7.2 Renews cookies only after profile and role synchronization succeeds.
	 * @since Unreleased Ends the sessions of an account that WordPress or another plugin blocks.
	 *
	 * @param RefreshSession $refresh Refresh state for the current browser session.
	 * @param int            $user_id Authenticated WordPress user ID.
	 * @param int            $cookie_expiration Expiry of the incoming signed WordPress cookie.
	 * @return \WP_Error|null Error preventing renewal, if any.
	 */
	private function scouting_oidc_auth_refresh_current_user( RefreshSession $refresh, int $user_id, int $cookie_expiration ): ?\WP_Error {
		$subject = get_user_meta( $user_id, 'scouting_oidc_subject', true );
		$token   = 'true' === get_user_meta( $user_id, 'scouting_oidc_user', true ) && is_string( $subject ) && '' !== $subject ? $refresh->get_token( $subject ) : null;
		if ( null === $token ) {
			$refresh->forget();
			return new \WP_Error( 'refresh_binding_unavailable' );
		}

		$access = AccountAccess::scouting_oidc_account_access_check( $user_id );
		if ( is_wp_error( $access ) ) {
			$refresh->forget();
			AccountAccess::scouting_oidc_account_access_end_sessions( $user_id );
			return $access;
		}

		if ( ! $refresh->schedule( HOUR_IN_SECONDS ) ) {
			return new \WP_Error( 'refresh_schedule_failed' );
		}

		$tokens = $this->oidc_client->refresh_tokens( $token );
		if ( is_wp_error( $tokens ) ) {
			if ( 'invalid_grant' === $tokens->get_error_code() ) {
				$refresh->forget();
			}
			return $tokens;
		}
		if ( null !== $tokens['refresh_token'] && ! $refresh->replace_token( $subject, $tokens['refresh_token'] ) ) {
			$refresh->forget();
			return new \WP_Error( 'rotated_refresh_token_not_saved' );
		}

		$user_info = $this->oidc_client->request_user_info( $tokens['access_token'], $subject, 5 );
		if ( is_wp_error( $user_info ) ) {
			if ( 'userinfo_sub_mismatch' === $user_info->get_error_code() ) {
				$refresh->forget();
			}
			return $user_info;
		}
		if ( $cookie_expiration <= time() || wp_validate_auth_cookie( '', 'logged_in' ) !== $user_id ) {
			$refresh->forget();
			return new \WP_Error( 'refresh_session_no_longer_valid' );
		}
		if ( null !== $tokens['id_token'] ) {
			$refresh->save_id_token( $tokens['id_token'] );
		}

		$user    = new User( $user_info );
		$profile = $user->scouting_oidc_user_validate();
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		if ( username_exists( $user->get_username() ) !== $user_id || 'true' !== get_user_meta( $user_id, 'scouting_oidc_user', true ) ||
			get_user_meta( $user_id, 'scouting_oidc_subject', true ) !== $subject
		) {
			$refresh->forget();
			return new \WP_Error( 'account_binding_mismatch' );
		}

		$mapping = $this->scouting_oidc_auth_sync_role_mapping( $user_id, $user_info, false, true );
		// Reload this request's capabilities after the role mapping updates user metadata.
		wp_get_current_user()->for_site();
		if ( is_wp_error( $mapping ) ) {
			if ( 'roles_not_allowed' === $mapping->get_error_code() ) {
				$refresh->forget();
			}
			return $mapping;
		}

		$updated = $user->scouting_oidc_user_update( $user_id );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		if ( $cookie_expiration <= time() || wp_validate_auth_cookie( '', 'logged_in' ) !== $user_id ) {
			$refresh->forget();
			return new \WP_Error( 'refresh_session_no_longer_valid' );
		}
		if ( headers_sent() ) {
			return new \WP_Error( 'refresh_headers_already_sent' );
		}
		if ( ! $refresh->schedule( DAY_IN_SECONDS ) ) {
			return new \WP_Error( 'refresh_schedule_failed' );
		}

		$refresh->send_cookie( $cookie_expiration );
		Logger::debug( LogComponent::AUTH, 'SOL session profile and roles refreshed.', $user_id );
		return null;
	}

	/**
	 * Synchronizes SOL assignments and applies role mapping for sign-in or refresh.
	 *
	 * @since 2.7.0 Enforces enabled SOL role mappings; preserves existing roles or assigns new users the default when disabled.
	 * @since 2.7.2 Shares enforcement with session renewal without treating unavailable role data as an explicit denial.
	 * @since 2.7.2 Fires the scouting_oidc_roles_synchronized action.
	 *
	 * @param int   $user_id WordPress user ID.
	 * @param array $user_info Validated UserInfo response.
	 * @param bool  $new_user Whether the account was created during this login.
	 * @param bool  $refresh Whether an existing session is being refreshed.
	 * @return true|\WP_Error Whether SOL role mapping succeeded and allowed access.
	 */
	private function scouting_oidc_auth_sync_role_mapping( int $user_id, array $user_info, bool $new_user, bool $refresh = false ): true|\WP_Error {
		$roles_enabled = RolesAuthorization::scouting_oidc_roles_authorization_has_roles_scope();
		if ( ! $roles_enabled && ! $new_user ) {
			return true;
		}
		if ( $roles_enabled && ! RolesSync::scouting_oidc_roles_sync_user_info( $user_id, $user_info, $refresh ) ) {
			Logger::error( LogComponent::ROLES, 'Could not synchronize SOL roles.', $user_id );
			return new \WP_Error( 'roles_sync_failed', __( 'Your access level could not be updated. Please contact the site administrator.', 'scouting-openid-connect' ) );
		}

		$mapping = $this->scouting_oidc_auth_apply_role_mapping( $user_id, $new_user, $refresh );
		if ( ! $roles_enabled ) {
			return $mapping;
		}

		$user             = get_userdata( $user_id );
		$role_assignments = RolesSync::scouting_oidc_roles_sync_get_role_assignments( $user_info );
		if ( $user && ! is_wp_error( $role_assignments ) ) {
			/**
			 * Fires after SOL roles are synchronized at sign-in or during a session refresh.
			 *
			 * Runs after the role mapping, also when a deny rule blocks access. At sign-in
			 * the user is not logged in yet, so use `$user` instead of the current user.
			 *
			 * @since 2.7.2
			 *
			 * @param string   $user_login       Username.
			 * @param \WP_User $user             User whose SOL roles were synchronized.
			 * @param array    $role_assignments {
			 *     Current SOL role assignments.
			 *
			 *     @type bool  $available        Whether SOL sent role data. False does not mean that the user has no roles.
			 *     @type array $role_assignments Active assignments with their organisation, organisation unit, role and UTC dates.
			 * }
			 * @param string   $context          Either 'login' or 'refresh'.
			 */
			do_action( 'scouting_oidc_roles_synchronized', $user->user_login, $user, $role_assignments, $refresh ? 'refresh' : 'login' );
		}

		return $mapping;
	}

	/**
	 * Applies the SOL role mapping to the WordPress account.
	 *
	 * @since 2.7.2
	 *
	 * @param int  $user_id WordPress user ID.
	 * @param bool $new_user Whether the account was created during this login.
	 * @param bool $refresh Whether an existing session is being refreshed.
	 * @return true|\WP_Error Whether the role mapping was applied and allowed access.
	 */
	private function scouting_oidc_auth_apply_role_mapping( int $user_id, bool $new_user, bool $refresh ): true|\WP_Error {
		if ( $refresh ) {
			$preview = RolesAuthorization::scouting_oidc_roles_authorization_get_user_preview( $user_id );
			if ( is_wp_error( $preview ) ) {
				return $preview;
			}
			$decision = $preview['decision'];
		} else {
			$decision = RolesAuthorization::scouting_oidc_roles_authorization_get_user_decision( $user_id, $new_user );
		}
		if ( ! $decision['login_allowed'] ) {
			if ( ! RolesAuthorization::scouting_oidc_roles_authorization_revoke_user_access( $user_id ) ) {
				Logger::error( LogComponent::ROLES, 'Could not remove plugin-managed WordPress roles after the SOL role mapping denied access.', $user_id );
			}
			Logger::warning( LogComponent::ROLES, 'Ended existing WordPress sessions because the SOL role mapping does not allow access.', $user_id );
			return new \WP_Error( 'roles_not_allowed', __( 'Your Scouts Online role is not permitted to access this site.', 'scouting-openid-connect' ) );
		}

		if ( ! RolesAuthorization::scouting_oidc_roles_authorization_apply_wordpress_roles( $user_id, $decision['wordpress_roles'] ) ) {
			Logger::error( LogComponent::ROLES, 'Could not apply the SOL role mapping.', $user_id );
			return new \WP_Error( 'roles_mapping_failed', __( 'Your access level could not be updated. Please contact the site administrator.', 'scouting-openid-connect' ) );
		}

		return true;
	}

	/**
	 * Shows role mapping and account errors on the WordPress sign-in screen.
	 *
	 * @since 2.7.2 Reports access denied for either a login or a refreshed session.
	 * @since Unreleased Also reports blocked accounts.
	 *
	 * @param \WP_Error $error Role synchronization or access error.
	 */
	private function scouting_oidc_auth_redirect_access_error( \WP_Error $error ): void {
		$denied = in_array( $error->get_error_code(), array( 'roles_not_allowed', 'account_blocked' ), true );
		ErrorHandler::redirect_to_login_error(
			$denied ? 'access_denied' : 'server_error',
			$error->get_error_message(),
			$denied ? __( 'You are not allowed to sign in to this site.', 'scouting-openid-connect' ) : __( 'We could not complete your sign-in.', 'scouting-openid-connect' ),
			$error->get_error_code()
		);
	}

	/**
	 * Handles failed login.
	 *
	 * @since 1.0.0
	 *
	 * @param string $message the error message.
	 * @return string the HTML for the error message or an empty string if the user is not logged in.
	 */
	public function scouting_oidc_auth_login_failed( string $message ): string {
		// Check if user is logged in.
		if ( ! is_login() ) {
			return $message;
		}

		// Check if error_description, hint, and message are set in the URL.
		if ( ! filter_has_var( INPUT_GET, 'error_description' ) || ! filter_has_var( INPUT_GET, 'hint' ) || ! filter_has_var( INPUT_GET, 'message' ) ) {
			return $message;
		}

		// All raw $_GET reads collected here.
		$error_description_raw = filter_input( INPUT_GET, 'error_description', FILTER_UNSAFE_RAW );
		$error_message_raw     = filter_input( INPUT_GET, 'message', FILTER_UNSAFE_RAW );
		$hint_raw              = filter_input( INPUT_GET, 'hint', FILTER_UNSAFE_RAW );

		// All parameters are sanitized as they may contain untrusted data.
		$error_description = is_string( $error_description_raw ) ? sanitize_text_field( wp_unslash( $error_description_raw ) ) : '';
		$error_message     = is_string( $error_message_raw ) ? sanitize_text_field( wp_unslash( $error_message_raw ) ) : '';
		$hint              = is_string( $hint_raw ) ? sanitize_text_field( wp_unslash( $hint_raw ) ) : '';

		// If the error equals `The user denied the request`, show a translated message.
		if ( 'The user denied the request' === $hint ) {
			Logger::info( LogComponent::AUTH, 'User cancelled the OIDC authentication request' );
			$hint = __( 'The user denied the request', 'scouting-openid-connect' );
		}

		// If $hint contains Details: then put it on a new line and make it bold.
		$details = __( 'Details:', 'scouting-openid-connect' );
		if ( strpos( $hint, $details ) !== false ) {
			$details = explode( $details, $hint );
			$error   = '<div id="login_error" class="notice notice-error"><p><strong>Error: </strong>';
			$error  .= esc_html( $details[0] );
			$error  .= '<br><strong>Details:</strong>';
			$error  .= esc_html( $details[1] );
			$error  .= '</p></div>';
			return $error;
		}

		Logger::error( LogComponent::AUTH, "User failed to login with OIDC: {$error_message} - {$hint}" );

		// Display the error message.
		return '<div id="login_error" class="notice notice-error"><p><strong>Error: </strong>' . esc_html( $hint ) . '</p></div>';
	}

	/**
	 * Queues the login redirect as the last wp_login action.
	 *
	 * Runs when wp_login starts, so the redirect also comes after actions that
	 * other plugins added with the lowest priority, such as a two-factor check.
	 *
	 * @since 2.7.2
	 */
	public function scouting_oidc_auth_queue_login_redirect(): void {
		add_action( 'wp_login', array( $this, 'scouting_oidc_auth_login_redirect' ), PHP_INT_MAX );
	}

	/**
	 * Redirects after login based on settings.
	 *
	 * @since 1.0.0
	 * @since 1.1.0 Added the `$user_login` parameter.
	 * @since 1.2.0 Added support for a custom successful-login redirect.
	 *
	 * @param string $user_login the username of the user logging in.
	 */
	public function scouting_oidc_auth_login_redirect( string $user_login ): void {
		// If a post-login redirect was stored (from a shortcode redirect_back), honor it and exit early.
		$maybe_redirect = $this->oidc_client->get_and_clear_post_login_redirect_from_session();
		if ( is_string( $maybe_redirect ) && '' !== $maybe_redirect ) {
			$safe_redirect = wp_validate_redirect( $maybe_redirect, home_url() );
			wp_safe_redirect( $safe_redirect );
			exit;
		}

		$user = get_user_by( 'login', $user_login );
		if ( ! $user ) {
			return;
		}

		$is_scouting_oidc_user = get_user_meta( $user->ID, 'scouting_oidc_user', true );

		// If the user meta is not set, it will set it to 'false'.
		if ( '' === $is_scouting_oidc_user ) {
			update_user_meta( $user->ID, 'scouting_oidc_user', 'false' );
			$is_scouting_oidc_user = 'false';
		}

		// If redirection is enabled, skip redirect for users not marked as scouting OIDC (non-SOL users).
		if ( get_option( 'scouting_oidc_user_redirect' ) && 'false' === $is_scouting_oidc_user ) {
			return;
		}

		$redirect_setting = get_option( 'scouting_oidc_login_redirect' );
		if ( 'default' === $redirect_setting ) {
			return;
		} elseif ( 'dashboard' === $redirect_setting ) {
			wp_safe_redirect( admin_url() );
			exit;
		} elseif ( 'frontpage' === $redirect_setting ) {
			wp_safe_redirect( home_url() );
			exit;
		} elseif ( 'custom' === $redirect_setting ) {
			$custom_redirect = get_option( 'scouting_oidc_custom_redirect' );
			$safe_redirect   = wp_validate_redirect( $custom_redirect, home_url() );
			wp_safe_redirect( $safe_redirect );
			exit;
		} else {
			return;
		}
	}

	/**
	 * Queues the logout redirect as the last wp_logout action.
	 *
	 * @since 2.7.2
	 */
	public function scouting_oidc_auth_queue_logout_redirect(): void {
		add_action( 'wp_logout', array( $this, 'scouting_oidc_auth_logout_redirect' ), PHP_INT_MAX );
	}

	/**
	 * Redirects after logout based on settings.
	 *
	 * @since 1.0.0
	 * @since 2.1.0 Allowed configured external logout redirect hosts.
	 * @since 2.4.0 Added the `$user_id` parameter.
	 * @since 2.7.2 Ends the SOL session for as long as the WordPress session lasted and discards its SOL credentials.
	 *
	 * @param int $user_id Optional. The logged-out user ID. Default 0.
	 */
	public function scouting_oidc_auth_logout_redirect( int $user_id = 0 ): void {
		$id_token      = null;
		$session_token = wp_get_session_token();
		if ( $user_id > 0 && '' !== $session_token ) {
			$session  = new RefreshSession( $user_id, $session_token );
			$id_token = $session->get_id_token();
			$session->forget();
			$session->forget_id_token();
		}

		$logout_url = esc_url_raw( $this->oidc_client->get_logout_url( $id_token ) );
		$this->oidc_client->clear_stored_id_token();

		$user = null;
		if ( $user_id > 0 ) {
			$found_user = get_user_by( 'ID', $user_id );
			if ( $found_user instanceof \WP_User ) {
				$user = $found_user;
			}
		}

		if ( ! $user ) {
			$current_user = wp_get_current_user();
			if ( $current_user instanceof \WP_User && $current_user->ID > 0 ) {
				$user = $current_user;
			}
		}

		$display_name   = $user instanceof \WP_User && '' !== $user->display_name ? $user->display_name : 'Unknown user';
		$log_user_id    = $user instanceof \WP_User && $user->ID > 0 ? $user->ID : null;
		$log_user_login = $user instanceof \WP_User && '' !== $user->user_login ? $user->user_login : null;

		Logger::info( LogComponent::USER, "User '{$display_name}' logged out", $log_user_id, $log_user_login );

		wp_safe_redirect( $logout_url );
		exit;
	}

	/**
	 * Returns the icon URL.
	 *
	 * @since 1.0.0
	 * @since 2.4.0 Added the `$icon_id` parameter.
	 *
	 * @param string $icon_id Optional. The HTML element ID for the icon. Default 'scouting-oidc-login-img'.
	 * @return string the HTML for the SVG icon or an empty string if the icon cannot be loaded.
	 */
	private function scouting_oidc_auth_icon( string $icon_id = 'scouting-oidc-login-img' ): string {
		// Define the path to the SVG file.
		$svg_file_path = SCOUTING_OIDC_PATH . 'assets/icon.svg';

		// Check if the file exists.
		if ( file_exists( $svg_file_path ) ) {
			// Get the contents of the SVG file.
			$wp_filesystem = new \WP_Filesystem_Direct( null );
			$svg_content   = $wp_filesystem->get_contents( $svg_file_path );

			// Modify the SVG tag to include additional attributes.
			$sanitized_icon_id = sanitize_html_class( $icon_id );
			$svg_attributes    = 'id="' . esc_attr( $sanitized_icon_id ) . '" class="scouting-oidc-login-img" style="width: 2.5rem; height: 2.5rem; margin-right: 10px;" role="img" aria-label="Scouting NL Logo"';
			$svg_content       = preg_replace( '/<svg([^>]+)>/', '<svg\1 ' . $svg_attributes . '>', $svg_content );

			// Return the SVG content.
			return $svg_content;
		}
		Logger::error( LogComponent::ASSETS, "Failed to load scouting SVG icon from path: {$svg_file_path}" );
		return '';
	}

	/**
	 * Returns the allowed SVG tags.
	 *
	 * @since 1.0.0
	 *
	 * @return array the array of allowed SVG tags.
	 */
	private function scouting_oidc_auth_icon_wp_kses_allowed_svg(): array {
		return array(
			'svg'   => array(
				'version'    => true,
				'xmlns'      => true,
				'viewbox'    => true,
				'id'         => true,
				'class'      => true,
				'style'      => true,
				'role'       => true,
				'aria-label' => true,
			),
			'title' => array(),
			'style' => array(),
			'g'     => array(
				'id' => true,
			),
			'path'  => array(
				'id'    => true,
				'class' => true,
				'd'     => true,
			),
		);
	}

	/**
	 * Builds the local wp-login URL that handles the OIDC authorization flow.
	 *
	 * @since 1.0.0
	 * @since 2.6.1 Defers OIDC URL generation until before login form output.
	 *
	 * @param string|null $redirect_after_login Optional. URL to redirect to after login. Default null.
	 * @return string Local OIDC login URL.
	 */
	private function scouting_oidc_auth_login_url( ?string $redirect_after_login = null ): string {
		$query_args = array(
			'action' => self::LOGIN_ACTION,
		);

		if ( is_string( $redirect_after_login ) && '' !== $redirect_after_login ) {
			$query_args[ self::REDIRECT_AFTER_LOGIN_QUERY_ARG ] = $redirect_after_login;
		}

		return esc_url_raw( add_query_arg( $query_args, wp_login_url() ) );
	}

	/**
	 * Gets a validated shortcode post-login redirect from the local OIDC login URL.
	 *
	 * @since 2.6.1 Validates redirect_back data before creating OIDC state.
	 *
	 * @return string|null Valid same-site redirect URL or null.
	 */
	private function scouting_oidc_auth_get_redirect_after_login_from_request(): ?string {
		$redirect_raw = filter_input( INPUT_GET, self::REDIRECT_AFTER_LOGIN_QUERY_ARG, FILTER_UNSAFE_RAW );
		if ( ! is_string( $redirect_raw ) || '' === $redirect_raw ) {
			return null;
		}

		$redirect = wp_validate_redirect( esc_url_raw( wp_unslash( $redirect_raw ) ), '' );
		$home_url = home_url( '/' );

		$redirect_scheme = wp_parse_url( $redirect, PHP_URL_SCHEME );
		$redirect_host   = wp_parse_url( $redirect, PHP_URL_HOST );
		$redirect_port   = wp_parse_url( $redirect, PHP_URL_PORT );
		$home_scheme     = wp_parse_url( $home_url, PHP_URL_SCHEME );
		$home_host       = wp_parse_url( $home_url, PHP_URL_HOST );
		$home_port       = wp_parse_url( $home_url, PHP_URL_PORT );

		if ( ! is_int( $redirect_port ) ) {
			$redirect_port = 'https' === strtolower( (string) $redirect_scheme ) ? 443 : 80;
		}
		if ( ! is_int( $home_port ) ) {
			$home_port = 'https' === strtolower( (string) $home_scheme ) ? 443 : 80;
		}

		if (
			'' !== $redirect
			&& is_string( $redirect_scheme )
			&& is_string( $redirect_host )
			&& is_string( $home_scheme )
			&& is_string( $home_host )
			&& strtolower( $redirect_scheme ) === strtolower( $home_scheme )
			&& strtolower( $redirect_host ) === strtolower( $home_host )
			&& $redirect_port === $home_port
		) {
			return $redirect;
		}

		Logger::warning( LogComponent::AUTH, 'OIDC login request included an invalid post-login redirect URL.' );
		return null;
	}
}
