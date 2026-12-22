<?php
/**
 * Runs the companion plugin's real update checker against fake GitHub responses.
 *
 *   php test/plugin/update-check.php
 *
 * WordPress is stubbed only as far as the plugin file and the checker need to load.
 */
error_reporting( E_ALL & ~E_DEPRECATED );

const ZIP    = 'wp-offline-editor-companion.zip';
const PLUGIN = 'companion-plugin/wp-offline-editor-companion.php';

$root   = dirname( __DIR__, 2 );
$source = file_get_contents( "$root/companion-plugin/wp-offline-editor-companion.php" );
preg_match( '/^ \* Version: (\S+)$/m', $source, $m );
$installed = $m[1];

define( 'ABSPATH', '/' );
define( 'WP_DEBUG', false );
define( 'WP_PLUGIN_DIR', $root ); // companion-plugin/ is then an installed plugin's folder
define( 'WPMU_PLUGIN_DIR', $root . '/no-mu-plugins' );

$filters = [];
$options = [];
$http    = [];

function add_filter( $tag, $cb, $priority = 10, $args = 1 ) { $GLOBALS['filters'][ $tag ][ $priority ][] = [ $cb, $args ]; return true; }
function add_action( ...$a ) { return add_filter( ...$a ); }
function remove_filter( $tag, $cb, $priority = 10 ) { return true; }
function remove_action( ...$a ) { return true; }
function has_filter( $tag ) { return isset( $GLOBALS['filters'][ $tag ] ); }
function apply_filters( $tag, $value, ...$rest ) {
	$hooks = $GLOBALS['filters'][ $tag ] ?? [];
	ksort( $hooks );
	foreach ( $hooks as $list ) {
		foreach ( $list as [ $cb, $args ] ) {
			$value = $cb( ...array_slice( [ $value, ...$rest ], 0, $args ) );
		}
	}
	return $value;
}
function do_action( $tag, ...$args ) {}
function did_action( $tag ) { return 0; }
function register_activation_hook( ...$a ) {}
function register_deactivation_hook( ...$a ) {}
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_basename( $f ) { return PLUGIN; }
function wp_normalize_path( $p ) { return str_replace( '\\', '/', $p ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function plugins_url( ...$a ) { return 'https://example.test/'; }
function get_available_languages( ...$a ) { return []; }
function is_admin() { return false; }
function wp_doing_cron() { return true; }
function wp_next_scheduled( ...$a ) { return time(); }
function wp_installing() { return false; }
function __( $s ) { return $s; }
function get_site_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_site_option( $k, $v ) { $GLOBALS['options'][ $k ] = $v; return true; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function get_plugin_data( $f ) {
	preg_match( '/^ \* Version: (\S+)$/m', file_get_contents( $f ), $m );
	return [ 'Version' => $m[1], 'Name' => 'Presspad Companion' ];
}
function wp_remote_get( $url ) { return $GLOBALS['http'][ explode( '/wp-offline-editor/', $url )[1] ] ?? [ 'code' => 404, 'body' => '' ]; }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
class WP_Error { public function __construct( public $code = '', public $message = '' ) {} }
class WP_REST_Posts_Controller {}
$wp_version = '6.9';

require WP_PLUGIN_DIR . '/' . PLUGIN;

$ok = fn( $data ) => [ 'code' => 200, 'body' => json_encode( $data ) ];

/** A GitHub where the latest release is $tag and the plugin source there says $version. */
function github( $tag, $version, $assets = [ ZIP ] ) {
	global $ok, $source;
	$base = "https://github.com/cinsekrap/wp-offline-editor/releases/download/$tag/";
	$http = [
		'releases/latest' => $ok( [
			'tag_name'    => $tag,
			'zipball_url' => "https://api.github.com/repos/cinsekrap/wp-offline-editor/zipball/$tag",
			'created_at'  => '2027-01-01T00:00:00Z',
			'body'        => 'Notes',
			'assets'      => array_map( fn( $n ) => [ 'name' => $n, 'url' => $n, 'browser_download_url' => $base . $n, 'download_count' => 1 ], $assets ),
		] ),
		'tags'            => $ok( [ [ 'name' => $tag, 'zipball_url' => "https://api.github.com/zipball/$tag" ] ] ),
	];
	if ( $version !== null ) {
		$http[ 'contents/companion-plugin/wp-offline-editor-companion.php?ref=' . $tag ] = $ok( [
			'encoding' => 'base64',
			'content'  => chunk_split( base64_encode( preg_replace( '/^ \* Version: .*$/m', " * Version: $version", $source ) ), 60, "\n" ),
		] );
	}
	return $http;
}

$failed = 0;
function check( $name, $http, $expected ) {
	global $wpoeUpdateChecker, $failed;
	$GLOBALS['http'] = $http;
	$update = $wpoeUpdateChecker->checkForUpdates();
	$actual = $update ? $update->version . ' ' . $update->download_url : null;
	$pass   = $actual === $expected;
	$failed += $pass ? 0 : 1;
	echo $pass ? 'PASS  ' : 'FAIL  ', $name, $pass ? '' : ' — got ' . var_export( $actual, true ), "\n";
}

$url = 'https://github.com/cinsekrap/wp-offline-editor/releases/download/v9.1.0/' . ZIP;

check( 'app-only release: no update offered', github( 'v9.1.0', $installed ), null );
check( 'plugin changed: its own version is offered, not the tag', github( 'v9.1.0', '9.0.3' ), "9.0.3 $url" );
check( 'older plugin in the release: no update offered', github( 'v9.1.0', '0.1.0' ), null );
check( 'plugin version unreadable: no update offered', github( 'v9.1.0', null ), null );
check( 'release has no plugin ZIP: no repository archive offered', github( 'v9.1.0', '9.0.3', [ 'other.zip' ] ), null );
$tagsOnly = github( 'v9.1.0', '9.0.3' );
unset( $tagsOnly['releases/latest'] );
check( 'latest release unavailable: no repository archive offered', $tagsOnly, null );
check( 'GitHub unreachable: no update offered', [], null );

exit( $failed ? 1 : 0 );
