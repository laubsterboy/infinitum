<?php
/**
 * Title: Post Meta
 * Slug: infinitum/post-meta
 * Categories: posts, infinitum
 * Keywords: post, meta, date, author
 * Source: theme
 * Viewport Width: 400
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"style":{"spacing":{"margin":{"top":"var:preset|spacing|1","bottom":"var:preset|spacing|1"}}},"layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group" style="margin-top:var(--wp--preset--spacing--1);margin-bottom:var(--wp--preset--spacing--1)">
	<!-- wp:post-date {"fontSize":"90"} /-->
	<!-- wp:paragraph {"fontSize":"90"} -->
	<p class="has-90-font-size"> by </p>
	<!-- /wp:paragraph -->
	<!-- wp:post-author-name {"fontSize":"90"} /-->
	<!-- wp:post-terms {"term":"category","fontSize":"90"} /-->
</div>
<!-- /wp:group -->