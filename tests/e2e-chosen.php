<?php
/**
 * End-to-end check of "Only the times I choose" services inside WordPress Playground (SQLite):
 * only chosen times are offered (even outside working hours or past "Bookable up to"), each is
 * checked against the diary, per-person times, minimum notice, booking, moving, the admin warning,
 * and that ordinary services are unchanged.
 *
 * Run:  node tests/run.mjs 8.3 chosen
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
add_filter( 'pre_wp_mail', '__return_true' );

global $wpdb;

OSB_Settings::update( array( 'staff_mode' => 'team', 'min_notice_hours' => 24, 'max_advance_days' => 14, 'free_status' => 'confirmed', 'reschedule_cutoff_hours' => 24, 'slot_interval' => 0 ) );
$now  = current_time( 'mysql' );
$dan  = OSB_DB::insert( 'staff', array( 'name' => 'Dan the plumber', 'email' => 'dan@example.com', 'status' => 'active', 'created_at' => $now ) );
$sue  = OSB_DB::insert( 'staff', array( 'name' => 'Sue the plumber', 'email' => 'sue@example.com', 'status' => 'active', 'created_at' => $now ) );
$day  = array( array( '09:00', '17:00' ) );
OSB_DB::set_schedule( $dan, array( 2 => $day, 3 => $day, 4 => $day ) );
OSB_DB::set_schedule( $sue, array( 2 => $day, 3 => $day, 4 => $day ) );
$cid = OSB_DB::insert( 'services', array( 'name' => 'Boiler service', 'duration' => 60, 'price' => 0, 'capacity' => 1, 'slot_mode' => 'chosen', 'status' => 'active', 'created_at' => $now ) );
$tid = OSB_DB::insert( 'services', array( 'name' => 'Call-out', 'duration' => 60, 'price' => 0, 'capacity' => 1, 'status' => 'active', 'created_at' => $now ) );
OSB_DB::set_service_staff( $cid, array( $dan => '', $sue => '' ) );
OSB_DB::set_service_staff( $tid, array( $dan => '' ) );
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
	return gmdate( 'Y-m-d', strtotime( 'next ' . $weekday, strtotime( current_time( 'Y-m-d' ) ) ) + $weeks * WEEK_IN_SECONDS );
};
$times = static function ( $service, $date, $staff = 0 ) use ( $rest ) {
	return wp_list_pluck( $rest( 'GET', '/availability/day', null, array( 'service_id' => $service, 'date' => $date, 'staff_id' => $staff ) )->get_data(), 'time' );
};
$book = static function ( $service, $date, $time, $n, $staff = 0 ) use ( $rest ) {
	return $rest( 'POST', '/bookings', array( 'type' => 'service', 'service_id' => $service, 'staff_id' => $staff, 'date' => $date, 'time' => $time, 'fields' => array( 'name' => 'Customer ' . $n, 'email' => 'c' . $n . '@example.com' ) ) );
};
$listed = static function () use ( $rest ) {
	return wp_list_pluck( $rest( 'GET', '/services' )->get_data(), 'id' );
};

$tue = $next( 'tuesday' );
$sat = $next( 'saturday' );
$far = $next( 'wednesday', 5 ); // Past "Bookable up to" (14 days).

ok( OSB_Availability::uses_chosen_times( $cid ) && ! OSB_Availability::uses_chosen_times( $tid ), 'uses_chosen_times() by id' );
ok( ! in_array( $cid, $listed(), true ) && in_array( $tid, $listed(), true ), 'no times yet: left out of the service list' );
ok( array() === $times( $cid, $tue ), 'no times yet: nothing offered on a working day' );
ok( in_array( $cid, wp_list_pluck( $rest( 'GET', '/services', null, array( 'ids' => (string) $cid ) )->get_data(), 'id' ), true ), 'still listed when the page asks for it by id' );

// Choose some times: two on a working day, one on a Saturday (no working hours), one far ahead.
$added = OSB_Availability::add_chosen( $cid, array( $tue . ' 10:00', $tue . ' 14:30', $sat . ' 08:00', $far . ' 11:00', 'nonsense' ) );
ok( 4 === $added, 'four times added, the bad one skipped' );
ok( 0 === OSB_Availability::add_chosen( $cid, array( $tue . ' 10:00' ) ), 'adding the same time again is skipped' );
ok( in_array( $cid, $listed(), true ), 'with times ahead: listed' );
ok( array( '10:00', '14:30' ) === $times( $cid, $tue ), 'working day: only the chosen times, not every free hour' );
ok( array( '08:00' ) === $times( $cid, $sat ), 'Saturday: chosen time offered though nobody works Saturdays' );
ok( array( '11:00' ) === $times( $cid, $far ), 'past "Bookable up to": chosen time still offered' );
$month = $rest( 'GET', '/availability/month', null, array( 'service_id' => $cid, 'month' => substr( $far, 0, 7 ) ) )->get_data();
ok( $far === $month['max'] && in_array( $far, $month['dates'], true ), 'month view reaches the furthest chosen day' );
$plain = $rest( 'GET', '/availability/month', null, array( 'service_id' => $tid, 'month' => substr( $tue, 0, 7 ) ) )->get_data();
ok( $plain['max'] < $far, 'ordinary service keeps the normal limit' );
ok( 16 > count( $times( $tid, $tue ) ) && in_array( '09:00', $times( $tid, $tue ), true ), 'ordinary service still offers its working hours' );

// Minimum notice still applies.
$soon = gmdate( 'Y-m-d H:i', strtotime( current_time( 'mysql' ) ) + 3 * HOUR_IN_SECONDS );
OSB_Availability::add_chosen( $cid, array( $soon ) );
ok( ! in_array( substr( $soon, 11 ), $times( $cid, substr( $soon, 0, 10 ) ), true ), 'a chosen time inside the minimum notice is not offered' );

// Booking.
$res = $book( $cid, $tue, '11:00', 1 );
ok( $res->get_status() >= 400, 'a time that wasn’t chosen is refused' );
$res = $book( $cid, $sat, '08:00', 2 );
ok( $res->get_status() < 400, 'Saturday chosen time can be booked: ' . wp_json_encode( $res->get_data() ) );
ok( array() === $times( $cid, $sat ), 'booked time disappears' );
$res = $book( $cid, $sat, '08:00', 3 );
ok( $res->get_status() >= 400, 'and can’t be booked twice' );

// Something else in the diary fills a chosen time for one person; the other can still take it.
$res = $book( $tid, $tue, '10:00', 4, $dan );
ok( $res->get_status() < 400, 'Dan takes a call-out at 10:00' );
$slots = $rest( 'GET', '/availability/day', null, array( 'service_id' => $cid, 'date' => $tue ) )->get_data();
ok( array( '10:00', '14:30' ) === wp_list_pluck( $slots, 'time' ), 'both times still offered (Sue is free at 10:00)' );
ok( array( '14:30' ) === $times( $cid, $tue, $dan ), 'but not with Dan at 10:00' );

// A time for one person only.
$wed = $next( 'wednesday' );
OSB_Availability::add_chosen( $cid, array( $wed . ' 16:00' ), $sue );
ok( array( '16:00' ) === $times( $cid, $wed, $sue ) && array() === $times( $cid, $wed, $dan ), 'a time chosen for Sue is only Sue’s' );
$res = $book( $cid, $wed, '16:00', 5 );
$b   = OSB_DB::get( 'bookings', (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . OSB_Install::table( 'bookings' ) ) ); // phpcs:ignore
ok( $res->get_status() < 400 && (int) $b->staff_id === $sue, '"anyone" booking goes to Sue' );

// One chosen time = one job, even with two plumbers free; choose it for each person for two jobs.
$thu = $next( 'thursday' );
OSB_Availability::add_chosen( $cid, array( $thu . ' 09:00' ) );
ok( $book( $cid, $thu, '09:00', 6 )->get_status() < 400, 'Thursday 9:00 (anyone) booked' );
ok( array() === $times( $cid, $thu ), 'Thursday 9:00 gone though Sue is still free' );
OSB_Availability::add_chosen( $cid, array( $thu . ' 13:00' ), $dan );
OSB_Availability::add_chosen( $cid, array( $thu . ' 13:00' ), $sue );
ok( $book( $cid, $thu, '13:00', 7 )->get_status() < 400 && $book( $cid, $thu, '13:00', 8 )->get_status() < 400, 'a time chosen for Dan and for Sue takes two bookings' );
ok( $book( $cid, $thu, '13:00', 9 )->get_status() >= 400 && array() === $times( $cid, $thu ), 'but not a third' );

// Moving a booking: only to another chosen time.
$bad = OSB_Bookings::reschedule( $b, $tue, '11:00' );
ok( is_wp_error( $bad ), 'can’t move to a time that wasn’t chosen' );
$ok = OSB_Bookings::reschedule( $b, $tue, '14:30' );
ok( ! is_wp_error( $ok ) && $tue . ' 14:30:00' === $ok->start_at, 'can move to another chosen time' );

// Admin warnings.
$w = OSB_Availability::conflicts( array( 'service_id' => $cid, 'staff_id' => $dan, 'date' => $tue, 'time' => '12:00', 'seats' => 1 ) );
ok( 1 === count( $w ) && false !== strpos( $w[0], 'chosen' ), 'admin warned the time isn’t one of the chosen ones: ' . implode( ' | ', $w ) );
$w = OSB_Availability::conflicts( array( 'service_id' => $cid, 'staff_id' => $dan, 'date' => $far, 'time' => '11:00', 'seats' => 1 ) );
ok( array() === $w, 'no "working hours" warning for a chosen time on a day off: ' . implode( ' | ', $w ) );

// Removing.
$far_slot = array_values( array_filter( OSB_Availability::chosen_slots( $cid ), static function ( $c ) use ( $far ) { return 0 === strpos( $c['start_at'], $far ); } ) );
ok( 1 === OSB_Availability::remove_chosen( $cid, wp_list_pluck( $far_slot, 'id' ) ) && array() === $times( $cid, $far ), 'removing a time takes it off the booking page' );

// Switching back to working hours, and whole-day always winning.
OSB_DB::update( 'services', $cid, array( 'slot_mode' => '' ) );
OSB_Availability::bust_cache();
ok( count( $times( $cid, $tue ) ) > 2 && array() === $times( $cid, $sat ), 'back to working hours: chosen times ignored' );
OSB_DB::update( 'services', $cid, array( 'slot_mode' => 'chosen', 'whole_day' => 1 ) );
OSB_Availability::bust_cache();
ok( ! OSB_Availability::uses_chosen_times( $cid ), 'whole-day services ignore the chosen-times setting' );

osb_t_done();
