<?php
/**
 * Views facade
 *
 * @package     UsersBulkDeleteWithPreview\Helpers
 */

namespace UsersBulkDeleteWithPreview\Helpers;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class for handling helper functions in the Users Bulk Delete With Preview plugin.
 */
class UbdwpHelper {

	/**
	 * Check if the WooCommerce plugin is active.
	 *
	 * @return bool True if WooCommerce is active, false otherwise.
	 */
	public function check_if_woocommerce_is_active(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'woocommerce/woocommerce.php' ) || class_exists( 'WooCommerce' );
	}

	/**
	 * Get available user search types.
	 *
	 * @return array<string, string> List of user search types with their labels.
	 */
	public function get_types_of_user_search(): array {
		$types = array(
			'select_existing' => __( 'Choose from existing users', 'users-bulk-delete-with-preview' ),
			'find_users'      => __( 'Find users according to certain criteria', 'users-bulk-delete-with-preview' ),
		);

		if ( $this->check_if_woocommerce_is_active() ) {
			$types['find_users_by_woocommerce_filters'] = __( 'Find users using WooCommerce filters', 'users-bulk-delete-with-preview' );
		}

		/**
		 * Filters the filter types of the Bulk Users Delete page.
		 *
		 * A type added here shows the form rows with the class "ubdwp-filter-type-{type}" and finds its users with the
		 * "ubdwp_custom_filter_user_ids" filter. The built-in types cannot be removed.
		 *
		 * @since 2.5.0
		 *
		 * @param array<string, string> $types Type labels keyed by type.
		 */
		$filtered = apply_filters( 'ubdwp_filter_types', $types );

		if ( is_array( $filtered ) ) {
			foreach ( $filtered as $type => $label ) {
				$type = sanitize_key( (string) $type );

				if ( '' !== $type && ! isset( $types[ $type ] ) && is_string( $label ) ) {
					$types[ $type ] = $label;
				}
			}
		}

		return $types;
	}

	/**
	 * Prepare user data for displaying in a table.
	 *
	 * @param array           $users       List of WP_User objects.
	 * @param array<int, int> $post_counts Post count by user ID.
	 *
	 * @return array Formatted user data for table display.
	 */
	public function prepare_users_for_table( array $users, array $post_counts = array() ): array {
		if ( empty( $users ) ) {
			return array();
		}

		// Reassign targets are loaded on demand via AJAX, so only static options are rendered per row.
		$select_options = $this->build_select_options();

		return array_map( fn( $user ) => $this->format_user_data_for_table( $user, $select_options, (int) ( $post_counts[ (int) $user->ID ] ?? 0 ) ), $users );
	}

	/**
	 * Get translation for DataTables.
	 *
	 * @return array<string, string> Translation strings for DataTables.
	 */
	public function get_data_table_translation(): array {
		return array(
			'emptyTable'     => __( 'No data available in table', 'users-bulk-delete-with-preview' ),
			'info'           => __( 'Showing _START_ to _END_ of _TOTAL_ entries', 'users-bulk-delete-with-preview' ),
			'infoEmpty'      => __( 'Showing 0 to 0 of 0 entries', 'users-bulk-delete-with-preview' ),
			'infoFiltered'   => __( '(filtered from _MAX_ total entries)', 'users-bulk-delete-with-preview' ),
			'lengthMenu'     => __( 'Show _MENU_ entries', 'users-bulk-delete-with-preview' ),
			'loadingRecords' => __( 'Loading...', 'users-bulk-delete-with-preview' ),
			'processing'     => __( 'Processing...', 'users-bulk-delete-with-preview' ),
			'search'         => __( 'Search', 'users-bulk-delete-with-preview' ),
			'zeroRecords'    => __( 'No matching records found', 'users-bulk-delete-with-preview' ),
		);
	}

	/**
	 * Get translation for User table.
	 *
	 * @return array<string, string> Translation strings for the User table.
	 */
	public function get_user_table_translation(): array {
		$confirm = $this->get_confirm_texts();

		return array(
			'id'            => __( 'ID', 'users-bulk-delete-with-preview' ),
			'username'      => __( 'Username', 'users-bulk-delete-with-preview' ),
			'email'         => __( 'Email', 'users-bulk-delete-with-preview' ),
			'registered'    => __( 'Registered', 'users-bulk-delete-with-preview' ),
			'posts'         => __( 'Posts', 'users-bulk-delete-with-preview' ),
			'role'          => __( 'Role', 'users-bulk-delete-with-preview' ),
			'assignContent' => __( 'Assign related content to user', 'users-bulk-delete-with-preview' ),
			'selectUser'    => __( 'Select a user', 'users-bulk-delete-with-preview' ),
			'removeContent' => __( 'Remove all related content', 'users-bulk-delete-with-preview' ),
			/* translators: %d: number of users. */
			'deleteSuccess' => __( 'Success! Selected users removed: %d.', 'users-bulk-delete-with-preview' ),
			/* translators: %d: number of users. */
			'deleteFailed'  => __( 'Users that could not be removed: %d.', 'users-bulk-delete-with-preview' ),
			'selectAnyUser' => __( 'Please select at least one user for deletion.', 'users-bulk-delete-with-preview' ),
			/* translators: 1: number of users exported so far, 2: number of users to export. */
			'exportProgress' => __( 'Exporting users: %1$s of %2$s', 'users-bulk-delete-with-preview' ),
			'nothingToDelete' => __( 'None of the selected users can be deleted. See the reasons below.', 'users-bulk-delete-with-preview' ),
			/* translators: %d: number of users. */
			'summarySelected' => __( 'Selected users: %d', 'users-bulk-delete-with-preview' ),
			/* translators: %d: number of users. */
			'summaryDeletable' => __( 'Will be deleted: %d', 'users-bulk-delete-with-preview' ),
			/* translators: %d: number of users. */
			'summaryRemovable' => __( 'Will be removed from this site: %d', 'users-bulk-delete-with-preview' ),
			/* translators: %d: number of users. */
			'summarySkipped'  => __( 'Will be skipped: %d', 'users-bulk-delete-with-preview' ),
			/* translators: 1: number of users, 2: number of posts, 3: comma-separated usernames. */
			'summaryReassign' => __( '%1$d user(s): %2$d post(s) will be reassigned to %3$s', 'users-bulk-delete-with-preview' ),
			/* translators: 1: number of users, 2: number of posts. */
			'summaryTrash'    => __( '%1$d user(s): %2$d post(s) will be deleted as by WordPress core (posts and pages go to the trash)', 'users-bulk-delete-with-preview' ),
			/* translators: %d: number of users. */
			'summaryKeep'     => __( '%d user(s): their content stays on this site', 'users-bulk-delete-with-preview' ),
			/* translators: 1: number of users, 2: number of posts, 3: number of comments. */
			'summaryRemove'   => __( '%1$d user(s): %2$d post(s) and %3$d comment(s) will be permanently deleted', 'users-bulk-delete-with-preview' ),
			'confirmTyping'   => $confirm['typing'],
			'confirmIrreversible' => $confirm['plain'],
			'failedHeading'   => __( 'Users that were not deleted', 'users-bulk-delete-with-preview' ),
		);
	}

	/**
	 * Get the warnings shown before users are deleted.
	 *
	 * @return array{typing: string, plain: string, cli: string} Warnings, "typing" and "cli" with %d for the number of users.
	 */
	public function get_confirm_texts(): array {
		/**
		 * Filters the warnings shown before users are deleted, for example when they can be restored.
		 *
		 * @param array{typing: string, plain: string, cli: string} $texts Warnings, "typing" and "cli" with %d for the number of users.
		 */
		// On a network the users only lose their role on this site: their accounts stay and can be added back.
		$texts = is_multisite()
			? array(
				/* translators: %d: number of users. */
				'typing' => __( 'The users lose their role on this site; their accounts stay on the network. Type %d to confirm.', 'users-bulk-delete-with-preview' ),
				'plain'  => __( 'The users lose their role on this site; their accounts stay on the network.', 'users-bulk-delete-with-preview' ),
				/* translators: %d: number of users. */
				'cli'    => __( 'Remove %d users from this site?', 'users-bulk-delete-with-preview' ),
			)
			: array(
				/* translators: %d: number of users. */
				'typing' => __( 'This cannot be undone. Type %d to confirm.', 'users-bulk-delete-with-preview' ),
				'plain'  => __( 'This cannot be undone.', 'users-bulk-delete-with-preview' ),
				/* translators: %d: number of users. */
				'cli'    => __( 'Delete %d users? This cannot be undone.', 'users-bulk-delete-with-preview' ),
			);

		return apply_filters( 'ubdwp_confirm_texts', $texts );
	}

	/**
	 * Check whether a user is protected from deletion by this plugin.
	 *
	 * Administrators, users who can manage other users and super admins are protected.
	 *
	 * @param \WP_User $user            User to check.
	 * @param int      $current_user_id User performing the action.
	 *
	 * @return bool True when the user must not be deleted.
	 */
	public function is_protected_user( \WP_User $user, int $current_user_id ): bool {
		$protected = $this->is_privileged_user( $user );

		/**
		 * Filters whether a user is protected from deletion by Users Bulk Delete With Preview.
		 *
		 * @param bool     $protected       Whether the user is protected.
		 * @param \WP_User $user            User being checked.
		 * @param int      $current_user_id User performing the deletion.
		 */
		return (bool) apply_filters( 'ubdwp_is_protected_user', $protected, $user, $current_user_id );
	}

	/**
	 * Whether a user is an administrator or another user who can manage users; they are never deleted.
	 *
	 * Other users can still be protected by the "ubdwp_is_protected_user" filter, for example by the rules of an add-on.
	 *
	 * @param \WP_User $user User to check.
	 *
	 * @return bool True for privileged users.
	 */
	public function is_privileged_user( \WP_User $user ): bool {
		return is_super_admin( $user->ID )
			|| user_can( $user, 'manage_options' )
			|| user_can( $user, 'delete_users' )
			|| user_can( $user, 'remove_users' );
	}

	/**
	 * Describe what happened to a deleted user's content.
	 *
	 * @param string|int $reassign Reassign user ID, "remove_all_related_content" or empty.
	 *
	 * @return string Description.
	 */
	public function get_content_action_label( $reassign ): string {
		if ( 'remove_all_related_content' === $reassign ) {
			return __( 'Removed permanently', 'users-bulk-delete-with-preview' );
		}

		$target = absint( $reassign ) ? get_userdata( absint( $reassign ) ) : false;

		if ( $target ) {
			/* translators: %s: username that received the content. */
			return sprintf( __( 'Reassigned to %s', 'users-bulk-delete-with-preview' ), $target->user_login );
		}

		return is_multisite()
			? __( 'Kept on this site', 'users-bulk-delete-with-preview' )
			: __( 'Handled by WordPress (posts go to the trash)', 'users-bulk-delete-with-preview' );
	}

	/**
	 * Get a translated message for a deletion block reason.
	 *
	 * @param string $reason Reason code.
	 *
	 * @return string Message.
	 */
	public function get_delete_block_reason_message( string $reason ): string {
		$messages = array(
			'not_found'        => __( 'User does not exist.', 'users-bulk-delete-with-preview' ),
			'self'             => __( 'You cannot delete your own account.', 'users-bulk-delete-with-preview' ),
			'not_member'       => __( 'User is not a member of this site.', 'users-bulk-delete-with-preview' ),
			'protected'        => __( 'Protected: administrators and other privileged users cannot be deleted.', 'users-bulk-delete-with-preview' ),
			'protected_rule'   => __( 'Protected: excluded from deletion by your settings.', 'users-bulk-delete-with-preview' ),
			'no_permission'    => __( 'You do not have permission to delete this user.', 'users-bulk-delete-with-preview' ),
			'invalid_reassign' => __( 'The user selected to receive the content is not valid.', 'users-bulk-delete-with-preview' ),
			'delete_failed'    => __( 'WordPress could not delete this user.', 'users-bulk-delete-with-preview' ),
		);

		return $messages[ $reason ] ?? $messages['delete_failed'];
	}

	/**
	 * Free the in-memory object cache between chunks of large operations.
	 *
	 * Only the runtime cache is flushed; a persistent object cache is left untouched.
	 *
	 * @return void
	 */
	public function flush_runtime_cache(): void {
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	/**
	 * Check if the current page is a plugin-specific page.
	 *
	 * @param string $hook_suffix The hook suffix for the current admin page.
	 *
	 * @return bool True if the page is a plugin-specific page, otherwise false.
	 */
	public function is_plugin_page( string $hook_suffix ): bool {
		if ( $hook_suffix === 'toplevel_page_ubdwp_admin' ) {
			return true;
		}

		/**
		 * Filters the admin page slugs that load the plugin styles and scripts, for example pages of an add-on.
		 *
		 * @since 2.5.0
		 *
		 * @param array<string> $pages Page slugs (the "page" query argument).
		 */
		$pages = (array) apply_filters( 'ubdwp_plugin_pages', array(
			'ubdwp_admin',
			'ubdwp_admin_jobs',
			'ubdwp_admin_logs',
			'ubdwp_admin_settings',
		) );

		return isset( $_GET['page'] ) && in_array( $_GET['page'], $pages, true ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce check is not required, because we just check if this page is a plugin page, and the method returns true or false.
	}

	/**
	 * Custom sanitization function for $_POST data.
	 *
	 * @param array<string, mixed> $data The data to sanitize.
	 *
	 * @return array<string, mixed> The sanitized data.
	 */
	public function sanitize_post_data( array $data ): array {
		$sanitized_data = array();
		foreach ( $data as $key => $value ) {
			switch ( $key ) {
				case 'find_users_nonce':
				case 'search_user_existing_nonce':
				case 'search_user_meta_nonce':
				case 'registration_date':
				case 'registration_date_to':
				case 'user_meta_value':
				case 'user_email':
					$sanitized_data[ $key ] = sanitize_text_field( $value );
					break;

				case 'filter_type':
				case 'action':
				case 'user_email_equal':
				case 'user_meta_equal':
				case 'registration_date_compare':
					$sanitized_data[ $key ] = sanitize_key( $value );
					break;

				case 'user_meta':
					// Meta keys are case-sensitive and may contain characters sanitize_key() would strip.
					$sanitized_data[ $key ] = sanitize_text_field( $value );
					break;

				case 'without_content':
				case 'without_wc_orders':
				case 'all_products':
				case 'all_users':
					$sanitized_data[ $key ] = filter_var( $value, FILTER_VALIDATE_BOOLEAN );
					break;

				case 'user_search':
				case 'products':
					$sanitized_data[ $key ] = array_unique( array_map( 'absint', (array) $value ) );
					break;

				case 'user_role':
					$sanitized_data[ $key ] = array_unique( array_map( 'sanitize_text_field', (array) $value ) );
					break;

				default:
					$sanitized_data[ $key ] = sanitize_text_field( $value );
					break;
			}
		}

		return $sanitized_data;
	}

	/**
	 * Custom sanitization function for $_GET data.
	 *
	 * @param array<string, mixed> $data The data to sanitize.
	 *
	 * @return array<string, mixed> The sanitized data.
	 */
	public function sanitize_get_data( array $data ): array {
		$sanitized_data = array();

		foreach ( $data as $key => $value ) {
			switch ( $key ) {
				case 'draw':
				case 'start':
				case 'length':
				case '_':
					$sanitized_data[ $key ] = absint( $value );
					break;

				case 'action':
				case 'logs_datatable_nonce':
					$sanitized_data[ $key ] = sanitize_text_field( $value );
					break;

				case 'search':
					$sanitized_data[ $key ] = array(
						'value' => sanitize_text_field( $value['value'] ?? '' ),
						'regex' => filter_var( $value['regex'] ?? 'false', FILTER_VALIDATE_BOOLEAN ),
					);
					break;

				case 'columns':
					$sanitized_data[ $key ] = array_map( function ( $column ) {
						return array(
							'data'       => absint( $column['data'] ?? 0 ),
							'name'       => sanitize_text_field( $column['name'] ?? '' ),
							'searchable' => filter_var( $column['searchable'] ?? 'false', FILTER_VALIDATE_BOOLEAN ),
							'orderable'  => filter_var( $column['orderable'] ?? 'false', FILTER_VALIDATE_BOOLEAN ),
							'search'     => array(
								'value' => sanitize_text_field( $column['search']['value'] ?? '' ),
								'regex' => filter_var( $column['search']['regex'] ?? 'false', FILTER_VALIDATE_BOOLEAN ),
							),
						);
					}, $value );
					break;

				default:
					$sanitized_data[ $key ] = sanitize_text_field( $value );
					break;
			}
		}

		return $sanitized_data;
	}

	/**
	 * Whether the Pro add-on is active.
	 *
	 * @return bool True when it is.
	 */
	public function is_pro_active(): bool {
		return defined( 'UBDWPP_PLUGIN_VERSION' );
	}

	/**
	 * Whether to show the short notes about the Pro add-on on the pages of the plugin.
	 *
	 * @return bool False when the add-on is active or the current user hid the notes.
	 */
	public function show_pro_hints(): bool {
		return ! $this->is_pro_active() && ! get_user_meta( get_current_user_id(), 'ubdwp_hide_pro_hints', true );
	}

	/**
	 * Page where the Pro add-on can be bought or tried (Freemius checkout).
	 *
	 * @return string URL.
	 */
	public function get_pro_url(): string {
		return 'https://checkout.freemius.com/plugin/43896/?trial=paid';
	}

	/**
	 * Return SVG icon for plugin.
	 *
	 * @return string Base64-encoded SVG icon.
	 */
	public function get_icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="gray"><path d="M19 13v-2h-6v2h6m-10-2V9H5v2h4m-4 4v-2H3v2h2M17 1H7c-1.1 0-2 .9-2 2v16h2v4h12v-4h2V3c0-1.1-.9-2-2-2zm0 18H7v-1h10v1zm2-4H5V3h14v12zM9 11H7V9h2v2zm6 0h-2v-2h2v2z"/></svg>';

		$encoded_logo = base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Used for data URI.

		return 'data:image/svg+xml;base64,' . $encoded_logo;
	}

	/**
	 * Map user meta comparison operator from request.
	 *
	 * @param string $comparison Comparison type from request.
	 *
	 * @return string Comparison operator.
	 */
	public function get_meta_compare_operator( string $comparison ): string {
		$map = array(
			'notequal_to_str'         => '!=',
			'like_str'                => 'LIKE',
			'notlike_str'             => 'NOT LIKE',
			'equal_to_date'           => '=',
			'equal_to_number'         => '=',
			'notequal_to_date'        => '!=',
			'notequal_to_number'      => '!=',
			'lessthen_date'           => '<',
			'lessthen_number'         => '<',
			'lessthenequal_date'      => '<=',
			'lessthenequal_number'    => '<=',
			'greaterthen_date'        => '>',
			'greaterthen_number'      => '>',
			'greaterthenequal_date'   => '>=',
			'greaterthenequal_number' => '>=',
		);

		return $map[ $comparison ] ?? '=';
	}

	/**
	 * Map user meta comparison type from request, so numbers and dates are not compared as strings.
	 *
	 * @param string $comparison Comparison type from request.
	 *
	 * @return string Meta query value type.
	 */
	public function get_meta_compare_type( string $comparison ): string {
		if ( str_ends_with( $comparison, '_number' ) ) {
			return 'NUMERIC';
		}

		if ( str_ends_with( $comparison, '_date' ) ) {
			return 'DATE';
		}

		return 'CHAR';
	}

	/**
	 * Map email comparison operator from request.
	 *
	 * @param string $comparison Comparison type from request.
	 *
	 * @return string Comparison operator.
	 */
	public function get_email_compare_operator( string $comparison ): string {
		$map = array(
			'notequal_to_str' => '!=',
			'like_str'        => 'LIKE',
			'notlike_str'     => 'NOT LIKE',
			'endswith_str'    => 'LIKE',
		);

		return $map[ $comparison ] ?? '=';
	}

	/**
	 * Register and enqueue common scripts.
	 *
	 * @param array<string, array<string, mixed>> $scripts Array of scripts to register and enqueue.
	 *
	 * @return void
	 */
	public function register_common_scripts( array $scripts ): void {
		foreach ( $scripts as $handle => $script ) {
			wp_register_script(
				$handle,
				WPUBDP_PLUGIN_URL . $script['path'],
				$script['deps'] ?? array( 'jquery' ),
				WPUBDP_PLUGIN_VERSION,
				true
			);
			wp_enqueue_script( $handle );
		}
	}

	/**
	 * Enqueue a script built with @wordpress/scripts (assets/build/{name}.js).
	 *
	 * Its WordPress dependencies and version come from the generated assets/build/{name}.asset.php.
	 *
	 * @param string        $handle     Script handle.
	 * @param string        $name       Build entry name.
	 * @param array<string> $extra_deps Dependencies that are not WordPress packages (e.g. Select2, DataTables).
	 *
	 * @return void
	 */
	public function register_build_script( string $handle, string $name, array $extra_deps = array() ): void {
		$asset = $this->get_build_asset( $name );

		wp_enqueue_script(
			$handle,
			WPUBDP_PLUGIN_URL . 'assets/build/' . $name . '.js',
			array_values( array_unique( array_merge( $asset['dependencies'], $extra_deps ) ) ),
			$asset['version'],
			true
		);
	}

	/**
	 * Enqueue a stylesheet built with @wordpress/scripts (assets/build/{name}.css), with its RTL version.
	 *
	 * @param string        $handle Style handle.
	 * @param string        $name   Build entry name.
	 * @param array<string> $deps   Style dependencies.
	 *
	 * @return void
	 */
	public function register_build_style( string $handle, string $name, array $deps = array() ): void {
		wp_enqueue_style( $handle, WPUBDP_PLUGIN_URL . 'assets/build/' . $name . '.css', $deps, $this->get_build_asset( $name )['version'] );
		wp_style_add_data( $handle, 'rtl', 'replace' );
	}

	/**
	 * Read the generated asset file of a build entry.
	 *
	 * @param string $name Build entry name.
	 *
	 * @return array{dependencies: array<string>, version: string} Asset data.
	 */
	private function get_build_asset( string $name ): array {
		$file  = WPUBDP_PLUGIN_DIR . 'assets/build/' . $name . '.asset.php';
		$asset = file_exists( $file ) ? include $file : array();

		return array(
			'dependencies' => isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
			'version'      => isset( $asset['version'] ) && is_string( $asset['version'] ) ? $asset['version'] : WPUBDP_PLUGIN_VERSION,
		);
	}

	/**
	 * Register and enqueue common styles.
	 *
	 * @param array<string, array<string, mixed>> $styles Array of styles to register and enqueue.
	 *
	 * @return void
	 */
	public function register_common_styles( array $styles ): void {
		foreach ( $styles as $handle => $style ) {
			wp_enqueue_style(
				$handle,
				WPUBDP_PLUGIN_URL . $style['path'],
				$style['deps'] ?? array(),
				WPUBDP_PLUGIN_VERSION
			);
		}
	}

	/**
	 * Localize scripts with provided data.
	 *
	 * @param string $script_handle Script handle to localize.
	 * @param array<string, mixed> $localizations Data to localize the script with.
	 *
	 * @return void
	 */
	public function localize_scripts( string $script_handle, array $localizations ): void {
		wp_localize_script( $script_handle, 'ubdwpData', $localizations );
	}

	/**
	 * Build HTML options for the select dropdown.
	 *
	 * @return string HTML string of select options.
	 */
	private function build_select_options(): string {
		$options = '<option value="">' . esc_html__( 'Select a user', 'users-bulk-delete-with-preview' ) . '</option>';

		$options .= '<option value="remove_all_related_content">' . esc_html__( 'Remove all related content', 'users-bulk-delete-with-preview' ) . '</option>';

		return $options;
	}

	/**
	 * Format a single user's data for table display.
	 *
	 * @param \WP_User $user The user object.
	 * @param string $select_options The HTML options for the select dropdown.
	 *
	 * @return array Formatted user data.
	 */
	private function format_user_data_for_table( \WP_User $user, string $select_options, int $post_count = 0 ): array {
		$protected = $this->is_protected_user( $user, get_current_user_id() );
		$checkbox  = '<input type="checkbox" class="user-checkbox" name="users[' . esc_attr( $user->ID ) . '][id]" value="' . esc_attr( $user->ID ) . '"' . ( $protected ? ' disabled="disabled"' : '' ) . '>';

		if ( $protected ) {
			$title     = $this->is_privileged_user( $user )
				? __( 'Administrators and other privileged users cannot be deleted with this plugin.', 'users-bulk-delete-with-preview' )
				: __( 'Excluded from deletion by your settings.', 'users-bulk-delete-with-preview' );
			$checkbox .= ' <span class="ubdwp-protected" title="' . esc_attr( $title ) . '">' . esc_html__( 'Protected', 'users-bulk-delete-with-preview' ) . '</span>';
		}

		return array(
			'checkbox'        => $checkbox,
			'protected'       => $protected,
			'ID'              => intval( $user->ID ),
			'user_login'      => sanitize_text_field( $user->user_login ),
			'user_email'      => sanitize_email( $user->user_email ),
			// Stored in UTC; shown in the site's timezone, as dates are entered in the filter.
			'user_registered' => sanitize_text_field( get_date_from_gmt( $user->user_registered, 'Y-m-d H:i' ) ),
			'post_count'      => $post_count,
			'user_role'       => implode( ', ', array_map( 'sanitize_text_field', $user->roles ) ),
			'select'          => $this->build_user_select_html( $user, $select_options ),
		);
	}

	/**
	 * Build HTML for the user select dropdown.
	 *
	 * @param \WP_User $user The user object.
	 * @param string $select_options The HTML options for the select dropdown.
	 *
	 * @return string The HTML string for the user select dropdown.
	 */
	private function build_user_select_html( \WP_User $user, string $select_options ): string {
		return '<select class="user-select" name="users[' . esc_attr( $user->ID ) . '][reassign]">' . $select_options . '</select>';
	}
}