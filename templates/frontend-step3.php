<?php

defined('ABSPATH') || exit;

$flzest_ui = flzlib_ui();
$flzest_parent = $flzest_selected->parent ?? null;
$flzest_gender_options = array(
	''  => 'keine Angabe/divers',
	'f' => 'Frau',
	'm' => 'Herr',
);
$flzest_booking_confirmation_notice = trim( FlzEstSetting::get_value_by_name( 'BookingConfirmationNotice' ) );
if ( '' === $flzest_booking_confirmation_notice ) {
	$flzest_booking_confirmation_notice = flzest_booking_confirmation_notice_default();
}
?>
<?php echo wp_kses($flzest_ui->notice( wpautop( $flzest_booking_confirmation_notice ), 'info' ), flzlib_ui_components_kses_allowed_html()) ?>
<p>
	Für Ihren Termin am <?php echo esc_html(wp_date('d.m.y', $flzest_selected->start)) ?>
	um <?php echo esc_html(wp_date('H:i', $flzest_selected->start)) ?>
	bei <?php echo esc_html($flzest_selected->teacher->get_gender_as_anrede() . ' ' . $flzest_selected->teacher->name) ?>
	benötigen wir noch folgende Daten von Ihnen:
</p>

<div class="form-wrap">
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- flzlib_ui renderer escaped das Select inklusive Attribute und Optionen.
	echo wp_kses($flzest_ui->field(array(
		'type'    => 'select',
		'name'    => 'parent[gender]',
		'id'      => 'parent_gender',
		'label'   => 'Anrede',
		'value'   => (string) ($flzest_parent->gender ?? ''),
		'options' => $flzest_gender_options,
	)), flzlib_ui_components_kses_allowed_html());
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	?>

	<?php if (in_array('NO_NAME', $flzest_errors, true)) : ?>
		<?php echo wp_kses($flzest_ui->notice('Bitte geben Sie Ihren Namen ein', 'error'), flzlib_ui_components_kses_allowed_html()) ?>
	<?php endif; ?>
	<?php echo wp_kses($flzest_ui->input('text', array('name' => 'parent[name]', 'id' => 'parent_name', 'label' => 'Name', 'value' => (string) ($flzest_parent->name ?? ''))), flzlib_ui_components_kses_allowed_html()) ?>

	<?php if (in_array('NO_FIRST_NAME', $flzest_errors, true)) : ?>
		<?php echo wp_kses($flzest_ui->notice('Bitte geben Sie Ihren Vornamen ein', 'error'), flzlib_ui_components_kses_allowed_html()) ?>
	<?php endif; ?>
	<?php echo wp_kses($flzest_ui->input('text', array('name' => 'parent[firstName]', 'id' => 'parent_firstName', 'label' => 'Vorname', 'value' => (string) ($flzest_parent->firstName ?? ''))), flzlib_ui_components_kses_allowed_html()) ?>

	<?php if (in_array('NO_EMAIL', $flzest_errors, true)) : ?>
		<?php echo wp_kses($flzest_ui->notice('Bitte geben Sie Ihre E-Mail ein', 'error'), flzlib_ui_components_kses_allowed_html()) ?>
	<?php endif; ?>
	<?php echo wp_kses($flzest_ui->input('email', array('name' => 'parent[email]', 'id' => 'parent_email', 'label' => 'Email', 'value' => (string) ($flzest_parent->email ?? ''))), flzlib_ui_components_kses_allowed_html()) ?>

	<?php if (in_array('NO_STUDENTS_NAME', $flzest_errors, true)) : ?>
		<?php echo wp_kses($flzest_ui->notice('Bitte geben Sie den Namen des Kindes ein', 'error'), flzlib_ui_components_kses_allowed_html()) ?>
	<?php endif; ?>
	<?php echo wp_kses($flzest_ui->input('text', array('name' => 'parent[studentName]', 'id' => 'parent_studentName', 'label' => 'Name Schüler*in', 'value' => (string) ($flzest_parent->studentName ?? ''))), flzlib_ui_components_kses_allowed_html()) ?>

	<?php if (in_array('NO_STUDENTS_CLASS', $flzest_errors, true)) : ?>
		<?php echo wp_kses($flzest_ui->notice('Bitte geben Sie die Klasse ihres Kindes ein', 'error'), flzlib_ui_components_kses_allowed_html()) ?>
	<?php endif; ?>
	<?php echo wp_kses($flzest_ui->input('text', array('name' => 'parent[studentClass]', 'id' => 'parent_studentClass', 'label' => 'Klasse Schüler*in', 'value' => (string) ($flzest_parent->studentClass ?? ''))), flzlib_ui_components_kses_allowed_html()) ?>

	<?php if (in_array('NO_GDPR', $flzest_errors, true)) : ?>
		<?php echo wp_kses($flzest_ui->notice('Bitte bestätigen Sie die Datenschutzerklärung.', 'error'), flzlib_ui_components_kses_allowed_html()) ?>
	<?php endif; ?>
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- flzlib_ui renderer escaped die Checkbox inklusive Label und Attribute.
	echo wp_kses($flzest_ui->field(array(
		'type'    => 'checkbox',
		'name'    => 'parent[gdprChecked]',
		'checkbox_value' => 'yes',
		'id'      => 'parent_gdprChecked',
		'label'   => 'Ich habe die Datenschutzerklärung (einschließlich der angegebenen Löschfristen) zur Kenntnis genommen.',
		'checked' => $flzest_parent && in_array($flzest_parent->gdprChecked, array('1', 'on', 'yes'), true),
	)), flzlib_ui_components_kses_allowed_html());
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	?>

	<p>
		Ich stimme zu, dass meine Angaben und Daten zur Beantwortung meiner Anfrage elektronisch gespeichert werden.
		<?php echo esc_html__( 'Die Einwilligung kann jederzeit über die Kontaktangaben in der Datenschutzerklärung dieser Website widerrufen werden.', 'flz-elternsprechtag' ) ?>
		Von einer Übersendung sensibler Daten (zum Beispiel Gesundheitsdaten) bitten wir abzusehen.
	</p>
</div>

<?php
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- flzlib_ui renderer escaped den Button inklusive Label, Icon-Text und Attribute.
echo wp_kses($flzest_ui->button(array(
	'label'    => 'Termin verbindlich buchen',
	'type'     => 'submit',
	'variant'  => 'primary',
	'icon'     => 'check',
	'icon_alt' => 'Termin verbindlich buchen',
	'attrs'    => array(
		'name' => 'save',
		'id'   => 'save',
	),
)), flzlib_ui_components_kses_allowed_html());
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
?>
