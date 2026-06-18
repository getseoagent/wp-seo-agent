<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

// Plugin source files now have an `if (!defined('ABSPATH')) exit;` guard, so
// ABSPATH must be defined before they're loaded.
if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}
if (!defined('AUTH_KEY')) {
    define('AUTH_KEY', 'test-auth-key-do-not-use-in-prod');
}
if (!defined('DAY_IN_SECONDS')) {
    define('DAY_IN_SECONDS', 86400);
}
if (!defined('HOUR_IN_SECONDS')) {
    define('HOUR_IN_SECONDS', 3600);
}

require_once dirname(__DIR__) . '/includes/class-options.php';
require_once dirname(__DIR__) . '/includes/class-site-brief.php';
require_once dirname(__DIR__) . '/includes/class-post-brief.php';
require_once dirname(__DIR__) . '/includes/class-style-presets.php';
require_once dirname(__DIR__) . '/includes/class-onboarding.php';
require_once dirname(__DIR__) . '/includes/class-prompt-library.php';
require_once dirname(__DIR__) . '/includes/class-alt-settings.php';
require_once dirname(__DIR__) . '/includes/class-media-alt.php';
require_once dirname(__DIR__) . '/includes/class-settings.php';
require_once dirname(__DIR__) . '/includes/class-license.php';
require_once dirname(__DIR__) . '/includes/class-jwt-verifier.php';
require_once dirname(__DIR__) . '/includes/class-backend-client.php';
require_once dirname(__DIR__) . '/includes/class-admin-page.php';
require_once dirname(__DIR__) . '/includes/class-subscription-page.php';
require_once dirname(__DIR__) . '/includes/class-rest-controller.php';
require_once dirname(__DIR__) . '/includes/class-history-store.php';
require_once dirname(__DIR__) . '/includes/history/interface-history-reverter.php';
require_once dirname(__DIR__) . '/includes/history/class-post-reverter.php';
require_once dirname(__DIR__) . '/includes/history/class-attachment-alt-reverter.php';
require_once dirname(__DIR__) . '/includes/history/class-speed-directive-reverter.php';
require_once dirname(__DIR__) . '/includes/history/class-hreflang-fix-reverter.php';
require_once dirname(__DIR__) . '/includes/history/class-image-fixes-reverter.php';
require_once dirname(__DIR__) . '/includes/history/class-history-reverter-registry.php';
require_once dirname(__DIR__) . '/includes/class-jobs-store.php';
require_once dirname(__DIR__) . '/includes/class-template-detector.php';
require_once dirname(__DIR__) . '/includes/class-optimizer-detector.php';
require_once dirname(__DIR__) . '/includes/class-multi-seo-notice.php';
require_once dirname(__DIR__) . '/includes/class-url-status.php';
require_once dirname(__DIR__) . '/includes/class-url-status-checker.php';
require_once dirname(__DIR__) . '/includes/redirects/interface-redirect-source.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirect-rule.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirection-source.php';
require_once dirname(__DIR__) . '/includes/redirects/class-rank-math-redirect-source.php';
require_once dirname(__DIR__) . '/includes/redirects/class-aioseo-redirect-source.php';
require_once dirname(__DIR__) . '/includes/redirects/class-htaccess-redirect-source.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirect-source-factory.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirect-graph.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirect-graph-builder.php';
require_once dirname(__DIR__) . '/includes/redirects/interface-redirect-sink.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirection-sink.php';
require_once dirname(__DIR__) . '/includes/redirects/class-rank-math-sink.php';
require_once dirname(__DIR__) . '/includes/redirects/class-aioseo-sink.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirect-sink-factory.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirect-chain-preview.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirect-audit.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirect-auditor.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirect-collapse-applier.php';
require_once dirname(__DIR__) . '/includes/redirects/class-redirect-collapse-reverter.php';
require_once dirname(__DIR__) . '/includes/links/class-link-issue.php';
require_once dirname(__DIR__) . '/includes/links/class-link-audit.php';
require_once dirname(__DIR__) . '/includes/links/class-link-extractor.php';
require_once dirname(__DIR__) . '/includes/links/class-link-classifier.php';
require_once dirname(__DIR__) . '/includes/links/class-link-auditor.php';
require_once dirname(__DIR__) . '/includes/links/class-post-content-sink.php';
require_once dirname(__DIR__) . '/includes/links/class-link-repair-applier.php';
require_once dirname(__DIR__) . '/includes/links/class-link-repair-reverter.php';
require_once dirname(__DIR__) . '/includes/menus/class-menu-item-issue.php';
require_once dirname(__DIR__) . '/includes/menus/class-menu-audit.php';
require_once dirname(__DIR__) . '/includes/menus/class-menu-auditor.php';
require_once dirname(__DIR__) . '/includes/menus/interface-menu-item-sink.php';
require_once dirname(__DIR__) . '/includes/menus/class-nav-menu-item-sink.php';
require_once dirname(__DIR__) . '/includes/menus/class-menu-repair-applier.php';
require_once dirname(__DIR__) . '/includes/menus/class-menu-repair-reverter.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-tag.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-cluster.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-issue.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-audit.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-bcp47-validator.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-head-fetcher.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-extractor.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-classifier.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-auditor.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-fix-store.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-repair-planner.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-fixes-writer.php';
require_once dirname(__DIR__) . '/includes/hreflang/class-hreflang-directives.php';
require_once dirname(__DIR__) . '/includes/schema/class-schema-coverage-dto.php';
require_once dirname(__DIR__) . '/includes/schema/class-schema-coverage-scanner.php';
require_once dirname(__DIR__) . '/includes/schema/class-schema-writer.php';
require_once dirname(__DIR__) . '/includes/schema/class-schema-reverter.php';
require_once dirname(__DIR__) . '/includes/schema/class-schema-required-fields.php';
require_once dirname(__DIR__) . '/includes/schema/class-wp-post-facts.php';
require_once dirname(__DIR__) . '/includes/schema/class-schema-repair-planner.php';
require_once dirname(__DIR__) . '/includes/schema/class-schema-auditor.php';
require_once dirname(__DIR__) . '/includes/speed/class-speed-directive-store.php';
require_once dirname(__DIR__) . '/includes/speed/class-speed-fixes-writer.php';
require_once dirname(__DIR__) . '/includes/speed/class-speed-directives.php';
require_once dirname(__DIR__) . '/includes/speed/class-image-fixes-writer.php';
require_once dirname(__DIR__) . '/includes/adapters/interface-seo-fields-adapter.php';
require_once dirname(__DIR__) . '/includes/adapters/interface-seo-schema-adapter.php';

foreach (glob(dirname(__DIR__) . '/includes/adapters/interface-*.php') as $adapter_file) {
    require_once $adapter_file;
}
foreach (glob(dirname(__DIR__) . '/includes/adapters/class-*.php') as $adapter_file) {
    require_once $adapter_file;
}

// Schema adapter test helpers — PSR-4 can't resolve these because the directory
// name is lowercase ('adapters') but the namespace segment is 'Adapters' (capital A).
// On Linux the filesystem is case-sensitive, so we require these explicitly.
require_once __DIR__ . '/adapters/SchemaAdapterContractTrait.php';

// Minimal WP function stubs for unit tests
$GLOBALS['wp_options_store'] = [];

if (!function_exists('get_option')) {
    function get_option(string $name, $default = false) {
        return $GLOBALS['wp_options_store'][$name] ?? $default;
    }
}
if (!function_exists('update_option')) {
    function update_option(string $name, $value): bool {
        $GLOBALS['wp_options_store'][$name] = $value;
        return true;
    }
}
if (!function_exists('delete_option')) {
    function delete_option(string $name): bool {
        unset($GLOBALS['wp_options_store'][$name]);
        return true;
    }
}

if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data, int $options = 0, int $depth = 512): string|false {
        return json_encode($data, $options | JSON_UNESCAPED_UNICODE, $depth);
    }
}

if (!function_exists('wp_remote_post')) {
    function wp_remote_post(string $url, array $args) {
        $GLOBALS['_last_remote_post'] = ['url' => $url, 'args' => $args];
        $handler = $GLOBALS['_remote_post_handler'] ?? null;
        if (is_callable($handler)) {
            return $handler($url, $args);
        }
        return ['response' => ['code' => 200], 'body' => ''];
    }
}
if (!function_exists('wp_remote_retrieve_response_code')) {
    function wp_remote_retrieve_response_code($response): int {
        return is_array($response) ? (int) ($response['response']['code'] ?? 0) : 0;
    }
}
if (!function_exists('wp_remote_retrieve_body')) {
    function wp_remote_retrieve_body($response): string {
        return is_array($response) ? (string) ($response['body'] ?? '') : '';
    }
}
if (!function_exists('is_wp_error')) {
    function is_wp_error($thing): bool {
        return $thing instanceof \WP_Error;
    }
}
if (!class_exists('WP_Error')) {
    class WP_Error {
        private string $code;
        private string $message;
        /** @var mixed */
        private $data;
        /** @param mixed $data */
        public function __construct(string $code = '', string $message = '', $data = '') {
            $this->code    = $code;
            $this->message = $message;
            $this->data    = $data;
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
        /** @return mixed */
        public function get_error_data() { return $this->data; }
    }
}
if (!function_exists('home_url')) {
    function home_url(string $path = ''): string {
        return ($GLOBALS['_seoagent_test_home_url'] ?? 'https://test.example') . $path;
    }
}

// --- Template_Detector stubs (Plan 5a) ---

if (!function_exists('trailingslashit')) {
    function trailingslashit(string $s): string { return rtrim($s, '/') . '/'; }
}
if (!function_exists('wp_parse_url')) {
    function wp_parse_url(string $url, int $component = -1) { return parse_url($url, $component); }
}
if (!function_exists('url_to_postid')) {
    function url_to_postid(string $url): int {
        // Test mode: $GLOBALS['_seoagent_test_url_map'] = [ 'https://example.com/sample-post/' => 11, '/about/' => 12 ]
        $map = $GLOBALS['_seoagent_test_url_map'] ?? [];
        return (int) ($map[$url] ?? 0);
    }
}
if (!function_exists('get_locale')) {
    function get_locale(): string {
        return (string) ($GLOBALS['_seoagent_test_locale'] ?? 'en_US');
    }
}
if (!function_exists('get_post')) {
    function get_post(int $id) {
        $rows = $GLOBALS['_seoagent_test_posts'] ?? [];
        return $rows[$id] ?? null;
    }
}
if (!function_exists('wp_count_posts')) {
    function wp_count_posts(string $type) {
        $counts = $GLOBALS['_seoagent_test_post_counts'] ?? [];
        return (object) ['publish' => (int) ($counts[$type] ?? 0)];
    }
}
if (!function_exists('wp_count_terms')) {
    function wp_count_terms(array $args = []) {
        $tax = $args['taxonomy'] ?? 'category';
        return (int) ($GLOBALS['_seoagent_test_term_counts'][$tax] ?? 0);
    }
}
if (!function_exists('get_transient')) {
    function get_transient(string $key) {
        $entry = $GLOBALS['_transient_store'][$key] ?? null;
        if (!is_array($entry)) return false;
        if (isset($entry['expires_at']) && $entry['expires_at'] !== 0 && $entry['expires_at'] < time()) {
            unset($GLOBALS['_transient_store'][$key]);
            return false;
        }
        return $entry['value'];
    }
}
if (!function_exists('set_transient')) {
    function set_transient(string $key, $value, int $ttl = 0): bool {
        $GLOBALS['_transient_store'][$key] = [
            'value'      => $value,
            'expires_at' => $ttl > 0 ? time() + $ttl : 0,
        ];
        return true;
    }
}
if (!function_exists('delete_transient')) {
    function delete_transient(string $key): bool {
        unset($GLOBALS['_transient_store'][$key]);
        return true;
    }
}
if (!function_exists('wp_remote_get')) {
    function wp_remote_get(string $url, array $args = []) {
        $GLOBALS['_last_remote_get'] = ['url' => $url, 'args' => $args];
        $handler = $GLOBALS['_remote_get_handler'] ?? null;
        if (is_callable($handler)) return $handler($url, $args);
        return ['response' => ['code' => 200], 'body' => ''];
    }
}
if (!function_exists('wp_send_json_success')) {
    function wp_send_json_success($data = null): void {
        $GLOBALS['_seoagent_test_json_response'] = ['success' => true, 'data' => $data];
        throw new \RuntimeException('wp_send_json_success'); // halts test like real wp_send_json's exit
    }
}
if (!function_exists('wp_send_json_error')) {
    function wp_send_json_error($data = null, int $code = 0): void {
        $GLOBALS['_seoagent_test_json_response'] = ['success' => false, 'data' => $data, 'code' => $code];
        throw new \RuntimeException('wp_send_json_error');
    }
}
if (!function_exists('wp_create_nonce')) {
    function wp_create_nonce(string $action): string { return 'nonce-' . md5($action); }
}
if (!function_exists('check_ajax_referer')) {
    function check_ajax_referer(string $action, string $query_arg = '_wpnonce', bool $die = true): bool {
        return true;
    }
}
if (!function_exists('check_admin_referer')) {
    function check_admin_referer(string $action, string $query_arg = '_wpnonce'): bool {
        return true;
    }
}
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string { return 'http://example.test/wp-admin/' . $path; }
}
if (!function_exists('wp_safe_redirect')) {
    function wp_safe_redirect(string $location): bool {
        $GLOBALS['_seoagent_test_redirect'] = $location;
        throw new \RuntimeException('wp_safe_redirect');
    }
}
if (!function_exists('wp_die')) {
    function wp_die(string $msg = ''): void { throw new \RuntimeException('wp_die: ' . $msg); }
}
if (!function_exists('add_action')) {
    function add_action(string $hook, $cb, int $priority = 10, int $accepted_args = 1): bool { return true; }
}
if (!function_exists('add_filter')) {
    function add_filter(string $hook, $cb, int $priority = 10, int $accepted_args = 1): bool { return true; }
}
if (!function_exists('remove_action')) {
    function remove_action(string $hook, $cb, int $priority = 10): bool { return true; }
}
// --- Speed_Directives stubs (Plan 24) ---
foreach (array('is_front_page', 'is_home', 'is_singular', 'is_page', 'is_category', 'is_tag', 'is_author', 'is_date', 'is_search', 'is_404', 'is_archive', 'is_admin', 'is_user_logged_in') as $cond) {
    if (!function_exists($cond)) {
        eval("function {$cond}() { return (bool) ( \$GLOBALS['_seoagent_test_cond']['{$cond}'] ?? false ); }");
    }
}
if (!function_exists('wp_dequeue_script')) {
    function wp_dequeue_script(string $h): void { $GLOBALS['_seoagent_test_dequeued'][] = $h; }
}
if (!function_exists('wp_dequeue_style')) {
    function wp_dequeue_style(string $h): void { $GLOBALS['_seoagent_test_dequeued_styles'][] = $h; }
}
if (!function_exists('has_action')) {
    function has_action(string $hook, $cb = false): bool { return false; }
}
if (!function_exists('do_action')) {
    function do_action(string $hook, ...$args): void {}
}
if (!function_exists('add_submenu_page')) {
    function add_submenu_page(string $parent, string $page_title, string $menu_title, string $cap, string $slug, $cb = null): string { return $slug; }
}
if (!function_exists('add_menu_page')) {
    function add_menu_page(string $page_title, string $menu_title, string $cap, string $slug, $cb = null, string $icon = '', ?int $pos = null): string { return $slug; }
}
if (!function_exists('esc_html')) {
    function esc_html(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc_url')) {
    function esc_url(string $s): string { return $s; }
}
if (!function_exists('esc_attr')) {
    function esc_attr(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc_textarea')) {
    function esc_textarea(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('wp_unslash')) {
    function wp_unslash($value) { return is_string($value) ? stripslashes($value) : $value; }
}
if (!function_exists('is_multisite')) {
    function is_multisite(): bool { return false; }
}
if (!function_exists('delete_site_option')) {
    function delete_site_option(string $name): bool {
        unset($GLOBALS['wp_site_options_store'][$name]);
        return true;
    }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field(string $s): string {
        $s = preg_replace('/[\r\n\t ]+/', ' ', $s) ?? $s;
        $s = strip_tags($s);
        return trim($s);
    }
}
if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field(string $s): string {
        $s = strip_tags($s);
        return trim($s);
    }
}
if (!function_exists('__')) {
    function __(string $text, string $domain = 'default'): string { return $text; }
}
if (!function_exists('esc_html__')) {
    function esc_html__(string $text, string $domain = 'default'): string {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('esc_attr__')) {
    function esc_attr__(string $text, string $domain = 'default'): string {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('_e')) {
    function _e(string $text, string $domain = 'default'): void { echo $text; }
}
if (!function_exists('esc_html_e')) {
    function esc_html_e(string $text, string $domain = 'default'): void {
        echo htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('rawurlencode')) {
    // PHP built-in; defining as fallback only if missing in some bizarre env.
}

if (!function_exists('update_post_meta')) {
    function update_post_meta(int $post_id, string $key, $value): bool {
        $existing = $GLOBALS['_postmeta_store'][$post_id][$key] ?? null;
        $GLOBALS['_postmeta_store'][$post_id][$key] = $value;
        // Mirror WP: returns false when stored value did not change.
        return $existing !== $value;
    }
}
if (!function_exists('get_post_meta')) {
    function get_post_meta(int $post_id, string $key = '', bool $single = false) {
        if ($key === '') {
            $rows = $GLOBALS['_postmeta_store'][$post_id] ?? [];
            $out = [];
            foreach ($rows as $k => $v) {
                $out[$k] = is_array($v) || is_scalar($v) ? [maybe_serialize_passthru($v)] : [$v];
            }
            return $out;
        }
        if (!array_key_exists($key, $GLOBALS['_postmeta_store'][$post_id] ?? [])) {
            return $single ? '' : [];
        }
        $v = $GLOBALS['_postmeta_store'][$post_id][$key];
        return $single ? $v : [$v];
    }
}
if (!function_exists('maybe_serialize_passthru')) {
    // Helper for get_post_meta stub above — WP returns serialized scalars wrapped
    // in arrays for the all-keys form, but our adapter only uses $single=true so
    // this branch is never exercised in production tests. Passthrough is fine.
    function maybe_serialize_passthru($v) { return $v; }
}
if (!function_exists('delete_post_meta')) {
    function delete_post_meta(int $post_id, string $key): bool {
        if (isset($GLOBALS['_postmeta_store'][$post_id][$key])) {
            unset($GLOBALS['_postmeta_store'][$post_id][$key]);
            return true;
        }
        return false;
    }
}

if (!function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags(string $s, bool $remove_breaks = false): string {
        $s = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $s) ?? $s;
        $s = strip_tags($s);
        if ($remove_breaks) {
            $s = preg_replace('/[\r\n\t ]+/', ' ', $s) ?? $s;
        }
        return trim($s);
    }
}
if (!function_exists('strip_shortcodes')) {
    function strip_shortcodes(string $s): string {
        return preg_replace('/\[[^\]]*\]/', '', $s) ?? $s;
    }
}

if (!function_exists('sanitize_title')) {
    function sanitize_title(string $s): string { return strtolower(trim(preg_replace('/[^a-z0-9-]+/i', '-', $s) ?? '', '-')); }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key(string $s): string { return strtolower(preg_replace('/[^a-z0-9_\-]/', '', $s) ?? ''); }
}
if (!function_exists('esc_sql')) {
    function esc_sql($data) {
        if (is_array($data)) {
            return array_map('esc_sql', $data);
        }
        return is_string($data) ? addslashes($data) : $data;
    }
}

// --- Optimizer_Detector stubs (Plan 5a) ---

if (!function_exists('get_plugins')) {
    function get_plugins(): array {
        return $GLOBALS['_seoagent_test_plugins'] ?? array();
    }
}
if (!class_exists('WP_Query')) {
    class WP_Query {
        public array $posts = array();
        public function __construct(array $args = array()) {
            $this->posts = $GLOBALS['_seoagent_test_attachment_ids'] ?? array();
        }
    }
}
if (!function_exists('get_attached_file')) {
    function get_attached_file(int $id): string|false {
        $map = $GLOBALS['_seoagent_test_attached_files'] ?? array();
        return $map[$id] ?? false;
    }
}
if (!function_exists('wp_get_attachment_metadata')) {
    function wp_get_attachment_metadata(int $id) {
        return $GLOBALS['_seoagent_test_attachment_meta'][$id] ?? false;
    }
}
if (!function_exists('wp_get_attachment_image_src')) {
    function wp_get_attachment_image_src(int $id, $size = 'thumbnail') {
        return $GLOBALS['_seoagent_test_image_src'][$id] ?? false;
    }
}
if (!function_exists('wp_upload_dir')) {
    function wp_upload_dir(): array {
        return $GLOBALS['_seoagent_test_upload_dir'] ?? array(
            'basedir' => sys_get_temp_dir(),
            'baseurl' => 'https://test.example/uploads',
        );
    }
}
if (!function_exists('get_the_title')) {
    function get_the_title(int $id): string {
        $rows = $GLOBALS['_seoagent_test_posts'] ?? array();
        return isset($rows[$id]) ? (string) ($rows[$id]->post_title ?? '') : '';
    }
}
if (!function_exists('wp_get_post_parent_id')) {
    function wp_get_post_parent_id(int $id): int {
        return (int) ($GLOBALS['_seoagent_test_parents'][$id] ?? 0);
    }
}

// Minimal WP_Post — get_post() (above) returns whatever sits in
// $GLOBALS['_seoagent_test_posts']; code that checks `instanceof \WP_Post`
// (e.g. handle_schema_post_input) needs a real class to instantiate.
if (!class_exists('WP_Post')) {
    #[\AllowDynamicProperties]
    class WP_Post {
        public function __construct(array $props = []) {
            foreach ($props as $k => $v) {
                $this->$k = $v;
            }
        }
    }
}
if (!function_exists('get_userdata')) {
    function get_userdata(int $id) {
        // Test mode: $GLOBALS['_seoagent_test_users'] = [ 1 => (object) ['display_name' => 'Jane'] ]
        return $GLOBALS['_seoagent_test_users'][$id] ?? false;
    }
}
if (!function_exists('get_post_thumbnail_id')) {
    function get_post_thumbnail_id($post = null): int {
        $id = is_object($post) ? (int) ($post->ID ?? 0) : (int) $post;
        return (int) ($GLOBALS['_seoagent_test_thumbnails'][$id] ?? 0);
    }
}
if (!function_exists('get_theme_mod')) {
    function get_theme_mod(string $name, $default_value = false) {
        return $GLOBALS['_seoagent_test_theme_mods'][$name] ?? $default_value;
    }
}
if (!function_exists('get_permalink')) {
    function get_permalink($post = null): string {
        $id = is_object($post) ? (int) ($post->ID ?? 0) : (int) $post;
        return (string) ($GLOBALS['_seoagent_test_permalinks'][$id] ?? 'https://test.example/?p=' . $id);
    }
}
if (!function_exists('mysql2date')) {
    function mysql2date(string $format, string $date, bool $translate = true) {
        if ($date === '') {
            return false;
        }
        $ts = strtotime($date);
        return $ts === false ? false : date($format, $ts);
    }
}
if (!function_exists('get_bloginfo')) {
    function get_bloginfo(string $show = ''): string {
        return (string) ($GLOBALS['_seoagent_test_bloginfo'][$show] ?? '');
    }
}

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request implements \ArrayAccess {
        public function get_header(string $key): ?string {
            return $GLOBALS['_seoagent_test_headers'][strtolower($key)] ?? null;
        }
        public function get_param(string $key) { return $GLOBALS['_seoagent_test_params'][$key] ?? null; }
        public function get_query_params(): array { return $GLOBALS['_seoagent_test_params'] ?? []; }
        public function get_json_params(): ?array { return $GLOBALS['_seoagent_test_json'] ?? null; }
        public function get_body(): string { return (string) ($GLOBALS['_seoagent_test_body'] ?? ''); }
        public function offsetGet($offset): mixed { return $GLOBALS['_seoagent_test_params'][$offset] ?? null; }
        public function offsetSet($offset, $value): void {}
        public function offsetExists($offset): bool { return isset($GLOBALS['_seoagent_test_params'][$offset]); }
        public function offsetUnset($offset): void {}
    }
}

if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response {
        /** @var mixed */
        public $data;
        public int $status;
        /** @param mixed $data */
        public function __construct($data = null, int $status = 200)
        {
            $this->data   = $data;
            $this->status = $status;
        }
        /** @return mixed */
        public function get_data() { return $this->data; }
        public function get_status(): int { return $this->status; }
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $cap): bool {
        return (bool) ($GLOBALS['_seoagent_test_caps'] ?? false);
    }
}

if (!function_exists('wp_kses_post')) {
    function wp_kses_post(string $s): string { return strip_tags($s, '<strong><em><a><br>'); }
}
if (!function_exists('wp_generate_uuid4')) {
    function wp_generate_uuid4(): string { return 'fixed-test-uuid'; }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int { return $GLOBALS['_seoagent_test_user_id'] ?? 0; }
}
if (!function_exists('current_time')) {
    function current_time(string $type, bool $gmt = false): string { return $type === 'mysql' ? '2026-04-26 12:00:00' : (string) time(); }
}

if (!function_exists('connection_aborted')) {
    function connection_aborted(): int {
        return (int) ($GLOBALS['_seoagent_test_connection_aborted'] ?? false);
    }
}
if (!function_exists('is_uploaded_file')) {
    // In the test harness, PHP's native is_uploaded_file() returns false for any
    // path because there is no real multipart upload context.  Stub it to return
    // true so handler tests that supply a synthetic $file array can reach the
    // file_get_contents() path without a spurious 400.
    function is_uploaded_file(string $filename): bool {
        return true;
    }
}
if ( ! function_exists( 'get_the_ID' ) ) {
    function get_the_ID() { return $GLOBALS['_seoagent_test_current_post'] ?? 0; }
}
