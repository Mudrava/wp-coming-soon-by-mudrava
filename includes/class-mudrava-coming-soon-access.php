<?php
/**
 * Access Control
 *
 * Determines whether the Coming Soon page should be displayed for the current
 * request based on mode status, user role, IP whitelist, preview token, and
 * launch date. Acts as the single authoritative decision point for access control.
 *
 * @package Mudrava\ComingSoon
 * @since   1.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Evaluates whether the current request should see the Coming Soon page.
 *
 * @since 1.0.0
 */
class Mudrava_Coming_Soon_Access
{
    /**
     * Cookie name used to persist preview access across requests.
     *
     * @since 1.0.0
     * @var string
     */
    private const PREVIEW_COOKIE = 'mudrava_cs_preview';

    /**
     * Preview cookie lifetime in seconds (24 hours).
     *
     * @since 1.0.0
     * @var int
     */
    private const PREVIEW_COOKIE_TTL = 86400;

    /**
     * Determine if the Coming Soon page should be rendered for the current request.
     *
     * Decision hierarchy (first match wins, returns false = bypass):
     * 1. Mode disabled                 -> bypass
     * 2. System request (admin, REST, AJAX, cron, wp-login) -> bypass
     * 3. Valid preview token            -> bypass (sets cookie)
     * 4. Active preview cookie          -> bypass
     * 5. Logged-in user with bypass role -> bypass
     * 6. Whitelisted IP                 -> bypass
     * 7. Launch date has passed         -> bypass (if use_launch_date enabled)
     * 8. Otherwise                      -> show Coming Soon
     *
     * @since 1.0.0
     *
     * @return bool True if the Coming Soon page should be shown.
     */
    public function should_show_coming_soon(): bool
    {
        $settings = Mudrava_Coming_Soon_Settings::get_instance()->get_all();

        /* 1. Mode must be explicitly enabled. */
        if (empty($settings['enabled'])) {
            return false;
        }

        /* 2. Never intercept system requests. */
        if ($this->is_system_request()) {
            return false;
        }

        /* 3. Preview token in URL — grant access and set cookie. */
        if ($this->has_valid_preview_token($settings['preview_token'] ?? '')) {
            $this->set_preview_cookie($settings['preview_token']);
            return false;
        }

        /* 4. Active preview cookie from a prior token-based visit. */
        if ($this->has_preview_cookie($settings['preview_token'] ?? '')) {
            return false;
        }

        /* 5. Logged-in user with a bypass-eligible role. */
        if ($this->user_has_bypass_role($settings['bypass_roles'] ?? [])) {
            return false;
        }

        /* 6. Client IP matches the whitelist. */
        if ($this->is_ip_whitelisted($settings['ip_whitelist'] ?? [])) {
            return false;
        }

        /* 7. Launch date has passed — auto-bypass (mode remains enabled in settings). */
        $use_launch = $settings['use_launch_date'] ?? true;
        if ($use_launch && $this->has_launch_date_passed($settings['launch_date'] ?? '')) {
            return false;
        }

        /**
         * Filter the final access decision.
         *
         * Allows third-party plugins to override the Coming Soon visibility
         * for specific conditions not covered by the built-in checks.
         *
         * @since 1.0.0
         *
         * @param bool  $show     Whether to show the Coming Soon page. Default true.
         * @param array $settings Current plugin settings.
         */
        return (bool) apply_filters('mudrava_coming_soon_access', true, $settings);
    }

    /**
     * Check if the current request is a WordPress system request.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    private function is_system_request(): bool
    {
        /* Admin area, AJAX, REST API, cron. */
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return true;
        }

        /* REST API requests. */
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return true;
        }

        /* wp-login.php and wp-register.php. */
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        if (
            is_string($script) && (
                str_contains($script, 'wp-login.php')
                || str_contains($script, 'wp-register.php')
                || str_contains($script, 'wp-signup.php')
            )
        ) {
            return true;
        }

        /* Robots.txt and favicon.ico. Match the EXACT path (root or
         * subdirectory) rather than a substring, so a content page whose slug
         * merely contains "robots.txt" (e.g. /robots.txt-guide/) is NOT
         * mistaken for a system request and does not bypass Coming Soon. */
        $request_uri = $_SERVER['REQUEST_URI'] ?? '';
        if (is_string($request_uri) && $request_uri !== '') {
            $path = wp_parse_url($request_uri, PHP_URL_PATH);
            if (is_string($path) && $path !== '') {
                $home_path = untrailingslashit((string) wp_parse_url(home_url(), PHP_URL_PATH));
                foreach (['robots.txt', 'favicon.ico'] as $base) {
                    if ($path === $home_path . '/' . $base || $path === '/' . $base) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Check if a valid preview token is present in the query string.
     *
     * @since 1.0.0
     *
     * @param string $expected_token Stored preview token.
     * @return bool
     */
    private function has_valid_preview_token(string $expected_token): bool
    {
        if (empty($expected_token)) {
            return false;
        }

        $token = $_GET['mudrava_preview'] ?? '';

        /* Guard against array input (?mudrava_preview[]=x): hash_equals and
         * sanitize_text_field both require a string. */
        if (!is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($expected_token, sanitize_text_field($token));
    }

    /**
     * Set a preview cookie to maintain bypass access.
     *
     * @since 1.0.0
     *
     * @param string $token Preview token to hash for cookie value.
     */
    private function set_preview_cookie(string $token): void
    {
        $cookie_value = hash('sha256', $token);

        setcookie(
            self::PREVIEW_COOKIE,
            $cookie_value,
            [
                'expires'  => time() + self::PREVIEW_COOKIE_TTL,
                'path'     => '/',
                'secure'   => is_ssl(),
                'httponly'  => true,
                'samesite' => 'Lax',
            ]
        );

        /* Also set in the current request for immediate effect. */
        $_COOKIE[self::PREVIEW_COOKIE] = $cookie_value;
    }

    /**
     * Check if a valid preview cookie exists.
     *
     * @since 1.0.0
     *
     * @param string $token Current preview token.
     * @return bool
     */
    private function has_preview_cookie(string $token): bool
    {
        if (empty($token)) {
            return false;
        }

        $cookie = $_COOKIE[self::PREVIEW_COOKIE] ?? '';

        /* Guard against array input (Cookie: mudrava_cs_preview[]=x), which
         * would otherwise reach hash_equals() and fatal with a TypeError. */
        if (!is_string($cookie) || $cookie === '') {
            return false;
        }

        return hash_equals(hash('sha256', $token), $cookie);
    }

    /**
     * Check if the current user has a role that bypasses the Coming Soon page.
     *
     * @since 1.0.0
     *
     * @param string[] $bypass_roles Allowed role slugs.
     * @return bool
     */
    private function user_has_bypass_role(array $bypass_roles): bool
    {
        if (!is_user_logged_in()) {
            return false;
        }

        $user = wp_get_current_user();

        foreach ($user->roles as $role) {
            if (in_array($role, $bypass_roles, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if the client IP appears in the whitelist.
     *
     * @since 1.0.0
     *
     * @param string[] $whitelist IP addresses and CIDR ranges.
     * @return bool
     */
    private function is_ip_whitelisted(array $whitelist): bool
    {
        if (empty($whitelist)) {
            return false;
        }

        $client_ip = $this->get_client_ip();

        if (empty($client_ip)) {
            return false;
        }

        foreach ($whitelist as $entry) {
            if ($client_ip === $entry) {
                return true;
            }

            /* CIDR range check. */
            if (str_contains($entry, '/') && $this->ip_in_cidr($client_ip, $entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the client's IP address.
     *
     * Security model: on a server that is NOT behind a trusted reverse
     * proxy/CDN, the X-Forwarded-For / X-Real-IP / CF-Connecting-IP headers
     * are attacker-controlled and would allow IP-whitelist bypass. Therefore
     * REMOTE_ADDR is used by default. Client-supplied forwarding headers are
     * only trusted when the site operator explicitly opts in via the
     * `trust_proxy_headers` setting or the
     * `mudrava_coming_soon_trust_proxy_headers` filter (for sites genuinely
     * behind Cloudflare or a self-owned reverse proxy).
     *
     * @since 1.0.0
     *
     * @return string Client IP address, or '' if none could be determined.
     */
    private function get_client_ip(): string
    {
        $remote_addr = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
            ? trim($_SERVER['REMOTE_ADDR'])
            : '';

        $remote_valid = ($remote_addr !== '' && filter_var($remote_addr, FILTER_VALIDATE_IP) !== false);

        $trust_proxy = $this->should_trust_proxy_headers();

        if ($trust_proxy) {
            $headers = [
                'HTTP_CF_CONNECTING_IP',
                'HTTP_X_FORWARDED_FOR',
                'HTTP_X_REAL_IP',
            ];

            foreach ($headers as $header) {
                $value = $_SERVER[$header] ?? '';

                if (!is_string($value) || $value === '') {
                    continue;
                }

                /* X-Forwarded-For may contain a comma-separated list; the
                 * leftmost entry is the original client. */
                if (str_contains($value, ',')) {
                    $value = trim(explode(',', $value)[0]);
                }

                $value = trim($value);

                if ($value !== '' && filter_var($value, FILTER_VALIDATE_IP) !== false) {
                    return $value;
                }
            }
        }

        return $remote_valid ? $remote_addr : '';
    }

    /**
     * Whether client-supplied proxy/CDN headers should be trusted for the
     * client IP. Off by default (see get_client_ip security model).
     *
     * @since 1.1.0
     *
     * @return bool
     */
    private function should_trust_proxy_headers(): bool
    {
        /**
         * Filters whether to trust X-Forwarded-For / CF-Connecting-IP /
         * X-Real-IP headers when determining the client IP.
         *
         * Enable ONLY when the site is behind a trusted reverse proxy or CDN
         * (e.g. Cloudflare) that sets/overwrites these headers. Enabling it on
         * a directly-exposed server allows IP-whitelist bypass.
         *
         * @since 1.1.0
         *
         * @param bool $trust Default false.
         */
        $trust = (bool) apply_filters('mudrava_coming_soon_trust_proxy_headers', false);

        if ($trust) {
            return true;
        }

        $settings = Mudrava_Coming_Soon_Settings::get_instance()->get_all();

        return !empty($settings['trust_proxy_headers']);
    }

    /**
     * Check if an IP address falls within a CIDR range.
     *
     * Supports both IPv4 and IPv6. Uses inet_pton so the comparison is
     * family-safe and avoids the 32/64-bit integer shift pitfalls of the
     * previous ip2long implementation (which fataled on mask > 32).
     *
     * @since 1.0.0
     *
     * @param string $ip   Client IP address.
     * @param string $cidr CIDR range (e.g. "192.168.1.0/24", "2001:db8::/32").
     * @return bool True if $ip is within $cidr.
     */
    private function ip_in_cidr(string $ip, string $cidr): bool
    {
        if (!str_contains($cidr, '/')) {
            return false;
        }

        [$subnet, $maskStr] = explode('/', $cidr, 2);
        $subnet = trim($subnet);
        $maskStr = trim($maskStr);

        if ($subnet === '' || $maskStr === '' || !ctype_digit($maskStr)) {
            return false;
        }

        $mask = (int) $maskStr;

        $ipBin     = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);

        if ($ipBin === false || $subnetBin === false) {
            return false;
        }

        /* Family must match: IPv4 -> 4 bytes, IPv6 -> 16 bytes. */
        if (strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $maxMask = strlen($ipBin) * 8; /* 32 or 128 */

        if ($mask > $maxMask) {
            return false;
        }

        return $this->bits_match($ipBin, $subnetBin, $mask);
    }

    /**
     * Compare the first $mask bits of two binary IP addresses.
     *
     * @since 1.1.0
     *
     * @param string $ipBin     Packed client IP (4 or 16 bytes).
     * @param string $subnetBin Packed subnet (same length as $ipBin).
     * @param int    $mask      Prefix length in bits (0..32 or 0..128).
     * @return bool
     */
    private function bits_match(string $ipBin, string $subnetBin, int $mask): bool
    {
        if ($mask === 0) {
            return true;
        }

        $fullBytes = intdiv($mask, 8);
        $bits      = $mask % 8;

        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }

        if ($bits === 0) {
            return true;
        }

        /* Top $bits bits of a byte: e.g. bits=3 -> 0b11100000 (0xE0). */
        $maskByte = (0xFF << (8 - $bits)) & 0xFF;

        return (ord($ipBin[$fullBytes]) & $maskByte) === (ord($subnetBin[$fullBytes]) & $maskByte);
    }

    /**
     * Check if the launch date has passed.
     *
     * @since 1.0.0
     *
     * @param string $launch_date ISO 8601 date string.
     * @return bool
     */
    private function has_launch_date_passed(string $launch_date): bool
    {
        if (empty($launch_date)) {
            return false;
        }

        $launch_timestamp = strtotime($launch_date);

        if (false === $launch_timestamp) {
            return false;
        }

        return time() >= $launch_timestamp;
    }
}
