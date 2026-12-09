<?php

defined('ABSPATH') || exit;

$flzest_ui = flz_ui();
?>
<div class="button-group">
	<h3>
		Mögliche Termine bei
		<?php echo esc_html($flzest_selected->teacher->get_gender_as_anrede() . ' ' . $flzest_selected->teacher->name); ?>
	</h3>
	<?php $flzest_teacher_registration_note = trim( (string) ( $flzest_selected->teacher->registration_note ?? '' ) ); ?>
	<?php if ( '' !== $flzest_teacher_registration_note ) : ?>
		<div class="flzest-teacher-registration-note">
			<?php echo wp_kses_post( wpautop( $flzest_teacher_registration_note ) ); ?>
		</div>
	<?php endif; ?>

	<?php if (empty($flzest_appointments)) : ?>
		<p>Leider sind alle Termine schon ausgebucht!</p>
	<?php else : ?>
		<?php foreach ($flzest_appointments as $flzest_appointment) : ?>
			<?php
			$flzest_time = wp_date('H:i', $flzest_appointment->start);
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- flz_ui renderer escaped den Button inklusive Label, Icon-Text und Attribute.
			echo $flzest_ui->button(array(
				'label'    => $flzest_time,
				'type'     => 'submit',
				'variant'  => 'secondary',
				'icon'     => 'clock',
				'icon_alt' => 'Termin um ' . $flzest_time . ' auswählen',
				'attrs'    => array(
					'name'  => 'appointment',
					'id'    => 'appointment-' . (int) $flzest_appointment->id,
					'value' => (string) $flzest_appointment->id,
				),
			));
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		<?php endforeach; ?>
	<?php endif; ?>
</div>

<?php if (!empty($flzest_selected->id)) : ?>
	<?php echo flzest_render_step3($flzest_selected); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template escaped dynamische Texte. ?>
<?php endif; ?>
