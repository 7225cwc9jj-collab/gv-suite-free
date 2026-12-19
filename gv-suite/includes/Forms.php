<?php
/**
 * Contact and quote forms with stable field identifiers.
 *
 * @package GVSuite
 * @license GPL-2.0-or-later
 */

namespace GVSuite;

defined( 'ABSPATH' ) || exit;

final class Forms {
	private const OPTION   = 'gv_suite_forms';
	private const LIMITS   = [ 'name' => 120, 'email' => 254, 'vehicle' => 120, 'service' => 120, 'message' => 4000 ];
	private const REQUIRED = [ 'name', 'email', 'message' ];

	public static function boot(): void {
		add_shortcode( 'gv_form', [ self::class, 'shortcode' ] );
		add_action( 'admin_post_gv_suite_create_form', [ self::class, 'create' ] );
		add_action( 'admin_post_gv_suite_save_form', [ self::class, 'save' ] );
		add_action( 'admin_enqueue_scripts', static function () {
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			if ( 'gv-suite' === $page && 'forms' === $tab ) {
				self::assets();
			}
		} );
		add_action( 'template_redirect', static function () {
			// A POST response can contain personal details when a field needs correcting.
			if ( self::is_post() && isset( $_POST['gv_form'] ) ) {
				nocache_headers();
			}
		}, 1 );
	}

	private static function is_post(): bool {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
	}

	private static function assets(): void {
		wp_enqueue_style( 'gv-suite-forms', plugins_url( 'assets/forms.css', GV_SUITE_FILE ), [], GV_SUITE_VERSION );
		wp_enqueue_script( 'gv-suite-forms', plugins_url( 'assets/forms.js', GV_SUITE_FILE ), [], GV_SUITE_VERSION, true );
	}

	private static function types(): array {
		return [ 'contact' => __( 'Contact', 'gv-suite' ), 'quote' => __( 'Request a quote', 'gv-suite' ) ];
	}

	/** Available embeds for the block editor. Never include notification addresses. */
	public static function choices( bool $include_paused = false ): array {
		$templates = self::types();
		$choices   = $templates;
		foreach ( (array) get_option( self::OPTION, [] ) as $slug => $form ) {
			if ( is_string( $slug ) && preg_match( '/^form-[a-z0-9][a-z0-9-]{0,47}$/D', $slug )
				&& is_string( $form['template'] ?? null ) && isset( $templates[ $form['template'] ] )
				&& is_string( $form['name'] ?? null ) && '' !== $form['name']
				&& ( $include_paused || empty( $form['paused'] ) ) ) {
				$choices[ $slug ] = $form['name'];
			}
		}
		return $choices;
	}

	/** Preserve the original template for mail, saved events and field validation. */
	private static function template( string $slug ): string {
		return self::custom( $slug ) ? get_option( self::OPTION, [] )[ $slug ]['template'] : $slug;
	}

	private static function custom( string $slug ): bool {
		return str_starts_with( $slug, 'form-' );
	}

	private static function revision( string $slug ): string {
		$form = get_option( self::OPTION, [] )[ $slug ] ?? [];
		return wp_hash( $slug . '|' . wp_json_encode( $form ) );
	}

	private static function defaults( string $type ): array {
		$labels = [
			'name'  => __( 'Your name', 'gv-suite' ),
			'email' => __( 'Email address', 'gv-suite' ),
		];
		if ( 'quote' === $type ) {
			$labels['vehicle'] = __( 'Vehicle make and model', 'gv-suite' );
			$labels['service'] = __( 'Service needed', 'gv-suite' );
		}
		$labels['message'] = __( 'Message', 'gv-suite' );
		return $labels;
	}

	private static function config( string $type ): array {
		$saved    = get_option( self::OPTION, [] )[ $type ] ?? [];
		$defaults = self::defaults( self::template( $type ) );
		$labels   = [];
		foreach ( (array) ( $saved['labels'] ?? [] ) as $key => $label ) {
			if ( isset( $defaults[ $key ] ) ) {
				// A null label preserves the chosen position and follows the visitor's locale.
				$labels[ $key ] = is_string( $label ) && '' !== trim( $label ) ? $label : $defaults[ $key ];
			}
		}
		return [
			'labels'    => $labels + $defaults,
			'required'  => array_fill_keys( self::REQUIRED, true ) + (array) ( $saved['required'] ?? [] ),
			'recipient' => is_string( $saved['recipient'] ?? null ) ? $saved['recipient'] : '',
			'paused'    => ! empty( $saved['paused'] ),
		];
	}

	private static function valid_email( string $email ): bool {
		return strlen( $email ) <= self::LIMITS['email'] && is_email( $email ) && sanitize_email( $email ) === $email;
	}

	public static function notices(): array {
		return [
			'forms_saved'    => [ 'success', __( 'Form saved. Pages using its shortcode now use these settings.', 'gv-suite' ) ],
			'forms_created'  => [ 'success', __( 'Form created. Review the notification address before publishing its shortcode.', 'gv-suite' ) ],
			'forms_name'     => [ 'error', __( 'Choose an unused form name of up to 60 characters and a valid source form.', 'gv-suite' ) ],
			'forms_stale'    => [ 'error', __( 'The form changed while you were editing. Review the latest settings and try again.', 'gv-suite' ) ],
			'forms_invalid'  => [ 'error', __( 'No changes saved. Check the notification address, enter every label and use each position once.', 'gv-suite' ) ],
			'forms_failed'   => [ 'error', __( 'WordPress could not save the form. Please try again.', 'gv-suite' ) ],
		];
	}

	private static function check_access(): void {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_post()
			|| ! is_string( $_POST['_wpnonce'] ?? null ) ) {
			wp_die( esc_html__( 'You cannot change these settings.', 'gv-suite' ), '', [ 'response' => 403 ] );
		}
	}

	public static function create(): void {
		self::check_access();
		check_admin_referer( 'gv_suite_create_form_' . get_current_blog_id() );
		$source  = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$name    = is_string( $_POST['form_name'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['form_name'] ) ) : '';
		$choices = self::choices( true );
		if ( ! isset( $choices[ $source ] ) || '' === $name
			|| mb_strlen( $name, 'UTF-8' ) > 60 || in_array( $name, $choices, true ) ) {
			Core::back( 'forms', 'forms_name' );
		}

		// Keep the shortcode ASCII even when the form name uses a different script.
		$base  = trim( substr( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $name ) ) ), 0, 48 ), '-' );
		$slug  = 'form-' . ( '' === $base ? substr( hash( 'sha256', $name ), 0, 12 ) : $base );
		$forms = (array) get_option( self::OPTION, [] );
		if ( isset( $forms[ $slug ] ) ) {
			$slug = 'form-' . substr( $base, 0, 35 ) . '-' . substr( hash( 'sha256', $name ), 0, 12 );
			if ( '' === $base || isset( $forms[ $slug ] ) ) {
				Core::back( 'forms', 'forms_name' );
			}
		}

		// Copy the saved label overrides, preserving locale-aware defaults and field order.
		// Start with the site admin address so an old recipient never silently gets a new form.
		$forms[ $slug ] = [
			'name'      => $name,
			'template'  => self::template( $source ),
			'labels'    => $forms[ $source ]['labels'] ?? [],
			'required'  => $forms[ $source ]['required'] ?? [],
			'recipient' => '',
			'paused'    => false,
		];
		if ( ! update_option( self::OPTION, $forms, false ) ) {
			Core::back( 'forms', 'forms_failed' );
		}
		Core::back( 'forms', 'forms_created', [ 'type' => $slug ] );
	}

	public static function save(): void {
		self::check_access();
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		if ( ! isset( self::choices( true )[ $type ] ) ) {
			Core::back( 'forms', 'forms_invalid' );
		}
		check_admin_referer( 'gv_suite_save_form_' . $type . '_' . get_current_blog_id() );

		$args     = [ 'type' => $type ];
		$revision = isset( $_POST['gv_revision'] ) ? sanitize_text_field( wp_unslash( $_POST['gv_revision'] ) ) : '';
		if ( ! hash_equals( self::revision( $type ), $revision ) ) {
			Core::back( 'forms', 'forms_stale', $args );
		}
		$recipient = isset( $_POST['recipient'] ) ? wp_unslash( $_POST['recipient'] ) : null;
		$labels    = isset( $_POST['labels'] ) ? wp_unslash( $_POST['labels'] ) : null;
		$order     = isset( $_POST['order'] ) ? wp_unslash( $_POST['order'] ) : null;
		$posted    = isset( $_POST['required'] ) ? wp_unslash( $_POST['required'] ) : [];
		if ( ! is_string( $recipient ) || ! is_array( $labels ) || ! is_array( $order ) || ! is_array( $posted ) ) {
			Core::back( 'forms', 'forms_invalid', $args );
		}
		$recipient = trim( $recipient );
		if ( '' !== $recipient && ! self::valid_email( $recipient ) ) {
			Core::back( 'forms', 'forms_invalid', $args );
		}

		$defaults  = self::defaults( self::template( $type ) );
		$positions = [];
		$slots     = array_map( 'strval', range( 1, count( $defaults ) ) );
		$required  = [];
		foreach ( $defaults as $key => $default ) {
			$label = is_string( $labels[ $key ] ?? null ) ? sanitize_text_field( $labels[ $key ] ) : '';
			$slot  = $order[ $key ] ?? '';
			if ( '' === $label || mb_strlen( $label, 'UTF-8' ) > 80 || ! is_string( $slot )
				|| ! in_array( $slot, $slots, true )
				|| isset( $positions[ $slot ] ) ) {
				Core::back( 'forms', 'forms_invalid', $args );
			}
			$positions[ $slot ] = [ $key => $label === $default ? null : $label ];
			if ( ! in_array( $key, self::REQUIRED, true ) && '1' === ( $posted[ $key ] ?? null ) ) {
				$required[ $key ] = true;
			}
		}
		ksort( $positions );
		$forms          = (array) get_option( self::OPTION, [] );
		$existing       = $forms[ $type ] ?? [];
		$forms[ $type ] = [
			'labels'    => array_merge( ...$positions ),
			'required'  => $required,
			'recipient' => $recipient,
		];
		if ( self::custom( $type ) ) {
			$forms[ $type ]['name']     = $existing['name'];
			$forms[ $type ]['template'] = $existing['template'];
			$forms[ $type ]['paused']   = isset( $_POST['paused'] ) && '1' === sanitize_key( wp_unslash( $_POST['paused'] ) );
		}
		if ( ! update_option( self::OPTION, $forms, false ) && get_option( self::OPTION ) !== $forms ) {
			Core::back( 'forms', 'forms_failed', $args );
		}
		Core::back( 'forms', 'forms_saved', $args );
	}

	public static function render(): void {
		$types    = self::choices( true );
		$selected = is_string( $_GET['type'] ?? null ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$type     = isset( $types[ $selected ] ) ? $selected : 'contact';
		$config   = self::config( $type );
		$defaults = self::defaults( self::template( $type ) );
		$embed    = '[gv_form type="' . $type . '"]';
		?>
		<div class="gvs-stack gvs-form-editor">
			<div class="gvs-card gvs-stack">
				<form class="gvs-row" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="gv-suite">
					<input type="hidden" name="tab" value="forms">
					<label for="gvs-form-picker"><?php esc_html_e( 'Choose a form', 'gv-suite' ); ?></label>
					<select name="type" id="gvs-form-picker">
						<?php $active = self::choices(); ?>
						<?php foreach ( $types as $key => $title ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $type ); ?>><?php echo esc_html( $title ); ?><?php if ( ! isset( $active[ $key ] ) ) { echo ' ' . esc_html__( '(paused)', 'gv-suite' ); } ?></option>
						<?php endforeach; ?>
					</select>
					<button class="button" type="submit"><?php esc_html_e( 'Open form', 'gv-suite' ); ?></button>
				</form>
				<details>
					<summary><?php esc_html_e( 'Create a form', 'gv-suite' ); ?></summary>
					<form class="gvs-stack" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<input type="hidden" name="action" value="gv_suite_create_form">
						<?php wp_nonce_field( 'gv_suite_create_form_' . get_current_blog_id() ); ?>
						<p id="gvs-form-hint"><?php esc_html_e( 'The name is public. Each form gets its own shortcode. We copy the saved fields and use the site administrator as the initial recipient.', 'gv-suite' ); ?></p>
						<div class="gvs-row">
							<label class="gvs-field">
								<?php esc_html_e( 'Form name', 'gv-suite' ); ?>
								<input type="text" name="form_name" maxlength="60" required aria-describedby="gvs-form-hint">
							</label>
							<label class="gvs-field">
								<?php esc_html_e( 'Copy fields from', 'gv-suite' ); ?>
								<select name="source">
									<?php foreach ( $types as $key => $title ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $type ); ?>><?php echo esc_html( $title ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<button class="button button-primary" type="submit"><?php esc_html_e( 'Create form', 'gv-suite' ); ?></button>
						</div>
					</form>
				</details>
			</div>
			<div class="gvs-grid">
				<form class="gvs-card gvs-stack" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="gv_suite_save_form">
					<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
					<input type="hidden" name="gv_revision" value="<?php echo esc_attr( self::revision( $type ) ); ?>">
					<?php wp_nonce_field( 'gv_suite_save_form_' . $type . '_' . get_current_blog_id() ); ?>
					<h2><?php echo esc_html( $types[ $type ] ); ?></h2>
					<p class="gvs-muted"><?php esc_html_e( 'Edit the labels and choose a position for each field. Existing enquiries keep their original answers.', 'gv-suite' ); ?></p>
					<?php $position = 0; ?>
					<?php foreach ( $config['labels'] as $key => $label ) : ?>
						<div class="gvs-editor-field" data-gvs-key="<?php echo esc_attr( $key ); ?>">
							<label class="gvs-field">
								<?php echo esc_html( $defaults[ $key ] ); ?>
								<input type="text" name="labels[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $label ); ?>" maxlength="80" required>
							</label>
							<label class="gvs-field">
								<?php esc_html_e( 'Position', 'gv-suite' ); ?>
								<span class="screen-reader-text"><?php echo esc_html( $defaults[ $key ] ); ?></span>
								<select name="order[<?php echo esc_attr( $key ); ?>]">
									<?php ++$position; ?>
									<?php for ( $i = 1; $i <= count( $defaults ); $i++ ) : ?>
										<option value="<?php echo (int) $i; ?>" <?php selected( $position, $i ); ?>><?php echo (int) $i; ?></option>
									<?php endfor; ?>
								</select>
							</label>
							<?php if ( ! in_array( $key, self::REQUIRED, true ) ) : ?>
								<label class="gvs-requirement">
									<input type="checkbox" name="required[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $config['required'][ $key ] ) ); ?>>
									<?php esc_html_e( 'Required', 'gv-suite' ); ?>
									<span class="screen-reader-text"><?php echo esc_html( $defaults[ $key ] ); ?></span>
								</label>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
					<label class="gvs-field">
						<?php esc_html_e( 'Notification email', 'gv-suite' ); ?>
						<input type="email" name="recipient" maxlength="254" value="<?php echo esc_attr( $config['recipient'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" aria-describedby="gvs-recipient-help">
					</label>
					<p id="gvs-recipient-help" class="gvs-muted"><?php esc_html_e( 'Leave blank to notify the site administrator. Only site administrators can read the enquiry in the inbox.', 'gv-suite' ); ?></p>
					<?php if ( self::custom( $type ) ) : ?>
						<label>
							<input type="checkbox" name="paused" value="1" <?php checked( $config['paused'] ); ?>>
							<?php esc_html_e( 'Pause this form on all pages and keep its settings and enquiries', 'gv-suite' ); ?>
						</label>
					<?php endif; ?>
					<div><button type="submit" class="button button-primary"><?php esc_html_e( 'Save form', 'gv-suite' ); ?></button></div>
				</form>
				<div class="gvs-stack">
					<section class="gvs-card">
						<h2><?php esc_html_e( 'Add to a page', 'gv-suite' ); ?></h2>
						<?php if ( $config['paused'] ) : ?>
							<p><?php esc_html_e( 'This form is paused. Clear the pause checkbox and save to display it again.', 'gv-suite' ); ?></p>
						<?php else : ?>
							<p><?php esc_html_e( 'Choose this form in a GV Suite Form block or paste the code below into a Shortcode block.', 'gv-suite' ); ?></p>
						<?php endif; ?>
						<div class="gvs-row">
							<input type="text" readonly value="<?php echo esc_attr( $embed ); ?>" aria-label="<?php esc_attr_e( 'Form shortcode', 'gv-suite' ); ?>" size="27">
							<button type="button" class="button gvs-copy" hidden data-copied="<?php esc_attr_e( 'Copied', 'gv-suite' ); ?>" data-selected="<?php esc_attr_e( 'Shortcode selected. Copy it with your keyboard.', 'gv-suite' ); ?>"><?php esc_html_e( 'Copy shortcode', 'gv-suite' ); ?></button>
							<span role="status"></span>
						</div>
					</section>
					<section class="gvs-card">
						<h2><?php esc_html_e( 'Preview', 'gv-suite' ); ?></h2>
						<p class="gvs-muted"><?php esc_html_e( 'Sending is disabled in the preview. Save your changes to update the live form.', 'gv-suite' ); ?></p>
						<fieldset class="gvs-form" disabled aria-label="<?php echo esc_attr( $types[ $type ] ); ?>">
							<?php self::controls( $type, 'gvs-preview', $config ); ?>
						</fieldset>
					</section>
				</div>
			</div>
		</div>
		<?php
	}

	/** Only a front-end rendering of the main post can handle a submission. */
	public static function shortcode( $attributes = [] ): string {
		static $instances = [];
		$type    = shortcode_atts( [ 'type' => 'contact' ], $attributes )['type'];
		$choices = self::choices();
		if ( ! is_string( $type ) || ! isset( $choices[ $type ] ) || is_admin() || wp_is_rest_endpoint()
			|| ! did_action( 'template_redirect' ) || ! is_main_query() || ! is_singular() || get_the_ID() !== get_queried_object_id()
			|| is_feed() || is_embed() || is_preview() || is_customize_preview() || post_password_required()
			|| doing_filter( 'get_the_excerpt' ) || doing_filter( 'the_excerpt' ) ) {
			return '';
		}

		self::assets();
		$instance = $instances[ $type ] = 1 + ( $instances[ $type ] ?? 0 );
		$id       = 'gvs-' . $type . '-' . $instance;
		$action   = $id . '-' . get_current_blog_id() . '-' . get_queried_object_id() . '-' . self::revision( $type );
		$config   = self::config( $type );
		$values   = [];
		$errors   = [];
		$request  = wp_generate_uuid4();
		$posted   = self::is_post() && isset( $_POST['gv_form'], $_POST['gv_instance'] )
			&& $type === sanitize_key( wp_unslash( $_POST['gv_form'] ) )
			&& (string) $instance === sanitize_key( wp_unslash( $_POST['gv_instance'] ) );
		if ( $posted ) {
			[ $values, $errors, $request ] = self::submit( $type, $config, $action );
		}

		ob_start();
		?>
		<?php if ( $posted && ! $errors ) : ?>
			<div class="gvs-form gvs-confirmation" id="<?php echo esc_attr( $id ); ?>" role="status" tabindex="-1" autofocus>
				<?php esc_html_e( 'Thank you. Your enquiry has been saved.', 'gv-suite' ); ?>
			</div>
		<?php else : ?>
			<form class="gvs-form" id="<?php echo esc_attr( $id ); ?>" method="post" aria-label="<?php echo esc_attr( str_replace( '[', '&#91;', $choices[ $type ] ) ); ?>">
				<input type="hidden" name="gv_form" value="<?php echo esc_attr( $type ); ?>">
				<input type="hidden" name="gv_instance" value="<?php echo (int) $instance; ?>">
				<input type="hidden" name="gv_nonce" value="<?php echo esc_attr( wp_create_nonce( $action ) ); ?>">
				<input type="hidden" name="gv_request_id" value="<?php echo esc_attr( $request ); ?>" <?php if ( ! $posted ) { echo 'data-gvs-fresh'; } ?>>
				<label class="gvs-trap" aria-hidden="true" hidden>
					<?php esc_html_e( 'Leave this field blank', 'gv-suite' ); ?>
					<input type="text" name="gv_trap" tabindex="-1" autocomplete="off">
				</label>
				<?php if ( $errors ) : ?>
					<div class="gvs-form-error" role="alert" tabindex="-1" autofocus>
						<?php echo esc_html( $errors['_form'] ?? __( 'Check the highlighted fields and try again.', 'gv-suite' ) ); ?>
					</div>
				<?php endif; ?>
				<?php self::controls( $type, $id, $config, $values, $errors ); ?>
			</form>
		<?php endif; ?>
		<?php
		return (string) ob_get_clean();
	}

	/** Return redisplay values, field or form errors and an idempotency key for retries. */
	private static function submit( string $type, array $config, string $action ): array {
		$nonce   = isset( $_POST['gv_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['gv_nonce'] ) ) : '';
		$request = isset( $_POST['gv_request_id'] ) ? sanitize_text_field( wp_unslash( $_POST['gv_request_id'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action )
			|| 36 !== strlen( $request ) || ! wp_is_uuid( $request, 4 )
			|| ! isset( $_POST['gv_trap'] ) || '' !== wp_unslash( $_POST['gv_trap'] ) ) {
			return [ [], [ '_form' => __( 'We could not verify this form. Please try again.', 'gv-suite' ) ], wp_generate_uuid4() ];
		}

		$input  = is_array( $_POST['gv_fields'] ?? null ) ? wp_unslash( $_POST['gv_fields'] ) : [];
		$fields = [];
		$errors = [];
		foreach ( array_keys( $config['labels'] ) as $key ) {
			$raw   = $input[ $key ] ?? '';
			$limit = self::LIMITS[ $key ];
			if ( ! is_string( $raw ) || strlen( $raw ) > 4 * $limit ) {
				$errors[ $key ] = __( 'Enter a shorter text value.', 'gv-suite' );
				continue;
			}
			$raw = trim( $raw );
			if ( 'message' === $key ) {
				$value = sanitize_textarea_field( str_replace( [ "\r\n", "\r" ], "\n", $raw ) );
			} elseif ( 'email' === $key && self::valid_email( $raw ) ) {
				// Valid addresses may contain percent signs that sanitize_text_field strips.
				$value = sanitize_email( $raw );
			} else {
				$value = sanitize_text_field( $raw );
				if ( 'email' === $key ) {
					$errors[ $key ] = __( 'Enter a valid email address.', 'gv-suite' );
				}
			}
			if ( '' === $value && ! empty( $config['required'][ $key ] ) ) {
				$errors[ $key ] = __( 'Complete this field.', 'gv-suite' );
			} elseif ( mb_strlen( $value, 'UTF-8' ) > $limit ) {
				/* translators: %d is the maximum field length. */
				$errors[ $key ] = sprintf( __( 'Use %d characters or fewer.', 'gv-suite' ), $limit );
			}
			$fields[ $key ] = $value;
		}
		if ( ! $errors ) {
			if ( self::custom( $type ) ) {
				$fields['form_slug'] = $type;
			}
			$recipient = '' !== $config['recipient'] ? $config['recipient'] : (string) get_option( 'admin_email' );
			if ( ! self::valid_email( $recipient ) ) {
				$errors['_form'] = __( 'This form is temporarily unavailable. Please contact the site another way.', 'gv-suite' );
			} elseif ( self::limited() ) {
				$errors['_form'] = __( 'Too many enquiries from this connection. Please wait 10 minutes and try again.', 'gv-suite' );
			} elseif ( is_wp_error( Entries::submit( self::template( $type ), $fields, $request, $recipient ) ) ) {
				$errors['_form'] = __( 'We could not save your enquiry. Please try again.', 'gv-suite' );
			}
		}
		return [ $fields, $errors, $request ];
	}

	/** Best-effort burst limit. Never trust forwarded headers or save raw network addresses. */
	private static function limited(): bool {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key     = 'gv_suite_rate_' . wp_hash( get_current_blog_id() . '|' . $address );
		$count   = (int) get_transient( $key );
		if ( $count >= 8 ) {
			return true;
		}
		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}

	/** Keep literal brackets if WordPress runs shortcode expansion again after rendering. */
	private static function textarea_value( string $value ): void {
		foreach ( explode( '[', $value ) as $index => $part ) {
			if ( $index ) {
				echo '&#91;';
			}
			echo esc_textarea( $part );
		}
	}

	private static function controls( string $type, string $id, array $config, array $values = [], array $errors = [] ): void {
		?>
		<div class="gvs-fields">
			<?php foreach ( $config['labels'] as $key => $label ) : ?>
				<?php
				// Encode opening brackets too. Some templates apply do_shortcode() a second time.
				$field    = $id . '-' . $key;
				$value    = $values[ $key ] ?? '';
				$required = ! empty( $config['required'][ $key ] );
				?>
				<div class="gvs-control" data-gvs-key="<?php echo esc_attr( $key ); ?>">
					<label for="<?php echo esc_attr( $field ); ?>">
						<span><?php echo esc_html( str_replace( '[', '&#91;', $label ) ); ?></span>
						<?php if ( ! $required || 'gvs-preview' === $id ) : ?>
							<small <?php echo $required ? 'hidden' : ''; ?>><?php esc_html_e( '(optional)', 'gv-suite' ); ?></small>
						<?php endif; ?>
					</label>
					<?php if ( 'message' === $key ) : ?>
						<textarea id="<?php echo esc_attr( $field ); ?>" name="gv_fields[message]" rows="5" maxlength="<?php echo (int) self::LIMITS[ $key ]; ?>" required
							<?php if ( isset( $errors[ $key ] ) ) : ?>aria-invalid="true" aria-describedby="<?php echo esc_attr( $field . '-error' ); ?>"<?php endif; ?>><?php self::textarea_value( $value ); ?></textarea>
					<?php else : ?>
						<input id="<?php echo esc_attr( $field ); ?>" name="gv_fields[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( str_replace( '[', '&#91;', $value ) ); ?>"
							type="<?php echo 'email' === $key ? 'email' : 'text'; ?>" maxlength="<?php echo (int) self::LIMITS[ $key ]; ?>"
							<?php echo $required ? 'required' : ''; ?>
							<?php if ( in_array( $key, [ 'name', 'email' ], true ) ) : ?>autocomplete="<?php echo esc_attr( $key ); ?>"<?php endif; ?>
							<?php if ( isset( $errors[ $key ] ) ) : ?>aria-invalid="true" aria-describedby="<?php echo esc_attr( $field . '-error' ); ?>"<?php endif; ?>>
					<?php endif; ?>
					<?php if ( isset( $errors[ $key ] ) ) : ?>
						<span class="gvs-field-error" id="<?php echo esc_attr( $field . '-error' ); ?>"><?php echo esc_html( $errors[ $key ] ); ?></span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		$days   = Entries::days();
		$policy = get_privacy_policy_url();
		?>
		<p class="gvs-privacy">
			<?php if ( $days > 0 ) : ?>
				<?php
				/* translators: %d is the number of days before scheduled deletion. */
				echo esc_html( sprintf( _n( 'This site stores your enquiry to respond and schedules deletion after %d day.', 'This site stores your enquiry to respond and schedules deletion after %d days.', $days, 'gv-suite' ), $days ) );
				?>
			<?php else : ?>
				<?php esc_html_e( 'This site stores your enquiry to respond and keeps it until an administrator deletes it.', 'gv-suite' ); ?>
			<?php endif; ?>
			<?php if ( $policy ) : ?>
				<a href="<?php echo esc_url( $policy ); ?>"><?php esc_html_e( 'Privacy policy', 'gv-suite' ); ?></a>
			<?php endif; ?>
		</p>
		<button type="submit"><?php echo esc_html( 'quote' === self::template( $type ) ? __( 'Request a quote', 'gv-suite' ) : __( 'Send enquiry', 'gv-suite' ) ); ?></button>
		<?php
	}
}
