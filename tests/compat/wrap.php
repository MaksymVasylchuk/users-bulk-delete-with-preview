<?php
// Run a test script and report fatal errors and PHP notices raised in the two plugins.
error_reporting( E_ALL );
$GLOBALS['ubdwp_wrap_errs'] = array();
set_error_handler( function ( $no, $str, $file, $line ) {
	if ( preg_match( '#/plugins/users-bulk-delete-with-preview(-pro(-premium)?)?/#', $file ) ) { $GLOBALS['ubdwp_wrap_errs'][ "[$no] $str @ " . preg_replace( '#^.*/plugins/#', '', $file ) . ":$line" ] = true; }
	return true;
} );
$ubdwp_wrap_file = $args[0];
ob_start();
try { $args = array_slice( $args, 1 ); require $ubdwp_wrap_file; $ubdwp_wrap_status = 'completed'; } catch ( \Throwable $e ) { $ubdwp_wrap_status = 'EXCEPTION ' . get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . preg_replace( '#^.*/plugins/#', '', $e->getFile() ) . ':' . $e->getLine(); }
$ubdwp_wrap_out = ob_get_clean();
$fails = preg_match_all( '/^.*\b(FAIL|ERROR|Fatal|failed: [1-9])\b.*$/mi', $ubdwp_wrap_out, $m ) ? array_slice( $m[0], 0, 4 ) : array();
printf( "%-9s %s | output lines %d | notices %d%s%s\n", basename( $ubdwp_wrap_file ), $ubdwp_wrap_status, substr_count( $ubdwp_wrap_out, "\n" ), count( $GLOBALS['ubdwp_wrap_errs'] ), $GLOBALS['ubdwp_wrap_errs'] ? "\n    " . implode( "\n    ", array_slice( array_keys( $GLOBALS['ubdwp_wrap_errs'] ), 0, 5 ) ) : '', $fails ? "\n    output: " . implode( "\n    output: ", $fails ) : '' );
file_put_contents( '/tmp/out-' . basename( $ubdwp_wrap_file ) . '-' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '.txt', $ubdwp_wrap_out );
