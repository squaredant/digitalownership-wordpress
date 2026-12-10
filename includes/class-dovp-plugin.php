<?php

defined('ABSPATH') || exit;

final class DOVP_Plugin {
    const OPTION_SETTINGS = 'dovp_settings';
    const OPTION_SITE_TOKEN = 'dovp_site_device_token';
    const OPTION_V2_PIPELINE_AUTHORIZATION = 'dovp_v2_pipeline_authorization';
    const CREDIT_SERVICE_URL = 'https://digitalownership.squaredant.com/api/credit/api/plugin';
    const PRODUCTION_VERIFIER_URL = 'https://digitalownership.squaredant.com/verify-publication';
    const STAGING_VERIFIER_URL = 'https://stagingdigitalownership.squaredant.com/verify-publication';
    const REGISTRY_ADDRESS = '0xf495d81eb4A64d213f6BAC2bD23EE9A147956169';
    const CHAIN_ID = '0xa4b1';
    const META_ENABLED = '_dovp_enabled';
    const META_VERSION = '_dovp_active_version';
    const META_CANDIDATE_VERSION = '_dovp_candidate_version';
    const META_VERSIONS = '_dovp_versions';
    const META_PRIVATE_ARCHIVE = '_dovp_private_archive';
    const META_REVISION_AUTHOR = '_dovp_revision_author';
    const META_REVISION_READY_AT = '_dovp_revision_ready_at';
    const META_REVISION_AUTHOR_NOTE = '_dovp_revision_author_note';
    const META_REVISION_PREVIOUS_VERSIONS = '_dovp_revision_previous_versions';
    const MANIFEST_SCHEMA = 'digitalownership-publication-manifest-v1';
    const CAP_MANAGE_FIXED_VERSIONS = 'digitalownership_manage_fixed_versions';

    private static $instance = null;
    private $public_recovery_attempted = array();
    private $workflow_publish_in_progress = false;

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function activate() {
        $plugin = self::instance();
        self::grant_fixed_version_capability();
        $plugin->add_rewrite_rules();
        flush_rewrite_rules();
        update_option('dovp_rewrite_version', DOVP_VERSION, false);
    }

    public static function deactivate() {
        flush_rewrite_rules();
    }

    /**
     * Fixed-version creation is an editorial action, separate from ordinary
     * post editing. Site owners may grant this capability to a custom role.
     */
    public static function grant_fixed_version_capability() {
        foreach (array('administrator', 'editor') as $role_name) {
            $role = get_role($role_name);
            if ($role && !$role->has_cap(self::CAP_MANAGE_FIXED_VERSIONS)) {
                $role->add_cap(self::CAP_MANAGE_FIXED_VERSIONS);
            }
        }
    }

    private function __construct() {
        add_action('init', array($this, 'add_rewrite_rules'));
        add_action('init', array(__CLASS__, 'grant_fixed_version_capability'), 1);
        add_action('init', array($this, 'maybe_flush_rewrite_rules'), 20);
        add_filter('query_vars', array($this, 'add_query_vars'));
        add_filter('redirect_canonical', array($this, 'prevent_artifact_canonical_redirect'), 10, 2);
        add_action('template_redirect', array($this, 'serve_publication_artifact'));
        add_action('add_meta_boxes', array($this, 'add_meta_box'));
        add_filter('wp_insert_post_data', array($this, 'prevent_locked_publication_edits'), 10, 2);
        add_action('save_post', array($this, 'save_post_settings'), 10, 2);
        add_filter('pre_trash_post', array($this, 'prevent_trashing_active_publication'), 10, 3);
        add_filter('rest_pre_dispatch', array($this, 'prevent_rest_trashing_active_publication'), 10, 3);
        add_action('before_delete_post', array($this, 'remove_publication_evidence'));
        add_action('admin_post_dovp_download_archived_evidence', array($this, 'download_archived_evidence'));
        add_action('admin_post_dovp_generate_canonical', array($this, 'generate_canonical'));
        add_action('admin_post_dovp_start_revision', array($this, 'start_revision'));
        add_action('admin_post_dovp_submit_revision_to_editor', array($this, 'submit_revision_to_editor'));
        add_action('admin_post_dovp_cancel_revision', array($this, 'cancel_revision'));
        add_action('admin_post_dovp_discard_unpublished_workflow', array($this, 'discard_unpublished_workflow'));
        add_action('admin_post_dovp_confirm_withdrawal', array($this, 'confirm_withdrawal'));
        add_action('admin_post_dovp_withdraw_publication_evidence', array($this, 'withdraw_publication_evidence'));
        add_action('admin_post_dovp_submit_editorial_review', array($this, 'submit_editorial_review'));
        add_action('admin_post_dovp_approve_editorial_review', array($this, 'approve_editorial_review'));
        add_action('admin_post_dovp_decline_editorial_review', array($this, 'decline_editorial_review'));
        add_action('admin_post_dovp_return_content_review', array($this, 'return_content_review'));
        add_action('admin_post_dovp_connect_account', array($this, 'connect_account'));
        add_action('admin_post_dovp_check_account_connection', array($this, 'check_account_connection'));
        add_action('admin_post_dovp_disconnect_account', array($this, 'disconnect_account'));
        add_action('admin_post_dovp_request_v2_pipeline_authorization', array($this, 'request_v2_pipeline_authorization'));
        add_action('admin_post_dovp_download_v2_pipeline_authorization', array($this, 'download_v2_pipeline_authorization'));
        add_action('admin_post_dovp_submit_v2_pipeline_authorization', array($this, 'submit_v2_pipeline_authorization'));
        add_action('admin_post_dovp_download_v2_registration_request', array($this, 'download_v2_registration_request'));
        add_action('admin_post_dovp_submit_v2_registration_approval', array($this, 'submit_v2_registration_approval'));
        add_action('admin_post_dovp_request_publication_approval', array($this, 'request_publication_approval'));
        add_action('admin_post_dovp_request_manifest_approval', array($this, 'request_manifest_approval'));
        add_action('admin_post_dovp_refresh_publication_approval', array($this, 'refresh_publication_approval'));
        add_action('dovp_process_publication_workflow', array($this, 'process_publication_workflow'), 10, 2);
        add_action('admin_notices', array($this, 'render_admin_notice'));
        add_action('admin_menu', array($this, 'add_admin_pages'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_init', array($this, 'add_privacy_policy_content'));
        add_action('rest_api_init', array($this, 'register_editor_status_route'));
        add_action('admin_footer-post.php', array($this, 'render_action_form'));
        add_action('admin_footer-post-new.php', array($this, 'render_action_form'));
        add_action('enqueue_block_editor_assets', array($this, 'refresh_evidence_box_after_editor_save'));
        // Run last so theme or editor filters cannot replace the canonical body
        // after the verification panel has been appended.
        add_filter('the_content', array($this, 'render_canonical_content'), PHP_INT_MAX);
        add_action('wp_head', array($this, 'add_discovery_links'), 5);
    }

    public function add_privacy_policy_content() {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $terms_url = 'https://digitalownership.squaredant.com/terms';
        $privacy_url = 'https://digitalownership.squaredant.com/privacy';
        $content = '<p class="privacy-policy-tutorial">' . esc_html__('Use this suggested text only when this plugin is enabled for one or more publications. Review it and adapt it to your site before publishing.', 'digitalownership-publication-verification') . '</p>'
            . '<h2>' . esc_html__('DigitalOwnership Publication Verification', 'digitalownership-publication-verification') . '</h2>'
            . '<p>' . esc_html__('This site uses DigitalOwnership Publication Verification for selected posts or pages. The plugin creates a fixed public JSON copy of the selected post body and may create a public evidence manifest. These public files are stored on this site and can be read by site visitors and independent verification tools.', 'digitalownership-publication-verification') . '</p>'
            . '<p>' . esc_html__('An editor may submit a private fixed version for review. After a WordPress administrator approves it and the linked DigitalOwnership account holder approves the registration, the plugin sends DigitalOwnership the SHA-512 fingerprint of the fixed JSON file, its hash scope, blockchain registry details, and a request identifier. The plugin does not upload the post body, local images, attachments, or other original file bytes to DigitalOwnership for registration.', 'digitalownership-publication-verification') . '</p>'
            . '<p>' . esc_html__('A completed public evidence manifest contains the registration email address associated with the linked DigitalOwnership account, the fixed-content URL, its SHA-512 fingerprint, and public blockchain registration references. The email address is included because independent verifiers use it to derive the account-linked registration key. Do not enable this plugin for content where that disclosure is inappropriate.', 'digitalownership-publication-verification') . '</p>'
            . '<p>' . sprintf(
                /* translators: 1: Terms URL. 2: Privacy URL. */
                esc_html__('DigitalOwnership processes approved registration requests as an external service. Review the DigitalOwnership %1$s and %2$s.', 'digitalownership-publication-verification'),
                '<a href="' . esc_url($terms_url) . '">' . esc_html__('Terms of Service', 'digitalownership-publication-verification') . '</a>',
                '<a href="' . esc_url($privacy_url) . '">' . esc_html__('Privacy Notice', 'digitalownership-publication-verification') . '</a>'
            ) . '</p>'
            . '<p>' . esc_html__('The plugin stores the active publication-version records in WordPress post metadata, the fixed JSON and completed manifest files under the WordPress uploads directory, and a site-local connection token in the WordPress options table. These records remain until a site administrator removes the relevant post metadata and generated files. Removing the site token prevents further service calls but does not erase previously published public evidence.', 'digitalownership-publication-verification') . '</p>';

        wp_add_privacy_policy_content(
            __('DigitalOwnership Publication Verification', 'digitalownership-publication-verification'),
            wp_kses_post($content)
        );
    }

    public function add_rewrite_rules() {
        add_rewrite_rule(
            '^digitalownership-publication/([0-9]+)/([A-Za-z0-9._-]+)/assets/([0-9]+)/[^/]+$',
            'index.php?dovp_post_id=$matches[1]&dovp_version=$matches[2]&dovp_asset_index=$matches[3]',
            'top'
        );
        add_rewrite_rule(
            '^digitalownership-publication/([0-9]+)/([A-Za-z0-9._-]+)/(content|manifest|manifest-draft|workflow)\\.(json)$',
            'index.php?dovp_post_id=$matches[1]&dovp_version=$matches[2]&dovp_artifact=$matches[3]&dovp_extension=$matches[4]',
            'top'
        );
    }

    public function maybe_flush_rewrite_rules() {
        if (get_option('dovp_rewrite_version') === DOVP_VERSION) {
            return;
        }
        flush_rewrite_rules(false);
        update_option('dovp_rewrite_version', DOVP_VERSION, false);
    }

    public function add_query_vars($vars) {
        $vars[] = 'dovp_post_id';
        $vars[] = 'dovp_version';
        $vars[] = 'dovp_artifact';
        $vars[] = 'dovp_extension';
        $vars[] = 'dovp_asset_index';
        return $vars;
    }

    public function prevent_artifact_canonical_redirect($redirect_url, $requested_url) {
        if (get_query_var('dovp_post_id') && get_query_var('dovp_version') && (get_query_var('dovp_artifact') || '' !== get_query_var('dovp_asset_index'))) {
            return false;
        }
        return $redirect_url;
    }

    public function serve_publication_artifact() {
        $post_id = absint(get_query_var('dovp_post_id'));
        $version = sanitize_key(get_query_var('dovp_version'));
        $artifact = sanitize_key(get_query_var('dovp_artifact'));
        $extension = sanitize_key(get_query_var('dovp_extension'));
        $asset_index = get_query_var('dovp_asset_index');

        if (!$post_id || !$version) {
            return;
        }
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        if (!is_array($record)) {
            $this->send_not_found();
        }
        $post = get_post($post_id);
        $is_public_artifact = $this->is_public_publication($post) && $this->record_is_publicly_released($record);
        $is_review_request = $this->review_token_valid($record);
        $is_manifest_draft_request = 'manifest-draft' === $artifact && $this->manifest_draft_token_valid($record);
        if (!$is_public_artifact && !$is_review_request && !$is_manifest_draft_request) {
            $this->send_not_found();
        }
        if ('' !== $asset_index) {
            $this->serve_versioned_asset($record, absint($asset_index));
        }
        if (!in_array($artifact, array('content', 'manifest', 'manifest-draft', 'workflow'), true)) {
            return;
        }
        if ('workflow' === $artifact) {
            if ('json' !== $extension || (!$is_public_artifact && !$is_review_request)) {
                $this->send_not_found();
            }
            $this->send_workflow_status($post_id, $stored_version, $record);
        }

        if ('manifest-draft' === $artifact) {
            if ('json' !== $extension || !$is_manifest_draft_request) {
                $this->send_not_found();
            }
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Draft token authorizes this private preview.
            if ('1' === sanitize_text_field(wp_unslash($_GET['dovp_preview'] ?? ''))) {
                $this->send_manifest_preview((string) $record['manifestDraft'], $post_id, $stored_version);
            }
            $this->send_public_json((string) $record['manifestDraft'], false);
        }

        $path_key = 'content' === $artifact ? 'contentPath' : 'manifestPath';
        if ((!$is_public_artifact && !$is_review_request) || 'json' !== $extension || empty($record[$path_key])) {
            $this->send_not_found();
        }

        $path = $this->safe_storage_path($record[$path_key]);
        if (!$path || !is_readable($path)) {
            $this->send_not_found();
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public fixed-content preview is intentionally readable.
        if ('content' === $artifact && '1' === sanitize_text_field(wp_unslash($_GET['dovp_preview'] ?? ''))) {
            $this->send_fixed_content_preview($path, $post_id, $stored_version, $extension, $record, $is_review_request);
        }

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Length: ' . (string) filesize($path));
        $this->send_verifier_cors_headers();
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Stored immutable JSON bytes are served verbatim.
        echo $this->filesystem_contents($path);
        exit;
    }

    private function serve_versioned_asset($record, $asset_index) {
        $assets = is_array($record['assetSources'] ?? null) ? $record['assetSources'] : array();
        if (!isset($assets[$asset_index]) || !is_array($assets[$asset_index])) {
            $this->send_not_found();
        }
        $asset = $assets[$asset_index];
        $path = $this->local_upload_path_for_url($asset['sourceUrl'] ?? '');
        $expected_hash = strtolower((string) ($asset['sha512'] ?? ''));
        $content_type = sanitize_text_field($asset['contentType'] ?? '');
        $expected_bytes = absint($asset['bytes'] ?? 0);
        if (!$path || !preg_match('/^[a-f0-9]{128}$/', $expected_hash) || 0 !== strpos($content_type, 'image/') || !$expected_bytes) {
            $this->send_not_found();
        }

        clearstatcache(true, $path);
        if ((int) filesize($path) !== $expected_bytes || !hash_equals($expected_hash, hash_file('sha512', $path))) {
            status_header(409);
            header('Content-Type: application/json; charset=utf-8');
            $this->send_verifier_cors_headers();
            header('X-Content-Type-Options: nosniff');
            echo wp_json_encode(array('error' => 'The local image no longer matches this fixed publication version.'));
            exit;
        }

        nocache_headers();
        header('Content-Type: ' . $content_type);
        header('Content-Length: ' . (string) $expected_bytes);
        $this->send_verifier_cors_headers();
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Verified image bytes are served verbatim.
        echo $this->filesystem_contents($path);
        exit;
    }

    private function send_fixed_content_preview($path, $post_id, $version, $extension, $record, $private_review = false) {
        $source = file_get_contents($path);
        $body = $this->render_json_content($source);
        if (null === $body) {
            $this->send_not_found();
        }
        if ($private_review) {
            $body = $this->review_asset_urls($body, $record);
        }
        $post = get_post($post_id);
        $title = $post ? get_the_title($post) : __('Fixed publication', 'digitalownership-publication-verification');
        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=31536000, immutable');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8" /><meta name="viewport" content="width=device-width, initial-scale=1" />';
        echo '<title>' . esc_html($title) . '</title>';
        $this->print_preview_styles();
        /* translators: %s: fixed publication version identifier. */
        echo '</head><body><p class="dovp-fixed-note">' . esc_html(sprintf(__('Fixed publication version %s. This is a rendered view of the exact JSON file under review.', 'digitalownership-publication-verification'), $version)) . '</p>';
        // Rendered publication HTML was sanitized while the fixed artifact was created.
        echo '<main><h1>' . esc_html($title) . '</h1>' . wp_kses_post($body) . '</main></body></html>';
        exit;
    }

    private function review_asset_urls($body, $record) {
        $token = is_array($record) ? sanitize_text_field($record['reviewToken'] ?? '') : '';
        $assets = is_array($record['assetSources'] ?? null) ? $record['assetSources'] : array();
        if (!$token || !$assets) {
            return $body;
        }
        foreach ($assets as $asset) {
            $url = is_array($asset) ? esc_url_raw($asset['url'] ?? '') : '';
            if (!$url) {
                continue;
            }
            $body = str_replace($url, add_query_arg('dovp_review', rawurlencode($token), $url), $body);
        }
        return $body;
    }

    private function send_manifest_preview($contents, $post_id, $version) {
        $manifest = json_decode($contents, true);
        if (!is_array($manifest) || empty($manifest['files'][0]) || !is_array($manifest['files'][0])) {
            $this->send_not_found();
        }
        $file = $manifest['files'][0];
        $post = get_post($post_id);
        $title = $post ? get_the_title($post) : __('Publication', 'digitalownership-publication-verification');
        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8" /><meta name="viewport" content="width=device-width, initial-scale=1" />';
        /* translators: %s: publication title. */
        echo '<title>' . esc_html(sprintf(__('Evidence file for %s', 'digitalownership-publication-verification'), $title)) . '</title>';
        $this->print_preview_styles();
        /* translators: %s: fixed publication version identifier. */
        echo '</head><body><p class="dovp-note">' . esc_html(sprintf(__('Public evidence file for fixed publication version %s. It connects this fixed file to its completed registration.', 'digitalownership-publication-verification'), $version)) . ' <strong>' . esc_html__('Its public links become active only after WordPress publishes the approved version.', 'digitalownership-publication-verification') . '</strong></p>';
        echo '<main><h1>' . esc_html__('Publication evidence file', 'digitalownership-publication-verification') . '</h1><dl>';
        echo '<dt>' . esc_html__('Publication', 'digitalownership-publication-verification') . '</dt><dd>' . esc_html($title) . '</dd>';
        echo '<dt>' . esc_html__('Fixed content URL', 'digitalownership-publication-verification') . '</dt><dd><a href="' . esc_url($file['url'] ?? '') . '">' . esc_html($file['url'] ?? '') . '</a></dd>';
        echo '<dt>' . esc_html__('Fixed-content SHA-512', 'digitalownership-publication-verification') . '</dt><dd><code>' . esc_html($file['sha512'] ?? '') . '</code></dd>';
        echo '<dt>' . esc_html__('Content registration key', 'digitalownership-publication-verification') . '</dt><dd><code>' . esc_html($file['registryKey'] ?? '') . '</code></dd>';
        echo '<dt>' . esc_html__('Content transaction', 'digitalownership-publication-verification') . '</dt><dd><code>' . esc_html($file['transactionHash'] ?? '') . '</code></dd>';
        $revision_note = sanitize_textarea_field($manifest['revisionNote'] ?? '');
        if ($revision_note) {
            echo '<dt>' . esc_html__('Publisher revision note', 'digitalownership-publication-verification') . '</dt><dd>' . nl2br(esc_html($revision_note)) . '</dd>';
        }
        if (!empty($manifest['supersedes']) && is_array($manifest['supersedes'])) {
            $previous = $manifest['supersedes'];
            $previous_version = sanitize_key($previous['version'] ?? '');
            $previous_content_url = esc_url_raw($previous['contentUrl'] ?? '');
            $previous_manifest_url = esc_url_raw($previous['manifestUrl'] ?? '');
            if ($previous_version && $previous_content_url && $previous_manifest_url) {
                echo '<dt>' . esc_html__('Immediately superseded version', 'digitalownership-publication-verification') . '</dt><dd>' . esc_html($previous_version);
                echo ' <a href="' . esc_url($this->public_content_preview_url($previous_content_url)) . '" target="_blank" rel="noopener">' . esc_html__('Read rendered version', 'digitalownership-publication-verification') . '</a>';
                echo ' <a href="' . esc_url($previous_manifest_url) . '" target="_blank" rel="noopener">' . esc_html__('View evidence file', 'digitalownership-publication-verification') . '</a></dd>';
            }
        }
        if (!empty($manifest['previousVersions']) && is_array($manifest['previousVersions'])) {
            echo '<dt>' . esc_html__('Earlier versions disclosed to readers', 'digitalownership-publication-verification') . '</dt><dd><ul>';
            foreach (array_slice($manifest['previousVersions'], 0, 10) as $previous) {
                if (!is_array($previous)) continue;
                $previous_version = sanitize_key($previous['version'] ?? '');
                $previous_registered_at = sanitize_text_field($previous['registeredAt'] ?? '');
                $previous_content_url = esc_url_raw($previous['contentUrl'] ?? '');
                $previous_manifest_url = esc_url_raw($previous['manifestUrl'] ?? '');
                if (!$previous_version || !$previous_content_url || !$previous_manifest_url || false === strtotime($previous_registered_at)) continue;
                /* translators: 1: fixed publication version identifier. 2: UTC registration timestamp. */
                echo '<li>' . esc_html(sprintf(__('Version %1$s, registered %2$s UTC.', 'digitalownership-publication-verification'), $previous_version, gmdate('Y-m-d H:i:s', strtotime($previous_registered_at))));
                echo ' <a href="' . esc_url($this->public_content_preview_url($previous_content_url)) . '" target="_blank" rel="noopener">' . esc_html__('Read rendered version', 'digitalownership-publication-verification') . '</a>';
                echo ' <a href="' . esc_url($previous_manifest_url) . '" target="_blank" rel="noopener">' . esc_html__('View evidence file', 'digitalownership-publication-verification') . '</a></li>';
            }
            echo '</ul></dd>';
        }
        echo '</dl></main></body></html>';
        exit;
    }

    private function print_preview_styles() {
        $handle = 'dovp-publication-preview';
        wp_register_style(
            $handle,
            DOVP_URL . 'assets/css/publication-preview.css',
            array(),
            DOVP_VERSION
        );
        wp_enqueue_style($handle);
        wp_print_styles(array($handle));
    }

    private function send_public_json($contents, $immutable = true) {
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Length: ' . (string) strlen($contents));
        $this->send_verifier_cors_headers();
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON evidence bytes must remain unchanged for verification.
        echo $contents;
        exit;
    }

    private function send_verifier_cors_headers() {
        // The public verifier runs on production and on the isolated Sepolia
        // staging host. Echo only the requesting approved origin; never use a
        // wildcard for private review artifacts.
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_ORIGIN'])) : '';
        $allowed = array(
            'https://digitalownership.squaredant.com',
            'https://stagingdigitalownership.squaredant.com',
        );
        if (in_array(untrailingslashit($origin), $allowed, true)) {
            header('Access-Control-Allow-Origin: ' . untrailingslashit($origin));
        }
        header('Access-Control-Allow-Methods: GET');
        header('Vary: Origin');
    }

    private function send_workflow_status($post_id, $version, $record) {
        // The account review page polls this endpoint after approving step 1.
        // Rate-limit the service refresh per publication version so a quiet site
        // does not depend on WordPress cron, while public polling stays bounded.
        $refresh_key = 'dovp_workflow_' . $post_id . '_' . md5($version);
        if (false === get_transient($refresh_key)) {
            set_transient($refresh_key, '1', 5);
            $this->process_publication_workflow($post_id, $version);
            list(, $record) = $this->record_for_version($post_id, $version);
        }
        $payload = array(
            'version' => $version,
            'content' => array(
                'approvalStatus' => sanitize_key($record['approvalStatus'] ?? ''),
                'registrationStatus' => sanitize_key($record['registrationStatus'] ?? ''),
            ),
            'manifest' => array(
                'prepared' => !empty($record['manifestDraft']),
                'approvalStatus' => sanitize_key($record['manifestApprovalStatus'] ?? ''),
                'registrationStatus' => sanitize_key($record['manifestRegistrationStatus'] ?? ''),
                'complete' => !empty($record['manifestUrl']),
            ),
        );
        if (!empty($record['manifestApprovalUrl']) && 'pending' === ($record['manifestApprovalStatus'] ?? '')) {
            $payload['nextApprovalUrl'] = $this->publication_approval_url($record['manifestApprovalUrl'], $post_id, $record, 'manifest');
        }
        $this->send_public_json(wp_json_encode($payload), false);
    }

    private function send_not_found() {
        status_header(404);
        // Let the public verifier read the actual 404 response. Without this,
        // a browser reports an opaque CORS failure for a simply missing or
        // withdrawn artifact.
        $this->send_verifier_cors_headers();
        header('Content-Type: application/json; charset=utf-8');
        echo wp_json_encode(array('error' => 'Publication artifact not found.'));
        exit;
    }

    public function add_meta_box() {
        foreach (array('post', 'page') as $post_type) {
            add_meta_box(
                'dovp-publication',
                __('DigitalOwnership publication evidence', 'digitalownership-publication-verification'),
                array($this, 'render_meta_box'),
                $post_type,
                'normal',
                'high'
            );
        }
    }

    public function register_editor_status_route() {
        register_rest_route('digitalownership-publication/v1', '/editor-status/(?P<id>\d+)', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'editor_status'),
            'permission_callback' => array($this, 'can_read_editor_status'),
            'args' => array(
                'id' => array(
                    'validate_callback' => static function ($value) {
                        return is_numeric($value) && absint($value) > 0;
                    },
                ),
            ),
        ));
    }

    public function can_read_editor_status($request) {
        $post = get_post(absint($request['id']));
        return $post
            && in_array($post->post_type, array('post', 'page'), true)
            && current_user_can('edit_post', $post->ID);
    }

    public function editor_status($request) {
        $post = get_post(absint($request['id']));
        if (!$post) {
            return new WP_Error('dovp_post_not_found', __('Publication not found.', 'digitalownership-publication-verification'), array('status' => 404));
        }
        ob_start();
        $this->render_meta_box($post);
        $html = (string) ob_get_clean();
        return rest_ensure_response(array(
            'enabled' => '1' === get_post_meta($post->ID, self::META_ENABLED, true),
            'postStatus' => sanitize_key($post->post_status),
            'html' => $html,
            'state' => hash('sha256', $html),
        ));
    }

    public function render_meta_box($post) {
        $enabled = '1' === get_post_meta($post->ID, self::META_ENABLED, true);
        $active_version = get_post_meta($post->ID, self::META_VERSION, true);
        $records = $this->publication_records($post->ID);
        $active_record = $this->active_record($post->ID);
        $candidate_version = get_post_meta($post->ID, self::META_CANDIDATE_VERSION, true);
        $candidate = $this->candidate_record($post->ID);
        $private_archive = $this->private_archive($post->ID);
        $revision_author_id = $this->revision_author_id($post->ID);
        $is_revision_author = $revision_author_id && $revision_author_id === get_current_user_id();
        $can_manage_fixed_versions = current_user_can(self::CAP_MANAGE_FIXED_VERSIONS);
        if ($candidate && $this->ensure_manifest_draft_token($candidate)) {
            if (!empty($candidate['manifestApprovalUrl'])) {
                $candidate['manifestApprovalUrl'] = $this->publication_approval_url($candidate['manifestApprovalUrl'], $post->ID, $candidate, 'manifest');
            }
            $records[$candidate_version] = $candidate;
            $this->save_publication_records($post->ID, $records);
        }
        $candidate_changed = $candidate && !$this->snapshot_matches_post($post, $candidate);
        $account_connection_ready = !$candidate || (bool) $this->linked_account_identity();
        $account_settings_url = admin_url('options-general.php?page=dovp-settings');
        $v2_approval_failure = current_user_can('manage_options') ? get_transient('dovp_v2_publication_approval_failure_' . get_current_user_id()) : '';

        wp_nonce_field('dovp_save_post', 'dovp_save_post_nonce');
        ?>
        <?php if ($active_record) : ?>
            <p><strong><?php esc_html_e('Public verification is active.', 'digitalownership-publication-verification'); ?></strong> <?php esc_html_e('Readers see the last registered fixed version, not ordinary editor changes.', 'digitalownership-publication-verification'); ?></p>
            <?php if (current_user_can('manage_options')) : ?>
                <p><a class="button button-secondary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_confirm_withdrawal&post_id=' . $post->ID), 'dovp_confirm_withdrawal_' . $post->ID)); ?>"><?php esc_html_e('Withdraw public verification', 'digitalownership-publication-verification'); ?></a></p>
                <p class="description"><?php esc_html_e('This is an administrator-only action. It requires a separate confirmation and does not erase a completed blockchain registration. Withdraw verification before moving this post to Trash.', 'digitalownership-publication-verification'); ?></p>
            <?php endif; ?>
        <?php else : ?>
            <p>
                <label>
                    <input type="checkbox" name="dovp_enabled" value="1" <?php checked($enabled); ?> />
                    <?php esc_html_e('Use a fixed, verifiable version of this publication and show its public verification link.', 'digitalownership-publication-verification'); ?>
                </label>
            </p>
            <p class="description">
                <?php esc_html_e('This checkbox does not register anything. After you save, it lets you create a private fixed version for administrator and account review. A new publication is made public only after its fixed content and evidence file are registered.', 'digitalownership-publication-verification'); ?>
            </p>
        <?php endif; ?>
        <?php if ($enabled) : ?>
            <?php $this->render_registration_progress($post->ID, $candidate, $active_record, $candidate_changed, $account_connection_ready); ?>
        <?php endif; ?>
        <?php if ($v2_approval_failure && $candidate && 'pending' === ($candidate['editorialStatus'] ?? '')) : ?>
            <div class="notice notice-error inline"><p><strong><?php esc_html_e('DigitalOwnership could not create the registration review.', 'digitalownership-publication-verification'); ?></strong> <?php echo esc_html($v2_approval_failure); ?></p></div>
        <?php endif; ?>
        <?php if ($candidate || $revision_author_id) : ?>
            <p class="description"><strong><?php esc_html_e('WordPress autosave notice:', 'digitalownership-publication-verification'); ?></strong> <?php esc_html_e('WordPress may show its standard autosave message while this private revision is open. It does not alter the registered public version or its evidence trail. Continue with the DigitalOwnership steps below.', 'digitalownership-publication-verification'); ?></p>
        <?php endif; ?>
        <?php if ($private_archive && current_user_can('manage_options')) : ?>
            <hr />
            <p><strong><?php esc_html_e('Private archived evidence', 'digitalownership-publication-verification'); ?></strong></p>
            <p class="description"><?php esc_html_e('These exact files are no longer public. Only WordPress administrators can download them.', 'digitalownership-publication-verification'); ?></p>
            <ul>
                <?php foreach ($private_archive as $archived_version => $entry) : ?>
                    <?php $has_content = is_array($entry) && isset($entry['contentBytes']); $has_manifest = is_array($entry) && isset($entry['manifestBytes']); ?>
                    <li>
                        <?php echo esc_html($archived_version); ?>
                        <?php if ($has_content) : ?>
                            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_download_archived_evidence&post_id=' . $post->ID . '&version=' . rawurlencode($archived_version) . '&artifact=content'), 'dovp_download_archived_evidence_' . $post->ID . '_' . $archived_version . '_content')); ?>"><?php esc_html_e('Download fixed JSON', 'digitalownership-publication-verification'); ?></a>
                        <?php endif; ?>
                        <?php if ($has_manifest) : ?>
                            &nbsp;|&nbsp;<a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_download_archived_evidence&post_id=' . $post->ID . '&version=' . rawurlencode($archived_version) . '&artifact=manifest'), 'dovp_download_archived_evidence_' . $post->ID . '_' . $archived_version . '_manifest')); ?>"><?php esc_html_e('Download evidence file', 'digitalownership-publication-verification'); ?></a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!$enabled) : ?>
            <p class="description"><strong><?php esc_html_e('Before registration: enable publication verification.', 'digitalownership-publication-verification'); ?></strong> <?php esc_html_e('Select the checkbox above and save this post. You can then create a private fixed version for review.', 'digitalownership-publication-verification'); ?></p>
        <?php elseif ($candidate_changed) : ?>
            <div class="notice notice-warning inline"><p><strong><?php esc_html_e('This post changed after its private fixed version was created.', 'digitalownership-publication-verification'); ?></strong> <?php esc_html_e('The old candidate cannot be approved or published. Create a new fixed version from the saved text.', 'digitalownership-publication-verification'); ?></p></div>
            <?php if ($active_record && $is_revision_author) : ?>
                <p><label for="dovp-author-revision-note-revised"><strong><?php esc_html_e('Internal note to Editor (optional)', 'digitalownership-publication-verification'); ?></strong></label><br /><textarea form="dovp-action-form" id="dovp-author-revision-note-revised" name="dovp_author_revision_note" rows="3" maxlength="500" style="width:100%; max-width:640px;"><?php echo esc_textarea($this->revision_author_note($post->ID)); ?></textarea><br /><span class="description"><?php esc_html_e('This is internal workflow communication. It is not published in the evidence file.', 'digitalownership-publication-verification'); ?></span></p>
                <p><button class="button button-primary dovp-requires-saved-post" data-dovp-requires-saved-post="1" type="submit" form="dovp-action-form" formmethod="post" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_submit_revision_to_editor&post_id=' . $post->ID), 'dovp_submit_revision_to_editor_' . $post->ID)); ?>"><?php esc_html_e('Submit revised draft to Editor', 'digitalownership-publication-verification'); ?></button></p>
            <?php endif; ?>
            <?php if ($can_manage_fixed_versions && (!$active_record || $this->revision_ready_for_editor($post->ID))) : ?>
                <p>
                    <a class="button button-primary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_generate_canonical&post_id=' . $post->ID), 'dovp_generate_canonical_' . $post->ID)); ?>">
                        <?php esc_html_e('Create a new private fixed version', 'digitalownership-publication-verification'); ?>
                    </a>
                </p>
            <?php else : ?>
                <p class="description"><?php echo esc_html($active_record ? __('The original author must submit the revised draft to an Editor before a replacement fixed version can be created.', 'digitalownership-publication-verification') : __('Ask an Editor or Administrator to create a replacement fixed version from the saved draft.', 'digitalownership-publication-verification')); ?></p>
            <?php endif; ?>
        <?php elseif ($candidate) : ?>
            <?php
            $editorial_status = sanitize_key($candidate['editorialStatus'] ?? 'draft');
            $content_completed = 'completed' === ($candidate['registrationStatus'] ?? '') && !empty($candidate['registrationResult']);
            $manifest_completed = !empty($candidate['manifestUrl']);
            $preview_url = $this->fixed_content_preview_url($candidate);
            $content_approval_terminal = in_array($candidate['approvalStatus'] ?? '', array('expired', 'rejected'), true)
                || ('v2' === ($candidate['registrationProtocol'] ?? '') && in_array($candidate['registrationStatus'] ?? '', array('expired', 'declined', 'failed'), true));
            $manifest_approval_terminal = in_array($candidate['manifestApprovalStatus'] ?? '', array('expired', 'rejected'), true);
            $candidate_content_path = $this->safe_storage_path($candidate['contentPath'] ?? '');
            $candidate_sha512 = $candidate_content_path && is_readable($candidate_content_path) ? hash_file('sha512', $candidate_content_path) : '';
            $manifest_draft_url = $this->manifest_draft_url($post->ID, $candidate);
            $manifest_preview_url = $this->manifest_draft_preview_url($post->ID, $candidate);
            $manifest_sha512 = strtolower(sanitize_text_field($candidate['manifestDraftSha512'] ?? ''));
            $is_candidate_author = absint($candidate['revisionAuthorId'] ?? 0) === get_current_user_id();
            $is_working_author = absint($candidate['workingAuthorId'] ?? 0) === get_current_user_id();
            $is_revision_candidate = 'revision' === ($candidate['publicationMode'] ?? '');
            ?>
            <hr />
            <p><strong><?php esc_html_e('Private fixed version:', 'digitalownership-publication-verification'); ?></strong> <?php echo esc_html($candidate_version); ?></p>
            <?php if (!$account_connection_ready) : ?>
                <div class="notice notice-warning inline"><p><strong><?php esc_html_e('DigitalOwnership account connection is no longer active.', 'digitalownership-publication-verification'); ?></strong> <?php esc_html_e('This private workflow is paused. WordPress cannot check, create, or continue account registration requests until the site is connected again. Any displayed pending status may be out of date; this notice does not change completed registrations or publish this version.', 'digitalownership-publication-verification'); ?></p><?php if (current_user_can('manage_options')) : ?><p><a href="<?php echo esc_url($account_settings_url); ?>"><?php esc_html_e('Reconnect or remove the WordPress account connection', 'digitalownership-publication-verification'); ?></a></p><?php else : ?><p><?php esc_html_e('Ask a WordPress administrator to restore or remove the account connection.', 'digitalownership-publication-verification'); ?></p><?php endif; ?></div>
            <?php endif; ?>
            <?php if (!$content_completed) : ?>
                <p><a class="button button-secondary" href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Read exact fixed version', 'digitalownership-publication-verification'); ?></a> <a href="<?php echo esc_url($this->content_review_url($candidate)); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open exact JSON', 'digitalownership-publication-verification'); ?></a></p>
            <?php endif; ?>
            <?php if (!$content_completed && $candidate_sha512) : ?>
                <p><strong><?php esc_html_e('Fixed-content SHA-512:', 'digitalownership-publication-verification'); ?></strong><br /><code><?php echo esc_html($candidate_sha512); ?></code></p>
            <?php endif; ?>
            <?php if ('declined' === $editorial_status && !empty($candidate['editorialDeclineFeedback'])) : ?>
                <div class="notice notice-warning inline"><p><strong><?php esc_html_e('Administrator feedback:', 'digitalownership-publication-verification'); ?></strong><br /><?php echo nl2br(esc_html($candidate['editorialDeclineFeedback'])); ?></p></div>
            <?php endif; ?>
            <?php if (in_array($editorial_status, array('draft', 'declined'), true) && (!empty($candidate['authorHandoffNote']) || !empty($candidate['editorHandoffNote'])) && ($is_candidate_author || $is_working_author || $is_revision_author || $can_manage_fixed_versions)) : ?>
                <details open><summary><?php esc_html_e('Internal editorial notes (not public)', 'digitalownership-publication-verification'); ?></summary>
                    <?php if (!empty($candidate['authorHandoffNote'])) : ?><p><strong><?php esc_html_e('Writer to Editor:', 'digitalownership-publication-verification'); ?></strong><br /><?php echo nl2br(esc_html($candidate['authorHandoffNote'])); ?></p><?php endif; ?>
                    <?php if (!empty($candidate['editorHandoffNote'])) : ?><p><strong><?php esc_html_e('Editor to Administrator:', 'digitalownership-publication-verification'); ?></strong><br /><?php echo nl2br(esc_html($candidate['editorHandoffNote'])); ?></p><?php endif; ?>
                </details>
            <?php endif; ?>
            <?php if ('draft' === $editorial_status || 'declined' === $editorial_status) : ?>
                <?php if ($is_candidate_author && $can_manage_fixed_versions) : ?>
                    <?php if ('declined' === $editorial_status) : ?><div class="notice notice-warning inline"><p><?php esc_html_e('An administrator declined the previous review. The author can revise the draft and submit it to an Editor again before you create a replacement fixed version.', 'digitalownership-publication-verification'); ?></p></div><?php endif; ?>
                    <h3><?php echo esc_html($is_revision_candidate ? __('Step 3: Submit for administrator review', 'digitalownership-publication-verification') : __('Step 2: Submit for administrator review', 'digitalownership-publication-verification')); ?></h3>
                    <p><?php esc_html_e('Submit this exact fixed version for a WordPress administrator to decide whether it may proceed to DigitalOwnership registration and publication.', 'digitalownership-publication-verification'); ?></p>
                    <?php
                    $history_candidates = $is_revision_candidate ? $this->public_history_candidates($post->ID, $candidate_version) : array();
                    $author_selected_versions = array_map(static function ($item) { return sanitize_key(is_array($item) ? ($item['version'] ?? '') : ''); }, is_array($candidate['authorRequestedPreviousVersions'] ?? null) ? $candidate['authorRequestedPreviousVersions'] : array());
                    if (!$author_selected_versions) $author_selected_versions = $this->default_public_history_version_ids($post->ID, $candidate_version);
                    ?>
                    <?php if ($history_candidates) : ?>
                        <fieldset>
                            <legend><strong><?php esc_html_e('Earlier public versions to disclose after publication', 'digitalownership-publication-verification'); ?></strong></legend>
                            <?php foreach ($history_candidates as $history_candidate) : ?>
                                <label style="display:block; margin:0.5em 0;"><input form="dovp-action-form" type="checkbox" name="dovp_previous_versions[]" value="<?php echo esc_attr($history_candidate['version']); ?>" <?php checked(in_array($history_candidate['version'], $author_selected_versions, true)); ?> /> <?php
                                /* translators: 1: fixed publication version identifier. 2: UTC registration timestamp. */
                                echo esc_html(sprintf(__('Version %1$s, registered %2$s UTC', 'digitalownership-publication-verification'), $history_candidate['version'], gmdate('Y-m-d H:i:s', strtotime($history_candidate['registeredAt']))));
                                ?></label>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endif; ?>
                    <?php if ($is_revision_candidate) : ?>
                        <p><label for="dovp-revision-note"><strong><?php esc_html_e('Public revision note (optional)', 'digitalownership-publication-verification'); ?></strong></label><br /><textarea form="dovp-action-form" id="dovp-revision-note" name="dovp_revision_note" rows="3" maxlength="500" style="width:100%; max-width:640px;"><?php echo esc_textarea($candidate['publicRevisionNote'] ?? $candidate['requestedRevisionNote'] ?? ''); ?></textarea><br /><span class="description"><?php esc_html_e('This is the only revision note published in the evidence file. Internal Writer, Editor, and Administrator notes are not public.', 'digitalownership-publication-verification'); ?></span></p>
                    <?php endif; ?>
                    <?php if ($account_connection_ready) : ?>
                        <p><button class="button button-primary" type="submit" form="dovp-action-form" formmethod="post" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_submit_editorial_review&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_submit_editorial_review_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Submit exact version for administrator review', 'digitalownership-publication-verification'); ?></button></p>
                    <?php else : ?>
                        <div class="notice notice-warning inline"><p><?php esc_html_e('DigitalOwnership account connection is not confirmed. A WordPress administrator must complete or cancel the pending account connection before this version can be submitted for review.', 'digitalownership-publication-verification'); ?></p><p><a href="<?php echo esc_url($account_settings_url); ?>"><?php esc_html_e('Open DigitalOwnership account connection settings', 'digitalownership-publication-verification'); ?></a></p></div>
                    <?php endif; ?>
                <?php elseif ('declined' === $editorial_status && ($is_working_author || $is_revision_author || $can_manage_fixed_versions)) : ?>
                    <div class="notice notice-warning inline"><p><?php esc_html_e('The administrator declined this fixed version. The Writer and Editor may revise the saved draft. After saving, the Writer can submit it to the Editor again and the Editor can create a replacement fixed version.', 'digitalownership-publication-verification'); ?></p></div>
                <?php elseif (current_user_can('manage_options')) : ?>
                    <?php if ('declined' === $editorial_status) : ?><div class="notice notice-warning inline"><p><?php esc_html_e('You declined the previous review. Nothing was registered or published. Ask an Editor to create and submit a new fixed version if they wish to continue.', 'digitalownership-publication-verification'); ?></p></div><?php else : ?><p class="description"><?php esc_html_e('Only the Editor or Administrator who created this private version can submit it for administrator review.', 'digitalownership-publication-verification'); ?></p><?php endif; ?>
                <?php else : ?>
                    <p class="description"><?php esc_html_e('An Editor or Administrator must submit this private version for administrator review.', 'digitalownership-publication-verification'); ?></p>
                <?php endif; ?>
                <?php if (current_user_can('manage_options')) : ?>
                    <p><a class="button button-secondary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_discard_unpublished_workflow&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_discard_unpublished_workflow_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Discard unpublished workflow', 'digitalownership-publication-verification'); ?></a></p>
                    <p class="description"><?php esc_html_e('This administrator action removes the unsubmitted or declined private workflow. No registration is requested and no credit is spent. You can then edit, trash, or delete the draft normally.', 'digitalownership-publication-verification'); ?></p>
                <?php endif; ?>
            <?php elseif ('pending' === $editorial_status) : ?>
                <h3><?php echo esc_html($is_revision_candidate ? __('Step 4: Administrator review', 'digitalownership-publication-verification') : __('Step 3: Administrator review', 'digitalownership-publication-verification')); ?></h3>
                <?php if (current_user_can('manage_options')) : ?>
                    <p><?php esc_html_e('Review the rendered fixed version and its SHA-512 fingerprint. Approval sends this exact private version to the linked DigitalOwnership account holder for registration review.', 'digitalownership-publication-verification'); ?></p>
                    <?php if (!empty($candidate['contentReviewOutcome'])) : ?>
                        <div class="notice notice-warning inline"><p><?php esc_html_e('The previous account review was not completed. No blockchain registration was made and no credit was spent. Approve to request another account review for the same fixed file, or decline to return it to the original author.', 'digitalownership-publication-verification'); ?></p></div>
                    <?php endif; ?>
                    <?php if (!empty($candidate['authorHandoffNote']) || !empty($candidate['editorHandoffNote'])) : ?>
                        <details open><summary><?php esc_html_e('Internal editorial notes (not public)', 'digitalownership-publication-verification'); ?></summary>
                            <?php if (!empty($candidate['authorHandoffNote'])) : ?><p><strong><?php esc_html_e('Writer to Editor:', 'digitalownership-publication-verification'); ?></strong><br /><?php echo nl2br(esc_html($candidate['authorHandoffNote'])); ?></p><?php endif; ?>
                            <?php if (!empty($candidate['editorHandoffNote'])) : ?><p><strong><?php esc_html_e('Editor to Administrator:', 'digitalownership-publication-verification'); ?></strong><br /><?php echo nl2br(esc_html($candidate['editorHandoffNote'])); ?></p><?php endif; ?>
                        </details>
                    <?php endif; ?>
                    <?php if (!empty($candidate['requestedRevisionNote'])) : ?><p><strong><?php esc_html_e('Public revision note:', 'digitalownership-publication-verification'); ?></strong><br /><?php echo nl2br(esc_html($candidate['requestedRevisionNote'])); ?></p><?php endif; ?>
                    <?php if (!empty($candidate['requestedPreviousVersions']) && is_array($candidate['requestedPreviousVersions'])) : ?>
                        <p><strong><?php esc_html_e('Earlier public versions selected for reader disclosure:', 'digitalownership-publication-verification'); ?></strong></p><ul>
                        <?php foreach ($candidate['requestedPreviousVersions'] as $previous) : ?>
                            <?php if (!is_array($previous) || empty($previous['version'])) continue; ?>
                            <li><?php echo esc_html($previous['version']); ?><?php if (!empty($previous['contentUrl'])) : ?> — <a href="<?php echo esc_url($this->public_content_preview_url($previous['contentUrl'])); ?>" target="_blank" rel="noopener"><?php esc_html_e('Read rendered version', 'digitalownership-publication-verification'); ?></a><?php endif; ?></li>
                        <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if (!$account_connection_ready) : ?>
                        <div class="notice notice-warning inline"><p><?php esc_html_e('DigitalOwnership account connection is not confirmed. Complete or cancel the pending connection before approving this version for registration.', 'digitalownership-publication-verification'); ?></p><p><a href="<?php echo esc_url($account_settings_url); ?>"><?php esc_html_e('Open DigitalOwnership account connection settings', 'digitalownership-publication-verification'); ?></a></p></div>
                    <?php endif; ?>
                    <p><?php if ($account_connection_ready) : ?><button class="button button-primary" data-dovp-action-submit="1" type="submit" form="dovp-action-form" formmethod="post" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_approve_editorial_review&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_approve_editorial_review_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Approve and request DigitalOwnership registration', 'digitalownership-publication-verification'); ?></button><?php endif; ?></p>
                    <details>
                        <summary><?php esc_html_e('Decline and return to team', 'digitalownership-publication-verification'); ?></summary>
                        <p><label for="dovp-decline-feedback"><strong><?php esc_html_e('Internal feedback for Writer and Editor (optional)', 'digitalownership-publication-verification'); ?></strong></label><br /><textarea form="dovp-action-form" id="dovp-decline-feedback" name="dovp_decline_feedback" rows="3" maxlength="1000" style="width:100%; max-width:640px;"></textarea><br /><span class="description"><?php esc_html_e('This feedback is internal and is never published in the evidence file.', 'digitalownership-publication-verification'); ?></span></p>
                        <p><button class="button button-secondary" data-dovp-action-submit="1" type="submit" form="dovp-action-form" formmethod="post" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_decline_editorial_review&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_decline_editorial_review_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Confirm decline and return to team', 'digitalownership-publication-verification'); ?></button></p>
                    </details>
                <?php else : ?>
                    <p><?php esc_html_e('This exact version is waiting for a WordPress administrator to approve or decline it.', 'digitalownership-publication-verification'); ?></p>
                <?php endif; ?>
            <?php else : ?>
                <h3>
                    <?php
                    if ($content_completed) {
                        echo esc_html($is_revision_candidate ? __('Step 6: Register evidence file and publish', 'digitalownership-publication-verification') : __('Step 5: Register evidence file and publish', 'digitalownership-publication-verification'));
                    } else {
                        echo esc_html($is_revision_candidate ? __('Step 5: Register fixed content', 'digitalownership-publication-verification') : __('Step 4: Register fixed content', 'digitalownership-publication-verification'));
                    }
                    ?>
                </h3>
                <?php $manifest_credit_blocked = $content_completed && !$manifest_completed && 'insufficient_credits' === ($candidate['manifestRegistrationStatus'] ?? ''); ?>
                <?php if (!$account_connection_ready) : ?>
                    <p><?php esc_html_e('Registration status is not being checked while the account connection is inactive.', 'digitalownership-publication-verification'); ?></p>
                <?php elseif ($manifest_credit_blocked) : ?>
                    <div class="notice notice-warning inline">
                        <p><strong><?php esc_html_e('No registrations available for the evidence file.', 'digitalownership-publication-verification'); ?></strong> <?php esc_html_e('The fixed content is already registered. Once the linked account has a credit or monthly allowance available, refresh the status to request approval for the evidence file.', 'digitalownership-publication-verification'); ?></p>
                        <p><a class="button button-secondary" href="<?php echo esc_url($this->account_url()); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open DigitalOwnership account to check available registrations', 'digitalownership-publication-verification'); ?></a></p>
                    </div>
                <?php elseif (!current_user_can('manage_options')) : ?>
                    <?php if ($content_completed && $manifest_completed) : ?>
                        <p><?php esc_html_e('Both registrations are complete. WordPress is publishing this exact reviewed version now.', 'digitalownership-publication-verification'); ?></p>
                    <?php else : ?>
                        <p><?php esc_html_e('A WordPress administrator coordinates the DigitalOwnership account review for this approved version.', 'digitalownership-publication-verification'); ?></p>
                        <p><strong><?php esc_html_e('Registration status:', 'digitalownership-publication-verification'); ?></strong> <?php echo esc_html($content_completed ? ($candidate['manifestRegistrationStatus'] ?? $candidate['manifestApprovalStatus'] ?? 'being prepared') : ($candidate['registrationStatus'] ?? $candidate['approvalStatus'] ?? 'pending')); ?></p>
                    <?php endif; ?>
                <?php elseif (!$content_completed) : ?>
                    <p><?php esc_html_e('The WordPress administrator approved this version. The DigitalOwnership account holder must now approve registration of this exact fixed file.', 'digitalownership-publication-verification'); ?></p>
                    <?php if (!empty($candidate['approvalUrl']) && 'pending' === ($candidate['approvalStatus'] ?? '')) : ?><p><a class="button button-primary" href="<?php echo esc_url($candidate['approvalUrl']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open account review and approve fixed version', 'digitalownership-publication-verification'); ?></a></p><?php endif; ?>
                    <?php if ('v2' === ($candidate['registrationProtocol'] ?? '') && !empty($candidate['v2PreparedArtifact']['v2']['request'])) : ?>
                        <div class="notice notice-info inline"><p><?php esc_html_e('Browser Approval device: use “Open account review and approve fixed version” above. Review the linked fixed JSON and SHA-512, unlock the Approval device there, and approve the registration. Return here afterwards and refresh the status.', 'digitalownership-publication-verification'); ?></p></div>
                        <details><summary><?php esc_html_e('CLI Approval-device alternative', 'digitalownership-publication-verification'); ?></summary>
                            <p class="description"><?php esc_html_e('Use this only when the account holder approves from the DigitalOwnership CLI. Do not upload this request to “Authorize a CLI or pipeline device” on the account page: that control is only for adding devices.', 'digitalownership-publication-verification'); ?></p>
                            <p><button class="button button-secondary" data-dovp-action-submit="1" type="submit" form="dovp-action-form" formmethod="post" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_download_v2_registration_request&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_download_v2_registration_request_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Download V2 approval request', 'digitalownership-publication-verification'); ?></button></p>
                            <p><label for="dovp-v2-registration-approval"><?php esc_html_e('CLI Approval-signed JSON', 'digitalownership-publication-verification'); ?></label><br /><input id="dovp-v2-registration-approval" form="dovp-action-form" type="file" name="dovp_v2_registration_approval" accept="application/json,.json" /></p>
                            <p><button class="button button-primary" data-dovp-action-submit="1" type="submit" form="dovp-action-form" formenctype="multipart/form-data" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_submit_v2_registration_approval&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_submit_v2_registration_approval_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Submit CLI approval JSON', 'digitalownership-publication-verification'); ?></button></p>
                        </details>
                    <?php endif; ?>
                    <?php if ($content_approval_terminal) : ?>
                        <div class="notice notice-warning inline"><p><?php esc_html_e('The account review expired or was declined. The fixed version and its SHA-512 have not changed.', 'digitalownership-publication-verification'); ?></p></div>
                        <?php if (current_user_can('manage_options')) : ?>
                            <p><button class="button button-primary" type="submit" form="dovp-action-form" formmethod="post" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_return_content_review&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_return_content_review_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Return to administrator review', 'digitalownership-publication-verification'); ?></button></p>
                            <p class="description"><?php esc_html_e('No registration was made. The administrator can request another account review for this unchanged file or return it to the author.', 'digitalownership-publication-verification'); ?></p>
                        <?php else : ?>
                            <p class="description"><?php esc_html_e('Ask a WordPress administrator to return this unchanged fixed version to administrator review.', 'digitalownership-publication-verification'); ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <p><strong><?php esc_html_e('Registration status:', 'digitalownership-publication-verification'); ?></strong> <?php echo esc_html($candidate['registrationStatus'] ?? $candidate['approvalStatus'] ?? 'pending'); ?></p>
                <?php elseif (!$manifest_completed) : ?>
                    <p><?php esc_html_e('The fixed content is registered. The plugin has prepared the separate evidence file automatically. The account holder must approve that exact file before this version can be published.', 'digitalownership-publication-verification'); ?></p>
                    <details>
                        <summary><?php esc_html_e('Check the already registered fixed content', 'digitalownership-publication-verification'); ?></summary>
                        <p class="description"><?php esc_html_e('Confirm that the evidence JSON below identifies this exact fixed-content JSON.', 'digitalownership-publication-verification'); ?></p>
                        <p><a class="button button-secondary" href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Read fixed content', 'digitalownership-publication-verification'); ?></a> <a href="<?php echo esc_url($this->content_review_url($candidate)); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open fixed-content JSON', 'digitalownership-publication-verification'); ?></a></p>
                        <?php if ($candidate_sha512) : ?><p><strong><?php esc_html_e('Fixed-content SHA-512:', 'digitalownership-publication-verification'); ?></strong><br /><code><?php echo esc_html($candidate_sha512); ?></code></p><?php endif; ?>
                    </details>
                    <?php if ($manifest_preview_url && $manifest_draft_url && preg_match('/^[a-f0-9]{128}$/', $manifest_sha512)) : ?>
                        <p><a class="button button-secondary" href="<?php echo esc_url($manifest_preview_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Read evidence file', 'digitalownership-publication-verification'); ?></a> <a href="<?php echo esc_url($manifest_draft_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open exact evidence JSON', 'digitalownership-publication-verification'); ?></a></p>
                        <p><strong><?php esc_html_e('Evidence-file SHA-512:', 'digitalownership-publication-verification'); ?></strong><br /><code><?php echo esc_html($manifest_sha512); ?></code></p>
                    <?php endif; ?>
                    <?php if (!empty($candidate['manifestApprovalUrl']) && 'pending' === ($candidate['manifestApprovalStatus'] ?? '')) : ?><p><a class="button button-primary" href="<?php echo esc_url($candidate['manifestApprovalUrl']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open account review and approve evidence file', 'digitalownership-publication-verification'); ?></a></p><?php endif; ?>
                    <?php if ('v2' === ($candidate['registrationProtocol'] ?? '') && !empty($candidate['v2ManifestPreparedArtifact']['v2']['request'])) : ?>
                        <div class="notice notice-info inline"><p><?php esc_html_e('Browser Approval device: use “Open account review and approve evidence file” above. Review the linked evidence JSON and SHA-512, unlock the Approval device there, and approve the registration. Return here afterwards and refresh the status.', 'digitalownership-publication-verification'); ?></p></div>
                        <details><summary><?php esc_html_e('CLI Approval-device alternative', 'digitalownership-publication-verification'); ?></summary>
                            <p class="description"><?php esc_html_e('Use this only when the account holder approves from the DigitalOwnership CLI. Do not upload this request to “Authorize a CLI or pipeline device” on the account page: that control is only for adding devices.', 'digitalownership-publication-verification'); ?></p>
                            <p><button class="button button-secondary" data-dovp-action-submit="1" type="submit" form="dovp-action-form" formmethod="post" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_download_v2_registration_request&artifact=manifest&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_download_v2_registration_request_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Download V2 evidence-file request', 'digitalownership-publication-verification'); ?></button></p>
                            <p><label for="dovp-v2-manifest-approval"><?php esc_html_e('CLI evidence-file Approval-signed JSON', 'digitalownership-publication-verification'); ?></label><br /><input id="dovp-v2-manifest-approval" form="dovp-action-form" type="file" name="dovp_v2_registration_approval" accept="application/json,.json" /></p>
                            <p><button class="button button-primary" data-dovp-action-submit="1" type="submit" form="dovp-action-form" formenctype="multipart/form-data" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_submit_v2_registration_approval&artifact=manifest&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_submit_v2_registration_approval_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Submit CLI approval JSON', 'digitalownership-publication-verification'); ?></button></p>
                        </details>
                    <?php endif; ?>
                    <?php if ($manifest_approval_terminal) : ?>
                        <div class="notice notice-warning inline"><p><?php esc_html_e('The evidence-file account review expired or was declined. The prepared evidence file and its SHA-512 have not changed.', 'digitalownership-publication-verification'); ?></p></div>
                        <?php if (current_user_can('manage_options')) : ?>
                            <p><button class="button button-primary" type="submit" form="dovp-action-form" formmethod="post" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_request_manifest_approval&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_request_manifest_approval_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Request a new evidence-file review', 'digitalownership-publication-verification'); ?></button></p>
                            <p class="description"><?php esc_html_e('This creates a new review link for the same evidence file. It does not change the file or spend a credit.', 'digitalownership-publication-verification'); ?></p>
                        <?php else : ?>
                            <p class="description"><?php esc_html_e('Ask a WordPress administrator to request a new evidence-file review for this unchanged file.', 'digitalownership-publication-verification'); ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <p><strong><?php esc_html_e('Evidence-file status:', 'digitalownership-publication-verification'); ?></strong> <?php echo esc_html($candidate['manifestRegistrationStatus'] ?? $candidate['manifestApprovalStatus'] ?? 'being prepared'); ?></p>
                    <?php if (!empty($candidate['manifestRegistrationError'])) : ?>
                        <div class="notice notice-error inline"><p><strong><?php esc_html_e('Evidence-file completion needs attention.', 'digitalownership-publication-verification'); ?></strong> <?php echo esc_html($candidate['manifestRegistrationError']); ?></p></div>
                    <?php endif; ?>
                <?php else : ?>
                    <p><?php esc_html_e('Both registrations are complete. WordPress is publishing this exact reviewed version now.', 'digitalownership-publication-verification'); ?></p>
                <?php endif; ?>
                <?php if (!empty($candidate['publicationError'])) : ?>
                    <div class="notice notice-error inline"><p><strong><?php esc_html_e('WordPress could not publish this completed version.', 'digitalownership-publication-verification'); ?></strong> <?php echo esc_html($candidate['publicationError']); ?></p></div>
                <?php endif; ?>
                <?php if ($account_connection_ready) : ?>
                    <p><a class="button button-secondary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_refresh_publication_approval&post_id=' . $post->ID . '&version=' . rawurlencode($candidate_version)), 'dovp_refresh_publication_approval_' . $post->ID . '_' . $candidate_version)); ?>"><?php esc_html_e('Refresh registration and publication status', 'digitalownership-publication-verification'); ?></a></p>
                <?php endif; ?>
            <?php endif; ?>
        <?php elseif ($active_record) : ?>
            <hr />
            <div class="notice notice-success inline"><p><strong><?php esc_html_e('Registration complete.', 'digitalownership-publication-verification'); ?></strong> <?php esc_html_e('Readers see the registered fixed version. Create a new private fixed version before releasing a revision.', 'digitalownership-publication-verification'); ?></p></div>
            <?php if ($revision_author_id && $is_revision_author && !$this->revision_ready_for_editor($post->ID)) : ?>
                <p><?php esc_html_e('Save the private changes you want reviewed. Then submit this revision to an Editor. The public fixed version remains unchanged.', 'digitalownership-publication-verification'); ?></p>
                <p><label for="dovp-author-revision-note"><strong><?php esc_html_e('Internal note to Editor (optional)', 'digitalownership-publication-verification'); ?></strong></label><br /><textarea form="dovp-action-form" id="dovp-author-revision-note" name="dovp_author_revision_note" rows="3" maxlength="500" style="width:100%; max-width:640px;"><?php echo esc_textarea($this->revision_author_note($post->ID)); ?></textarea><br /><span class="description"><?php esc_html_e('This is internal workflow communication. It is not published in the evidence file.', 'digitalownership-publication-verification'); ?></span></p>
                <?php $author_history_candidates = $this->public_history_candidates($post->ID, ''); $author_selected_versions = $this->revision_previous_versions($post->ID); ?>
                <?php if ($author_history_candidates) : ?>
                    <fieldset>
                        <legend><strong><?php esc_html_e('Earlier public versions to disclose (optional)', 'digitalownership-publication-verification'); ?></strong></legend>
                        <p class="description"><?php esc_html_e('Select earlier public versions that should be linked from the new publication. The Editor can confirm or change this selection.', 'digitalownership-publication-verification'); ?></p>
                        <?php foreach ($author_history_candidates as $history_candidate) : ?>
                            <?php
                            /* translators: 1: fixed publication version identifier. 2: UTC registration timestamp. */
                            $history_label = sprintf(__('Version %1$s, registered %2$s UTC', 'digitalownership-publication-verification'), $history_candidate['version'], gmdate('Y-m-d H:i:s', strtotime($history_candidate['registeredAt'])));
                            ?>
                            <label style="display:block; margin:0.5em 0;"><input form="dovp-action-form" type="checkbox" name="dovp_author_previous_versions[]" value="<?php echo esc_attr($history_candidate['version']); ?>" <?php checked(in_array($history_candidate['version'], $author_selected_versions, true)); ?> /> <?php echo esc_html($history_label); ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endif; ?>
                <p><button class="button button-primary dovp-requires-saved-post" data-dovp-requires-saved-post="1" type="submit" form="dovp-action-form" formmethod="post" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_submit_revision_to_editor&post_id=' . $post->ID), 'dovp_submit_revision_to_editor_' . $post->ID)); ?>"><?php esc_html_e('Submit revision to Editor', 'digitalownership-publication-verification'); ?></button> <a class="button button-secondary dovp-requires-saved-post" data-dovp-requires-saved-post="1" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_cancel_revision&post_id=' . $post->ID), 'dovp_cancel_revision_' . $post->ID)); ?>"><?php esc_html_e('Pause private revision', 'digitalownership-publication-verification'); ?></a></p>
            <?php elseif ($revision_author_id && $is_revision_author && $this->revision_ready_for_editor($post->ID)) : ?>
                <div class="notice notice-success inline"><p><strong><?php esc_html_e('Revision submitted to Editor.', 'digitalownership-publication-verification'); ?></strong> <?php esc_html_e('The Editor can now edit the saved private draft and create the next fixed version. The earlier public version remains unchanged.', 'digitalownership-publication-verification'); ?></p></div>
            <?php elseif ($revision_author_id && $can_manage_fixed_versions && $this->revision_ready_for_editor($post->ID)) : ?>
                <p><strong><?php esc_html_e('Editor handoff', 'digitalownership-publication-verification'); ?></strong> <?php esc_html_e('The author submitted this private revision to you. Edit the post normally, then select WordPress’s Update button. The earlier public version remains visible while you work.', 'digitalownership-publication-verification'); ?></p>
                <?php if ($this->revision_author_note($post->ID)) : ?>
                    <p><strong><?php esc_html_e('Author’s submitted revision note:', 'digitalownership-publication-verification'); ?></strong><br /><?php echo nl2br(esc_html($this->revision_author_note($post->ID))); ?></p>
                <?php endif; ?>
                <p><label for="dovp-editor-revision-note"><strong><?php esc_html_e('Internal note to Administrator (optional)', 'digitalownership-publication-verification'); ?></strong></label><br /><textarea form="dovp-action-form" id="dovp-editor-revision-note" name="dovp_editor_revision_note" rows="3" maxlength="500" style="width:100%; max-width:640px;"></textarea><br /><span class="description"><?php esc_html_e('This is internal workflow communication. Add any public revision note at the next step after fixing the version. Save content before continuing.', 'digitalownership-publication-verification'); ?></span></p>
                <p><button class="button button-primary dovp-requires-saved-post" data-dovp-requires-saved-post="1" type="submit" form="dovp-action-form" formmethod="post" formnovalidate formaction="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_generate_canonical&post_id=' . $post->ID), 'dovp_generate_canonical_' . $post->ID)); ?>"><?php esc_html_e('Create fixed version for administrator review', 'digitalownership-publication-verification'); ?></button></p>
            <?php elseif ($revision_author_id) : ?>
                <p class="description"><?php esc_html_e('A private revision is open. The public fixed version remains unchanged. The Editor can create a fixed version after the author submits the revision.', 'digitalownership-publication-verification'); ?></p>
            <?php elseif (get_current_user_id() === (int) $post->post_author) : ?>
                <p><a class="button button-primary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_start_revision&post_id=' . $post->ID), 'dovp_start_revision_' . $post->ID)); ?>"><?php esc_html_e('Start private revision', 'digitalownership-publication-verification'); ?></a></p>
                <p class="description"><?php esc_html_e('Start a revision before editing. Until then, ordinary saves cannot change the working source of this verified publication.', 'digitalownership-publication-verification'); ?></p>
            <?php else : ?>
                <p class="description"><?php esc_html_e('Only the original author can start a private revision. Administrators review and approve submitted fixed versions but cannot silently change them.', 'digitalownership-publication-verification'); ?></p>
            <?php endif; ?>
            <p><a class="button button-secondary" href="<?php echo esc_url($this->verification_url($active_record['manifestUrl'])); ?>" target="_blank" rel="noopener"><?php esc_html_e('Verify live version', 'digitalownership-publication-verification'); ?></a></p>
        <?php elseif ($can_manage_fixed_versions) : ?>
            <p><a class="button button-primary dovp-requires-saved-post" data-dovp-requires-saved-post="1" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_generate_canonical&post_id=' . $post->ID), 'dovp_generate_canonical_' . $post->ID)); ?>"><?php esc_html_e('Step 1: Fix saved content for review', 'digitalownership-publication-verification'); ?></a></p>
            <p class="description"><?php esc_html_e('This does not spend a credit and does not publish the post. It creates the exact saved version that this Editor or Administrator can submit for review.', 'digitalownership-publication-verification'); ?></p>
        <?php else : ?>
            <p class="description"><?php esc_html_e('An Editor or Administrator must create the fixed version from this saved draft before it can be reviewed.', 'digitalownership-publication-verification'); ?></p>
        <?php endif; ?>
        <?php if (current_user_can('manage_options')) : ?>
            <?php $unpublished_history = $this->unpublished_workflow_records($post->ID, $candidate_version); ?>
            <?php if ($unpublished_history) : ?>
                <details>
                    <summary><strong><?php esc_html_e('Older unpublished workflows', 'digitalownership-publication-verification'); ?></strong></summary>
                    <p class="description"><?php esc_html_e('These are never registered or public. Discarding one removes its private fixed files only; it cannot affect completed public evidence.', 'digitalownership-publication-verification'); ?></p>
                    <ul>
                    <?php foreach ($unpublished_history as $history_version => $history_record) : ?>
                        <li><code><?php echo esc_html($history_version); ?></code> — <?php echo esc_html($history_record['editorialStatus']); ?>
                            <?php if (!empty($history_record['editorialDeclineFeedback'])) : ?><br /><em><?php echo nl2br(esc_html($history_record['editorialDeclineFeedback'])); ?></em><?php endif; ?>
                            <?php if (!empty($history_record['contentPath'])) : ?>
                                <br /><a href="<?php echo esc_url($this->fixed_content_preview_url($history_record)); ?>" target="_blank" rel="noopener"><?php esc_html_e('Read rendered fixed version', 'digitalownership-publication-verification'); ?></a>
                                &nbsp;|&nbsp;<a href="<?php echo esc_url($this->content_review_url($history_record)); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open fixed JSON', 'digitalownership-publication-verification'); ?></a>
                            <?php endif; ?>
                            <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=dovp_discard_unpublished_workflow&post_id=' . $post->ID . '&version=' . rawurlencode($history_version)), 'dovp_discard_unpublished_workflow_' . $post->ID . '_' . $history_version)); ?>"><?php esc_html_e('Discard', 'digitalownership-publication-verification'); ?></a>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($records) : ?>
            <?php
            $version_history = $records;
            uksort($version_history, static function ($left, $right) {
                return strcmp((string) $right, (string) $left);
            });
            ?>
            <hr />
            <p><strong><?php esc_html_e('Publication version history', 'digitalownership-publication-verification'); ?></strong></p>
            <p class="description"><?php esc_html_e('Each link identifies a distinct fixed version. The active version is shown first; earlier public versions remain available as historical evidence.', 'digitalownership-publication-verification'); ?></p>
            <ul>
                <?php foreach ($version_history as $history_version => $history_record) : ?>
                    <?php
                    if (!is_array($history_record) || !$this->record_is_publicly_released($history_record)) continue;
                    $created_at = sanitize_text_field($history_record['createdAt'] ?? '');
                    $created_timestamp = false === strtotime($created_at) ? 0 : strtotime($created_at);
                    $registration = is_array($history_record['registrationResult'] ?? null) ? $history_record['registrationResult'] : array();
                    $registered_at = sanitize_text_field($registration['registeredAt'] ?? '');
                    if (ctype_digit($registered_at)) $registered_at = gmdate('c', (int) $registered_at);
                    $registered_timestamp = false === strtotime($registered_at) ? 0 : strtotime($registered_at);
                    ?>
                    <li>
                        <strong><?php echo esc_html($history_version); ?></strong><?php if ($history_version === $active_version) : ?> <?php esc_html_e('(active)', 'digitalownership-publication-verification'); ?><?php endif; ?>
                        <?php if ($created_timestamp) : ?>
                            <?php /* translators: %s: UTC fixed-version timestamp. */ ?>
                            <?php echo esc_html(sprintf(__(' - fixed %s UTC', 'digitalownership-publication-verification'), gmdate('Y-m-d H:i:s', $created_timestamp))); ?>
                        <?php endif; ?>
                        <?php if ($registered_timestamp) : ?>
                            <?php /* translators: %s: UTC registration timestamp. */ ?>
                            <?php echo esc_html(sprintf(__(' - registered %s UTC', 'digitalownership-publication-verification'), gmdate('Y-m-d H:i:s', $registered_timestamp))); ?>
                        <?php endif; ?>
                        <br />
                        <?php if (!empty($history_record['contentUrl'])) : ?>
                            <a href="<?php echo esc_url($this->public_content_preview_url($history_record['contentUrl'])); ?>" target="_blank" rel="noopener"><?php esc_html_e('Read rendered version', 'digitalownership-publication-verification'); ?></a>
                        <?php endif; ?>
                        <?php if (!empty($history_record['manifestUrl'])) : ?>
                            <?php if (!empty($history_record['contentUrl'])) : ?>&nbsp;|&nbsp;<?php endif; ?>
                            <a href="<?php echo esc_url($history_record['manifestUrl']); ?>" target="_blank" rel="noopener"><?php esc_html_e('View evidence manifest', 'digitalownership-publication-verification'); ?></a>
                        <?php endif; ?>
                        <?php if (sanitize_key($history_version) === sanitize_key($active_version) && get_permalink($post->ID)) : ?>
                            <?php if (!empty($history_record['contentUrl']) || !empty($history_record['manifestUrl'])) : ?>&nbsp;|&nbsp;<?php endif; ?>
                            <a href="<?php echo esc_url(get_permalink($post->ID)); ?>" target="_blank" rel="noopener"><?php esc_html_e('View live article', 'digitalownership-publication-verification'); ?></a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php
    }

    private function render_registration_progress($post_id, $candidate, $active_record, $candidate_changed, $account_connection_ready = true) {
        $has_candidate = is_array($candidate);
        $editorial_status = $has_candidate ? sanitize_key($candidate['editorialStatus'] ?? 'draft') : '';
        $content_complete = $has_candidate && 'completed' === ($candidate['registrationStatus'] ?? '') && !empty($candidate['registrationResult']);
        $manifest_complete = $has_candidate && !empty($candidate['manifestUrl']);
        $manifest_credit_blocked = $content_complete && !$manifest_complete && 'insufficient_credits' === ($candidate['manifestRegistrationStatus'] ?? '');
        $steps = array();

        if ($active_record && !$has_candidate && $this->revision_author_id($post_id)) {
            $revision_submitted = $this->revision_ready_for_editor($post_id);
            $steps = array(
                array('title' => __('Author submits revision to Editor', 'digitalownership-publication-verification'), 'status' => $revision_submitted ? __('Complete', 'digitalownership-publication-verification') : __('Action needed', 'digitalownership-publication-verification'), 'detail' => $revision_submitted ? __('The Writer handed the saved private revision to an Editor.', 'digitalownership-publication-verification') : __('The Writer must submit the saved private revision to an Editor.', 'digitalownership-publication-verification')),
                array('title' => __('Create fixed version', 'digitalownership-publication-verification'), 'status' => $revision_submitted ? __('Action needed', 'digitalownership-publication-verification') : __('Waiting', 'digitalownership-publication-verification'), 'detail' => $revision_submitted ? __('The Editor can edit the private draft and create the next fixed version.', 'digitalownership-publication-verification') : __('Available after the Writer submits the revision to an Editor.', 'digitalownership-publication-verification')),
                array('title' => __('Submit for administrator review', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('Available after a new fixed version is created.', 'digitalownership-publication-verification')),
                array('title' => __('Administrator review', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('Available after an Editor or Administrator submits the fixed version.', 'digitalownership-publication-verification')),
                array('title' => __('Register fixed content', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('Available after administrator approval.', 'digitalownership-publication-verification')),
                array('title' => __('Register evidence file and publish', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('Available after fixed-content registration.', 'digitalownership-publication-verification')),
            );
        } elseif ($active_record && !$has_candidate) {
            $steps = array(
                array('title' => __('Create fixed version', 'digitalownership-publication-verification'), 'status' => __('Complete', 'digitalownership-publication-verification'), 'detail' => __('The published page is rendered from this fixed version.', 'digitalownership-publication-verification')),
                array('title' => __('Submit for administrator review', 'digitalownership-publication-verification'), 'status' => __('Complete', 'digitalownership-publication-verification'), 'detail' => __('The author submitted this exact version.', 'digitalownership-publication-verification')),
                array('title' => __('Administrator review', 'digitalownership-publication-verification'), 'status' => __('Complete', 'digitalownership-publication-verification'), 'detail' => __('A WordPress administrator approved this version.', 'digitalownership-publication-verification')),
                array('title' => __('Register fixed content', 'digitalownership-publication-verification'), 'status' => __('Complete', 'digitalownership-publication-verification'), 'detail' => __('The DigitalOwnership account holder approved the fixed file.', 'digitalownership-publication-verification')),
                array('title' => __('Register evidence file and publish', 'digitalownership-publication-verification'), 'status' => __('Complete', 'digitalownership-publication-verification'), 'detail' => __('Readers can now verify the public version.', 'digitalownership-publication-verification')),
            );
        } elseif ($candidate_changed) {
            $is_revision_candidate = 'revision' === ($candidate['publicationMode'] ?? '');
            $steps = $is_revision_candidate ? array(
                array('title' => __('Author submits revision to Editor', 'digitalownership-publication-verification'), 'status' => __('Action needed', 'digitalownership-publication-verification'), 'detail' => __('The Writer must resubmit the revised saved draft to an Editor.', 'digitalownership-publication-verification')),
            ) : array();
            $steps = array_merge($steps, array(
                array('title' => __('Create fixed version', 'digitalownership-publication-verification'), 'status' => $is_revision_candidate ? __('Waiting', 'digitalownership-publication-verification') : __('Action needed', 'digitalownership-publication-verification'), 'detail' => $is_revision_candidate ? __('Available after the Writer resubmits the revision to an Editor.', 'digitalownership-publication-verification') : __('The saved post changed, so create a new fixed version.', 'digitalownership-publication-verification')),
                array('title' => __('Submit for administrator review', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('Available after a new fixed version is created.', 'digitalownership-publication-verification')),
                array('title' => __('Administrator review', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('Available after an Editor or Administrator submits the fixed version.', 'digitalownership-publication-verification')),
                array('title' => __('Register fixed content', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('Available after administrator approval.', 'digitalownership-publication-verification')),
                array('title' => __('Register evidence file and publish', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('Available after fixed-content registration.', 'digitalownership-publication-verification')),
            ));
        } elseif (!$has_candidate) {
            $steps = array(
                array('title' => __('Create fixed version', 'digitalownership-publication-verification'), 'status' => __('Action needed', 'digitalownership-publication-verification'), 'detail' => __('Create the exact saved version for review.', 'digitalownership-publication-verification')),
                array('title' => __('Submit for administrator review', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('The Editor or Administrator who created the fixed version submits it.', 'digitalownership-publication-verification')),
                array('title' => __('Administrator review', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('A WordPress administrator reviews the submitted fixed version.', 'digitalownership-publication-verification')),
                array('title' => __('Register fixed content', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('The account holder approves the fixed file.', 'digitalownership-publication-verification')),
                array('title' => __('Register evidence file and publish', 'digitalownership-publication-verification'), 'status' => __('Waiting', 'digitalownership-publication-verification'), 'detail' => __('The account holder approves the evidence file before publication.', 'digitalownership-publication-verification')),
            );
        } else {
            $submitted = !in_array($editorial_status, array('draft', 'declined'), true);
            $administrator_approved = in_array($editorial_status, array('approved', 'published'), true);
            $steps = ('revision' === ($candidate['publicationMode'] ?? '')) ? array(
                array(
                    'title' => __('Author submits revision to Editor', 'digitalownership-publication-verification'),
                    'status' => __('Complete', 'digitalownership-publication-verification'),
                    'detail' => __('The Writer handed the saved private revision to an Editor.', 'digitalownership-publication-verification'),
                ),
            ) : array();
            $steps = array_merge($steps, array(
                array('title' => __('Create fixed version', 'digitalownership-publication-verification'), 'status' => __('Complete', 'digitalownership-publication-verification'), 'detail' => __('A private fixed version is ready for review.', 'digitalownership-publication-verification')),
                array(
                    'title' => __('Submit for administrator review', 'digitalownership-publication-verification'),
                    'status' => $submitted ? __('Complete', 'digitalownership-publication-verification') : __('Action needed', 'digitalownership-publication-verification'),
                    'detail' => $submitted ? __('An Editor or Administrator submitted this exact version.', 'digitalownership-publication-verification') : __('The Editor or Administrator who created this fixed version must submit it for review.', 'digitalownership-publication-verification'),
                ),
                array(
                    'title' => __('Administrator review', 'digitalownership-publication-verification'),
                    'status' => $administrator_approved ? __('Complete', 'digitalownership-publication-verification') : ('pending' === $editorial_status ? __('Action needed', 'digitalownership-publication-verification') : __('Waiting', 'digitalownership-publication-verification')),
                    'detail' => $administrator_approved ? __('A WordPress administrator approved this version.', 'digitalownership-publication-verification') : ('pending' === $editorial_status ? __('Waiting for a WordPress administrator to approve or decline.', 'digitalownership-publication-verification') : __('Available after an Editor or Administrator submits the fixed version.', 'digitalownership-publication-verification')),
                ),
                array(
                    'title' => __('Register fixed content', 'digitalownership-publication-verification'),
                    'status' => $content_complete ? __('Complete', 'digitalownership-publication-verification') : ($administrator_approved ? __('Action needed', 'digitalownership-publication-verification') : __('Waiting', 'digitalownership-publication-verification')),
                    'detail' => $content_complete ? __('The fixed file is registered.', 'digitalownership-publication-verification') : ($administrator_approved ? __('Waiting for the DigitalOwnership account holder to approve the fixed file.', 'digitalownership-publication-verification') : __('Available after administrator approval.', 'digitalownership-publication-verification')),
                ),
                array(
                    'title' => __('Register evidence file and publish', 'digitalownership-publication-verification'),
                    'status' => $manifest_complete ? __('Complete', 'digitalownership-publication-verification') : ($manifest_credit_blocked ? __('Paused', 'digitalownership-publication-verification') : ($content_complete ? __('Action needed', 'digitalownership-publication-verification') : __('Waiting', 'digitalownership-publication-verification'))),
                    'detail' => $manifest_complete ? __('WordPress is completing publication of this exact version.', 'digitalownership-publication-verification') : ($manifest_credit_blocked ? __('The linked account has no credit or monthly allowance available for the evidence file.', 'digitalownership-publication-verification') : ($content_complete ? __('Waiting for the account holder to approve the evidence file.', 'digitalownership-publication-verification') : __('Available after fixed-content registration.', 'digitalownership-publication-verification'))),
                ),
            ));
        }
        if ($has_candidate && !$account_connection_ready) {
            foreach ($steps as &$step) {
                if (__('Complete', 'digitalownership-publication-verification') === $step['status']) {
                    continue;
                }
                $step['status'] = __('Paused', 'digitalownership-publication-verification');
                $step['detail'] = __('The DigitalOwnership account connection must be restored before this workflow can continue.', 'digitalownership-publication-verification');
            }
            unset($step);
        }
        ?>
        <hr />
        <p><strong><?php esc_html_e('Registration progress', 'digitalownership-publication-verification'); ?></strong></p>
        <ol>
            <?php foreach ($steps as $step) : ?>
                <li><strong><?php echo esc_html($step['title']); ?>:</strong> <?php echo esc_html($step['status']); ?>. <?php echo esc_html($step['detail']); ?></li>
            <?php endforeach; ?>
        </ol>
        <?php
    }

    public function render_action_form() {
        // Gutenberg and some themes do not expose a dependable enclosing form
        // for classic meta boxes. Keep this form outside the editor so every
        // evidence button has a stable POST target without nesting forms.
        echo '<form id="dovp-action-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '" enctype="multipart/form-data" style="display:none"></form>';
    }

    public function refresh_evidence_box_after_editor_save() {
        $screen = get_current_screen();
        if (!$screen || !in_array($screen->post_type, array('post', 'page'), true)) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This only selects the current editor post and performs no action.
        $post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
        $save_locked = $post_id && $this->publication_edit_locked_for_user($post_id, get_current_user_id());

        // Gutenberg does not reliably redraw a classic meta box after a REST
        // save. Refresh this read-only panel from the authenticated server
        // state while the editor is open; it never writes evidence data.
        wp_enqueue_script('wp-data');
        wp_add_inline_script('wp-data', 'window.DOVP_EDITOR_STATUS = ' . wp_json_encode(array(
            'endpointBase' => esc_url_raw(rest_url('digitalownership-publication/v1/editor-status/')),
            'nonce' => wp_create_nonce('wp_rest'),
            'lockSaving' => (bool) $save_locked,
            'unsavedMessage' => __('Save or update this post before continuing. The next step must use the exact saved version.', 'digitalownership-publication-verification'),
        )) . ';', 'before');
        $script = <<<'JS'
(function () {
    if (!window.wp || !window.wp.data) return;

    function bindEvidenceRefresh() {
        var settings = window.DOVP_EDITOR_STATUS || {};
        var lockKey = 'dovp-fixed-publication';
        var refreshInProgress = false;
        var lastState = '';

        function syncSavingLock() {
            var dispatcher = window.wp.data.dispatch('core/editor');
            if (!dispatcher) return;
            if (settings.lockSaving && 'function' === typeof dispatcher.lockPostSaving) {
                dispatcher.lockPostSaving(lockKey);
                // Gutenberg autosaves through a separate action. Leaving it
                // available during a protected workflow can create an
                // autosave revision even though ordinary saving is locked.
                if ('function' === typeof dispatcher.lockPostAutosaving) {
                    dispatcher.lockPostAutosaving(lockKey);
                }
            } else if ('function' === typeof dispatcher.unlockPostSaving) {
                dispatcher.unlockPostSaving(lockKey);
                if ('function' === typeof dispatcher.unlockPostAutosaving) {
                    dispatcher.unlockPostAutosaving(lockKey);
                }
            }
        }

        function bindSavedVersionActions() {
            document.addEventListener('click', function (event) {
                var target = event.target && event.target.closest
                    ? event.target.closest('[data-dovp-requires-saved-post="1"]')
                    : null;
                if (!target) return;
                var editor = window.wp.data.select('core/editor');
                var isDirty = editor && 'function' === typeof editor.isEditedPostDirty
                    ? editor.isEditedPostDirty()
                    : false;
                if (!isDirty) return;
                event.preventDefault();
                window.alert(settings.unsavedMessage || 'Save or update this post before continuing.');
            });
        }

        function bindWorkflowActionForms() {
            // Capture this click before Gutenberg's editor handlers. A classic
            // meta-box button that targets an external form can otherwise be
            // consumed by the editor without ever reaching admin-post.php.
            document.addEventListener('click', function (event) {
                var target = event.target && event.target.closest
                    ? event.target.closest('[data-dovp-action-submit="1"]')
                    : null;
                if (!target) return;
                var formId = target.getAttribute('form');
                var action = target.getAttribute('formaction');
                var form = formId ? document.getElementById(formId) : null;
                if (!form || !action || form.dataset.dovpSubmitting === '1') return;
                // Gutenberg can intercept an external submit button in a
                // refreshed classic meta box. Submit the same nonce-protected
                // WordPress admin action explicitly instead.
                event.preventDefault();
                event.stopPropagation();
                form.dataset.dovpSubmitting = '1';
                form.setAttribute('method', 'post');
                form.setAttribute('action', action);
                target.disabled = true;
                target.setAttribute('aria-busy', 'true');
                var isDownload = action.indexOf('action=dovp_download_') !== -1;
                // Downloads keep the editor page open. Release the shared
                // form afterwards so a download cannot block the next
                // approval or publication action on this page.
                if (isDownload) {
                    window.setTimeout(function () {
                        delete form.dataset.dovpSubmitting;
                        target.disabled = false;
                        target.removeAttribute('aria-busy');
                    }, 1000);
                }
                HTMLFormElement.prototype.submit.call(form);
            }, true);
        }

        function refreshEvidenceBox() {
            if (refreshInProgress) return;
            var currentBox = document.getElementById('dovp-publication');
            var editor = window.wp.data.select('core/editor');
            var postId = editor && 'function' === typeof editor.getCurrentPostId ? Number(editor.getCurrentPostId()) : 0;
            if (!currentBox || !postId || !settings.endpointBase || !settings.nonce || !window.fetch) return;

            refreshInProgress = true;
            window.fetch(settings.endpointBase + postId, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-WP-Nonce': settings.nonce }
            }).then(function (response) {
                if (!response.ok) throw new Error('Could not refresh publication evidence.');
                return response.json();
            }).then(function (payload) {
                if (!payload || !payload.html || payload.state === lastState) return;
                var inside = currentBox.querySelector('.inside');
                if (inside) {
                    inside.innerHTML = payload.html;
                    lastState = payload.state;
                }
            }).catch(function () {
                // The editor remains usable if this read-only refresh fails.
            }).finally(function () {
                refreshInProgress = false;
            });
        }

        syncSavingLock();
        bindSavedVersionActions();
        bindWorkflowActionForms();
        refreshEvidenceBox();
        window.setInterval(refreshEvidenceBox, 3000);
    }

    if ('loading' === document.readyState) {
        document.addEventListener('DOMContentLoaded', bindEvidenceRefresh);
    } else {
        bindEvidenceRefresh();
    }
}());
JS;
        wp_add_inline_script('wp-data', $script, 'after');
    }

    public function save_post_settings($post_id, $post) {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || !in_array($post->post_type, array('post', 'page'), true)) {
            return;
        }
        if (empty($_POST['dovp_save_post_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['dovp_save_post_nonce'])), 'dovp_save_post')) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        // An active verified publication no longer renders an editable
        // checkbox. Preserve its state when an ordinary WordPress save does
        // not include the field, rather than interpreting that omission as a
        // request to withdraw public verification.
        if (array_key_exists('dovp_enabled', $_POST)) {
            $requested_enabled = !empty($_POST['dovp_enabled']);
            $currently_enabled = '1' === get_post_meta($post_id, self::META_ENABLED, true);
            if (!$currently_enabled || $requested_enabled) {
                update_post_meta($post_id, self::META_ENABLED, $requested_enabled ? '1' : '0');
            }
        }
    }

    public function remove_publication_evidence($post_id) {
        $post = get_post($post_id);
        if (!$post || !in_array($post->post_type, array('post', 'page'), true) || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }
        $this->remove_active_publication_evidence($post_id);
        delete_post_meta(absint($post_id), self::META_PRIVATE_ARCHIVE);
    }

    public function prevent_trashing_active_publication($check, $post, $previous_status) {
        if ($check || !$post || !in_array($post->post_type, array('post', 'page'), true)) {
            return $check;
        }
        if (!$this->active_record($post->ID)) {
            return $check;
        }

        $edit_url = get_edit_post_link($post->ID, 'url');
        $message = '<p>' . esc_html__('This publication still has active public verification. Withdraw public verification first, then move the post to Trash.', 'digitalownership-publication-verification') . '</p>';
        if ($edit_url) {
            $message .= '<p><a class="button button-primary" href="' . esc_url($edit_url) . '">' . esc_html__('Return to the publication', 'digitalownership-publication-verification') . '</a></p>';
        }
        $allowed_html = array(
            'p' => array(),
            'a' => array('class' => true, 'href' => true),
        );
        wp_die(
            wp_kses($message, $allowed_html),
            esc_html__('Withdraw verification before trashing', 'digitalownership-publication-verification'),
            array('response' => 409)
        );
    }

    public function prevent_rest_trashing_active_publication($result, $server, $request) {
        if (null !== $result || !$request instanceof WP_REST_Request || 'DELETE' !== $request->get_method()) {
            return $result;
        }

        $route = (string) $request->get_route();
        if (!preg_match('#^/wp/v2/(?:posts|pages)/(\d+)$#', $route, $matches)) {
            return $result;
        }

        $post = get_post(absint($matches[1]));
        if (!$post || !$this->active_record($post->ID)) {
            return $result;
        }

        return new WP_Error(
            'dovp_withdrawal_required',
            __('This publication still has active public verification. Withdraw public verification first, then move the post to Trash.', 'digitalownership-publication-verification'),
            array('status' => 409)
        );
    }

    private function archive_publication_evidence($post_id) {
        $post_id = absint($post_id);
        if (!$post_id) return;

        $records = $this->publication_records($post_id);
        if (!$records) {
            return;
        }
        $archive = $this->private_archive($post_id);
        foreach ($records as $version => $record) {
            if (!is_array($record)) continue;
            $entry = array('record' => $record, 'archivedAt' => gmdate('c'));
            $content_path = $this->safe_storage_path($record['contentPath'] ?? '');
            $manifest_path = $this->safe_storage_path($record['manifestPath'] ?? '');
            if ($content_path && is_readable($content_path)) $entry['contentBytes'] = file_get_contents($content_path);
            if ($manifest_path && is_readable($manifest_path)) $entry['manifestBytes'] = file_get_contents($manifest_path);
            $archive[sanitize_key($version)] = $entry;
        }
        update_post_meta($post_id, self::META_PRIVATE_ARCHIVE, $archive);
        $this->remove_active_publication_evidence($post_id);
    }

    private function remove_active_publication_evidence($post_id) {
        $post_id = absint($post_id);
        if (!$post_id) return;
        $records = $this->publication_records($post_id);
        foreach ($records as $record) {
            if (!is_array($record)) continue;
            foreach (array('contentPath', 'manifestPath') as $path_key) {
                $path = $this->safe_storage_path($record[$path_key] ?? '');
                if ($path && is_file($path)) wp_delete_file($path);
            }
        }
        $post_directory = trailingslashit($this->storage_root()) . $post_id;
        $this->remove_storage_directory($post_directory);

        delete_post_meta($post_id, self::META_ENABLED);
        delete_post_meta($post_id, self::META_VERSION);
        delete_post_meta($post_id, self::META_VERSIONS);
    }

    public function download_archived_evidence() {
        $post_id = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;
        $version = isset($_GET['version']) ? sanitize_key(wp_unslash($_GET['version'])) : '';
        $artifact = isset($_GET['artifact']) ? sanitize_key(wp_unslash($_GET['artifact'])) : '';
        if (!$post_id || !current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot download archived publication evidence.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_download_archived_evidence_' . $post_id . '_' . $version . '_' . $artifact);
        $archive = $this->private_archive($post_id);
        $entry = $archive[$version] ?? null;
        $key = 'content' === $artifact ? 'contentBytes' : ('manifest' === $artifact ? 'manifestBytes' : '');
        if (!is_array($entry) || !$key || !isset($entry[$key]) || !is_string($entry[$key])) {
            wp_die(esc_html__('The requested archived evidence file is unavailable.', 'digitalownership-publication-verification'), 404);
        }
        $filename = 'content' === $artifact ? 'fixed-content-' . $version . '.json' : 'publication-manifest-' . $version . '.json';
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Length: ' . (string) strlen($entry[$key]));
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Administrator-requested archived JSON is downloaded verbatim.
        echo $entry[$key];
        exit;
    }

    public function generate_canonical() {
        $post_id = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id) || !current_user_can(self::CAP_MANAGE_FIXED_VERSIONS)) {
            wp_die(esc_html__('You cannot generate publication evidence for this post.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_generate_canonical_' . $post_id);

        $post = get_post($post_id);
        if (!$post || !in_array($post->post_type, array('post', 'page'), true)) {
            $this->redirect_with_notice($post_id, 'invalid-post');
        }
        if (!$this->can_create_candidate_version($post)) {
            wp_die(esc_html__('A fixed version can be created only for a saved post or page without password protection.', 'digitalownership-publication-verification'), 403);
        }
        $active_record = $this->active_record($post_id);
        if ($active_record && !$this->revision_author_id($post_id)) {
            wp_die(esc_html__('The original author must start a private revision before an Editor can create the next fixed version.', 'digitalownership-publication-verification'), 403);
        }
        if ($active_record && !$this->revision_ready_for_editor($post_id)) {
            wp_die(esc_html__('The original author must submit the saved private revision to an Editor before a fixed version can be created.', 'digitalownership-publication-verification'), 403);
        }
        if ($active_record && $this->candidate_is_locked($this->candidate_record($post_id))) {
            wp_die(esc_html__('This revision is already under review and cannot be replaced.', 'digitalownership-publication-verification'), 403);
        }
        // Route values are normalized by WordPress, so use a URL-safe lowercase
        // identifier for both the stored record and its public artifact URL.
        $version = sanitize_key(gmdate('Y-m-d\\THis\\Z'));
        $directory = $this->version_directory($post_id, $version);
        if (!wp_mkdir_p($directory)) {
            $this->redirect_with_notice($post_id, 'storage-error');
        }

        $content_path = trailingslashit($directory) . 'content.json';
        if (file_exists($content_path)) {
            $this->redirect_with_notice($post_id, 'already-exists');
        }

        $body_html = $this->snapshot_post_body($post);
        $content_url = $this->artifact_url($post_id, $version, 'content', 'json');
        $image_evidence = $this->fixed_image_evidence($post_id, $version, $body_html);
        $artifact = $this->canonical_json($post, $version, $content_url, $image_evidence);

        if (false === file_put_contents($content_path, $artifact, LOCK_EX)) {
            $this->redirect_with_notice($post_id, 'storage-error');
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The action nonce above authorizes this request.
        $editor_revision_note = isset($_POST['dovp_editor_revision_note']) ? sanitize_textarea_field(wp_unslash($_POST['dovp_editor_revision_note'])) : '';
        $author_revision_note = $active_record ? $this->revision_author_note($post_id) : '';
        $requested_previous_version_ids = $active_record ? $this->revision_previous_versions($post_id) : array();
        if ($active_record && !$requested_previous_version_ids) $requested_previous_version_ids = $this->default_public_history_version_ids($post_id, $version);
        $author_requested_previous_versions = $active_record ? $this->selected_public_history_versions($post_id, $version, $requested_previous_version_ids) : array();
        $records = $this->publication_records($post_id);
        $record = array(
            'version' => $version,
            'format' => 'json',
            'contentPath' => $this->relative_storage_path($content_path),
            'contentUrl' => $content_url,
            'assetSources' => $image_evidence['sources'],
            'sourceModifiedGmt' => get_post_modified_time('c', true, $post),
            'sourceRevisionHash' => $this->post_revision_hash($post),
            // An existing released evidence record, not the mutable WordPress
            // status while an Editor works, defines a replacement as a revision.
            'publicationMode' => $this->candidate_publication_mode($post_id),
            'editorialStatus' => 'draft',
            // The working author owns the editable private revision. The
            // fixed-version creator remains separately recorded below.
            'workingAuthorId' => $active_record ? get_current_user_id() : (int) $post->post_author,
            'authorHandoffNote' => $author_revision_note,
            'editorHandoffNote' => $editor_revision_note,
            'publicRevisionNote' => '',
            'authorRequestedPreviousVersions' => $author_requested_previous_versions,
            'fixedByUserId' => get_current_user_id(),
            'revisionAuthorId' => get_current_user_id(),
            'reviewToken' => wp_generate_password(32, false, false),
            'publiclyReleased' => false,
            'createdAt' => gmdate('c'),
        );
        $supersedes = $this->previous_registered_version($post_id);
        if ($supersedes) $record['supersedes'] = $supersedes;
        $records[$version] = $record;
        $this->save_publication_records($post_id, $records);
        update_post_meta($post_id, self::META_CANDIDATE_VERSION, $version);
        update_post_meta($post_id, self::META_ENABLED, '1');
        delete_post_meta($post_id, self::META_REVISION_PREVIOUS_VERSIONS);
        $this->redirect_with_notice($post_id, 'generated');
    }

    public function start_revision() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_die(esc_html__('You cannot start a revision for this publication.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_start_revision_' . $post_id);

        $post = get_post($post_id);
        if (!$post || !$this->active_record($post_id) || $this->candidate_record($post_id) || get_current_user_id() !== (int) $post->post_author) {
            wp_die(esc_html__('Only the original author can start a private revision of this verified publication.', 'digitalownership-publication-verification'), 403);
        }

        update_post_meta($post_id, self::META_REVISION_AUTHOR, get_current_user_id());
        delete_post_meta($post_id, self::META_REVISION_READY_AT);
        delete_post_meta($post_id, self::META_REVISION_AUTHOR_NOTE);
        update_post_meta($post_id, self::META_REVISION_PREVIOUS_VERSIONS, $this->default_public_history_version_ids($post_id, ''));
        $this->redirect_with_notice($post_id, 'revision-started');
    }

    public function submit_revision_to_editor() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_die(esc_html__('You cannot submit this revision to an Editor.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_submit_revision_to_editor_' . $post_id);
        $candidate = $this->candidate_record($post_id);
        if ($this->revision_author_id($post_id) !== get_current_user_id() || ($candidate && 'declined' !== sanitize_key($candidate['editorialStatus'] ?? ''))) {
            wp_die(esc_html__('Only the author of an open private revision can submit it to an Editor.', 'digitalownership-publication-verification'), 403);
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Action nonce is verified above.
        $note = isset($_POST['dovp_author_revision_note']) ? sanitize_textarea_field(wp_unslash($_POST['dovp_author_revision_note'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Action nonce is verified above.
        $requested_versions = isset($_POST['dovp_author_previous_versions']) && is_array($_POST['dovp_author_previous_versions']) ? array_map('sanitize_key', wp_unslash($_POST['dovp_author_previous_versions'])) : array();
        update_post_meta($post_id, self::META_REVISION_AUTHOR_NOTE, $note);
        update_post_meta($post_id, self::META_REVISION_PREVIOUS_VERSIONS, $requested_versions);
        if ($candidate) {
            $this->return_declined_candidate_to_editor($post_id);
        }
        update_post_meta($post_id, self::META_REVISION_READY_AT, gmdate('c'));
        $this->redirect_with_notice($post_id, 'revision-submitted-to-editor');
    }

    /**
     * Keeps a declined candidate as private workflow history while making the
     * revised draft the current Editor handoff. It must no longer be treated
     * as the candidate that could be approved or published.
     */
    private function return_declined_candidate_to_editor($post_id) {
        $version = sanitize_key(get_post_meta($post_id, self::META_CANDIDATE_VERSION, true));
        $records = $this->publication_records($post_id);
        if ($version && isset($records[$version]) && is_array($records[$version]) && 'declined' === sanitize_key($records[$version]['editorialStatus'] ?? '')) {
            $records[$version]['resubmittedToEditorAt'] = gmdate('c');
            $this->save_publication_records($post_id, $records);
            delete_post_meta($post_id, self::META_CANDIDATE_VERSION);
        }
    }

    public function cancel_revision() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_die(esc_html__('You cannot close this private revision.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_cancel_revision_' . $post_id);

        if ($this->revision_author_id($post_id) !== get_current_user_id() || $this->candidate_record($post_id)) {
            wp_die(esc_html__('Only the author can close an unsubmitted private revision.', 'digitalownership-publication-verification'), 403);
        }

        delete_post_meta($post_id, self::META_REVISION_AUTHOR);
        delete_post_meta($post_id, self::META_REVISION_READY_AT);
        delete_post_meta($post_id, self::META_REVISION_AUTHOR_NOTE);
        delete_post_meta($post_id, self::META_REVISION_PREVIOUS_VERSIONS);
        $this->redirect_with_notice($post_id, 'revision-closed');
    }

    public function discard_unpublished_workflow() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $version = isset($_REQUEST['version']) ? sanitize_key(wp_unslash($_REQUEST['version'])) : '';
        if (!$post_id || !current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot discard this unpublished publication workflow.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_discard_unpublished_workflow_' . $post_id . '_' . $version);

        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        $editorial_status = sanitize_key($record['editorialStatus'] ?? '');
        if (!$this->is_candidate_record($record) || !in_array($editorial_status, array('draft', 'declined'), true)) {
            $this->redirect_with_notice($post_id, 'candidate-outdated');
        }

        $this->remove_storage_directory($this->version_directory($post_id, $stored_version));
        $records = $this->publication_records($post_id);
        unset($records[$stored_version]);
        $this->save_publication_records($post_id, $records);
        if (sanitize_key(get_post_meta($post_id, self::META_CANDIDATE_VERSION, true)) === sanitize_key($stored_version)) {
            delete_post_meta($post_id, self::META_CANDIDATE_VERSION);
        }
        if (!$this->active_record($post_id) && !$this->candidate_record($post_id)) {
            delete_post_meta($post_id, self::META_ENABLED);
        }

        $post = get_post($post_id);
        if ($post && 'pending' === $post->post_status) {
            wp_update_post(array('ID' => $post_id, 'post_status' => 'draft'));
        }
        $this->redirect_with_notice($post_id, 'workflow-discarded');
    }

    public function confirm_withdrawal() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        if (!$post_id || !current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot withdraw this publication evidence.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_confirm_withdrawal_' . $post_id);
        if (!$this->active_record($post_id)) {
            wp_die(esc_html__('This publication has no active public verification to withdraw.', 'digitalownership-publication-verification'), 404);
        }

        $message = '<h1>' . esc_html__('Withdraw public verification?', 'digitalownership-publication-verification') . '</h1>' .
            '<p>' . esc_html__('This removes the fixed JSON, public evidence file, and verification link from this website. It does not erase completed blockchain registrations. The files remain available only to WordPress administrators in the private archive.', 'digitalownership-publication-verification') . '</p>' .
            '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' .
            '<input type="hidden" name="action" value="dovp_withdraw_publication_evidence" />' .
            '<input type="hidden" name="post_id" value="' . esc_attr((string) $post_id) . '" />' .
            wp_nonce_field('dovp_withdraw_publication_evidence_' . $post_id, '_wpnonce', true, false) .
            '<p><button type="submit" class="button button-primary">' . esc_html__('Withdraw public verification', 'digitalownership-publication-verification') . '</button> ' .
            '<a class="button" href="' . esc_url(get_edit_post_link($post_id, 'url')) . '">' . esc_html__('Cancel', 'digitalownership-publication-verification') . '</a></p></form>';
        $allowed_html = array(
            'h1' => array(),
            'p' => array(),
            'form' => array('method' => true, 'action' => true),
            'input' => array('type' => true, 'name' => true, 'value' => true),
            'button' => array('type' => true, 'class' => true),
            'a' => array('class' => true, 'href' => true),
        );
        wp_die(
            wp_kses($message, $allowed_html),
            esc_html__('Withdraw public verification', 'digitalownership-publication-verification'),
            array('response' => 200)
        );
    }

    public function withdraw_publication_evidence() {
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        if (!$post_id || !current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot withdraw this publication evidence.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_withdraw_publication_evidence_' . $post_id);
        $this->archive_publication_evidence($post_id);
        $this->redirect_with_notice($post_id, 'verification-withdrawn');
    }

    public function submit_editorial_review() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $version = isset($_REQUEST['version']) ? sanitize_key(wp_unslash($_REQUEST['version'])) : '';
        if (!$post_id || !current_user_can('edit_post', $post_id) || !current_user_can(self::CAP_MANAGE_FIXED_VERSIONS)) {
            wp_die(esc_html__('You cannot submit this publication for administrator review.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_submit_editorial_review_' . $post_id . '_' . $version);

        $post = get_post($post_id);
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        if (!$post || !$this->is_candidate_record($record) || !$this->snapshot_matches_post($post, $record) || get_current_user_id() !== absint($record['revisionAuthorId'] ?? 0)) {
            $this->redirect_with_notice($post_id, 'candidate-outdated');
        }
        if (!$this->linked_account_identity()) {
            $this->redirect_with_notice($post_id, 'account-connection-pending');
        }

        $record['editorialStatus'] = 'pending';
        $record['editorialRequestedAt'] = gmdate('c');
        $record['editorialRequestedBy'] = get_current_user_id();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() above verifies this request.
        $requested_versions_supplied = isset($_POST['dovp_previous_versions']) && is_array($_POST['dovp_previous_versions']);
        $requested_versions = $requested_versions_supplied ? array_map('sanitize_key', wp_unslash($_POST['dovp_previous_versions'])) : array_map(static function ($item) { return sanitize_key(is_array($item) ? ($item['version'] ?? '') : ''); }, is_array($record['authorRequestedPreviousVersions'] ?? null) ? $record['authorRequestedPreviousVersions'] : array());
        if (!$requested_versions_supplied && !$requested_versions) $requested_versions = $this->default_public_history_version_ids($post_id, $stored_version);
        $record['requestedPreviousVersions'] = $this->selected_public_history_versions($post_id, $stored_version, $requested_versions);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() above verifies this request.
        $record['requestedRevisionNote'] = isset($_POST['dovp_revision_note']) ? sanitize_textarea_field(wp_unslash($_POST['dovp_revision_note'])) : '';
        $record['publicRevisionNote'] = $record['requestedRevisionNote'];
        $records = $this->publication_records($post_id);
        $records[$stored_version] = $record;
        $this->save_publication_records($post_id, $records);

        if ('prepublication' === ($record['publicationMode'] ?? '') && 'draft' === $post->post_status) {
            wp_update_post(array('ID' => $post_id, 'post_status' => 'pending'));
        }
        $this->redirect_with_notice($post_id, 'editorial-review-requested');
    }

    public function approve_editorial_review() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $version = isset($_REQUEST['version']) ? sanitize_key(wp_unslash($_REQUEST['version'])) : '';
        if (!$post_id || !current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot approve this publication for registration.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_approve_editorial_review_' . $post_id . '_' . $version);

        $post = get_post($post_id);
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        $token = get_option(self::OPTION_SITE_TOKEN, '');
        if (!$post || !$token || !$this->is_candidate_record($record) || 'pending' !== ($record['editorialStatus'] ?? '') || !$this->snapshot_matches_post($post, $record)) {
            $this->redirect_with_notice($post_id, 'candidate-outdated');
        }
        if (!$this->linked_account_identity($token)) {
            $this->redirect_with_notice($post_id, 'account-connection-pending');
        }

        $record['editorialStatus'] = 'approved';
        $record['editorialDecidedAt'] = gmdate('c');
        $record['editorialDecidedBy'] = get_current_user_id();
        unset($record['contentReviewOutcome'], $record['contentReviewOutcomeAt']);
        if (!$this->create_content_approval($post_id, $stored_version, $record, $token)) {
            $this->redirect_with_notice($post_id, 'approval-failed');
        }
        $records = $this->publication_records($post_id);
        $records[$stored_version] = $record;
        $this->save_publication_records($post_id, $records);
        $this->schedule_publication_workflow($post_id, $stored_version, 15);
        $this->redirect_with_notice($post_id, 'editorial-approved');
    }

    public function decline_editorial_review() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $version = isset($_REQUEST['version']) ? sanitize_key(wp_unslash($_REQUEST['version'])) : '';
        if (!$post_id || !current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot decline this publication review.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_decline_editorial_review_' . $post_id . '_' . $version);

        $post = get_post($post_id);
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        if (!$post || !$this->is_candidate_record($record) || 'pending' !== ($record['editorialStatus'] ?? '')) {
            $this->redirect_with_notice($post_id, 'candidate-outdated');
        }

        $record['editorialStatus'] = 'declined';
        $record['editorialDecidedAt'] = gmdate('c');
        $record['editorialDecidedBy'] = get_current_user_id();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Action nonce is verified above.
        $record['editorialDeclineFeedback'] = isset($_POST['dovp_decline_feedback']) ? sanitize_textarea_field(wp_unslash($_POST['dovp_decline_feedback'])) : '';
        $records = $this->publication_records($post_id);
        $records[$stored_version] = $record;
        $this->save_publication_records($post_id, $records);
        if ('prepublication' === ($record['publicationMode'] ?? '') && 'pending' === $post->post_status) {
            wp_update_post(array('ID' => $post_id, 'post_status' => 'draft'));
        }
        $this->redirect_with_notice($post_id, 'editorial-declined');
    }

    public function return_content_review() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $version = isset($_REQUEST['version']) ? sanitize_key(wp_unslash($_REQUEST['version'])) : '';
        if (!$post_id || !current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot return this publication to administrator review.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_return_content_review_' . $post_id . '_' . $version);
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        if (!$this->return_terminal_content_review_to_administrator($record)) {
            $this->redirect_with_notice($post_id, 'approval-unavailable');
        }
        $records = $this->publication_records($post_id);
        $records[$stored_version] = $record;
        $this->save_publication_records($post_id, $records);
        $this->redirect_with_notice($post_id, 'account-review-returned');
    }

    public function add_admin_pages() {
        add_options_page(
            __('DigitalOwnership Publication Verification', 'digitalownership-publication-verification'),
            __('DigitalOwnership Verification', 'digitalownership-publication-verification'),
            'manage_options',
            'dovp-settings',
            array($this, 'render_settings_page')
        );
    }

    public function render_admin_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This value selects a predefined notice and performs no action.
        $notice = isset($_GET['dovp_notice']) ? sanitize_key(wp_unslash($_GET['dovp_notice'])) : '';
        $messages = array(
            'generated' => array('success', __('Private fixed version created. Review it, then submit it for administrator review.', 'digitalownership-publication-verification')),
            'revision-started' => array('success', __('Private revision opened. The public page still shows the registered fixed version while you prepare the next version.', 'digitalownership-publication-verification')),
            'revision-submitted-to-editor' => array('success', __('Private revision submitted to the Editor. The Editor can now create a fixed version from the latest saved text.', 'digitalownership-publication-verification')),
            'revision-closed' => array('success', __('Private revision closed. Ordinary saves are locked again until the original author starts another revision.', 'digitalownership-publication-verification')),
            'workflow-discarded' => array('warning', __('The unpublished DigitalOwnership workflow was discarded. No registration was requested, no credit was spent, and WordPress can now manage this draft normally.', 'digitalownership-publication-verification')),
            'verification-withdrawn' => array('warning', __('Public verification was withdrawn from this website. Completed blockchain registrations remain unchanged; administrators can download archived evidence files below.', 'digitalownership-publication-verification')),
            'editorial-review-requested' => array('success', __('Administrator review requested. A WordPress administrator can now approve or decline this exact private version.', 'digitalownership-publication-verification')),
            'editorial-approved' => array('success', __('Administrator approval recorded. The DigitalOwnership account holder can now review and approve registration of the exact fixed version.', 'digitalownership-publication-verification')),
            'editorial-declined' => array('warning', __('Administrator review declined. Nothing was registered or published. The author may update the draft and submit it to an Editor again.', 'digitalownership-publication-verification')),
            'account-review-returned' => array('warning', __('The fixed-content account review was not completed. No blockchain registration was made and no credit was spent. An administrator can now request another review or return the version to its author.', 'digitalownership-publication-verification')),
            'candidate-outdated' => array('warning', __('The saved post no longer matches the private fixed version. Create a new fixed version before submitting or approving it.', 'digitalownership-publication-verification')),
            'approval-requested' => array('success', __('Review request sent. The DigitalOwnership account holder can read the fixed publication version and approve or decline its exact fingerprint. Return here afterwards to refresh the status.', 'digitalownership-publication-verification')),
            'approval-refreshed' => array('success', __('Approval status refreshed.', 'digitalownership-publication-verification')),
            'manifest-prepared' => array('success', __('Public manifest draft created. Review the public email and SHA-512 in the evidence box, then request a separate account approval.', 'digitalownership-publication-verification')),
            'manifest-approval-requested' => array('success', __('Public evidence file review requested. The DigitalOwnership account holder can approve or decline its exact fingerprint. Return here afterwards to refresh the status.', 'digitalownership-publication-verification')),
            'manifest-published' => array('success', __('Both registrations completed. This exact approved version is now public with its verification link.', 'digitalownership-publication-verification')),
            'account-connected' => array('success', __('DigitalOwnership account connection confirmed. This WordPress site can now request account-reviewed registrations.', 'digitalownership-publication-verification')),
            'v2-pipeline-requested' => array('success', __('The V2 site authorization request is ready. Download it, have an active Approval device sign it, then upload the signed result below.', 'digitalownership-publication-verification')),
            'v2-pipeline-select-approval-device' => array('info', __('Choose the active Approval device that will authorize this WordPress installation.', 'digitalownership-publication-verification')),
            'v2-pipeline-authorized' => array('success', __('This WordPress installation now has an active V2 Pipeline device. This staging authorization does not change the current publication workflow.', 'digitalownership-publication-verification')),
            'v2-pipeline-failed' => array('error', __('DigitalOwnership could not authorize the V2 Pipeline device. Check the linked account, the Approval-signed file, and the service status.', 'digitalownership-publication-verification')),
            'approval-unavailable' => array('error', __('The WordPress site is not connected, or this fixed version is unavailable.', 'digitalownership-publication-verification')),
            'account-connection-pending' => array('error', __('DigitalOwnership account connection is not complete. Open Settings > DigitalOwnership Verification to complete or cancel the pending connection before continuing.', 'digitalownership-publication-verification')),
            'approval-failed' => array('error', __('DigitalOwnership could not create the approval request. Check the linked account, available credits, and service status.', 'digitalownership-publication-verification')),
            'approval-refresh-failed' => array('error', __('DigitalOwnership could not retrieve the approval status. Check the linked account connection and try again.', 'digitalownership-publication-verification')),
            'manifest-unavailable' => array('error', __('The fixed version must be registered before its public evidence file can be created.', 'digitalownership-publication-verification')),
            'manifest-failed' => array('error', __('DigitalOwnership could not prepare or register the manifest. Check the linked account, available credits, and service status.', 'digitalownership-publication-verification')),
        );
        if (!$notice || empty($messages[$notice])) return;
        list($type, $message) = $messages[$notice];
        printf('<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr($type), esc_html($message));
        if ('v2-pipeline-failed' === $notice && current_user_can('manage_options')) {
            $failure = get_transient('dovp_v2_pipeline_failure_' . get_current_user_id());
            delete_transient('dovp_v2_pipeline_failure_' . get_current_user_id());
            if ($failure) {
                // translators: %s: Sanitized diagnostic returned by the DigitalOwnership service.
                printf('<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html(sprintf(__('DigitalOwnership service response: %s', 'digitalownership-publication-verification'), $failure)));
            }
        }
        if ('approval-failed' === $notice && current_user_can('manage_options')) {
            $failure = get_transient('dovp_v2_publication_approval_failure_' . get_current_user_id());
            if ($failure) {
                // translators: %s: Sanitized diagnostic returned by the DigitalOwnership service.
                printf('<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html(sprintf(__('DigitalOwnership service response: %s', 'digitalownership-publication-verification'), $failure)));
            }
        }
    }

    public function render_settings_page() {
        $settings = get_option(self::OPTION_SETTINGS, array());
        $verifier = $this->verifier_base_url();
        $site_token = get_option(self::OPTION_SITE_TOKEN, '');
        $account_url = $this->account_link_url($site_token);
        $account_identity = $this->linked_account_identity($site_token);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('DigitalOwnership Publication Verification', 'digitalownership-publication-verification'); ?></h1>
            <form method="post" action="options.php">
                <?php settings_fields('dovp_settings_group'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="dovp-verifier-url"><?php esc_html_e('Independent verifier URL', 'digitalownership-publication-verification'); ?></label></th>
                        <td>
                            <input class="regular-text code" id="dovp-verifier-url" name="<?php echo esc_attr(self::OPTION_SETTINGS); ?>[verifier_url]" type="url" value="<?php echo esc_attr($verifier); ?>" />
                            <p class="description"><?php esc_html_e('Readers are sent here to verify a published manifest. Use the production verifier unless testing a separate environment.', 'digitalownership-publication-verification'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <hr />
            <h2><?php esc_html_e('DigitalOwnership account connection', 'digitalownership-publication-verification'); ?></h2>
            <?php if ($site_token && $account_identity) : ?>
                <p><?php esc_html_e('This WordPress installation is connected to a DigitalOwnership account. Keep WordPress administrator access restricted. You can revoke this connection from your DigitalOwnership account at any time.', 'digitalownership-publication-verification'); ?></p>
                <p><a class="button button-secondary" href="<?php echo esc_url($account_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open account connection', 'digitalownership-publication-verification'); ?></a></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('dovp_disconnect_account'); ?>
                    <input type="hidden" name="action" value="dovp_disconnect_account" />
                    <p><button class="button button-link-delete" type="submit"><?php esc_html_e('Remove this site token', 'digitalownership-publication-verification'); ?></button></p>
                </form>
            <?php elseif ($site_token) : ?>
                <div class="notice notice-warning inline"><p><strong><?php esc_html_e('Account connection not confirmed.', 'digitalownership-publication-verification'); ?></strong> <?php esc_html_e('This WordPress installation has a pending local connection request, but no DigitalOwnership account has approved it yet. It cannot request registrations or spend credits.', 'digitalownership-publication-verification'); ?></p></div>
                <p><a class="button button-primary" href="<?php echo esc_url($account_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Complete DigitalOwnership account connection', 'digitalownership-publication-verification'); ?></a></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('dovp_check_account_connection'); ?>
                    <input type="hidden" name="action" value="dovp_check_account_connection" />
                    <p><button class="button button-secondary" type="submit"><?php esc_html_e('Check account connection now', 'digitalownership-publication-verification'); ?></button></p>
                    <p class="description"><?php esc_html_e('After the account holder approves the connection in DigitalOwnership, return to this page and select this button. WordPress will confirm whether the site is connected.', 'digitalownership-publication-verification'); ?></p>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('dovp_disconnect_account'); ?>
                    <input type="hidden" name="action" value="dovp_disconnect_account" />
                    <p><button class="button button-link-delete" type="submit"><?php esc_html_e('Cancel pending connection request', 'digitalownership-publication-verification'); ?></button></p>
                </form>
            <?php else : ?>
                <p><?php esc_html_e('Connect this WordPress installation to a DigitalOwnership account before using in-dashboard registration. The account owner approves the connection on DigitalOwnership.', 'digitalownership-publication-verification'); ?></p>
                <p class="description"><?php esc_html_e('Use an organisation-owned publishing account, such as publications@company.example, rather than a personal email address. Its registration email is included in the public evidence manifest for independently verifiable publications.', 'digitalownership-publication-verification'); ?></p>
                <form id="dovp-connect-account-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" target="_blank" rel="noopener">
                    <?php wp_nonce_field('dovp_connect_account'); ?>
                    <input type="hidden" name="action" value="dovp_connect_account" />
                    <p><button class="button button-primary" type="submit"><?php esc_html_e('Connect DigitalOwnership account', 'digitalownership-publication-verification'); ?></button></p>
                    <p class="description"><?php esc_html_e('DigitalOwnership opens in a new tab. This Settings tab refreshes automatically so its connection controls are ready when you return.', 'digitalownership-publication-verification'); ?></p>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('dovp_check_account_connection'); ?>
                    <input type="hidden" name="action" value="dovp_check_account_connection" />
                    <p><button class="button button-secondary" type="submit"><?php esc_html_e('Check account connection now', 'digitalownership-publication-verification'); ?></button></p>
                    <p class="description"><?php esc_html_e('Use this after you have opened the connection flow and approved it in DigitalOwnership. It is safe to use again if this page did not refresh automatically.', 'digitalownership-publication-verification'); ?></p>
                </form>
                <script>
                (function () {
                    var form = document.getElementById('dovp-connect-account-form');
                    if (!form) return;
                    form.addEventListener('submit', function () {
                        window.setTimeout(function () { window.location.reload(); }, 700);
                    });
                }());
                </script>
            <?php endif; ?>
            <hr />
            <h2><?php esc_html_e('V2 staging: authorize this WordPress installation', 'digitalownership-publication-verification'); ?></h2>
            <?php if (!$site_token || !$account_identity) : ?>
                <p><?php esc_html_e('Complete the DigitalOwnership account connection above before authorizing a V2 site device.', 'digitalownership-publication-verification'); ?></p>
            <?php else : ?>
                <?php $v2_authorization = $this->v2_site_pipeline_authorization(); ?>
                <p><?php esc_html_e('This staging-only setup gives this WordPress installation its own Pipeline device. The site can later prepare registration requests, but an active Approval device belonging to the linked DigitalOwnership account must still authorize each registration.', 'digitalownership-publication-verification'); ?></p>
                <ol style="list-style:decimal; margin-left:1.5em;">
                    <li><?php esc_html_e('Create a site authorization request.', 'digitalownership-publication-verification'); ?></li>
                    <li><?php esc_html_e('Download it and approve it with an active DigitalOwnership Approval device.', 'digitalownership-publication-verification'); ?></li>
                    <li><?php esc_html_e('Upload the signed result here to activate the site device.', 'digitalownership-publication-verification'); ?></li>
                </ol>
                <?php if ('active' === ($v2_authorization['status'] ?? '')) : ?>
                    <div class="notice notice-success inline"><p><?php esc_html_e('This WordPress installation is authorized to prepare V2 registrations for the currently linked DigitalOwnership account.', 'digitalownership-publication-verification'); ?> <code><?php echo esc_html($v2_authorization['deviceAddress'] ?? ''); ?></code></p></div>
                    <p class="description"><?php esc_html_e('Each fixed publication file and evidence file still needs approval from that account before it can be registered.', 'digitalownership-publication-verification'); ?></p>
                <?php elseif ('select_approval_device' === ($v2_authorization['status'] ?? '')) : ?>
                    <div class="notice notice-info inline"><p><?php esc_html_e('This account has more than one active Approval device. Choose the device that will authorize this WordPress installation.', 'digitalownership-publication-verification'); ?></p></div>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('dovp_request_v2_pipeline_authorization'); ?>
                        <input type="hidden" name="action" value="dovp_request_v2_pipeline_authorization" />
                        <p><label for="dovp-v2-approval-device"><?php esc_html_e('Approval device', 'digitalownership-publication-verification'); ?></label><br />
                        <select id="dovp-v2-approval-device" name="dovp_v2_approval_device" required>
                            <option value=""><?php esc_html_e('Select an active Approval device', 'digitalownership-publication-verification'); ?></option>
                            <?php foreach ((array) ($v2_authorization['approvalDevices'] ?? array()) as $approval_device) : ?>
                                <option value="<?php echo esc_attr($approval_device); ?>"><?php echo esc_html($approval_device); ?></option>
                            <?php endforeach; ?>
                        </select></p>
                        <p><button class="button button-secondary" type="submit"><?php esc_html_e('Create site authorization request', 'digitalownership-publication-verification'); ?></button></p>
                    </form>
                <?php elseif ('needs_approval_device' === ($v2_authorization['status'] ?? '')) : ?>
                    <div class="notice notice-warning inline"><p><?php esc_html_e('The linked account has no active Approval device. Add or recover an Approval device for that account, then create the site authorization request again.', 'digitalownership-publication-verification'); ?></p></div>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('dovp_request_v2_pipeline_authorization'); ?>
                        <input type="hidden" name="action" value="dovp_request_v2_pipeline_authorization" />
                        <p><button class="button button-secondary" type="submit"><?php esc_html_e('Check account again and create site authorization request', 'digitalownership-publication-verification'); ?></button></p>
                    </form>
                <?php else : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('dovp_request_v2_pipeline_authorization'); ?>
                        <input type="hidden" name="action" value="dovp_request_v2_pipeline_authorization" />
                        <p><button class="button button-secondary" type="submit"><?php esc_html_e('1. Create site authorization request', 'digitalownership-publication-verification'); ?></button></p>
                    </form>
                    <?php if (!empty($v2_authorization['deviceAddition']['request']) && !empty($v2_authorization['deviceAddition']['newDevicePossessionSignature'])) : ?>
                        <div class="notice notice-info inline"><p><?php esc_html_e('WordPress site Pipeline device to authorize:', 'digitalownership-publication-verification'); ?> <code><?php echo esc_html($v2_authorization['deviceAddress'] ?? ''); ?></code></p></div>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <?php wp_nonce_field('dovp_download_v2_pipeline_authorization'); ?>
                            <input type="hidden" name="action" value="dovp_download_v2_pipeline_authorization" />
                            <p><button class="button button-secondary" type="submit"><?php esc_html_e('2. Download site authorization request', 'digitalownership-publication-verification'); ?></button></p>
                        </form>
                        <p class="description"><?php esc_html_e('Use an active Approval device for the linked DigitalOwnership account to approve this connection. In the DigitalOwnership account, open “Add a WordPress, CLI, or pipeline device” and upload the downloaded JSON. For developers, an active CLI Approval device can authorize it with the DigitalOwnership CLI. Download the resulting signed JSON, then return it to this WordPress administrator.', 'digitalownership-publication-verification'); ?></p>
                        <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <?php wp_nonce_field('dovp_submit_v2_pipeline_authorization'); ?>
                            <input type="hidden" name="action" value="dovp_submit_v2_pipeline_authorization" />
                            <p><strong><?php esc_html_e('3. Activate site Pipeline device', 'digitalownership-publication-verification'); ?></strong></p>
                            <p><label for="dovp-v2-approved-device-addition"><?php esc_html_e('Upload the Approval-signed JSON', 'digitalownership-publication-verification'); ?></label><br />
                            <input id="dovp-v2-approved-device-addition" type="file" name="dovp_v2_approved_device_addition" accept="application/json,.json" required /></p>
                            <p><button class="button button-primary" type="submit"><?php esc_html_e('Activate site Pipeline device', 'digitalownership-publication-verification'); ?></button></p>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
            <hr />
            <h2><?php esc_html_e('Who does what', 'digitalownership-publication-verification'); ?></h2>
            <p><?php esc_html_e('This workflow separates writing, administrator approval, credit-spending approval, and publication.', 'digitalownership-publication-verification'); ?></p>
            <ul style="list-style:disc; margin-left:1.5em;">
                <li><?php esc_html_e('WordPress Authors write and save drafts, then start the DigitalOwnership Publication Verification workflow for a post or page.', 'digitalownership-publication-verification'); ?></li>
                <li><?php esc_html_e('WordPress Editors create a private fixed version from the saved draft and submit it for administrator review.', 'digitalownership-publication-verification'); ?></li>
                <li><?php esc_html_e('WordPress Administrators connect or remove this site from DigitalOwnership and approve or decline the submitted fixed version.', 'digitalownership-publication-verification'); ?></li>
                <li><?php esc_html_e('The DigitalOwnership account holder reviews the exact fixed file and later its evidence file, then approves registrations that spend credits.', 'digitalownership-publication-verification'); ?></li>
            </ul>
            <p class="description"><?php esc_html_e('After both registrations complete, WordPress publishes the exact approved fixed version. Use an organisation-owned publishing account, such as publications@company.example. Editors do not need a DigitalOwnership account.', 'digitalownership-publication-verification'); ?></p>
        </div>
        <?php
    }

    public function connect_account() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot connect this WordPress installation.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_connect_account');
        $token = get_option(self::OPTION_SITE_TOKEN, '');
        if (!$token) {
            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            update_option(self::OPTION_SITE_TOKEN, $token, false);
        }
        // The account-approval page is deliberately hosted on the independent
        // DigitalOwnership origin, so WordPress's same-host-only redirect is
        // not appropriate here.
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The authenticated account-link flow is deliberately hosted on the independent service origin.
        wp_redirect($this->account_link_url($token), 302, 'DigitalOwnership Publication Verification');
        exit;
    }

    public function disconnect_account() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot remove this WordPress site token.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_disconnect_account');
        delete_option(self::OPTION_SITE_TOKEN);
        delete_option(self::OPTION_V2_PIPELINE_AUTHORIZATION);
        wp_safe_redirect(add_query_arg(array('page' => 'dovp-settings', 'dovp_notice' => 'account-disconnected'), admin_url('options-general.php')));
        exit;
    }

    public function check_account_connection() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot check this WordPress account connection.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_check_account_connection');
        $token = get_option(self::OPTION_SITE_TOKEN, '');
        $notice = $token && $this->linked_account_identity($token)
            ? 'account-connected'
            : 'account-connection-pending';
        wp_safe_redirect(add_query_arg(array('page' => 'dovp-settings', 'dovp_notice' => $notice), admin_url('options-general.php')));
        exit;
    }

    public function request_v2_pipeline_authorization() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot authorize this WordPress installation.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_request_v2_pipeline_authorization');
        $token = get_option(self::OPTION_SITE_TOKEN, '');
        if (!$token || !$this->linked_account_identity($token)) {
            $this->redirect_settings_with_notice('account-connection-pending');
        }

        $host = wp_parse_url(home_url(), PHP_URL_HOST) ?: 'WordPress site';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The action nonce is verified above.
        $approval_device_address = isset($_POST['dovp_v2_approval_device']) ? sanitize_text_field(wp_unslash($_POST['dovp_v2_approval_device'])) : '';
        $payload = array('deviceLabel' => 'WordPress: ' . $host);
        if ($approval_device_address) {
            $payload['approvalDeviceAddress'] = $approval_device_address;
        }
        $response = wp_remote_post($this->credit_service_url() . '/v2/wordpress-pipeline/authorization-intent', array(
            'timeout' => 20,
            'headers' => array('Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'),
            'body' => wp_json_encode($payload),
        ));
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response) || !is_array($body)) {
            $this->redirect_v2_pipeline_failure($response, $body);
        }

        $device = is_array($body['device'] ?? null) ? $body['device'] : array();
        if ('active' === ($device['status'] ?? '')) {
            update_option(self::OPTION_V2_PIPELINE_AUTHORIZATION, array(
                'status' => 'active',
                'deviceAddress' => sanitize_text_field($device['address'] ?? ''),
                'siteTokenHash' => $this->site_token_hash($token),
                'updatedAt' => gmdate('c'),
            ), false);
            $this->redirect_settings_with_notice('v2-pipeline-authorized');
        }

        $addition = is_array($body['deviceAddition'] ?? null) ? $body['deviceAddition'] : array();
        $request = is_array($addition['request'] ?? null) ? $addition['request'] : array();
        $approval_devices = array();
        foreach ((array) ($body['approvalDevices'] ?? array()) as $approval_device) {
            $approval_device = sanitize_text_field($approval_device);
            if ($approval_device) {
                $approval_devices[] = $approval_device;
            }
        }
        if (empty($request['newDevice']) || 2 !== absint($request['role'] ?? 0) || empty($addition['newDevicePossessionSignature'])) {
            update_option(self::OPTION_V2_PIPELINE_AUTHORIZATION, array(
                'status' => $approval_devices ? 'select_approval_device' : 'needs_approval_device',
                'siteTokenHash' => $this->site_token_hash($token),
                'approvalDevices' => $approval_devices,
                'updatedAt' => gmdate('c'),
            ), false);
            $this->redirect_settings_with_notice($approval_devices ? 'v2-pipeline-select-approval-device' : 'v2-pipeline-failed');
        }
        if (empty($body['authorizationRequired'])) {
            $this->redirect_settings_with_notice('v2-pipeline-failed');
        }
        update_option(self::OPTION_V2_PIPELINE_AUTHORIZATION, array(
            'status' => 'pending_authorization',
            'deviceAddress' => sanitize_text_field($device['address'] ?? $request['newDevice']),
            'siteTokenHash' => $this->site_token_hash($token),
            'deviceAddition' => array(
                'request' => $request,
                'newDevicePossessionSignature' => sanitize_text_field($addition['newDevicePossessionSignature']),
            ),
            'createdAt' => gmdate('c'),
        ), false);
        $this->redirect_settings_with_notice('v2-pipeline-requested');
    }

    public function download_v2_pipeline_authorization() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot download this site authorization request.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_download_v2_pipeline_authorization');
        $authorization = $this->v2_site_pipeline_authorization();
        $addition = is_array($authorization['deviceAddition'] ?? null) ? $authorization['deviceAddition'] : array();
        if (empty($addition['request']) || empty($addition['newDevicePossessionSignature'])) {
            $this->redirect_settings_with_notice('v2-pipeline-failed');
        }
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="digitalownership-wordpress-pipeline-request.json"');
        echo wp_json_encode($addition, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON was assembled from validated service data and is served as a download.
        exit;
    }

    public function submit_v2_pipeline_authorization() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot authorize this WordPress installation.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_submit_v2_pipeline_authorization');
        $token = get_option(self::OPTION_SITE_TOKEN, '');
        $authorization = $this->v2_site_pipeline_authorization();
        if (!$token || !$this->linked_account_identity($token) || 'pending_authorization' !== ($authorization['status'] ?? '')) {
            $this->redirect_settings_with_notice('v2-pipeline-failed');
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The uploaded JSON is decoded and structurally validated before use.
        $upload = isset($_FILES['dovp_v2_approved_device_addition']) && is_array($_FILES['dovp_v2_approved_device_addition']) ? $_FILES['dovp_v2_approved_device_addition'] : array();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked against UPLOAD_ERR_OK and is_uploaded_file() below.
        $temporary_path = $upload['tmp_name'] ?? '';
        if (UPLOAD_ERR_OK !== absint($upload['error'] ?? UPLOAD_ERR_NO_FILE) || !$temporary_path || !is_uploaded_file($temporary_path) || filesize($temporary_path) > 262144) {
            $this->redirect_settings_with_notice('v2-pipeline-failed');
        }
        $decoded = json_decode((string) file_get_contents($temporary_path), true);
        $approved = is_array($decoded['device'] ?? null) ? $decoded['device'] : $decoded;
        $request = is_array($approved['request'] ?? null) ? $approved['request'] : array();
        $expected_address = strtolower(sanitize_text_field($authorization['deviceAddress'] ?? ''));
        if (!is_array($approved) || !$request || 2 !== absint($request['role'] ?? 0) || strtolower(sanitize_text_field($request['newDevice'] ?? '')) !== $expected_address || empty($approved['newDevicePossessionSignature']) || empty($approved['authorizingDeviceSignature'])) {
            $this->redirect_settings_with_notice('v2-pipeline-failed');
        }
        $payload = array(
            'request' => $request,
            'newDevicePossessionSignature' => sanitize_text_field($approved['newDevicePossessionSignature']),
            'authorizingDeviceSignature' => sanitize_text_field($approved['authorizingDeviceSignature']),
        );
        $response = wp_remote_post($this->credit_service_url() . '/v2/wordpress-pipeline/authorize', array(
            'timeout' => 30,
            'headers' => array('Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'),
            'body' => wp_json_encode($payload),
        ));
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        $device = is_array($body['device'] ?? null) ? $body['device'] : array();
        if (is_wp_error($response) || 201 !== wp_remote_retrieve_response_code($response) || 'pipeline' !== ($device['role'] ?? '') || empty($device['transactionHash'])) {
            $this->redirect_v2_pipeline_failure($response, $body);
        }
        update_option(self::OPTION_V2_PIPELINE_AUTHORIZATION, array(
            'status' => 'active',
            'deviceAddress' => sanitize_text_field($device['deviceAddress'] ?? $expected_address),
            'siteTokenHash' => $this->site_token_hash($token),
            'authorizationTransactionHash' => sanitize_text_field($device['transactionHash']),
            'authorizedAt' => gmdate('c'),
        ), false);
        $this->redirect_settings_with_notice('v2-pipeline-authorized');
    }

    public function download_v2_registration_request() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $version = isset($_REQUEST['version']) ? sanitize_key(wp_unslash($_REQUEST['version'])) : '';
        if (!$post_id || !current_user_can('manage_options')) wp_die(esc_html__('You cannot download this V2 registration request.', 'digitalownership-publication-verification'), 403);
        check_admin_referer('dovp_download_v2_registration_request_' . $post_id . '_' . $version);
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        $kind = isset($_REQUEST['artifact']) && 'manifest' === sanitize_key(wp_unslash($_REQUEST['artifact'])) ? 'manifest' : 'content';
        $artifact = is_array($record['manifest' === $kind ? 'v2ManifestPreparedArtifact' : 'v2PreparedArtifact'] ?? null) ? $record['manifest' === $kind ? 'v2ManifestPreparedArtifact' : 'v2PreparedArtifact'] : array();
        if (!$stored_version || 'v2' !== ($record['registrationProtocol'] ?? '') || empty($artifact['v2']['request']) || empty($artifact['v2']['deviceSignature'])) $this->redirect_with_notice($post_id, 'approval-unavailable');
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="digitalownership-wordpress-' . ('manifest' === $kind ? 'manifest' : 'fixed-content') . '-request.json"');
        echo wp_json_encode($artifact, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- validated signing artifact download.
        exit;
    }

    public function submit_v2_registration_approval() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $version = isset($_REQUEST['version']) ? sanitize_key(wp_unslash($_REQUEST['version'])) : '';
        if (!$post_id || !current_user_can('manage_options')) wp_die(esc_html__('You cannot submit this V2 registration approval.', 'digitalownership-publication-verification'), 403);
        check_admin_referer('dovp_submit_v2_registration_approval_' . $post_id . '_' . $version);
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        $token = get_option(self::OPTION_SITE_TOKEN, '');
        $kind = isset($_REQUEST['artifact']) && 'manifest' === sanitize_key(wp_unslash($_REQUEST['artifact'])) ? 'manifest' : 'content';
        $artifact_key = 'manifest' === $kind ? 'v2ManifestPreparedArtifact' : 'v2PreparedArtifact';
        $request_key = 'manifest' === $kind ? 'manifestRegistrationId' : 'registrationId';
        $status_key = 'manifest' === $kind ? 'manifestRegistrationStatus' : 'registrationStatus';
        $approval_status_key = 'manifest' === $kind ? 'manifestApprovalStatus' : 'approvalStatus';
        $artifact = is_array($record[$artifact_key] ?? null) ? $record[$artifact_key] : array();
        $request_id = sanitize_text_field($record[$request_key] ?? '');
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded below and compared field by field.
        $upload = isset($_FILES['dovp_v2_registration_approval']) && is_array($_FILES['dovp_v2_registration_approval']) ? $_FILES['dovp_v2_registration_approval'] : array();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked before use.
        $temporary_path = $upload['tmp_name'] ?? '';
        if (!$stored_version || !$token || 'v2' !== ($record['registrationProtocol'] ?? '') || !$request_id || UPLOAD_ERR_OK !== absint($upload['error'] ?? UPLOAD_ERR_NO_FILE) || !$temporary_path || !is_uploaded_file($temporary_path) || filesize($temporary_path) > 262144) $this->redirect_with_notice($post_id, 'approval-failed');
        $decoded = json_decode((string) file_get_contents($temporary_path), true);
        $approved = is_array($decoded['v2'] ?? null) ? $decoded['v2'] : $decoded;
        $expected = is_array($artifact['v2']['request'] ?? null) ? $artifact['v2']['request'] : array();
        $actual = is_array($approved['request'] ?? null) ? $approved['request'] : array();
        foreach (array('sourceFingerprintCommitment', 'emailClaimHash', 'deviceAddress', 'nonce', 'deadline') as $field) {
            if (!hash_equals(strtolower((string) ($expected[$field] ?? '')), strtolower((string) ($actual[$field] ?? '')))) $this->redirect_with_notice($post_id, 'approval-failed');
        }
        if (empty($approved['approvalSignature'])) $this->redirect_with_notice($post_id, 'approval-failed');
        $response = wp_remote_post($this->credit_service_url() . '/v2/wordpress-pipeline/registration-approvals/' . rawurlencode($request_id) . '/approve', array('timeout' => 30, 'headers' => array('Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'), 'body' => wp_json_encode(array('approvalSignature' => sanitize_text_field($approved['approvalSignature'])))));
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response) || empty($body['registration']['id'])) $this->redirect_with_notice($post_id, 'approval-failed');
        $record[$status_key] = sanitize_key($body['registration']['status'] ?? 'queued');
        $record[$approval_status_key] = 'approved';
        $records = $this->publication_records($post_id);
        $records[$stored_version] = $record;
        $this->save_publication_records($post_id, $records);
        $this->schedule_publication_workflow($post_id, $stored_version, 15);
        $this->redirect_with_notice($post_id, 'v2-registration-approval-submitted');
    }

    public function request_publication_approval() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $version = isset($_REQUEST['version']) ? sanitize_key(wp_unslash($_REQUEST['version'])) : '';
        if (!$post_id || !current_user_can('manage_options')) wp_die(esc_html__('You cannot request publication approval.', 'digitalownership-publication-verification'), 403);
        check_admin_referer('dovp_request_publication_approval_' . $post_id . '_' . $version);
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        $token = get_option(self::OPTION_SITE_TOKEN, '');
        $post = get_post($post_id);
        if (!$token || !$post || !$this->is_candidate_record($record) || 'approved' !== ($record['editorialStatus'] ?? '') || !$this->snapshot_matches_post($post, $record)) {
            $this->redirect_with_notice($post_id, 'approval-unavailable');
        }
        if (!$this->linked_account_identity($token)) {
            $this->redirect_with_notice($post_id, 'account-connection-pending');
        }
        if (!$this->create_content_approval($post_id, $stored_version, $record, $token)) {
            $this->redirect_with_notice($post_id, 'approval-failed');
        }
        $records = $this->publication_records($post_id);
        $records[$stored_version] = $record;
        $this->save_publication_records($post_id, $records);
        $this->schedule_publication_workflow($post_id, $stored_version, 15);
        $this->redirect_with_notice($post_id, 'approval-requested');
    }

    private function create_content_approval($post_id, $version, &$record, $token) {
        $path = is_array($record) ? $this->safe_storage_path($record['contentPath'] ?? '') : false;
        if (!$token || !$path || !is_readable($path)) {
            return false;
        }
        if ($this->v2_site_pipeline_active()) {
            return $this->create_v2_content_approval($post_id, $version, $record, $token, $path);
        }
        $approval_terminal = in_array($record['approvalStatus'] ?? '', array('expired', 'rejected'), true);
        $approval_attempt = sanitize_text_field($record['approvalAttempt'] ?? '');
        if (!$approval_attempt || $approval_terminal) {
            $approval_attempt = wp_generate_uuid4();
        }
        $response = wp_remote_post($this->credit_service_url() . '/approvals', array('timeout' => 20, 'headers' => array('Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'), 'body' => wp_json_encode(array('sourceHash' => hash_file('sha512', $path), 'hashScope' => 'digitalownership-exact-file-v1', 'registryAddress' => self::REGISTRY_ADDRESS, 'chainId' => self::CHAIN_ID, 'approvalMode' => 'required', 'immediateExecutionAcknowledged' => true, 'idempotencyKey' => 'wordpress-' . $post_id . '-' . $version . '-' . $approval_attempt))));
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        $status = is_wp_error($response) ? 0 : wp_remote_retrieve_response_code($response);
        if (201 !== $status || empty($body['approval']['id']) || empty($body['approval']['approvalUrl'])) {
            return false;
        }
        $record['approvalId'] = $body['approval']['id'];
        $record['approvalUrl'] = $this->publication_approval_url($body['approval']['approvalUrl'], $post_id, $record);
        $record['approvalStatus'] = $body['approval']['status'] ?? 'pending';
        $record['approvalAttempt'] = $approval_attempt;
        unset($record['registrationId'], $record['registrationStatus'], $record['registrationError'], $record['registrationResult']);
        return true;
    }

    private function site_token_hash($token = '') {
        $token = $token ? $token : get_option(self::OPTION_SITE_TOKEN, '');
        return $token ? hash('sha256', (string) $token) : '';
    }

    private function v2_site_pipeline_authorization() {
        $authorization = get_option(self::OPTION_V2_PIPELINE_AUTHORIZATION, array());
        $site_token_hash = $this->site_token_hash();
        if (!is_array($authorization) || !$site_token_hash || empty($authorization['siteTokenHash']) || !hash_equals($site_token_hash, (string) $authorization['siteTokenHash'])) {
            return array();
        }
        return $authorization;
    }

    private function v2_site_pipeline_active() {
        $authorization = $this->v2_site_pipeline_authorization();
        return is_array($authorization) && 'active' === ($authorization['status'] ?? '') && !empty($authorization['deviceAddress']);
    }

    private function create_v2_content_approval($post_id, $version, &$record, $token, $path) {
        $attempt = sanitize_text_field($record['approvalAttempt'] ?? '');
        if (!$attempt || 'v2' !== ($record['registrationProtocol'] ?? '') || in_array($record['registrationStatus'] ?? '', array('expired', 'declined', 'failed'), true)) {
            $attempt = wp_generate_uuid4();
        }
        $response = wp_remote_post($this->credit_service_url() . '/v2/wordpress-pipeline/registration-approvals', array(
            'timeout' => 30,
            'headers' => array('Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'),
            'body' => wp_json_encode(array(
                'sourceHash' => hash_file('sha512', $path),
                'hashScope' => 'digitalownership-exact-file-v1',
                'fileName' => basename($path),
                'idempotencyKey' => 'wordpress-v2-' . $post_id . '-' . $version . '-' . $attempt,
            )),
        ));
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        $registration = is_array($body['registration'] ?? null) ? $body['registration'] : array();
        $artifact = is_array($body['preparedArtifact'] ?? null) ? $body['preparedArtifact'] : array();
        if (is_wp_error($response) || 202 !== wp_remote_retrieve_response_code($response) || empty($registration['id']) || empty($body['reviewUrl']) || empty($artifact['v2']['request']) || empty($artifact['v2']['deviceSignature'])) {
            $this->remember_v2_publication_approval_failure($response, $body);
            return false;
        }
        $record['registrationProtocol'] = 'v2';
        $record['approvalId'] = sanitize_text_field($registration['id']);
        $record['approvalUrl'] = $this->publication_approval_url($body['reviewUrl'], $post_id, $record);
        $record['approvalStatus'] = 'pending';
        $record['approvalAttempt'] = $attempt;
        $record['registrationId'] = sanitize_text_field($registration['id']);
        $record['registrationStatus'] = sanitize_key($registration['status'] ?? 'pending_approval');
        $record['registrationError'] = sanitize_text_field($registration['error'] ?? '');
        $record['v2PreparedArtifact'] = $artifact;
        unset($record['registrationResult']);
        return true;
    }

    public function refresh_publication_approval() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $version = isset($_REQUEST['version']) ? sanitize_key(wp_unslash($_REQUEST['version'])) : '';
        if (!$post_id || !current_user_can('edit_post', $post_id)) wp_die(esc_html__('You cannot check publication approval.', 'digitalownership-publication-verification'), 403);
        check_admin_referer('dovp_refresh_publication_approval_' . $post_id . '_' . $version);
        if (!$this->linked_account_identity()) {
            $this->redirect_with_notice($post_id, 'account-connection-pending');
        }
        $this->process_publication_workflow($post_id, $version);
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        $this->redirect_with_notice($post_id, $this->record_is_publicly_released($record) && !empty($record['manifestUrl']) ? 'manifest-published' : 'approval-refreshed');
    }

    public function request_manifest_approval() {
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $version = isset($_REQUEST['version']) ? sanitize_key(wp_unslash($_REQUEST['version'])) : '';
        if (!$post_id || !current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot request evidence-file review.', 'digitalownership-publication-verification'), 403);
        }
        check_admin_referer('dovp_request_manifest_approval_' . $post_id . '_' . $version);

        $post = get_post($post_id);
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        $token = get_option(self::OPTION_SITE_TOKEN, '');
        $content_completed = 'completed' === ($record['registrationStatus'] ?? '') && !empty($record['registrationResult']);
        $terminal = in_array($record['manifestApprovalStatus'] ?? '', array('expired', 'rejected'), true);
        if (!$token || !$post || !$this->is_candidate_record($record) || 'approved' !== ($record['editorialStatus'] ?? '') || !$content_completed || empty($record['manifestDraft']) || !$terminal || !$this->snapshot_matches_post($post, $record)) {
            $this->redirect_with_notice($post_id, 'approval-unavailable');
        }
        if (!$this->linked_account_identity($token)) {
            $this->redirect_with_notice($post_id, 'account-connection-pending');
        }
        $requested = $this->create_manifest_approval($post_id, $stored_version, $record, $token);
        if (!$requested && 'insufficient_credits' !== ($record['manifestRegistrationStatus'] ?? '')) {
            $this->redirect_with_notice($post_id, 'approval-failed');
        }
        $records = $this->publication_records($post_id);
        $records[$stored_version] = $record;
        $this->save_publication_records($post_id, $records);
        if (!$requested) {
            $this->redirect_with_notice($post_id, 'approval-refreshed');
        }
        $this->schedule_publication_workflow($post_id, $stored_version, 15);
        $this->redirect_with_notice($post_id, 'manifest-approval-requested');
    }

    public function process_publication_workflow($post_id, $version) {
        $post_id = absint($post_id);
        $version = sanitize_key($version);
        list($stored_version, $record) = $this->record_for_version($post_id, $version);
        $token = get_option(self::OPTION_SITE_TOKEN, '');
        $post = get_post($post_id);
        if (!$post_id || !$stored_version || !is_array($record) || !$token || !$this->linked_account_identity($token)) {
            return;
        }

        $this->ensure_manifest_draft_token($record);
        $this->refresh_approval_and_registration($token, $post_id, $record, 'content');
        $this->return_terminal_content_review_to_administrator($record);
        $ready_to_release = $post
            && $this->is_candidate_record($record)
            && 'approved' === ($record['editorialStatus'] ?? '')
            && $this->snapshot_matches_post($post, $record);
        $v2_content_only = 'v2' === ($record['registrationProtocol'] ?? '');
        if ($ready_to_release && 'completed' === ($record['registrationStatus'] ?? '') && empty($record['manifestDraft'])) {
            $this->prepare_manifest_draft(
                $post_id,
                $stored_version,
                $record,
                $token,
                is_array($record['requestedPreviousVersions'] ?? null) ? $record['requestedPreviousVersions'] : array(),
                sanitize_textarea_field($record['requestedRevisionNote'] ?? '')
            );
        }
        if ($ready_to_release && !empty($record['manifestDraft']) && empty($record['manifestApprovalId']) && empty($record['manifestRegistrationId'])) {
            $this->create_manifest_approval($post_id, $stored_version, $record, $token);
        }
        if ($v2_content_only) {
            $this->refresh_v2_manifest_registration($token, $post_id, $record);
            if ($ready_to_release && !empty($record['manifestUrl'])) {
                $this->release_completed_version($post_id, $stored_version, $record);
            }
        } else {
            $this->refresh_approval_and_registration($token, $post_id, $record, 'manifest');
            if ($ready_to_release && !empty($record['manifestUrl'])) {
                $this->release_completed_version($post_id, $stored_version, $record);
            }
        }

        if (!$this->record_is_publicly_released($record) && !empty($record['manifestUrl']) && !$ready_to_release) {
            $record['publicationError'] = $this->publication_release_blocker($post, $record);
        }

        $records = $this->publication_records($post_id);
        $records[$stored_version] = $record;
        $this->save_publication_records($post_id, $records);

        $content_open = in_array($record['approvalStatus'] ?? '', array('pending', 'approved'), true) && 'completed' !== ($record['registrationStatus'] ?? '');
        $manifest_open = !empty($record['manifestDraft']) && in_array($record['manifestApprovalStatus'] ?? '', array('pending', 'approved'), true) && empty($record['manifestUrl']);
        if ($ready_to_release && ($content_open || $manifest_open)) {
            $this->schedule_publication_workflow($post_id, $stored_version, 30);
        }
    }

    private function return_terminal_content_review_to_administrator(&$record) {
        if (!is_array($record)
            || 'approved' !== ($record['editorialStatus'] ?? '')
            || ('completed' === ($record['registrationStatus'] ?? '') && !empty($record['registrationResult']))) {
            return false;
        }
        $outcome = sanitize_key($record['approvalStatus'] ?? '');
        $v2_outcome = sanitize_key($record['registrationStatus'] ?? '');
        if (!in_array($outcome, array('expired', 'rejected'), true) && !('v2' === ($record['registrationProtocol'] ?? '') && in_array($v2_outcome, array('expired', 'declined', 'failed'), true))) {
            return false;
        }
        $record['editorialStatus'] = 'pending';
        $record['contentReviewOutcome'] = in_array($v2_outcome, array('expired', 'declined', 'failed'), true) ? $v2_outcome : $outcome;
        $record['contentReviewOutcomeAt'] = gmdate('c');
        unset($record['approvalId'], $record['approvalUrl'], $record['approvalStatus'], $record['approvalAttempt'], $record['registrationId'], $record['registrationStatus'], $record['registrationError'], $record['registrationResult'], $record['registrationProtocol'], $record['v2PreparedArtifact']);
        return true;
    }

    private function refresh_approval_and_registration($token, $post_id, &$record, $kind) {
        $is_manifest = 'manifest' === $kind;
        if (!$is_manifest && 'v2' === ($record['registrationProtocol'] ?? '')) {
            $this->refresh_v2_content_registration($token, $post_id, $record);
            return;
        }
        $approval_id_key = $is_manifest ? 'manifestApprovalId' : 'approvalId';
        $approval_status_key = $is_manifest ? 'manifestApprovalStatus' : 'approvalStatus';
        $approval_url_key = $is_manifest ? 'manifestApprovalUrl' : 'approvalUrl';
        $registration_id_key = $is_manifest ? 'manifestRegistrationId' : 'registrationId';
        $registration_status_key = $is_manifest ? 'manifestRegistrationStatus' : 'registrationStatus';
        $registration_error_key = $is_manifest ? 'manifestRegistrationError' : 'registrationError';
        $registration_result_key = $is_manifest ? 'manifestRegistrationResult' : 'registrationResult';
        $registration_id = sanitize_text_field($record[$registration_id_key] ?? '');

        if (!empty($record[$approval_id_key])) {
            $approval = $this->linked_service_get('/approvals/' . rawurlencode($record[$approval_id_key]), $token);
            if (!empty($approval['approval']) && is_array($approval['approval'])) {
                $record[$approval_status_key] = sanitize_key($approval['approval']['status'] ?? '');
                $record[$approval_url_key] = $this->publication_approval_url($approval['approval']['approvalUrl'] ?? $record[$approval_url_key] ?? '', $post_id, $record, $kind);
                $registration_id = sanitize_text_field($approval['approval']['registrationRequestId'] ?? '');
            }
        }
        if (!$registration_id) {
            return;
        }
        $record[$registration_id_key] = $registration_id;
        $registration = $this->linked_service_get('/registrations/' . rawurlencode($registration_id), $token);
        if (empty($registration['registration']) || !is_array($registration['registration'])) {
            return;
        }
        $result = $registration['registration'];
        $record[$registration_status_key] = sanitize_key($result['status'] ?? '');
        $record[$registration_error_key] = sanitize_text_field($result['error'] ?? '');
        if ('completed' !== $record[$registration_status_key]) {
            return;
        }
        if ($is_manifest) {
            if ($this->publish_completed_manifest($post_id, sanitize_key($record['version'] ?? ''), $record, $result)) {
                $record[$registration_error_key] = '';
            } else {
                $record[$registration_error_key] = __('The completed registration did not match the prepared public evidence file.', 'digitalownership-publication-verification');
            }
            return;
        }
        if (!empty($result['result']) && is_array($result['result'])) {
            $record[$registration_result_key] = $this->public_registration_result($result['result']);
        }
    }

    private function refresh_v2_content_registration($token, $post_id, &$record) {
        $registration_id = sanitize_text_field($record['registrationId'] ?? '');
        if (!$registration_id) return;
        $response = $this->linked_service_get('/v2/wordpress-pipeline/registrations/' . rawurlencode($registration_id), $token);
        $registration = is_array($response['registration'] ?? null) ? $response['registration'] : array();
        if (!$registration) return;
        $record['registrationStatus'] = sanitize_key($registration['status'] ?? '');
        $record['registrationError'] = sanitize_text_field($registration['error'] ?? '');
        if ('pending_approval' === $record['registrationStatus']) $record['approvalStatus'] = 'pending';
        if (in_array($record['registrationStatus'], array('queued', 'processing'), true)) $record['approvalStatus'] = 'approved';
        if (in_array($record['registrationStatus'], array('expired', 'declined', 'failed'), true)) $record['approvalStatus'] = sanitize_key($record['registrationStatus']);
        if ('completed' !== $record['registrationStatus']) return;
        $result = is_array($registration['result'] ?? null) ? $registration['result'] : array();
        $relay = is_array($result['relay'] ?? null) ? $result['relay'] : array();
        if (empty($relay['transactionHash']) || empty($relay['registryKey'])) {
            $record['registrationError'] = __('The service reports a completed fixed-content registration but did not return its required transaction hash and registry key. Refresh once more; if this remains, inspect the service registration record before continuing.', 'digitalownership-publication-verification');
            return;
        }
        $record['registrationResult'] = array(
            'documentHash' => strtolower(sanitize_text_field($registration['sourceHash'] ?? '')),
            'registryAddress' => sanitize_text_field($relay['registryAddress'] ?? $registration['registryAddress'] ?? ''),
            'registryKey' => sanitize_text_field($relay['registryKey']),
            'transactionHash' => sanitize_text_field($relay['transactionHash']),
            'chainId' => sanitize_text_field($relay['chainId'] ?? $registration['chainId'] ?? ''),
            'blockNumber' => sanitize_text_field((string) ($relay['blockNumber'] ?? '')),
            'registeredAt' => sanitize_text_field($relay['registeredAt'] ?? ''),
            'registrationMethod' => 'v2_account_approved',
            'authorizationMode' => 'account-approved',
            'authorizationDeviceAddress' => sanitize_text_field($registration['deviceAddress'] ?? $relay['registrant'] ?? ''),
            'authorizationDeviceRole' => 'pipeline',
            'approvalDeviceAddress' => sanitize_text_field($registration['approvalDeviceAddress'] ?? ''),
            'registrationWallet' => sanitize_text_field($relay['registrant'] ?? $registration['deviceAddress'] ?? ''),
            'directoryAddress' => sanitize_text_field($registration['directoryAddress'] ?? ''),
        );
        $record['approvalStatus'] = 'approved';
        unset($record['registrationError']);
    }

    private function refresh_v2_manifest_registration($token, $post_id, &$record) {
        $registration_id = sanitize_text_field($record['manifestRegistrationId'] ?? '');
        if (!$registration_id) return;
        $response = $this->linked_service_get('/v2/wordpress-pipeline/registrations/' . rawurlencode($registration_id), $token);
        $registration = is_array($response['registration'] ?? null) ? $response['registration'] : array();
        if (!$registration) return;
        $record['manifestRegistrationStatus'] = sanitize_key($registration['status'] ?? '');
        $record['manifestRegistrationError'] = sanitize_text_field($registration['error'] ?? '');
        if ('pending_approval' === $record['manifestRegistrationStatus']) $record['manifestApprovalStatus'] = 'pending';
        if (in_array($record['manifestRegistrationStatus'], array('queued', 'processing'), true)) $record['manifestApprovalStatus'] = 'approved';
        if ('completed' !== $record['manifestRegistrationStatus']) return;
        $result = is_array($registration['result'] ?? null) ? $registration['result'] : array();
        $relay = is_array($result['relay'] ?? null) ? $result['relay'] : array();
        if (empty($relay['transactionHash']) || empty($relay['registryKey'])) {
            $record['manifestRegistrationError'] = __('The service reports a completed evidence-file registration but did not return its required transaction hash and registry key. Refresh once more; if this remains, inspect the service registration record before publishing.', 'digitalownership-publication-verification');
            return;
        }
        $contents = (string) ($record['manifestDraft'] ?? '');
        $expected_hash = strtolower(sanitize_text_field($record['manifestDraftSha512'] ?? ''));
        $content_path = $this->safe_storage_path($record['contentPath'] ?? '');
        $manifest = json_decode($contents, true);
        if (!$contents) {
            $record['manifestRegistrationError'] = __('The evidence-file registration completed, but this WordPress workflow no longer contains the exact evidence-file draft that was approved. WordPress will not publish from incomplete local evidence.', 'digitalownership-publication-verification');
            return;
        }
        if (1 !== preg_match('/^[a-f0-9]{128}$/', $expected_hash)) {
            $record['manifestRegistrationError'] = __('The evidence-file registration completed, but WordPress no longer has a valid stored SHA-512 for its approved evidence-file draft. WordPress will not publish from incomplete local evidence.', 'digitalownership-publication-verification');
            return;
        }
        if (!hash_equals($expected_hash, hash('sha512', $contents))) {
            $record['manifestRegistrationError'] = __('The locally stored evidence-file draft no longer matches the SHA-512 that was approved and registered. A revision note approved before the request is part of that draft; this warning means the retained draft itself changed or was corrupted afterwards.', 'digitalownership-publication-verification');
            return;
        }
        if (!$content_path || !is_readable($content_path)) {
            $record['manifestRegistrationError'] = __('The evidence-file registration completed, but the locally retained fixed-content JSON is missing or unreadable. WordPress will not publish without the exact fixed file.', 'digitalownership-publication-verification');
            return;
        }
        if (!$this->manifest_matches_content($manifest, $record['contentUrl'], $content_path)) {
            $record['manifestRegistrationError'] = __('The approved evidence-file draft no longer describes the locally retained fixed-content JSON. A revision note does not cause this: it is included before approval. This indicates a changed or inconsistent local fixed file or workflow record.', 'digitalownership-publication-verification');
            return;
        }
        $directory = $this->version_directory($post_id, sanitize_key($record['version'] ?? ''));
        $final_path = trailingslashit($directory) . 'manifest.json';
        if (!wp_mkdir_p($directory) || false === file_put_contents($final_path, $contents, LOCK_EX)) {
            $record['manifestRegistrationError'] = __('The evidence file completed on-chain but WordPress could not write its local public manifest. Check the uploads directory permissions.', 'digitalownership-publication-verification');
            return;
        }
        $record['manifestPath'] = $this->relative_storage_path($final_path);
        $record['manifestUrl'] = $this->artifact_url($post_id, sanitize_key($record['version'] ?? ''), 'manifest', 'json');
        $record['manifestRegistrationResult'] = array(
            'documentHash' => strtolower(sanitize_text_field($registration['sourceHash'] ?? '')),
            'registryAddress' => sanitize_text_field($relay['registryAddress'] ?? $registration['registryAddress'] ?? ''),
            'registryKey' => sanitize_text_field($relay['registryKey']),
            'transactionHash' => sanitize_text_field($relay['transactionHash']),
            'chainId' => sanitize_text_field($relay['chainId'] ?? $registration['chainId'] ?? ''),
            'blockNumber' => sanitize_text_field((string) ($relay['blockNumber'] ?? '')),
            'registeredAt' => sanitize_text_field($relay['registeredAt'] ?? ''),
            'registrationMethod' => 'v2_account_approved',
            'authorizationMode' => 'account-approved',
            'authorizationDeviceAddress' => sanitize_text_field($registration['deviceAddress'] ?? $relay['registrant'] ?? ''),
            'authorizationDeviceRole' => 'pipeline',
            'approvalDeviceAddress' => sanitize_text_field($registration['approvalDeviceAddress'] ?? ''),
            'registrationWallet' => sanitize_text_field($relay['registrant'] ?? $registration['deviceAddress'] ?? ''),
            'directoryAddress' => sanitize_text_field($registration['directoryAddress'] ?? ''),
        );
        $record['manifestApprovalStatus'] = 'approved';
        unset($record['manifestRegistrationError']);
    }

    private function prepare_manifest_draft($post_id, $version, &$record, $token, $previous_versions = array(), $revision_note = '') {
        $content_path = $this->safe_storage_path($record['contentPath'] ?? '');
        $registration = is_array($record['registrationResult'] ?? null) ? $record['registrationResult'] : array();
        if (!$content_path || !is_readable($content_path) || 'completed' !== ($record['registrationStatus'] ?? '') || !$this->valid_public_registration($registration)) {
            return false;
        }
        $registration_target = array();
        if ('v2' === ($record['registrationProtocol'] ?? '')) {
            $chain_id = (string) ($registration['chainId'] ?? '');
            $registry_address = (string) ($registration['registryAddress'] ?? '');
            $directory_address = (string) ($registration['directoryAddress'] ?? '');
            if (1 !== preg_match('/^(?:[1-9][0-9]*|0x0*[1-9a-f][0-9a-f]*)$/iD', $chain_id)
                || 1 !== preg_match('/^0x(?!0{40}$)[a-f0-9]{40}$/iD', $registry_address)
                || 1 !== preg_match('/^0x(?!0{40}$)[a-f0-9]{40}$/iD', $directory_address)) {
                $record['manifestRegistrationError'] = __('The completed fixed-content registration is missing a valid chain, Registry, or Account Key Directory. Refresh the registration status before starting evidence-file approval.', 'digitalownership-publication-verification');
                return false;
            }
            $registration_target = array(
                'chainId' => $chain_id,
                'registryAddress' => $registry_address,
                'directoryAddress' => $directory_address,
            );
        }
        $identity = $this->linked_service_get('/publication-identity', $token);
        $email = strtolower(sanitize_email($identity['registrationEmail'] ?? ''));
        if (!is_email($email)) {
            return false;
        }
        $post = get_post($post_id);
        $publisher = sanitize_text_field(get_bloginfo('name'));
        if (!$publisher) $publisher = wp_parse_url(home_url(), PHP_URL_HOST) ?: 'Publisher';
        $manifest = array(
            'schema' => self::MANIFEST_SCHEMA,
            'publisher' => $publisher,
            'registrationEmail' => $email,
            'publishedAt' => gmdate('c'),
            'files' => array(array_merge(array(
                'label' => sanitize_text_field(get_the_title($post)),
                'url' => $record['contentUrl'],
                'sha512' => strtolower(hash_file('sha512', $content_path)),
                'hashScope' => 'digitalownership-exact-file-v1',
                'registryKey' => strtolower($registration['registryKey']),
                'transactionHash' => strtolower($registration['transactionHash']),
            ), $registration_target)),
        );
        // `supersedes` is always the immediate predecessor. `previousVersions`
        // is an optional reader-facing selection of older versions, excluding
        // that immediate predecessor so the manifest does not say the same
        // thing twice.
        $supersedes = is_array($record['supersedes'] ?? null) ? $record['supersedes'] : null;
        if ($supersedes) {
            $manifest['supersedes'] = $supersedes;
        }
        $previous_versions = array_values(array_filter($previous_versions, static function ($previous) use ($supersedes) {
            return is_array($previous) && (!$supersedes || ($previous['version'] ?? '') !== ($supersedes['version'] ?? ''));
        }));
        if ($previous_versions) {
            $manifest['previousVersions'] = $previous_versions;
        }
        $revision_note = sanitize_textarea_field($revision_note);
        if ($revision_note) {
            $manifest['revisionNote'] = $revision_note;
        }
        if (!$this->manifest_matches_content($manifest, $record['contentUrl'], $content_path)) {
            return false;
        }
        $contents = wp_json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        $record['manifestDraft'] = $contents;
        $record['manifestDraftSha512'] = hash('sha512', $contents);
        $record['manifestDraftToken'] = wp_generate_password(32, false, false);
        $record['manifestRegistrationEmail'] = $email;
        $record['manifestPublishedAt'] = $manifest['publishedAt'];
        $record['previousVersions'] = $previous_versions;
        $record['revisionNote'] = $revision_note;
        unset($record['manifestApprovalId'], $record['manifestApprovalUrl'], $record['manifestApprovalStatus'], $record['manifestApprovalAttempt'], $record['manifestRegistrationId'], $record['manifestRegistrationStatus'], $record['manifestRegistrationError'], $record['manifestRegistrationResult']);
        return true;
    }

    private function create_manifest_approval($post_id, $version, &$record, $token) {
        if ('v2' === ($record['registrationProtocol'] ?? '')) {
            return $this->create_v2_manifest_approval($post_id, $version, $record, $token);
        }
        $contents = (string) ($record['manifestDraft'] ?? '');
        $expected_hash = strtolower(sanitize_text_field($record['manifestDraftSha512'] ?? ''));
        if (!$contents || !$expected_hash || !hash_equals($expected_hash, hash('sha512', $contents))) {
            return false;
        }
        $approval_terminal = in_array($record['manifestApprovalStatus'] ?? '', array('expired', 'rejected'), true);
        $approval_attempt = sanitize_text_field($record['manifestApprovalAttempt'] ?? '');
        if (!$approval_attempt || $approval_terminal) {
            $approval_attempt = wp_generate_uuid4();
        }
        $response = wp_remote_post($this->credit_service_url() . '/approvals', array('timeout' => 20, 'headers' => array('Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'), 'body' => wp_json_encode(array('sourceHash' => $expected_hash, 'hashScope' => 'digitalownership-exact-file-v1', 'registryAddress' => self::REGISTRY_ADDRESS, 'chainId' => self::CHAIN_ID, 'approvalMode' => 'required', 'immediateExecutionAcknowledged' => true, 'idempotencyKey' => 'wordpress-manifest-' . $post_id . '-' . $version . '-' . $approval_attempt))));
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        if (201 !== (is_wp_error($response) ? 0 : wp_remote_retrieve_response_code($response)) || empty($body['approval']['id']) || empty($body['approval']['approvalUrl'])) {
            return false;
        }
        $record['manifestApprovalId'] = $body['approval']['id'];
        $record['manifestApprovalUrl'] = $this->publication_approval_url($body['approval']['approvalUrl'], $post_id, $record, 'manifest');
        $record['manifestApprovalStatus'] = sanitize_key($body['approval']['status'] ?? 'pending');
        $record['manifestApprovalAttempt'] = $approval_attempt;
        unset($record['manifestRegistrationId'], $record['manifestRegistrationStatus'], $record['manifestRegistrationError'], $record['manifestRegistrationResult']);
        return true;
    }

    private function create_v2_manifest_approval($post_id, $version, &$record, $token) {
        $contents = (string) ($record['manifestDraft'] ?? '');
        $expected_hash = strtolower(sanitize_text_field($record['manifestDraftSha512'] ?? ''));
        if (!$contents || !$expected_hash || !hash_equals($expected_hash, hash('sha512', $contents))) return false;
        $attempt = sanitize_text_field($record['manifestApprovalAttempt'] ?? '');
        if (!$attempt || in_array($record['manifestRegistrationStatus'] ?? '', array('expired', 'declined', 'failed'), true)) $attempt = wp_generate_uuid4();
        $response = wp_remote_post($this->credit_service_url() . '/v2/wordpress-pipeline/registration-approvals', array(
            'timeout' => 30,
            'headers' => array('Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'),
            'body' => wp_json_encode(array(
                'sourceHash' => $expected_hash,
                'hashScope' => 'digitalownership-exact-file-v1',
                'fileName' => 'manifest.json',
                'idempotencyKey' => 'wordpress-v2-manifest-' . $post_id . '-' . $version . '-' . $attempt,
            )),
        ));
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        $registration = is_array($body['registration'] ?? null) ? $body['registration'] : array();
        $artifact = is_array($body['preparedArtifact'] ?? null) ? $body['preparedArtifact'] : array();
        $http_status = is_wp_error($response) ? 0 : wp_remote_retrieve_response_code($response);
        if (402 === $http_status) {
            $record['manifestRegistrationStatus'] = 'insufficient_credits';
            $record['manifestApprovalAttempt'] = $attempt;
            unset($record['manifestApprovalId'], $record['manifestApprovalUrl'], $record['manifestApprovalStatus'], $record['manifestRegistrationId'], $record['manifestRegistrationError'], $record['v2ManifestPreparedArtifact']);
            return false;
        }
        if (202 !== $http_status || empty($registration['id']) || empty($body['reviewUrl']) || empty($artifact['v2']['request'])) {
            if ('insufficient_credits' === ($record['manifestRegistrationStatus'] ?? '')) {
                unset($record['manifestRegistrationStatus']);
            }
            $record['manifestRegistrationError'] = sanitize_text_field($body['error'] ?? '')
                ?: __('Could not request evidence-file approval. Refresh the registration status to try again.', 'digitalownership-publication-verification');
            return false;
        }
        $record['manifestApprovalId'] = sanitize_text_field($registration['id']);
        $record['manifestApprovalUrl'] = $this->publication_approval_url($body['reviewUrl'], $post_id, $record, 'manifest');
        $record['manifestApprovalStatus'] = 'pending';
        $record['manifestApprovalAttempt'] = $attempt;
        $record['manifestRegistrationId'] = sanitize_text_field($registration['id']);
        $record['manifestRegistrationStatus'] = sanitize_key($registration['status'] ?? 'pending_approval');
        $record['manifestRegistrationError'] = sanitize_text_field($registration['error'] ?? '');
        $record['v2ManifestPreparedArtifact'] = $artifact;
        return true;
    }

    private function schedule_publication_workflow($post_id, $version, $delay) {
        $args = array(absint($post_id), sanitize_key($version));
        if (!wp_next_scheduled('dovp_process_publication_workflow', $args)) {
            wp_schedule_single_event(time() + max(5, absint($delay)), 'dovp_process_publication_workflow', $args);
        }
    }

    public function render_canonical_content($content) {
        // the_content can run with a different global post context. On a
        // singular page, the queried object is the publication being shown.
        $post_id = is_singular() ? get_queried_object_id() : get_the_ID();
        if (!$post_id) {
            return $this->diagnostic_content($content, 'no-post');
        }
        $this->maybe_recover_public_evidence($post_id);
        if ('1' !== get_post_meta($post_id, self::META_ENABLED, true)) {
            return $this->diagnostic_content($content, 'evidence-disabled');
        }
        $record = $this->active_record($post_id);
        if (!$record) {
            return $this->diagnostic_content($content, 'no-active-record');
        }
        $path = $this->safe_storage_path($record['contentPath'] ?? '');
        if (!$path || !is_readable($path)) {
            return $this->diagnostic_content($content, 'canonical-file-unreadable');
        }
        $source = file_get_contents($path);
        $rendered = $this->render_json_content($source);
        if (null === $rendered) {
            return $this->diagnostic_content($content, 'canonical-file-invalid');
        }
        return $this->diagnostic_content($rendered . $this->verification_panel($record), 'canonical-content-rendered');
    }

    public function add_discovery_links() {
        if (!is_singular()) {
            return;
        }
        $record = $this->active_record(get_queried_object_id());
        if (!$record) {
            return;
        }
        $type = 'application/json';
        printf("\n<link rel=\"alternate\" type=\"%s\" href=\"%s\" title=\"Canonical publication content\" />\n", esc_attr($type), esc_url($record['contentUrl']));
        if (!empty($record['manifestUrl'])) {
            printf("<link rel=\"provenance\" type=\"application/json\" href=\"%s\" title=\"DigitalOwnership publication manifest\" />\n", esc_url($record['manifestUrl']));
            printf("<link rel=\"alternate\" type=\"application/vnd.digitalownership.manifest+json\" href=\"%s\" title=\"DigitalOwnership publication manifest\" />\n", esc_url($record['manifestUrl']));
        }

        $post = get_post();
        if (!$post) {
            return;
        }
        $schema = array(
            '@context' => 'https://schema.org',
            '@type' => 'page' === $post->post_type ? 'WebPage' : 'Article',
            'headline' => get_the_title($post),
            'datePublished' => get_post_time('c', true, $post),
            'dateModified' => get_post_modified_time('c', true, $post),
            'mainEntityOfPage' => get_permalink($post),
            'author' => array('@type' => 'Person', 'name' => get_the_author_meta('display_name', $post->post_author)),
            'encoding' => array(
                '@type' => 'MediaObject',
                'contentUrl' => $record['contentUrl'],
                'encodingFormat' => $type,
            ),
            'subjectOf' => !empty($record['manifestUrl']) ? array(
                '@type' => 'WebPage',
                'name' => 'DigitalOwnership publication verification',
                'url' => $this->verification_url($record['manifestUrl']),
            ) : null,
        );
        $schema = array_filter($schema, static function ($value) { return null !== $value; });
        printf("<script type=\"application/ld+json\">%s</script>\n", wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP));
    }

    public function register_settings() {
        register_setting('dovp_settings_group', self::OPTION_SETTINGS, array($this, 'sanitize_settings'));
    }

    public function sanitize_settings($settings) {
        $verifier = isset($settings['verifier_url']) ? esc_url_raw(trim($settings['verifier_url'])) : '';
        if (!$verifier || 'https' !== wp_parse_url($verifier, PHP_URL_SCHEME)) {
            $verifier = $this->default_verifier_url();
        }
        return array('verifier_url' => untrailingslashit($verifier));
    }

    private function default_verifier_url() {
        $host = wp_parse_url($this->credit_service_url(), PHP_URL_HOST);
        return 'stagingdigitalownership.squaredant.com' === $host
            ? self::STAGING_VERIFIER_URL
            : self::PRODUCTION_VERIFIER_URL;
    }

    private function verifier_base_url() {
        if (defined('DOVP_VERIFIER_URL')) {
            $configured = esc_url_raw((string) DOVP_VERIFIER_URL);
            if ($configured && 'https' === wp_parse_url($configured, PHP_URL_SCHEME)) return untrailingslashit($configured);
        }
        $settings = get_option(self::OPTION_SETTINGS, array());
        $configured = is_array($settings) ? esc_url_raw($settings['verifier_url'] ?? '') : '';
        $configured = untrailingslashit($configured);
        if (self::CREDIT_SERVICE_URL === $this->credit_service_url() && self::STAGING_VERIFIER_URL === $configured) {
            return self::PRODUCTION_VERIFIER_URL;
        }
        return $configured ?: $this->default_verifier_url();
    }

    private function active_record($post_id) {
        $this->maybe_recover_public_evidence($post_id);
        if ('1' !== get_post_meta($post_id, self::META_ENABLED, true)) {
            return null;
        }
        $version = get_post_meta($post_id, self::META_VERSION, true);
        $records = $this->publication_records($post_id);
        $record = $version && isset($records[$version]) ? $records[$version] : null;
        return $this->record_is_publicly_released($record) ? $record : null;
    }

    private function candidate_record($post_id) {
        $version = get_post_meta($post_id, self::META_CANDIDATE_VERSION, true);
        $records = $this->publication_records($post_id);
        $record = $version && isset($records[$version]) ? $records[$version] : null;
        return $this->is_candidate_record($record) ? $record : null;
    }

    private function revision_author_id($post_id) {
        return absint(get_post_meta($post_id, self::META_REVISION_AUTHOR, true));
    }

    private function revision_ready_for_editor($post_id) {
        $ready_at = sanitize_text_field(get_post_meta($post_id, self::META_REVISION_READY_AT, true));
        return $this->revision_author_id($post_id) && false !== strtotime($ready_at);
    }

    private function revision_author_note($post_id) {
        return sanitize_textarea_field(get_post_meta($post_id, self::META_REVISION_AUTHOR_NOTE, true));
    }

    private function revision_previous_versions($post_id) {
        $versions = get_post_meta($post_id, self::META_REVISION_PREVIOUS_VERSIONS, true);
        return is_array($versions) ? array_values(array_filter(array_map('sanitize_key', $versions))) : array();
    }

    private function candidate_is_locked($candidate) {
        return is_array($candidate) && in_array(
            sanitize_key($candidate['editorialStatus'] ?? ''),
            array('pending', 'approved'),
            true
        );
    }

    private function publication_edit_locked_for_user($post_id, $user_id) {
        $candidate = $this->candidate_record($post_id);
        if ($candidate) {
            if ($this->candidate_is_locked($candidate)) {
                return true;
            }
            if ('declined' === sanitize_key($candidate['editorialStatus'] ?? '')) {
                $revision_author = $this->revision_author_id($post_id);
                return $revision_author !== absint($user_id) && !user_can($user_id, self::CAP_MANAGE_FIXED_VERSIONS);
            }
            $candidate_author = absint($candidate['revisionAuthorId'] ?? 0);
            $working_author = absint($candidate['workingAuthorId'] ?? 0);
            if ($candidate_author) {
                return $candidate_author !== absint($user_id);
            }
        }

        $active = $this->active_record($post_id);
        if (!$active) {
            return false;
        }

        $revision_author = $this->revision_author_id($post_id);
        if (!$revision_author) {
            return true;
        }
        // Once submitted, the Writer and an Editor may collaborate on the
        // next editorial pass. WordPress's normal post-locking prevents
        // simultaneous saves. A later fixed version records one exact saved
        // state, so neither person can alter it once it enters review.
        if ($this->revision_ready_for_editor($post_id)) {
            return $revision_author !== absint($user_id) && !user_can($user_id, self::CAP_MANAGE_FIXED_VERSIONS);
        }
        return $revision_author !== absint($user_id);
    }

    public function prevent_locked_publication_edits($data, $postarr) {
        // The final release is a plugin-controlled status change after both
        // exact files have completed registration. It must not be treated as
        // an ordinary editor save.
        if ($this->workflow_publish_in_progress) {
            return $data;
        }
        $post_id = isset($postarr['ID']) ? absint($postarr['ID']) : 0;
        if (!$post_id || !in_array($data['post_type'] ?? '', array('post', 'page'), true)) {
            return $data;
        }

        $existing = get_post($post_id);
        // Selecting the DigitalOwnership workflow is a commitment to hold the
        // ordinary WordPress publication until the exact fixed content and its
        // evidence file have completed their separate approvals. The final
        // status transition is performed only by release_completed_version().
        if (in_array($data['post_status'] ?? '', array('publish', 'future'), true)
            && $this->workflow_requires_private_status($post_id)) {
            $data['post_status'] = 'draft';
        }
        if (!$existing || !$this->publication_edit_locked_for_user($post_id, get_current_user_id())) {
            // A private revision changes the working title and body, but it
            // cannot unpublish the public fixed version. Withdrawal is an
            // explicit administrator action after the revision is closed.
            if ($existing
                && $this->active_record($post_id)
                && !$this->publication_edit_locked_for_user($post_id, get_current_user_id())
                && $this->is_public_publication($existing)) {
                $data['post_status'] = $existing->post_status;
                $data['post_password'] = $existing->post_password;
            }
            return $data;
        }

        // The verified version remains the reader-facing version. Do not let a
        // regular save silently change the working source outside a revision.
        $data['post_title'] = $existing->post_title;
        $data['post_content'] = $existing->post_content;
        $data['post_excerpt'] = $existing->post_excerpt;
        $data['post_status'] = $existing->post_status;
        return $data;
    }

    private function workflow_requires_private_status($post_id) {
        if ($post_id && $this->active_record($post_id)) {
            return false;
        }
        if ($post_id && '1' === get_post_meta($post_id, self::META_ENABLED, true)) {
            return true;
        }
        if (empty($_POST['dovp_enabled']) || empty($_POST['dovp_save_post_nonce'])) {
            return false;
        }
        return wp_verify_nonce(
            sanitize_text_field(wp_unslash($_POST['dovp_save_post_nonce'])),
            'dovp_save_post'
        );
    }

    private function is_candidate_record($record) {
        return is_array($record)
            && !$this->record_is_publicly_released($record)
            && in_array($record['publicationMode'] ?? '', array('prepublication', 'revision'), true);
    }

    private function record_is_publicly_released($record) {
        return is_array($record) && !empty($record['publiclyReleased']);
    }

    private function has_active_prepublication_candidate($post_id) {
        $record = $this->candidate_record($post_id);
        return $record && 'prepublication' === ($record['publicationMode'] ?? '');
    }

    private function can_create_candidate_version($post) {
        return $post
            && in_array($post->post_type, array('post', 'page'), true)
            && in_array($post->post_status, array('draft', 'pending', 'private', 'publish'), true)
            && '' === (string) $post->post_password;
    }

    private function post_revision_hash($post) {
        if (!$post) {
            return '';
        }
        return hash('sha256', wp_json_encode(array(
            'title' => (string) $post->post_title,
            'content' => (string) $post->post_content,
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function snapshot_matches_post($post, $record) {
        $expected = is_array($record) ? sanitize_text_field($record['sourceRevisionHash'] ?? '') : '';
        return $expected && $post && hash_equals($expected, $this->post_revision_hash($post));
    }

    private function review_token_valid($record) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- An unguessable per-version token authorizes private account review.
        $provided = sanitize_text_field(wp_unslash($_GET['dovp_review'] ?? ''));
        $expected = is_array($record) ? sanitize_text_field($record['reviewToken'] ?? '') : '';
        return $provided && $expected && hash_equals($expected, $provided);
    }

    private function manifest_draft_token_valid($record) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- An unguessable per-version token authorizes this private manifest draft.
        $provided = sanitize_text_field(wp_unslash($_GET['dovp_draft'] ?? ''));
        $expected = is_array($record) ? sanitize_text_field($record['manifestDraftToken'] ?? '') : '';
        return $provided && $expected && !empty($record['manifestDraft']) && hash_equals($expected, $provided);
    }

    private function private_archive($post_id) {
        $archive = get_post_meta($post_id, self::META_PRIVATE_ARCHIVE, true);
        return is_array($archive) ? $archive : array();
    }

    private function unpublished_workflow_records($post_id, $exclude_version = '') {
        $workflows = array();
        foreach ($this->publication_records($post_id) as $stored_version => $record) {
            if (sanitize_key($stored_version) === sanitize_key($exclude_version) || !$this->is_candidate_record($record)) {
                continue;
            }
            $status = sanitize_key($record['editorialStatus'] ?? '');
            if (in_array($status, array('draft', 'declined'), true)) {
                $record['editorialStatus'] = $status;
                $workflows[$stored_version] = $record;
            }
        }
        uksort($workflows, static function ($left, $right) {
            return strcmp((string) $right, (string) $left);
        });
        return $workflows;
    }

    /**
     * An unregistered draft or declined candidate is not evidence. Once a
     * newer version is publicly released, retaining those abandoned private
     * files only creates confusing apparent "draft history". Never remove a
     * pending or approved candidate here: it may still be tied to an account
     * review or reserved credit and requires an explicit administrator action.
     */
    private function remove_superseded_unpublished_workflows($post_id, $released_version) {
        $records = $this->publication_records($post_id);
        $changed = false;
        foreach ($records as $stored_version => $candidate) {
            if (sanitize_key($stored_version) === sanitize_key($released_version) || !$this->is_candidate_record($candidate)) {
                continue;
            }
            if (!in_array(sanitize_key($candidate['editorialStatus'] ?? ''), array('draft', 'declined'), true)) {
                continue;
            }
            $this->remove_storage_directory($this->version_directory($post_id, $stored_version));
            unset($records[$stored_version]);
            $changed = true;
        }
        if ($changed) {
            $this->save_publication_records($post_id, $records);
        }
    }

    private function public_content_preview_url($content_url) {
        $content_url = esc_url_raw($content_url);
        return $content_url ? add_query_arg('dovp_preview', '1', $content_url) : '';
    }

    private function previous_registered_version($post_id) {
        $candidates = array();
        foreach ($this->publication_records($post_id) as $record) {
            if (!$this->record_is_publicly_released($record)) {
                continue;
            }
            $path = is_array($record) ? $this->safe_storage_path($record['contentPath'] ?? '') : false;
            $bytes = $path && is_readable($path) ? file_get_contents($path) : false;
            $reference = $this->registered_version_reference($record, $bytes);
            if ($reference) {
                $reference['contentUrl'] = esc_url_raw($record['contentUrl'] ?? '');
                $reference['manifestUrl'] = esc_url_raw($record['manifestUrl'] ?? '');
                $candidates[] = $reference;
            }
        }
        foreach ($this->private_archive($post_id) as $entry) {
            $reference = $this->registered_version_reference($entry['record'] ?? null, $entry['contentBytes'] ?? false);
            if ($reference) $candidates[] = $reference;
        }
        if (!$candidates) return null;
        usort($candidates, static function ($left, $right) {
            return strcmp($right['registeredAt'], $left['registeredAt']);
        });
        return $candidates[0];
    }

    private function public_history_candidates($post_id, $exclude_version) {
        $candidates = array();
        foreach ($this->publication_records($post_id) as $stored_version => $record) {
            if (!is_array($record) || sanitize_key($stored_version) === sanitize_key($exclude_version)) {
                continue;
            }
            if (!$this->record_is_publicly_released($record)) {
                continue;
            }
            if (empty($record['contentUrl']) || empty($record['manifestUrl'])) {
                continue;
            }
            $content_path = $this->safe_storage_path($record['contentPath'] ?? '');
            $reference = $this->registered_version_reference($record, $content_path && is_readable($content_path) ? file_get_contents($content_path) : false);
            if (!$reference) {
                continue;
            }
            $reference['contentUrl'] = esc_url_raw($record['contentUrl']);
            $reference['manifestUrl'] = esc_url_raw($record['manifestUrl']);
            if ($reference['contentUrl'] && $reference['manifestUrl']) {
                $candidates[] = $reference;
            }
        }
        usort($candidates, static function ($left, $right) {
            return strcmp($right['registeredAt'], $left['registeredAt']);
        });
        return array_slice($candidates, 0, 10);
    }

    private function default_public_history_version_ids($post_id, $exclude_version) {
        return array_values(array_filter(array_map(static function ($candidate) {
            return sanitize_key(is_array($candidate) ? ($candidate['version'] ?? '') : '');
        }, $this->public_history_candidates($post_id, $exclude_version))));
    }

    private function candidate_publication_mode($post_id) {
        // A post can remain a WordPress draft/pending post while its prior
        // verified version is still public. The released evidence record is
        // therefore the sole source of truth for this workflow distinction.
        return $this->active_record($post_id) ? 'revision' : 'prepublication';
    }

    private function selected_public_history_versions($post_id, $exclude_version, $requested_versions) {
        $requested = array();
        foreach ((array) $requested_versions as $version) {
            $version = sanitize_key($version);
            if ($version) {
                $requested[$version] = true;
            }
        }
        $selected = array();
        foreach ($this->public_history_candidates($post_id, $exclude_version) as $candidate) {
            if (!empty($requested[$candidate['version']])) {
                $selected[] = $candidate;
            }
        }
        return $selected;
    }

    private function registered_version_reference($record, $content_bytes) {
        $registration = is_array($record) && is_array($record['registrationResult'] ?? null) ? $record['registrationResult'] : array();
        if (!is_array($record) || !is_string($content_bytes) || !$this->valid_public_registration($registration)) {
            return null;
        }
        $registered_at = sanitize_text_field($registration['registeredAt'] ?? '');
        if (ctype_digit($registered_at)) $registered_at = gmdate('c', (int) $registered_at);
        if (false === strtotime($registered_at)) $registered_at = sanitize_text_field($record['createdAt'] ?? '');
        if (false === strtotime($registered_at)) return null;
        return array(
            'version' => sanitize_key($record['version'] ?? ''),
            'sha512' => hash('sha512', $content_bytes),
            'registryKey' => strtolower(sanitize_text_field($registration['registryKey'] ?? '')),
            'transactionHash' => strtolower(sanitize_text_field($registration['transactionHash'] ?? '')),
            'registeredAt' => gmdate('c', strtotime($registered_at)),
        );
    }

    private function is_public_publication($post) {
        return $post
            && in_array($post->post_type, array('post', 'page'), true)
            && 'publish' === $post->post_status
            && '' === (string) $post->post_password;
    }

    private function publication_records($post_id) {
        $records = get_post_meta($post_id, self::META_VERSIONS, true);
        return is_array($records) ? $records : array();
    }

    /**
     * WordPress unslashes post-meta values before persisting them. Evidence
     * drafts are JSON, so their literal escapes (for example \" and \n in a
     * revision note) must be re-slashed first or their approved bytes change.
     */
    private function save_publication_records($post_id, $records) {
        return update_post_meta($post_id, self::META_VERSIONS, wp_slash($records));
    }

    private function record_for_version($post_id, $requested_version) {
        $normalized = sanitize_key($requested_version);
        $records = $this->publication_records($post_id);
        if (!$records) {
            $this->maybe_recover_public_evidence($post_id);
            $records = $this->publication_records($post_id);
        }
        foreach ($records as $stored_version => $record) {
            if ($normalized === sanitize_key($stored_version)) {
                return array($stored_version, $record);
            }
        }
        return array('', null);
    }

    /**
     * Rebuild only missing public metadata from final, on-disk evidence. This
     * covers a database/post-revision restore that left the public artifacts in
     * place. Drafts and private records are intentionally never reconstructed.
     */
    private function maybe_recover_public_evidence($post_id) {
        $post_id = absint($post_id);
        if (!$post_id || !empty($this->public_recovery_attempted[$post_id])) {
            return false;
        }
        $this->public_recovery_attempted[$post_id] = true;

        $post = get_post($post_id);
        if (!$this->is_public_publication($post) || $this->publication_records($post_id)) {
            return false;
        }

        $post_directory = trailingslashit($this->storage_root()) . $post_id;
        if (!is_dir($post_directory) || !is_readable($post_directory)) {
            return false;
        }

        $records = array();
        try {
            $entries = new DirectoryIterator($post_directory);
        } catch (UnexpectedValueException $exception) {
            return false;
        }
        foreach ($entries as $entry) {
            if ($entry->isDot() || !$entry->isDir() || $entry->isLink()) {
                continue;
            }
            $version = sanitize_key($entry->getFilename());
            if (!$version || $version !== $entry->getFilename()) {
                continue;
            }
            $record = $this->recover_public_record($post, $version);
            if ($record) {
                $records[$version] = $record;
            }
        }
        if (!$records) {
            return false;
        }

        uksort($records, static function ($left, $right) {
            return strcmp((string) $right, (string) $left);
        });
        $active_version = (string) array_key_first($records);
        $this->save_publication_records($post_id, $records);
        update_post_meta($post_id, self::META_VERSION, $active_version);
        update_post_meta($post_id, self::META_ENABLED, '1');
        return true;
    }

    private function recover_public_record($post, $version) {
        if (!$post || !$version) {
            return null;
        }
        $directory = $this->version_directory($post->ID, $version);
        $content_path = trailingslashit($directory) . 'content.json';
        $manifest_path = trailingslashit($directory) . 'manifest.json';
        if (!is_readable($content_path) || !is_readable($manifest_path)) {
            return null;
        }
        $content_bytes = $this->filesystem_contents($content_path);
        $manifest_bytes = $this->filesystem_contents($manifest_path);
        $content = json_decode($content_bytes, true);
        $manifest = json_decode($manifest_bytes, true);
        $content_url = $this->artifact_url($post->ID, $version, 'content', 'json');
        if (!is_array($content)
            || 'digitalownership-wordpress-canonical-content-v2' !== ($content['schema'] ?? '')
            || $version !== sanitize_key($content['version'] ?? '')
            || absint($content['source']['postId'] ?? 0) !== (int) $post->ID
            || $content_url !== esc_url_raw($content['source']['canonicalContentUrl'] ?? '')
            || !$this->manifest_matches_content($manifest, $content_url, $content_path)) {
            return null;
        }

        // A public fixed version remains valid while its author prepares a
        // replacement. Rebuild image mappings only when the current local
        // uploads still reproduce the declared image set. The final JSON and
        // manifest remain independently valid even if a later draft differs.
        $image_evidence = $this->fixed_image_evidence($post->ID, $version, $this->snapshot_post_body($post));
        $assets_match = wp_json_encode(array_values($content['assets'] ?? array())) === wp_json_encode(array_values($image_evidence['assets']));

        $file = $manifest['files'][0];
        $created_at = sanitize_text_field($manifest['publishedAt'] ?? '');
        if (false === strtotime($created_at)) {
            $modified_time = filemtime($content_path);
            $created_at = gmdate('c', false === $modified_time ? time() : $modified_time);
        }
        return array(
            'version' => $version,
            'format' => 'json',
            'contentPath' => $this->relative_storage_path($content_path),
            'contentUrl' => $content_url,
            'manifestPath' => $this->relative_storage_path($manifest_path),
            'manifestUrl' => $this->artifact_url($post->ID, $version, 'manifest', 'json'),
            // Do not serve a replacement image as if it belonged to the
            // fixed version. Missing mappings make the image check fail
            // visibly, while preserving access to the signed text evidence.
            'assetSources' => $assets_match ? $image_evidence['sources'] : array(),
            'publicationMode' => 'recovered',
            'editorialStatus' => 'published',
            'publiclyReleased' => true,
            'createdAt' => $created_at,
            'releasedAt' => $created_at,
            'registrationStatus' => 'completed',
            'registrationResult' => array(
                'documentHash' => strtolower((string) ($file['sha512'] ?? '')),
                'registryAddress' => sanitize_text_field($file['registryAddress'] ?? self::REGISTRY_ADDRESS),
                'registryKey' => strtolower((string) ($file['registryKey'] ?? '')),
                'transactionHash' => strtolower((string) ($file['transactionHash'] ?? '')),
                'chainId' => sanitize_text_field($file['chainId'] ?? self::CHAIN_ID),
                'directoryAddress' => sanitize_text_field($file['directoryAddress'] ?? ''),
            ),
            'manifestRegistrationStatus' => 'completed',
        );
    }

    private function snapshot_post_body($post) {
        $body = do_blocks($post->post_content);
        if ($body === $post->post_content) {
            $body = wpautop($body);
        }
        return wp_kses_post($body);
    }

    private function canonical_json($post, $version, $content_url, $image_evidence) {
        $source = array(
            'postId' => (int) $post->ID,
            'postType' => $post->post_type,
            'pageUrl' => get_permalink($post),
            'canonicalContentUrl' => $content_url,
            'modifiedAt' => get_post_modified_time('c', true, $post),
        );
        $published_at = get_post_time('c', true, $post);
        if ($published_at) {
            $source['publishedAt'] = $published_at;
        }
        return wp_json_encode(array(
            'schema' => 'digitalownership-wordpress-canonical-content-v2',
            'publication' => get_the_title($post),
            'version' => $version,
            'source' => $source,
            'content' => array(
                'format' => 'html',
                'body' => $image_evidence['body'],
            ),
            // These public publisher-hosted URLs are committed by the fixed
            // JSON. They hash the original upload before returning its bytes.
            'assets' => $image_evidence['assets'],
        ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    private function fixed_image_evidence($post_id, $version, $body_html) {
        // Do not let responsive-image selection substitute an unrecorded file.
        $body_html = preg_replace('/\s+(?:srcset|sizes)\s*=\s*(["\']).*?\1/is', '', (string) $body_html);
        $assets = array();
        $sources = array();
        $source_indexes = array();
        $body = preg_replace_callback('/<img\\b[^>]*\\bsrc\\s*=\\s*(["\\\'])(.*?)\\1[^>]*>/i', function ($match) use ($post_id, $version, &$assets, &$sources, &$source_indexes) {
            $url = html_entity_decode(trim($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (isset($source_indexes[$url])) {
                $index = $source_indexes[$url];
                return $this->replace_image_source($match[0], $assets[$index]['url']);
            }
            $path = $this->local_upload_path_for_url($url);
            if (!$path) return $match[0];
            $type = wp_check_filetype($path)['type'] ?? '';
            $size = filesize($path);
            if (0 !== strpos($type, 'image/') || false === $size) return $match[0];
            $index = count($assets);
            $filename = sanitize_file_name((string) wp_basename((string) wp_parse_url($url, PHP_URL_PATH)));
            if (!$filename) $filename = 'image-' . ($index + 1);
            $asset_url = $this->asset_url($post_id, $version, $index, $filename);
            $asset = array(
                'type' => 'image',
                'url' => $asset_url,
                'sha512' => hash_file('sha512', $path),
                'contentType' => $type,
                'bytes' => (int) $size,
            );
            $assets[$index] = $asset;
            $sources[$index] = array_merge(array('sourceUrl' => esc_url_raw($url)), $asset);
            $source_indexes[$url] = $index;
            return $this->replace_image_source($match[0], $asset_url);
        }, $body_html);
        return array('body' => $body, 'assets' => array_values($assets), 'sources' => $sources);
    }

    private function replace_image_source($markup, $asset_url) {
        return preg_replace('/\\bsrc\\s*=\\s*(["\']).*?\\1/i', 'src="' . esc_url($asset_url) . '"', $markup, 1);
    }

    private function local_upload_path_for_url($url) {
        $upload = wp_upload_dir();
        $root = realpath($upload['basedir']);
        $source_path = wp_parse_url($url, PHP_URL_PATH);
        $source_host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $upload_host = strtolower((string) wp_parse_url($upload['baseurl'], PHP_URL_HOST));
        $base_path = rtrim((string) wp_parse_url($upload['baseurl'], PHP_URL_PATH), '/');
        if (!$root || !$source_path || !$base_path || ($source_host && $upload_host && $source_host !== $upload_host)) return false;
        if (0 !== strpos($source_path, $base_path . '/')) return false;
        $relative_path = rawurldecode(substr($source_path, strlen($base_path)));
        $path = realpath($root . DIRECTORY_SEPARATOR . ltrim($relative_path, '/'));
        return $path && 0 === strpos($path, $root . DIRECTORY_SEPARATOR) && is_file($path) ? $path : false;
    }

    private function render_json_content($source) {
        $data = json_decode($source, true);
        if (!is_array($data) || 'digitalownership-wordpress-canonical-content-v2' !== ($data['schema'] ?? '')) {
            return null;
        }
        return isset($data['content']['body']) && is_string($data['content']['body']) ? wp_kses_post($data['content']['body']) : null;
    }

    private function verification_panel($record) {
        if (empty($record['manifestUrl'])) {
            return '';
        }
        $verify_url = $this->verification_url($record['manifestUrl']);
        $history = $this->public_history_from_manifest($record);
        $history_html = '';
        if (!empty($history['revisionNote'])) {
            $history_html .= '<p><strong>' . esc_html__('Publisher revision note:', 'digitalownership-publication-verification') . '</strong><br />' . nl2br(esc_html($history['revisionNote'])) . '</p>';
        }
        if (!empty($history['supersedes'])) {
            $previous = $history['supersedes'];
            $history_html .= '<p><strong>' . esc_html__('Supersedes:', 'digitalownership-publication-verification') . '</strong> '
                . esc_html($previous['version'])
                . ' <a href="' . esc_url($this->public_content_preview_url($previous['contentUrl'])) . '" target="_blank" rel="noopener">' . esc_html__('Read rendered version', 'digitalownership-publication-verification') . '</a>'
                . ' <a href="' . esc_url($this->verification_url($previous['manifestUrl'])) . '" target="_blank" rel="noopener">' . esc_html__('Verify version', 'digitalownership-publication-verification') . '</a></p>';
        }
        if (!empty($history['previousVersions'])) {
            $history_html .= '<details><summary>' . esc_html__('Previous verified versions', 'digitalownership-publication-verification') . '</summary><ul>';
            foreach ($history['previousVersions'] as $previous) {
                /* translators: 1: fixed publication version identifier. 2: UTC registration timestamp. */
                $history_html .= '<li>' . esc_html(sprintf(__('Version %1$s, registered %2$s UTC', 'digitalownership-publication-verification'), $previous['version'], gmdate('Y-m-d H:i:s', strtotime($previous['registeredAt']))));
                $history_html .= ' <a href="' . esc_url($this->public_content_preview_url($previous['contentUrl'])) . '" target="_blank" rel="noopener">' . esc_html__('Read rendered version', 'digitalownership-publication-verification') . '</a>';
                $history_html .= ' <a href="' . esc_url($this->verification_url($previous['manifestUrl'])) . '" target="_blank" rel="noopener">' . esc_html__('Verify version', 'digitalownership-publication-verification') . '</a></li>';
            }
            $history_html .= '</ul></details>';
        }
        return '<aside class="dovp-verification" aria-label="Publication verification">'
            . '<strong>DigitalOwnership evidence</strong>'
            . '<p>This publication body is rendered from a fixed, versioned file.</p>'
            . '<p><a href="' . esc_url($verify_url) . '" target="_blank" rel="noopener">Verify this version</a> <a href="' . esc_url($record['manifestUrl']) . '" target="_blank" rel="noopener">View manifest</a></p>'
            . $history_html
            . '</aside>';
    }

    private function public_history_from_manifest($record) {
        $path = $this->safe_storage_path($record['manifestPath'] ?? '');
        $manifest = $path && is_readable($path) ? json_decode(file_get_contents($path), true) : null;
        if (!is_array($manifest)) {
            return array();
        }
        $history = array();
        $revision_note = sanitize_textarea_field($manifest['revisionNote'] ?? '');
        if ($revision_note) {
            $history['revisionNote'] = $revision_note;
        }
        if (is_array($manifest['supersedes'] ?? null)) {
            $previous = $manifest['supersedes'];
            $version = sanitize_key($previous['version'] ?? '');
            $content_url = esc_url_raw($previous['contentUrl'] ?? '');
            $manifest_url = esc_url_raw($previous['manifestUrl'] ?? '');
            if ($version && $content_url && $manifest_url && 0 === strpos($content_url, 'https://') && 0 === strpos($manifest_url, 'https://')) {
                $history['supersedes'] = array('version' => $version, 'contentUrl' => $content_url, 'manifestUrl' => $manifest_url);
            }
        }
        if (!is_array($manifest['previousVersions'] ?? null)) {
            return $history;
        }
        $previous_versions = array();
        foreach (array_slice($manifest['previousVersions'], 0, 10) as $previous) {
            if (!is_array($previous)) continue;
            $version = sanitize_key($previous['version'] ?? '');
            $content_url = esc_url_raw($previous['contentUrl'] ?? '');
            $manifest_url = esc_url_raw($previous['manifestUrl'] ?? '');
            $registered_at = sanitize_text_field($previous['registeredAt'] ?? '');
            if (!$version || !$content_url || !$manifest_url || 0 !== strpos($content_url, 'https://') || 0 !== strpos($manifest_url, 'https://') || false === strtotime($registered_at)) continue;
            $previous_versions[] = array('version' => $version, 'contentUrl' => $content_url, 'manifestUrl' => $manifest_url, 'registeredAt' => gmdate('c', strtotime($registered_at)));
        }
        if ($previous_versions) {
            $history['previousVersions'] = $previous_versions;
        }
        return $history;
    }

    private function diagnostic_content($content, $state) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Optional diagnostic markup is limited to site administrators and performs no action.
        if (isset($_GET['dovp-debug']) && current_user_can('manage_options')) {
            return $content . "\n<!-- DOVP diagnostic: " . esc_html($state) . " -->";
        }
        return $content;
    }

    private function verification_url($manifest_url) {
        return add_query_arg('manifest', $manifest_url, $this->verifier_base_url());
    }

    private function account_link_url($token) {
        $base = $this->account_url();
        $host = wp_parse_url(home_url(), PHP_URL_HOST) ?: 'WordPress site';
        return add_query_arg(array(
            'source' => 'wordpress-publication',
            'pluginTokenHash' => hash('sha256', (string) $token),
            'deviceLabel' => 'WordPress: ' . $host,
        ), $base);
    }

    private function credit_service_url() {
        $configured = defined('DOVP_CREDIT_SERVICE_URL') ? DOVP_CREDIT_SERVICE_URL : self::CREDIT_SERVICE_URL;
        return untrailingslashit(esc_url_raw((string) $configured));
    }

    private function account_url() {
        $configured = defined('DOVP_ACCOUNT_URL') ? DOVP_ACCOUNT_URL : 'https://digitalownership.squaredant.com/account';
        return esc_url_raw((string) $configured);
    }

    private function linked_account_identity($token = '') {
        $token = $token ? $token : get_option(self::OPTION_SITE_TOKEN, '');
        if (!$token) {
            return null;
        }
        $identity = $this->linked_service_get('/publication-identity', $token, 5);
        $email = is_array($identity) ? strtolower(sanitize_email($identity['registrationEmail'] ?? '')) : '';
        return is_email($email) ? $identity : null;
    }

    private function linked_service_get($path, $token, $timeout = 20) {
        $response = wp_remote_get($this->credit_service_url() . $path, array(
            'timeout' => absint($timeout) ?: 20,
            'headers' => array('Authorization' => 'Bearer ' . $token),
        ));
        if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response)) {
            return null;
        }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($body) ? $body : null;
    }

    private function public_registration_result($result) {
        $registration = is_array($result['registration'] ?? null) ? $result['registration'] : array();
        return array(
            'documentHash' => strtolower(sanitize_text_field($registration['documentHash'] ?? '')),
            'registryAddress' => sanitize_text_field($registration['registryAddress'] ?? ''),
            'registryKey' => sanitize_text_field($registration['eventRegistryKey'] ?? $registration['documentHash'] ?? ''),
            'transactionHash' => sanitize_text_field($registration['transactionHash'] ?? ''),
            'chainId' => sanitize_text_field($registration['chainId'] ?? ''),
            'blockNumber' => sanitize_text_field((string) ($registration['blockNumber'] ?? '')),
            'registeredAt' => sanitize_text_field($registration['registeredAt'] ?? ''),
        );
    }

    private function publication_approval_url($approval_url, $post_id, $record, $artifact = 'content') {
        $approval_url = esc_url_raw($approval_url);
        $is_manifest = 'manifest' === $artifact;
        $file_url = $is_manifest ? $this->manifest_draft_url($post_id, $record) : $this->content_review_url($record);
        $preview_url = $is_manifest ? $this->manifest_draft_preview_url($post_id, $record) : $this->fixed_content_preview_url($record);
        if (!$approval_url || !$file_url || !$preview_url) {
            return $approval_url;
        }
        return add_query_arg(array(
            'approvalContext' => 'wordpress-publication',
            'approvalItem' => $is_manifest ? 'evidence-file' : 'fixed-content',
            'reviewUrl' => $preview_url,
            'fileUrl' => $file_url,
            'workflowUrl' => $this->workflow_url($post_id, $record),
        ), $approval_url);
    }

    private function fixed_content_preview_url($record) {
        $content_url = $this->content_review_url($record);
        return $content_url ? add_query_arg('dovp_preview', '1', $content_url) : '';
    }

    private function content_review_url($record) {
        $content_url = is_array($record) ? esc_url_raw($record['contentUrl'] ?? '') : '';
        $token = is_array($record) ? sanitize_text_field($record['reviewToken'] ?? '') : '';
        return $content_url && $token ? add_query_arg('dovp_review', rawurlencode($token), $content_url) : $content_url;
    }

    private function manifest_draft_url($post_id, $record) {
        if (!is_array($record) || empty($record['manifestDraft'])) {
            return '';
        }
        $version = sanitize_key($record['version'] ?? '');
        $token = sanitize_text_field($record['manifestDraftToken'] ?? '');
        return $version && $token ? add_query_arg('dovp_draft', rawurlencode($token), $this->artifact_url($post_id, $version, 'manifest-draft', 'json')) : '';
    }

    private function ensure_manifest_draft_token(&$record) {
        if (!is_array($record) || empty($record['manifestDraft']) || !empty($record['manifestDraftToken'])) {
            return false;
        }
        $record['manifestDraftToken'] = wp_generate_password(32, false, false);
        return true;
    }

    private function manifest_draft_preview_url($post_id, $record) {
        $url = $this->manifest_draft_url($post_id, $record);
        return $url ? add_query_arg('dovp_preview', '1', $url) : '';
    }

    private function workflow_url($post_id, $record) {
        $version = is_array($record) ? sanitize_key($record['version'] ?? '') : '';
        $url = $version ? $this->artifact_url($post_id, $version, 'workflow', 'json') : '';
        $token = is_array($record) ? sanitize_text_field($record['reviewToken'] ?? '') : '';
        return $url && $token && $this->is_candidate_record($record) ? add_query_arg('dovp_review', rawurlencode($token), $url) : $url;
    }

    private function valid_public_registration($registration) {
        return is_array($registration)
            && 1 === preg_match('/^0x[a-f0-9]{64}$/i', (string) ($registration['registryKey'] ?? ''))
            && 1 === preg_match('/^0x[a-f0-9]{64}$/i', (string) ($registration['transactionHash'] ?? ''));
    }

    private function publish_completed_manifest($post_id, $version, &$record, $registration_request) {
        $content_path = $this->safe_storage_path($record['contentPath'] ?? '');
        $expected_hash = strtolower(sanitize_text_field($record['manifestDraftSha512'] ?? ''));
        $contents = (string) ($record['manifestDraft'] ?? '');
        if (!$contents || !$content_path || !is_readable($content_path) || !hash_equals($expected_hash, hash('sha512', $contents))) {
            return false;
        }
        if (!hash_equals($expected_hash, strtolower(sanitize_text_field($registration_request['sourceHash'] ?? '')))) {
            return false;
        }
        $manifest = json_decode($contents, true);
        if (!$this->manifest_matches_content($manifest, $record['contentUrl'], $content_path)) {
            return false;
        }
        $directory = $this->version_directory($post_id, $version);
        $final_path = trailingslashit($directory) . 'manifest.json';
        if (!wp_mkdir_p($directory) || false === file_put_contents($final_path, $contents, LOCK_EX)) {
            return false;
        }
        $record['manifestPath'] = $this->relative_storage_path($final_path);
        $record['manifestUrl'] = $this->artifact_url($post_id, $version, 'manifest', 'json');
        $record['manifestRegistrationResult'] = $this->public_registration_result($registration_request['result'] ?? array());
        return true;
    }

    private function release_completed_version($post_id, $version, &$record) {
        $post = get_post($post_id);
        if (!$post || !$this->is_candidate_record($record) || !$this->snapshot_matches_post($post, $record) || empty($record['manifestUrl'])) {
            $record['publicationError'] = $this->publication_release_blocker($post, $record);
            return false;
        }

        if ('prepublication' === ($record['publicationMode'] ?? '') && !$this->is_public_publication($post)) {
            $this->workflow_publish_in_progress = true;
            try {
                $published = wp_update_post(array('ID' => $post_id, 'post_status' => 'publish'), true);
            } finally {
                $this->workflow_publish_in_progress = false;
            }
            if (is_wp_error($published)) {
                $record['publicationError'] = sanitize_text_field($published->get_error_message());
                return false;
            }
            $post = get_post($post_id);
            if (!$this->is_public_publication($post)) {
                $record['publicationError'] = __('WordPress did not publish the completed fixed version.', 'digitalownership-publication-verification');
                return false;
            }
        }

        $record['publiclyReleased'] = true;
        $record['editorialStatus'] = 'published';
        $record['releasedAt'] = gmdate('c');
        update_post_meta($post_id, self::META_ENABLED, '1');
        update_post_meta($post_id, self::META_VERSION, $version);
        delete_post_meta($post_id, self::META_CANDIDATE_VERSION);
        delete_post_meta($post_id, self::META_REVISION_AUTHOR);
        delete_post_meta($post_id, self::META_REVISION_READY_AT);
        delete_post_meta($post_id, self::META_REVISION_AUTHOR_NOTE);
        $this->remove_superseded_unpublished_workflows($post_id, $version);
        return true;
    }

    private function publication_release_blocker($post, $record) {
        if (!$post) {
            return __('The source post no longer exists.', 'digitalownership-publication-verification');
        }
        if (!$this->is_candidate_record($record)) {
            return __('This is no longer the active unpublished workflow.', 'digitalownership-publication-verification');
        }
        if ('approved' !== ($record['editorialStatus'] ?? '')) {
            return __('Administrator approval is no longer active for this workflow.', 'digitalownership-publication-verification');
        }
        if (!$this->snapshot_matches_post($post, $record)) {
            return __('The saved WordPress title or content changed after this exact fixed version was created. Create and approve a replacement fixed version; WordPress will not publish evidence for an older draft.', 'digitalownership-publication-verification');
        }
        if (empty($record['manifestUrl'])) {
            return __('The evidence file is not yet available for publication.', 'digitalownership-publication-verification');
        }
        return __('WordPress did not complete the final release. Refresh the workflow status; if this persists, inspect the WordPress error log.', 'digitalownership-publication-verification');
    }

    private function manifest_matches_content($manifest, $content_url, $content_path = false) {
        if (!is_array($manifest) || self::MANIFEST_SCHEMA !== ($manifest['schema'] ?? '') || empty($manifest['files'][0])) {
            return false;
        }
        $file = $manifest['files'][0];
        $matches = is_array($file)
            && isset($manifest['registrationEmail'], $manifest['publishedAt'], $file['url'], $file['sha512'], $file['hashScope'], $file['registryKey'], $file['transactionHash'])
            && $content_url === $file['url']
            && 'digitalownership-exact-file-v1' === $file['hashScope']
            && is_email($manifest['registrationEmail'])
            && false !== strtotime($manifest['publishedAt'])
            && 1 === preg_match('/^[a-f0-9]{128}$/', strtolower((string) $file['sha512']))
            && 1 === preg_match('/^0x[a-f0-9]{64}$/i', (string) $file['registryKey'])
            && 1 === preg_match('/^0x[a-f0-9]{64}$/i', (string) $file['transactionHash']);
        return $matches && (!$content_path || (is_readable($content_path) && hash_equals(strtolower((string) $file['sha512']), hash_file('sha512', $content_path))));
    }

    private function version_directory($post_id, $version) {
        $upload = wp_upload_dir();
        return trailingslashit($upload['basedir']) . 'digitalownership-publications/' . absint($post_id) . '/' . sanitize_key($version);
    }

    private function storage_root() {
        $upload = wp_upload_dir();
        return trailingslashit($upload['basedir']) . 'digitalownership-publications/';
    }

    private function filesystem_contents($path) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        global $wp_filesystem;
        if (!WP_Filesystem() || !$wp_filesystem) {
            return '';
        }
        $contents = $wp_filesystem->get_contents($path);
        return is_string($contents) ? $contents : '';
    }

    private function filesystem_delete($path, $recursive = false) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        global $wp_filesystem;
        return WP_Filesystem() && $wp_filesystem ? $wp_filesystem->delete($path, (bool) $recursive) : false;
    }

    private function remove_storage_directory($directory) {
        $root = realpath($this->storage_root());
        $target = realpath($directory);
        if (!$root || !$target || 0 !== strpos($target, $root . DIRECTORY_SEPARATOR) || !is_dir($target)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            $path = $entry->getPathname();
            if ($entry->isLink() || $entry->isFile()) {
                wp_delete_file($path);
            } elseif ($entry->isDir()) {
                $this->filesystem_delete($path, true);
            }
        }
        $this->filesystem_delete($target, true);
    }

    private function relative_storage_path($path) {
        return ltrim(str_replace($this->storage_root(), '', $path), '/');
    }

    private function safe_storage_path($relative_path) {
        $root = realpath($this->storage_root());
        if (!$root || !$relative_path) {
            return false;
        }
        $path = realpath($root . DIRECTORY_SEPARATOR . ltrim($relative_path, '/'));
        return $path && 0 === strpos($path, $root . DIRECTORY_SEPARATOR) ? $path : false;
    }

    private function artifact_url($post_id, $version, $artifact, $extension) {
        return home_url('/digitalownership-publication/' . absint($post_id) . '/' . rawurlencode($version) . '/' . $artifact . '.' . $extension);
    }

    private function asset_url($post_id, $version, $asset_index, $filename) {
        return home_url('/digitalownership-publication/' . absint($post_id) . '/' . rawurlencode($version) . '/assets/' . absint($asset_index) . '/' . rawurlencode($filename));
    }

    private function redirect_settings_with_notice($notice) {
        wp_safe_redirect(add_query_arg(array('page' => 'dovp-settings', 'dovp_notice' => sanitize_key($notice)), admin_url('options-general.php')));
        exit;
    }

    private function redirect_v2_pipeline_failure($response = null, $body = null) {
        $message = '';
        if (is_wp_error($response)) {
            $message = $response->get_error_message();
        } elseif (is_array($body) && !empty($body['error'])) {
            $message = $body['error'];
        } elseif ($response) {
            $message = sprintf('The service returned HTTP %d.', absint(wp_remote_retrieve_response_code($response)));
        }
        $message = sanitize_text_field(wp_strip_all_tags((string) $message));
        if ($message) {
            set_transient('dovp_v2_pipeline_failure_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS);
        }
        $this->redirect_settings_with_notice('v2-pipeline-failed');
    }

    private function remember_v2_publication_approval_failure($response = null, $body = null) {
        $message = '';
        if (is_wp_error($response)) {
            $message = $response->get_error_message();
        } elseif (is_array($body) && !empty($body['error'])) {
            $message = $body['error'];
        } elseif ($response) {
            $message = sprintf('The service returned HTTP %d.', absint(wp_remote_retrieve_response_code($response)));
        }
        $message = sanitize_text_field(wp_strip_all_tags((string) $message));
        if ($message) {
            set_transient('dovp_v2_publication_approval_failure_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS);
        }
    }

    private function redirect_with_notice($post_id, $notice) {
        wp_safe_redirect(add_query_arg(array('post' => $post_id, 'action' => 'edit', 'dovp_notice' => $notice), admin_url('post.php')));
        exit;
    }
}
