<?php

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

$root = dirname(__DIR__);
$main = file_get_contents($root . '/flz_elternsprechtag.php');
if (false === $main) {
	throw new RuntimeException('Hauptdatei fehlt.');
}

preg_match('/^Text Domain:\s*(\S+)/m', $main, $header);
$domain = $header[1] ?? '';
// Header-Domain: Slug-Format mit Bindestrichen (PCP textdomain_invalid_format);
// Code-Domain: Verzeichnisname mit Underscore (PCP TextDomainMismatch).
if ('flz-elternsprechtag' !== $domain) {
	throw new RuntimeException('Textdomain im Plugin-Header stimmt nicht: ' . $domain);
}

// Directory-gehostete Plugins (Requires at least 6.5 > 4.6) laden WordPress
// die Übersetzungen automatisch über den Slug — load_plugin_textdomain() ist
// seit WP 4.6 veraltet und darf nicht mehr aufgerufen werden (PCP
// DiscouragedFunctions.load_plugin_textdomainFound, wordpress.org Review).
if (preg_match('/load_plugin_textdomain\s*\(/', $main)) {
	throw new RuntimeException('load_plugin_textdomain() darf im Directory-Plugin nicht aufgerufen werden.');
}

echo "OK: flz_elternsprechtag i18n contract smoke\n";
