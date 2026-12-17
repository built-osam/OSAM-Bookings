<?php
/**
 * End-to-end check of whole-day services inside WordPress Playground (SQLite): one choice per day,
 * the daily limit, places per booking, moving and cancelling, wording, the calendar, and that timed
 * services are unchanged.
 *
 * Run:  node tests/run.mjs 8.3 wholeday
 *
 * @package OSAM_Bookings
 */

require __DIR__ . '/lib/harness.php';
require '/wordpress/wp-load.php';
osb_t_after_load();
require_once ABSPATH . 'wp-admin/includes/plugin.php';

update_option( 'timezone_string', 'Europe/London' );
update_option( 'time_format', 'g:i a' );
$r = activate_plugin( 'osam-bookings/osam-bookings.php' );
ok( ! is_wp_error( $r ), 'plugin activates' );
if ( ! did_action( 'osb_loaded' ) ) {
	OSB_Plugin::instance();
}
OSB_Install::activate();
add_filter( 'osb_rate_limit', static function () { return 1000; } );
add_filter( 'pre_http_request', static function () { return new WP_Error( 'blocked', 'blocked in test' ); } );
$mails = array();
add_filter(
	'pre_wp_mail',
	function ( $pre, $atts ) use ( &$mails ) {
		$mails[] = $atts;
		return true;
	},
	10,
	2
);

OSB_Settings::update( array( 'staff_mode' => 'team', 'min_notice_hours' => 24, 'max_advance_days' => 90, 'free_status' => 'confirmed', 'reschedule_cutoff_hours' => 24, 'slot_interval' => 0 ) );
$now  = current_time( 'mysql' );
$crew = OSB_DB::insert( 'staff', array( 'name' => 'Collection crew', 'email' => 'crew@example.com', 'status' => 'active', 'created_at' => $now ) );
$visi = OSB_DB::insert( 'staff', array( 'name' => 'Visitor', 'email' => 'visitor@example.com', 'status' => 'active', 'created_at' => $now ) );
$day  = array( array( '09:00', '17:00' ) );
OSB_DB::set_schedule( $crew, array( 2 => $day, 3 => $day, 4 => array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ) ) ); // Thursday has a lunch break.
OSB_DB::set_schedule( $visi, array( 2 => $day, 4 => $day ) );
$sid = OSB_DB::insert( 'services', array( 'name' => 'Tree collection', 'duration' => 30, 'price' => 0, 'capacity' => 15, 'whole_day' => 1, 'max_per_booking' => 1, 'status' => 'active', 'created_at' => $now ) );
$tid = OSB_DB::insert( 'services', array( 'name' => 'Site visit', 'duration' => 30, 'price' => 0, 'capacity' => 1, 'status' => 'active', 'created_at' => $now ) );
OSB_DB::set_service_staff( $sid, array( $crew => '' ) );
OSB_DB::set_service_staff( $tid, array( $visi => '' ) );
OSB_Availability::bust_cache();

$rest = function ( $method, $route, $body = null, $query = array() ) {
	$req = new WP_REST_Request( $method, '/osb/v1' . $route );
	if ( $query ) {
		$req->set_query_params( $query );
	}
	if ( null !== $body ) {
		$req->set_header( 'Content-Type', 'application/json' );
		$req->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $req );
};
$next = static function ( $weekday, $weeks = 1 ) {
	return gmdate( 'Y-m-d', strtotime( 'next ' . $weekday, strtotime( gmdate( 'Y-m-d' ) ) ) + $weeks * WEEK_IN_SECONDS );
};
$day_of = static function ( $service, $date ) use ( $rest ) {
	return $rest( 'GET', '/availability/day', null, array( 'service_id' => $service, 'date' => $date ) )->get_data();
};
$book = static function ( $service, $date, $time, $n, $seats = 1 ) use ( $rest ) {
	return $rest( 'POST', '/bookings', array( 'type' => 'service', 'service_id' => $service, 'date' => $date, 'time' => $time, 'seats' => $seats, 'fields' => array( 'name' => 'Customer ' . $n, 'email' => 'c' . $n . '@example.com' ) ) );
};

$tue = $next( 'tuesday' );
$wed = $next( 'wednesday' );
$thu = $next( 'thursday' );

$svc = array_values( array_filter( $rest( 'GET', '/services' )->get_data(), static function ( $s ) use ( $sid ) { return $s['id'] === $sid; } ) )[0];
ok( true === $svc['whole_day'] && 1 === $svc['max'] && 15 === $svc['capacity'], 'services: whole_day, 1 per booking, 15 a day' );

foreach ( array( 'Tue' => $tue, 'Wed' => $wed, 'Thu (with a lunch break)' => $thu ) as $name => $d ) {
	$s = $day_of( $sid, $d );
	ok( 1 === count( $s ) && '9:00 am – 5:00 pm' === $s[0]['label'] && 15 === $s[0]['seats_left'], $name . ': one choice, 9:00 am – 5:00 pm, 15 left' );
}
foreach ( array( 'monday', 'friday', 'saturday', 'sunday' ) as $wd ) {
	ok( array() === $day_of( $sid, $next( $wd ) ), $wd . ': closed' );
}
$month = OSB_Availability::month_dates( $sid, 0, substr( $tue, 0, 7 ) );
ok( $month && ! array_filter( $month, static function ( $d ) { return ! in_array( (int) gmdate( 'N', strtotime( $d ) ), array( 2, 3, 4 ), true ); } ), 'month view: only Tue/Wed/Thu' );

$res = $book( $sid, $tue, '09:00', 0, 2 );
ok( $res->get_status() >= 400, 'two places in one booking refused' );

$mails = array();
$first = null;
for ( $i = 1; $i <= 15; $i++ ) {
	$res = $book( $sid, $tue, '09:00', $i );
	if ( 1 === $i ) {
		$first = $res->get_data();
	}
	if ( $res->get_status() >= 400 ) {
		ok( false, 'booking ' . $i . ': ' . wp_json_encode( $res->get_data() ) );
	}
}
global $wpdb;
$t    = OSB_Install::table( 'bookings' );
$rows = $wpdb->get_results( "SELECT * FROM $t ORDER BY id" ); // phpcs:ignore
ok( 15 === count( $rows ), '15 bookings accepted on one day' );
ok( $rows && $tue . ' 09:00:00' === $rows[0]->start_at && $tue . ' 17:00:00' === $rows[0]->end_at, 'stored as the full working day' );
$res = $book( $sid, $tue, '09:00', 16 );
ok( $res->get_status() >= 400 && 15 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ), '16th booking refused' ); // phpcs:ignore
ok( array() === $day_of( $sid, $tue ) && 15 === $day_of( $sid, $wed )[0]['seats_left'], 'full day disappears, the next day still has 15' );
ok( ! in_array( $tue, OSB_Availability::month_dates( $sid, 0, substr( $tue, 0, 7 ) ), true ), 'full day greyed out in the month view' );

$d = OSB_Bookings::details( $rows[0] );
ok( '9:00 am – 5:00 pm' === $d['time'] && '' === $d['end_time'] && $d['whole_day'], 'details: hours as one label' );
$html = implode( '', wp_list_pluck( array_filter( $mails, static function ( $m ) { return false !== strpos( wp_json_encode( $m['to'] ), 'c1@' ); } ), 'message' ) );
ok( false !== strpos( $html, '9:00 am – 5:00 pm' ) && false === strpos( $html, '5:00 pm – ' ), 'customer email shows the hours once' );

// Moving: Tuesday -> Wednesday frees a place on Tuesday; Thursday keeps the lunch-break day whole.
$moved = OSB_Bookings::reschedule( $rows[0], $wed, '09:00' );
ok( ! is_wp_error( $moved ) && $wed . ' 09:00:00' === $moved->start_at && $wed . ' 17:00:00' === $moved->end_at, 'customer can move to another day' );
$left = $day_of( $sid, $tue );
ok( $left && 1 === $left[0]['seats_left'] && 14 === $day_of( $sid, $wed )[0]['seats_left'], 'places follow the move' );
$bad = OSB_Bookings::reschedule( $rows[1], $next( 'friday' ), '09:00' );
ok( is_wp_error( $bad ), 'cannot move to a closed day' );
OSB_DB::update( 'bookings', $rows[2]->id, array( 'status' => 'cancelled' ) );
OSB_Availability::bust_cache();
ok( 2 === $day_of( $sid, $tue )[0]['seats_left'], 'a cancelled booking gives its place back' );

// Admin: warned, not blocked, over the limit.
for ( $i = 20; $i < 22; $i++ ) {
	$book( $sid, $tue, '09:00', $i );
}
$w = OSB_Availability::conflicts( array( 'service_id' => $sid, 'staff_id' => $crew, 'date' => $tue, 'time' => '11:30', 'seats' => 1 ) );
ok( 1 === count( $w ) && false !== strpos( $w[0], '16' ), 'admin is warned only about the limit: ' . implode( ' | ', $w ) );
ok( array() === OSB_Availability::conflicts( array( 'service_id' => $sid, 'staff_id' => $crew, 'date' => $thu, 'time' => '11:30', 'seats' => 1 ) ), 'admin: no warning on a free day, whatever time is typed' );

// Timed services are unchanged, and the other person's diary isn't blocked.
$s = $day_of( $tid, $tue );
ok( 16 === count( $s ) && '9:00 am' === $s[0]['label'], 'timed service still offers 16 half-hour times on the same day' );
$res = $book( $tid, $tue, '10:00', 40 );
$b   = OSB_DB::get( 'bookings', (int) $wpdb->get_var( "SELECT MAX(id) FROM $t" ) ); // phpcs:ignore
$d   = OSB_Bookings::details( $b );
ok( $res->get_status() < 400 && '10:00 am' === $d['time'] && '10:30 am' === $d['end_time'] && 15 === count( $day_of( $tid, $tue ) ), 'timed booking unchanged' );

osb_t_done();
