<?php
// Print session cookies of an administrator for the browser test. Usage: wp eval-file auth.php <login>
$u   = get_user_by( 'login', $args[0] ?? 'admin_user' );
$exp = time() + HOUR_IN_SECONDS;
$tok = WP_Session_Tokens::get_instance( $u->ID )->create( $exp );
echo "\nJSON:" . wp_json_encode( array( SECURE_AUTH_COOKIE => wp_generate_auth_cookie( $u->ID, $exp, 'secure_auth', $tok ), LOGGED_IN_COOKIE => wp_generate_auth_cookie( $u->ID, $exp, 'logged_in', $tok ) ) ) . "\n";
