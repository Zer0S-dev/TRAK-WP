<?php
/**
 * Frontend account controls for Trackserver.
 *
 * @package Trackserver
 */

if ( ! defined( 'TRACKSERVER_PLUGIN_DIR' ) ) {
	die( 'No, sorry.' );
}

class Trackserver_Frontend_Profile {

	private $trackserver;

	/**
	 * Register the frontend profile shortcode.
	 *
	 * @param Trackserver $trackserver Main Trackserver instance.
	 */
	public function __construct( $trackserver ) {
		$this->trackserver = $trackserver;
		add_shortcode( 'trak_profile', array( $this, 'render' ) );
	}

	/**
	 * Process a frontend app-password action for the current user.
	 *
	 * @return string Status message.
	 */
	private function process_action() {
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ) || empty( $_POST['trak_profile_action'] ) ) {
			return '';
		}

		if ( ! is_user_logged_in() || ! current_user_can( 'use_trackserver' ) ) {
			return __( 'You are not allowed to manage this Trackserver profile.', 'trackserver' );
		}

		check_admin_referer( 'trak_profile_action', 'trak_profile_nonce' );

		$user_id   = get_current_user_id();
		$action    = sanitize_key( wp_unslash( $_POST['trak_profile_action'] ) );
		$passwords = get_user_meta( $user_id, 'ts_app_passwords', true );
		$passwords = is_array( $passwords ) ? array_values( $passwords ) : array();

		if ( 'add' === $action ) {
			$password = isset( $_POST['password'] ) ? trim( (string) wp_unslash( $_POST['password'] ) ) : '';
			$allowed  = array( 'read', 'write', 'delete' );
			$perms    = isset( $_POST['permission'] ) ? (array) wp_unslash( $_POST['permission'] ) : array();
			$perms    = array_values( array_intersect( array_map( 'sanitize_key', $perms ), $allowed ) );

			if ( '' === $password || empty( $perms ) ) {
				return __( 'Enter a password and select at least one permission.', 'trackserver' );
			}

			foreach ( $passwords as $entry ) {
				if ( isset( $entry['password'] ) && hash_equals( (string) $entry['password'], $password ) ) {
					return __( 'This app password already exists.', 'trackserver' );
				}
			}

			$passwords[] = array(
				'password'    => $password,
				'permissions' => $perms,
				'created'     => wp_date( 'Y-m-d H:i:s' ),
			);
			update_user_meta( $user_id, 'ts_app_passwords', $passwords );
			return __( 'App password added.', 'trackserver' );
		}

		if ( 'delete' === $action ) {
			$id = isset( $_POST['apppass_id'] ) ? absint( $_POST['apppass_id'] ) : -1;
			if ( ! array_key_exists( $id, $passwords ) ) {
				return __( 'App password not found.', 'trackserver' );
			}
			unset( $passwords[ $id ] );
			update_user_meta( $user_id, 'ts_app_passwords', array_values( $passwords ) );
			return __( 'App password deleted.', 'trackserver' );
		}

		return __( 'Unknown profile action.', 'trackserver' );
	}

	/**
	 * Render the app-passwords and OsmAnd sections.
	 *
	 * @return string Shortcode output.
	 */
	public function render() {
		if ( ! is_user_logged_in() ) {
			return '<p class="trak-profile-notice">' . esc_html__( 'Please log in to manage your Trackserver profile.', 'trackserver' ) . '</p>';
		}

		if ( ! current_user_can( 'use_trackserver' ) ) {
			return '<p class="trak-profile-notice">' . esc_html__( 'You do not have permission to manage this Trackserver profile.', 'trackserver' ) . '</p>';
		}

		$message   = $this->process_action();
		$user      = wp_get_current_user();
		$passwords = get_user_meta( $user->ID, 'ts_app_passwords', true );
		$passwords = is_array( $passwords ) ? array_values( $passwords ) : array();

		$base_url = site_url( null ) . $this->trackserver->url_prefix;
		$slug     = isset( $this->trackserver->options['trackserver_slug'] ) ? $this->trackserver->options['trackserver_slug'] : 'trackserver';
		$osmand   = trailingslashit( $base_url . '/' . $slug . '/' . rawurlencode( $user->user_login ) . '/**********' );
		$osmand  .= '?lat={0}&lon={1}&timestamp={2}&altitude={4}&speed={5}&bearing={6}';

		ob_start();
		?>
		<div class="trak-profile">
			<?php if ( '' !== $message ) : ?>
				<p class="trak-profile-notice" role="status"><?php echo esc_html( $message ); ?></p>
			<?php endif; ?>

			<div class="accordion-item trak-profile-accordion-item">
				<div class="accordion-button">
					<div class="h6 accordion-header"><?php esc_html_e( 'App passwords', 'trackserver' ); ?></div>
					<button type="button" class="icon-button -extra-small trak-profile-accordion-toggle" aria-label="<?php echo esc_attr__( 'Toggle App passwords', 'trackserver' ); ?>" aria-expanded="true"><i class="icon"></i></button>
				</div>
				<div class="accordion-collapse" style="display:block;">
					<div class="accordion-body">
						<section class="trak-profile-section trak-profile-app-passwords">
				<p><?php esc_html_e( 'App passwords can be used by supported tracking apps. Permissions control whether a password can read, write or delete tracks.', 'trackserver' ); ?></p>
				<div class="trak-profile-table-wrap">
					<table class="trak-profile-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Password', 'trackserver' ); ?></th>
								<th><?php esc_html_e( 'Read', 'trackserver' ); ?></th>
								<th><?php esc_html_e( 'Write', 'trackserver' ); ?></th>
								<th><?php esc_html_e( 'Delete', 'trackserver' ); ?></th>
								<th><?php esc_html_e( 'Created', 'trackserver' ); ?></th>
								<th><?php esc_html_e( 'Operations', 'trackserver' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $passwords ) ) : ?>
								<tr><td colspan="6"><?php esc_html_e( 'No app passwords have been created.', 'trackserver' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $passwords as $index => $entry ) :
									$pass  = isset( $entry['password'] ) ? (string) $entry['password'] : '';
									$perms = isset( $entry['permissions'] ) && is_array( $entry['permissions'] ) ? $entry['permissions'] : array();
									$created = isset( $entry['created'] ) ? $entry['created'] : __( 'Unknown', 'trackserver' );
									?>
									<tr>
										<td>
											<span class="trak-profile-pass" data-password="<?php echo esc_attr( $pass ); ?>">••••••••••</span>
											<button type="button" class="trak-profile-toggle button"><?php esc_html_e( 'View', 'trackserver' ); ?></button>
										</td>
										<td><?php echo in_array( 'read', $perms, true ) ? esc_html__( 'Yes', 'trackserver' ) : '-'; ?></td>
										<td><?php echo in_array( 'write', $perms, true ) ? esc_html__( 'Yes', 'trackserver' ) : '-'; ?></td>
										<td><?php echo in_array( 'delete', $perms, true ) ? esc_html__( 'Yes', 'trackserver' ) : '-'; ?></td>
										<td><?php echo esc_html( $created ); ?></td>
										<td>
											<form method="post" class="trak-profile-inline-form">
												<?php wp_nonce_field( 'trak_profile_action', 'trak_profile_nonce' ); ?>
												<input type="hidden" name="trak_profile_action" value="delete">
												<input type="hidden" name="apppass_id" value="<?php echo esc_attr( $index ); ?>">
												<button type="submit" class="button" onclick="return confirm('<?php echo esc_js( __( 'Delete this app password?', 'trackserver' ) ); ?>');"><?php esc_html_e( 'Delete', 'trackserver' ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>

				<form method="post" class="trak-profile-add-form">
					<?php wp_nonce_field( 'trak_profile_action', 'trak_profile_nonce' ); ?>
					<input type="hidden" name="trak_profile_action" value="add">
					<p>
						<label for="trak-profile-password"><?php esc_html_e( 'New app password', 'trackserver' ); ?></label><br>
						<input id="trak-profile-password" name="password" type="password" autocomplete="new-password" required>
						<button type="button" class="button" id="trak-profile-generate"><?php esc_html_e( 'Generate', 'trackserver' ); ?></button>
						<button type="button" class="button" id="trak-profile-show"><?php esc_html_e( 'View', 'trackserver' ); ?></button>
					</p>
					<fieldset>
						<legend><?php esc_html_e( 'Permissions', 'trackserver' ); ?></legend>
						<label><input type="checkbox" name="permission[]" value="read"> Read</label>
						<label><input type="checkbox" name="permission[]" value="write" checked> Write</label>
						<label><input type="checkbox" name="permission[]" value="delete"> Delete</label>
					</fieldset>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Add app password', 'trackserver' ); ?></button></p>
				</form>
						</section>
					</div>
				</div>
			</div>

			<div class="accordion-item trak-profile-accordion-item">
				<div class="accordion-button">
					<div class="h6 accordion-header"><?php esc_html_e( 'OsmAnd profile', 'trackserver' ); ?></div>
					<button type="button" class="icon-button -extra-small trak-profile-accordion-toggle" aria-label="<?php echo esc_attr__( 'Toggle OsmAnd profile', 'trackserver' ); ?>" aria-expanded="false"><i class="icon"></i></button>
				</div>
				<div class="accordion-collapse" style="display:none;">
					<div class="accordion-body">
						<section class="trak-profile-section trak-profile-osmand">
				<h3><?php esc_html_e( 'OsmAnd profile', 'trackserver' ); ?></h3>
				<p><strong><?php esc_html_e( 'Online tracking web address:', 'trackserver' ); ?></strong></p>
				<div class="trak-profile-url-row">
					<code id="trak-profile-osmand-url"><?php echo esc_html( $osmand ); ?></code>
					<label for="trak-profile-osmand-password"><?php esc_html_e( 'Password to include:', 'trackserver' ); ?></label>
					<select id="trak-profile-osmand-password" <?php disabled( empty( $passwords ) ); ?>>
						<?php foreach ( $passwords as $index => $entry ) :
							$copy_password = isset( $entry['password'] ) ? (string) $entry['password'] : '';
							if ( '' === $copy_password ) {
								continue;
						}
						$copy_created = isset( $entry['created'] ) ? $entry['created'] : sprintf( __( 'Password %d', 'trackserver' ), $index + 1 );
						?>
						<option value="<?php echo esc_attr( $copy_password ); ?>"><?php echo esc_html( $copy_created ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button" id="trak-profile-copy-url" <?php disabled( empty( $passwords ) ); ?>><?php esc_html_e( 'Copy', 'trackserver' ); ?></button>
				</div>
				<?php if ( empty( $passwords ) ) : ?>
					<p><?php esc_html_e( 'Create an app password first to copy the URL with credentials.', 'trackserver' ); ?></p>
				<?php endif; ?>
						</section>
					</div>
				</div>
			</div>
		</div>
		<script>
		(function () {
			var root = document.currentScript && document.currentScript.previousElementSibling;
			if (!root || !root.classList.contains('trak-profile')) {
				root = document.querySelector('.trak-profile:last-of-type');
			}
			if (!root) return;
			root.querySelectorAll('.trak-profile-accordion-item').forEach(function (item) {
				var toggle = item.querySelector('.trak-profile-accordion-toggle');
				var panel = item.querySelector('.accordion-collapse');
				var header = item.querySelector('.accordion-button');
				if (!toggle || !panel || !header) return;
				function setOpen(open) {
					panel.style.display = open ? 'block' : 'none';
					toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
					item.classList.toggle('is-open', open);
				}
				toggle.addEventListener('click', function () { setOpen(panel.style.display === 'none'); });
				header.addEventListener('click', function (event) {
					if (event.target.closest('button')) return;
					setOpen(panel.style.display === 'none');
				});
			});
			root.querySelectorAll('.trak-profile-toggle').forEach(function (button) {
				button.addEventListener('click', function () {
					var field = button.parentNode.querySelector('.trak-profile-pass');
					var shown = field.getAttribute('data-shown') === '1';
					field.textContent = shown ? '••••••••••' : field.getAttribute('data-password');
					field.setAttribute('data-shown', shown ? '0' : '1');
					button.textContent = shown ? '<?php echo esc_js( __( 'View', 'trackserver' ) ); ?>' : '<?php echo esc_js( __( 'Hide', 'trackserver' ) ); ?>';
				});
			});
			var password = root.querySelector('#trak-profile-password');
			var show = root.querySelector('#trak-profile-show');
			var generate = root.querySelector('#trak-profile-generate');
			if (show && password) show.addEventListener('click', function () {
				password.type = password.type === 'password' ? 'text' : 'password';
			});
			if (generate && password) generate.addEventListener('click', function () {
				var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%';
				var value = '';
				var random = new Uint32Array(24);
				if (window.crypto && window.crypto.getRandomValues) {
					window.crypto.getRandomValues(random);
					for (var i = 0; i < random.length; i++) value += chars.charAt(random[i] % chars.length);
				} else {
					for (var j = 0; j < 24; j++) value += chars.charAt(Math.floor(Math.random() * chars.length));
				}
				password.value = value;
				password.type = 'text';
			});
			var copy = root.querySelector('#trak-profile-copy-url');
			var url = root.querySelector('#trak-profile-osmand-url');
			var passwordSelect = root.querySelector('#trak-profile-osmand-password');
			if (copy && url && passwordSelect) copy.addEventListener('click', function () {
				var value = url.textContent.replace('/**********/', '/' + encodeURIComponent(passwordSelect.value) + '/');
				if (navigator.clipboard && window.isSecureContext) {
					navigator.clipboard.writeText(value).then(function () { copy.textContent = '<?php echo esc_js( __( 'Copied', 'trackserver' ) ); ?>'; });
				} else {
					var input = document.createElement('textarea');
					input.value = value;
					root.appendChild(input);
					input.select();
					document.execCommand('copy');
					input.remove();
					copy.textContent = '<?php echo esc_js( __( 'Copied', 'trackserver' ) ); ?>';
				}
			});
		}());
		</script>
		<style>
			.trak-profile { max-width: 100%; }
			.trak-profile-accordion-item { border: 1px solid #ddd; border-radius: 4px; margin: 0 0 .75rem; overflow: hidden; }
			.trak-profile-accordion-item .accordion-button { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .85rem 1rem; cursor: pointer; }
			.trak-profile-accordion-item .accordion-header { margin: 0; }
			.trak-profile-accordion-item .accordion-collapse { padding: 0 1rem; }
			.trak-profile-accordion-item .accordion-body { padding: .25rem 0 1rem; }
			.trak-profile-accordion-item .trak-profile-section { margin: 0; }
			.trak-profile-accordion-item .trak-profile-accordion-toggle { flex: 0 0 auto; }
			.trak-profile-section { margin: 0 0 2rem; }
			.trak-profile-table-wrap { overflow-x: auto; }
			.trak-profile-table { width: 100%; border-collapse: collapse; }
			.trak-profile-table th, .trak-profile-table td { padding: .65rem; border-bottom: 1px solid #ddd; text-align: left; }
			.trak-profile-pass { display: inline-block; margin-right: .4rem; overflow-wrap: anywhere; }
			.trak-profile-inline-form { display: inline; }
			.trak-profile-add-form fieldset label { margin-right: 1rem; }
			.trak-profile-url-row { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; }
			.trak-profile-url-row code { flex: 1 1 24rem; overflow-wrap: anywhere; white-space: normal; }
		</style>
		<?php
		return ob_get_clean();
	}
}
