<?php defined('ABSPATH') || exit; ?>
<div class="wrap">
    <p>
        Der nächste Elternsprechtag findet am <?php
	        echo esc_html( (string) $flzest_nextEST );
        ?> statt.
    </p>
    <div class="flzest-frontend-form">
        <?php
	        echo wp_kses(flzest_render_step1( $flzest_selected ), flzlib_ui_components_kses_allowed_html());
        ?>

    </div>
</div>
