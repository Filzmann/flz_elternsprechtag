<?php

defined('ABSPATH') || exit;

$flzest_ui = flz_ui();
$flzest_selected_id = $flzest_selected->id ? (int) $flzest_selected->id : 0;
?>
<?php echo $flzest_ui->form_start(array('method' => 'post', 'nonce' => 'flzest_book_appointment', 'nonce_name' => 'flzest_nonce')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped das Formular. ?>
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- flz_ui renderer escaped das Select inklusive Attribute und Optionen.
	echo $flzest_ui->field(array(
		'type'        => 'select',
		'name'        => 'teacher',
		'id'          => 'teacher',
		'label'       => 'Lehrkraft',
		'value'       => (string) ($flzest_selected->teacher ? $flzest_selected->teacher->id : 0),
		'placeholder' => '--- bitte auswählen ---',
		'options'     => flzest_teacher_options($flzest_teachers),
		'attrs'       => array('data-flz-ui-submit-on-change' => '1'),
	));
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	?>

	<?php if ($flzest_selected->teacher) : ?>
		<?php echo flzest_render_step2($flzest_selected); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template escaped dynamische Texte. ?>
	<?php else : ?>
		<p>Wählen Sie eine Lehrkraft aus!</p>
	<?php endif; ?>

	<?php echo $flzest_ui->hidden('selected', $flzest_selected_id, array('id' => 'selected')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped das Hidden Field. ?>
<?php echo $flzest_ui->form_end(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped das Formularende. ?>
