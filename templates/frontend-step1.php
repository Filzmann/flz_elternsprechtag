<?php

defined('ABSPATH') || exit;

$flzest_ui = flzlib_ui();
$flzest_selected_id = $flzest_selected->id ? (int) $flzest_selected->id : 0;
?>
<?php echo wp_kses($flzest_ui->form_start(array('method' => 'post', 'nonce' => 'flzest_book_appointment', 'nonce_name' => 'flzest_nonce')), flzlib_ui_components_kses_allowed_html()) ?>
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- flzlib_ui renderer escaped das Select inklusive Attribute und Optionen.
	echo wp_kses($flzest_ui->field(array(
		'type'        => 'select',
		'name'        => 'teacher',
		'id'          => 'teacher',
		'label'       => 'Lehrkraft',
		'value'       => (string) ($flzest_selected->teacher ? $flzest_selected->teacher->id : 0),
		'placeholder' => '--- bitte auswählen ---',
		'options'     => flzest_teacher_options($flzest_teachers),
		'attrs'       => array('data-flz-ui-submit-on-change' => '1'),
	)), flzlib_ui_components_kses_allowed_html());
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	?>

	<?php if ($flzest_selected->teacher) : ?>
		<?php echo wp_kses(flzest_render_step2($flzest_selected), flzlib_ui_components_kses_allowed_html()) ?>
	<?php else : ?>
		<p>Wählen Sie eine Lehrkraft aus!</p>
	<?php endif; ?>

	<?php echo wp_kses($flzest_ui->hidden('selected', $flzest_selected_id, array('id' => 'selected')), flzlib_ui_components_kses_allowed_html()) ?>
<?php echo wp_kses($flzest_ui->form_end(), flzlib_ui_components_kses_allowed_html()) ?>
