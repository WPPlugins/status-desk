<?php
/**
 * Admin screen: WooCommerce → Status Desk.
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class Admin {
	/**
	 * Admin page slug.
	 */
	const PAGE = 'status-desk';

	/**
	 * Rows per page in the managed-status table.
	 */
	const PER_PAGE = 20;

	/**
	 * Show the search box from this many statuses on.
	 */
	const SEARCH_FROM = 10;

	/**
	 * Maximum next-status buttons per status.
	 */
	const MAX_NEXT = Settings::MAX_NEXT;

	/**
	 * The plugin's own page on the author's site.
	 */
	const PLUGIN_PAGE = 'https://wedoingood.com/plugins/status-desk/';

	/**
	 * The plugin's support forum on WordPress.org.
	 */
	const SUPPORT_URL = 'https://wordpress.org/support/plugin/status-desk/';

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Extension fields of the form being saved.
	 *
	 * @var array
	 */
	private static $extension_fields = array();

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'woocommerce_screen_ids', array( $this, 'add_screen_id' ) );
		add_action( 'admin_post_status_desk_save_status', array( $this, 'handle_save_status' ) );
		add_action( 'admin_post_status_desk_delete_status', array( $this, 'handle_delete_status' ) );
		add_action( 'admin_post_status_desk_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_status_desk_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_status_desk_create_example', array( $this, 'handle_create_example' ) );
	}

	/**
	 * Tabs: slug => label.
	 *
	 * @return array
	 */
	public static function tabs() {
		$tabs = array(
			'statuses' => __( 'Statuses', 'status-desk' ),
			'import'   => __( 'Import', 'status-desk' ),
			'settings' => __( 'Settings', 'status-desk' ),
		);

		/**
		 * Filter the admin tabs.
		 *
		 * @param array $tabs Tabs.
		 */
		$tabs = (array) apply_filters( 'status_desk_admin_tabs', $tabs );

		// Status Desk Pro stays the last tab, also after tabs added by add-ons.
		if ( Pro_Notes::tab_visible() ) {
			$tabs['pro'] = __( 'Status Desk Pro', 'status-desk' );
		}
		return $tabs;
	}

	/**
	 * Register the submenu under WooCommerce.
	 *
	 * @return void
	 */
	public function register_menu() {
		$this->hook = (string) add_submenu_page(
			'woocommerce',
			__( 'Status Desk', 'status-desk' ),
			__( 'Status Desk', 'status-desk' ),
			'manage_woocommerce',
			self::PAGE,
			array( $this, 'render_page' )
		);

		if ( '' !== $this->hook ) {
			add_action( 'load-' . $this->hook, array( $this, 'add_contextual_help' ) );
		}
	}

	/**
	 * Load WooCommerce admin styles/scripts (help tips, enhanced selects) on the plugin page.
	 *
	 * @param array $ids Screen ids.
	 * @return array
	 */
	public function add_screen_id( $ids ) {
		if ( is_array( $ids ) ) {
			$ids[] = 'woocommerce_page_' . self::PAGE;
		}
		return $ids;
	}

	/**
	 * Assets for the plugin page only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( '' === $this->hook || $hook !== $this->hook ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'status-desk-admin', STATUS_DESK_URL . 'assets/css/admin.css', array( 'dashicons' ), STATUS_DESK_VERSION );
		$deps = array( 'jquery', 'wp-color-picker' );
		if ( wp_script_is( 'selectWoo', 'registered' ) ) {
			$deps[] = 'selectWoo';
		}
		if ( wp_script_is( 'jquery-tiptip', 'registered' ) ) {
			$deps[] = 'jquery-tiptip';
		}
		wp_enqueue_script( 'status-desk-admin', STATUS_DESK_URL . 'assets/js/admin.js', $deps, STATUS_DESK_VERSION, true );
		wp_localize_script(
			'status-desk-admin',
			'statusDeskAdmin',
			array(
				'maxNext'     => self::MAX_NEXT,
				/* translators: %d: maximum number of buttons */
				'maxNextText' => sprintf( __( 'You can choose up to %d buttons.', 'status-desk' ), self::MAX_NEXT ),
				'placeholder' => __( 'Choose statuses…', 'status-desk' ),
				'paidHint'    => __( 'Not needed while the order counts as paid.', 'status-desk' ),
			)
		);
		wp_add_inline_style( 'status-desk-admin', Orders_List::build_css() );
	}

	/**
	 * Help shown in the WordPress "Help" tab at the top of the screen.
	 *
	 * @return void
	 */
	public function add_contextual_help() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		foreach ( self::help_sections() as $index => $section ) {
			$content = '';
			foreach ( $section['paragraphs'] as $paragraph ) {
				$content .= '<p>' . esc_html( $paragraph ) . '</p>';
			}
			$screen->add_help_tab(
				array(
					'id'      => 'status-desk-help-' . $index,
					'title'   => $section['title'],
					'content' => $content,
				)
			);
		}

		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'More help', 'status-desk' ) . '</strong></p>'
			. '<p><a href="' . esc_url( Pro_Notes::page_url( 'help-plugin-page' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Plugin page', 'status-desk' ) . '</a></p>'
			. '<p><a href="' . esc_url( self::SUPPORT_URL ) . '">' . esc_html__( 'Support forum', 'status-desk' ) . '</a></p>'
		);
	}

	/**
	 * Base URL of a tab.
	 *
	 * @param string $tab  Tab slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $tab = 'statuses', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * URL of the orders list filtered by a status, for HPOS and post storage.
	 *
	 * @param string $status Status slug without wc- ("trash" for the Trash).
	 * @return string
	 */
	public static function orders_url( $status ) {
		$status = sanitize_key( (string) $status );
		$value  = 'trash' === $status ? 'trash' : 'wc-' . $status;

		if ( Settings::hpos_enabled() ) {
			return add_query_arg(
				array(
					'page'   => 'wc-orders',
					'status' => $value,
				),
				admin_url( 'admin.php' )
			);
		}

		return add_query_arg(
			array(
				'post_type'   => 'shop_order',
				'post_status' => $value,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * WooCommerce-style help tip.
	 *
	 * @param string $text Tip text.
	 * @return string HTML (escaped).
	 */
	public static function help_tip( $text ) {
		// The tooltip renders its text as HTML.
		$text = Settings::plain_text( $text );
		if ( function_exists( 'wc_help_tip' ) ) {
			return wc_help_tip( $text );
		}
		return '<span class="woocommerce-help-tip" tabindex="0" aria-label="' . esc_attr( $text ) . '" data-tip="' . esc_attr( $text ) . '"></span>';
	}

	/**
	 * Print a help tip, escaped at output.
	 *
	 * @param string $text Tip text (plain).
	 * @return void
	 */
	public static function print_help_tip( $text ) {
		echo wp_kses( self::help_tip( $text ), self::help_tip_html() );
	}

	/**
	 * Tags and attributes a help tip may contain (for wp_kses()).
	 *
	 * @return array
	 */
	public static function help_tip_html() {
		return array(
			'span' => array(
				'class'      => true,
				'tabindex'   => true,
				'aria-label' => true,
				'data-tip'   => true,
			),
		);
	}

	/**
	 * A query-string value as an unslashed, NOT sanitized string ('' when missing or not a scalar).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function query( $key ) {
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? (string) wp_unslash( $_GET[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only view state; every caller sanitizes.
	}

	/**
	 * Non-empty keys from a list that was run through sanitize_key().
	 *
	 * @param mixed $values Sanitized values.
	 * @return string[]
	 */
	private static function key_list( $values ) {
		if ( ! is_array( $values ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$values,
				static function ( $value ) {
					return is_string( $value ) && '' !== $value;
				}
			)
		);
	}

	/**
	 * Fields that extensions add to Status Desk forms (status_desk_ext[<extension>][<field>]), as read by the current handler.
	 *
	 * @return array
	 */
	public static function extension_fields() {
		return self::$extension_fields;
	}

	/**
	 * Current view on the Statuses tab: list, new or edit.
	 *
	 * @return string
	 */
	private static function current_view() {
		if ( '' !== self::query( 'edit' ) ) {
			return 'edit';
		}
		if ( 'new' === sanitize_key( self::query( 'action' ) ) ) {
			return 'new';
		}
		return 'list';
	}

	/**
	 * Render the admin page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage order statuses.', 'status-desk' ) );
		}

		$tabs       = self::tabs();
		$active_tab = '' !== self::query( 'tab' ) ? sanitize_key( self::query( 'tab' ) ) : 'statuses';
		if ( ! isset( $tabs[ $active_tab ] ) ) {
			$active_tab = 'statuses';
		}
		$view = 'statuses' === $active_tab ? self::current_view() : 'list';

		echo '<div class="wrap sdesk-wrap">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Status Desk', 'status-desk' ) . '</h1>';
		if ( 'statuses' === $active_tab && 'list' === $view ) {
			echo ' <a class="page-title-action" href="' . esc_url( self::url( 'statuses', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add status', 'status-desk' ) . '</a>';
		}
		echo '<hr class="wp-header-end">';

		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Status Desk sections', 'status-desk' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			$current = $slug === $active_tab;
			echo '<a class="nav-tab' . ( $current ? ' nav-tab-active' : '' ) . '"' . ( $current ? ' aria-current="page"' : '' ) . ' href="' . esc_url( self::url( $slug ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		$this->render_notice();

		switch ( $active_tab ) {
			case 'import':
				$this->render_import_tab();
				break;
			case 'settings':
				$this->render_settings_tab();
				break;
			case 'pro':
				Pro_Notes::render_pro_tab();
				break;
			case 'statuses':
				if ( 'list' === $view ) {
					$this->render_statuses_list();
				} else {
					$this->render_status_form_view( $view );
				}
				break;
			default:
				/**
				 * Render a custom tab added through status_desk_admin_tabs.
				 *
				 * @param string $tab Tab slug.
				 */
				do_action( 'status_desk_render_tab', $active_tab );
		}

		echo '</div>';
	}

	// Statuses: list view.

	/**
	 * List of managed statuses, delete confirmation and hints.
	 *
	 * @return void
	 */
	private function render_statuses_list() {
		$statuses    = Settings::statuses();
		$delete_slug = Settings::sanitize_slug( sanitize_key( self::query( 'delete' ) ) );

		if ( '' !== $delete_slug && ! isset( $statuses[ $delete_slug ] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Managed status was not found.', 'status-desk' ) . '</p></div>';
			$delete_slug = '';
		}

		if ( empty( $statuses ) ) {
			$this->render_empty_state();
			return;
		}

		if ( Orders_List::has_buttons() && Orders_List::actions_column_hidden() ) {
			echo '<div class="notice notice-info inline sdesk-actions-hint"><p>';
			echo esc_html__( 'Next-status buttons are shown in the Actions column of the orders list. That column is hidden for you right now (WooCommerce hides it by default). The buttons are also available in the order preview.', 'status-desk' ) . ' ';
			echo '<a class="button button-small" href="' . esc_url( Orders_List::show_actions_url( self::url() ) ) . '">' . esc_html__( 'Show the Actions column', 'status-desk' ) . '</a>';
			echo '</p></div>';
		}

		if ( '' !== $delete_slug ) {
			$this->render_delete_confirmation( $statuses[ $delete_slug ] );
		}

		/**
		 * Print content above the list of managed statuses.
		 *
		 * @param array $statuses Managed statuses.
		 */
		do_action( 'status_desk_before_statuses_list', $statuses );

		Pro_Notes::print_statuses_card( $statuses );

		$this->render_status_table( $statuses );
	}

	/**
	 * Empty state.
	 *
	 * @return void
	 */
	private function render_empty_state() {
		echo '<div class="sdesk-card sdesk-empty">';
		echo '<h2>' . esc_html__( 'No custom statuses yet', 'status-desk' ) . '</h2>';
		echo '<p>' . esc_html__( 'Add statuses that match how your shop handles orders, for example "Packed" and "Shipped".', 'status-desk' ) . '</p>';
		echo '<div class="sdesk-empty-actions"><a class="button button-primary" href="' . esc_url( self::url( 'statuses', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add your first status', 'status-desk' ) . '</a> ';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sdesk-inline-form">';
		wp_nonce_field( 'status_desk_create_example' );
		echo '<input type="hidden" name="action" value="status_desk_create_example" />';
		echo '<button type="submit" class="button">' . esc_html__( 'Create example: Packed → Shipped', 'status-desk' ) . '</button>';
		echo '</form></div>';
		echo '<p class="description">' . esc_html__( 'Switching from another custom-status plugin?', 'status-desk' ) . ' <a href="' . esc_url( self::url( 'import' ) ) . '">' . esc_html__( 'Import its statuses', 'status-desk' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Delete confirmation panel.
	 *
	 * @param array $status Status.
	 * @return void
	 */
	private function render_delete_confirmation( array $status ) {
		$order_count = Settings::count_orders_with_status( $status['slug'] );
		$trash_count = Settings::count_trashed_orders_with_status( $status['slug'] );
		$search      = sanitize_text_field( self::query( 'status_search' ) );
		$page        = max( 1, absint( self::query( 'status_page' ) ) );
		$cancel_args = array();
		if ( '' !== $search ) {
			$cancel_args['status_search'] = $search;
		}
		if ( $page > 1 ) {
			$cancel_args['status_page'] = $page;
		}
		$cancel_url = self::url( 'statuses', $cancel_args );

		echo '<div class="sdesk-card sdesk-delete-confirmation" role="region" aria-labelledby="sdesk-delete-title">';
		echo '<h2 id="sdesk-delete-title">';
		/* translators: %s: status label */
		printf( esc_html__( 'Delete status "%s"?', 'status-desk' ), esc_html( (string) $status['label'] ) );
		echo '</h2>';

		if ( $order_count > 0 || $trash_count > 0 ) {
			echo '<div class="notice notice-error inline">';
			if ( $order_count > 0 ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: 1: order count, 2: status label */
						_n( '%1$d order currently uses "%2$s". Reassign it before deleting this status.', '%1$d orders currently use "%2$s". Reassign them before deleting this status.', $order_count, 'status-desk' ),
						$order_count,
						$status['label']
					)
				) . '</p>';
			}
			if ( $trash_count > 0 ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %d: order count */
						_n( '%d order in the Trash had this status. Delete it permanently, or restore and reassign it first.', '%d orders in the Trash had this status. Delete them permanently, or restore and reassign them first.', $trash_count, 'status-desk' ),
						$trash_count
					)
				) . '</p>';
			}
			echo '</div><p>';
			if ( $order_count > 0 ) {
				echo '<a class="button button-primary" href="' . esc_url( self::orders_url( $status['slug'] ) ) . '">' . esc_html__( 'View affected orders', 'status-desk' ) . '</a> ';
			}
			if ( $trash_count > 0 ) {
				echo '<a class="button" href="' . esc_url( self::orders_url( 'trash' ) ) . '">' . esc_html__( 'Open the Trash', 'status-desk' ) . '</a> ';
			}
			echo '<a href="' . esc_url( $cancel_url ) . '">' . esc_html__( 'Cancel', 'status-desk' ) . '</a></p>';
			echo '</div>';
			return;
		}

		echo '<p>';
		/* translators: %s: status slug */
		printf( esc_html__( 'This removes wc-%s from your order statuses. No orders use it. Other plugins or custom code may still refer to this slug.', 'status-desk' ), esc_html( (string) $status['slug'] ) );
		echo '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'status_desk_delete_status' );
		echo '<input type="hidden" name="action" value="status_desk_delete_status" />';
		echo '<input type="hidden" name="slug" value="' . esc_attr( (string) $status['slug'] ) . '" />';
		echo '<input type="hidden" name="return_search" value="' . esc_attr( $search ) . '" />';
		echo '<input type="hidden" name="return_page" value="' . esc_attr( (string) $page ) . '" />';
		echo '<p><label><input type="checkbox" name="confirm_delete" value="1" required /> ' . esc_html__( 'I understand this status definition will be permanently removed.', 'status-desk' ) . '</label></p>';
		echo '<p><button type="submit" class="button sdesk-button-delete">' . esc_html__( 'Delete status permanently', 'status-desk' ) . '</button> ';
		echo '<a href="' . esc_url( $cancel_url ) . '">' . esc_html__( 'Cancel', 'status-desk' ) . '</a></p>';
		echo '</form></div>';
	}

	/**
	 * Print a status badge (uses the same CSS as the orders list).
	 *
	 * @param array $status Status.
	 * @return void
	 */
	private static function print_badge( array $status ) {
		echo '<mark class="order-status status-' . esc_attr( $status['slug'] ) . '"><span>' . esc_html( $status['label'] ) . '</span></mark>';
	}

	/**
	 * Tags and attributes allowed in the Emails column links (for wp_kses()).
	 *
	 * @return array
	 */
	private static function link_html() {
		return array(
			'a' => array(
				'href'       => true,
				'class'      => true,
				'aria-label' => true,
			),
		);
	}

	/**
	 * Text of a link in the Emails column: the email name, marked when the email is switched off.
	 *
	 * @param string $name Email name, e.g. "Customer".
	 * @param bool   $on   Whether the email is switched on in WooCommerce.
	 * @return string Plain text.
	 */
	public static function email_link_text( $name, $on ) {
		/* translators: %s: email name, e.g. Customer */
		return $on ? (string) $name : sprintf( __( '%s (off)', 'status-desk' ), $name );
	}

	/**
	 * Managed statuses table (WordPress list-table markup, responsive).
	 *
	 * @param array $statuses Managed statuses.
	 * @return void
	 */
	private function render_status_table( array $statuses ) {
		$search    = sanitize_text_field( self::query( 'status_search' ) );
		$page      = max( 1, absint( self::query( 'status_page' ) ) );
		$highlight = Settings::sanitize_slug( sanitize_key( self::query( 'highlight' ) ) );
		$total_all = count( $statuses );

		if ( '' !== $search ) {
			$statuses = array_filter(
				$statuses,
				static function ( $status ) use ( $search ) {
					return false !== stripos( (string) ( $status['label'] ?? '' ), $search )
						|| false !== stripos( (string) ( $status['slug'] ?? '' ), $search );
				}
			);
		}

		$total_items = count( $statuses );
		$total_pages = max( 1, (int) ceil( $total_items / self::PER_PAGE ) );
		$page        = min( $page, $total_pages );
		$statuses    = array_slice( $statuses, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE, true );

		if ( $total_all >= self::SEARCH_FROM || '' !== $search ) {
			echo '<form method="get" class="sdesk-search-form">';
			echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '" />';
			echo '<input type="hidden" name="tab" value="statuses" />';
			echo '<p class="search-box">';
			echo '<label class="screen-reader-text" for="sdesk-status-search">' . esc_html__( 'Search statuses', 'status-desk' ) . '</label>';
			echo '<input id="sdesk-status-search" type="search" name="status_search" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search by label or slug', 'status-desk' ) . '" /> ';
			echo '<button type="submit" class="button">' . esc_html__( 'Search statuses', 'status-desk' ) . '</button>';
			if ( '' !== $search ) {
				echo ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Reset', 'status-desk' ) . '</a>';
			}
			echo '</p></form>';
		}

		if ( empty( $statuses ) ) {
			echo '<p class="sdesk-clear">' . esc_html__( 'No statuses match this search.', 'status-desk' ) . '</p>';
			return;
		}

		$choices = self::status_choices();
		$counts  = Settings::order_counts();
		$columns = array(
			'status'      => array( __( 'Status', 'status-desk' ), __( 'How the status label looks in the orders list. Click it to edit.', 'status-desk' ) ),
			'slug'        => array( __( 'Slug', 'status-desk' ), __( 'Internal ID saved on orders. Used by other plugins and integrations.', 'status-desk' ) ),
			'position'    => array( __( 'Shown after', 'status-desk' ), __( 'The status this one appears after in lists and dropdowns.', 'status-desk' ) ),
			'behavior'    => array( __( 'Behavior', 'status-desk' ), __( 'Payment, editing and report settings for this status.', 'status-desk' ) ),
			'next'        => array( __( 'Buttons', 'status-desk' ), __( 'One-click buttons offered for orders in this status.', 'status-desk' ) ),
			'emails'      => array( __( 'Emails', 'status-desk' ), __( 'Emails sent when an order gets this status. Click to edit the email.', 'status-desk' ) ),
			'order_count' => array( __( 'Orders', 'status-desk' ), __( 'Number of orders with this status now. Click to see them.', 'status-desk' ) ),
		);

		echo '<table class="wp-list-table widefat fixed striped table-view-list sdesk-table sdesk-table-badges sdesk-clear"><thead><tr>';
		foreach ( $columns as $key => $column ) {
			echo '<th scope="col" class="manage-column column-' . esc_attr( $key ) . ( 'status' === $key ? ' column-primary' : '' ) . '">' . esc_html( $column[0] ) . ' ';
			self::print_help_tip( $column[1] );
			echo '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $statuses as $status ) {
			$order_count = $counts[ $status['slug'] ] ?? 0;
			$edit_url    = self::url( 'statuses', array( 'edit' => $status['slug'] ) );
			$delete_args = array( 'delete' => $status['slug'] );
			if ( '' !== $search ) {
				$delete_args['status_search'] = $search;
			}
			if ( $page > 1 ) {
				$delete_args['status_page'] = $page;
			}

			$behavior = array();
			if ( ! empty( $status['is_paid'] ) ) {
				$behavior[] = __( 'Paid', 'status-desk' );
			}
			if ( ! empty( $status['needs_payment'] ) && empty( $status['is_paid'] ) ) {
				$behavior[] = __( 'Awaiting payment', 'status-desk' );
			}
			if ( ! empty( $status['is_editable'] ) ) {
				$behavior[] = __( 'Editable', 'status-desk' );
			}
			if ( empty( $status['in_reports'] ) ) {
				$behavior[] = __( 'Not in reports', 'status-desk' );
			}
			if ( empty( $status['show_in_admin_list'] ) ) {
				$behavior[] = __( 'Hidden in lists', 'status-desk' );
			}

			$next = array();
			foreach ( $status['next_statuses'] as $target ) {
				$next[] = $choices[ $target ] ?? $target;
			}

			$email_links = array();
			if ( ! empty( $status['email_customer'] ) ) {
				$email_links[] = '<a href="' . esc_url( Emails::settings_url( Emails::key( $status['slug'] ) ) ) . '">' . esc_html( self::email_link_text( __( 'Customer', 'status-desk' ), Emails::is_switched_on( Emails::key( $status['slug'] ) ) ) ) . '</a>';
			}

			/**
			 * Filter the email links shown in the Emails column of the status list.
			 *
			 * @param string[] $email_links Links (escaped HTML).
			 * @param array    $status      Managed status.
			 */
			$email_links = (array) apply_filters( 'status_desk_status_email_links', $email_links, $status );

			/* translators: %s: status label */
			$edit_label = sprintf( __( 'Edit status %s', 'status-desk' ), $status['label'] );
			/* translators: %s: status label */
			$delete_label = sprintf( __( 'Delete status %s', 'status-desk' ), $status['label'] );

			echo '<tr id="sdesk-status-' . esc_attr( (string) $status['slug'] ) . '"' . ( $highlight === $status['slug'] ? ' class="sdesk-highlight"' : '' ) . '>';

			echo '<td class="column-status column-primary has-row-actions">';
			echo '<a class="row-title" href="' . esc_url( $edit_url ) . '" aria-label="' . esc_attr( $edit_label ) . '">';
			self::print_badge( $status );
			echo '</a>';
			/**
			 * Print extra details under the status badge in the status list.
			 *
			 * @param array $status Managed status.
			 */
			do_action( 'status_desk_status_table_after_badge', $status );
			echo '<div class="row-actions">';
			echo '<span class="edit"><a href="' . esc_url( $edit_url ) . '" aria-label="' . esc_attr( $edit_label ) . '">' . esc_html__( 'Edit', 'status-desk' ) . '</a> | </span>';
			echo '<span class="delete"><a class="submitdelete" href="' . esc_url( self::url( 'statuses', $delete_args ) ) . '" aria-label="' . esc_attr( $delete_label ) . '">' . esc_html__( 'Delete', 'status-desk' ) . '</a></span>';
			echo '</div>';
			echo '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'status-desk' ) . '</span></button>';
			echo '</td>';

			echo '<td class="column-slug" data-colname="' . esc_attr( $columns['slug'][0] ) . '"><code>wc-' . esc_html( (string) $status['slug'] ) . '</code></td>';
			echo '<td class="column-position" data-colname="' . esc_attr( $columns['position'][0] ) . '">' . esc_html( $choices[ $status['position_after'] ] ?? $status['position_after'] ) . '</td>';
			echo '<td class="column-behavior" data-colname="' . esc_attr( $columns['behavior'][0] ) . '">' . esc_html( empty( $behavior ) ? '—' : implode( ', ', $behavior ) ) . '</td>';
			echo '<td class="column-next" data-colname="' . esc_attr( $columns['next'][0] ) . '">' . esc_html( empty( $next ) ? '—' : implode( ', ', $next ) ) . '</td>';
			echo '<td class="column-emails" data-colname="' . esc_attr( $columns['emails'][0] ) . '">';
			echo empty( $email_links ) ? '—' : wp_kses( implode( ', ', $email_links ), self::link_html() );
			echo '</td>';
			echo '<td class="column-order_count" data-colname="' . esc_attr( $columns['order_count'][0] ) . '">' . ( $order_count > 0 ? '<a href="' . esc_url( self::orders_url( $status['slug'] ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: 1: order count, 2: status label */ _n( '%1$d order with status %2$s', '%1$d orders with status %2$s', $order_count, 'status-desk' ), $order_count, $status['label'] ) ) . '">' . esc_html( (string) $order_count ) . '</a>' : '0' ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';

		if ( $total_pages > 1 ) {
			$base = str_replace(
				'999999999',
				'%#%',
				self::url(
					'statuses',
					array(
						'status_search' => $search,
						'status_page'   => 999999999,
					)
				)
			);
			echo '<div class="tablenav bottom"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => $base,
						'format'    => '',
						'current'   => $page,
						'total'     => $total_pages,
						'prev_text' => __( 'Previous', 'status-desk' ),
						'next_text' => __( 'Next', 'status-desk' ),
					)
				)
			);
			echo '</div></div>';
		}
	}

	// Statuses: add / edit view.

	/**
	 * Add or edit view.
	 *
	 * @param string $view new|edit.
	 * @return void
	 */
	private function render_status_form_view( $view ) {
		$editing = null;
		if ( 'edit' === $view ) {
			$edit_slug = Settings::sanitize_slug( sanitize_key( self::query( 'edit' ) ) );
			$editing   = Settings::status( $edit_slug );
			if ( null === $editing ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Managed status was not found.', 'status-desk' ) . '</p></div>';
				echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'Back to statuses', 'status-desk' ) . '</a></p>';
				return;
			}
		}

		// Values typed before a validation error are restored once.
		$key  = 'status_desk_form_' . get_current_user_id();
		$kept = get_transient( $key );
		if ( is_array( $kept ) ) {
			delete_transient( $key );
		}

		$this->render_status_form( $editing, is_array( $kept ) ? $kept : null );
	}

	/**
	 * Create/edit form.
	 *
	 * @param array|null $editing Status being edited or null.
	 * @param array|null $kept    Values from a failed submit.
	 * @return void
	 */
	private function render_status_form( $editing, $kept = null ) {
		$is_edit = is_array( $editing );
		$status  = $is_edit ? $editing : Settings::status_defaults();
		if ( is_array( $kept ) ) {
			$typed          = Settings::sanitize_status( array_merge( $status, $kept ) );
			$typed['slug']  = $is_edit ? $status['slug'] : Settings::sanitize_slug( $kept['slug'] ?? '' );
			$typed['label'] = Settings::sanitize_label( $kept['label'] ?? '' );
			$status         = array_merge( $status, $typed );
		}
		$preview = array_merge(
			$status,
			array(
				'slug'  => 'sdesk-preview', // Placeholder slug; admin.js draws the preview.
				'label' => '' !== $status['label'] ? $status['label'] : __( 'Preview', 'status-desk' ),
			)
		);

		$error_field = is_array( $kept ) ? (string) ( $kept['_error_field'] ?? '' ) : '';
		$error_text  = is_array( $kept ) ? (string) ( $kept['_error'] ?? '' ) : '';
		$open_row    = static function ( $field ) use ( $error_field ) {
			echo '<tr' . ( $field === $error_field ? ' class="form-invalid"' : '' ) . '>';
		};
		$print_aria  = static function ( $field, $describedby = '' ) use ( $error_field ) {
			if ( $field !== $error_field ) {
				if ( '' !== $describedby ) {
					echo ' aria-describedby="' . esc_attr( $describedby ) . '"';
				}
				return;
			}
			echo ' aria-invalid="true" autofocus aria-describedby="' . esc_attr( trim( 'sdesk-' . $field . '-error ' . $describedby ) ) . '"';
		};
		$print_error = static function ( $field ) use ( $error_field, $error_text ) {
			if ( $field === $error_field && '' !== $error_text ) {
				echo '<p class="sdesk-field-error" id="' . esc_attr( 'sdesk-' . $field . '-error' ) . '">' . esc_html( $error_text ) . '</p>';
			}
		};

		echo '<p class="sdesk-back"><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'Back to statuses', 'status-desk' ) . '</a></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="sdesk-status-form" class="sdesk-form">';
		wp_nonce_field( 'status_desk_save_status' );
		echo '<input type="hidden" name="action" value="status_desk_save_status" />';
		echo '<input type="hidden" name="mode" value="' . esc_attr( $is_edit ? 'edit' : 'create' ) . '" />';

		echo '<h2>';
		if ( $is_edit ) {
			/* translators: %s: status label */
			printf( esc_html__( 'Edit status: %s', 'status-desk' ), esc_html( (string) $editing['label'] ) );
		} else {
			esc_html_e( 'Add status', 'status-desk' );
		}
		echo '</h2>';

		// Section: name and look.
		echo '<div class="sdesk-card"><h3>' . esc_html__( 'Name and look', 'status-desk' ) . '</h3>';
		echo '<table class="form-table" role="presentation"><tbody>';

		$open_row( 'label' );
		echo '<th scope="row"><label for="sdesk-label">' . esc_html__( 'Label', 'status-desk' ) . '</label> ';
		self::print_help_tip( __( 'The status name your team and customers see, e.g. "Packed".', 'status-desk' ) );
		echo '</th><td>';
		echo '<input id="sdesk-label" name="label" type="text" class="regular-text" required value="' . esc_attr( (string) $status['label'] ) . '"';
		$print_aria( 'label' );
		echo ' />';
		$print_error( 'label' );
		echo '</td></tr>';

		$open_row( 'slug' );
		echo '<th scope="row"><label for="sdesk-slug">' . esc_html__( 'Slug', 'status-desk' ) . '</label> ';
		self::print_help_tip( __( 'Internal ID saved on every order (wc-…). Leave empty to create it from the label. It cannot be changed later.', 'status-desk' ) );
		echo '</th><td>';
		if ( $is_edit ) {
			echo '<code>wc-' . esc_html( (string) $status['slug'] ) . '</code>';
			echo '<input type="hidden" name="slug" value="' . esc_attr( (string) $status['slug'] ) . '" />';
			echo '<p class="description">' . esc_html__( 'Locked: existing orders and integrations use it.', 'status-desk' ) . '</p>';
		} else {
			echo '<input id="sdesk-slug" name="slug" type="text" class="regular-text" maxlength="' . esc_attr( (string) Settings::MAX_SLUG_LENGTH ) . '" value="' . esc_attr( (string) $status['slug'] ) . '" placeholder="ready-to-ship"';
			$print_aria( 'slug', 'sdesk-slug-help' );
			echo ' />';
			$print_error( 'slug' );
			/* translators: %d: maximum slug length */
			echo '<p class="description" id="sdesk-slug-help">' . esc_html( sprintf( __( 'Optional. Lowercase letters, numbers, hyphens and underscores, up to %d characters.', 'status-desk' ), Settings::MAX_SLUG_LENGTH ) ) . '</p>';
		}
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="sdesk-color">' . esc_html__( 'Badge color', 'status-desk' ) . '</label> ';
		self::print_help_tip( __( 'Background color of the status label in the orders list. The text color adjusts automatically for readability.', 'status-desk' ) );
		echo '</th><td>';
		echo '<input id="sdesk-color" name="color" type="text" class="sdesk-color" value="' . esc_attr( (string) $status['color'] ) . '" data-default-color="" />';
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Icon', 'status-desk' ) . ' ';
		self::print_help_tip( __( 'Small symbol shown on the status label and on buttons that move orders to this status.', 'status-desk' ) );
		echo '</th><td>';
		echo '<fieldset class="sdesk-icons"><legend class="screen-reader-text">' . esc_html__( 'Icon', 'status-desk' ) . '</legend>';
		echo '<label class="sdesk-icon-option" title="' . esc_attr__( 'No icon', 'status-desk' ) . '"><input type="radio" name="icon" value="" ' . checked( '', $status['icon'], false ) . ' /><span class="sdesk-icon-none" aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'No icon', 'status-desk' ) . '</span></label>';
		foreach ( Icons::labels() as $icon => $icon_label ) {
			echo '<label class="sdesk-icon-option" title="' . esc_attr( $icon_label ) . '"><input type="radio" name="icon" value="' . esc_attr( $icon ) . '" ' . checked( $icon, $status['icon'], false ) . ' /><span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( $icon_label ) . '</span></label>';
		}
		echo '</fieldset></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Preview', 'status-desk' ) . '</th><td>';
		echo '<span class="sdesk-preview-wrap" aria-live="polite">';
		self::print_badge( $preview );
		echo '</span>';
		echo '</td></tr>';

		$open_row( 'position_after' );
		echo '<th scope="row"><label for="sdesk-position">' . esc_html__( 'Show after', 'status-desk' ) . '</label> ';
		self::print_help_tip( __( 'Where the status appears in status dropdowns and filters. It never moves orders by itself.', 'status-desk' ) );
		echo '</th><td>';
		echo '<select id="sdesk-position" name="position_after"';
		$print_aria( 'position_after' );
		echo '>';
		foreach ( self::status_choices() as $choice_slug => $choice_label ) {
			if ( $is_edit && $choice_slug === $status['slug'] ) {
				continue;
			}
			echo '<option value="' . esc_attr( $choice_slug ) . '" ' . selected( $status['position_after'], $choice_slug, false ) . '>' . esc_html( $choice_label ) . '</option>';
		}
		echo '</select>';
		$print_error( 'position_after' );
		echo '</td></tr>';
		echo '</tbody></table></div>';

		// Section: behavior.
		echo '<div class="sdesk-card"><h3>' . esc_html__( 'Order behavior', 'status-desk' ) . '</h3>';
		echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row">' . esc_html__( 'While an order has this status', 'status-desk' ) . '</th><td>';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Order behavior', 'status-desk' ) . '</legend>';
		$flags = array(
			'is_paid'            => array( __( 'Treat the order as paid', 'status-desk' ), __( 'Check only when the money has been received. Paid orders count as sales and cannot be paid again.', 'status-desk' ) ),
			'needs_payment'      => array( __( 'Customer can pay for the order', 'status-desk' ), __( 'Shows a "Pay" button to the customer in My Account. Ignored when the status is marked as paid.', 'status-desk' ) ),
			'is_editable'        => array( __( 'Order items and totals stay editable', 'status-desk' ), __( 'Lets you change products, prices and totals while the order has this status.', 'status-desk' ) ),
			'in_reports'         => array( __( 'Include in WooCommerce Analytics and reports', 'status-desk' ), __( 'Counts orders in this status in WooCommerce Analytics and sales reports.', 'status-desk' ) ),
			'show_in_admin_list' => array( __( 'Show in the orders list and its status filters', 'status-desk' ), __( 'Shows this status as a filter above the orders list and keeps its orders visible under "All".', 'status-desk' ) ),
		);
		foreach ( $flags as $key => $texts ) {
			echo '<span class="sdesk-flag-row"><label class="sdesk-flag" for="sdesk-' . esc_attr( $key ) . '"><input type="checkbox" id="sdesk-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="1" ' . checked( ! empty( $status[ $key ] ), true, false ) . ' /> ' . esc_html( $texts[0] ) . '</label>';
			self::print_help_tip( $texts[1] );
			echo '</span>';
		}
		echo '</fieldset>';
		Pro_Notes::print_status_form_note( 'behavior', $status );
		echo '</td></tr>';

		$all_statuses = Settings::statuses();
		$automatic    = Pause::automatic_target( $status, $all_statuses );
		$targets      = Pause::targets();
		echo '<tr><th scope="row"><label for="sdesk-fallback">' . esc_html__( 'If Status Desk is turned off', 'status-desk' ) . '</label> ';
		self::print_help_tip( __( 'While Status Desk is off, WooCommerce can’t show this status, so its orders move to this standard status. They move back when you turn Status Desk on again. Customers are not emailed.', 'status-desk' ) );
		echo '</th><td><select id="sdesk-fallback" name="fallback">';
		/* translators: %s: standard WooCommerce status. */
		echo '<option value="" ' . selected( '', $status['fallback'] ?? '', false ) . '>' . esc_html( sprintf( __( 'Automatic: %s', 'status-desk' ), $targets[ $automatic ] ?? $automatic ) ) . '</option>';
		foreach ( $targets as $target_slug => $target_label ) {
			echo '<option value="' . esc_attr( $target_slug ) . '" ' . selected( $target_slug, $status['fallback'] ?? '', false ) . '>' . esc_html( $target_label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Where orders with this status go while Status Desk is off. Automatic uses the standard status this one is shown after. A paid status moves only to Processing or Completed.', 'status-desk' ) . '</p></td></tr>';
		echo '</tbody></table></div>';

		// Section: buttons.
		echo '<div class="sdesk-card"><h3>' . esc_html__( 'Buttons', 'status-desk' ) . '</h3>';
		echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row"><label for="sdesk-next">' . esc_html__( 'Next-status buttons', 'status-desk' ) . '</label> ';
		self::print_help_tip( __( 'One-click buttons to move an order on, e.g. Packed → Shipped. Shown in the Actions column of the orders list and in the order preview.', 'status-desk' ) );
		echo '</th><td>';
		self::render_next_select( 'next_statuses', 'sdesk-next', $status['next_statuses'], $is_edit ? $status['slug'] : '' );
		/* translators: %d: maximum number of buttons */
		echo '<p class="description">' . esc_html( sprintf( __( 'Up to %d. Every status is also available under Bulk actions in the orders list.', 'status-desk' ), self::MAX_NEXT ) ) . '</p>';
		Pro_Notes::print_status_form_note( 'buttons', $status );
		echo '</td></tr></tbody></table></div>';

		// Section: communication; add-ons may add fields here.
		$communication = has_action( 'status_desk_status_form_after_fields' ) ? __( 'Customer and team communication', 'status-desk' ) : __( 'Customer communication', 'status-desk' );
		echo '<div class="sdesk-card"><h3>' . esc_html( $communication ) . '</h3>';
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Customer email', 'status-desk' ) . ' ';
		self::print_help_tip( __( 'Send the customer an email when their order gets this status. Subject and text are edited in WooCommerce → Settings → Emails.', 'status-desk' ) );
		echo '</th><td>';
		echo '<label class="sdesk-flag" for="sdesk-email_customer"><input type="checkbox" id="sdesk-email_customer" name="email_customer" value="1" ' . checked( ! empty( $status['email_customer'] ), true, false ) . ' /> ' . esc_html__( 'Email the customer when an order moves to this status', 'status-desk' ) . '</label>';
		if ( $is_edit && ! empty( $editing['email_customer'] ) ) {
			$email_id = Emails::key( $status['slug'] );
			echo '<p class="sdesk-email-state">' . ( Emails::is_switched_on( $email_id ) ? esc_html__( 'On', 'status-desk' ) : esc_html__( 'Switched off in WooCommerce → Emails', 'status-desk' ) ) . ' · <a href="' . esc_url( Emails::settings_url( $email_id ) ) . '">' . esc_html__( 'Edit customer email', 'status-desk' ) . '</a></p>';
		}
		if ( ! empty( Settings::flag( 'customer_email_once' ) ) ) {
			echo '<p class="description">' . esc_html__( 'Sent once per order. To send it again, use the order actions on the order screen.', 'status-desk' ) . '</p>';
		}
		echo '</td></tr>';

		/**
		 * Print extra fields (table rows) inside the status form.
		 *
		 * @param array      $status  Status being edited (defaults when creating).
		 * @param bool       $is_edit Whether an existing status is edited.
		 * @param array|null $kept    Raw values from a submit that failed validation, or null.
		 */
		do_action( 'status_desk_status_form_after_fields', $status, $is_edit, $kept );

		echo '</tbody></table></div>';

		echo '<p class="submit"><button type="submit" class="button button-primary">' . ( $is_edit ? esc_html__( 'Save status', 'status-desk' ) : esc_html__( 'Add status', 'status-desk' ) ) . '</button> ';
		echo '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel', 'status-desk' ) . '</a></p>';
		echo '</form>';
	}

	/**
	 * Multi-select for next statuses (enhanced with selectWoo when available).
	 *
	 * @param string $name     Input name (without []).
	 * @param string $id       Element id.
	 * @param array  $selected Selected slugs.
	 * @param string $exclude  Slug to leave out.
	 * @return void
	 */
	public static function render_next_select( $name, $id, array $selected, $exclude = '' ) {
		echo '<select multiple class="sdesk-next-select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '[]" data-max="' . esc_attr( (string) self::MAX_NEXT ) . '">';
		foreach ( self::status_choices() as $slug => $label ) {
			if ( $slug === $exclude ) {
				continue;
			}
			echo '<option value="' . esc_attr( $slug ) . '" ' . selected( in_array( $slug, $selected, true ), true, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	// Other tabs.

	/**
	 * Import statuses registered by other plugins.
	 *
	 * @return void
	 */
	private function render_import_tab() {
		$external = Importer::external_statuses();
		$counts   = Settings::order_counts();

		echo '<p class="sdesk-intro">' . esc_html__( 'Switching from another custom-status plugin? While it is still active, its statuses are listed here. Import them, check the result, then deactivate the other plugin — existing orders keep their status.', 'status-desk' ) . ' ';
		self::print_help_tip( __( 'Works with any plugin or custom code that registers WooCommerce order statuses.', 'status-desk' ) );
		echo '</p>';

		if ( empty( $external ) ) {
			echo '<div class="sdesk-card"><p>' . esc_html__( 'No order statuses from other plugins were found. If you are not switching plugins, you do not need this tab.', 'status-desk' ) . '</p>';
			echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Go to statuses', 'status-desk' ) . '</a></p></div>';
			return;
		}

		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Only import statuses of a plugin you are replacing. Statuses that belong to plugins you keep (for example pre-orders, shipping or returns plugins) should stay with those plugins — uncheck them.', 'status-desk' ) . '</p></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'status_desk_import' );
		echo '<input type="hidden" name="action" value="status_desk_import" />';
		echo '<table class="wp-list-table widefat fixed striped table-view-list sdesk-table"><thead><tr><td class="manage-column column-cb check-column"><span class="screen-reader-text">' . esc_html__( 'Import', 'status-desk' ) . '</span></td>';
		echo '<th scope="col" class="column-primary">' . esc_html__( 'Status', 'status-desk' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Slug', 'status-desk' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Paid', 'status-desk' ) . ' ';
		self::print_help_tip( __( 'Whether the other plugin treats orders in this status as paid. This is kept.', 'status-desk' ) );
		echo '</th>';
		echo '<th scope="col">' . esc_html__( 'Orders', 'status-desk' ) . ' ';
		self::print_help_tip( __( 'Orders that use this status now. They keep it after the import.', 'status-desk' ) );
		echo '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $external as $slug => $row ) {
			echo '<tr><th class="check-column" scope="row"><input type="checkbox" name="import[]" value="' . esc_attr( $slug ) . '" checked id="sdesk-import-' . esc_attr( $slug ) . '" /></th>';
			echo '<td class="column-primary"><label for="sdesk-import-' . esc_attr( $slug ) . '"><strong>' . esc_html( $row['label'] ) . '</strong></label><button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'status-desk' ) . '</span></button></td>';
			echo '<td data-colname="' . esc_attr__( 'Slug', 'status-desk' ) . '"><code>wc-' . esc_html( $slug ) . '</code></td>';
			echo '<td data-colname="' . esc_attr__( 'Paid', 'status-desk' ) . '">' . esc_html( $row['is_paid'] ? __( 'Yes', 'status-desk' ) : __( 'No', 'status-desk' ) ) . '</td>';
			echo '<td data-colname="' . esc_attr__( 'Orders', 'status-desk' ) . '">' . esc_html( (string) ( $counts[ $slug ] ?? 0 ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Import selected statuses', 'status-desk' ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * General settings.
	 *
	 * @return void
	 */
	private function render_settings_tab() {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'status_desk_save_settings' );
		echo '<input type="hidden" name="action" value="status_desk_save_settings" />';

		// Notifications: who gets which email, and how often.
		echo '<div class="sdesk-card sdesk-settings-card" id="notifications"><h2>' . esc_html__( 'Notifications', 'status-desk' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Which emails Status Desk sends, to whom, and how often.', 'status-desk' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';

		/**
		 * Print extra rows (table rows) at the top of the Notifications card of the Settings tab.
		 */
		do_action( 'status_desk_notification_fields' );

		$sent_for = array();
		foreach ( Settings::statuses() as $status ) {
			if ( ! empty( $status['email_customer'] ) ) {
				$sent_for[] = $status['label'];
			}
		}
		echo '<tr><th scope="row">' . esc_html__( 'Emails to customers', 'status-desk' ) . '</th><td>';
		echo '<p class="sdesk-setting-state">' . esc_html(
			empty( $sent_for )
				? __( 'No status emails the customer yet. Switch it on in a status.', 'status-desk' )
				/* translators: %s: list of order status labels */
				: sprintf( __( 'Sent when an order moves to: %s.', 'status-desk' ), implode( ', ', $sent_for ) )
		) . '</p>';
		echo '<label class="sdesk-flag" for="sdesk-customer-email-once"><input type="checkbox" id="sdesk-customer-email-once" name="customer_email_once" value="1" aria-describedby="sdesk-customer-email-once-desc" ' . checked( ! empty( Settings::flag( 'customer_email_once' ) ), true, false ) . ' /> ' . esc_html__( 'Send each status email only once per order', 'status-desk' ) . '</label>';
		echo '<p class="description" id="sdesk-customer-email-once-desc">' . esc_html__( 'If an order comes back to a status it already had, the customer is not emailed again. You can still send it from the order screen (order actions).', 'status-desk' ) . '</p>';
		Pro_Notes::print_settings_note();
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'WooCommerce emails', 'status-desk' ) . '</th><td><p>' . esc_html__( 'WooCommerce\'s own emails (New order, Processing order, Completed order…) are set in WooCommerce.', 'status-desk' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ) . '">' . esc_html__( 'WooCommerce → Settings → Emails', 'status-desk' ) . '</a></p></td></tr>';

		/**
		 * Print extra rows (table rows) at the end of the Notifications card of the Settings tab.
		 */
		do_action( 'status_desk_notification_fields_end' );
		echo '</tbody></table></div>';

		/**
		 * Print extra cards (.sdesk-card blocks) between Notifications and Plugin data on the Settings tab.
		 */
		do_action( 'status_desk_settings_cards' );

		if ( has_action( 'status_desk_settings_fields' ) ) {
			// Card for add-ons that print plain rows.
			echo '<div class="sdesk-card sdesk-settings-card"><table class="form-table" role="presentation"><tbody>';
			/**
			 * Print extra settings rows (table rows) on the Settings tab.
			 */
			do_action( 'status_desk_settings_fields' );
			echo '</tbody></table></div>';
		}

		echo '<div class="sdesk-card sdesk-settings-card" id="plugin-data"><h2>' . esc_html__( 'Plugin data', 'status-desk' ) . '</h2><table class="form-table" role="presentation"><tbody>';

		/**
		 * Print extra rows (table rows) at the top of the Plugin data card of the Settings tab.
		 */
		do_action( 'status_desk_settings_data_fields' );

		echo '<tr><th scope="row">' . esc_html__( 'Status Desk data', 'status-desk' ) . ' ';
		self::print_help_tip( __( 'Removes statuses and settings of Status Desk when you delete the plugin. Orders stay but show an unknown status.', 'status-desk' ) );
		echo '</th><td>';
		echo '<label class="sdesk-flag" for="sdesk-delete-data"><input type="checkbox" id="sdesk-delete-data" name="delete_on_remove" value="1" ' . checked( ! empty( Settings::flag( 'delete_on_remove' ) ), true, false ) . ' /> ' . esc_html__( 'Delete all Status Desk data when the plugin is deleted', 'status-desk' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Off by default. Orders are never deleted.', 'status-desk' ) . '</p></td></tr>';
		echo '</tbody></table></div>';
		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save settings', 'status-desk' ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * Help content (translatable), shown in the WordPress Help tab.
	 *
	 * @return array
	 */
	public static function help_sections() {
		$sections = array(
			array(
				'title'      => __( 'Overview', 'status-desk' ),
				'paragraphs' => array(
					__( 'Status Desk adds your own order statuses to WooCommerce — for example "Packed", "Shipped" or "Ready for pickup" — and helps your team move orders through them.', 'status-desk' ),
					__( 'It never changes existing orders on its own. Orders move only when someone changes the status, uses a button or a bulk action.', 'status-desk' ),
				),
			),
			array(
				'title'      => __( 'Buttons and bulk actions', 'status-desk' ),
				'paragraphs' => array(
					__( 'Next-status buttons appear in the Actions column of the orders list (turn it on in Screen Options if it is hidden) and in the order preview. Every custom status is also available under Bulk actions.', 'status-desk' ),
				),
			),
			array(
				'title'      => __( 'Example workflow', 'status-desk' ),
				'paragraphs' => array(
					__( 'Create "Packed" (show after Processing, paid, button: Shipped) and "Shipped" (show after Packed, paid, button: Completed, customer email on).', 'status-desk' ),
					__( 'Your team can now move paid orders Packed → Shipped → Completed with one click per step, and move Processing orders to Packed in bulk from the orders list.', 'status-desk' ),
				),
			),
			array(
				'title'      => __( 'Emails', 'status-desk' ),
				'paragraphs' => array(
					__( 'Check "Email the customer" on a status. The email then appears in WooCommerce → Settings → Emails like any other WooCommerce email: switch it off there, change subject, heading, text or format.', 'status-desk' ),
					__( 'Each status email goes to a customer only once per order (Settings → Notifications). If an order comes back to a status, use "Email the customer" in the order actions on the order screen to send it again.', 'status-desk' ),
					__( 'Placeholders: {site_title}, {order_number}, {order_date}, {status}. To change the layout, copy templates/emails/status-desk-status.php from the plugin to yourtheme/woocommerce/emails/.', 'status-desk' ),
				),
			),
			array(
				'title'      => __( 'Deleting a status', 'status-desk' ),
				'paragraphs' => array(
					__( 'A status cannot be deleted while any order — including orders in the Trash — still uses it. Reassign those orders first. Statuses shown after the deleted one move up automatically.', 'status-desk' ),
				),
			),
		);

		/**
		 * Filter the help sections (WordPress Help tab of the Status Desk screen).
		 *
		 * @param array $sections Sections: array( 'title' => string, 'paragraphs' => string[] ).
		 */
		return (array) apply_filters( 'status_desk_help_sections', $sections );
	}

	// Handlers.

	/**
	 * Save create/edit form.
	 *
	 * @return void
	 */
	public function handle_save_status() {
		check_admin_referer( 'status_desk_save_status' );
		$this->assert_capability();

		$mode = isset( $_POST['mode'] ) && 'edit' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ? 'edit' : 'create';
		$raw  = array(
			'slug'               => isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '',
			'label'              => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
			'position_after'     => isset( $_POST['position_after'] ) ? sanitize_text_field( wp_unslash( $_POST['position_after'] ) ) : 'processing',
			'color'              => isset( $_POST['color'] ) ? sanitize_text_field( wp_unslash( $_POST['color'] ) ) : '',
			'icon'               => isset( $_POST['icon'] ) ? sanitize_text_field( wp_unslash( $_POST['icon'] ) ) : '',
			'next_statuses'      => isset( $_POST['next_statuses'] ) ? self::key_list( map_deep( wp_unslash( $_POST['next_statuses'] ), 'sanitize_key' ) ) : array(),
			'is_paid'            => empty( $_POST['is_paid'] ) ? 0 : 1,
			'needs_payment'      => empty( $_POST['needs_payment'] ) ? 0 : 1,
			'is_editable'        => empty( $_POST['is_editable'] ) ? 0 : 1,
			'in_reports'         => empty( $_POST['in_reports'] ) ? 0 : 1,
			'show_in_admin_list' => empty( $_POST['show_in_admin_list'] ) ? 0 : 1,
			'email_customer'     => empty( $_POST['email_customer'] ) ? 0 : 1,
			'fallback'           => isset( $_POST['fallback'] ) ? sanitize_key( wp_unslash( $_POST['fallback'] ) ) : '',
		);

		self::$extension_fields = isset( $_POST['status_desk_ext'] ) && is_array( $_POST['status_desk_ext'] ) ? map_deep( wp_unslash( $_POST['status_desk_ext'] ), 'sanitize_textarea_field' ) : array();

		/**
		 * Filter the raw status values read from the form, before saving.
		 *
		 * @param array  $raw  Raw values.
		 * @param array  $ext  Extension fields, see Admin::extension_fields().
		 * @param string $mode create|edit.
		 */
		$raw    = apply_filters( 'status_desk_status_form_values', $raw, self::$extension_fields, $mode );
		$status = Settings::sanitize_status( $raw );
		$back   = 'edit' === $mode ? array( 'edit' => $status['slug'] ) : array( 'action' => 'new' );

		$valid_next           = self::status_choices();
		$raw['next_statuses'] = array_values(
			array_filter(
				$status['next_statuses'],
				static function ( $slug ) use ( $valid_next ) {
					return isset( $valid_next[ $slug ] );
				}
			)
		);

		if ( ! isset( $valid_next[ $status['position_after'] ] ) ) {
			$this->fail( __( 'The selected status is not available. Choose another one.', 'status-desk' ), $raw, $back, 'position_after' );
		}

		if ( 'create' === $mode ) {
			$external_error = $this->validate_external_status_collision( $status['slug'] );
			if ( '' !== $external_error ) {
				$this->fail( $external_error, $raw, $back, 'slug' );
			}
		}

		$result = 'edit' === $mode ? Settings::update_status( $status['slug'], $raw ) : Settings::create_status( $raw );
		if ( empty( $result['success'] ) ) {
			$errors = (array) $result['errors'];
			$field  = key( $errors );
			$this->fail( implode( ' ', $errors ), $raw, $back, is_string( $field ) ? $field : '' );
		}

		$saved = $result['status']['slug'];
		$this->set_notice(
			sprintf(
				/* translators: %s: status label */
				'edit' === $mode ? __( 'Status "%s" updated.', 'status-desk' ) : __( 'Status "%s" created.', 'status-desk' ),
				$result['status']['label']
			)
		);
		$this->redirect( 'statuses', array( 'highlight' => $saved ), 'sdesk-status-' . $saved );
	}

	/**
	 * Keep the typed values, show an error and go back to the form.
	 *
	 * @param string $message Error.
	 * @param array  $raw     Typed values.
	 * @param array  $back    Return args.
	 * @param string $field   Field the error belongs to (label, slug, position_after) or ''.
	 * @return void
	 */
	private function fail( $message, array $raw, array $back, $field = '' ) {
		$raw['_error_field'] = sanitize_key( $field );
		$raw['_error']       = $message;
		set_transient( 'status_desk_form_' . get_current_user_id(), $raw, 5 * MINUTE_IN_SECONDS );
		$this->set_notice( $message, 'error' );
		$this->redirect( 'statuses', $back );
	}

	/**
	 * Delete a managed status.
	 *
	 * @return void
	 */
	public function handle_delete_status() {
		check_admin_referer( 'status_desk_delete_status' );
		$this->assert_capability();

		$slug   = Settings::sanitize_slug( isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '' );
		$search = isset( $_POST['return_search'] ) ? sanitize_text_field( wp_unslash( $_POST['return_search'] ) ) : '';
		$page   = isset( $_POST['return_page'] ) && is_scalar( $_POST['return_page'] ) ? max( 1, absint( $_POST['return_page'] ) ) : 1;

		$return = array();
		if ( '' !== $search ) {
			$return['status_search'] = $search;
		}
		if ( $page > 1 ) {
			$return['status_page'] = $page;
		}

		if ( empty( $_POST['confirm_delete'] ) ) {
			$this->set_notice( __( 'Confirm the deletion before continuing.', 'status-desk' ), 'error' );
			$this->redirect( 'statuses', array_merge( $return, array( 'delete' => $slug ) ) );
		}

		$existing = Settings::status( $slug );
		$label    = null !== $existing ? $existing['label'] : $slug;
		$result   = Settings::delete_status( $slug );
		if ( empty( $result['success'] ) ) {
			$this->set_notice( implode( ' ', $result['errors'] ), 'error' );
			$this->redirect( 'statuses', array_merge( $return, array( 'delete' => $slug ) ) );
		}

		if ( ! empty( $result['repositioned_count'] ) ) {
			$this->set_notice(
				sprintf(
					/* translators: 1: status label, 2: number of dependent statuses */
					_n( 'Status "%1$s" deleted. %2$d status that was shown after it moved up.', 'Status "%1$s" deleted. %2$d statuses that were shown after it moved up.', (int) $result['repositioned_count'], 'status-desk' ),
					$label,
					(int) $result['repositioned_count']
				),
				'warning'
			);
		} else {
			/* translators: %s: status label */
			$this->set_notice( sprintf( __( 'Status "%s" deleted.', 'status-desk' ), $label ) );
		}

		$this->redirect( 'statuses', $return );
	}

	/**
	 * Import statuses.
	 *
	 * @return void
	 */
	public function handle_import() {
		check_admin_referer( 'status_desk_import' );
		$this->assert_capability();

		$slugs = isset( $_POST['import'] ) ? self::key_list( map_deep( wp_unslash( $_POST['import'] ), 'sanitize_key' ) ) : array();
		if ( empty( $slugs ) ) {
			$this->set_notice( __( 'Select at least one status to import.', 'status-desk' ), 'error' );
			$this->redirect( 'import' );
		}

		$result = Importer::import( $slugs );
		$count  = count( $result['imported'] );
		if ( ! empty( $result['skipped'] ) ) {
			$skipped = array();
			foreach ( $result['skipped'] as $slug => $message ) {
				/* translators: 1: status slug, 2: reason it was skipped */
				$skipped[] = sprintf( __( '%1$s (%2$s)', 'status-desk' ), $slug, $message );
			}
			$this->set_notice(
				sprintf(
					/* translators: 1: number imported, 2: list of skipped statuses */
					_n( 'Imported %1$d status. Skipped: %2$s', 'Imported %1$d statuses. Skipped: %2$s', $count, 'status-desk' ),
					$count,
					wp_sprintf_l( '%l', $skipped )
				),
				'warning'
			);
		} else {
			$this->set_notice(
				sprintf(
					/* translators: %d: number of imported statuses */
					_n( 'Imported %d status. You can now deactivate the other plugin.', 'Imported %d statuses. You can now deactivate the other plugin.', $count, 'status-desk' ),
					$count
				)
			);
		}

		$this->redirect( 'statuses' );
	}

	/**
	 * Save general settings.
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		check_admin_referer( 'status_desk_save_settings' );
		$this->assert_capability();

		Settings::update_general(
			array(
				'delete_on_remove'    => empty( $_POST['delete_on_remove'] ) ? 0 : 1,
				'customer_email_once' => empty( $_POST['customer_email_once'] ) ? 0 : 1,
			)
		);

		self::$extension_fields = isset( $_POST['status_desk_ext'] ) && is_array( $_POST['status_desk_ext'] ) ? map_deep( wp_unslash( $_POST['status_desk_ext'] ), 'sanitize_textarea_field' ) : array();

		// Default notice; add-ons may replace it.
		$this->set_notice( __( 'Settings saved.', 'status-desk' ) );

		/**
		 * Fires when the Settings tab form is saved (nonce and capability already checked).
		 *
		 * @param array $ext Extension fields, see Admin::extension_fields().
		 */
		do_action( 'status_desk_settings_saved', self::$extension_fields );

		$this->redirect( 'settings' );
	}

	/**
	 * Create the example workflow Packed → Shipped.
	 *
	 * @return void
	 */
	public function handle_create_example() {
		check_admin_referer( 'status_desk_create_example' );
		$this->assert_capability();

		$examples = array(
			array(
				'label'          => __( 'Packed', 'status-desk' ),
				'slug'           => 'packed',
				'position_after' => 'processing',
				'is_paid'        => 1,
				'color'          => '#2271b1',
				'icon'           => 'products',
				'next_statuses'  => array( 'shipped' ),
			),
			array(
				'label'          => __( 'Shipped', 'status-desk' ),
				'slug'           => 'shipped',
				'position_after' => 'packed',
				'is_paid'        => 1,
				'color'          => '#00a32a',
				'icon'           => 'car',
				'next_statuses'  => array( 'completed' ),
				'email_customer' => 1,
			),
		);

		$created = array();
		foreach ( $examples as $example ) {
			if ( '' === $this->validate_external_status_collision( $example['slug'] ) && null === Settings::status( $example['slug'] ) ) {
				$result = Settings::create_status( $example );
				if ( ! empty( $result['success'] ) ) {
					$created[] = $example['slug'];
				}
			}
		}

		if ( ! empty( $created ) ) {
			/**
			 * Fires after the example statuses were created.
			 *
			 * @param string[] $created Slugs created.
			 */
			do_action( 'status_desk_example_created', $created );
		}

		$this->set_notice(
			! empty( $created )
				? __( 'Example statuses Packed and Shipped created. Move Processing orders to Packed with a bulk action, then use the one-click buttons.', 'status-desk' )
				: __( 'The example statuses already exist.', 'status-desk' )
		);
		$this->redirect( 'statuses' );
	}

	// Helpers.

	/**
	 * All statuses (core + other plugins + managed) for dropdowns.
	 *
	 * @return array slug without wc- => label
	 */
	public static function status_choices() {
		$choices = array();

		if ( function_exists( 'wc_get_order_statuses' ) ) {
			foreach ( wc_get_order_statuses() as $slug => $label ) {
				$choices[ Settings::sanitize_order_status_slug( $slug ) ] = wp_strip_all_tags( (string) $label );
			}
		}

		foreach ( Settings::statuses() as $status ) {
			$choices[ $status['slug'] ] = $status['label'];
		}

		unset( $choices['checkout-draft'] );

		return $choices;
	}

	/**
	 * Prevent creating a status another plugin or core already owns.
	 *
	 * @param string $slug Raw slug.
	 * @return string Error message or empty string.
	 */
	private function validate_external_status_collision( $slug ) {
		$slug = Settings::sanitize_slug( $slug );
		if ( '' === $slug || ! function_exists( 'wc_get_order_statuses' ) ) {
			return '';
		}

		if ( null !== Settings::status( $slug ) ) {
			return '';
		}

		// Built-in WooCommerce statuses are rejected by Settings.
		if ( Settings::is_protected_slug( $slug ) ) {
			return '';
		}

		if ( isset( wc_get_order_statuses()[ 'wc-' . $slug ] ) ) {
			return __( 'Another plugin or WooCommerce already owns this status slug. Use the Import tab to take it over.', 'status-desk' );
		}

		return '';
	}

	/**
	 * Capability guard.
	 *
	 * @return void
	 */
	private function assert_capability() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage order statuses.', 'status-desk' ), 403 );
		}
	}

	/**
	 * One-time admin notice.
	 *
	 * @param string $message Notice text.
	 * @param string $type    success|error|warning.
	 * @return void
	 */
	private function set_notice( $message, $type = 'success' ) {
		self::flash( $message, $type );
	}

	/**
	 * Store a notice shown once on the next load of the Status Desk screen.
	 *
	 * @param string $message Notice text.
	 * @param string $type    success|error|warning.
	 * @return void
	 */
	public static function flash( $message, $type = 'success' ) {
		set_transient(
			'status_desk_notice_' . get_current_user_id(),
			array(
				'message' => sanitize_text_field( $message ),
				'type'    => in_array( $type, array( 'success', 'error', 'warning' ), true ) ? $type : 'success',
			),
			60
		);
	}

	/**
	 * Print and clear the stored notice.
	 *
	 * @return void
	 */
	private function render_notice() {
		$key    = 'status_desk_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( empty( $notice ) || ! is_array( $notice ) ) {
			return;
		}

		delete_transient( $key );
		$type = in_array( $notice['type'], array( 'error', 'warning' ), true ) ? $notice['type'] : 'success';

		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"' . ( 'error' === $type ? ' role="alert"' : '' ) . '><p>' . esc_html( (string) $notice['message'] ) . '</p></div>';
	}

	/**
	 * Redirect back to a tab.
	 *
	 * @param string $tab    Tab slug.
	 * @param array  $args   Extra args.
	 * @param string $anchor Optional element id to jump to.
	 * @return void
	 * @phpstan-return never
	 */
	private function redirect( $tab = 'statuses', array $args = array(), $anchor = '' ) {
		$args = array_filter(
			$args,
			static function ( $value ) {
				return '' !== $value && null !== $value;
			}
		);
		wp_safe_redirect( self::url( $tab, $args ) . ( '' !== $anchor ? '#' . rawurlencode( $anchor ) : '' ) );
		exit;
	}
}
