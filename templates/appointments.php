<?php
defined( 'ABSPATH' ) || exit;
$flzest_ui = flz_ui();
$flzest_parent_gender_options = array(
	'm' => 'Herr',
	'f' => 'Frau',
	''  => 'keine Angabe',
);

$flzest_appointment_sort_link = static function ( string $label, string $sort ) use ( $flzest_ui, $appointment_orderby, $appointment_order, $appointment_base_args ): string {
	return $flzest_ui->admin_table_sort_link(
		array(
			'label'         => $label,
			'sort'          => $sort,
			'current_sort'  => $appointment_orderby,
			'current_order' => $appointment_order,
			'url_args'      => $appointment_base_args,
		)
	);
};

$flzest_appointment_row = static function ( FlzEstAppointment $appointment, int $row_index ) use ( $flzest_ui, $flzest_parent_gender_options ): string {
	$teacher_label = $appointment->teacher
		? trim( $appointment->teacher->get_gender_as_anrede() . ' ' . $appointment->teacher->name )
		: '';
	$parent = $appointment->parent ?? null;
	$parent_summary = $parent
		? trim( (string) $parent->name . ', ' . (string) $parent->firstName . ' (' . (string) $parent->studentName . ' - ' . (string) $parent->studentClass . ')' )
		: 'Freier Slot';
	if ( $parent ) {
		$parent_summary .= $appointment->isConfirmed ? ' – bestätigt' : ' – nicht bestätigt';
	}
	$clear_action = '';
	$confirmation_action = '';
	$bulk_selection = '';
	if ( $parent && ! $appointment->isConfirmed ) {
		$selection_id = 'flzest-appointment-select-' . (int) $appointment->id;
		$bulk_selection = '<label class="flzest-appointment-bulk-select" for="' . esc_attr( $selection_id ) . '">'
			. '<input id="' . esc_attr( $selection_id ) . '" type="checkbox" name="appointment_bulk_ids[]" value="' . esc_attr( (string) $appointment->id ) . '" form="flzest-appointment-bulk-form" /> '
			. esc_html__( 'Markieren', 'flz_elternsprechtag' )
			. '</label>';
		$confirmation_action = $flzest_ui->action_form_button(
			array(
				'preset' => 'save',
				'label'  => 'Buchung bestätigen',
				'button' => array(
					'type'       => 'submit',
					'icon'       => '',
					'hide_label' => false,
					'confirm'    => 'Diese Buchung als telefonisch bestätigt markieren?',
				),
				'method' => 'post',
				'nonce'  => 'flzest_admin_action',
				'hidden' => array( 'appointment_confirm[id]' => $appointment->id ),
			)
		);
	}

	$clear_action .= $flzest_ui->action_form_button(
		array(
			'preset' => 'clear',
			'label'  => 'Termin leeren',
			'button' => array(
				'type'       => 'submit',
				'icon'       => '',
				'hide_label' => false,
			),
			'method' => 'post',
			'nonce'  => 'flzest_admin_action',
			'hidden' => array( 'appointment_empty[id]' => $appointment->id ),
		)
	);

	return $flzest_ui->editable_row(
		array(
			'id'    => 'flzest-appointment-' . (int) $appointment->id,
			'class' => 0 === $row_index % 2 ? 'alternate' : '',
			'attrs' => array(
				'data-flzest-appointment-row' => true,
				'data-flzest-teacher'         => $teacher_label,
			),
			'form'  => array(
				'method' => 'post',
				'nonce'  => 'flzest_admin_action',
				'hidden' => array( 'id' => $appointment->id ),
			),
			'cells' => array(
				array( 'view' => wp_date( 'H:i', $appointment->start ) ),
				array( 'view' => wp_date( 'H:i', $appointment->end ) ),
				array(
					'view'  => $teacher_label,
					'attrs' => array( 'class' => 'lehrkraft' ),
				),
				array( 'view' => $parent_summary ),
			),
			'details' => array(
				'label'  => 'Buchung bearbeiten',
				'fields' => array(
					array(
						'type'    => 'select',
						'name'    => 'parent[gender]',
						'label'   => 'Anrede',
						'value'   => $parent->gender ?? '',
						'options' => $flzest_parent_gender_options,
					),
					array(
						'type'  => 'text',
						'name'  => 'parent[name]',
						'label' => 'Name',
						'value' => $parent->name ?? '',
					),
					array(
						'type'  => 'text',
						'name'  => 'parent[firstName]',
						'label' => 'Vorname',
						'value' => $parent->firstName ?? '',
					),
					array(
						'type'         => 'email',
						'name'         => 'parent[email]',
						'label'        => 'E-Mail',
						'value'        => $parent->email ?? '',
						'autocomplete' => 'email',
					),
					array(
						'type'  => 'text',
						'name'  => 'parent[studentName]',
						'label' => 'Name Schüler*in',
						'value' => $parent->studentName ?? '',
					),
					array(
						'type'  => 'text',
						'name'  => 'parent[studentClass]',
						'label' => 'Klasse Schüler*in',
						'value' => $parent->studentClass ?? '',
					),
				),
			),
			'edit'  => array( 'label' => 'Termin bearbeiten', 'hide_label' => true ),
			'save'  => array(
				'label' => 'Buchung speichern',
				'hide_label' => true,
				'attrs' => array( 'name' => 'submit' ),
			),
				'extra_actions' => $bulk_selection . $confirmation_action . $clear_action,
		)
	);
};
?>

<div class="wrap">
	<h1>Elternsprechtag</h1>
	<?php if ( ! empty( $appointment_csv_notice ) ) : ?>
		<?php echo $flzest_ui->notice( $appointment_csv_notice['message'], $appointment_csv_notice['type'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Notice. ?>
	<?php endif; ?>
		<?php if ( ! empty( $appointment_bulk_notice ) ) : ?>
			<?php echo $flzest_ui->notice( $appointment_bulk_notice['message'], $appointment_bulk_notice['type'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Notice. ?>
		<?php endif; ?>
	<?php if ( $appointment_csv_stage_ready ) : ?>
		<?php echo $flzest_ui->form_start( array( 'method' => 'post', 'nonce' => 'flzest_admin_action', 'hidden' => array( 'confirm_csv_import' => '1' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped das Formular. ?>
			<?php echo $flzest_ui->button_save( array( 'label' => 'Geprüfte Termin-CSV jetzt importieren', 'hide_label' => false, 'confirm' => 'Die geprüfte Termin-CSV jetzt importieren? Die Daten werden danach aus der Zwischenablage gelöscht.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Komponente. ?>
		<?php echo $flzest_ui->form_end(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped das Formular. ?>
	<?php endif; ?>
	<div>
		<h2>Neuen Elternsprechtag vorbereiten</h2>
		<?php
		$next_date = FlzEstSetting::get_value_by_name( 'NextParentsDay' );
		if ( ! flzest_is_future_parents_day( $next_date ) ) {
			echo 'Zur Vorbereitung des nächsten Elternsprechtages definieren Sie bitte im <a href="?page=flzest_settings">Einstellungsbereich</a> ein Datum in der Zukunft!';
		} else {
			?>
			<p>
				Der nächste Elternsprechtag findet am <?php echo esc_html( flz_ui_format_date( FlzEstSetting::get_value_by_name( 'NextParentsDay' ), FlzEstSetting::get_value_by_name( 'NextParentsDay' ) ) ); ?>
				von <?php echo esc_html( FlzEstSetting::get_value_by_name( 'ParentsDayBegin' ) ); ?> Uhr
				bis <?php echo esc_html( FlzEstSetting::get_value_by_name( 'ParentsDayEnd' ) ); ?> Uhr statt.
			</p>
			<p>
				Bitte überprüfen Sie diese Einstellungen im Bereich <a href="?page=flzest_settings">"Einstellungen"</a> und passen Sie diese ggf. an bevor Sie mit dem nächsten Schritt fortfahren.<br/>
				Des Weiteren sollte die Liste der <a href="?page=flzest_teachers">Lehrer:innen</a> auf Vollständigkeit überprüft werden.
			</p>
			<?php echo $flzest_ui->form_start( array( 'method' => 'post', 'nonce' => 'flzest_admin_action' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped das Formular. ?>
				<?php echo $flzest_ui->button_reset( array( 'label' => 'Neuen Elternsprechtag vorbereiten', 'confirm' => 'Achtung! Sie sind dabei, alle Buchungen zurückzusetzen. Ist das erwünscht?', 'attrs' => array( 'name' => 'newEST', 'id' => 'newEST' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Komponente. ?>
			<?php echo $flzest_ui->form_end(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped das Formularende. ?>
				<?php echo $flzest_ui->form_start( array( 'method' => 'post', 'nonce' => 'flzest_admin_action', 'attrs' => array( 'id' => 'flzest-appointment-bulk-form' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped das Formular. ?>
					<p>
						<?php echo $flzest_ui->button_save( array( 'label' => 'Markierte Buchungen bestätigen', 'type' => 'submit', 'hide_label' => false, 'confirm' => 'Alle markierten unbestätigten Buchungen jetzt bestätigen?', 'attrs' => array( 'name' => 'appointment_bulk_action', 'value' => 'confirm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Komponente. ?>
						<?php echo $flzest_ui->button_delete( array( 'label' => 'Markierte Buchungen löschen', 'type' => 'submit', 'hide_label' => false, 'confirm' => 'Alle markierten unbestätigten Buchungen löschen? Die Termine werden wieder freigegeben.', 'attrs' => array( 'name' => 'appointment_bulk_action', 'value' => 'delete' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Komponente. ?>
					</p>
				<?php echo $flzest_ui->form_end(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped das Formularende. ?>
			<table id="appointmentTable" class="widefat striped flz-ui-admin-table flz-ui-admin-table--compact">
				<thead>
					<tr>
						<th><?php echo $flzest_appointment_sort_link( 'Beginn', 'start' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped den Sortierlink. ?></th>
						<th><?php echo $flzest_appointment_sort_link( 'Ende', 'end' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped den Sortierlink. ?></th>
						<th>
							<div class="flz-ui-table-head">
								<?php echo $flzest_appointment_sort_link( 'Lehrkraft', 'teacher' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped den Sortierlink. ?>
								<form method="get" class="flz-ui-table-filter-form">
									<input type="hidden" name="page" value="flzest_appointments" />
									<input type="hidden" name="orderby" value="<?php echo esc_attr( $appointment_orderby ); ?>" />
									<input type="hidden" name="order" value="<?php echo esc_attr( $appointment_order ); ?>" />
									<?php if ( 'all' !== $appointment_booking_filter ) : ?>
										<input type="hidden" name="booking_filter" value="<?php echo esc_attr( $appointment_booking_filter ); ?>" />
									<?php endif; ?>
									<?php if ( 'all' !== $appointment_confirmation_filter ) : ?>
										<input type="hidden" name="confirmation_filter" value="<?php echo esc_attr( $appointment_confirmation_filter ); ?>" />
									<?php endif; ?>
									<?php echo $flzest_ui->input( 'text', array( 'name' => 'table_search', 'id' => 'flzest-table-search', 'label' => 'Termintabelle filtern', 'value' => $appointment_table_search, 'placeholder' => 'Alle Spalten durchsuchen' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Komponente. ?>
									<?php echo $flzest_ui->button_filter( array( 'label' => 'Tabelle filtern' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Komponente. ?>
								</form>
							</div>
						</th>
						<th>
							<div class="flz-ui-table-head">
								<?php echo $flzest_appointment_sort_link( 'Elternteil', 'parent' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped den Sortierlink. ?>
								<form method="get" class="flz-ui-table-filter-form">
									<input type="hidden" name="page" value="flzest_appointments" />
									<input type="hidden" name="orderby" value="<?php echo esc_attr( $appointment_orderby ); ?>" />
									<input type="hidden" name="order" value="<?php echo esc_attr( $appointment_order ); ?>" />
									<?php if ( '' !== $appointment_table_search ) : ?>
										<input type="hidden" name="table_search" value="<?php echo esc_attr( $appointment_table_search ); ?>" />
									<?php endif; ?>
									<?php echo $flzest_ui->field( array( 'type' => 'select', 'name' => 'booking_filter', 'label' => 'Belegung filtern', 'value' => $appointment_booking_filter, 'options' => array( 'all' => 'alle', 'booked' => 'belegt', 'free' => 'frei' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Komponente. ?>
									<?php echo $flzest_ui->field( array( 'type' => 'select', 'name' => 'confirmation_filter', 'label' => 'Bestätigung filtern', 'value' => $appointment_confirmation_filter, 'options' => array( 'all' => 'alle', 'confirmed' => 'bestätigt', 'unconfirmed' => 'nicht bestätigt' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Komponente. ?>
									<?php echo $flzest_ui->button_filter( array( 'label' => 'Terminstatus filtern' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Komponente. ?>
								</form>
							</div>
						</th>
						<th>Aktionen</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $appointments as $row_index => $appointment ) : ?>
						<?php echo $flzest_appointment_row( $appointment, $row_index ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Tabellenzeile. ?>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( '' !== $appointment_table_search || 'all' !== $appointment_booking_filter || 'all' !== $appointment_confirmation_filter ) : ?>
				<p>
					<?php echo $flzest_ui->button( array( 'href' => admin_url( 'admin.php?page=flzest_appointments' ), 'label' => 'Filter zurücksetzen', 'variant' => 'secondary' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die Komponente. ?>
				</p>
			<?php endif; ?>
			<?php
		}
		?>
	</div>
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped die CSV-Komponente inklusive URL, Labels und Formularfeldern.
	echo $flzest_ui->csv_panel( array( 'title' => 'Buchungen und Termine CSV', 'description' => 'Vollständiger Snapshot aller freien und belegten Termine. Die Datei wird zunächst geprüft und anschließend mit einem separaten Bestätigungsschritt importiert. Die geprüften Daten werden nach 15 Minuten automatisch verworfen.', 'format' => 'Datensatz-ID; teacher_email; start_timestamp; end_timestamp; parent_*; student_*; gdpr_checked; confirmed', 'format_description' => '<strong>Datensatz-ID</strong>: dauerhafte Kennung, bitte unverändert lassen. <strong>teacher_email</strong>: Lehrkraft. <strong>start_timestamp / end_timestamp</strong>: Unix-Zeitstempel. <strong>parent_* / student_*</strong>: Angaben zur buchenden Person bzw. zum Kind. <strong>gdpr_checked</strong>: yes; <strong>confirmed</strong>: 1 = ja, 0 = nein.', 'export' => array( 'href' => $appointment_csv_export_url, 'label' => 'Buchungen-CSV herunterladen' ), 'upload' => array( 'nonce' => 'flzest_admin_action', 'file_name' => 'appointments-csv', 'file_id' => 'appointments-csv', 'button_label' => 'Termin-CSV prüfen', 'button' => array( 'hide_label' => false ), 'submit_name' => 'submit_csv' ) ) );
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	?>
</div>
