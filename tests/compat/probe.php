<?php
// Compatibility probe: runs every AJAX handler and page of the plugin as an administrator on its own pr72_* users.
// Runs every AJAX handler, page, CLI-independent service and privacy tool of the plugin as an administrator,
// on its own pr72_* users, and reports PHP errors, warnings and deprecations raised in the plugin's files.
use UsersBulkDeleteWithPreview\Pages\UbdwpJobsPage;
use UsersBulkDeleteWithPreview\Pages\UbdwpLogsPage;
use UsersBulkDeleteWithPreview\Pages\UbdwpSettingsPage;
use UsersBulkDeleteWithPreview\Pages\UbdwpUsersPage;
use UsersBulkDeleteWithPreview\Services\UbdwpPrivacy;

error_reporting( E_ALL );
class UbdProbeExit extends Error {}
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', fn() => function () { throw new UbdProbeExit(); } );
add_filter( 'wp_die_handler', fn() => function () { throw new UbdProbeExit(); } );
$plugin_errors = array();
$other_errors  = array();
set_error_handler( function ( $no, $str, $file, $line ) use ( &$plugin_errors, &$other_errors ) {
	$entry = "[$no] $str @ " . str_replace( ABSPATH, '', $file ) . ":$line";
	if ( str_contains( $file, '/plugins/users-bulk-delete-with-preview/' ) ) { $plugin_errors[ $entry ] = true; } else { $other_errors[ $entry ] = true; }
	return true;
} );
$pass = 0; $fail = 0;
$check = function ( $n, $c, $i = '' ) use ( &$pass, &$fail ) { if ( $c ) { $pass++; } else { $fail++; echo "FAIL  $n " . ( is_string( $i ) ? $i : wp_json_encode( $i ) ) . "\n"; } };
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

foreach ( get_users( array( 'search' => 'pr72*', 'search_columns' => array( 'user_login' ), 'fields' => 'ID' ) ) as $id ) { wp_delete_user( (int) $id ); }
foreach ( get_posts( array( 's' => 'pr72 post', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $post_id ) { wp_delete_post( $post_id, true ); }
$admin = wp_insert_user( array( 'user_login' => 'pr72admin', 'user_email' => 'pr72admin@pr72.example.test', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ) );
$ids   = array();
for ( $i = 1; $i <= 6; $i++ ) {
	$ids[] = $id = wp_insert_user( array( 'user_login' => "pr72_$i", 'user_email' => "pr72_$i@pr72.example.test", 'user_pass' => wp_generate_password(), 'role' => 'subscriber', 'first_name' => $i % 2 ? '' : 'Pr' ) );
	if ( is_wp_error( $id ) ) {
		echo 'Cannot create the test user pr72_' . $i . ': ' . $id->get_error_message() . "\nRESULT: 0 passed, 1 failed\n";
		return;
	}
	update_user_meta( $id, 'pr72_number', $i );
	update_user_meta( $id, 'pr72_date', "2025-0$i-01" );
	wp_insert_post( array( 'post_title' => "pr72 post $i", 'post_author' => $id, 'post_status' => 'publish' ) );
}
wp_set_current_user( $admin );

$ajax = function ( $obj, string $method, array $post, array $get = array() ) {
	$_POST = $post; $_REQUEST = $post + $get; $_GET = $get;
	ob_start();
	try { $obj->$method(); } catch ( UbdProbeExit $e ) {} catch ( \Throwable $e ) { ob_end_clean(); return array( 'exception' => get_class( $e ) . ': ' . $e->getMessage() ); }
	$out = ob_get_clean();
	$_POST = $_GET = $_REQUEST = array();
	$pos = strpos( $out, '}{"success"' );
	return json_decode( false === $pos ? $out : substr( $out, 0, $pos + 1 ), true ) ?? array( 'raw' => substr( $out, 0, 200 ) );
};
$users = new UbdwpUsersPage(); $settings = new UbdwpSettingsPage(); $logs = new UbdwpLogsPage(); $jobs_page = new UbdwpJobsPage();
$n = fn( $a ) => wp_create_nonce( $a );

// Pages render, scripts register, menu icon.
foreach ( array( 'users' => $users, 'jobs' => $jobs_page, 'logs' => $logs, 'settings' => $settings ) as $name => $page ) {
	ob_start(); try { $page->render(); $ok = true; } catch ( \Throwable $e ) { $ok = false; } $html = ob_get_clean();
	$check( "$name page renders", $ok && strlen( $html ) > 500, strlen( $html ) );
}
foreach ( array( 'ubdwp_admin' => $users, 'ubdwp_admin_jobs' => $jobs_page, 'ubdwp_admin_logs' => $logs, 'ubdwp_admin_settings' => $settings ) as $slug => $page ) {
	$_GET['page'] = $slug; $page->register_admin_scripts( 'x' ); unset( $_GET['page'] );
}
$check( 'menu icon is an SVG data URI', str_starts_with( \UsersBulkDeleteWithPreview\Facades\UbdwpHelperFacade::get_icon(), 'data:image/svg+xml;base64,' ) );

// Select2 searches.
$r = $ajax( $users, 'search_existing_users_ajax', array( 'nonce' => $n( 'ubdwp_search_users' ), 'q' => 'pr72_' ) );
$check( 'search existing users', 6 === count( $r['data']['results'] ?? array() ), $r );
$r = $ajax( $users, 'search_usermeta_ajax', array( 'nonce' => $n( 'ubdwp_search_usermeta' ), 'q' => 'pr72_' ) );
$check( 'search user meta keys', count( $r['data'] ?? array() ) >= 2, $r );
$r = $ajax( $users, 'search_products_ajax', array( 'nonce' => $n( 'ubdwp_search_products' ), 'q' => '' ) );
$check( 'search products', ! empty( $r['success'] ), $r );

// Every filter and comparison.
$find = function ( array $post ) use ( $ajax, $users, $n ) {
	return $ajax( $users, 'search_users_for_delete_ajax', array_merge( array( 'find_users_nonce' => $n( 'ubdwp_find_users' ) ), $post ) );
};
$email = array( 'user_email' => '@pr72.example.test', 'user_email_equal' => 'endswith_str' );
$cases = array(
	'existing users'       => array( 'filter_type' => 'select_existing', 'user_search' => $ids ),
	'all users'            => array( 'filter_type' => 'select_existing', 'all_users' => '1' ),
	'role'                 => array( 'filter_type' => 'find_users', 'user_role' => array( 'subscriber' ) ) + $email,
	'email equal'          => array( 'filter_type' => 'find_users', 'user_email' => 'pr72_1@pr72.example.test', 'user_email_equal' => 'equal_to_str' ),
	'email not equal'      => array( 'filter_type' => 'find_users', 'user_role' => array( 'subscriber' ), 'user_email' => 'x@y.z', 'user_email_equal' => 'notequal_to_str' ),
	'email like'           => array( 'filter_type' => 'find_users', 'user_email' => 'pr72', 'user_email_equal' => 'like_str' ),
	'email not like'       => array( 'filter_type' => 'find_users', 'user_role' => array( 'subscriber' ), 'user_email' => 'nomatch', 'user_email_equal' => 'notlike_str' ),
	'email ends with'      => array( 'filter_type' => 'find_users' ) + $email,
	'registered after'     => array( 'filter_type' => 'find_users', 'registration_date' => '2020-01-01', 'registration_date_compare' => 'after' ) + $email,
	'registered before'    => array( 'filter_type' => 'find_users', 'registration_date' => '2099-01-01', 'registration_date_compare' => 'before' ) + $email,
	'registered on'        => array( 'filter_type' => 'find_users', 'registration_date' => wp_date( 'Y-m-d' ), 'registration_date_compare' => 'on' ) + $email,
	'registered between'   => array( 'filter_type' => 'find_users', 'registration_date' => '2020-01-01', 'registration_date_to' => '2099-01-01', 'registration_date_compare' => 'between' ) + $email,
	'without content'      => array( 'filter_type' => 'find_users', 'without_content' => '1', 'user_role' => array( 'subscriber' ) ),
	'without orders'       => array( 'filter_type' => 'find_users', 'without_wc_orders' => '1' ) + $email,
	'woocommerce any'      => array( 'filter_type' => 'find_users_by_woocommerce_filters', 'all_products' => '1' ),
);
foreach ( array( 'meta_not_exists', 'meta_is_empty', 'equal_to_str', 'notequal_to_str', 'like_str', 'notlike_str', 'equal_to_date', 'notequal_to_date', 'lessthen_date', 'lessthenequal_date', 'greaterthen_date', 'greaterthenequal_date', 'equal_to_number', 'notequal_to_number', 'lessthen_number', 'lessthenequal_number', 'greaterthen_number', 'greaterthenequal_number' ) as $c ) {
	$cases[ "meta $c" ] = array( 'filter_type' => 'find_users', 'user_meta' => str_contains( $c, 'date' ) ? 'pr72_date' : ( str_contains( $c, 'number' ) ? 'pr72_number' : 'first_name' ), 'user_meta_equal' => $c, 'user_meta_value' => str_contains( $c, 'date' ) ? '2025-03-01' : ( str_contains( $c, 'number' ) ? '3' : 'Pr' ) ) + $email;
}
foreach ( $cases as $label => $post ) {
	$r = $find( $post );
	$ok = ! empty( $r['success'] ) || preg_match( '/No users found|not found/i', $r['data']['message'] ?? '' );
	$check( "filter: $label", $ok && ! isset( $r['exception'] ), $r );
}
$r = $find( array( 'filter_type' => 'find_users', 'registration_date' => 'garbage', 'registration_date_compare' => 'after' ) );
$check( 'invalid input rejected cleanly', empty( $r['success'] ) && ! empty( $r['data']['message'] ), $r );

// Preview, reassign search, export, full deletion job.
$r     = $find( array( 'filter_type' => 'find_users' ) + $email );
$token = $r['data']['token'] ?? '';
$check( 'preview token for 6 users', 6 === ( $r['data']['total'] ?? 0 ), $r );
foreach ( array( array( 1, 'asc', '' ), array( 2, 'desc', '' ), array( 3, 'asc', 'pr72_3' ), array( 4, 'desc', '' ) ) as list( $col, $dir, $q ) ) {
	$r = $ajax( $users, 'preview_page_ajax', array( 'nonce' => $n( 'ubdwp_preview' ), 'token' => $token, 'start' => 0, 'length' => 10, 'search' => $q, 'order_column' => $col, 'order_dir' => $dir, 'draw' => 1 ) );
	$check( "preview page col=$col $dir '$q'", ! empty( $r['success'] ) && count( $r['data']['data'] ) === ( $q ? 1 : 6 ), $r );
}
$r = $ajax( $users, 'search_reassign_users_ajax', array( 'nonce' => $n( 'ubdwp_search_reassign_users' ), 'token' => $token, 'q' => 'pr72' ) );
$check( 'reassign search excludes preview users', ! empty( $r['success'] ) && ! array_filter( $r['data']['results'], fn( $u ) => str_contains( $u['text'], 'pr72_' ) ), $r );
$sel = wp_json_encode( array( 'all' => true, 'except' => array(), 'default' => 'remove_all_related_content', 'reassign' => array() ) );
$r   = $ajax( $users, 'custom_export_users_action', array( 'export_users_nonce' => $n( 'ubdwp_export_users' ), 'token' => $token, 'selection_json' => $sel ) );
$check( 'CSV export', ! empty( $r['success'] ) && substr_count( $r['data']['content'] ?? '', "\n" ) >= 6, $r );
$d   = $n( 'ubdwp_delete_users' );
$r   = $ajax( $users, 'create_job_action', array( 'delete_users_nonce' => $d, 'token' => $token, 'selection_json' => $sel ) );
$job = (int) ( $r['data']['job_id'] ?? 0 );
do { $r = $ajax( $users, 'job_summary_action', array( 'delete_users_nonce' => $d, 'job_id' => $job ) ); } while ( 'summarizing' === ( $r['data']['status'] ?? '' ) );
$check( 'job summary', 6 === ( $r['data']['summary']['deletable'] ?? 0 ), $r );
$r = $ajax( $users, 'job_start_action', array( 'delete_users_nonce' => $d, 'job_id' => $job, 'mode' => 'browser', 'confirm' => '6' ) );
$check( 'job start', 'running' === ( $r['data']['status'] ?? '' ), $r );
do { $r = $ajax( $users, 'job_process_action', array( 'delete_users_nonce' => $d, 'job_id' => $job ) ); } while ( 'running' === ( $r['data']['status'] ?? '' ) );
$check( 'job deletes 6 users and their posts', 'done' === ( $r['data']['status'] ?? '' ) && 6 === $r['data']['deleted'] && ! get_posts( array( 's' => 'pr72 post', 'post_status' => 'any' ) ), $r );
$r = $ajax( $users, 'job_status_action', array( 'delete_users_nonce' => $d, 'job_id' => $job ) );
$check( 'job status', 'done' === ( $r['data']['status'] ?? '' ), $r );

// Logs, settings, privacy tools.
$r = $ajax( $logs, 'handle_ajax_requests', array(), array( 'logs_datatable_nonce' => $n( 'ubdwp_logs' ), 'start' => 0, 'length' => 10, 'draw' => 1, 'search' => array( 'value' => 'pr72' ), 'order' => array( array( 'column' => 0, 'dir' => 'desc' ) ) ) );
$check( 'logs table', ! empty( $r['success'] ), $r );
$p = $n( 'ubdwp_privacy' );
$current = UbdwpPrivacy::get_settings();
$r = $ajax( $settings, 'save_privacy_settings_action', array( 'privacy_nonce' => $p, 'retention_days' => $current['retention_days'], 'log_email' => $current['log_email'] ) );
$check( 'save privacy settings', ! empty( $r['success'] ), $r );
$fmt = get_option( 'ubdwp_export_format', '' );
$r = $ajax( $settings, 'save_export_settings_action', array( 'privacy_nonce' => $p, 'format' => $fmt ?: 'csv' ) );
$check( 'save export settings', ! empty( $r['success'] ) || isset( $r['data']['message'] ), $r );
$check( 'privacy exporter', is_array( UbdwpPrivacy::export_personal_data( 'pr72_1@pr72.example.test', 1 ) ) );
$check( 'privacy eraser', is_array( UbdwpPrivacy::erase_personal_data( 'pr72_1@pr72.example.test', 1 ) ) );

wp_delete_user( $admin );
echo 'PHP ' . PHP_VERSION . ' | WP ' . get_bloginfo( 'version' ) . "\n";
echo "plugin errors/warnings/deprecations: " . count( $plugin_errors ) . "\n" . implode( "\n", array_slice( array_keys( $plugin_errors ), 0, 20 ) ) . "\n";
echo "from WordPress core / other plugins: " . count( $other_errors ) . "\n" . implode( "\n", array_slice( array_keys( $other_errors ), 0, 8 ) ) . "\n";
echo "\nRESULT: $pass passed, $fail failed\n";
