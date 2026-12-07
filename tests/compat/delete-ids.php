<?php
// Deletion API accepts only numeric user IDs (a WP_Error or other object must never become user ID 1).
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( get_users( array( 'search' => 'idt60*', 'search_columns' => array( 'user_login' ), 'fields' => 'ID' ) ) as $x ) { wp_delete_user( (int) $x ); }
$a = wp_insert_user( array( 'user_login' => 'idt60_a', 'user_email' => 'idt60_a@idt60.example.test', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$b = wp_insert_user( array( 'user_login' => 'idt60_b', 'user_email' => 'idt60_b@idt60.example.test', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$h = new \UsersBulkDeleteWithPreview\Handlers\UbdwpUsersHandler( get_current_user_id() );
$bad = array( new WP_Error( 'x', 'y' ), new stdClass(), array( 1 ), '1abc', ' 1', -1, 0, '0', null, true, 1.0 );
$s = $h->get_delete_summary( array_map( fn( $v ) => array( 'id' => $v ), $bad ) );
echo 'summary of invalid IDs selects: ', $s['selected'], "\n";
$r = $h->delete_users( array_map( fn( $v ) => array( 'id' => $v ), $bad ) );
echo 'invalid IDs deleted: ', count( $r['deleted_users'] ), ', user 1 exists: ', get_userdata( 1 ) ? 'yes' : 'no', "\n";
$r = $h->delete_users( array( array( 'id' => (string) $a ), array( 'id' => $b ) ) );
echo 'numeric string and int deleted: ', count( $r['deleted_users'] ), ' (expected 2), left: ', count( array_filter( array( $a, $b ), 'get_userdata' ) ), "\n";
