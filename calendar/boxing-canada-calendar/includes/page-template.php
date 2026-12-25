<?php
/** The calendar page inside a classic theme: the website's header and footer around a full-width calendar. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
while ( have_posts() ) {
	the_post();
	echo '<main class="bccal-page">';
	the_content();
	echo '</main>';
}
get_footer();
