<?php

defined( 'ABSPATH' ) || exit;

$flzest_ui = flz_ui();
?>
<div class="flzest-activation-confirmation">
	<?php if ( $flzest_activation_success ) : ?>
		<h2><?php esc_html_e( 'Aktivierung erledigt', 'flz-elternsprechtag' ); ?></h2>
		<?php echo wp_kses_post( wpautop( $flzest_activation_message ) ); ?>
		<?php echo $flzest_ui->button( array( 'href' => $flzest_redirect_url, 'label' => $flzest_redirect_label, 'variant' => 'primary' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- UI-Komponente escaped URL und Label. ?>
	<?php else : ?>
		<?php echo $flzest_ui->notice( __( 'Der Bestätigungslink ist ungültig oder abgelaufen. Bitte registrieren Sie den Termin erneut.', 'flz-elternsprechtag' ), 'error' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- UI-Komponente escaped die Meldung. ?>
	<?php endif; ?>
</div>
