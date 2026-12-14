<?php
/**
 * Step 3
 *
 * @package UsersBulkDeleteWithPreview\Templates\Steps
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Templates are included inside a render method, their variables are not global.

if ( ! defined( 'ABSPATH' ) ) {
	// Security check: Ensure the file is not accessed directly.
	echo 'Hi there! I\'m just a plugin, not much I can do when called directly.';
	exit;
}
?>
<!-- Step 3 -->
<div id="ubdwp_step_3" class="ubdwp-form-step" style="display: none;">
    <div class="content">
        <div id="ubdwp_user_delete_message">
            <!-- Success deletion -->
            <p class="ubdwp-success-heading" id="ubdwp_user_delete_success_heading">
            </p>
            <p id="ubdwp_results_note" class="ubdwp-results-note" style="display: none;"></p>

            <table id="ubdwp_user_delete_success_table" class="wp-list-table widefat fixed striped">
                <thead>
                <tr>
                    <th><?php esc_html_e( 'User ID', 'users-bulk-delete-with-preview' ); ?></th>
                    <th><?php esc_html_e( 'Display name', 'users-bulk-delete-with-preview' ); ?></th>
                    <th><?php esc_html_e( 'Email', 'users-bulk-delete-with-preview' ); ?></th>
                    <th><?php esc_html_e( 'Related content', 'users-bulk-delete-with-preview' ); ?></th>
                </tr>
                </thead>
                <tbody id="ubdwp_user_delete_success_list">
                </tbody>
            </table>

            <div id="ubdwp_user_delete_failed" style="display: none;">
                <h3><?php esc_html_e( 'Users that were not deleted', 'users-bulk-delete-with-preview' ); ?></h3>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                    <tr>
                        <th><?php esc_html_e( 'User ID', 'users-bulk-delete-with-preview' ); ?></th>
                        <th><?php esc_html_e( 'Username', 'users-bulk-delete-with-preview' ); ?></th>
                        <th><?php esc_html_e( 'Email', 'users-bulk-delete-with-preview' ); ?></th>
                        <th><?php esc_html_e( 'Reason', 'users-bulk-delete-with-preview' ); ?></th>
                    </tr>
                    </thead>
                    <tbody id="ubdwp_user_delete_failed_list">
                    </tbody>
                </table>
            </div>
            <!-- Results actions -->
            <p class="ubdwp-results-actions">
                <button type="button" class="button button-primary ubdwp-new-search"><?php esc_html_e( 'New search', 'users-bulk-delete-with-preview' ); ?></button>
                <?php
                /**
                 * Fires next to the "New search" button of the results step, after a deletion, to add buttons.
                 *
                 * The filter form of step 1 still holds the values of the search that was deleted.
                 *
                 * @since 2.6.2
                 */
                do_action( 'ubdwp_results_actions' );
                ?>
            </p>
            <?php
            $pro_hint = __( 'Deleted users cannot be restored. With Pro, they go to a recycle bin first and can be restored with their password, profile and posts.', 'users-bulk-delete-with-preview' );
            require __DIR__ . '/../partials/_pro_hint.php';
            ?>
        </div>
    </div>
</div>
<!-- Step 3 -->