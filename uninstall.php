<?php
/**
 * Plugin Uninstall Handler
 *
 * Removes all persistent data created by the Coming Soon by Mudrava plugin
 * when it is deleted through the WordPress admin interface.
 *
 * @package Mudrava\ComingSoon
 * @since 1.0.0
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

global $wpdb;

/* Remove plugin settings. */
delete_option('mudrava_coming_soon_options');

/* Remove the Coming Soon page, its revisions, and the ID reference. */
$page_id = (int) get_option('mudrava_coming_soon_page_id');

if ($page_id) {
	/*
	 * Delete revisions first: wp_delete_post() does not cascade to child
	 * revision posts, which would otherwise be orphaned in the database.
	 */
	$revision_ids = get_posts(
		array(
			'post_type'      => 'revision',
			'post_parent'    => $page_id,
			'post_status'    => 'any',
			'numberposts'    => -1,
			'fields'         => 'ids',
		)
	);

	foreach ($revision_ids as $revision_id) {
		wp_delete_post($revision_id, true);
	}

	wp_delete_post($page_id, true);
	delete_option('mudrava_coming_soon_page_id');
}

/*
 * Remove GitHub updater transients. The updater keys them as
 * "mudrava_cs_github_update_<md5(repo)>", stored as _transient_* and
 * _transient_timeout_* option rows. A prefix LIKE match is used (rather than
 * recomputing the md5) so cleanup stays correct even if the repo string
 * changes. Underscores are escaped because they are LIKE wildcards.
 */
$like_value   = $wpdb->esc_like('_transient_mudrava_cs_github_update_') . '%';
$like_timeout = $wpdb->esc_like('_transient_timeout_mudrava_cs_github_update_') . '%';

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$like_value,
		$like_timeout
	)
);