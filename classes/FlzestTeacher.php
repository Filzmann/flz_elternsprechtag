<?php

// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

defined( 'ABSPATH' ) || exit;
class FlzestTeacher extends FlzlibPerson
{
	public ?string $registration_note;
	public ?string $record_uuid;

	public function __construct(array $data = []) {
		parent::__construct($data);
		$this->registration_note = isset( $data['registration_note'] ) ? (string) $data['registration_note'] : null;
		$this->record_uuid = $data['record_uuid'] ?? null;
	}

	protected static function get_table_schema(): string {
		return "(
            id INT(11) NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL,
            firstName VARCHAR(255) NOT NULL,
            gender CHAR NOT NULL,
            email VARCHAR(255) NOT NULL,
            registration_note longtext NULL,
			record_uuid char(36) NULL,
			UNIQUE KEY record_uuid (record_uuid),
            PRIMARY KEY (id))";
	}

	public function errors(): array {
		return [];
	}

	protected function prepareDataForSaving(): array {
		$this->record_uuid ??= wp_generate_uuid4();
		return [
			'record_uuid' => $this->record_uuid,
			'name' => sanitize_text_field($this->name),
			'firstName' => sanitize_text_field($this->firstName),
			'gender' => sanitize_text_field($this->gender),
			'email' => sanitize_email($this->email),
			'registration_note' => wp_kses_post( (string) $this->registration_note ),
		];
	}
	public function createTeachersAppointments($slots=array()): void {
		$slots=empty($slots)?
			(
				function_exists( "flzest_get_appointments_slots" ) ?
					flzest_get_appointments_slots()
					: $slots
			):$slots;
		foreach ( $slots as $slot ) {
			$data = [
				'start' => $slot['start'],
				'end' => $slot['end'],
				'teacher' => $this,
				'parent' => null
			];
			$appointment = new FlzestAppointment( $data );
			$appointment->save();
		}
	}
	protected static function afterInsert(): void {
		$teachersId = static::last_insert_id();
		$teacher=FlzestTeacher::get_by_id($teachersId);
		if ( ! $teacher instanceof FlzestTeacher ) {
			throw flzlib_db_objects\FlzlibDbObjectsException::invalid_model_state(
				static::class,
				'Die neu eingefügte Lehrkraft mit ID ' . $teachersId . ' konnte nicht erneut geladen werden.'
			);
		}
		$teacher->createTeachersAppointments();
	}
}
