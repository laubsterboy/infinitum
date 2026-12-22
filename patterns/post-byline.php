<?php
/**
 * Title: Post Byline
 * Slug: infinitum/post-byline
 * Categories: posts, infinitum
 * Keywords: post, byline, date, author
 * Source: theme
 * Viewport Width: 400
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"style":{"spacing":{"margin":{"top":"var:preset|spacing|1-4","bottom":"var:preset|spacing|1-4"}}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->
<div class="wp-block-group" style="margin-top:var(--wp--preset--spacing--1-4);margin-bottom:var(--wp--preset--spacing--1-4)">
	<!-- wp:post-date {"fontSize":"90"} /-->
	<!-- wp:paragraph {"fontSize":"90"} -->
	<p class="has-90-font-size"> by </p>
	<!-- /wp:paragraph -->
	<!-- wp:post-author-name {"fontSize":"90"} /-->
</div>
<!-- /wp:group -->