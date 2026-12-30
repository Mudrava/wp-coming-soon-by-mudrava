<?php
/**
 * Plugin Settings Manager
 *
 * Manages persistent plugin configuration via a single serialized WordPress
 * option. Provides a REST API endpoint for the React-based settings interface
 * and static accessors for use throughout the plugin.
 *
 * @package Mudrava\ComingSoon
 * @since   1.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles plugin settings storage, retrieval, validation, and REST API exposure.
 *
 * @since 1.0.0
 */
class Mudrava_Coming_Soon_Settings
{
    /**
     * WordPress option key for serialized settings.
     *
     * @since 1.0.0
     * @var string
     */
    public const OPTION_KEY = 'mudrava_coming_soon_options';

    /**
     * REST API namespace.
     *
     * @since 1.0.0
     * @var string
     */
    public const REST_NAMESPACE = 'mudrava/coming-soon/v1';

    /**
     * Singleton instance.
     *
     * @since 1.0.0
     * @var self|null
     */
    private static ?self $instance = null;

    /**
     * Cached settings array.
     *
     * @since 1.0.0
     * @var array<string, mixed>|null
     */
    private ?array $cache = null;

    /**
     * Retrieve the singleton instance.
     *
     * @since 1.0.0
     *
     * @return self
     */
    public static function get_instance(): self
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register REST API routes.
     *
     * @since 1.0.0
     */
    public function register_rest_routes(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/settings', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'rest_get_settings'],
                'permission_callback' => [$this, 'rest_permissions_check'],
            ],
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'rest_update_settings'],
                'permission_callback' => [$this, 'rest_permissions_check'],
                'args'                => $this->get_rest_args(),
            ],
        ]);
    }

    /**
     * Permission check for REST API settings endpoints.
     *
     * @since 1.0.0
     *
     * @return bool True if the current user can manage options.
     */
    public function rest_permissions_check(): bool
    {
        return current_user_can('manage_options');
    }

    /**
     * Handle GET /settings — return all current settings.
     *
     * @since 1.0.0
     *
     * @return \WP_REST_Response
     */
    public function rest_get_settings(): \WP_REST_Response
    {
        return new \WP_REST_Response($this->get_all(), 200);
    }

    /**
     * Handle POST /settings — update settings from the React interface.
     *
     * Only keys present in the request body are updated; absent keys retain
     * their current values. Each value is sanitized according to its type.
     *
     * @since 1.0.0
     *
     * @param \WP_REST_Request $request Incoming REST request.
     * @return \WP_REST_Response Updated settings.
     */
    public function rest_update_settings(\WP_REST_Request $request): \WP_REST_Response
    {
        $current = $this->get_all();
        $params  = $request->get_json_params();

        if (empty($params) || !is_array($params)) {
            return new \WP_REST_Response(['message' => 'Invalid request body.'], 400);
        }

        $sanitized = $this->sanitize_settings($params, $current);

        /*
         * Server-side preview token regeneration (SEC-04). Access tokens must
         * never be generated client-side. When the client requests it, mint a
         * fresh CSPRNG token here. The flag itself is not a persisted setting
         * (sanitize_settings does not copy it), so it never lands in the option.
         */
        if (!empty($params['regenerate_preview_token'])) {
            $sanitized['preview_token'] = wp_generate_password(32, false);
        }

        $this->save($sanitized);

        return new \WP_REST_Response($sanitized, 200);
    }

    /**
     * Retrieve all settings merged with defaults.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function get_all(): array
    {
        if (null !== $this->cache) {
            return $this->cache;
        }

        $stored = get_option(self::OPTION_KEY, []);

        if (!is_array($stored)) {
            $stored = [];
        }

        $this->cache = wp_parse_args($stored, self::get_defaults());

        return $this->cache;
    }

    /**
     * Persist settings to the database and invalidate cache.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $settings Complete settings array.
     */
    public function save(array $settings): void
    {
        update_option(self::OPTION_KEY, $settings, true);
        $this->cache = $settings;
    }

    /**
     * Populate default settings if the option does not yet exist.
     *
     * Called during plugin activation to ensure all required keys are present
     * and a preview token exists. Tolerates a corrupted (non-array) option by
     * resetting it to defaults.
     *
     * @since 1.0.0
     */
    public function ensure_defaults(): void
    {
        $existing    = get_option(self::OPTION_KEY, false);
        $needs_write = false;

        if (false === $existing) {
            $existing    = self::get_defaults();
            $needs_write = true;
        } elseif (!is_array($existing)) {
            /* Corrupted option (not an array) — reset to a sane shape. */
            $existing    = self::get_defaults();
            $needs_write = true;
        }

        if (empty($existing['preview_token'])) {
            $existing['preview_token'] = wp_generate_password(32, false);
            $needs_write               = true;
        }

        if ($needs_write) {
            update_option(self::OPTION_KEY, $existing, true);
        }
    }

    /**
     * Default values for all plugin settings.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public static function get_defaults(): array
    {
        return [
            'enabled'                    => false,
            'use_launch_date'            => true,
            'launch_date'                => '',
            'page_title'                 => 'Coming Soon',
            'meta_description'           => '',
            'retry_after'                => 86400,
            'bypass_roles'               => ['administrator'],
            'ip_whitelist'               => [],
            'trust_proxy_headers'        => false,
            'preview_token'              => '',
            'custom_css'                 => '',
            'background_color'           => '#0f172a',
            'background_image'           => '',
            'background_blur'            => 0,
            'background_overlay_color'   => '#000000',
            'background_overlay_opacity' => 0,
            'background_size'            => 'cover',
            'background_position'        => 'center center',
            'social_links'               => [],
            'show_admin_bar'             => true,
        ];
    }

    /**
     * Sanitize and validate incoming settings against their expected types.
     *
     * Merges sanitized input with the current stored values to produce a
     * complete settings array. Unknown keys are silently discarded.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input   Raw input from the REST request.
     * @param array<string, mixed> $current Current stored settings.
     * @return array<string, mixed> Sanitized settings array.
     */
    private function sanitize_settings(array $input, array $current): array
    {
        $sanitized = $current;

        if (array_key_exists('enabled', $input)) {
            $sanitized['enabled'] = (bool) $input['enabled'];
        }

        if (array_key_exists('use_launch_date', $input)) {
            $sanitized['use_launch_date'] = (bool) $input['use_launch_date'];
        }

        if (array_key_exists('launch_date', $input)) {
            $sanitized['launch_date'] = $this->normalize_launch_date((string) $input['launch_date']);
        }

        if (array_key_exists('page_title', $input)) {
            $sanitized['page_title'] = sanitize_text_field((string) $input['page_title']);
        }

        if (array_key_exists('meta_description', $input)) {
            $sanitized['meta_description'] = sanitize_textarea_field((string) $input['meta_description']);
        }

        if (array_key_exists('retry_after', $input)) {
            $retry = absint($input['retry_after']);
            $sanitized['retry_after'] = max(3600, min(2592000, $retry));
        }

        if (array_key_exists('bypass_roles', $input)) {
            $sanitized['bypass_roles'] = $this->sanitize_roles((array) $input['bypass_roles']);
        }

        if (array_key_exists('ip_whitelist', $input)) {
            $sanitized['ip_whitelist'] = $this->sanitize_ip_list((array) $input['ip_whitelist']);
        }

        if (array_key_exists('preview_token', $input)) {
            $token = sanitize_text_field((string) $input['preview_token']);
            if (!empty($token)) {
                $sanitized['preview_token'] = $token;
            }
        }

        if (array_key_exists('custom_css', $input)) {
            $sanitized['custom_css'] = wp_strip_all_tags((string) $input['custom_css']);
        }

        if (array_key_exists('background_color', $input)) {
            $color = $this->normalize_hex_color((string) $input['background_color']);
            if ($color) {
                $sanitized['background_color'] = $color;
            }
        }

        if (array_key_exists('background_image', $input)) {
            $sanitized['background_image'] = esc_url_raw((string) $input['background_image']);
        }

        if (array_key_exists('background_blur', $input)) {
            $blur = absint($input['background_blur']);
            $sanitized['background_blur'] = min(20, $blur);
        }

        if (array_key_exists('background_overlay_color', $input)) {
            $color = $this->normalize_hex_color((string) $input['background_overlay_color']);
            if ($color) {
                $sanitized['background_overlay_color'] = $color;
            }
        }

        if (array_key_exists('background_overlay_opacity', $input)) {
            $opacity = absint($input['background_overlay_opacity']);
            $sanitized['background_overlay_opacity'] = min(100, $opacity);
        }

        if (array_key_exists('background_size', $input)) {
            $allowed_sizes = ['cover', 'contain', 'auto'];
            $size = sanitize_text_field((string) $input['background_size']);
            if (in_array($size, $allowed_sizes, true)) {
                $sanitized['background_size'] = $size;
            }
        }

        if (array_key_exists('background_position', $input)) {
            $position = $this->sanitize_background_position((string) $input['background_position']);
            if ($position !== '') {
                $sanitized['background_position'] = $position;
            }
        }

        if (array_key_exists('social_links', $input)) {
            $sanitized['social_links'] = $this->sanitize_social_links((array) $input['social_links']);
        }

        if (array_key_exists('trust_proxy_headers', $input)) {
            $sanitized['trust_proxy_headers'] = (bool) $input['trust_proxy_headers'];
        }

        if (array_key_exists('show_admin_bar', $input)) {
            $sanitized['show_admin_bar'] = (bool) $input['show_admin_bar'];
        }

        return $sanitized;
    }

    /**
     * Validate role slugs against registered WordPress roles.
     *
     * Ensures 'administrator' is always included to prevent lockout.
     *
     * @since 1.0.0
     *
     * @param array $roles Raw role slug array.
     * @return string[] Validated role slugs.
     */
    private function sanitize_roles(array $roles): array
    {
        $wp_roles   = wp_roles()->get_names();
        $valid_keys = array_keys($wp_roles);
        $clean      = [];

        foreach ($roles as $role) {
            $role = sanitize_key((string) $role);
            if (in_array($role, $valid_keys, true)) {
                $clean[] = $role;
            }
        }

        if (!in_array('administrator', $clean, true)) {
            array_unshift($clean, 'administrator');
        }

        return array_unique($clean);
    }

    /**
     * Sanitize an array of IP addresses or CIDR ranges.
     *
     * Strict validation: each entry must be a bare valid IP or a CIDR whose
     * subnet is a valid IP and whose mask is within the family range
     * (0-32 IPv4, 0-128 IPv6). Garbage such as "abc/99", "1.2.3.4/33" or
     * "999.1.1.1/24" is discarded. Entries are normalized to canonical
     * "subnet/mask" form and de-duplicated.
     *
     * @since 1.0.0
     *
     * @param array $ips Raw IP/CIDR array.
     * @return string[] Validated, normalized entries.
     */
    private function sanitize_ip_list(array $ips): array
    {
        $clean = [];

        foreach ($ips as $ip) {
            if (!is_scalar($ip)) {
                continue;
            }

            $ip = trim(sanitize_text_field((string) $ip));

            if ($ip === '') {
                continue;
            }

            if (str_contains($ip, '/')) {
                $parts = explode('/', $ip, 2);

                if (count($parts) !== 2) {
                    continue;
                }

                [$subnet, $maskStr] = $parts;
                $subnet  = trim($subnet);
                $maskStr = trim($maskStr);

                if ($subnet === '' || $maskStr === '' || !ctype_digit($maskStr)) {
                    continue;
                }

                $mask = (int) $maskStr;

                if (filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                    if ($mask > 128) {
                        continue;
                    }
                } elseif (filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                    if ($mask > 32) {
                        continue;
                    }
                } else {
                    /* Neither a valid IPv4 nor IPv6 subnet. */
                    continue;
                }

                $clean[] = $subnet . '/' . $mask;
            } else {
                if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    continue;
                }

                $clean[] = $ip;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * Sanitize social link entries to URL-safe values.
     *
     * @since 1.0.0
     *
     * @param array $links Raw social link data.
     * @return array<int, array{platform: string, url: string, label: string}> Sanitized links.
     */
    private function sanitize_social_links(array $links): array
    {
        $clean = [];

        foreach ($links as $link) {
            if (!is_array($link)) {
                continue;
            }

            $id       = sanitize_key($link['id'] ?? '');
            $platform = sanitize_key($link['platform'] ?? '');
            $url      = esc_url_raw($link['url'] ?? '');
            $label    = sanitize_text_field($link['label'] ?? '');

            if (!empty($platform) && !empty($url)) {
                $clean[] = [
                    'id'       => $id,
                    'platform' => $platform,
                    'url'      => $url,
                    'label'    => $label,
                ];
            }
        }

        return $clean;
    }

    /**
     * Normalize a launch-date value to unambiguous UTC ISO 8601.
     *
     * Accepts an ISO 8601 string with an explicit offset (the format the
     * settings UI now sends) or a naive datetime (legacy values), which is
     * interpreted in the site timezone. Returns '' for empty/invalid input so
     * a bogus date never disables the auto-bypass silently in a surprising way.
     *
     * @since 1.1.0
     *
     * @param string $value Raw launch date.
     * @return string UTC ISO 8601 (Y-m-d\TH:i:s\Z) or ''.
     */
    private function normalize_launch_date(string $value): string
    {
        $value = trim(sanitize_text_field($value));

        if ($value === '') {
            return '';
        }

        try {
            /* Explicit offset in the string wins; otherwise use site timezone. */
            $dt = new DateTimeImmutable($value, wp_timezone());
        } catch (\Exception $e) {
            return '';
        }

        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * Validate and normalize a hex color to 6-digit form (#rrggbb).
     *
     * sanitize_hex_color accepts 3-digit shorthand (#f00); the template's
     * rgba() computation assumes 6 digits, so shorthand is expanded here.
     * Returns null for invalid input (caller keeps the current value).
     *
     * @since 1.1.0
     *
     * @param string $value Raw color.
     * @return string|null 6-digit hex (#rrggbb) or null.
     */
    private function normalize_hex_color(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $hex = sanitize_hex_color($value);

        if (null === $hex) {
            return null;
        }

        /* Expand 3-digit shorthand: #f00 -> #ff0000. */
        if (4 === strlen($hex)) {
            $hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
        }

        return $hex;
    }

    /**
     * Sanitize the CSS background-position value.
     *
     * The value is emitted into a <style> block as a CSS custom property.
     * esc_attr does not stop CSS injection (;, }, /*, url()), so only a
     * conservative charset is allowed: position keywords, percentages,
     * lengths, and the separators between them. Anything else falls back to
     * the current value via the caller (empty string means "keep current").
     *
     * @since 1.1.0
     *
     * @param string $value Raw position.
     * @return string Sanitized position, or '' if invalid (caller keeps current).
     */
    private function sanitize_background_position(string $value): string
    {
        $value = trim(sanitize_text_field($value));

        if ($value === '') {
            return '';
        }

        /* Allow letters, digits, spaces, %, ., #, - (covers keywords like
         * "center center", "50% 50%", "10px 20px"). Reject ; { } < > ( ) / \
         * and quotes which enable CSS breakout. */
        if (preg_match('/^[A-Za-z0-9\s%,.#-]+$/', $value) !== 1) {
            return '';
        }

        return $value;
    }

    /**
     * Define REST API argument schema for the settings update endpoint.
     *
     * @since 1.0.0
     *
     * @return array<string, array> REST argument definitions.
     */
    private function get_rest_args(): array
    {
        return [
            'enabled' => [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'use_launch_date' => [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'launch_date' => [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'page_title' => [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'meta_description' => [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
            ],
            'retry_after' => [
                'type'    => 'integer',
                'minimum' => 3600,
                'maximum' => 2592000,
            ],
            'bypass_roles' => [
                'type'  => 'array',
                'items' => ['type' => 'string'],
            ],
            'ip_whitelist' => [
                'type'  => 'array',
                'items' => ['type' => 'string'],
            ],
            'preview_token' => [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'custom_css' => [
                'type' => 'string',
            ],
            'background_color' => [
                'type' => 'string',
            ],
            'background_image' => [
                'type' => 'string',
            ],
            'background_blur' => [
                'type'    => 'integer',
                'minimum' => 0,
                'maximum' => 20,
            ],
            'background_overlay_color' => [
                'type' => 'string',
            ],
            'background_overlay_opacity' => [
                'type'    => 'integer',
                'minimum' => 0,
                'maximum' => 100,
            ],
            'background_size' => [
                'type' => 'string',
            ],
            'background_position' => [
                'type' => 'string',
            ],
            'social_links' => [
                'type'  => 'array',
                'items' => [
                    'type'       => 'object',
                    'properties' => [
                        'platform' => ['type' => 'string'],
                        'url'      => ['type' => 'string'],
                        'label'    => ['type' => 'string'],
                    ],
                ],
            ],
            'trust_proxy_headers' => [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'show_admin_bar' => [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
            'regenerate_preview_token' => [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
            ],
        ];
    }
}
