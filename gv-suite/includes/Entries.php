<?php
/**
 * Site-local enquiry storage, notification state and data controls.
 *
 * @package GVSuite
 * @license GPL-2.0-or-later
 */

namespace GVSuite;

defined( 'ABSPATH' ) || exit;

final class Entries {
	private const KEEP   = 'gv_suite_retention_days';
	private const DAYS   = array( 30, 90, 180, 365, 0 );
	private const CRON   = 'gv_suite_maintenance';
	private const BATCH  = 20;
	private const STATES = array( 'pending', 'sending', 'handed', 'failed', 'unknown' );

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'gv_suite_entries';
	}

	public static function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE $table (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				request_hash char(64) NOT NULL,
				email_hash char(64) NOT NULL,
				type varchar(20) NOT NULL,
				fields longtext NOT NULL,
				recipient varchar(254) NOT NULL,
				created_at datetime NOT NULL,
				status varchar(16) NOT NULL DEFAULT 'pending',
				attempts int(10) unsigned NOT NULL DEFAULT 0,
				attempted_at datetime DEFAULT NULL,
				stage varchar(16) NOT NULL DEFAULT 'new',
				stage_revision bigint(20) unsigned NOT NULL DEFAULT 0,
				stage_updated datetime DEFAULT NULL,
				KEY stage_id (stage,id),
				PRIMARY KEY  (id),
				UNIQUE KEY request_hash (request_hash),
				KEY email_hash (email_hash),
				KEY created_at (created_at),
				KEY status_id (status,id)
			) " . $wpdb->get_charset_collate() . ';'
		);
		$index = $wpdb->get_row( $wpdb->prepare( "SHOW INDEX FROM %i WHERE Key_name = 'request_hash'", $table ) );
		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
		if ( array_diff( array( 'stage', 'stage_revision', 'stage_updated' ), $columns ) || ! $index || (int) $index->Non_unique !== 0 ) {
			return false;
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON );
		}
		return true;
	}

	public static function boot(): void {
		add_action( self::CRON, array( self::class, 'maintenance' ) );
		add_action( 'admin_post_gv_suite_entry', array( self::class, 'handle' ) );
		add_filter( 'wp_privacy_personal_data_exporters', static function ( $exporters ) {
			$exporters['gv-suite'] = array(
				'exporter_friendly_name' => __( 'GV Suite enquiries', 'gv-suite' ),
				'callback'               => array( self::class, 'export' ),
			);
			return $exporters;
		} );
		add_filter( 'wp_privacy_personal_data_erasers', static function ( $erasers ) {
			$erasers['gv-suite'] = array(
				'eraser_friendly_name' => __( 'GV Suite enquiries', 'gv-suite' ),
				'callback'             => array( self::class, 'erase' ),
			);
			return $erasers;
		} );
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON );
	}

	private static function email_hash( string $email ): string {
		return hash( 'sha256', strtolower( trim( $email ) ) );
	}

	/**
	 * Called after Forms validates and sanitises the fields and resolves the owner address.
	 * The payload is part of the key so two visitors with one cached form never share an entry.
	 */
	public static function submit( string $type, array $fields, string $request_id, string $recipient ): int|\WP_Error {
		global $wpdb;
		$error = new \WP_Error( 'gv_suite_save', __( 'We could not save your enquiry. Please try again.', 'gv-suite' ) );
		if ( ! in_array( $type, array( 'contact', 'quote' ), true ) || ! wp_is_uuid( $request_id, 4 )
			|| ! is_email( $recipient ) || strlen( $recipient ) > 254 || ! is_string( $fields['email'] ?? null )
			|| ! is_email( $fields['email'] ) ) {
			return $error;
		}
		ksort( $fields );
		$json = wp_json_encode( $fields );
		if ( false === $json ) {
			return $error;
		}
		$key = hash( 'sha256', strtolower( $request_id ) . '|' . $type . '|' . $json );

		// A normal wpdb error log includes the complete failing query and the visitor's answers.
		$previous = $wpdb->suppress_errors( true );
		try {
			$result = $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (request_hash,email_hash,type,fields,recipient,created_at)
					VALUES (%s,%s,%s,%s,%s,%s)',
					self::table(), $key, self::email_hash( $fields['email'] ), $type, $json, $recipient, gmdate( 'Y-m-d H:i:s' )
				)
			);
			// A plain INSERT distinguishes a new row from a replay even when a driver
			// counts a no-op update as an affected row. Only recover the identical key.
			$id = 1 === $result ? (int) $wpdb->insert_id :
				(int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE request_hash = %s', self::table(), $key ) );
			if ( ! $id ) {
				return $error;
			}
		} catch ( \Throwable $exception ) {
			return $error;
		} finally {
			$wpdb->suppress_errors( $previous );
		}
		if ( 1 === $result ) {
			/** Fires once the local enquiry exists. No contact fields are passed. */
			do_action( 'gv_suite_entry_saved', $id, $type );
		}
		self::dispatch( $id, 'pending', 0 );
		return $id;
	}

	/** An atomic claim binds a retry to the failed attempt the owner actually saw. */
	private static function dispatch( int $id, string $from, int $attempts ): bool {
		global $wpdb;
		$table   = self::table();
		$claimed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'sending', attempts = attempts + 1, attempted_at = %s
				WHERE id = %d AND status = %s AND attempts = %d",
				$table, gmdate( 'Y-m-d H:i:s' ), $id, $from, $attempts
			)
		);
		if ( 1 !== $claimed ) {
			return false;
		}
		$entry = self::get( $id );
		if ( ! $entry ) {
			return false;
		}
		try {
			$outcome = Mail::send( $id, $entry['type'], $entry['fields'], $entry['recipient'] );
		} catch ( \Throwable $exception ) {
			$outcome = 'unknown';
		}
		if ( ! in_array( $outcome, array( 'handed', 'failed', 'unknown' ), true ) ) {
			$outcome = 'unknown';
		}
		return 1 === $wpdb->update(
			$table,
			array( 'status' => $outcome ),
			array( 'id' => $id, 'status' => 'sending', 'attempts' => $attempts + 1 )
		);
	}

	/** Returns whether the attempt was claimed and recorded, irrespective of mail outcome. */
	public static function retry( int $id, int $attempts ): bool {
		return self::dispatch( $id, 'failed', $attempts );
	}

	public static function stages(): array {
		return array(
			'new'       => __( 'New', 'gv-suite' ),
			'contacted' => __( 'Contacted', 'gv-suite' ),
			'booked'    => __( 'Booked', 'gv-suite' ),
			'closed'    => __( 'Closed', 'gv-suite' ),
		);
	}

	/** Separate revision protects two people working in different tabs, even after a reopen. */
	public static function change_stage( int $id, int $revision, string $stage ): bool {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) || ! isset( self::stages()[ $stage ] ) || $revision < 0 || $id < 1 ) {
			return false;
		}
		return 1 === $wpdb->query( $wpdb->prepare(
			'UPDATE %i SET stage = %s, stage_revision = stage_revision + 1, stage_updated = %s
			WHERE id = %d AND stage_revision = %d AND stage <> %s',
			self::table(), $stage, gmdate( 'Y-m-d H:i:s' ), $id, $revision, $stage
		) );
	}

	public static function stage_counts(): array {
		global $wpdb;
		$counts = array_fill_keys( array_keys( self::stages() ), 0 );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT stage, COUNT(*) AS amount FROM %i GROUP BY stage', self::table() ) );
		foreach ( $rows as $row ) {
			if ( isset( $counts[ $row->stage ] ) ) {
				$counts[ $row->stage ] = (int) $row->amount;
			}
		}
		return $counts;
	}

	private static function hydrate( array $row ): array {
		$row['stage_revision'] = (int) $row['stage_revision'];
		$row['id']       = (int) $row['id'];
		$row['attempts'] = (int) $row['attempts'];
		$row['fields']   = (array) json_decode( $row['fields'], true );
		unset( $row['email_hash'], $row['request_hash'] );
		return $row;
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	/** Exact email searches match the same normalised address as privacy requests. */
	public static function count( string $status = '', string $stage = '', string $email = '' ): int {
		global $wpdb;
		$hash = '' === $email ? '' : self::email_hash( $email );
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM %i WHERE (%s = '' OR status = %s)
			AND (%s = '' OR stage = %s) AND (%s = '' OR email_hash = %s)",
			self::table(), $status, $status, $stage, $stage, $hash, $hash
		) );
	}

	public static function recent( int $limit = 5, string $status = '', int $offset = 0, string $stage = '', string $email = '' ): array {
		global $wpdb;
		$hash = '' === $email ? '' : self::email_hash( $email );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM %i WHERE (%s = '' OR status = %s)
			AND (%s = '' OR stage = %s) AND (%s = '' OR email_hash = %s)
			ORDER BY id DESC LIMIT %d OFFSET %d",
			self::table(), $status, $status, $stage, $stage, $hash, $hash,
			max( 1, min( $limit, 100 ) ), max( 0, $offset )
		), ARRAY_A );
		return array_map( array( self::class, 'hydrate' ), $rows ?: array() );
	}

	public static function days(): int {
		$days = (int) get_option( self::KEEP, 90 );
		return in_array( $days, self::DAYS, true ) ? $days : 90;
	}

	/** Only work interrupted before the claim is safe to retry. Never auto-resend. */
	private static function recover(): void {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS );
		$wpdb->query( $wpdb->prepare(
			"UPDATE %i SET status = 'unknown' WHERE status = 'sending' AND attempted_at < %s", self::table(), $cutoff
		) );
		$wpdb->query( $wpdb->prepare(
			"UPDATE %i SET status = 'failed' WHERE status = 'pending' AND created_at < %s", self::table(), $cutoff
		) );
	}

	public static function maintenance(): void {
		global $wpdb;
		self::recover();
		$days = self::days();
		if ( $days ) {
			$wpdb->query( $wpdb->prepare(
				'DELETE FROM %i WHERE created_at < %s ORDER BY created_at ASC LIMIT 500',
				self::table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS )
			) );
		}
	}

	private static function field_names(): array {
		return array(
			'name'    => __( 'Name', 'gv-suite' ),
			'form_slug' => __( 'Form ID', 'gv-suite' ),
			'email'   => __( 'Email', 'gv-suite' ),
			'vehicle' => __( 'Vehicle', 'gv-suite' ),
			'service' => __( 'Service', 'gv-suite' ),
			'message' => __( 'Message', 'gv-suite' ),
		);
	}

	/** WordPress runs these callbacks after its built-in privacy request process. */
	public static function export( string $email, int $page = 1 ): array|\WP_Error {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE email_hash = %s ORDER BY id ASC LIMIT %d OFFSET %d',
			self::table(), self::email_hash( $email ), self::BATCH, max( 0, $page - 1 ) * self::BATCH
		), ARRAY_A );
		if ( $wpdb->last_error ) {
			return new \WP_Error( 'gv_suite_export', __( 'Could not read GV Suite enquiries. Please retry the export.', 'gv-suite' ) );
		}
		$data = array();
		foreach ( $rows as $row ) {
			$entry = self::hydrate( $row );
			$items = array(
				array( 'name' => __( 'Form', 'gv-suite' ), 'value' => self::form_name( $entry['type'] ) ),
				array( 'name' => __( 'Stage', 'gv-suite' ), 'value' => self::stages()[ $entry['stage'] ] ),
				array( 'name' => __( 'Submitted (UTC)', 'gv-suite' ), 'value' => $entry['created_at'] ),
			);
			foreach ( self::field_names() as $key => $label ) {
				if ( isset( $entry['fields'][ $key ] ) ) {
					$items[] = array( 'name' => $label, 'value' => esc_html( $entry['fields'][ $key ] ) );
				}
			}
			$data[] = array(
				'group_id'    => 'gv-suite-enquiries',
				'group_label' => __( 'GV Suite enquiries', 'gv-suite' ),
				'item_id'     => 'gv-suite-' . $entry['id'],
				'data'        => $items,
			);
		}
		return array( 'data' => $data, 'done' => count( $rows ) < self::BATCH );
	}

	public static function erase( string $email, int $page = 1 ): array {
		global $wpdb;
		// Always delete the first remaining batch so a shrinking dataset cannot skip a page.
		$count = $wpdb->query( $wpdb->prepare(
			'DELETE FROM %i WHERE email_hash = %s LIMIT %d', self::table(), self::email_hash( $email ), self::BATCH
		) );
		return array(
			'items_removed'  => $count > 0,
			'items_retained' => false === $count,
			'messages'       => false === $count ? array( __( 'Could not remove GV Suite enquiries. Please retry erasure.', 'gv-suite' ) ) : array(),
			'done'           => false === $count || $count < self::BATCH,
		);
	}

	public static function label( string $status ): string {
		return match ( $status ) {
			'pending' => __( 'Pending', 'gv-suite' ),
			'sending' => __( 'Sending', 'gv-suite' ),
			'handed'  => __( 'Handed to mailer', 'gv-suite' ),
			'failed'  => __( 'Failed', 'gv-suite' ),
			default   => __( 'Outcome unknown', 'gv-suite' ),
		};
	}

	private static function form_name( string $type ): string {
		return 'quote' === $type ? __( 'Quote request', 'gv-suite' ) : __( 'Contact form', 'gv-suite' );
	}

	private static function date( string $utc ): string {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $utc . ' UTC' ) );
	}

	public static function notices(): array {
		return array(
			'stage_saved'     => array( 'success', __( 'Enquiry stage saved.', 'gv-suite' ) ),
			'stage_conflict'  => array( 'warning', __( 'No change saved. Check the current stage and try again if needed.', 'gv-suite' ) ),
			'entry_removed'   => array( 'success', __( 'Enquiry deleted.', 'gv-suite' ) ),
			'entry_retention' => array( 'success', __( 'Retention settings saved.', 'gv-suite' ) ),
			'entry_handed'    => array( 'success', __( 'The mailer accepted the notification.', 'gv-suite' ) ),
			'entry_failed'    => array( 'error', __( 'The retry failed. Check your email setup before retrying.', 'gv-suite' ) ),
			'entry_unknown'   => array( 'warning', __( 'The outcome is uncertain. Check your mail provider before taking further action.', 'gv-suite' ) ),
			'entry_changed'   => array( 'warning', __( 'No change was made. Refresh the enquiry and check its notification status.', 'gv-suite' ) ),
			'entry_invalid'   => array( 'error', __( 'Could not save changes. Check the values and try again.', 'gv-suite' ) ),
		);
	}

	private static function nonce( string $op, int $id, int $attempts ): string {
		return 'gv_suite_entry_' . $op . '_' . $id . '_' . $attempts . '_' . get_current_blog_id();
	}

	public static function handle(): void {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' )
			|| ! is_string( $_POST['_wpnonce'] ?? null ) ) {
			wp_die( esc_html__( 'You cannot change these enquiries.', 'gv-suite' ), '', array( 'response' => 403 ) );
		}
		$op       = isset( $_POST['op'] ) && is_string( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id       = filter_var( $_POST['id'] ?? 0, FILTER_VALIDATE_INT );
		$attempts = filter_var( $_POST['attempts'] ?? 0, FILTER_VALIDATE_INT );
		if ( false === $id || false === $attempts || $attempts < 0 || ( 'retention' !== $op && $id < 1 )
			|| ! in_array( $op, array( 'retry', 'delete', 'retention', 'stage' ), true ) ) {
			Core::back( 'inbox', 'entry_invalid' );
		}
		check_admin_referer( self::nonce( $op, $id, $attempts ) );
		if ( 'stage' === $op ) {
			$stage = is_string( $_POST['stage'] ?? null ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : '';
			// Bind the nonce to the stage revision instead of the independent mail counter.
			$saved = self::change_stage( $id, $attempts, $stage );
			Core::back( 'inbox', $saved ? 'stage_saved' : 'stage_conflict', array( 'entry' => $id ) );
		}
		if ( 'retention' === $op ) {
			$days = filter_var( $_POST['days'] ?? '', FILTER_VALIDATE_INT );
			if ( ! in_array( $days, self::DAYS, true ) ) {
				Core::back( 'inbox', 'entry_invalid' );
			}
			update_option( self::KEEP, $days, false );
			Core::back( 'inbox', self::days() === $days ? 'entry_retention' : 'entry_invalid' );
		}
		if ( 'delete' === $op ) {
			if ( ! isset( $_POST['confirm'] ) || '1' !== sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) ) {
				Core::back( 'inbox', 'entry_invalid', array( 'entry' => $id ) );
			}
			$deleted = $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
			Core::back( 'inbox', 1 === $deleted ? 'entry_removed' : 'entry_changed' );
		}
		$notice = 'entry_changed';
		if ( self::retry( $id, $attempts ) ) {
			$notice = 'entry_' . ( self::get( $id )['status'] ?? 'changed' );
		}
		Core::back( 'inbox', $notice, array( 'entry' => $id ) );
	}

	private static function controls( string $op, int $id = 0, int $attempts = 0 ): void {
		?>
		<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::nonce( $op, $id, $attempts ) ) ); ?>">
		<input type="hidden" name="action" value="gv_suite_entry">
		<input type="hidden" name="op" value="<?php echo esc_attr( $op ); ?>">
		<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
		<input type="hidden" name="attempts" value="<?php echo esc_attr( $attempts ); ?>">
		<?php
	}

	private static function badge( string $status ): void {
		$class = match ( $status ) {
			'handed' => 'is-good',
			'failed' => 'is-bad',
			default  => 'is-warn',
		};
		?>
		<span class="gvs-badge <?php echo esc_attr( $class ); ?>"><?php echo esc_html( self::label( $status ) ); ?></span>
		<?php
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::recover();
		if ( isset( $_GET['entry'] ) ) {
			$id = filter_var( $_GET['entry'], FILTER_VALIDATE_INT );
			self::detail( self::get( max( 0, (int) $id ) ) );
			return;
		}
		// Keep contact details out of URLs, history and referrer headers.
		$status = is_string( $_GET['status'] ?? null ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$stage  = is_string( $_GET['stage'] ?? null ) ? sanitize_key( wp_unslash( $_GET['stage'] ) ) : '';
		$email  = '';
		$pg     = filter_input( INPUT_GET, 'pg', FILTER_VALIDATE_INT );
		if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			check_admin_referer( 'gv_suite_search_' . get_current_blog_id(), 'gv_search_token' );
			$status = is_string( $_POST['status'] ?? null ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
			$stage  = is_string( $_POST['stage'] ?? null ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : '';
			$email  = is_string( $_POST['gv_lookup'] ?? null ) ? trim( wp_unslash( $_POST['gv_lookup'] ) ) : '';
			$pg     = filter_input( INPUT_POST, 'pg', FILTER_VALIDATE_INT );
			if ( '' !== $email && ( ! is_email( $email ) || sanitize_email( $email ) !== $email ) ) {
				echo '<p role="alert">' . esc_html__( 'Enter a complete email address.', 'gv-suite' ) . '</p>';
				echo '<a href="' . esc_url( Core::url( 'inbox' ) ) . '">' . esc_html__( 'Clear filter', 'gv-suite' ) . '</a>';
				return;
			}
		}
		$status = in_array( $status, self::STATES, true ) ? $status : '';
		$stage  = isset( self::stages()[ $stage ] ) ? $stage : '';
		$total  = self::count( $status, $stage, $email );
		$pages  = max( 1, (int) ceil( $total / self::BATCH ) );
		$page   = min( $pages, max( 1, (int) $pg ) );
		$items  = self::recent( self::BATCH, $status, ( $page - 1 ) * self::BATCH, $stage, $email );
		?>
		<div class="gvs-stack">
			<section class="gvs-card">
				<div class="gvs-between">
					<h2><?php esc_html_e( 'Enquiries', 'gv-suite' ); ?></h2>
					<form class="gvs-row" id="gv-inbox-search" method="post" action="<?php echo esc_url( Core::url( 'inbox' ) ); ?>" autocomplete="off">
						<?php wp_nonce_field( 'gv_suite_search_' . get_current_blog_id(), 'gv_search_token', false ); ?>
						<label for="gv-lookup"><?php esc_html_e( 'Exact email', 'gv-suite' ); ?></label>
						<input id="gv-lookup" type="email" name="gv_lookup" value="<?php echo esc_attr( $email ); ?>" maxlength="254">
						<label for="gv-entry-stage"><?php esc_html_e( 'Stage', 'gv-suite' ); ?></label>
						<select id="gv-entry-stage" name="stage">
							<option value=""><?php esc_html_e( 'All stages', 'gv-suite' ); ?></option>
							<?php self::stage_options( $stage ); ?>
						</select>
						<label for="gv-entry-status"><?php esc_html_e( 'Notification', 'gv-suite' ); ?></label>
						<select id="gv-entry-status" name="status">
							<option value=""><?php esc_html_e( 'All statuses', 'gv-suite' ); ?></option>
							<?php foreach ( self::STATES as $state ) : ?>
								<option value="<?php echo esc_attr( $state ); ?>" <?php selected( $status, $state ); ?>><?php echo esc_html( self::label( $state ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<button class="button" type="submit"><?php esc_html_e( 'Filter', 'gv-suite' ); ?></button>
						<?php if ( $status || $stage || $email ) : ?>
							<a href="<?php echo esc_url( Core::url( 'inbox' ) ); ?>"><?php esc_html_e( 'Clear filter', 'gv-suite' ); ?></a>
						<?php endif; ?>
					</form>
				</div>
				<?php if ( $items ) : ?>
					<div class="gvs-scroll" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Enquiry list', 'gv-suite' ); ?>">
						<table class="gvs-table">
							<thead><tr>
								<th scope="col"><?php esc_html_e( 'From', 'gv-suite' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Form', 'gv-suite' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Stage', 'gv-suite' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Received', 'gv-suite' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Notification', 'gv-suite' ); ?></th>
							</tr></thead>
							<tbody>
								<?php foreach ( $items as $entry ) : ?>
									<tr>
										<th scope="row"><a href="<?php echo esc_url( Core::url( 'inbox', array( 'entry' => $entry['id'] ) ) ); ?>">
											<?php echo esc_html( $entry['fields']['name'] ?? __( 'View enquiry', 'gv-suite' ) ); ?>
											<span class="screen-reader-text">#<?php echo esc_html( $entry['id'] ); ?></span>
										</a></th>
										<td><?php echo esc_html( $entry['fields']['form_slug'] ?? self::form_name( $entry['type'] ) ); ?></td>
										<td><?php echo esc_html( self::stages()[ $entry['stage'] ] ); ?></td>
										<td><?php echo esc_html( self::date( $entry['created_at'] ) ); ?></td>
										<td><?php self::badge( $entry['status'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php if ( $pages > 1 ) : ?>
						<nav class="gvs-actions" aria-label="<?php esc_attr_e( 'Enquiry pages', 'gv-suite' ); ?>">
							<?php if ( $page > 1 ) : ?>
								<button type="submit" class="button" form="gv-inbox-search" name="pg" value="<?php echo esc_attr( $page - 1 ); ?>"><?php esc_html_e( 'Previous', 'gv-suite' ); ?></button>
							<?php endif; ?>
							<?php
							/* translators: 1: current page, 2: total number of pages. */
							echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'gv-suite' ), number_format_i18n( $page ), number_format_i18n( $pages ) ) );
							?>
							<?php if ( $page < $pages ) : ?>
								<button type="submit" class="button" form="gv-inbox-search" name="pg" value="<?php echo esc_attr( $page + 1 ); ?>"><?php esc_html_e( 'Next', 'gv-suite' ); ?></button>
							<?php endif; ?>
						</nav>
					<?php endif; ?>
				<?php elseif ( $status || $stage || $email ) : ?>
					<p><?php esc_html_e( 'No enquiries match these filters.', 'gv-suite' ); ?> <a href="<?php echo esc_url( Core::url( 'inbox' ) ); ?>"><?php esc_html_e( 'Clear filter', 'gv-suite' ); ?></a></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Your first enquiry will appear here when someone submits a form.', 'gv-suite' ); ?></p>
					<?php if ( Core::enabled( 'forms' ) ) : ?>
						<a href="<?php echo esc_url( Core::url( 'forms' ) ); ?>"><?php esc_html_e( 'Set up a form', 'gv-suite' ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			</section>
			<section class="gvs-card">
				<h2><?php esc_html_e( 'Data retention', 'gv-suite' ); ?></h2>
				<p><?php esc_html_e( 'WordPress removes older enquiries during scheduled cleanup, even when Forms is off. Shortening this period can permanently delete existing entries.', 'gv-suite' ); ?></p>
				<form class="gvs-row" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php self::controls( 'retention' ); ?>
					<label for="gv-entry-days"><?php esc_html_e( 'Keep enquiries for', 'gv-suite' ); ?></label>
					<select name="days" id="gv-entry-days">
						<?php foreach ( self::DAYS as $days ) : ?>
							<option value="<?php echo esc_attr( $days ); ?>" <?php selected( self::days(), $days ); ?>>
								<?php
								/* translators: %s: number of days to keep an enquiry. */
								echo esc_html( $days ? sprintf( _n( '%s day', '%s days', $days, 'gv-suite' ), number_format_i18n( $days ) ) : __( 'Until deleted manually', 'gv-suite' ) );
								?>
							</option>
						<?php endforeach; ?>
					</select>
					<button class="button" type="submit"><?php esc_html_e( 'Save retention', 'gv-suite' ); ?></button>
				</form>
				<p class="gvs-muted"><?php esc_html_e( 'For a verified visitor request, use Export Personal Data or Erase Personal Data under WordPress Tools.', 'gv-suite' ); ?></p>
			</section>
		</div>
		<?php
	}

	private static function stage_options( string $selected ): void {
		foreach ( self::stages() as $key => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $key ), selected( $selected, $key, false ), esc_html( $label ) );
		}
	}

	private static function detail( ?array $entry ): void {
		?>
		<p><a href="<?php echo esc_url( Core::url( 'inbox' ) ); ?>"><?php esc_html_e( 'Back to enquiries', 'gv-suite' ); ?></a></p>
		<?php if ( ! $entry ) : ?>
			<p><?php esc_html_e( 'This enquiry is no longer available.', 'gv-suite' ); ?></p>
			<?php
			return;
		endif;
		$status = $entry['status'];
		$hint   = match ( $status ) {
			'handed'  => __( 'The mailer accepted the notification. Check with your mail provider for delivery details.', 'gv-suite' ),
			'failed'  => __( 'Check the recipient and email setup before retrying. The retry uses the original recipient and your current mail settings.', 'gv-suite' ),
			'unknown' => __( 'Your mail provider may have accepted this message. Check its logs. Retries are blocked to avoid sending twice.', 'gv-suite' ),
			default   => __( 'Refresh this page in a few minutes to check progress.', 'gv-suite' ),
		};
		?>
		<div class="gvs-grid">
			<section class="gvs-card">
				<h2><?php echo esc_html( self::form_name( $entry['type'] ) ); ?> #<?php echo esc_html( $entry['id'] ); ?></h2>
				<p class="gvs-muted"><?php echo esc_html( self::date( $entry['created_at'] ) ); ?></p>
				<?php foreach ( self::field_names() as $field => $label ) : ?>
					<?php if ( isset( $entry['fields'][ $field ] ) ) : ?>
						<h3><?php echo esc_html( $label ); ?></h3>
						<p dir="auto"><?php echo nl2br( esc_html( $entry['fields'][ $field ] ) ); ?></p>
					<?php endif; ?>
				<?php endforeach; ?>
			</section>
			<div class="gvs-stack">
				<section class="gvs-card">
					<h2><?php esc_html_e( 'Follow-up', 'gv-suite' ); ?></h2>
					<p><?php esc_html_e( 'For your records only. Changing this stage leaves the calendar and email untouched.', 'gv-suite' ); ?></p>
					<form class="gvs-row" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php self::controls( 'stage', $entry['id'], $entry['stage_revision'] ); ?>
						<label for="gv-follow-up"><?php esc_html_e( 'Stage', 'gv-suite' ); ?></label>
						<select name="stage" id="gv-follow-up"><?php self::stage_options( $entry['stage'] ); ?></select>
						<button class="button button-primary" type="submit"><?php esc_html_e( 'Save stage', 'gv-suite' ); ?></button>
					</form>
					<?php if ( $entry['stage_updated'] ) : ?>
						<p class="gvs-muted"><?php esc_html_e( 'Last updated', 'gv-suite' ); ?> <?php echo esc_html( self::date( $entry['stage_updated'] ) ); ?></p>
					<?php endif; ?>
				</section>
				<section class="gvs-card">
					<h2><?php esc_html_e( 'Notification', 'gv-suite' ); ?></h2>
					<?php self::badge( $status ); ?>
					<p><?php echo esc_html( $hint ); ?></p>
					<h3><?php esc_html_e( 'Recipient', 'gv-suite' ); ?></h3>
					<p dir="ltr"><?php echo esc_html( $entry['recipient'] ); ?></p>
					<?php if ( $entry['attempted_at'] ) : ?>
						<h3><?php esc_html_e( 'Last attempt', 'gv-suite' ); ?></h3>
						<p><?php echo esc_html( self::date( $entry['attempted_at'] ) ); ?></p>
					<?php endif; ?>
					<?php if ( 'failed' === $status ) : ?>
						<form class="gvs-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php self::controls( 'retry', $entry['id'], $entry['attempts'] ); ?>
							<button class="button button-primary" type="submit"><?php esc_html_e( 'Retry notification', 'gv-suite' ); ?></button>
							<?php if ( Core::enabled( 'mail' ) ) : ?>
								<a href="<?php echo esc_url( Core::url( 'mail' ) ); ?>"><?php esc_html_e( 'Check email setup', 'gv-suite' ); ?></a>
							<?php endif; ?>
						</form>
					<?php endif; ?>
				</section>
				<section class="gvs-card">
					<h2><?php esc_html_e( 'Delete enquiry', 'gv-suite' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php self::controls( 'delete', $entry['id'] ); ?>
						<label><input name="confirm" type="checkbox" value="1" required> <?php esc_html_e( 'I understand this will permanently delete the enquiry and its notification record.', 'gv-suite' ); ?></label>
						<div class="gvs-actions"><button class="button" type="submit"><?php esc_html_e( 'Delete permanently', 'gv-suite' ); ?></button></div>
					</form>
				</section>
			</div>
		</div>
		<?php
	}
}
