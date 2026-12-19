<?php
namespace GVSuite;

defined( 'ABSPATH' ) || exit;

final class Admin {
	private const MODES = [ 'auto', 'light', 'dark' ];

	public static function boot(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_post_gv_suite_toggle', [ self::class, 'toggle' ] );
		add_action( 'admin_post_gv_suite_preferences', [ self::class, 'save' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( GV_SUITE_FILE ), static function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( Core::url() ) . '">' . esc_html__( 'Dashboard', 'gv-suite' ) . '</a>' );
			return $links;
		} );
	}

	public static function menu(): void {
		$hook = add_menu_page( 'GV Suite', 'GV Suite', 'manage_options', 'gv-suite', [ self::class, 'render' ], 'dashicons-layout' );
		add_action( "load-$hook", static function () {
			add_action( 'admin_enqueue_scripts', static function () {
				wp_enqueue_style( 'gv-suite-admin', plugins_url( 'assets/admin.css', GV_SUITE_FILE ), [], GV_SUITE_VERSION );
			} );
		} );
	}

	private static function check(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' )
			|| ! is_string( $_POST['_wpnonce'] ?? null ) ) {
			wp_die( esc_html__( 'Administrator access is required.', 'gv-suite' ), '', [ 'response' => 403 ] );
		}
	}

	public static function toggle(): void {
		$slug = is_string( $_POST['module'] ?? null ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		self::check();
		check_admin_referer( 'gv_suite_toggle_' . $slug . '_' . get_current_blog_id() );
		$enable = is_string( $_POST['enable'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['enable'] ) ) : '';
		if ( ! isset( Core::modules()[ $slug ] ) || ! in_array( $enable, [ '0', '1' ], true ) ) {
			Core::back( 'overview', 'invalid' );
		}
		$state          = (array) get_option( 'gv_suite_modules', [] );
		$state[ $slug ] = '1' === $enable;
		update_option( 'gv_suite_modules', $state );
		Core::back( 'overview', Core::enabled( $slug ) === $state[ $slug ] ? 'toggled' : 'invalid' );
	}

	public static function save(): void {
		self::check();
		check_admin_referer( 'gv_suite_preferences_' . get_current_blog_id() );
		$mode = is_string( $_POST['appearance'] ?? null ) ? sanitize_key( wp_unslash( $_POST['appearance'] ) ) : '';
		if ( ! in_array( $mode, self::MODES, true ) || ! isset( $_POST['complete'] ) ) {
			Core::back( 'settings', 'invalid' );
		}
		$grants = [];
		$posted = is_array( $_POST['grants'] ?? null ) ? map_deep( wp_unslash( $_POST['grants'] ), 'sanitize_text_field' ) : [];
		foreach ( Connect::providers() as $provider => $adapter ) {
			foreach ( Core::modules() as $module => $info ) {
				foreach ( array_keys( $adapter['actions'] ) as $action ) {
					if ( '1' === ( $posted[ $module ][ $provider ][ $action ] ?? '' ) ) {
						$grants[ $module ][ $provider ][ $action ] = true;
					}
				}
			}
		}
		update_option( 'gv_suite_grants', $grants, false );
		update_user_option( get_current_user_id(), 'gv_suite_appearance', $mode );
		$ok = self::mode() === $mode && get_option( 'gv_suite_grants', [] ) === $grants;
		Core::back( 'settings', $ok ? 'saved' : 'invalid' );
	}

	private static function mode(): string {
		$mode = get_user_option( 'gv_suite_appearance' );
		return in_array( $mode, self::MODES, true ) ? $mode : 'auto';
	}

	private static function notices(): void {
		if ( ! is_string( $_GET['gv_notice'] ?? null ) ) {
			return;
		}
		$messages = [
			'saved'   => [ 'success', __( 'Settings saved.', 'gv-suite' ) ],
			'invalid' => [ 'error', __( 'The change could not be saved. Review the settings and try again.', 'gv-suite' ) ],
			'toggled' => [ 'success', __( 'Module updated. Your settings and enquiries are still here.', 'gv-suite' ) ],
		] + Entries::notices() + Mail::notices();
		if ( Core::enabled( 'forms' ) ) {
			$messages += Forms::notices();
		}
		$key = sanitize_key( wp_unslash( $_GET['gv_notice'] ) );
		if ( isset( $messages[ $key ] ) ) {
			[ $type, $message ] = $messages[ $key ];
			printf( '<div class="gvs-note is-%s" role="%s">%s</div>', esc_attr( $type ), 'error' === $type ? 'alert' : 'status', esc_html( $message ) );
		}
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Administrator access is required.', 'gv-suite' ), '', [ 'response' => 403 ] );
		}
		$tabs = [ 'overview' => __( 'Overview', 'gv-suite' ) ];
		if ( Core::enabled( 'forms' ) ) {
			$tabs['forms'] = __( 'Forms', 'gv-suite' );
		}
		$tabs['inbox'] = __( 'Enquiries', 'gv-suite' );
		if ( Core::enabled( 'mail' ) ) {
			$tabs['mail'] = __( 'Email setup', 'gv-suite' );
		}
		$tabs['settings'] = __( 'Settings', 'gv-suite' );
		$tab = is_string( $_GET['tab'] ?? null ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'overview';
		?>
		<div class="wrap gvs-wrap" data-appearance="<?php echo esc_attr( self::mode() ); ?>">
			<header class="gvs-head gvs-between">
				<h1><span class="gvs-mark" aria-hidden="true">gv</span> GV Suite</h1>
				<span class="gvs-muted"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></span>
			</header>
			<div class="wp-header-end"></div>
			<nav class="gvs-tabs" aria-label="<?php esc_attr_e( 'GV Suite navigation', 'gv-suite' ); ?>">
				<?php foreach ( $tabs as $id => $title ) : ?>
					<a href="<?php echo esc_url( Core::url( $id ) ); ?>" <?php echo $tab === $id ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $title ); ?></a>
				<?php endforeach; ?>
			</nav>
			<main class="gvs-stack" aria-label="<?php echo esc_attr( $tabs[ $tab ] ); ?>">
				<?php
				self::notices();
				switch ( $tab ) {
					case 'forms':
						Forms::render();
						break;
					case 'inbox':
						Entries::render();
						break;
					case 'mail':
						Mail::render();
						break;
					case 'settings':
						self::settings();
						break;
					default:
						self::overview();
				}
				?>
			</main>
			<footer class="gvs-between gvs-muted"><span>GV Web</span><span><?php echo esc_html( 'GV Suite ' . GV_SUITE_VERSION ); ?></span></footer>
		</div>
		<?php
	}

	private static function overview(): void {
		$modules = Core::modules();
		uksort( $modules, static fn( $a, $b ) => (int) Core::enabled( $b ) <=> (int) Core::enabled( $a ) );
		$recent   = Entries::recent( 4 );
		$stages   = Entries::stage_counts();
		$problems = Entries::count( 'failed' ) + Entries::count( 'unknown' );
		$forms    = Core::enabled( 'forms' );
		?>
		<section class="gvs-card gvs-summary">
			<div>
				<span class="gvs-muted"><?php esc_html_e( 'Saved enquiries', 'gv-suite' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( array_sum( $stages ) ) ); ?></strong>
			</div>
			<div>
				<span class="gvs-muted"><?php esc_html_e( 'Notifications to check', 'gv-suite' ); ?></span>
				<strong <?php echo $problems ? 'class="gvs-alert"' : ''; ?>><?php echo esc_html( number_format_i18n( $problems ) ); ?></strong>
			</div>
			<div>
				<span class="gvs-muted"><?php esc_html_e( 'Email route', 'gv-suite' ); ?></span>
				<strong><?php echo esc_html( Mail::route() ); ?></strong>
			</div>
		</section>
		<?php if ( ! $recent && $forms ) : ?>
			<section class="gvs-card gvs-start gvs-between">
				<div>
					<h2><?php esc_html_e( 'Publish your first form', 'gv-suite' ); ?></h2>
					<p><?php esc_html_e( 'Choose a contact or quote form and add the GV Suite Form block or shortcode to a page. Enquiries will appear here.', 'gv-suite' ); ?></p>
				</div>
				<a class="button button-primary" href="<?php echo esc_url( Core::url( 'forms' ) ); ?>"><?php esc_html_e( 'Choose a form', 'gv-suite' ); ?></a>
			</section>
		<?php elseif ( $recent ) : ?>
			<section class="gvs-card">
				<h2><?php esc_html_e( 'Enquiries by stage', 'gv-suite' ); ?></h2>
				<div class="gvs-stages">
					<?php foreach ( Entries::stages() as $stage => $label ) : ?>
						<a href="<?php echo esc_url( Core::url( 'inbox', [ 'stage' => $stage ] ) ); ?>">
							<span><?php echo esc_html( $label ); ?></span>
							<strong><?php echo esc_html( number_format_i18n( $stages[ $stage ] ) ); ?></strong>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
			<section class="gvs-card">
				<div class="gvs-between">
					<h2><?php esc_html_e( 'Latest enquiries', 'gv-suite' ); ?></h2>
					<a href="<?php echo esc_url( Core::url( 'inbox' ) ); ?>"><?php esc_html_e( 'View all enquiries', 'gv-suite' ); ?></a>
				</div>
				<?php foreach ( $recent as $row ) :
					$state = $row['status'];
					$tone = 'handed' === $state ? 'is-good' : ( 'failed' === $state ? 'is-bad' : 'is-warn' );
					?>
					<div class="gvs-list-item">
						<a href="<?php echo esc_url( Core::url( 'inbox', [ 'entry' => (int) $row['id'] ] ) ); ?>">
							<?php echo esc_html( ( 'quote' === $row['type'] ? __( 'Quote', 'gv-suite' ) : __( 'Contact', 'gv-suite' ) ) . ' #' . $row['id'] ); ?>
						</a>
						<span class="gvs-muted"><?php echo esc_html( get_date_from_gmt( $row['created_at'], get_option( 'date_format' ) . ' · ' . get_option( 'time_format' ) ) ); ?></span>
						<span class="gvs-badge <?php echo esc_attr( $tone ); ?>"><?php echo esc_html( Entries::label( $state ) ); ?></span>
					</div>
				<?php endforeach; ?>
			</section>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Modules', 'gv-suite' ); ?></h2>
		<div class="gvs-grid">
			<?php foreach ( $modules as $slug => $info ) :
				$on = Core::enabled( $slug );
				?>
				<section class="gvs-card gvs-module">
					<div class="gvs-between">
						<h3 class="gvs-row">
							<span class="dashicons dashicons-<?php echo esc_attr( $info['icon'] ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( $info['label'] ); ?>
						</h3>
						<span class="gvs-badge <?php echo $on ? 'is-good' : ''; ?>"><?php echo esc_html( $on ? __( 'Active', 'gv-suite' ) : __( 'Off', 'gv-suite' ) ); ?></span>
					</div>
					<p class="gvs-muted"><?php echo esc_html( $info['text'] ); ?></p>
					<form class="gvs-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'gv_suite_toggle_' . $slug . '_' . get_current_blog_id() ) ); ?>">
						<input type="hidden" name="action" value="gv_suite_toggle">
						<input type="hidden" name="module" value="<?php echo esc_attr( $slug ); ?>">
						<input type="hidden" name="enable" value="<?php echo $on ? '0' : '1'; ?>">
						<?php if ( $on && in_array( $slug, [ 'forms', 'mail' ], true ) ) : ?>
							<a class="button" href="<?php echo esc_url( Core::url( $slug ) ); ?>"><?php echo esc_html( 'forms' === $slug ? __( 'Edit forms', 'gv-suite' ) : __( 'Email setup', 'gv-suite' ) ); ?></a>
						<?php endif; ?>
						<button class="button <?php echo $on ? 'gvs-quiet' : 'button-primary'; ?>" type="submit">
							<?php echo esc_html( $on ? __( 'Turn off', 'gv-suite' ) : __( 'Turn on', 'gv-suite' ) ); ?>
							<span class="screen-reader-text"><?php echo esc_html( $info['label'] ); ?></span>
						</button>
					</form>
				</section>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private static function settings(): void {
		$labels = [ 'auto' => __( 'Automatic', 'gv-suite' ), 'light' => __( 'Light', 'gv-suite' ), 'dark' => __( 'Dark', 'gv-suite' ) ];
		$providers = Connect::providers();
		?>
		<form class="gvs-stack" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="gv_suite_preferences">
			<?php wp_nonce_field( 'gv_suite_preferences_' . get_current_blog_id() ); ?>
			<section class="gvs-card">
				<h2><?php esc_html_e( 'Appearance', 'gv-suite' ); ?></h2>
				<p class="gvs-muted"><?php esc_html_e( 'Automatic follows your device. This choice only affects your GV Suite dashboard on this site.', 'gv-suite' ); ?></p>
				<fieldset class="gvs-row">
					<legend class="screen-reader-text"><?php esc_html_e( 'Dashboard appearance', 'gv-suite' ); ?></legend>
					<?php foreach ( $labels as $value => $label ) : ?>
						<label class="gvs-choice"><input type="radio" name="appearance" value="<?php echo esc_attr( $value ); ?>" <?php checked( self::mode(), $value ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</fieldset>
			</section>
			<section class="gvs-card">
				<h2><?php esc_html_e( 'GV Connect and GV AI', 'gv-suite' ); ?></h2>
				<?php if ( ! $providers ) : ?>
					<p><?php esc_html_e( 'No external providers are installed. Forms and email work independently. You can add a provider with a separate WordPress plugin.', 'gv-suite' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Allow individual actions for each module on this site. Leave them unchecked to keep access off. Paused modules cannot run actions.', 'gv-suite' ); ?></p>
					<?php foreach ( $providers as $id => $provider ) : ?>
						<fieldset>
							<legend><strong><?php echo esc_html( $provider['label'] ); ?></strong></legend>
							<p><?php echo esc_html( Connect::available( $provider ) ? __( 'Configured', 'gv-suite' ) : __( 'Unavailable. Check the provider settings or remove access.', 'gv-suite' ) ); ?></p>
							<?php foreach ( $provider['actions'] as $action => $callback ) : ?>
								<div class="gvs-row">
									<?php foreach ( Core::modules() as $slug => $module ) : ?>
										<label class="gvs-choice">
											<input type="checkbox" name="<?php echo esc_attr( "grants[$slug][$id][$action]" ); ?>" value="1" <?php checked( Connect::allowed( $slug, $id, $action ) ); ?>>
											<?php echo esc_html( $module['label'] . ' · ' . $action ); ?>
										</label>
									<?php endforeach; ?>
								</div>
							<?php endforeach; ?>
						</fieldset>
					<?php endforeach; ?>
				<?php endif; ?>
			</section>
			<input type="hidden" name="complete" value="1">
			<div><button type="submit" class="button button-primary"><?php esc_html_e( 'Save settings', 'gv-suite' ); ?></button></div>
		</form>
		<?php
	}
}
