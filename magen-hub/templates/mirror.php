<?php
/**
 * Analyzer page as seen from magenfold.com (MAGEN Hub «Espejo»): only the analyzer, without the theme's header,
 * menus or footer, so nothing on the page points to this site.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$magen_apps = Magen_Hub_Analyzers::analyzers();
$magen_p    = Magen_Hub_Mirror::permit();
$magen_name = isset( $magen_apps[ $magen_p['a'] ] ) ? $magen_apps[ $magen_p['a'] ]['name'] : 'Analizador';
add_filter( 'pre_get_document_title', function () use ( $magen_name ) {
	return $magen_name . ' · MAGEN';
}, 999 );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php wp_head(); ?>
<style>html,body{margin:0;padding:0;background:#fff}body.magen-mirror .magen-mirror-main{max-width:none;margin:0;padding:0}
<?php
// Links of the analyzers that lead to other pages of this site (hub, home, sign-out): the session belongs to magenfold.com.
echo wp_strip_all_tags( implode( ',', (array) apply_filters( 'magen_hub_mirror_hide', array( '#btnBackHub', '#btnGoHome', 'a[href*="action=logout"]', 'a[href*="wp-login.php"]', 'a[href*="/wp-admin/"]:not([href*="admin-ajax"])' ) ) ) );
?>{display:none!important}</style>
</head>
<body <?php body_class( 'magen-mirror' ); ?>>
<?php wp_body_open(); ?>
<main class="magen-mirror-main">
<?php
while ( have_posts() ) {
	the_post();
	the_content();
}
?>
</main>
<?php wp_footer(); ?>
</body>
</html>
