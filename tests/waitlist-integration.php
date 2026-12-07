<?php
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.Security.EscapeOutput.OutputNotEscaped

/** Run with wp eval-file only in an empty, disposable WordPress test site. */
if (!defined('WP_CLI') || !WP_CLI || !defined('FLZ_EST_DEMO_TEST') || !FLZ_EST_DEMO_TEST || get_option('blogname') !== 'Elternsprechtag Demo') {
	throw new RuntimeException('Requires the isolated Elternsprechtag Demo test site.');
}
function wl_check(bool $c, string $m): void { if (!$c) { throw new RuntimeException('FAIL: ' . $m); } echo "ok: $m\n"; }

$setting = FlzEstSetting::get_by_fields(array('name' => 'WaitlistEnabled'));
$old = $setting ? $setting->value : null;
if ($setting) { $setting->value = '1'; $setting->save(); }
$cleanup = function () use ($setting, $old) {
	global $wpdb;
	$wpdb->query("DELETE FROM {$wpdb->prefix}flz_est_waitlist WHERE parent_id IN (SELECT id FROM {$wpdb->prefix}flz_est_parents WHERE email IN ('p1@example.test','p2@example.test'))");
	$wpdb->query("DELETE FROM {$wpdb->prefix}flz_est_appointments WHERE teacher_id IN (SELECT id FROM {$wpdb->prefix}flz_est_teachers WHERE email = 'wl-test@example.test')");
	$wpdb->query("DELETE FROM {$wpdb->prefix}flz_est_parents WHERE email IN ('p1@example.test','p2@example.test')");
	$wpdb->query("DELETE FROM {$wpdb->prefix}flz_est_teachers WHERE email = 'wl-test@example.test'");
	if ($setting) { $setting->value = (string) $old; $setting->save(); }
};
register_shutdown_function($cleanup);

$teacher = new FlzEstTeacher(array('name' => 'WlTest', 'firstName' => 'Wl', 'gender' => 'x', 'email' => 'wl-test@example.test'));
$teacher->save();
$start = time() + 86400; $start -= $start % 60;
$slot = new flzEstAppointment(array('start' => $start, 'end' => $start + 1200, 'teacher' => $teacher));
$slot->save();

$p1 = new FlzEstParent(array('name' => 'P1', 'firstName' => 'A', 'gender' => 'x', 'email' => 'p1@example.test', 'studentName' => 'K1', 'studentClass' => '7a', 'gdprChecked' => '1'));
$p1->save();
$slot->parent = $p1;
$slot->confirmationToken = wp_generate_password(48, false, false);
$slot->issue_cancel_token();
$slot->claim_for_parent_if_available();
$cancelToken = $slot->cancelToken;
global $wpdb;
$raw_pid = (int) $wpdb->get_var($wpdb->prepare('SELECT parent_id FROM ' . $wpdb->prefix . 'flz_est_appointments WHERE id = %d', $slot->id));
wl_check($raw_pid === (int) $p1->id, 'p1 hat den Slot gebucht');

// p2 will denselben Slot -> Konflikt
$p2 = new FlzEstParent(array('name' => 'P2', 'firstName' => 'B', 'gender' => 'x', 'email' => 'p2@example.test', 'studentName' => 'K2', 'studentClass' => '7b', 'gdprChecked' => '1'));
$p2->save();
$conflict = false;
try { $slot2 = flzEstAppointment::get_by_id($slot->id); $slot2->parent = $p2; $slot2->claim_for_parent_if_available(); } catch (FlzEstAppointmentUnavailableException $e) { $conflict = true; }
wl_check($conflict, 'Doppelbelegung wird abgelehnt');

// Warteliste
wl_check(flzest_join_waitlist((int) $teacher->id, $p2) === true, 'p2 auf Warteliste');
wl_check(flzest_join_waitlist((int) $teacher->id, $p2) === false, 'doppelter Wartelisteneintrag abgelehnt');
wl_check(FlzEstWaitlist::first_for_teacher((int) $teacher->id) instanceof FlzEstWaitlist, 'Warteliste nicht leer');

// Storno mit falschem Token -> abgelehnt, keine Nebenwirkung
$r = flzest_cancel_appointment((int) $slot->id, 'wrong-token');
$raw_pid = (int) $wpdb->get_var($wpdb->prepare('SELECT parent_id FROM ' . $wpdb->prefix . 'flz_est_appointments WHERE id = %d', $slot->id));
wl_check($r['cancelled'] === false && $raw_pid === (int) $p1->id, 'falsches Storno-Token abgelehnt, Termin unverändert');

// Storno mit richtigem Token -> Slot frei, p2 nachgerückt
$r = flzest_cancel_appointment((int) $slot->id, $cancelToken);
wl_check($r['cancelled'] === true, 'Storno mit gültigem Token');
wl_check($r['promoted'] instanceof FlzEstAppointment, 'Warteliste wurde befördert');
$promoted_id = (int) $r['promoted']->id;
$raw_pid = (int) $wpdb->get_var($wpdb->prepare('SELECT parent_id FROM ' . $wpdb->prefix . 'flz_est_appointments WHERE id = %d', $promoted_id));
wl_check($raw_pid === (int) $p2->id, 'p2 belegt den nachgerückten Slot (id=' . $promoted_id . ')');
$raw_cancelled = (int) $wpdb->get_var($wpdb->prepare('SELECT parent_id FROM ' . $wpdb->prefix . 'flz_est_appointments WHERE id = %d', $slot->id));
$cancelled_free = (0 === $raw_cancelled) || ($raw_cancelled === $raw_pid && $promoted_id === (int) $slot->id);
wl_check($cancelled_free, 'gestornoter Slot ist frei oder wurde p2 gegeben');
$after = flzEstAppointment::get_by_id($promoted_id);
wl_check(!$after->isConfirmed && $after->confirmationToken !== null && $after->cancelToken !== null, 'p2-Termin hat frische Tokens');
wl_check(FlzEstWaitlist::first_for_teacher((int) $teacher->id) === null, 'Warteliste leer nach Beförderung');
wl_check(FlzEstParent::get_by_id($p1->id) === null, 'p1-Elterndatensatz nach Storno gelöscht');

echo "PASS: waitlist + self-service cancel integration\n";
