<?php

defined( 'ABSPATH' ) || exit;
use flzlib_db_objects\FlzlibDbObject;

class FlzEstSetting extends FlzlibDbObject {

	public string $name;
	public string $value;

	public function __construct(array $data ) {
		parent::__construct($data['id']??null);
		$this->name  = $data['name'];
		$this->value = $data['value'];
	}

	protected static function get_table_schema(): string {
		return "(id INT(11) NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL,
            value LONGTEXT NOT NULL,
            PRIMARY KEY (id))";
	}

	protected static function afterCreate(): void {
		static::ensure_defaults();
	}

	/** @return array<string,string> */
	public static function default_values(): array {
		$mail_from = sanitize_email((string) get_option('admin_email'));
		$defaults = array(
			'SlotLength' => '20',
			'NextParentsDay' => '17.11.23',
			'ParentsDayBegin' => '16:00',
			'ParentsDayEnd' => '20:00',
			'TestMode' => '1',
			'MailFrom' => is_email($mail_from) ? $mail_from : 'wordpress@example.invalid',
			'BookingConfirmationNotice' => flzest_booking_confirmation_notice_default(),
			'ActivationConfirmationMessage' => flzest_activation_confirmation_message_default(),
			'ActivationRedirectTarget' => 'form',
			'UnconfirmedBookingReleaseEnabled' => '0',
			'UnconfirmedBookingReleaseHours' => '48',
			'UnconfirmedBookingWarningHours' => '24',
			'WaitlistEnabled' => '0',
		);

		return array_merge( $defaults, flzest_mail_template_defaults() );
	}

	public static function ensure_defaults(): void {
		$defaults = static::default_values();
		flzlib_db_objects\FlzlibDbTransaction::run(
			static function () use ( $defaults ): void {
				foreach ( $defaults as $name => $value ) {
					if ( static::get_by_fields( array( 'name' => $name ) ) === null ) {
						( new FlzEstSetting( array( 'name' => $name, 'value' => $value ) ) )->save();
					}
				}
			},
			'Anlegen fehlender Elternsprechtags-Standardeinstellungen'
		);
	}
	public static function get_value_by_name( string $name ): string {
		$setting = static::get_by_fields( [ 'name' => sanitize_text_field( $name ) ] );

		return $setting === null ? '' : (string) $setting->value;
	}

	protected function prepareDataForSaving(): array {
		return [
			'name' => $this->name,
			'value' => $this->value,
		];
	}
}
