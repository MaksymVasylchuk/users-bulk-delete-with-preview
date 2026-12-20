<?php
/**
 * Users Handler
 *
 * @package     UsersBulkDeleteWithPreview\Handlers
 */

namespace UsersBulkDeleteWithPreview\Handlers;

use UsersBulkDeleteWithPreview\Facades\UbdwpHelperFacade;
use UsersBulkDeleteWithPreview\Facades\UbdwpViewsFacade;
use UsersBulkDeleteWithPreview\Repositories\UbdwpUsersRepository;
use UsersBulkDeleteWithPreview\Facades\UbdwpValidationFacade;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Handler class for managing users in the Users Bulk Delete With Preview plugin.
 */
class UbdwpUsersHandler {
	/**
	 * Option with the format of the CSV export.
	 */
	public const EXPORT_OPTION = 'ubdwp_export';

	/**
	 * Repository for managing users.
	 *
	 * @var UbdwpUsersRepository
	 */
	public UbdwpUsersRepository $repository;

	/**
	 * Current user ID.
	 *
	 * @var int
	 */
	private int $current_user_id;

	/**
	 * Constructor to initialize the Users Handler.
	 *
	 * @param int $current_user_id Current user ID.
	 */
	public function __construct( int $current_user_id ) {
		$this->repository      = new UbdwpUsersRepository( $current_user_id );
		$this->current_user_id = $current_user_id;
	}

	/**
	 * Handle AJAX request to search users.
	 *
	 * @param array<string, mixed> $request Request parameters.
	 *
	 * @return array<int, array<string, string>> List of matching users.
	 */
	public function search_users_ajax( array $request ): array {
		$search_term = $request['q'] ?? '';

		$args = array(
			'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			'fields'         => array( 'ID', 'display_name', 'user_email' ),
			'search'         => '*' . $search_term . '*',
			'number'         => 50, // Limit autocomplete results on large sites.
		);

		$user_query = $this->repository->search_users_ajax( $args );
		$results    = array();

		if ( ! empty( $user_query->results ) ) {
			foreach ( $user_query->results as $user ) {
				if ( (int) $user->ID !== $this->current_user_id ) {
					$results[] = array(
						'id'   => (string) $user->ID,
						'text' => sprintf( '%s (%s)', sanitize_text_field( $user->display_name ), sanitize_email( $user->user_email ) ),
					);
				}
			}
		}

		return $results;
	}

	/**
	 * Handle AJAX request to search user metadata.
	 *
	 * @param array<string, mixed> $request Request parameters.
	 *
	 * @return array<int, array<string, string>> List of matching meta keys.
	 */
	public function search_usermeta_ajax( array $request ): array {
		$search  = $request['q'] ?? '';
		$results = $this->repository->search_usermeta_ajax( $search );

		return array_map( static function ( $result ) {
			return array(
				'id'   => sanitize_text_field( $result->meta_key ),
				'text' => sanitize_text_field( $result->meta_key ),
			);
		}, $results );
	}

	/**
	 * Handle AJAX request to search users that can receive reassigned content.
	 *
	 * @param array<string, mixed> $request Request parameters.
	 *
	 * @return array<int, array<string, string>> List of matching users.
	 */
	public function search_reassign_users_ajax( array $request ): array {
		$search_term = $request['q'] ?? '';
		// Users of the preview may be deleted, so they cannot receive content. The list can be very long,
		// so it is checked in PHP instead of being sent to the database as an exclude list.
		$excluded = array_flip( array_map( 'absint', (array) ( $request['preview_ids'] ?? array() ) ) );
		$results  = array();
		$offset   = 0;

		$args = array(
			'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			'fields'         => array( 'ID', 'user_login', 'display_name' ),
			'number'         => 100,
			'orderby'        => 'user_login',
			'order'          => 'ASC',
		);

		if ( $search_term !== '' ) {
			$args['search'] = '*' . $search_term . '*';
		}

		// Look at a few pages at most, so a preview of almost all users cannot make this slow.
		for ( $page = 0; $page < 5 && count( $results ) < 20; $page++ ) {
			$args['offset'] = $offset;
			$users          = $this->repository->search_users_ajax( $args )->get_results();

			foreach ( $users as $user ) {
				if ( ! isset( $excluded[ (int) $user->ID ] ) && count( $results ) < 20 ) {
					$results[] = array(
						'id'   => (string) $user->ID,
						'text' => sprintf( '%s (%s)', sanitize_user( $user->user_login ), sanitize_text_field( $user->display_name ) ),
					);
				}
			}

			if ( count( $users ) < $args['number'] ) {
				break;
			}

			$offset += $args['number'];
		}

		return $results;
	}

	/**
	 * Load one page of the preview table from the users of a preview.
	 *
	 * @param array<int> $user_ids User IDs of the preview.
	 * @param int        $start    Offset.
	 * @param int        $length   Page size.
	 * @param string     $search   Search term.
	 * @param int        $column   Index of the sorted column.
	 * @param string     $dir      Sort direction.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, filtered: int} Table rows and the number of users matching the search.
	 */
	public function get_preview_page( array $user_ids, int $start, int $length, string $search, int $column, string $dir ): array {
		if ( empty( $user_ids ) ) {
			return array( 'rows' => array(), 'filtered' => 0 );
		}

		// Only these columns can be sorted on the server.
		$orderby_map = array(
			1 => 'ID',
			2 => 'login',
			3 => 'email',
			4 => 'registered',
		);

		$query = $this->repository->query_preview_page(
			$user_ids,
			max( 0, $start ),
			max( 1, min( 500, $length ) ),
			$search,
			$orderby_map[ $column ] ?? 'ID',
			'desc' === strtolower( $dir ) ? 'DESC' : 'ASC'
		);

		return array(
			'rows'     => $this->prepare_users_for_table( $query->get_results() ),
			'filtered' => (int) $query->get_total(),
		);
	}

	/**
	 * Format users for the preview table, including their post counts.
	 *
	 * @param array<\WP_User> $users Users.
	 *
	 * @return array<int, array<string, mixed>> Table rows.
	 */
	private function prepare_users_for_table( array $users ): array {
		$post_counts = $this->repository->count_posts_by_authors( array_map( static fn( $user ) => (int) $user->ID, $users ) );

		return UbdwpHelperFacade::prepare_users_for_table( $users, $post_counts );
	}

	/**
	 * Search WooCommerce products for the products filter.
	 *
	 * @param array<string, mixed> $request Request parameters.
	 *
	 * @return array<int, array<string, string>> List of products for Select2.
	 */
	public function search_products_ajax( array $request ): array {
		if ( ! UbdwpHelperFacade::check_if_woocommerce_is_active() || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$search_term = $request['q'] ?? '';
		$limit       = 20;

		if ( $search_term !== '' ) {
			$product_ids = \WC_Data_Store::load( 'product' )->search_products( $search_term, '', false, true, $limit );
		} else {
			$product_ids = wc_get_products( array(
				'limit'   => $limit,
				'orderby' => 'title',
				'order'   => 'ASC',
				'return'  => 'ids',
			) );
		}

		$results = array();

		foreach ( array_filter( array_unique( array_map( 'absint', (array) $product_ids ) ) ) as $product_id ) {
			$product = wc_get_product( $product_id );

			if ( ! $product || $product->is_type( 'variation' ) || 'auto-draft' === $product->get_status() ) {
				continue;
			}

			$results[] = array(
				'id'   => (string) $product_id,
				'text' => sanitize_text_field( sprintf( '%s (#%d)', $product->get_name(), $product_id ) ),
			);
		}

		return $results;
	}

	/**
	 * Generate CSV content for users of the current site.
	 *
	 * Users are loaded in chunks, so large exports do not keep every user object in memory.
	 *
	 * @param array<int> $user_ids User IDs.
	 *
	 * @return string CSV content.
	 */
	public function generate_csv_for_ids( array $user_ids ): string {
		$temp_file = $this->create_csv_file();

		foreach ( array_chunk( array_values( array_unique( array_map( 'absint', $user_ids ) ) ), 1000 ) as $chunk ) {
			$this->write_csv_rows( $temp_file, $this->repository->get_users_by_ids( $chunk ) );
			UbdwpHelperFacade::flush_runtime_cache();
		}

		return $this->read_csv_file( $temp_file );
	}

	/**
	 * Generate one part of the CSV export: the header row with the first part, then rows of users in chunks of 500
	 * until the deadline (at least one chunk).
	 *
	 * @param array<int> $user_ids User IDs of the whole export.
	 * @param int        $offset   Position of the first user of this part.
	 * @param float      $deadline Time (microtime) after which no further chunk is started.
	 *
	 * @return array{content: string, next: int, total: int} CSV content of the part, position of the next part (0 when
	 *                                                        the export is complete) and number of users.
	 */
	public function generate_csv_part( array $user_ids, int $offset, float $deadline ): array {
		$user_ids  = array_values( array_unique( array_map( 'absint', $user_ids ) ) );
		$total     = count( $user_ids );
		$offset    = min( max( 0, $offset ), $total );
		$temp_file = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream, not a file on disk.

		if ( 0 === $offset ) {
			$this->write_csv_line( $temp_file, array_map( array( $this, 'escape_csv_cell' ), array_values( $this->get_csv_columns() ) ) );
		}

		do {
			$chunk = array_slice( $user_ids, $offset, 500 );

			if ( empty( $chunk ) ) {
				break;
			}

			$this->write_csv_rows( $temp_file, $this->repository->get_users_by_ids( $chunk ) );
			UbdwpHelperFacade::flush_runtime_cache();
			$offset += count( $chunk );
		} while ( $offset < $total && microtime( true ) < $deadline );

		return array(
			'content' => $this->read_csv_file( $temp_file ),
			'next'    => $offset < $total ? $offset : 0,
			'total'   => $total,
		);
	}

	/**
	 * Generate CSV content from the user list.
	 *
	 * @param array<object> $users List of user objects.
	 *
	 * @return string CSV content.
	 */
	public function generate_csv( array $users ): string {
		$temp_file = $this->create_csv_file();
		$this->write_csv_rows( $temp_file, $users );

		return $this->read_csv_file( $temp_file );
	}

	/**
	 * Create an in-memory CSV file with the header row.
	 *
	 * A php://temp stream with fputcsv() is used instead of SplTempFileObject, whose CSV methods are deprecated
	 * since PHP 8.6. The stream stays in memory up to 2 MB and moves to a temporary file after that.
	 *
	 * @return resource File.
	 */
	private function create_csv_file() {
		$temp_file = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream, not a file on disk.

		$this->write_csv_line( $temp_file, array_map( array( $this, 'escape_csv_cell' ), array_values( $this->get_csv_columns() ) ) );

		return $temp_file;
	}

	/**
	 * Write one CSV line.
	 *
	 * The escape character is empty, as RFC 4180 expects: quotes are escaped only by doubling them. Passing it
	 * explicitly also avoids the PHP 8.4 deprecation of the default value.
	 *
	 * @param resource          $temp_file File.
	 * @param array<int, mixed> $cells     Cells.
	 *
	 * @return void
	 */
	private function write_csv_line( $temp_file, array $cells ): void {
		fputcsv( $temp_file, $cells, ',', '"', '' );
	}

	/**
	 * Format of the CSV export: "readable" headers, or "import" with the field names of WordPress.
	 *
	 * @return string Format.
	 */
	public static function get_export_format(): string {
		$settings = get_option( self::EXPORT_OPTION, array() );

		return is_array( $settings ) && 'import' === ( $settings['format'] ?? '' ) ? 'import' : 'readable';
	}

	/**
	 * Save the format of the CSV export.
	 *
	 * @param string $format "readable" or "import".
	 *
	 * @return array{format: string} Saved settings.
	 */
	public static function save_export_format( string $format ): array {
		$settings = array( 'format' => 'import' === $format ? 'import' : 'readable' );

		update_option( self::EXPORT_OPTION, $settings );

		return $settings;
	}

	/**
	 * Columns of the CSV export.
	 *
	 * In the "import" format the headers are the field names of WordPress (user_login, user_email…), which
	 * "wp user import-csv" and user import plugins read; there is no ID column, because importers update the
	 * user with that ID, which on another site is somebody else.
	 *
	 * @return array<string, string> Column headers keyed by column.
	 */
	private function get_csv_columns(): array {
		$format  = self::get_export_format();
		$columns = 'import' === $format
			? array(
				'username'     => 'user_login',
				'email'        => 'user_email',
				'first_name'   => 'first_name',
				'last_name'    => 'last_name',
				'display_name' => 'display_name',
				'role'         => 'role',
				'registered'   => 'user_registered',
				'url'          => 'user_url',
			)
			: array(
				'id'         => 'ID',
				'username'   => 'Username',
				'email'      => 'Email',
				'first_name' => 'First Name',
				'last_name'  => 'Last Name',
				'role'       => 'Role',
			);

		/**
		 * Filters the columns of the CSV export of selected users.
		 *
		 * Add columns here and fill them with the "ubdwp_export_row" filter. The built-in columns cannot be removed.
		 *
		 * @since 2.5.0
		 * @since 2.6.0 The $format parameter.
		 *
		 * @param array<string, string> $columns Column headers keyed by column.
		 * @param string                $format  "readable", or "import" for importers (headers are field or meta names).
		 */
		$filtered = apply_filters( 'ubdwp_export_columns', $columns, $format );

		// Built-in columns keep their place and header; added columns follow them.
		return is_array( $filtered ) ? $columns + array_filter( $filtered, 'is_string' ) : $columns;
	}

	/**
	 * Write user rows to a CSV file.
	 *
	 * @param resource      $temp_file File.
	 * @param array<object> $users     Users.
	 *
	 * @return void
	 */
	private function write_csv_rows( $temp_file, array $users ): void {
		$columns = $this->get_csv_columns();

		foreach ( $users as $user ) {
			$row = array(
				'id'           => (int) $user->ID,
				'username'     => sanitize_text_field( $user->user_login ),
				'email'        => sanitize_email( $user->user_email ),
				'first_name'   => sanitize_text_field( $user->first_name ),
				'last_name'    => sanitize_text_field( $user->last_name ),
				'display_name' => sanitize_text_field( $user->display_name ),
				// Importers such as "wp user import-csv" accept one role: the import format has the main role only.
				'role'         => isset( $columns['id'] ) ? implode( ', ', array_map( 'sanitize_text_field', $user->roles ) ) : sanitize_text_field( (string) ( array_values( $user->roles )[0] ?? '' ) ),
				'registered'   => sanitize_text_field( $user->user_registered ),
				'url'          => esc_url_raw( $user->user_url ),
			);

			/**
			 * Filters the values of a user in the CSV export, keyed by column (see "ubdwp_export_columns").
			 *
			 * @since 2.5.0
			 *
			 * @param array<string, mixed> $row     Values keyed by column.
			 * @param \WP_User             $user    User.
			 * @param array<string, string> $columns Column headers keyed by column.
			 */
			$filtered = apply_filters( 'ubdwp_export_row', $row, $user, $columns );
			$row      = is_array( $filtered ) ? array_merge( $filtered, $row ) : $row;
			$cells    = array();

			foreach ( array_keys( $columns ) as $column ) {
				$value   = $row[ $column ] ?? '';
				$cells[] = 'id' === $column ? (int) $value : $this->escape_csv_cell( is_scalar( $value ) ? (string) $value : '' );
			}

			$this->write_csv_line( $temp_file, $cells );
		}
	}

	/**
	 * Read the whole content of a CSV file.
	 *
	 * @param resource $temp_file File.
	 *
	 * @return string CSV content.
	 */
	private function read_csv_file( $temp_file ): string {
		rewind( $temp_file );
		$csv_content = (string) stream_get_contents( $temp_file );
		fclose( $temp_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream, not a file on disk.

		return $csv_content;
	}

	/**
	 * Build a file name for the CSV export download.
	 *
	 * @return string CSV file name.
	 */
	public function get_csv_file_name(): string {
		return 'users_export_' . gmdate( 'Y-m-d_H-i-s' ) . '.csv';
	}

	/**
	 * Read a user ID from a deletion request.
	 *
	 * Only numbers are accepted: casting another value, for example a WP_Error returned by wp_insert_user(), to int
	 * would give 1 and target the user with ID 1.
	 *
	 * @param mixed $value Value.
	 *
	 * @return int User ID, or 0 when the value is not a positive number.
	 */
	private static function to_user_id( $value ): int {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		return is_string( $value ) && ctype_digit( $value ) ? (int) $value : 0;
	}

	/**
	 * Delete users and their related data.
	 *
	 * @param array<int, array<string, mixed>> $sanitized_users List of users to delete.
	 * @param array<int, mixed>                $deleting        Users deleted by the same job (keys are user IDs);
	 *                                                          they cannot receive reassigned content.
	 * @param float|null                       $deadline        Time (microtime) after which no further user is started, so a
	 *                                                          request stays within the time limit of the host; null for no limit.
	 *                                                          At least one user is always processed.
	 *
	 * @return array<string, mixed> Result of the deletion process; "processed" is the number of users handled (deleted or
	 *                              failed), counted from the start of the list.
	 */
	public function delete_users( array $sanitized_users, array $deleting = array(), ?float $deadline = null ): array {
		$deleted_users = array();
		$failed_users  = array();
		$processed     = 0;

		// Process each user once, even if the request repeats an ID.
		$unique_users = array();
		foreach ( $sanitized_users as $user ) {
			$user_id = self::to_user_id( $user['id'] ?? null );

			if ( $user_id > 0 ) {
				$unique_users[ $user_id ] ??= $user;
			}
		}
		$batch_ids = $deleting + array_flip( array_keys( $unique_users ) );

		cache_users( array_keys( $unique_users ) );

		foreach ( $unique_users as $user_id => $user ) {
			if ( $processed > 0 ) {
				// Users with a lot of content can take long: the next ones wait for the next request.
				if ( null !== $deadline && microtime( true ) >= $deadline ) {
					break;
				}

				// Deleting posts and comments fills the object cache; emptying it keeps the memory flat.
				UbdwpHelperFacade::flush_runtime_cache();
			}

			++$processed;
			$block_reason = $this->get_block_reason( $user_id );

			if ( null !== $block_reason ) {
				$failed_users[ $user_id ] = $this->build_failed_entry( $user_id, $block_reason );
				continue;
			}

			// Log what is actually stored, never values sent by the browser.
			$user_data = get_userdata( $user_id );

			$reassign_raw           = (string) ( $user['reassign'] ?? '' );
			$remove_related_content = $reassign_raw === 'remove_all_related_content';
			$reassign               = null;

			if ( ! $remove_related_content && $reassign_raw !== '' ) {
				$reassign = $this->normalize_reassign_user_id( $reassign_raw, $user_id, $batch_ids );

				// Never fall back to deleting content when an explicit reassign target is invalid.
				if ( null === $reassign ) {
					$failed_users[ $user_id ] = $this->build_failed_entry( $user_id, 'invalid_reassign' );
					continue;
				}
			}

			$reassign_value = $remove_related_content ? 'remove_all_related_content' : ( $reassign ?? '' );

			/**
			 * Fires before a user is deleted (or removed from the site on multisite) by the plugin,
			 * while the user and their content still exist.
			 *
			 * @since 2.4.0
			 *
			 * @param int        $user_id   User ID.
			 * @param int|string $reassign  User ID that receives the content, "remove_all_related_content", or "" for the WordPress default.
			 * @param \WP_User   $user_data The user.
			 */
			do_action( 'ubdwp_before_delete_user', $user_id, $reassign_value, $user_data );

			if ( $remove_related_content ) {
				$this->delete_related_content( $user_id );
			}

			if ( ! $this->remove_or_delete_user( $user_id, $reassign ) ) {
				$failed_users[ $user_id ] = $this->build_failed_entry( $user_id, 'delete_failed' );
				continue;
			}

			$deleted_users[ $user_id ] = array(
				'user_id'      => $user_id,
				'email'        => sanitize_email( $user_data->user_email ),
				'display_name' => sanitize_text_field( $user_data->display_name ),
				'reassign'     => $reassign_value,
				'action'       => is_multisite() ? 'removed_from_site' : 'deleted',
			);

			/**
			 * Fires after a user was deleted (or removed from the site on multisite) by the plugin.
			 *
			 * The entry contains the full email and name, before the privacy setting of the log is applied.
			 *
			 * @since 2.4.0
			 *
			 * @param int                  $user_id User ID.
			 * @param array<string, mixed> $entry   user_id, email, display_name, reassign and action ("deleted" or "removed_from_site").
			 */
			do_action( 'ubdwp_user_deleted', $user_id, $deleted_users[ $user_id ] );
		}

		$template = UbdwpViewsFacade::render_template(
			'partials/_success_user_delete.php',
			array(
				'user_delete_count' => count( $deleted_users ),
				'deleted_users'     => array_values( $deleted_users ),
			)
		);

		$failed_template = UbdwpViewsFacade::render_template(
			'partials/_failed_user_delete.php',
			array( 'failed_users' => array_values( $failed_users ) )
		);

		return array(
			'deleted_users'   => $deleted_users,
			'failed_users'    => $failed_users,
			'processed'       => $processed,
			'template'        => $template,
			'failed_template' => $failed_template,
		);
	}

	/**
	 * Summarize what a deletion request will do, without changing anything.
	 *
	 * @param array<int, array<string, mixed>> $sanitized_users Users selected for deletion.
	 * @param array<int, mixed>                $deleting        Users deleted by the same job (keys are user IDs);
	 *                                                          they cannot receive reassigned content.
	 *
	 * @return array<string, mixed> Summary for the confirmation dialog.
	 */
	public function get_delete_summary( array $sanitized_users, array $deleting = array() ): array {
		$unique_users = array();
		foreach ( $sanitized_users as $user ) {
			$user_id = self::to_user_id( $user['id'] ?? null );

			if ( $user_id > 0 ) {
				$unique_users[ $user_id ] ??= $user;
			}
		}
		$batch_ids = $deleting + array_flip( array_keys( $unique_users ) );

		cache_users( array_keys( $unique_users ) );

		$summary = array(
			'selected'         => count( $unique_users ),
			'deletable'        => 0,
			'skipped'          => array(),
			'reassign_users'   => 0,
			'reassign_posts'   => 0,
			'reassign_targets' => array(),
			'default_users'    => 0,
			'default_posts'    => 0,
			'remove_users'     => 0,
			'remove_posts'     => 0,
			'remove_comments'  => 0,
			'multisite'        => is_multisite(),
		);

		foreach ( $unique_users as $user_id => $user ) {
			$block_reason = $this->get_block_reason( $user_id );
			$reassign_raw = (string) ( $user['reassign'] ?? '' );
			$reassign     = null;

			if ( null === $block_reason && '' !== $reassign_raw && 'remove_all_related_content' !== $reassign_raw ) {
				$reassign = $this->normalize_reassign_user_id( $reassign_raw, $user_id, $batch_ids );
				if ( null === $reassign ) {
					$block_reason = 'invalid_reassign';
				}
			}

			if ( null !== $block_reason ) {
				$summary['skipped'][] = $this->build_failed_entry( $user_id, $block_reason );
				continue;
			}

			++$summary['deletable'];

			if ( 'remove_all_related_content' === $reassign_raw ) {
				++$summary['remove_users'];
				$summary['remove_posts']    += count( $this->get_related_post_ids( $user_id ) );
				$summary['remove_comments'] += (int) get_comments( array( 'user_id' => $user_id, 'status' => 'any', 'count' => true ) );
			} elseif ( null !== $reassign ) {
				++$summary['reassign_users'];
				$summary['reassign_posts'] += $this->count_default_content( $user_id, true );
				$summary['reassign_targets'][ $reassign ] = sanitize_user( get_userdata( $reassign )->user_login );
			} else {
				++$summary['default_users'];
				$summary['default_posts'] += $this->count_default_content( $user_id, false );
			}
		}

		$summary['reassign_targets'] = array_values( $summary['reassign_targets'] );
		$summary['confirm_required'] = $summary['deletable'] >= (int) apply_filters( 'ubdwp_confirmation_threshold', 20 );

		return $summary;
	}

	/**
	 * Escape a CSV value against spreadsheet formula injection.
	 *
	 * @param string $value CSV cell value.
	 *
	 * @return string Safe CSV cell value.
	 */
	public function escape_csv_cell( string $value ): string {
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}

	/**
	 * Normalize the reassign target for wp_delete_user().
	 *
	 * @param mixed             $reassign        Reassign value from request.
	 * @param int               $deleted_user_id User being deleted.
	 * @param array<int, mixed> $batch_ids       Users deleted by the same request or job (keys are user IDs).
	 *
	 * @return int|null Reassign user ID or null.
	 */
	private function normalize_reassign_user_id( mixed $reassign, int $deleted_user_id, array $batch_ids = array() ): ?int {
		$reassign_id = absint( $reassign );

		if (
			$reassign_id <= 0 ||
			$reassign_id === $deleted_user_id ||
			isset( $batch_ids[ $reassign_id ] ) ||
			! get_userdata( $reassign_id )
		) {
			return null;
		}

		if ( is_multisite() && ! is_user_member_of_blog( $reassign_id, get_current_blog_id() ) ) {
			return null;
		}

		return $reassign_id;
	}

	/**
	 * Explain why a user cannot be deleted or removed in the current site context.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return string|null Reason code, or null when the user can be deleted.
	 */
	private function get_block_reason( int $user_id ): ?string {
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;

		if ( ! $user ) {
			return 'not_found';
		}

		if ( $user_id === $this->current_user_id ) {
			return 'self';
		}

		if ( is_multisite() && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
			return 'not_member';
		}

		if ( UbdwpHelperFacade::is_protected_user( $user, $this->current_user_id ) ) {
			// Users protected by a rule (for example the settings of an add-on) are not administrators.
			return UbdwpHelperFacade::is_privileged_user( $user ) ? 'protected' : 'protected_rule';
		}

		$capability = is_multisite() ? 'remove_user' : 'delete_user';

		return current_user_can( $capability, $user_id ) ? null : 'no_permission';
	}

	/**
	 * Build a failed user entry with a translated reason.
	 *
	 * @param int    $user_id User ID.
	 * @param string $reason  Reason code.
	 *
	 * @return array<string, mixed> Failed entry.
	 */
	private function build_failed_entry( int $user_id, string $reason ): array {
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;

		return array(
			'user_id' => $user_id,
			'login'   => $user ? sanitize_user( $user->user_login ) : '',
			'email'   => $user ? sanitize_email( $user->user_email ) : '',
			'reason'  => $reason,
			'message' => UbdwpHelperFacade::get_delete_block_reason_message( $reason ),
		);
	}

	/**
	 * Count content affected when a user is deleted without "remove all related content".
	 *
	 * Mirrors wp_delete_user(): posts of types that are deleted with the user.
	 * On multisite, removing a user from a site keeps the content unless it is reassigned.
	 *
	 * @param int  $user_id  User ID.
	 * @param bool $reassign Whether the content is reassigned instead of deleted.
	 *
	 * @return int Number of posts.
	 */
	private function count_default_content( int $user_id, bool $reassign ): int {
		global $wpdb;

		if ( is_multisite() && ! $reassign ) {
			return 0;
		}

		if ( $reassign ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d", $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Count for the confirmation summary, must reflect the current data.
		}

		$post_types = array();
		foreach ( get_post_types( array(), 'objects' ) as $post_type ) {
			if ( $post_type->delete_with_user || ( null === $post_type->delete_with_user && post_type_supports( $post_type->name, 'author' ) ) ) {
				$post_types[] = $post_type->name;
			}
		}

		if ( empty( $post_types ) ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d AND post_type IN ($placeholders)", array_merge( array( $user_id ), $post_types ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders are generated for each post type; count for the confirmation summary, must reflect the current data.
	}

	/**
	 * Get IDs of posts removed by "remove all related content".
	 *
	 * @param int $user_id User ID.
	 *
	 * @return array<int> Post IDs.
	 */
	private function get_related_post_ids( int $user_id ): array {
		// Post type "any" intentionally skips internal types (e.g. WooCommerce orders, scheduled actions),
		// but status "any" would skip trashed posts and auto-drafts, so all statuses are listed explicitly.
		return get_posts( array(
			'author'           => $user_id,
			'post_type'        => 'any',
			'post_status'      => array_keys( get_post_stati() ),
			'numberposts'      => -1,
			'fields'           => 'ids',
		) );
	}

	/**
	 * Remove a user from the current site in multisite or delete it on single-site installs.
	 *
	 * @param int      $user_id User ID.
	 * @param int|null $reassign User ID to reassign content to.
	 *
	 * @return bool True on success.
	 */
	private function remove_or_delete_user( int $user_id, ?int $reassign ): bool {
		if ( is_multisite() ) {
			$result = remove_user_from_blog( $user_id, get_current_blog_id(), $reassign );

			return ! is_wp_error( $result );
		}

		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		return (bool) wp_delete_user( $user_id, $reassign );
	}

	/**
	 * Delete posts and comments owned by a user in the current site context.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	private function delete_related_content( int $user_id ): void {
		$user_posts = $this->get_related_post_ids( $user_id );

		foreach ( $user_posts as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		$user_comments = get_comments( array(
			'user_id' => $user_id,
			'status'  => 'any',
		) );

		foreach ( $user_comments as $comment ) {
			wp_delete_comment( $comment->comment_ID, true );
		}
	}
}
