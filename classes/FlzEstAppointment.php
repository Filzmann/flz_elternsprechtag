<?php
// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

defined( 'ABSPATH' ) || exit;
use flzlib_db_objects\FlzlibDbObject;
use flzlib_db_objects\FlzlibDbObjectsException;

require_once( "FlzEstTeacher.php" );
require_once( "FlzEstEstParent.php" );
require_once dirname( __DIR__ ) . '/includes/time-slots.php';

class FlzEstAppointmentUnavailableException extends RuntimeException
{
}

class flzEstAppointment extends FlzlibDbObject
{
	public int|null $start;
	public int|null $end;
	public FlzEstTeacher|null $teacher;
	public FlzEstParent|null $parent = null;
	public bool $isConfirmed=false;
	public int|null $confirmationExpiration = 0;
	public string|null $confirmationToken=null   ;
	public string|null $cancelToken = null;
	public int $confirmationWarningSentAt = 0;
	public ?string $record_uuid;

	public function __construct(array $data=[])
	{
		parent::__construct(id:$data['id']??null);
		$this->record_uuid = $data['record_uuid'] ?? null;
		$this->start = $data['start']??null;
		$this->end = $data['end']??null;
		$this->teacher = $data['teacher'] ?? null;
		$this->parent = $data['parent'] ?? null;
		$this->isConfirmed=$data['isConfirmed'] ?? false;
		$this->confirmationExpiration=$data['confirmationExpiration'] ?? 0;
		$this->confirmationToken=$data['confirmationToken'] ?? null;
		$this->cancelToken=$data['cancelToken'] ?? null;
		$this->confirmationWarningSentAt=(int) ($data['confirmationWarningSentAt'] ?? 0);
	}

	public function getTeacher(): ?FlzEstTeacher {
		return $this->teacher;
	}

	public function setTeacher(FlzEstTeacher $teacher): void {
		$this->teacher=$teacher;
	}

	public function setParent(FlzEstParent|null $parent): void {
		$this->parent=$parent;
	}

	public function getParent(): ?FlzEstParent {
		return $this->parent;
	}

	protected static function get_table_schema(): string {
		return "(
            id INT(11) NOT NULL AUTO_INCREMENT,
            start INT(11) NOT NULL,
            end INT(11) NOT NULL,
            isConfirmed BOOL NOT NULL,
            confirmationExpiration INT(11) NOT NULL,
            confirmationToken VARCHAR(255) NULL,
            cancelToken VARCHAR(255) NULL,
				confirmationWarningSentAt INT(11) NOT NULL DEFAULT 0,
            teacher_id INT(11) NOT NULL,
            parent_id INT(11) NULL,
			record_uuid char(36) NULL,
			UNIQUE KEY record_uuid (record_uuid),
            PRIMARY KEY (id)
        )";
	}

	/**
	 * Retrieves an appointment object by teacher and start time.
	 *
	 * @param FlzEstTeacher $teacher The teacher object.
	 * @param string $start the start time as string in format "H:i".
	 *
	 * @return object|null The appointment object if found, null otherwise.
	 */
	public static function get_by_teacher_and_start( object|null $teacher,  string $start): object|null {
		if(!$teacher) return null;

		$date = FlzEstSetting::get_value_by_name( 'NextParentsDay' );
		try {
			$timestamp = flzest_local_appointment_timestamp(
				(string) $date,
				$start,
				function_exists( 'wp_timezone' ) ? wp_timezone() : null
			);
		} catch ( UnexpectedValueException $error ) {
			throw FlzlibDbObjectsException::invalid_model_state(
				static::class,
				'Datum und Startzeit konnten nicht in einen Zeitstempel umgewandelt werden.'
			);
		}

		return static::get_by_fields(
			[
				'start'      => (int) $timestamp,
				'teacher_id' => (int) $teacher->id,
			]
		);
	}

	/**
	 * Prepares the data for saving.
	 *
	 * This method returns an array with the data that needs to be stored or persisted.
	 *
	 * @return array The prepared data for saving.
	 */
	protected function prepareDataForSaving(): array {
		$this->record_uuid ??= wp_generate_uuid4();
		if ( $this->teacher === null || $this->teacher->id === null || $this->start === null || $this->end === null ) {
			throw FlzlibDbObjectsException::invalid_model_state(
				static::class,
				'Lehrkraft, Beginn und Ende müssen vor dem Speichern gesetzt sein.'
			);
		}
		return [
			'record_uuid' => $this->record_uuid,
			'start' => $this->start,
			'end' => $this->end,
			'teacher_id' => $this->teacher->id,
			'parent_id' => $this->parent?->id,
			'isConfirmed' => $this->isConfirmed,
			'confirmationExpiration' => $this->confirmationExpiration,
			'confirmationToken' => $this->confirmationToken,
			'cancelToken' => $this->cancelToken,
			'confirmationWarningSentAt' => $this->confirmationWarningSentAt,

		];
	}

	/**
	 * Belegt den Termin atomar, sofern er in der Datenbank weiterhin frei ist.
	 */
	public function claim_for_parent_if_available(): void {
		global $wpdb;

		if ( empty( $this->id ) || empty( $this->parent?->id ) ) {
			throw FlzlibDbObjectsException::invalid_model_state(
				static::class,
				'Termin und Elterndatensatz müssen vor der Reservierung gespeichert sein.'
			);
		}

		$table = esc_sql( static::table_name() );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Interner, vorbereiteter Datenbankzugriff; Tabellennamen validiert, Werte per prepare() gebunden.
			$result = $wpdb->update(
				$table,
				$this->prepareDataForSaving(),
				array(
					'id'        => $this->id,
					'parent_id' => null,
				)
			);
		} catch ( Throwable $error ) {
			throw FlzlibDbObjectsException::operation(
				'Atomares Reservieren eines Elternsprechtagstermins',
				$table,
				$error
			);
		}

		if ( false === $result ) {
			throw FlzlibDbObjectsException::database(
				'Atomares Reservieren eines Elternsprechtagstermins',
				$table,
				(string) $wpdb->last_error
			);
		}
		if ( 0 === $result ) {
			throw new FlzEstAppointmentUnavailableException( 'Der Termin ist nicht mehr frei.' );
		}
		if ( 1 !== $result ) {
			throw FlzlibDbObjectsException::invalid_model_state(
				static::class,
				'Die Reservierung hat unerwartet mehr als einen Termin verändert.'
			);
		}
	}

	/**
	 * Sperrt diesen Termin bis zum Ende der laufenden Datenbanktransaktion.
	 */
	public function lock_for_update(): void {
		global $wpdb;

		if ( empty( $this->id ) ) {
			throw FlzlibDbObjectsException::invalid_model_state(
				static::class,
				'Ein ungespeicherter Termin kann nicht gesperrt werden.'
			);
		}

		$table = esc_sql( static::table_name() );
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tabellenname stammt ausschließlich aus dem intern validierten Modellvertrag.
			$query = $wpdb->prepare( "SELECT id FROM $table WHERE id = %d FOR UPDATE", $this->id );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- Query wurde unmittelbar zuvor mit fester interner Tabelle vorbereitet.
			$locked_id = $wpdb->get_var( $query );
		} catch ( Throwable $error ) {
			throw FlzlibDbObjectsException::operation(
				'Sperren eines Elternsprechtagstermins für den CSV-Import',
				$table,
				$error
			);
		}

		if ( (int) $locked_id !== $this->id ) {
			throw FlzlibDbObjectsException::invalid_model_state(
				static::class,
				'Der zu importierende Termin existiert nicht mehr.'
			);
		}
	}

	public static function get_by_id_for_update(int $id): ?self {
		$sql = 'SELECT * FROM ' . static::table_name() . ' WHERE id = %d FOR UPDATE';
		$models = static::query_models($sql, array($id), 'Sperren eines Elternsprechtagstermins');

		return $models[0] ?? null;
	}

	public function errors(): array {
		$errors=[];
		if(empty($this->start)) $errors[] = 'NO_START';
		if(empty($this->end)) $errors[] = 'NO_END';
		if(empty($this->teacher)) $errors[]='NO_TEACHER';
		else $errors = array_merge($errors, $this->getTeacher()->errors());
		if(!$this->parent or empty($this->parent)) $errors[]='NO_PARENT';
		else $errors = array_merge($errors, $this->getParent()->errors());
		return $errors;
	}

	public function activate($token): string
	{
		if ( $this->activate_if_valid( $token ) ) {
			return flzlib_ui()->notice( 'Der Termin wurde bestätigt. Sie können das Fenster jetzt schließen!', 'success' );
		}

		return flzlib_ui()->notice( 'Fehler bei der Bestätigung. Bitte Link nochmal testen oder Termin erneut registrieren.', 'error' );
	}

	public function activate_if_valid( $token ): bool
	{
		if ( ! $this->can_activate( $token ) ) {
			return false;
		}

		$this->isConfirmed = true;
		$this->confirmationToken = null;
		$this->confirmationExpiration = 0;
		$this->confirmationWarningSentAt = 0;
		$this->save();

		return true;
	}

	/**
	 * Bestätigt eine bestehende, noch unbestätigte Buchung durch die Verwaltung.
	 *
	 * @return bool Ob sich der Termin dadurch geändert hat.
	 */
	public function confirm_manually(): bool
	{
		if ( ! $this->parent instanceof FlzEstParent || $this->isConfirmed ) {
			return false;
		}

		$this->isConfirmed = true;
		$this->confirmationToken = null;
		$this->confirmationExpiration = 0;
		$this->confirmationWarningSentAt = 0;
		$this->save();

		return true;
	}

	/**
	 * Gibt eine noch unbestätigte Buchung frei und liefert ihren bisherigen Elterndatensatz.
	 *
	 * Der aufrufende Dienst entfernt den Elterndatensatz anschließend nur, wenn keine
	 * weitere Buchung mehr auf ihn verweist.
	 *
	 * @return FlzEstParent|null Der gegebenenfalls nicht mehr referenzierte Elterndatensatz.
	 */
	public function delete_unconfirmed_booking(): ?FlzEstParent
	{
		if ( ! $this->parent instanceof FlzEstParent || $this->isConfirmed ) {
			return null;
		}

		$parent = $this->parent;
		$this->parent = null;
		$this->isConfirmed = false;
		$this->confirmationToken = null;
		$this->confirmationExpiration = 0;
		$this->confirmationWarningSentAt = 0;
		$this->save();

		return $parent;
	}

	/** Markiert die einmalige Vorwarnung für die automatische Freigabe. */
	public function mark_confirmation_warning_sent( int $timestamp ): void
	{
		$this->confirmationWarningSentAt = max( 1, $timestamp );
		$this->save();
	}

	public function issue_cancel_token(): string {
		$this->cancelToken = wp_generate_password( 48, false, false );

		return $this->cancelToken;
	}

	public function can_cancel( string $token ): bool {
		return $this->parent instanceof FlzEstParent
			&& null !== $this->cancelToken
			&& '' !== $token
			&& hash_equals( $this->cancelToken, $token );
	}

	/**
	 * Gibt den Termin frei. Muss innerhalb einer Transaktion mit Zeilensperre aufgerufen werden.
	 */
	public function cancel_booking(): void {
		$this->parent = null;
		$this->isConfirmed = false;
		$this->confirmationToken = null;
		$this->confirmationExpiration = 0;
		$this->confirmationWarningSentAt = 0;
		$this->cancelToken = null;
	}

	public function can_activate( $token ): bool
	{
		return is_string( $token )
			&& $this->confirmationToken !== null
			&& $this->confirmationExpiration !== null
			&& $this->confirmationExpiration >= time()
			&& hash_equals( $this->confirmationToken, $token );
	}

}
