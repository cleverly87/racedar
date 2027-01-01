<?php
defined( 'ABSPATH' ) || exit;
$finalap_dark = is_front_page();
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link screen-reader-text" href="#main">Skip to content</a>
<header class="site-header<?php echo $finalap_dark ? ' site-header--dark' : ''; ?>">
	<div class="wrap site-header__bar">
		<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php echo finalap_logo_svg( $finalap_dark ); // phpcs:ignore -- static SVG ?>
			<span><span class="brand__name">fina<span>l</span>ap</span><span class="brand__tag">Every race in one place</span></span>
		</a>
		<nav class="nav" aria-label="Main">
			<?php foreach ( finalap_nav_items() as $item ) : ?>
				<a href="<?php echo esc_url( $item[1] ); ?>"<?php echo $item[2] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item[0] ); ?></a>
			<?php endforeach; ?>
			<a class="rd-btn rd-btn--primary" href="<?php echo esc_url( finalap_add_race_url() ); ?>">Add your race</a>
		</nav>
		<button type="button" class="menu-toggle" aria-expanded="false" aria-controls="mobile-nav" aria-label="Menu">
			<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
		</button>
	</div>
	<nav id="mobile-nav" class="mobile-nav" aria-label="Mobile">
		<?php foreach ( finalap_nav_items() as $item ) : ?>
			<a href="<?php echo esc_url( $item[1] ); ?>"<?php echo $item[2] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item[0] ); ?></a>
		<?php endforeach; ?>
		<a class="rd-btn rd-btn--primary" href="<?php echo esc_url( finalap_add_race_url() ); ?>">Add your race</a>
	</nav>
</header>
<main id="main">
