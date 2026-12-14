<?php
/**
 * Galleries → Contact email: where contact-form messages are emailed, with a test button.
 *
 * Every message is still saved under Galleries → Requests; the email is a copy. Each request
 * remembers whether its email went out, and can be sent again from its Status box.
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const CONTACT_TO_OPTION = 'prexies_contact_to';
const REQUEST_LABELS    = [
	'name'     => 'Name',
	'email'    => 'Email',
	'role'     => 'Role',
	'team'     => 'Team / grad year',
	'gallery'  => 'Gallery',
	'filename' => 'Filename(s)',
	'sport'    => 'Sport',
	'date'     => 'Date(s)',
];

/** The addresses messages go to: the saved list, or the site's admin email when none is saved. */
function contact_recipients(): array {
	$list = array_values( array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', (string) get_option( CONTACT_TO_OPTION, '' ) ) ), 'is_email' ) );
	return $list ?: [ (string) get_option( 'admin_email' ) ];
}

/**
 * Send wp_mail and catch WordPress's reason when it fails.
 *
 * @return true|string True when sent, otherwise the error message.
 */
function send_mail( array $to, string $subject, string $body, array $headers = [] ) {
	$error = '';
	$catch = function ( \WP_Error $e ) use ( &$error ): void {
		$error = $e->get_error_message();
	};
	add_action( 'wp_mail_failed', $catch );
	$ok = wp_mail( $to, $subject, $body, $headers );
	remove_action( 'wp_mail_failed', $catch );
	return $ok ? true : ( $error ?: __( 'The server did not accept the email.', 'prexies-galleries' ) );
}

/** Email a saved request to the contact address(es). Records the result on the request. */
function email_request( int $id ): bool {
	$m     = request_meta( $id );
	$topic = REQUEST_TOPICS[ $m['topic'] ] ?? 'General';
	$lines = [ 'Topic: ' . $topic ];
	foreach ( REQUEST_LABELS as $k => $label ) {
		if ( '' !== $m[ $k ] ) {
			$lines[] = $label . ': ' . $m[ $k ];
		}
	}
	$lines[] = '';
	$lines[] = $m['message'];
	$lines[] = '';
	$lines[] = '—';
	$lines[] = __( 'Reply to this email to answer them directly.', 'prexies-galleries' );
	$lines[] = __( 'Open in WordPress:', 'prexies-galleries' ) . ' ' . admin_url( 'post.php?post=' . $id . '&action=edit' );

	$headers = [];
	if ( is_email( $m['email'] ) ) {
		$name      = str_replace( [ '"', "\r", "\n" ], '', $m['name'] );
		$headers[] = sprintf( 'Reply-To: "%s" <%s>', $name, $m['email'] );
	}
	$to     = contact_recipients();
	$result = send_mail(
		$to,
		sprintf( '[%s] %s from %s', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $topic, $m['name'] ),
		implode( "\n", $lines ),
		$headers
	);
	update_post_meta(
		$id,
		'_px_emailed',
		[
			'ok'    => true === $result,
			'to'    => implode( ', ', $to ),
			'error' => true === $result ? '' : $result,
			'at'    => time(),
		]
	);
	return true === $result;
}

/** Status-box lines: where the email went, or why it failed, and a resend link. */
function render_request_email_status( \WP_Post $post ): void {
	$e      = get_post_meta( $post->ID, '_px_emailed', true );
	$resend = wp_nonce_url( admin_url( 'admin-post.php?action=prexies_request_resend&id=' . $post->ID ), 'prexies_resend_' . $post->ID );
	if ( is_array( $e ) && ! empty( $e['ok'] ) ) {
		/* translators: %s: email address(es) */
		printf( '<p>%s</p>', esc_html( sprintf( __( 'Emailed to %s', 'prexies-galleries' ), $e['to'] ) ) );
	} elseif ( is_array( $e ) ) {
		/* translators: %s: error message */
		printf( '<p style="color:#b32d2e">%s</p>', esc_html( sprintf( __( 'Email failed: %s', 'prexies-galleries' ), $e['error'] ) ) );
	} else {
		printf( '<p>%s</p>', esc_html__( 'Not emailed.', 'prexies-galleries' ) );
	}
	printf( '<p><a href="%s">%s</a></p>', esc_url( $resend ), esc_html__( 'Send email again', 'prexies-galleries' ) );
}

add_action(
	'admin_post_prexies_request_resend',
	function (): void {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'prexies_resend_' . $id );
		if ( ! current_user_can( 'edit_post', $id ) || REQUEST_CPT !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'prexies-galleries' ) );
		}
		email_request( $id );
		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
		exit;
	}
);

/* ------------------------------------------------------------------ */
/* Settings page                                                       */
/* ------------------------------------------------------------------ */
add_action(
	'admin_menu',
	function (): void {
		add_submenu_page( 'edit.php?post_type=' . CPT, __( 'Contact email', 'prexies-galleries' ), __( 'Contact email', 'prexies-galleries' ), 'manage_options', 'prexies-contact-email', __NAMESPACE__ . '\\render_contact_email_page' );
	}
);

function render_contact_email_page(): void {
	$saved  = (string) get_option( CONTACT_TO_OPTION, '' );
	$notice = sanitize_key( $_GET['px'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	$error  = get_transient( 'prexies_contact_test_error' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Contact email', 'prexies-galleries' ); ?></h1>
		<?php if ( 'saved' === $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'prexies-galleries' ); ?></p></div>
		<?php elseif ( 'bad' === $notice ) : ?>
			<div class="notice notice-error"><p><?php esc_html_e( 'That doesn\'t look like an email address. Nothing was saved.', 'prexies-galleries' ); ?></p></div>
		<?php elseif ( 'sent' === $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php
				/* translators: %s: email address(es) */
				echo esc_html( sprintf( __( 'Test email sent to %s. If it doesn\'t arrive in a few minutes, check spam, then see the note below.', 'prexies-galleries' ), implode( ', ', contact_recipients() ) ) );
				?>
			</p></div>
		<?php elseif ( 'failed' === $notice ) : ?>
			<div class="notice notice-error"><p>
				<?php
				/* translators: %s: error message */
				echo esc_html( sprintf( __( 'The test email could not be sent: %s', 'prexies-galleries' ), (string) $error ) );
				?>
			</p></div>
		<?php endif; ?>

		<p><?php esc_html_e( 'Messages from the Contact page are saved under Galleries → Requests and a copy is emailed here. Reply to the email to answer the sender directly.', 'prexies-galleries' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="prexies_contact_email_save">
			<?php wp_nonce_field( 'prexies_contact_email' ); ?>
			<table class="form-table" role="presentation"><tbody>
				<tr>
					<th scope="row"><label for="px-contact-to"><?php esc_html_e( 'Send messages to', 'prexies-galleries' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="px-contact-to" name="contact_to" value="<?php echo esc_attr( $saved ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
						<p class="description"><?php esc_html_e( 'One address, or several separated by commas. Leave empty to use the site\'s admin email (Settings → General).', 'prexies-galleries' ); ?></p>
					</td>
				</tr>
			</tbody></table>
			<p class="submit">
				<?php submit_button( __( 'Save', 'prexies-galleries' ), 'primary', 'save', false ); ?>
				<?php submit_button( __( 'Save and send a test email', 'prexies-galleries' ), 'secondary', 'test', false ); ?>
			</p>
		</form>

		<h2><?php esc_html_e( 'If emails don\'t arrive', 'prexies-galleries' ); ?></h2>
		<p><?php esc_html_e( 'WordPress sends through the web server, and many inboxes treat that as spam or drop it. An SMTP plugin (for example WP Mail SMTP or FluentSMTP) sends through a real mailbox or a mail service instead; once it\'s set up, use the test button again. Every message is saved under Requests either way, so nothing is lost.', 'prexies-galleries' ); ?></p>
	</div>
	<?php
}

add_action(
	'admin_post_prexies_contact_email_save',
	function (): void {
		check_admin_referer( 'prexies_contact_email' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'prexies-galleries' ) );
		}
		$back  = admin_url( 'edit.php?post_type=' . CPT . '&page=prexies-contact-email' );
		$raw   = sanitize_text_field( wp_unslash( $_POST['contact_to'] ?? '' ) );
		$parts = array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', $raw ) ) );
		$good  = array_values( array_unique( array_filter( array_map( 'sanitize_email', $parts ), 'is_email' ) ) );
		if ( $parts && count( $good ) !== count( array_unique( $parts ) ) ) {
			wp_safe_redirect( add_query_arg( 'px', 'bad', $back ) );
			exit;
		}
		update_option( CONTACT_TO_OPTION, implode( ', ', $good ), false );

		if ( isset( $_POST['test'] ) ) {
			$result = send_mail(
				contact_recipients(),
				sprintf( '[%s] %s', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), __( 'Test email', 'prexies-galleries' ) ),
				__( 'This is a test from Galleries → Contact email. If you can read this, contact-form messages will reach you here.', 'prexies-galleries' )
			);
			if ( true !== $result ) {
				set_transient( 'prexies_contact_test_error', $result, 300 );
			}
			wp_safe_redirect( add_query_arg( 'px', true === $result ? 'sent' : 'failed', $back ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'px', 'saved', $back ) );
		exit;
	}
);
