<?php
/**
 * Plugin Name:       SeeReal Signup Guard
 * Plugin URI:        https://github.com/SeeReal-email/integrations/tree/main/wordpress
 * Description:       Blocks throwaway (disposable) email addresses at registration, including brand-new temp-mail domains that blocklists miss. Works with WordPress, WooCommerce and multisite signups.
 * Version:           0.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            SeeReal
 * Author URI:        https://seereal.email
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seereal-signup-guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SEEREAL_SG_VERSION', '0.1.0' );
define( 'SEEREAL_SG_OPTION', 'seereal_signup_guard' );
define( 'SEEREAL_SG_DEFAULT_ENDPOINT', 'https://app.seereal.email/api/v1/check' );

/**
 * Settings with defaults. The API key can also come from wp-config.php:
 * define( 'SEEREAL_API_KEY', 'sr_beta_...' );
 */
function seereal_sg_settings() {
	$defaults = array(
		'api_key'           => '',
		'block_disposable'  => 1,
		'block_undeliverable' => 1,
		'block_typos'       => 1,
		'block_relays'      => 0,
		'protect_wp'        => 1,
		'protect_woo'       => 1,
		'protect_multisite' => 1,
		'timeout'           => 3,
	);
	$saved = get_option( SEEREAL_SG_OPTION, array() );
	$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	if ( defined( 'SEEREAL_API_KEY' ) && SEEREAL_API_KEY ) {
		$settings['api_key'] = SEEREAL_API_KEY;
	}
	return $settings;
}

/**
 * Asks SeeReal about one address. Returns the decoded result array, or null when the check could not run
 * (no key, timeout, network error, quota): the caller then lets the signup through (fail open).
 * Results are cached per address for an hour so a form re-submit does not cost a second check.
 */
function seereal_sg_check( $email ) {
	$settings = seereal_sg_settings();
	$email    = strtolower( trim( (string) $email ) );
	if ( '' === $settings['api_key'] || ! is_email( $email ) ) {
		return null;
	}

	$cache_key = 'seereal_sg_' . md5( $email );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$endpoint = apply_filters( 'seereal_signup_guard_endpoint', SEEREAL_SG_DEFAULT_ENDPOINT );
	$response = wp_remote_post(
		$endpoint,
		array(
			'timeout' => max( 1, min( 10, (int) $settings['timeout'] ) ),
			'headers' => array(
				'Authorization' => 'Bearer ' . $settings['api_key'],
				'Content-Type'  => 'application/json',
				'User-Agent'    => 'SeeReal-WordPress/' . SEEREAL_SG_VERSION,
			),
			'body'    => wp_json_encode( array( 'email' => $email ) ),
		)
	);

	if ( is_wp_error( $response ) ) {
		seereal_sg_log( 'request failed: ' . $response->get_error_message() );
		return null;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 !== $code || ! is_array( $body ) || ! isset( $body['action'] ) ) {
		$reason = is_array( $body ) && isset( $body['error']['code'] ) ? $body['error']['code'] : 'HTTP ' . $code;
		seereal_sg_log( 'check skipped: ' . $reason );
		return null;
	}

	set_transient( $cache_key, $body, HOUR_IN_SECONDS );
	return $body;
}

function seereal_sg_log( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[SeeReal Signup Guard] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/**
 * Turns a SeeReal result into a user-facing error message, or '' when the address may sign up.
 */
function seereal_sg_message_for( $result ) {
	if ( ! is_array( $result ) ) {
		return '';
	}
	$settings = seereal_sg_settings();
	$message  = '';

	if ( ! empty( $result['is_disposable'] ) && $settings['block_disposable'] ) {
		$message = __( 'Please use a permanent email address. Temporary inboxes are not accepted.', 'seereal-signup-guard' );
	} elseif ( ! empty( $result['relay_provider'] ) && $settings['block_relays'] ) {
		$message = __( 'Please use your regular email address instead of a forwarding alias.', 'seereal-signup-guard' );
	} elseif ( 'block' === $result['action'] && $settings['block_undeliverable'] ) {
		$message = __( 'This email domain cannot receive mail. Please check the address.', 'seereal-signup-guard' );
	} elseif ( ! empty( $result['suggestion'] ) && $settings['block_typos'] ) {
		/* translators: %s: suggested email address */
		$message = sprintf( __( 'Did you mean %s? Please check the address.', 'seereal-signup-guard' ), esc_html( $result['suggestion'] ) );
	}

	/**
	 * Filters the error message for a checked address. Return '' to let the signup through.
	 *
	 * @param string $message Error message, or '' to allow.
	 * @param array  $result  SeeReal API result (action, verdict, is_disposable, suggestion, relay_provider, ...).
	 */
	return (string) apply_filters( 'seereal_signup_guard_message', $message, $result );
}

/** Core registration form (wp-login.php?action=register). */
function seereal_sg_registration_errors( $errors, $sanitized_user_login, $user_email ) {
	$settings = seereal_sg_settings();
	if ( $settings['protect_wp'] && ! $errors->get_error_code() ) {
		$message = seereal_sg_message_for( seereal_sg_check( $user_email ) );
		if ( '' !== $message ) {
			$errors->add( 'seereal_email', '<strong>' . esc_html__( 'Error:', 'seereal-signup-guard' ) . '</strong> ' . $message );
		}
	}
	return $errors;
}
add_filter( 'registration_errors', 'seereal_sg_registration_errors', 10, 3 );

/** WooCommerce "My account" and checkout registration. */
function seereal_sg_woocommerce_errors( $errors, $username, $email ) {
	$settings = seereal_sg_settings();
	if ( $settings['protect_woo'] ) {
		$message = seereal_sg_message_for( seereal_sg_check( $email ) );
		if ( '' !== $message ) {
			$errors->add( 'seereal_email', $message );
		}
	}
	return $errors;
}
add_filter( 'woocommerce_registration_errors', 'seereal_sg_woocommerce_errors', 10, 3 );

/** Multisite signups (wp-signup.php). */
function seereal_sg_multisite_signup( $result ) {
	$settings = seereal_sg_settings();
	if ( $settings['protect_multisite'] && isset( $result['user_email'], $result['errors'] ) ) {
		$message = seereal_sg_message_for( seereal_sg_check( $result['user_email'] ) );
		if ( '' !== $message ) {
			$result['errors']->add( 'user_email', $message );
		}
	}
	return $result;
}
add_filter( 'wpmu_validate_user_signup', 'seereal_sg_multisite_signup' );

/* ------------------------------------------------------------------ settings page */

function seereal_sg_admin_menu() {
	add_options_page(
		__( 'SeeReal Signup Guard', 'seereal-signup-guard' ),
		__( 'SeeReal', 'seereal-signup-guard' ),
		'manage_options',
		'seereal-signup-guard',
		'seereal_sg_render_settings'
	);
}
add_action( 'admin_menu', 'seereal_sg_admin_menu' );

function seereal_sg_register_settings() {
	register_setting(
		'seereal_signup_guard',
		SEEREAL_SG_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'seereal_sg_sanitize',
		)
	);
}
add_action( 'admin_init', 'seereal_sg_register_settings' );

function seereal_sg_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$old   = get_option( SEEREAL_SG_OPTION, array() );
	$out   = array();
	$key   = isset( $input['api_key'] ) ? trim( sanitize_text_field( $input['api_key'] ) ) : '';
	// An empty key field keeps the stored key, so the key never has to be shown again.
	$out['api_key'] = '' !== $key ? $key : ( is_array( $old ) && isset( $old['api_key'] ) ? $old['api_key'] : '' );
	foreach ( array( 'block_disposable', 'block_undeliverable', 'block_typos', 'block_relays', 'protect_wp', 'protect_woo', 'protect_multisite' ) as $flag ) {
		$out[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
	}
	$out['timeout'] = isset( $input['timeout'] ) ? max( 1, min( 10, (int) $input['timeout'] ) ) : 3;
	return $out;
}

function seereal_sg_render_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s        = seereal_sg_settings();
	$from_cfg = defined( 'SEEREAL_API_KEY' ) && SEEREAL_API_KEY;
	$test     = null;
	if ( isset( $_POST['seereal_sg_test'] ) && check_admin_referer( 'seereal_sg_test' ) ) {
		$address = isset( $_POST['seereal_sg_test_email'] ) ? sanitize_email( wp_unslash( $_POST['seereal_sg_test_email'] ) ) : '';
		delete_transient( 'seereal_sg_' . md5( strtolower( $address ) ) );
		$test = array( 'email' => $address, 'result' => seereal_sg_check( $address ) );
	}
	$flags = array(
		'block_disposable'    => __( 'Block throwaway (disposable) addresses', 'seereal-signup-guard' ),
		'block_undeliverable' => __( 'Block domains that cannot receive mail', 'seereal-signup-guard' ),
		'block_typos'         => __( 'Stop typos like gmial.com and suggest the fix', 'seereal-signup-guard' ),
		'block_relays'        => __( 'Also block privacy relays (Hide My Email, Firefox Relay). Not recommended: they forward to real people.', 'seereal-signup-guard' ),
		'protect_wp'          => __( 'Protect the WordPress registration form', 'seereal-signup-guard' ),
		'protect_woo'         => __( 'Protect WooCommerce registration', 'seereal-signup-guard' ),
		'protect_multisite'   => __( 'Protect multisite signups', 'seereal-signup-guard' ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'SeeReal Signup Guard', 'seereal-signup-guard' ); ?></h1>
		<p><?php esc_html_e( 'Checks every new signup email with SeeReal. If the check fails or times out, the signup goes through, so your forms never break.', 'seereal-signup-guard' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'seereal_signup_guard' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="seereal_sg_key"><?php esc_html_e( 'API key', 'seereal-signup-guard' ); ?></label></th>
					<td>
						<?php if ( $from_cfg ) : ?>
							<p><?php esc_html_e( 'Set in wp-config.php (SEEREAL_API_KEY).', 'seereal-signup-guard' ); ?></p>
						<?php else : ?>
							<input type="password" id="seereal_sg_key" name="<?php echo esc_attr( SEEREAL_SG_OPTION ); ?>[api_key]" value="" class="regular-text" autocomplete="off"
								placeholder="<?php echo esc_attr( $s['api_key'] ? __( 'Key saved. Leave empty to keep it.', 'seereal-signup-guard' ) : 'sr_beta_...' ); ?>" />
							<p class="description"><?php esc_html_e( 'Get a free beta key at seereal.email/get-key.', 'seereal-signup-guard' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<?php foreach ( $flags as $flag => $label ) : ?>
					<tr>
						<th scope="row"></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( SEEREAL_SG_OPTION . '[' . $flag . ']' ); ?>" value="1" <?php checked( 1, (int) $s[ $flag ] ); ?> /> <?php echo esc_html( $label ); ?></label></td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="seereal_sg_timeout"><?php esc_html_e( 'Timeout (seconds)', 'seereal-signup-guard' ); ?></label></th>
					<td><input type="number" min="1" max="10" id="seereal_sg_timeout" name="<?php echo esc_attr( SEEREAL_SG_OPTION ); ?>[timeout]" value="<?php echo esc_attr( (int) $s['timeout'] ); ?>" class="small-text" /></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Test an address', 'seereal-signup-guard' ); ?></h2>
		<form method="post">
			<?php wp_nonce_field( 'seereal_sg_test' ); ?>
			<input type="email" name="seereal_sg_test_email" class="regular-text" placeholder="someone@mailinator.com" required />
			<?php submit_button( __( 'Check', 'seereal-signup-guard' ), 'secondary', 'seereal_sg_test', false ); ?>
		</form>
		<?php if ( $test ) : ?>
			<?php if ( null === $test['result'] ) : ?>
				<p><?php esc_html_e( 'The check could not run (no key, quota used up or network error). Signups would go through.', 'seereal-signup-guard' ); ?></p>
			<?php else : ?>
				<?php $msg = seereal_sg_message_for( $test['result'] ); ?>
				<p><strong><?php echo esc_html( $test['email'] ); ?></strong>:
					<?php echo esc_html( $test['result']['verdict'] ?? '' ); ?> &middot;
					<?php echo '' === $msg ? esc_html__( 'allowed', 'seereal-signup-guard' ) : esc_html__( 'blocked', 'seereal-signup-guard' ) . ' &mdash; ' . wp_kses_post( $msg ); ?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}

/** Settings link on the plugins screen. */
function seereal_sg_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=seereal-signup-guard' ) ) . '">' . esc_html__( 'Settings', 'seereal-signup-guard' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'seereal_sg_action_links' );
