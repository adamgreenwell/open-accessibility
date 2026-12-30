<?php defined( 'ABSPATH' ) || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php esc_html_e( 'Accessibility report', 'open-accessibility' ); ?></title>
<style>
@media (prefers-reduced-motion: no-preference) {
	@view-transition { navigation: auto; }
}
@page { margin: 18mm; }
body { max-width: 46rem; margin: 2rem auto; padding: 0 1rem; color: #142d42; font: 11pt/1.45 system-ui, sans-serif; overflow-wrap: anywhere; }
h1 { font-size: 24pt; margin: .4em 0; }
h2 { font-size: 16pt; border-bottom: 2px solid #14685c; margin: 1.2em 0 .4em; }
h3 { font-size: 13pt; color: #14685c; }
h1,h2,h3 { break-after: avoid; }
article { break-inside: avoid; border-bottom: 1px solid #a3b7bc; padding: .6em 0; }
.emphasis { font-weight: 700; } p,h3 { margin: .4em 0; }
button { font: inherit; padding: .5em 1em; }
@media print { nav { display: none; } body { margin: 0; padding: 0; max-width: none; } }
</style>
</head>
<body>
<nav>
	<button type="button" onclick="window.print()"><?php esc_html_e( 'Print or save as PDF', 'open-accessibility' ); ?></button>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=open-accessibility-report' ) ); ?>"><?php esc_html_e( 'Back to report', 'open-accessibility' ); ?></a>
	<p><?php esc_html_e( 'For a tagged PDF in Chrome, choose Save as PDF and turn off headers and footers.', 'open-accessibility' ); ?></p>
</nav>
<main>
<h1><?php esc_html_e( 'Accessibility report', 'open-accessibility' ); ?></h1>
<p><?php echo esc_html( $meta['site'] . ' · ' . $meta['date'] ); ?></p>
<h2><?php esc_html_e( 'Scope and results', 'open-accessibility' ); ?></h2>
<p><?php esc_html_e( 'Saved block content', 'open-accessibility' ); ?> · <?php echo esc_html( $meta['scope'] ); ?></p>
<p class="emphasis"><?php printf( esc_html__( '%1$d posts scanned · %2$d findings', 'open-accessibility' ), (int) $meta['totals']['posts_scanned'], (int) $meta['totals']['findings'] ); ?></p>
<p><?php esc_html_e( 'Only accessible records with saved scans are included. This report does not certify compliance.', 'open-accessibility' ); ?></p>
<h2><?php esc_html_e( 'Manual checks still needed', 'open-accessibility' ); ?></h2>
<p><?php echo esc_html( $meta['limits'] ); ?></p>
<p><?php echo esc_html( $meta['next'] ); ?></p>
<h2><?php esc_html_e( 'Findings and next steps', 'open-accessibility' ); ?></h2>
<?php if ( ! $meta['totals']['findings'] ) : ?>
<p><?php esc_html_e( 'No findings in the saved results.', 'open-accessibility' ); ?></p>
<?php endif; ?>
<?php foreach ( Open_Accessibility_Export::findings() as $item ) : ?>
<article>
	<h3><?php echo esc_html( $item['title'] . ' · #' . $item['id'] ); ?></h3>
	<p><?php echo esc_html( implode( ' · ', array( Open_Accessibility_Report::severity_label( $item['severity'] ), 'WCAG ' . $item['wcag'], $item['block'], $item['scanned'] ) ) ); ?></p>
	<p class="emphasis"><?php echo esc_html( $item['message'] ); ?></p>
	<p><?php echo esc_html( $item['step'] ); ?></p>
</article>
<?php endforeach; ?>
</main>
</body>
</html>
