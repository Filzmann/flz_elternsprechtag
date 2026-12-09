<?php defined('ABSPATH') || exit; ?>
<div class="wrap">
    <p>
        Der nächste Elternsprechtag findet am <?php
	        echo esc_html( (string) $flzest_nextEST );
        ?> statt.
    </p>
    <div class="flzest-frontend-form">
        <?php
	        echo flzest_render_step1( $flzest_selected ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template nutzt flz_ui-Renderer und escaped dynamische Texte selbst.
        ?>

    </div>
</div>
