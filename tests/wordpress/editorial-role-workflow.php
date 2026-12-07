<?php

defined('ABSPATH') || exit;

function dovp_roles_fail($message) {
    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
}

function dovp_roles_assert($condition, $message) {
    if (!$condition) dovp_roles_fail($message);
}

function dovp_roles_user($login, $email, $role) {
    $id = wp_insert_user(array(
        'user_login' => $login,
        'user_pass' => $login . '-password',
        'user_email' => $email,
        'role' => $role,
    ));
    if (is_wp_error($id)) {
        $user = get_user_by('login', $login);
        $id = $user ? $user->ID : 0;
    }
    dovp_roles_assert($id, "Could not create {$role} {$login}.");
    return (int) $id;
}

function dovp_roles_hash($post) {
    return hash('sha256', wp_json_encode(array(
        'title' => (string) $post->post_title,
        'content' => (string) $post->post_content,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function dovp_roles_method($plugin, $name) {
    $method = new ReflectionMethod(DOVP_Plugin::class, $name);
    $method->setAccessible(true);
    return $method;
}

$plugin = DOVP_Plugin::instance();
$writer_id = dovp_roles_user('workflow-writer', 'workflow-writer@example.test', 'author');
$editor_id = dovp_roles_user('workflow-editor', 'workflow-editor@example.test', 'editor');
$administrator_id = 1;

$post_id = wp_insert_post(array(
    'post_title' => 'Editorial role workflow',
    'post_content' => 'Registered public text.',
    'post_status' => 'publish',
    'post_author' => $writer_id,
));
dovp_roles_assert($post_id && !is_wp_error($post_id), 'Could not create editorial workflow post.');

$upload = wp_upload_dir();
$old_version = '2026-11-13t120000z';
$old_directory = trailingslashit($upload['basedir']) . 'digitalownership-publications/' . $post_id . '/' . $old_version;
wp_mkdir_p($old_directory);
$old_content = "{\"version\":\"old\"}\n";
$old_manifest = "{\"manifest\":\"old\"}\n";
file_put_contents($old_directory . '/content.json', $old_content, LOCK_EX);
file_put_contents($old_directory . '/manifest.json', $old_manifest, LOCK_EX);

$old_record = array(
    'version' => $old_version,
    'publicationMode' => 'revision',
    'editorialStatus' => 'published',
    'publiclyReleased' => true,
    'contentPath' => $post_id . '/' . $old_version . '/content.json',
    'contentUrl' => home_url('/digitalownership-publication/' . $post_id . '/' . $old_version . '/content.json'),
    'manifestPath' => $post_id . '/' . $old_version . '/manifest.json',
    'manifestUrl' => home_url('/digitalownership-publication/' . $post_id . '/' . $old_version . '/manifest.json'),
    'registrationResult' => array(
        'registryKey' => '0x' . str_repeat('1', 64),
        'transactionHash' => '0x' . str_repeat('2', 64),
        'registeredAt' => '2026-11-13T12:00:00Z',
    ),
);
update_post_meta($post_id, '_dovp_enabled', '1');
update_post_meta($post_id, '_dovp_active_version', $old_version);
update_post_meta($post_id, '_dovp_versions', array($old_version => $old_record));
update_post_meta($post_id, '_dovp_revision_author', $writer_id);

$candidate_mode = dovp_roles_method($plugin, 'candidate_publication_mode');
dovp_roles_assert('revision' === $candidate_mode->invoke($plugin, $post_id), 'A post with an active public evidence record was not classified as a revision.');
$default_history = dovp_roles_method($plugin, 'default_public_history_version_ids');
dovp_roles_assert(array($old_version) === $default_history->invoke($plugin, $post_id, ''), 'An existing public version was not selected by default for a revision.');

$locked = dovp_roles_method($plugin, 'publication_edit_locked_for_user');
dovp_roles_assert(false === $locked->invoke($plugin, $post_id, $writer_id), 'Writer could not edit an open revision.');
dovp_roles_assert(true === $locked->invoke($plugin, $post_id, $editor_id), 'Editor could edit before Writer handoff.');

// The Writer submits the revision; Writer and Editor may now collaboratively
// edit the private draft, while the public version remains published.
update_post_meta($post_id, '_dovp_revision_ready_at', gmdate('c'));
dovp_roles_assert(false === $locked->invoke($plugin, $post_id, $writer_id), 'Writer lost edit access after handoff.');
dovp_roles_assert(false === $locked->invoke($plugin, $post_id, $editor_id), 'Editor did not gain edit access after handoff.');
wp_set_current_user($editor_id);
wp_update_post(array('ID' => $post_id, 'post_content' => 'Editor revised text.', 'post_status' => 'pending'));
dovp_roles_assert('Editor revised text.' === get_post_field('post_content', $post_id), 'Editor could not save the handed-off revision.');
dovp_roles_assert('publish' === get_post_status($post_id), 'Editor save changed the public post status.');

// Once fixed content enters administrator review, nobody may alter its source.
$candidate_version = '2026-11-13t130000z';
$post = get_post($post_id);
$candidate = array(
    'version' => $candidate_version,
    'publicationMode' => 'revision',
    'editorialStatus' => 'pending',
    'publiclyReleased' => false,
    'revisionAuthorId' => $editor_id,
    'workingAuthorId' => $editor_id,
    'sourceRevisionHash' => dovp_roles_hash($post),
);
$records = get_post_meta($post_id, '_dovp_versions', true);
$records[$candidate_version] = $candidate;
update_post_meta($post_id, '_dovp_versions', $records);
update_post_meta($post_id, '_dovp_candidate_version', $candidate_version);
dovp_roles_assert(true === $locked->invoke($plugin, $post_id, $writer_id), 'Writer could edit content pending administrator review.');
dovp_roles_assert(true === $locked->invoke($plugin, $post_id, $editor_id), 'Editor could edit content pending administrator review.');
dovp_roles_assert(true === $locked->invoke($plugin, $post_id, $administrator_id), 'Administrator could edit content pending review.');

// An administrator decline reopens collaboration. Both Writer and Editor can
// revise; the candidate itself remains historical private workflow state.
$records[$candidate_version]['editorialStatus'] = 'declined';
$records[$candidate_version]['editorialDeclineFeedback'] = 'Please revise the introduction.';
update_post_meta($post_id, '_dovp_versions', $records);
dovp_roles_assert(false === $locked->invoke($plugin, $post_id, $writer_id), 'Writer could not revise after administrator decline.');
dovp_roles_assert(false === $locked->invoke($plugin, $post_id, $editor_id), 'Editor could not revise after administrator decline.');
wp_set_current_user($writer_id);
wp_update_post(array('ID' => $post_id, 'post_content' => 'Writer corrected the introduction.', 'post_status' => 'pending'));
dovp_roles_assert('Writer corrected the introduction.' === get_post_field('post_content', $post_id), 'Writer correction was blocked after decline.');
dovp_roles_assert('publish' === get_post_status($post_id), 'Writer correction changed the visible public status.');

// On resubmission, the declined candidate becomes retained private history,
// not the current candidate. This is what lets the Editor receive a clear
// handoff instead of seeing the stale "post changed" warning.
$return_declined = dovp_roles_method($plugin, 'return_declined_candidate_to_editor');
$return_declined->invoke($plugin, $post_id);
update_post_meta($post_id, '_dovp_revision_ready_at', gmdate('c'));
dovp_roles_assert('' === get_post_meta($post_id, '_dovp_candidate_version', true), 'Declined candidate remained current after Writer resubmission.');
$records = get_post_meta($post_id, '_dovp_versions', true);
dovp_roles_assert(!empty($records[$candidate_version]['resubmittedToEditorAt']), 'Declined candidate did not retain its private resubmission history.');
dovp_roles_assert(false === $locked->invoke($plugin, $post_id, $editor_id), 'Editor could not edit after Writer resubmitted the declined draft.');

// Withdrawal archives the old public evidence. A later completed candidate can
// publish a replacement version without erasing that private archive.
$archive = dovp_roles_method($plugin, 'archive_publication_evidence');
$archive->invoke($plugin, $post_id);
$private_archive = get_post_meta($post_id, '_dovp_private_archive', true);
dovp_roles_assert($old_content === ($private_archive[$old_version]['contentBytes'] ?? ''), 'Withdrawal did not retain old fixed content privately.');
dovp_roles_assert(!file_exists($old_directory . '/content.json'), 'Withdrawal did not remove old public fixed content.');
wp_update_post(array('ID' => $post_id, 'post_status' => 'draft'));

$new_version = '2026-11-13t140000z';
$post = get_post($post_id);
$new_record = array(
    'version' => $new_version,
    'publicationMode' => 'prepublication',
    'editorialStatus' => 'approved',
    'publiclyReleased' => false,
    'sourceRevisionHash' => dovp_roles_hash($post),
    'manifestUrl' => home_url('/digitalownership-publication/' . $post_id . '/' . $new_version . '/manifest.json'),
    'registrationStatus' => 'completed',
    'manifestRegistrationStatus' => 'completed',
);
update_post_meta($post_id, '_dovp_versions', array($new_version => $new_record));
update_post_meta($post_id, '_dovp_candidate_version', $new_version);
$release = dovp_roles_method($plugin, 'release_completed_version');
$args = array($post_id, $new_version, &$new_record);
dovp_roles_assert(true === $release->invokeArgs($plugin, $args), 'Replacement publication did not release after withdrawal.');
$records = get_post_meta($post_id, '_dovp_versions', true);
$records[$new_version] = $new_record;
update_post_meta($post_id, '_dovp_versions', $records);
dovp_roles_assert('publish' === get_post_status($post_id), 'Replacement publication did not become public.');
dovp_roles_assert($new_version === get_post_meta($post_id, '_dovp_active_version', true), 'Replacement publication did not become active.');
dovp_roles_assert($old_content === (get_post_meta($post_id, '_dovp_private_archive', true)[$old_version]['contentBytes'] ?? ''), 'Replacement publication erased the withdrawn archive.');

echo "PASS: Writer, Editor, Administrator workflow; collaborative declined revision; withdrawal and replacement publication.\n";
