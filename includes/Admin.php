<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/** The watchdog workspace: overview, webhooks, background jobs, settings and help. */
final class Admin {
	const PAGE_SLUG = 'dwiw-integration-watchdog';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_dwiw_admin', array( self::class, 'handle' ) );
		add_action( 'admin_notices', array( self::class, 'site_notices' ) );
	}

	public static function menu(): void {
		$label = __( 'Integration Watchdog', 'dawsonyweb-integration-watchdog' );
		add_submenu_page( 'woocommerce', $label, $label, 'manage_woocommerce', self::PAGE_SLUG, array( self::class, 'render' ) );
		if ( defined( 'DAWSONYWEB_SUITE_ACTIVE' ) ) {
			add_submenu_page( 'dawsonyweb-suite', $label, $label, 'manage_woocommerce', self::PAGE_SLUG, array( self::class, 'render' ) );
		}
	}

	public static function assets( string $hook ): void {
		if ( false !== strpos( $hook, self::PAGE_SLUG ) ) {
			wp_enqueue_script( 'dwiw-admin', DWIW_URL . 'assets/js/admin.js', array(), DWIW_VERSION, true );
			wp_enqueue_style( 'dwiw-admin', DWIW_URL . 'assets/css/admin.css', array( 'dashicons' ), (string) filemtime( DWIW_DIR . 'assets/css/admin.css' ) );
		}
	}

	private static function authorize(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'dawsonyweb-integration-watchdog' ), '', array( 'response' => 403 ) );
		}
	}

	private static function query( string $key, string $fallback = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $fallback;
	}

	public static function url( string $tab = 'overview', array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	private static function tabs(): array {
		return array(
			'overview' => __( 'Overview', 'dawsonyweb-integration-watchdog' ),
			'webhooks' => __( 'Webhooks', 'dawsonyweb-integration-watchdog' ),
			'jobs'     => __( 'Background jobs', 'dawsonyweb-integration-watchdog' ),
			'settings' => __( 'Alerts & settings', 'dawsonyweb-integration-watchdog' ),
			'help'     => __( 'Help', 'dawsonyweb-integration-watchdog' ),
		);
	}

	private static function flash( $result, string $success ): void {
		set_transient(
			'dwiw_notice_' . get_current_user_id(),
			array(
				'error'   => is_wp_error( $result ),
				'message' => is_wp_error( $result ) ? $result->get_error_message() : $success,
			),
			120
		);
	}

	/** Every change is POST-only, authorized and nonce-protected. */
	public static function handle(): void {
		self::authorize();
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			wp_die( esc_html__( 'Use the form to perform this action.', 'dawsonyweb-integration-watchdog' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'dwiw_admin' );

		$task    = isset( $_POST['task'] ) && is_string( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$tab     = isset( $_POST['return_tab'] ) && is_string( $_POST['return_tab'] ) ? sanitize_key( wp_unslash( $_POST['return_tab'] ) ) : 'overview';
		$tab     = isset( self::tabs()[ $tab ] ) ? $tab : 'overview';
		$result  = null;
		$message = __( 'Done.', 'dawsonyweb-integration-watchdog' );

		switch ( $task ) {
			case 'save_settings':
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is validated in Settings::save().
				$input   = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
				$result  = Settings::save( $input );
				$message = __( 'Settings saved.', 'dawsonyweb-integration-watchdog' );
				$tab     = 'settings';
				break;

			case 'reenable':
				$id      = isset( $_POST['webhook_id'] ) && is_scalar( $_POST['webhook_id'] ) ? absint( wp_unslash( $_POST['webhook_id'] ) ) : 0;
				$result  = Webhooks::reenable( $id );
				$message = __( 'Webhook switched back on and its failure count cleared. Deliveries missed while it was off have not been sent again.', 'dawsonyweb-integration-watchdog' );
				$tab     = 'webhooks';
				break;

			case 'test_alert':
				$result = Alerts::send( 'test' ) ? true : new \WP_Error( 'dwiw_mail', __( 'WordPress could not send the test email. Check the site\'s email set-up; alerts will still appear here as notices.', 'dawsonyweb-integration-watchdog' ) );
				/* translators: %s: email address. */
				$message = sprintf( __( 'Test alert sent to %s. If it does not arrive, check the spam folder and the site\'s email set-up.', 'dawsonyweb-integration-watchdog' ), Settings::alert_email() );
				$tab     = 'settings';
				break;

			case 'run_check':
				Checker::run();
				CronHealth::loopback( true );
				$message = __( 'Check complete. Everything on this screen is up to date.', 'dawsonyweb-integration-watchdog' );
				break;

			case 'dismiss_notice':
				$id = isset( $_POST['notice_id'] ) && is_string( $_POST['notice_id'] ) ? sanitize_text_field( wp_unslash( $_POST['notice_id'] ) ) : '';
				Alerts::dismiss( $id );
				$message = __( 'Notice dismissed.', 'dawsonyweb-integration-watchdog' );
				break;

			default:
				$result = new \WP_Error( 'dwiw_task', __( 'Unknown action.', 'dawsonyweb-integration-watchdog' ) );
		}

		self::flash( $result, $message );
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	private static function form( string $task, array $fields = array(), string $css_class = '', string $confirm = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $css_class ) . '"' . ( '' !== $confirm ? ' data-dwiw-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		wp_nonce_field( 'dwiw_admin' );
		echo '<input type="hidden" name="action" value="dwiw_admin"><input type="hidden" name="task" value="' . esc_attr( $task ) . '">';
		foreach ( $fields as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
	}

	private static function action( string $task, string $label, array $fields, bool $primary = false, string $confirm = '' ): void {
		self::form( $task, $fields, 'dwiw-inline', $confirm );
		echo '<button type="submit" class="button' . ( $primary ? ' button-primary' : '' ) . '">' . esc_html( $label ) . '</button></form>';
	}

	private static function heading( string $eyebrow, string $title, string $description ): void {
		echo '<div class="dwiw-page-heading"><p class="dwiw-eyebrow">' . esc_html( $eyebrow ) . '</p><h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $description ) . '</p></div>';
	}

	private static function card( string $title, string $extra = '' ): void {
		echo '<section class="dwiw-card"><div class="dwiw-card-heading"><h3>' . esc_html( $title ) . '</h3><span>' . esc_html( $extra ) . '</span></div>';
	}

	private static function empty_state( string $title, string $text, string $icon = 'dashicons-yes-alt' ): void {
		echo '<div class="dwiw-empty"><span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span><h3>' . esc_html( $title ) . '</h3><p>' . esc_html( $text ) . '</p></div>';
	}

	private static function badge( string $kind, string $label ): void {
		echo '<span class="dwiw-badge dwiw-badge-' . esc_attr( sanitize_key( $kind ) ) . '">' . esc_html( $label ) . '</span>';
	}

	private static function when( int $timestamp ): string {
		return wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $timestamp );
	}

	private static function metric( string $label, int $value, string $tab, bool $attention = false ): void {
		echo '<a class="dwiw-metric' . ( $attention ? ' dwiw-metric-attention' : '' ) . '" href="' . esc_url( self::url( $tab ) ) . '"><span>' . esc_html( $label ) . '</span><strong>' . esc_html( number_format_i18n( $value ) ) . '</strong></a>';
	}

	/** One actionable alert on WooCommerce screens; all alerts remain in the workspace. */
	public static function site_notices(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || self::PAGE_SLUG === self::query( 'page' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ( 0 !== strpos( $screen->id, 'woocommerce' ) && ! in_array( $screen->id, array( 'product', 'edit-product', 'shop_order', 'edit-shop_order' ), true ) ) ) {
			return;
		}
		foreach ( array_slice( Alerts::notices_by_urgency(), 0, 1 ) as $notice ) {
			$class = 'disabled' === ( $notice['type'] ?? '' ) ? 'notice-error' : 'notice-warning';
			echo '<div class="notice ' . esc_attr( $class ) . '"><p><strong>' . esc_html__( 'Integration Watchdog:', 'dawsonyweb-integration-watchdog' ) . '</strong> ' . esc_html( $notice['text'] ?? '' ) . ' <a href="' . esc_url( self::url( (string) ( $notice['tab'] ?? 'overview' ) ) ) . '">' . esc_html__( 'See what to do', 'dawsonyweb-integration-watchdog' ) . '</a></p>';
			self::form( 'dismiss_notice', array( 'notice_id' => (string) ( $notice['id'] ?? '' ), 'return_tab' => 'overview' ) );
			echo '<p><button type="submit" class="button button-secondary">' . esc_html__( 'Dismiss this alert', 'dawsonyweb-integration-watchdog' ) . '</button></p></form></div>';
		}
	}

	public static function render(): void {
		self::authorize();
		$tabs = self::tabs();
		$tab  = self::query( 'tab', 'overview' );
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'overview';
		?>
		<div class="dwiw-wrap"><header class="dwiw-header"><div class="dwiw-header-inner">
			<div class="dwiw-brand"><img src="<?php echo esc_url( DWIW_URL . 'assets/img/d-logo.svg' ); ?>" alt="" width="48" height="48"><div>
				<div class="dwiw-brand-title"><h1><?php esc_html_e( 'DawsonyWeb Integration Watchdog', 'dawsonyweb-integration-watchdog' ); ?></h1><span class="dwiw-version"><?php echo esc_html( Settings::is_pro() ? __( 'PRO', 'dawsonyweb-integration-watchdog' ) : __( 'FREE', 'dawsonyweb-integration-watchdog' ) ); ?></span></div>
				<small class="dwiw-brand-subtitle"><?php esc_html_e( 'by', 'dawsonyweb-integration-watchdog' ); ?> <a href="https://dawsony.com" target="_blank" rel="noopener noreferrer">dawsony.com</a></small>
			</div></div>
			<div class="dwiw-flow"><span><?php esc_html_e( '01 Watch', 'dawsonyweb-integration-watchdog' ); ?></span><i aria-hidden="true">→</i><span><?php esc_html_e( '02 Alert', 'dawsonyweb-integration-watchdog' ); ?></span><i aria-hidden="true">→</i><span><?php esc_html_e( '03 Fix', 'dawsonyweb-integration-watchdog' ); ?></span></div>
			<span class="dwiw-header-status"><?php esc_html_e( 'Watching your order integrations', 'dawsonyweb-integration-watchdog' ); ?></span>
		</div></header>
		<nav class="dwiw-tabs" aria-label="<?php esc_attr_e( 'Integration Watchdog navigation', 'dawsonyweb-integration-watchdog' ); ?>">
		<?php foreach ( $tabs as $key => $label ) : ?>
			<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="dwiw-nav-item <?php echo $tab === $key ? 'is-active' : ''; ?>" <?php echo $tab === $key ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
		</nav><div class="dwiw-body"><main class="dwiw-main">
		<?php
		$notice = get_transient( 'dwiw_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'dwiw_notice_' . get_current_user_id() );
			echo '<div role="status" class="dwiw-alert dwiw-alert-' . ( ! empty( $notice['error'] ) ? 'error' : 'success' ) . '">' . esc_html( $notice['message'] ?? '' ) . '</div>';
		}
		foreach ( Alerts::notices_by_urgency() as $stored ) {
			echo '<div role="alert" class="dwiw-alert dwiw-alert-' . ( 'disabled' === ( $stored['type'] ?? '' ) ? 'error' : 'warning' ) . ' dwiw-alert-stored"><span>' . esc_html( $stored['text'] ?? '' ) . ' <small>' . esc_html( self::when( (int) ( $stored['time'] ?? time() ) ) ) . '</small></span>';
			self::action(
				'dismiss_notice',
				__( 'Dismiss', 'dawsonyweb-integration-watchdog' ),
				array(
					'notice_id'  => (string) ( $stored['id'] ?? '' ),
					'return_tab' => $tab,
				)
			);
			echo '</div>';
		}
		switch ( $tab ) {
			case 'webhooks':
				self::webhooks();
				break;
			case 'jobs':
				self::jobs();
				break;
			case 'settings':
				self::settings();
				break;
			case 'help':
				self::help();
				break;
			default:
				self::overview();
		}
		?>
		</main></div><footer class="dwiw-footer"><span><?php esc_html_e( 'DawsonyWeb Integration Watchdog', 'dawsonyweb-integration-watchdog' ); ?> · <?php esc_html_e( 'Know when orders stop leaving your shop.', 'dawsonyweb-integration-watchdog' ); ?></span><span><?php echo esc_html( 'v' . DWIW_VERSION ); ?></span></footer></div>
		<?php
	}

	private static function cron_card(): void {
		$cron   = CronHealth::status();
		$labels = array(
			'good'    => array( 'done', __( 'Running', 'dawsonyweb-integration-watchdog' ) ),
			'warning' => array( 'review', __( 'Waiting', 'dawsonyweb-integration-watchdog' ) ),
			'problem' => array( 'failed', __( 'Not running', 'dawsonyweb-integration-watchdog' ) ),
		);
		echo '<section class="dwiw-card"><div class="dwiw-card-heading"><h3>' . esc_html__( 'Scheduled tasks', 'dawsonyweb-integration-watchdog' ) . '</h3>';
		self::badge( $labels[ $cron['status'] ][0], $labels[ $cron['status'] ][1] );
		echo '</div><div class="dwiw-card-body"><h4>' . esc_html( $cron['title'] ) . '</h4><p>' . esc_html( $cron['text'] ) . '</p>';
		if ( '' !== $cron['advice'] ) {
			echo '<p>' . esc_html( $cron['advice'] ) . '</p>';
		}
		echo '<div class="dwiw-actions">';
		self::action( 'run_check', __( 'Run the check now', 'dawsonyweb-integration-watchdog' ), array( 'return_tab' => self::query( 'tab', 'overview' ) ) );
		echo '</div></div></section>';
	}

	private static function overview(): void {
		self::heading( __( 'INTEGRATION WATCHDOG', 'dawsonyweb-integration-watchdog' ), __( 'Know when orders stop leaving your shop.', 'dawsonyweb-integration-watchdog' ), __( 'WooCommerce sends orders to warehouses, accounts and other systems using webhooks. When a destination fails a few times in a row, WooCommerce switches the webhook off and tells nobody. The watchdog tells you.', 'dawsonyweb-integration-watchdog' ) );

		$rows    = Webhooks::rows();
		$summary = Webhooks::summary( $rows );
		$jobs    = Jobs::counts();
		$backlog = $jobs['overdue'] >= (int) Settings::get( 'jobs_overdue_count' );

		echo '<div class="dwiw-metrics">';
		self::metric( __( 'Active webhooks', 'dawsonyweb-integration-watchdog' ), $summary['active'], 'webhooks' );
		self::metric( __( 'Switched off by WooCommerce', 'dawsonyweb-integration-watchdog' ), $summary['off'], 'webhooks', $summary['off'] > 0 );
		self::metric( __( 'Failing now', 'dawsonyweb-integration-watchdog' ), $summary['failing'], 'webhooks', $summary['failing'] > 0 );
		self::metric( __( 'Overdue background jobs', 'dawsonyweb-integration-watchdog' ), $jobs['overdue'], 'jobs', $backlog );
		echo '</div><div class="dwiw-overview-grid"><div class="dwiw-overview-primary">';

		$attention = array_values( array_filter( $rows, static fn( $row ) => $row['attention'] ) );
		self::card( __( 'Needs attention', 'dawsonyweb-integration-watchdog' ), $attention || $backlog ? '' : __( 'All clear', 'dawsonyweb-integration-watchdog' ) );
		if ( ! $attention && ! $backlog ) {
			if ( 0 === $summary['total'] ) {
				self::empty_state( __( 'No webhooks to watch yet', 'dawsonyweb-integration-watchdog' ), __( 'This shop has no WooCommerce webhooks. When an app or integration adds one, the watchdog starts watching it straight away.', 'dawsonyweb-integration-watchdog' ), 'dashicons-admin-links' );
			} else {
				self::empty_state( __( 'Nothing needs attention', 'dawsonyweb-integration-watchdog' ), __( 'Every webhook is switched on and delivering, and background jobs are keeping up.', 'dawsonyweb-integration-watchdog' ) );
			}
		} else {
			echo '<div class="dwiw-table-scroll"><table class="dwiw-table"><tbody>';
			foreach ( $attention as $row ) {
				echo '<tr><td><strong>' . esc_html( $row['name'] ) . '</strong><small>' . esc_html( $row['host'] ) . '</small></td><td>';
				if ( $row['by_failures'] ) {
					self::badge( 'failed', __( 'Switched off', 'dawsonyweb-integration-watchdog' ) );
					echo '<small>' . esc_html__( 'Nothing is being sent.', 'dawsonyweb-integration-watchdog' ) . '</small>';
				} else {
					self::badge( 'review', __( 'Failing', 'dawsonyweb-integration-watchdog' ) );
					/* translators: %d: number of failed deliveries. */
					echo '<small>' . esc_html( sprintf( _n( '%d failure in a row', '%d failures in a row', $row['failures'], 'dawsonyweb-integration-watchdog' ), $row['failures'] ) ) . '</small>';
				}
				echo '</td><td><a class="button" href="' . esc_url( self::url( 'webhooks' ) ) . '">' . esc_html__( 'View', 'dawsonyweb-integration-watchdog' ) . '</a></td></tr>';
			}
			if ( $backlog ) {
				echo '<tr><td><strong>' . esc_html__( 'Background jobs', 'dawsonyweb-integration-watchdog' ) . '</strong><small>' . esc_html__( 'Webhooks, emails and stock updates', 'dawsonyweb-integration-watchdog' ) . '</small></td><td>';
				self::badge( 'review', __( 'Backing up', 'dawsonyweb-integration-watchdog' ) );
				/* translators: 1: number of jobs, 2: number of minutes. */
				echo '<small>' . esc_html( sprintf( __( '%1$s more than %2$d minutes overdue', 'dawsonyweb-integration-watchdog' ), number_format_i18n( $jobs['overdue'] ), $jobs['minutes'] ) ) . '</small></td><td><a class="button" href="' . esc_url( self::url( 'jobs' ) ) . '">' . esc_html__( 'View', 'dawsonyweb-integration-watchdog' ) . '</a></td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</section>';
		self::cron_card();

		echo '</div><aside class="dwiw-overview-aside">';
		self::card( __( 'How the watchdog works', 'dawsonyweb-integration-watchdog' ) );
		echo '<div class="dwiw-card-body"><ol class="dwiw-steps"><li>' . esc_html__( 'It listens to every webhook delivery WooCommerce makes and notes whether it worked.', 'dawsonyweb-integration-watchdog' ) . '</li><li>' . esc_html__( 'It warns you when deliveries start failing, before WooCommerce gives up.', 'dawsonyweb-integration-watchdog' ) . '</li><li>' . esc_html__( 'It alerts you the moment a webhook is switched off, and lets you switch it back on in one click.', 'dawsonyweb-integration-watchdog' ) . '</li><li>' . esc_html__( 'Every 15 minutes it checks again, and makes sure background jobs are keeping up.', 'dawsonyweb-integration-watchdog' ) . '</li></ol><p><a href="' . esc_url( self::url( 'help' ) ) . '">' . esc_html__( 'More in Help', 'dawsonyweb-integration-watchdog' ) . '</a></p></div></section>';
		echo '</aside></div>';
	}

	private static function webhooks(): void {
		$limit = Webhooks::limit();
		self::heading( __( 'WEBHOOKS', 'dawsonyweb-integration-watchdog' ), __( 'Everything this shop sends out', 'dawsonyweb-integration-watchdog' ), __( 'Each webhook sends events such as new orders to another system. If one is switched off, that system stops hearing from your shop.', 'dawsonyweb-integration-watchdog' ) );

		$rows = Webhooks::rows();
		self::card(
			__( 'Webhooks', 'dawsonyweb-integration-watchdog' ),
			$limit > 1000
				? __( 'Other code on this site has stopped WooCommerce switching webhooks off', 'dawsonyweb-integration-watchdog' )
				/* translators: %d: number of failures. */
				: sprintf( __( 'WooCommerce switches a webhook off on failure %d in a row', 'dawsonyweb-integration-watchdog' ), $limit + 2 )
		);
		if ( ! $rows ) {
			self::empty_state( __( 'No webhooks yet', 'dawsonyweb-integration-watchdog' ), __( 'Webhooks are added by apps and integrations, or by hand in WooCommerce → Settings → Advanced → Webhooks. They will appear here as soon as one exists.', 'dawsonyweb-integration-watchdog' ), 'dashicons-admin-links' );
			echo '</section>';
			return;
		}

		echo '<div class="dwiw-table-scroll"><table class="dwiw-table dwiw-table-webhooks"><thead><tr><th>' . esc_html__( 'Webhook', 'dawsonyweb-integration-watchdog' ) . '</th><th>' . esc_html__( 'Sends to', 'dawsonyweb-integration-watchdog' ) . '</th><th>' . esc_html__( 'Status', 'dawsonyweb-integration-watchdog' ) . '</th><th>' . esc_html__( 'Failures in a row', 'dawsonyweb-integration-watchdog' ) . '</th><th>' . esc_html__( 'Last delivery', 'dawsonyweb-integration-watchdog' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$state = $row['state'];
			echo '<tr' . ( $row['by_failures'] ? ' class="dwiw-row-off"' : '' ) . '><td><strong>' . esc_html( $row['name'] ) . '</strong><small>' . esc_html( $row['topic'] ) . '</small></td>';

			echo '<td>' . esc_html( $row['host'] ) . '<small><button type="button" class="dwiw-link" data-dwiw-reveal>' . esc_html__( 'Show full address', 'dawsonyweb-integration-watchdog' ) . '</button><code class="dwiw-code" hidden>' . esc_html( $row['url'] ) . '</code></small></td><td>';

			if ( $row['by_failures'] ) {
				self::badge( 'failed', __( 'Switched off by WooCommerce', 'dawsonyweb-integration-watchdog' ) );
				echo '<small>' . esc_html(
					$state['disabled_at'] > 0
						/* translators: %s: date and time. */
						? sprintf( __( 'After repeated failures, on %s. Nothing is being sent.', 'dawsonyweb-integration-watchdog' ), self::when( (int) $state['disabled_at'] ) )
						: __( 'After repeated failures. Nothing is being sent.', 'dawsonyweb-integration-watchdog' )
				) . '</small>';
			} elseif ( 'active' === $row['status'] ) {
				if ( $row['failing'] ) {
					self::badge( 'review', __( 'On, but failing', 'dawsonyweb-integration-watchdog' ) );
				} else {
					self::badge( 'done', __( 'On', 'dawsonyweb-integration-watchdog' ) );
				}
			} else {
				self::badge( 'dismissed', 'paused' === $row['status'] ? __( 'Paused', 'dawsonyweb-integration-watchdog' ) : __( 'Off', 'dawsonyweb-integration-watchdog' ) );
				echo '<small>' . esc_html__( 'Switched off by a person, not by failures.', 'dawsonyweb-integration-watchdog' ) . '</small>';
			}

			echo '</td><td>' . esc_html( number_format_i18n( $row['failures'] ) );
			if ( 'active' === $row['status'] && $row['failures'] > 0 && $limit <= 1000 ) {
				$left = Webhooks::failures_left( $row['failures'], $limit );
				/* translators: %d: number of failures. */
				echo '<small>' . esc_html( sprintf( _n( 'Switched off after %d more', 'Switched off after %d more', $left, 'dawsonyweb-integration-watchdog' ), $left ) ) . '</small>';
			}
			echo '</td><td>';

			if ( $state['last_time'] > 0 ) {
				/* translators: %s: human-readable time difference. */
				echo esc_html( sprintf( __( '%s ago', 'dawsonyweb-integration-watchdog' ), human_time_diff( (int) $state['last_time'] ) ) );
				echo '<small>' . esc_html( $state['last_ok'] ? __( 'Delivered', 'dawsonyweb-integration-watchdog' ) : ucfirst( Alerts::describe_result( (int) $state['last_code'], (string) $state['last_error'] ) ) ) . '</small>';
			} else {
				echo '<span class="dwiw-muted">' . esc_html__( 'None seen since the watchdog was switched on', 'dawsonyweb-integration-watchdog' ) . '</span>';
			}

			echo '</td><td>';
			if ( 'active' !== $row['status'] ) {
				self::action(
					'reenable',
					__( 'Switch back on', 'dawsonyweb-integration-watchdog' ),
					array( 'webhook_id' => (string) $row['id'] ),
					$row['by_failures'],
					__( 'Switch this webhook back on? Deliveries missed while it was off will not be sent again.', 'dawsonyweb-integration-watchdog' )
				);
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div></section>';

		echo '<div class="dwiw-pro-tip"><p><strong>' . esc_html__( 'Switching a webhook back on does not resend what was missed.', 'dawsonyweb-integration-watchdog' ) . '</strong> ' . esc_html__( 'Orders placed while it was off never reached the other system. Check with whoever runs it whether anything needs sending again.', 'dawsonyweb-integration-watchdog' ) . '</p></div>';
	}

	private static function hooks_table( array $hooks, string $empty_title, string $empty_text ): void {
		if ( ! $hooks ) {
			self::empty_state( $empty_title, $empty_text );
			return;
		}
		echo '<div class="dwiw-table-scroll"><table class="dwiw-table"><thead><tr><th>' . esc_html__( 'Job', 'dawsonyweb-integration-watchdog' ) . '</th><th>' . esc_html__( 'How many', 'dawsonyweb-integration-watchdog' ) . '</th></tr></thead><tbody>';
		foreach ( $hooks as $label => $count ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( number_format_i18n( $count ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function jobs(): void {
		self::heading( __( 'BACKGROUND JOBS', 'dawsonyweb-integration-watchdog' ), __( 'The work that happens behind the scenes', 'dawsonyweb-integration-watchdog' ), __( 'WooCommerce queues webhooks, order emails and stock updates as background jobs. If the queue backs up or scheduled tasks stop, they happen late or not at all.', 'dawsonyweb-integration-watchdog' ) );

		$jobs = Jobs::counts();
		if ( ! $jobs['available'] ) {
			echo '<div class="dwiw-alert dwiw-alert-error">' . esc_html__( 'Background jobs could not be read on this site.', 'dawsonyweb-integration-watchdog' ) . '</div>';
			self::cron_card();
			return;
		}

		echo '<div class="dwiw-metrics dwiw-metrics-three">';
		self::metric( __( 'Waiting to run', 'dawsonyweb-integration-watchdog' ), $jobs['pending'], 'jobs' );
		/* translators: %d: number of minutes. */
		self::metric( sprintf( __( 'More than %d minutes overdue', 'dawsonyweb-integration-watchdog' ), $jobs['minutes'] ), $jobs['overdue'], 'jobs', $jobs['overdue'] >= (int) Settings::get( 'jobs_overdue_count' ) );
		self::metric( __( 'Failed in the last 7 days', 'dawsonyweb-integration-watchdog' ), $jobs['failed'], 'jobs', $jobs['failed'] > 0 );
		echo '</div><div class="dwiw-help-grid">';

		self::card( __( 'Overdue jobs', 'dawsonyweb-integration-watchdog' ), __( 'From the oldest 100', 'dawsonyweb-integration-watchdog' ) );
		self::hooks_table( Jobs::top_hooks( 'overdue' ), __( 'Nothing is overdue', 'dawsonyweb-integration-watchdog' ), __( 'Background jobs are running on time.', 'dawsonyweb-integration-watchdog' ) );
		echo '</section>';

		self::card( __( 'Failed jobs', 'dawsonyweb-integration-watchdog' ), __( 'From the latest 100', 'dawsonyweb-integration-watchdog' ) );
		self::hooks_table( Jobs::top_hooks( 'failed' ), __( 'Nothing has failed', 'dawsonyweb-integration-watchdog' ), __( 'No background job has failed in the last 7 days.', 'dawsonyweb-integration-watchdog' ) );
		echo '</section></div>';

		self::cron_card();
		echo '<div class="dwiw-pro-tip"><p>' . esc_html__( 'To see or re-run individual jobs, use WooCommerce\'s own list.', 'dawsonyweb-integration-watchdog' ) . ' <a href="' . esc_url( Jobs::admin_url() ) . '">' . esc_html__( 'Open scheduled actions', 'dawsonyweb-integration-watchdog' ) . '</a></p></div>';
	}

	private static function row( string $id, string $label ): void {
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
	}

	private static function settings(): void {
		$settings = Settings::all();
		self::heading( __( 'ALERTS & SETTINGS', 'dawsonyweb-integration-watchdog' ), __( 'Who hears about it, and when', 'dawsonyweb-integration-watchdog' ), __( 'Alerts are sent by email and shown as notices in the WordPress admin. Each problem is reported once, not on every failure.', 'dawsonyweb-integration-watchdog' ) );

		self::card( __( 'Alerts', 'dawsonyweb-integration-watchdog' ) );
		self::form( 'save_settings', array(), 'dwiw-settings' );
		echo '<table class="form-table" role="presentation"><tbody>';

		self::row( 'dwiw-alert-email', __( 'Send alerts to', 'dawsonyweb-integration-watchdog' ) );
		echo '<input class="regular-text" id="dwiw-alert-email" name="settings[alert_email]" type="email" value="' . esc_attr( (string) $settings['alert_email'] ) . '" placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '"><p class="description">' . esc_html__( 'Leave empty to use the site administrator\'s address.', 'dawsonyweb-integration-watchdog' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Tell me when', 'dawsonyweb-integration-watchdog' ) . '</th><td>';
		$switches = array(
			'alert_disabled' => __( 'WooCommerce switches a webhook off', 'dawsonyweb-integration-watchdog' ),
			'alert_warning'  => __( 'A webhook starts failing (early warning)', 'dawsonyweb-integration-watchdog' ),
			'alert_jobs'     => __( 'Background jobs back up', 'dawsonyweb-integration-watchdog' ),
		);
		foreach ( $switches as $key => $label ) {
			echo '<p><label class="dwiw-toggle"><input type="checkbox" name="settings[' . esc_attr( $key ) . ']" value="1" ' . checked( ! empty( $settings[ $key ] ), true, false ) . '> ' . esc_html( $label ) . '</label></p>';
		}
		echo '</td></tr>';

		self::row( 'dwiw-warning-percent', __( 'Early warning at', 'dawsonyweb-integration-watchdog' ) );
		echo '<input class="small-text" id="dwiw-warning-percent" name="settings[warning_percent]" type="number" min="10" max="90" step="5" value="' . esc_attr( (string) $settings['warning_percent'] ) . '"> % <p class="description">' . esc_html(
			sprintf(
				/* translators: %d: number of failures. */
				_n( 'Of the failure limit below. With the current settings you are warned after %d failure in a row.', 'Of the failure limit below. With the current settings you are warned after %d failures in a row.', Settings::warning_threshold( Webhooks::limit() ), 'dawsonyweb-integration-watchdog' ),
				Settings::warning_threshold( Webhooks::limit() )
			)
		) . '</p></td></tr>';

		self::row( 'dwiw-failure-limit', __( 'Failure limit', 'dawsonyweb-integration-watchdog' ) );
		echo '<input class="small-text" id="dwiw-failure-limit" name="settings[failure_limit]" type="number" min="5" max="100" value="' . esc_attr( (string) $settings['failure_limit'] ) . '"><p class="description">' . esc_html__( 'How many failures in a row WooCommerce allows before it switches a webhook off. WooCommerce\'s own setting is 5. A higher number gives a destination longer to recover from an outage before your shop stops sending.', 'dawsonyweb-integration-watchdog' ) . '</p></td></tr>';

		self::row( 'dwiw-overdue-minutes', __( 'A background job is overdue after', 'dawsonyweb-integration-watchdog' ) );
		echo '<input class="small-text" id="dwiw-overdue-minutes" name="settings[jobs_overdue_minutes]" type="number" min="15" max="1440" value="' . esc_attr( (string) $settings['jobs_overdue_minutes'] ) . '"> ' . esc_html__( 'minutes', 'dawsonyweb-integration-watchdog' ) . '</td></tr>';

		self::row( 'dwiw-overdue-count', __( 'Alert when this many are overdue', 'dawsonyweb-integration-watchdog' ) );
		echo '<input class="small-text" id="dwiw-overdue-count" name="settings[jobs_overdue_count]" type="number" min="1" max="10000" value="' . esc_attr( (string) $settings['jobs_overdue_count'] ) . '"><p class="description">' . esc_html__( 'At most one alert a day.', 'dawsonyweb-integration-watchdog' ) . '</p></td></tr>';

		echo '</tbody></table><div class="dwiw-save-bar"><button class="button button-primary" type="submit">' . esc_html__( 'Save settings', 'dawsonyweb-integration-watchdog' ) . '</button><span>' . esc_html__( 'No more than 20 alert emails are sent in a day.', 'dawsonyweb-integration-watchdog' ) . '</span></div></form></section>';

		self::card( __( 'Check it works', 'dawsonyweb-integration-watchdog' ) );
		/* translators: %s: email address. */
		echo '<div class="dwiw-card-body"><p>' . esc_html( sprintf( __( 'Send a test alert to %s to make sure email from this site reaches you.', 'dawsonyweb-integration-watchdog' ), Settings::alert_email() ) ) . '</p><div class="dwiw-actions">';
		self::action( 'test_alert', __( 'Send a test alert', 'dawsonyweb-integration-watchdog' ), array(), true );
		self::action( 'run_check', __( 'Run the check now', 'dawsonyweb-integration-watchdog' ), array( 'return_tab' => 'settings' ) );
		echo '</div></div></section>';
	}

	private static function help(): void {
		self::heading( __( 'HELP', 'dawsonyweb-integration-watchdog' ), __( 'What the watchdog does, and what to do when it barks', 'dawsonyweb-integration-watchdog' ), __( 'It watches and warns. It never changes a webhook unless you click the button.', 'dawsonyweb-integration-watchdog' ) );
		echo '<div class="dwiw-help-grid">';

		self::card( __( 'Why webhooks get switched off', 'dawsonyweb-integration-watchdog' ) );
		echo '<div class="dwiw-card-body"><p>' . esc_html__( 'A webhook sends an event, such as a new order, to another system: a warehouse, an accounts package, an automation tool. If that system is down or returns an error, the delivery fails.', 'dawsonyweb-integration-watchdog' ) . '</p><p>' . esc_html__( 'After several failures in a row, WooCommerce switches the webhook off for good. It does not email you or show a notice. Orders keep arriving in your shop and stop reaching the other system until someone notices.', 'dawsonyweb-integration-watchdog' ) . '</p></div></section>';

		self::card( __( 'When you get an alert', 'dawsonyweb-integration-watchdog' ) );
		echo '<div class="dwiw-card-body"><ol class="dwiw-steps"><li>' . esc_html__( 'Check the other system is up. The alert names the address and the error it gave.', 'dawsonyweb-integration-watchdog' ) . '</li><li>' . esc_html__( 'Open Webhooks and press "Switch back on". This clears the failure count.', 'dawsonyweb-integration-watchdog' ) . '</li><li>' . esc_html__( 'Find out what was missed. Deliveries that failed, or that never happened while the webhook was off, are not sent again.', 'dawsonyweb-integration-watchdog' ) . '</li></ol></div></section>';

		self::card( __( 'Background jobs and scheduled tasks', 'dawsonyweb-integration-watchdog' ) );
		echo '<div class="dwiw-card-body"><p>' . esc_html__( 'WooCommerce does not send a webhook the instant an order is placed. It queues a background job, and WordPress\'s scheduler runs the queue. If the scheduler stops, webhooks stop too, with nothing marked as failed.', 'dawsonyweb-integration-watchdog' ) . '</p><p>' . esc_html__( 'The watchdog runs its own job every 15 minutes. If that job stops arriving, it knows scheduled tasks are not running and says so on the Overview.', 'dawsonyweb-integration-watchdog' ) . '</p></div></section>';

		self::card( __( 'What it does not do', 'dawsonyweb-integration-watchdog' ) );
		echo '<div class="dwiw-card-body"><p>' . esc_html__( 'It does not resend missed deliveries, retry failures or switch webhooks back on by itself. It does not watch webhooks that belong to another plugin\'s own system, only WooCommerce\'s. It sends nothing to DawsonyWeb or anyone else: alerts go to your email address only.', 'dawsonyweb-integration-watchdog' ) . '</p></div></section>';
		echo '</div>';

		self::card( __( 'Questions', 'dawsonyweb-integration-watchdog' ) );
		echo '<div class="dwiw-card-body dwiw-help">';
		$answers = array(
			__( 'Why does it say "none seen since the watchdog was switched on"?', 'dawsonyweb-integration-watchdog' ) => __( 'The watchdog only knows about deliveries made after it was activated. As soon as the webhook next fires, the result appears.', 'dawsonyweb-integration-watchdog' ),
			__( 'WooCommerce says 5 failures, but my webhook was switched off on the seventh. Why?', 'dawsonyweb-integration-watchdog' ) => __( 'WooCommerce checks whether the count is already above the limit before adding the new failure. With a limit of 5, the count reaches 6 and the next failure switches it off. The watchdog always works from the real numbers.', 'dawsonyweb-integration-watchdog' ),
			__( 'Should I raise the failure limit?', 'dawsonyweb-integration-watchdog' ) => __( 'If the other system has short outages, a higher limit stops a brief problem switching the webhook off. It does not make failed deliveries succeed: anything sent during the outage is still lost.', 'dawsonyweb-integration-watchdog' ),
			__( 'I am not getting the emails.', 'dawsonyweb-integration-watchdog' ) => __( 'Use "Send a test alert" on the Alerts & settings tab. If it does not arrive, the site\'s email is the problem, not the watchdog. Alerts also appear on WooCommerce admin screens and in the Integration Watchdog overview.', 'dawsonyweb-integration-watchdog' ),
			__( 'Does it slow my shop down?', 'dawsonyweb-integration-watchdog' ) => __( 'No. It does a few seconds of counting every 15 minutes in the background and stores a small amount of information about each webhook. It never loads on the pages your customers see.', 'dawsonyweb-integration-watchdog' ),
		);
		foreach ( $answers as $question => $answer ) {
			echo '<details><summary>' . esc_html( $question ) . '</summary><p>' . esc_html( $answer ) . '</p></details>';
		}
		echo '</div></section>';

		echo '<div class="dwiw-pro-tip"><p><strong>' . esc_html__( 'Need this fixed?', 'dawsonyweb-integration-watchdog' ) . '</strong> ' . esc_html__( 'If an integration keeps failing or you need to work out what was missed, DawsonyWeb can help.', 'dawsonyweb-integration-watchdog' ) . ' <a href="' . esc_url( Settings::help_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get in touch', 'dawsonyweb-integration-watchdog' ) . '</a></p></div>';
	}
}
