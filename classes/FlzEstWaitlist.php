<?php

defined( 'ABSPATH' ) || exit;

use flzlib_db_objects\FlzlibDbObject;
use flzlib_db_objects\FlzlibDbObjectsException;

/**
 * Wartelisteneintrag: ein Elterndatensatz wartet auf einen freien Termin einer Lehrkraft.
 */
class FlzEstWaitlist extends FlzlibDbObject
{
	public int|null $teacher_id;
	public int|null $parent_id;
	public ?string $record_uuid;

	public function __construct( array $data = [] ) {
		parent::__construct( id: $data['id'] ?? null );
		$this->teacher_id  = isset( $data['teacher_id'] ) ? (int) $data['teacher_id'] : null;
		$this->parent_id   = isset( $data['parent_id'] ) ? (int) $data['parent_id'] : null;
		$this->record_uuid = $data['record_uuid'] ?? null;
	}

	protected static function get_table_schema(): string {
		return "(
			id INT(11) NOT NULL AUTO_INCREMENT,
			teacher_id INT(11) NOT NULL,
			parent_id INT(11) NOT NULL,
			record_uuid char(36) NULL,
			UNIQUE KEY record_uuid (record_uuid),
			UNIQUE KEY teacher_parent (teacher_id, parent_id),
			PRIMARY KEY (id)
		)";
	}

	protected function prepareDataForSaving(): array {
		$this->record_uuid ??= wp_generate_uuid4();
		if ( null === $this->teacher_id || null === $this->parent_id ) {
			throw FlzlibDbObjectsException::invalid_model_state(
				static::class,
				'Lehrkraft und Elterndatensatz müssen vor dem Speichern gesetzt sein.'
			);
		}

		return [
			'teacher_id'  => $this->teacher_id,
			'parent_id'   => $this->parent_id,
			'record_uuid' => $this->record_uuid,
		];
	}

	/**
	 * @return bool true bei Neuanlage, false wenn der Eintrag bereits existiert.
	 */
	public static function add( int $teacher_id, int $parent_id ): bool {
		if ( null !== static::get_by_fields( array( 'teacher_id' => $teacher_id, 'parent_id' => $parent_id ) ) ) {
			return false;
		}
		$entry = new static( array( 'teacher_id' => $teacher_id, 'parent_id' => $parent_id ) );
		$entry->save();

		return true;
	}

	public static function first_for_teacher( int $teacher_id ): ?self {
		$rows = static::get_all_by( array( 'teacher_id' => $teacher_id ), 'id', 'ASC', 1 );

		return $rows[0] ?? null;
	}
}
