<?php

namespace {

	require_once dirname( __DIR__ ) . '/includes/mail-templates.php';

	if ( ! function_exists( 'esc_url' ) ) {
		function esc_url( $url ) {
			$scheme = parse_url( (string) $url, PHP_URL_SCHEME );
			return in_array( $scheme, array( 'http', 'https', null ), true ) ? (string) $url : '';
		}
	}
	if ( ! function_exists( 'wp_strip_all_tags' ) ) {
		function wp_strip_all_tags( $string ) {
			return trim( strip_tags( (string) $string ) );
		}
	}

	use PHPUnit\Framework\TestCase;

	class FlzestMailTemplatesTest extends TestCase {

		public function test_unknown_placeholder_detection(): void {
			$this->assertFalse( flzest_mail_template_has_unknown_placeholder( 'Hallo {parent_name}, {site_name}' ) );
			$this->assertTrue( flzest_mail_template_has_unknown_placeholder( 'Hallo {unknown_thing}' ) );
			// Groß-/Sonderzeichen matcht das Platzhalter-Muster gar nicht und bleibt literal.
			$this->assertFalse( flzest_mail_template_has_unknown_placeholder( 'Hallo {Parent_Name}' ) );
			$this->assertFalse( flzest_mail_template_has_unknown_placeholder( 'kein platzhalter' ) );
		}

		public function test_render_replaces_known_and_keeps_unknown_literal(): void {
			$rendered = flzest_render_mail_template(
				'A {parent_name} B {unbekannt} C',
				array( 'parent_name' => 'Müller' )
			);
			$this->assertSame( 'A Müller B {unbekannt} C', $rendered );
		}

		public function test_confirmation_context_escapes_dangerous_url(): void {
			$context = flzest_confirmation_mail_placeholder_context( 'https://example.test/confirm?token=abc' );
			$this->assertSame( 'https://example.test/confirm?token=abc', $context['confirmation_url'] );
			$this->assertStringContainsString( 'href="https://example.test/confirm?token=abc"', $context['confirmation_link'] );

			$evil = flzest_confirmation_mail_placeholder_context( 'javascript:alert(1)' );
			$this->assertSame( '', $evil['confirmation_url'] );
			$this->assertStringNotContainsString( 'javascript:', $evil['confirmation_link'] );
			$this->assertStringNotContainsString( 'javascript:', $evil['confirmation_button'] );
		}

		public function test_plaintext_fallback_strips_html(): void {
			$text = flzest_mail_plaintext_fallback( '<p>Hallo<br>Welt</p><script>alert(1)</script>' );
			$this->assertStringNotContainsString( '<', $text );
			$this->assertStringContainsString( "Hallo\nWelt", $text );
		}

		public function test_multipart_body_contains_both_parts_and_closing_boundary(): void {
			$body = flzest_mail_multipart_alternative_body( '<p>Hallo</p>', 'BOUND' );
			$this->assertStringContainsString( 'Content-Type: text/plain', $body );
			$this->assertStringContainsString( 'Content-Type: text/html', $body );
			$this->assertStringContainsString( '<p>Hallo</p>', $body );
			$this->assertStringEndsWith( "--BOUND--\r\n", $body );
		}

		public function test_is_mail_template_setting(): void {
			$this->assertTrue( flzest_is_mail_template_setting( 'MailTeacherSubject' ) );
			$this->assertFalse( flzest_is_mail_template_setting( 'UnconfirmedBookingReleaseHours' ) );
			$this->assertFalse( flzest_is_mail_template_setting( 'evil' ) );
		}

		public function test_default_templates_use_only_known_placeholders(): void {
			foreach ( flzest_mail_template_defaults() as $name => $template ) {
				$this->assertFalse(
					flzest_mail_template_has_unknown_placeholder( $template ),
					'Standard-Template enthält unbekannten Platzhalter: ' . $name
				);
			}
		}
	}
}
