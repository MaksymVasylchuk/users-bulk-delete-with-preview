<?php
// The request time budget splits a batch between requests: every user is handled exactly once, hooks fire once per user,
// counts and the log are right. Uses only its own bud262_* users with posts.
use UsersBulkDeleteWithPreview\Services\UbdwpDeletionJobs;
require_once ABSPATH . 'wp-admin/includes/user.php';
$pass = 0; $fail = 0;
$check = function ( $n, $c, $i = '' ) use ( &$pass, &$fail ) { if ( $c ) { $pass++; } else { $fail++; echo "FAIL  $n " . ( is_string( $i ) ? $i : wp_json_encode( $i ) ) . "\n"; } };
$admin = get_current_user_id();
$ids   = array();
$tag   = 'bud' . wp_rand( 1000, 9999 );
for ( $i = 1; $i <= 6; $i++ ) {
	$id = wp_insert_user( array( 'user_login' => "{$tag}_$i", 'user_email' => "{$tag}_$i@{$tag}.example.test", 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
	if ( is_wp_error( $id ) ) { echo 'Cannot create test users: ' . $id->get_error_message() . "\nRESULT: 0 passed, 1 failed\n"; return; }
	$ids[] = $id;
	for ( $p = 1; $p <= 15; $p++ ) { wp_insert_post( array( 'post_title' => "$tag post $i-$p", 'post_author' => $id, 'post_status' => 'publish' ) ); }
}
$before = array(); $after = array();
add_action( 'ubdwp_before_delete_user', function ( $id ) use ( &$before ) { $before[] = $id; } );
add_action( 'ubdwp_user_deleted', function ( $id ) use ( &$after ) { $after[] = $id; } );
add_filter( 'ubdwp_request_time_budget', fn() => 0.001 );
$check( 'budget filter is used (lower bound 1s)', 1.0 === UbdwpDeletionJobs::get_request_time_budget() );

$jobs = new UbdwpDeletionJobs( $admin );
$job  = $jobs->create( array( 'ids' => $ids, 'default' => 'remove_all_related_content', 'reassign' => array() ) );
while ( 'summarizing' === $job->status ) { $job = $jobs->summarize( $job ); }
$job = $jobs->start( $job, UbdwpDeletionJobs::MODE_BROWSER, '6' );
$requests = 0; $positions = array();
while ( ! is_wp_error( $job ) && 'running' === $job->status && $requests < 20 ) {
	// A deadline in the past: each request handles exactly one user.
	$res = $jobs->process( $job, null, microtime( true ) - 1 );
	$job = $res['job'];
	$positions[] = (int) $job->position;
	$requests++;
}
$check( 'one user per request when the time is out', array( 1, 2, 3, 4, 5, 6 ) === $positions, $positions );
$check( 'job done, 6 deleted, 0 failed', 'done' === $job->status && 6 === (int) $job->deleted_count && 0 === (int) $job->failed_count, array( $job->status, $job->deleted_count, $job->failed_count ) );
$check( 'hooks fired exactly once per user', $ids === $before && $ids === $after, array( $before, $after ) );
$check( 'users and their posts are gone', ! array_filter( $ids, 'get_userdata' ) && ! get_posts( array( 's' => "$tag post", 'post_status' => 'any', 'numberposts' => 1 ) ) );
global $wpdb;
$logged = 0;
foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT user_deleted_data FROM {$wpdb->prefix}ubdwp_logs WHERE user_deleted_data LIKE %s", '%' . $wpdb->esc_like( "@$tag.example.test" ) . '%' ) ) as $data ) {
	$entry = (array) json_decode( $data, true );
	$logged += (int) ( $entry['job_id'] ?? 0 ) === (int) $job->ID ? (int) ( $entry['user_delete_count'] ?? 0 ) : 0;
}
$check( 'the log counts 6 deleted users', 6 === $logged, $logged );
// Without a deadline the whole batch is handled in one request.
$ids2 = array();
for ( $i = 7; $i <= 9; $i++ ) { $ids2[] = wp_insert_user( array( 'user_login' => "{$tag}_$i", 'user_email' => "{$tag}_$i@{$tag}.example.test", 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) ); }
$r = ( new \UsersBulkDeleteWithPreview\Handlers\UbdwpUsersHandler( $admin ) )->delete_users( array_map( fn( $id ) => array( 'id' => $id ), $ids2 ) );
$check( 'no deadline: all users in one call, processed = 3', 3 === $r['processed'] && 3 === count( $r['deleted_users'] ), $r['processed'] );
echo "\nRESULT: $pass passed, $fail failed\n";
