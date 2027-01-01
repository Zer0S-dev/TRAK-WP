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

			<section class="trak-profile-section trak-profile-app-passwords">
				<h3><?php esc_html_e( 'App passwords', 'trackserver' ); ?></h3>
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
		<script>
		(function () {
			var root = document.currentScript && document.currentScript.previousElementSibling;
			if (!root || !root.classList.contains('trak-profile')) {
				root = document.querySelector('.trak-profile:last-of-type');
			}
			if (!root) return;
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
			/* Trackserver frontend profile — styles scoped to the shortcode */
			.trak-profile {
				--trak-surface: #fff;
				--trak-surface-soft: #f7f9fc;
				--trak-border: #e2e8f0;
				--trak-text: #172033;
				--trak-muted: #64748b;
				--trak-primary: #176b70;
				--trak-primary-hover: #10565a;
				--trak-danger: #b42318;
				--trak-radius: 14px;
				--trak-shadow: 0 8px 24px rgba(15, 23, 42, .05);
				width: 100%;
				color: var(--trak-text);
				font-size: 15px;
				line-height: 1.55;
		}

			.trak-profile *,
			.trak-profile *::before,
			.trak-profile *::after {
				box-sizing: border-box;
			}

			.trak-profile-section {
				margin: 0 0 24px;
				padding: clamp(18px, 3vw, 28px);
				background: var(--trak-surface);
				border: 1px solid var(--trak-border);
				border-radius: var(--trak-radius);
				box-shadow: var(--trak-shadow);
			}

			.trak-profile-section h3 {
				margin: 0 0 8px;
				color: var(--trak-text);
				font-size: clamp(19px, 2vw, 23px);
				font-weight: 700;
				line-height: 1.25;
				letter-spacing: -.02em;
			}

			.trak-profile-section > p {
				margin: 0 0 18px;
				color: var(--trak-muted);
			}

			.trak-profile-notice {
				margin: 0 0 20px;
				padding: 12px 16px;
				color: #155e63;
				background: #effafa;
				border: 1px solid #b8e3e3;
				border-left: 4px solid var(--trak-primary);
				border-radius: 9px;
			}

			/* App password table */
			.trak-profile-table-wrap {
				width: 100%;
				margin: 18px 0 24px;
				overflow-x: auto;
				border: 1px solid var(--trak-border);
				border-radius: 11px;
				-webkit-overflow-scrolling: touch;
			}

			.trak-profile-table {
				width: 100%;
				min-width: 650px;
				border: 0;
				border-collapse: separate;
				border-spacing: 0;
				background: var(--trak-surface);
			}

			.trak-profile-table th {
				padding: 12px 15px;
				color: #475569;
				background: var(--trak-surface-soft);
				border: 0;
				border-bottom: 1px solid var(--trak-border);
				font-size: 12px;
				font-weight: 700;
				letter-spacing: .045em;
				text-align: left;
				text-transform: uppercase;
				white-space: nowrap;
			}

			.trak-profile-table td {
				padding: 13px 15px;
				border: 0;
				border-bottom: 1px solid #edf1f5;
				color: var(--trak-text);
				text-align: left;
				vertical-align: middle;
			}

			.trak-profile-table tbody tr:last-child td {
				border-bottom: 0;
			}

			.trak-profile-table tbody tr:hover {
				background: #fbfcfe;
			}

			.trak-profile-pass {
				display: inline-block;
				max-width: 190px;
				margin-right: 7px;
				font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
				font-size: 13px;
				overflow-wrap: anywhere;
				vertical-align: middle;
			}

			.trak-profile-inline-form {
				display: inline;
			}

			/* Form controls */
			.trak-profile-add-form {
				padding: 18px;
				background: var(--trak-surface-soft);
				border: 1px solid var(--trak-border);
				border-radius: 11px;
			}

			.trak-profile-add-form > p {
				margin: 0 0 16px;
			}

			.trak-profile-add-form > p > label {
				display: block;
				margin-bottom: 7px;
				color: var(--trak-text);
				font-size: 13px;
				font-weight: 650;
			}

			.trak-profile input[type="text"],
			.trak-profile input[type="password"],
			.trak-profile select {
				min-height: 42px;
				max-width: 100%;
				padding: 9px 12px;
				color: var(--trak-text);
				background: #fff;
				border: 1px solid #cbd5e1;
				border-radius: 8px;
				box-shadow: none;
				font: inherit;
				transition: border-color .18s ease, box-shadow .18s ease;
			}

			.trak-profile input[type="text"]:focus,
			.trak-profile input[type="password"]:focus,
			.trak-profile select:focus {
				border-color: var(--trak-primary);
				outline: 0;
				box-shadow: 0 0 0 3px rgba(23, 107, 112, .13);
			}

			.trak-profile-add-form input[name="password"] {
				width: min(100%, 360px);
				margin: 0 8px 8px 0;
			}

			.trak-profile-add-form fieldset {
				display: flex;
				flex-wrap: wrap;
				align-items: center;
				gap: 10px 22px;
				margin: 14px 0 18px;
				padding: 13px 16px 15px;
				background: #fff;
				border: 1px solid var(--trak-border);
				border-radius: 9px;
			}

			.trak-profile-add-form fieldset legend {
				padding: 0 6px;
				color: #475569;
				font-size: 12px;
				font-weight: 700;
				letter-spacing: .04em;
				text-transform: uppercase;
			}

			.trak-profile-add-form fieldset label {
				display: inline-flex;
				align-items: center;
				gap: 8px;
				margin: 0;
				color: var(--trak-text);
				font-size: 14px;
				cursor: pointer;
			}

			.trak-profile-add-form fieldset input[type="checkbox"] {
				width: 16px;
				height: 16px;
				margin: 0;
				accent-color: var(--trak-primary);
			}

			/* Buttons — scoped to avoid changing the theme globally */
			.trak-profile .button {
				display: inline-flex;
				align-items: center;
				justify-content: center;
				min-height: 38px;
				padding: 8px 13px;
				color: #334155;
				background: #fff;
				border: 1px solid #cbd5e1;
				border-radius: 8px;
				box-shadow: none;
				font-size: 13px;
				font-weight: 650;
				line-height: 1.2;
				text-decoration: none;
				cursor: pointer;
				transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease;
			}

			.trak-profile .button:hover {
				color: #0f172a;
				background: #f8fafc;
				border-color: #94a3b8;
			}

			.trak-profile .button:active {
				transform: translateY(1px);
			}

			.trak-profile .button.button-primary {
				padding-right: 17px;
				padding-left: 17px;
				color: #fff;
				background: var(--trak-primary);
				border-color: var(--trak-primary);
			}

			.trak-profile .button.button-primary:hover {
				color: #fff;
				background: var(--trak-primary-hover);
				border-color: var(--trak-primary-hover);
			}

			/* OsmAnd profile */
			.trak-profile-osmand > p strong {
				color: var(--trak-text);
			}

			.trak-profile-url-row {
				display: grid;
				grid-template-columns: minmax(0, 1fr) auto auto;
				align-items: center;
				gap: 10px 12px;
				margin-top: 12px;
			}

			.trak-profile-url-row code {
				grid-column: 1 / -1;
				display: block;
				width: 100%;
				padding: 13px 15px;
				color: #164e63;
				background: #f1f7f9;
				border: 1px solid #d5e7eb;
				border-radius: 9px;
				font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
				font-size: 12px;
				line-height: 1.6;
				overflow-wrap: anywhere;
				white-space: normal;
			}

			.trak-profile-url-row label {
				margin: 0;
				color: var(--trak-muted);
				font-size: 13px;
				font-weight: 600;
			}

			.trak-profile-url-row select {
				min-width: 150px;
			}

			@media (max-width: 640px) {
				.trak-profile-section {
					padding: 17px;
					border-radius: 11px;
				}

				.trak-profile-add-form {
					padding: 14px;
				}

				.trak-profile-add-form input[name="password"] {
					width: 100%;
					margin: 0 0 9px;
				}

				.trak-profile-url-row {
					grid-template-columns: 1fr;
					align-items: stretch;
				}

				.trak-profile-url-row code {
					grid-column: auto;
				}

				.trak-profile-url-row select {
					width: 100%;
				}
			}

			@media (prefers-reduced-motion: reduce) {
				.trak-profile *,
				.trak-profile *::before,
				.trak-profile *::after {
					transition: none !important;
				}
			}
		</style>
		<?php
		return ob_get_clean();
	}
}
