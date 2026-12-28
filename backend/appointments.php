<?php

// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
// Alle POST-Pfade laufen durch flzest_assert_admin_request(); der Sniff erkennt die zentrale Nonce-Prüfung nicht.
// phpcs:disable WordPress.Security.NonceVerification.Missing

// Funktion zur Anzeige der appointments-Seite im Backend
defined( 'ABSPATH' ) || exit;
const FLZEST_SECONDS_IN_MINUTE = 60;

function flzest_reset_appointments(): void {
	flzlib_db_objects\FlzlibDbTransaction::run(
		static function (): void {
			foreach ( FlzestAppointment::get_all_by() as $appointment ) {
				$appointment->delete();
			}
			foreach ( FlzestParent::get_all_by() as $parent ) {
				$parent->delete();
			}
			flzest_create_appointments();
		},
		'Zurücksetzen aller Elternsprechtagstermine'
	);
}
function flzest_process_appointment_form(): void
{
	$isFormSubmitted = isset($_POST['submit']);
	if (!$isFormSubmitted) {
		return;
	}
	$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
	$appointment = FlzestAppointment::get_by_id($id);
	if ( ! $appointment instanceof FlzestAppointment ) {
		throw new UnexpectedValueException( 'Der zu bearbeitende Termin wurde nicht gefunden.' );
	}
	$appointment->parent=$appointment->parent?:new FlzestParent([]);

	$parent_data = isset( $_POST['parent'] )
		? map_deep( wp_unslash( $_POST['parent'] ), 'sanitize_text_field' )
		: array();
	flzlib_db_objects\FlzlibDbTransaction::run(
		static function () use ( $appointment, $parent_data ): void {
			if ( flzest_count_filled_fields_in_array( $parent_data ) > 0 ) {
				$appointment->parent->assignPostData(
					$parent_data,
					array( 'name', 'firstName', 'gender', 'email', 'studentName', 'studentClass', 'gdprChecked' )
				);
				$appointment->parent->save();
			} else {
				if ( isset( $appointment->parent->id ) ) {
					$appointment->parent->delete();
				}
				$appointment->parent = null;
			}
			$appointment->save();
		},
		'Speichern eines Elternsprechtagstermins mit Elternangaben'
	);
}

/**
 * Bestätigt eine telefonisch oder anderweitig bestätigte Buchung im Backend.
 */
function flzest_confirm_appointment_manually(): void
{
	if ( ! isset( $_POST['appointment_confirm'] ) ) {
		return;
	}

	$confirmation_data = map_deep( wp_unslash( $_POST['appointment_confirm'] ), 'sanitize_text_field' );
	$appointment_id = is_array( $confirmation_data ) && isset( $confirmation_data['id'] )
		? absint( $confirmation_data['id'] )
		: 0;
	if ( 0 === $appointment_id ) {
		throw new UnexpectedValueException( 'Der zu bestätigende Termin wurde nicht gefunden.' );
	}

	flzlib_db_objects\FlzlibDbTransaction::run(
		static function () use ( $appointment_id ): void {
			$appointment = FlzestAppointment::get_by_id_for_update( $appointment_id );
			if ( ! $appointment instanceof FlzestAppointment ) {
				throw new UnexpectedValueException( 'Der zu bestätigende Termin wurde nicht gefunden.' );
			}
			$appointment->confirm_manually();
		},
		'Manuelles Bestätigen einer Elternsprechtagsbuchung'
	);
}

/**
 * Verarbeitet eine bestätigungspflichtige Sammelaktion für markierte, unbestätigte Buchungen.
 *
 * @return array{type:string,message:string}|null
 */
function flzest_process_bulk_unconfirmed_appointments(): ?array
{
	if ( ! isset( $_POST['appointment_bulk_action'] ) ) {
		return null;
	}

	$action = sanitize_key( wp_unslash( $_POST['appointment_bulk_action'] ) );
	if ( ! in_array( $action, array( 'confirm', 'delete' ), true ) ) {
		throw new UnexpectedValueException( 'Die Sammelaktion für Buchungen ist ungültig.' );
	}
	$posted_ids = isset( $_POST['appointment_bulk_ids'] )
		? map_deep( wp_unslash( $_POST['appointment_bulk_ids'] ), 'sanitize_text_field' )
		: array();
	$appointment_ids = is_array( $posted_ids )
		? array_values( array_unique( array_filter( array_map( 'absint', $posted_ids ) ) ) )
		: array();
	if ( empty( $appointment_ids ) ) {
		return array(
			'type'    => 'error',
			'message' => 'Bitte markieren Sie mindestens eine unbestätigte Buchung.',
		);
	}

	sort( $appointment_ids, SORT_NUMERIC );
	$changed = 0;
	$parents = array();
	flzlib_db_objects\FlzlibDbTransaction::run(
		static function () use ( $action, $appointment_ids, &$changed, &$parents ): void {
			foreach ( $appointment_ids as $appointment_id ) {
				$appointment = FlzestAppointment::get_by_id_for_update( $appointment_id );
				if ( ! $appointment instanceof FlzestAppointment ) {
					continue;
				}
				if ( 'confirm' === $action ) {
					$changed += $appointment->confirm_manually() ? 1 : 0;
					continue;
				}

				$parent = $appointment->delete_unconfirmed_booking();
				if ( ! $parent instanceof FlzestParent ) {
					continue;
				}
				$parents[ (int) $parent->id ] = $parent;
				++$changed;
			}
			foreach ( $parents as $parent ) {
				if ( null === FlzestAppointment::get_by_fields( array( 'parent_id' => (int) $parent->id ) ) ) {
					$parent->delete();
				}
			}
		},
		'Sammelaktion für unbestätigte Elternsprechtagsbuchungen'
	);

	if ( 0 === $changed ) {
		return array(
			'type'    => 'error',
			'message' => 'Keine der markierten Buchungen war noch unbestätigt und belegt.',
		);
	}

	return array(
		'type'    => 'success',
		'message' => sprintf(
			'confirm' === $action ? '%d markierte Buchung(en) wurden bestätigt.' : '%d markierte unbestätigte Buchung(en) wurden gelöscht und ihre Termine freigegeben.',
			$changed
		),
	);
}

function flzest_count_filled_fields_in_array($array): int {
	$count=0;
	foreach ( $array as $value ) {
		if ( !empty(trim($value)) ) {
			$count++;
		}
	}
	return $count;
}
/**
 * @return array{type:string,message:string}|null
 */
function flzest_process_appointments_csv_file(): array|null {
	try {
		$is_submission = isset( $_POST['submit_csv'] );
		$is_confirmation = isset( $_POST['confirm_csv_import'] );
		if ( ! $is_submission && ! $is_confirmation ) {
			return null;
		}

		if ( $is_submission ) {
			$appointment_rows = flzest_parse_appointment_csv(
				flzlib_db_objects_read_uploaded_csv( 'appointments-csv', 'Importieren der Elternsprechtagstermine aus CSV', false )
			);
			$plan = flzest_plan_appointment_csv_import( $appointment_rows );
			$proof_hash = flzest_appointment_csv_proof_hash( $appointment_rows );
			FlzlibCsvImportStage::store( 'flzest:appointments', get_current_user_id(), $appointment_rows, $proof_hash, 15 * MINUTE_IN_SECONDS );

			return array(
				'type' => 'success',
				'message' => sprintf(
					'Dry-Run erfolgreich: vollständiger Snapshot mit %d belegten und %d freien Terminen. Bestätigen Sie jetzt den Import; die geprüften Daten werden nach 15 Minuten automatisch verworfen.',
					$plan['booked'],
					$plan['free']
				),
			);
		}

		$stage = FlzlibCsvImportStage::consume( 'flzest:appointments', get_current_user_id() );
		if ( ! is_array( $stage ) ) {
			throw new UnexpectedValueException( 'Der geprüfte CSV-Stand ist abgelaufen. Bitte laden Sie die Datei erneut hoch und führen Sie den Dry-Run aus.' );
		}
		$appointment_rows = $stage['rows'];
		$proof_hash = $stage['proof'];
		$plan = flzest_plan_appointment_csv_import( $appointment_rows );
		if ( ! hash_equals( $proof_hash, flzest_appointment_csv_proof_hash( $appointment_rows ) ) ) {
			throw new UnexpectedValueException( 'Der geprüfte CSV-Stand passt nicht mehr zum aktuellen Terminbestand. Bitte führen Sie den Dry-Run erneut aus.' );
		}

		flzlib_db_objects\FlzlibDbTransaction::run(
			static function () use ( $plan, $proof_hash, $appointment_rows ): void {
				$appointments = array_column( $plan['appointments'], 'appointment' );
				usort(
					$appointments,
					static fn( FlzestAppointment $left, FlzestAppointment $right ): int => $left->id <=> $right->id
				);
				foreach ( $appointments as $appointment ) {
					$appointment->lock_for_update();
				}
				if ( ! hash_equals( $proof_hash, flzest_appointment_csv_proof_hash( $appointment_rows ) ) ) {
					throw new UnexpectedValueException( 'Der Terminbestand hat sich seit dem Dry-Run verändert.' );
				}
				flzest_apply_appointment_csv_import_plan( $plan );
			},
			'Wiederherstellen aller Elternsprechtagstermine aus CSV'
		);
		FlzlibCsvImportStage::discard( 'flzest:appointments', get_current_user_id() );

		return array(
			'type' => 'success',
			'message' => sprintf(
				'Import abgeschlossen: %d belegte und %d freie Termine wiederhergestellt.',
				$plan['booked'],
				$plan['free']
			),
		);
	} catch ( Throwable $error ) {
		if ( isset( $is_confirmation ) && $is_confirmation ) {
			FlzlibCsvImportStage::discard( 'flzest:appointments', get_current_user_id() );
		}
		flzest_log_error( $error, 'Prüfen oder Importieren der Elternsprechtagstermine aus CSV' );

		return array(
			'type' => 'error',
			'message' => flzest_csv_import_error_message( $error, 'Die Termin-CSV' ),
		);
	}
}

/**
 * @param array{appointments:array<int,array{appointment:FlzestAppointment,parent:FlzestParent|null,confirmed:bool}>,booked:int,free:int} $plan
 */
function flzest_apply_appointment_csv_import_plan( array $plan ): void {
	$old_parents = array();
	foreach ( $plan['appointments'] as $item ) {
		$appointment = $item['appointment'];
		$old_parent = $appointment->parent;
		if ( $old_parent instanceof FlzestParent && ! empty( $old_parent->id ) ) {
			$old_parents[ (int) $old_parent->id ] = $old_parent;
		}
		if ( $item['parent'] instanceof FlzestParent ) {
			$item['parent']->save();
		}
		$appointment->parent = $item['parent'];
		$appointment->isConfirmed = $item['confirmed'];
		$appointment->confirmationToken = null;
		$appointment->confirmationExpiration = 0;
			$appointment->confirmationWarningSentAt = 0;
		$appointment->save();
	}
	foreach ( $old_parents as $old_parent ) {
		if ( null === FlzestAppointment::get_by_fields( array( 'parent_id' => (int) $old_parent->id ) ) ) {
			$old_parent->delete();
		}
	}
}

/**
 * @param array<int,array<string,mixed>> $appointment_rows
 * @return array{appointments:array<int,array{appointment:FlzestAppointment,parent:FlzestParent|null,confirmed:bool}>,booked:int,free:int}
 */
function flzest_plan_appointment_csv_import( array $appointment_rows ): array {
	$existing = array();
	$existing_by_uuid = array();
	foreach ( FlzestAppointment::get_all_by() as $appointment ) {
		if ( ! empty( $appointment->record_uuid ) ) { $existing_by_uuid[$appointment->record_uuid] = $appointment; }
		if ( ! $appointment->teacher instanceof FlzestTeacher ) {
			throw new UnexpectedValueException( 'Ein vorhandener Termin besitzt keine gültige Lehrkraftreferenz.' );
		}
		$key = strtolower( (string) $appointment->teacher->email ) . '|' . (string) $appointment->start;
		if ( isset( $existing[ $key ] ) ) {
			throw new UnexpectedValueException( 'Die vorhandenen Termine enthalten einen doppelten Lehrkraft-/Beginn-Schlüssel.' );
		}
		$existing[ $key ] = $appointment;
	}

	$items = array();
	$booked = 0;
	$free = 0;
	foreach ( $appointment_rows as $row ) {
		$key = $row['teacher_email'] . '|' . (string) $row['start'];
		$uuid = $row['record_uuid'] ?? '';
		$appointment = '' !== $uuid ? ( $existing_by_uuid[$uuid] ?? null ) : ( $existing[$key] ?? null );
		if ( ! $appointment instanceof FlzestAppointment || ! isset( $existing[$key] ) || $existing[$key] !== $appointment ) {
			throw new UnexpectedValueException( 'Die CSV referenziert einen unbekannten Termin oder eine unbekannte Lehrkraft.' );
		}
		if ( (int) $appointment->end !== $row['end'] ) {
			throw new UnexpectedValueException( 'Die CSV-Endzeit stimmt nicht mit dem vorhandenen Termin überein.' );
		}
		unset( $existing[ $key ] );
		unset( $existing_by_uuid[(string) $appointment->record_uuid] );

		$parent = $row['booked'] ? new FlzestParent( $row['parent'] ) : null;
		$items[] = array(
			'appointment' => $appointment,
			'parent' => $parent,
			'confirmed' => $row['confirmed'],
		);
		$row['booked'] ? ++$booked : ++$free;
	}

	if ( ! empty( $existing ) ) {
		throw new UnexpectedValueException( 'Die CSV ist kein vollständiger Snapshot: Mindestens ein vorhandener Termin fehlt.' );
	}

	return array(
		'appointments' => $items,
		'booked' => $booked,
		'free' => $free,
	);
}

/**
 * @param array<int,array<string,mixed>> $appointment_rows
 */
function flzest_appointment_csv_proof_hash( array $appointment_rows ): string {
	$current_state = array_map(
		static fn( FlzestAppointment $appointment ): string => implode(
			'|',
			array(
				(string) $appointment->id,
				(string) $appointment->record_uuid,
				(string) $appointment->teacher?->id,
				(string) $appointment->start,
				(string) $appointment->end,
				(string) $appointment->parent?->id,
				(string) $appointment->parent?->gender,
				(string) $appointment->parent?->name,
				(string) $appointment->parent?->firstName,
				(string) $appointment->parent?->email,
				(string) $appointment->parent?->studentName,
				(string) $appointment->parent?->studentClass,
				(string) $appointment->parent?->gdprChecked,
				$appointment->isConfirmed ? '1' : '0',
				(string) $appointment->confirmationToken,
				(string) $appointment->confirmationExpiration,
			)
		),
		FlzestAppointment::get_all_by()
	);
	sort( $current_state );

	return hash( 'sha256', serialize( array( $appointment_rows, $current_state ) ) );
}

function flzest_appointment_csv_proof_key(): string {
	return 'flzest_appointment_csv_proof_' . get_current_user_id();
}


function flzest_create_appointments(): void {
	$slots = flzest_get_appointments_slots();
	$teachers = FlzestTeacher::get_all_by();
	foreach ( $teachers as $teacher ) {
		$teacher->createTeachersAppointments($slots);
	}
}



function flzest_appointments_page(): void {
	try {
		flzest_appointments_page_content();
	} catch ( Throwable $error ) {
		flzest_render_admin_error( $error, 'Anzeigen und Verarbeiten der Elternsprechtagstermine' );
	}
}

function flzest_appointments_page_content(): void {
	flzest_assert_admin_request();
	$flzest_appointment_notices = flzest_appointments_handle_post_actions();
	$flzest_appointment_bulk_notice = $flzest_appointment_notices['bulk'];
	$flzest_appointment_csv_notice = $flzest_appointment_notices['csv'];
	$flzest_appointment_csv_stage_ready = $flzest_appointment_notices['csv_stage_ready'];
	flzest_process_appointment_form();
	// show appointment table
	$flzest_appointments = FlzestAppointment::get_all_by();
	$flzest_appointment_table_search = flzlib_ui_admin_filter_text( 'table_search' );
	$flzest_appointment_booking_filter = isset( $_GET['booking_filter'] ) ? sanitize_key( wp_unslash( $_GET['booking_filter'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
	if ( ! in_array( $flzest_appointment_booking_filter, array( 'all', 'booked', 'free' ), true ) ) {
		$flzest_appointment_booking_filter = 'all';
	}
	$flzest_appointment_confirmation_filter = flzest_admin_table_confirmation_filter(
		isset( $_GET['confirmation_filter'] ) ? sanitize_key( wp_unslash( $_GET['confirmation_filter'] ) ) : 'all' // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
	);
	$flzest_appointment_orderby = flzlib_ui_admin_orderby( array( 'start', 'end', 'teacher', 'parent', 'status' ), 'teacher' );
	$flzest_appointment_order   = flzlib_ui_admin_order();
	$flzest_appointment_base_args = flzest_appointments_base_args( $flzest_appointment_table_search, $flzest_appointment_booking_filter, $flzest_appointment_confirmation_filter );
	$flzest_appointments = flzest_filter_appointments( $flzest_appointments, $flzest_appointment_table_search, $flzest_appointment_booking_filter, $flzest_appointment_confirmation_filter );
	$flzest_appointments = flzest_sort_appointments( $flzest_appointments, $flzest_appointment_orderby, $flzest_appointment_order );

	$flzest_appointment_csv_export_url = wp_nonce_url(
		admin_url( 'admin-post.php?action=flzest_export_appointments_csv' ),
		'flzest_export_appointments_csv'
	);
	include( plugin_dir_path( __FILE__ ) . '../templates/appointments.php' );
}

/**
 * Fuehrt die POST-Aktionen der Terminuebersicht aus.
 *
 * @return array{bulk: mixed, csv: mixed, csv_stage_ready: bool} Hinweiswerte fuer das Template.
 */
function flzest_appointments_handle_post_actions(): array {
	if ( isset( $_POST['newEST'] ) ) {
		flzest_reset_appointments();
	}
	if ( isset( $_POST['appointment_empty'] ) ) {
		$empty_data = map_deep( wp_unslash( $_POST['appointment_empty'] ), 'sanitize_text_field' );
		$appointment_id = is_array( $empty_data ) && isset( $empty_data['id'] ) ? absint( $empty_data['id'] ) : 0;
		flzest_empty_appointment( $appointment_id );
	}
	flzest_confirm_appointment_manually();
	return array(
		'bulk'            => flzest_process_bulk_unconfirmed_appointments(),
		'csv'             => flzest_process_appointments_csv_file(),
		'csv_stage_ready' => FlzlibCsvImportStage::exists( 'flzest:appointments', get_current_user_id() ),
	);
}

/**
 * Baut die Basis-URL-Parameter der Terminuebersicht.
 *
 * @return array<string, string>
 */
function flzest_appointments_base_args( string $search, string $booking_filter, string $confirmation_filter ): array {
	$base_args = array( 'page' => 'flzest_appointments' );
	if ( '' !== $search ) {
		$base_args['table_search'] = $search;
	}
	if ( 'all' !== $booking_filter ) {
		$base_args['booking_filter'] = $booking_filter;
	}
	if ( 'all' !== $confirmation_filter ) {
		$base_args['confirmation_filter'] = $confirmation_filter;
	}
	return $base_args;
}

/**
 * Filtert Termine nach Suchbegriff, Buchungs- und Bestaetigungsstatus.
 *
 * @param FlzestAppointment[] $appointments Termine.
 * @return FlzestAppointment[]
 */
function flzest_filter_appointments( array $appointments, string $search, string $booking_filter, string $confirmation_filter ): array {
	return array_values( array_filter(
		$appointments,
		static function ( $appointment ) use ( $search, $booking_filter, $confirmation_filter ): bool {
			return flzest_appointment_matches_filters( $appointment, $search, $booking_filter, $confirmation_filter );
		}
	) );
}

/**
 * Prueft, ob ein Termin zu den aktiven Tabellenfiltern passt.
 */
function flzest_appointment_matches_filters( $appointment, string $search, string $booking_filter, string $confirmation_filter ): bool {
	$teacher_label = $appointment->teacher
		? trim( (string) $appointment->teacher->name . ', ' . (string) $appointment->teacher->firstName )
		: '';
	$parent_label = $appointment->parent
		? trim( (string) $appointment->parent->name . ', ' . (string) $appointment->parent->firstName . ' (' . (string) $appointment->parent->studentName . ' – ' . (string) $appointment->parent->studentClass . ')' )
		: 'Freier Slot';
	$is_booked = ! empty( $appointment->parent );

	if ( ! flzest_admin_table_matches_search( $search, array( wp_date( 'H:i', $appointment->start ), wp_date( 'H:i', $appointment->end ), $teacher_label, $parent_label ) ) ) {
		return false;
	}
	if ( 'booked' === $booking_filter && ! $is_booked ) {
		return false;
	}
	if ( 'free' === $booking_filter && $is_booked ) {
		return false;
	}
	return flzest_admin_table_matches_confirmation_filter( $confirmation_filter, $is_booked, (bool) $appointment->isConfirmed );
}

/**
 * Sortiert Termine nach der gewaehlten Spalte.
 *
 * @param FlzestAppointment[] $appointments Termine.
 * @return FlzestAppointment[]
 */
function flzest_sort_appointments( array $appointments, string $orderby, string $order ): array {
	usort(
		$appointments,
		static function ( $left, $right ) use ( $orderby, $order ): int {
			$left_teacher = $left->teacher ? (string) $left->teacher->name : '';
			$right_teacher = $right->teacher ? (string) $right->teacher->name : '';
			$left_teacher_first_name = $left->teacher ? (string) $left->teacher->firstName : '';
			$right_teacher_first_name = $right->teacher ? (string) $right->teacher->firstName : '';
			$left_parent = $left->parent ? trim( (string) $left->parent->name . ', ' . (string) $left->parent->firstName ) : '';
			$right_parent = $right->parent ? trim( (string) $right->parent->name . ', ' . (string) $right->parent->firstName ) : '';

			$values = array(
				'start'   => array( $left->start, $right->start ),
				'end'     => array( $left->end, $right->end ),
				'teacher' => array( $left_teacher, $right_teacher ),
				'parent'  => array( $left_parent, $right_parent ),
				'status'  => array( empty( $left->parent ) ? 'frei' : 'belegt', empty( $right->parent ) ? 'frei' : 'belegt' ),
			);

			$result = flzlib_ui_admin_compare( $values[ $orderby ][0], $values[ $orderby ][1], $order );
			if ( 0 === $result && 'teacher' === $orderby ) {
				$result = flzlib_ui_admin_compare( $left_teacher_first_name, $right_teacher_first_name, $order );
			}
			if ( 0 === $result ) {
				return flzlib_ui_admin_compare( $left->start, $right->start, 'asc' );
			}

			return $result;
		}
	);
	return $appointments;
}

/**
 * Sendet alle Buchungen und Termine als geschützten CSV-Direktdownload.
 */
function flzest_export_appointments_csv(): void
{
	flzest_assert_csv_export_request( 'flzest_export_appointments_csv' );

	try {
		$appointments = FlzestAppointment::get_all_by();
		flzlib_db_objects_send_csv_download(
			flzest_appointment_csv_header(),
			array_map(
				static fn( FlzestAppointment $appointment ): array => array(
					(string) ( $appointment->record_uuid ?? '' ),
					$appointment->teacher?->email,
					$appointment->start,
					$appointment->end,
					$appointment->parent?->gender,
					$appointment->parent?->name,
					$appointment->parent?->firstName,
					$appointment->parent?->email,
					$appointment->parent?->studentName,
					$appointment->parent?->studentClass,
					$appointment->parent ? 'yes' : '',
					$appointment->isConfirmed ? '1' : '0',
				),
				$appointments
			),
			'appointments.csv'
		);
	} catch ( Throwable $error ) {
		flzest_log_error( $error, 'Exportieren der Buchungen und Termine als CSV' );
		wp_die( esc_html__( 'Die Buchungs-CSV konnte nicht erstellt werden.', 'flz-elternsprechtag' ) );
	}
}

function flzest_empty_appointment( int $appointment_id ) {
	$appointment = FlzestAppointment::get_by_id( $appointment_id );
	if ( ! $appointment instanceof FlzestAppointment ) {
		throw new UnexpectedValueException( 'Der zu leerende Termin wurde nicht gefunden.' );
	}
	$appointment->parent = null;
	$appointment->isConfirmed = false;
	$appointment->confirmationToken=null;
	$appointment->confirmationExpiration=0;
	$appointment->confirmationWarningSentAt=0;
	$appointment->cancelToken=null;
	$appointment->save();
	if ( flzest_waitlist_enabled() && $appointment->getTeacher() instanceof FlzestTeacher ) {
		$promoted = flzest_promote_waitlist_for_teacher( (int) $appointment->getTeacher()->id );
		if ( $promoted instanceof FlzestAppointment ) {
			flzest_send_mails( $promoted );
		}
	}
	wp_admin_notice( esc_html__( 'Termin erfolgreich geleert!', 'flz-elternsprechtag' ), array( 'type' => 'success' ) );
}
