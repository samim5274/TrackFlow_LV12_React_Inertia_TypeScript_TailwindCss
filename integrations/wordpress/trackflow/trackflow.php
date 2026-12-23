<?php
/**
 * Plugin Name: TrackFlow
 * Description: Adds the TrackFlow snippet and sends WooCommerce purchases from the server.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * License: MIT
 * Text Domain: trackflow
 * WC requires at least: 8.2
 */

defined('ABSPATH') || exit;

final class TrackFlow_Plugin
{
    private const OPTION = 'trackflow_settings';

    private const SECRET = 'trackflow_secret_key';

    /** What the visitor allowed and which ad brought them, kept on the order until it is sent. */
    private const META = '_trackflow';

    private const STATUS = '_trackflow_status';

    /** Seconds to wait after each failed attempt. */
    private const RETRY = [60, 300, 1800, 7200, 43200];

    public static function boot(): void
    {
        add_action('wp_enqueue_scripts', [self::class, 'snippet']);
        add_filter('script_loader_tag', [self::class, 'tag'], 10, 2);
        add_action('admin_menu', fn () => add_options_page('TrackFlow', 'TrackFlow', 'manage_options', 'trackflow', [self::class, 'page']));
        add_action('admin_init', fn () => register_setting('trackflow', self::OPTION, ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitize']]));
        add_action('admin_post_trackflow_check', [self::class, 'check']);

        add_action('before_woocommerce_init', function () {
            if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
            }
        });
        // The classic checkout and the block checkout.
        add_action('woocommerce_checkout_create_order', [self::class, 'remember']);
        add_action('woocommerce_store_api_checkout_update_order_meta', [self::class, 'remember']);
        // Paid online, or accepted by the shop (cash on delivery).
        add_action('woocommerce_order_status_processing', [self::class, 'queue']);
        add_action('woocommerce_order_status_completed', [self::class, 'queue']);
        add_action('trackflow_send_order', [self::class, 'send'], 10, 2);
    }

    /** @return array{url:string, site_id:string, exclude:string, skip_staff:bool, purchases:bool} */
    public static function settings(): array
    {
        return array_merge(['url' => '', 'site_id' => '', 'exclude' => '', 'skip_staff' => true, 'purchases' => true], (array) get_option(self::OPTION, []));
    }

    private static function secret(): string
    {
        return (string) (defined('TRACKFLOW_SECRET_KEY') ? TRACKFLOW_SECRET_KEY : get_option(self::SECRET, ''));
    }

    // ---- Snippet

    public static function snippet(): void
    {
        $s = self::settings();
        if (! $s['url'] || ! $s['site_id'] || is_preview() || ($s['skip_staff'] && current_user_can('edit_posts')) || self::excluded((string) ($_SERVER['REQUEST_URI'] ?? '/'), $s['exclude'])) {
            return;
        }
        wp_enqueue_script('trackflow', $s['url'].'/tracker.js', [], null, ['strategy' => 'async', 'in_footer' => false]);
    }

    public static function tag(string $tag, string $handle): string
    {
        return $handle === 'trackflow' ? str_replace(' src=', ' data-site-id="'.esc_attr(self::settings()['site_id']).'" src=', $tag) : $tag;
    }

    /** One path per line. * stands for anything; a line without it matches that page only. */
    public static function excluded(string $uri, string $patterns): bool
    {
        $path = '/'.trim(rawurldecode((string) wp_parse_url($uri, PHP_URL_PATH)), '/');
        foreach (preg_split('/\R/', $patterns) as $pattern) {
            $pattern = trim($pattern);
            if ($pattern !== '' && preg_match('#^'.str_replace('\*', '.*', preg_quote('/'.trim(rawurldecode($pattern), '/'), '#')).'$#iu', $path)) {
                return true;
            }
        }

        return false;
    }

    // ---- WooCommerce purchases

    public static function remember(WC_Order $order): void
    {
        $s = self::settings();
        if (! $s['purchases'] || ! $s['url'] || ! self::secret()) {
            return;
        }
        $order->update_meta_data(self::META, self::visitor($_COOKIE));
    }

    /** @param array<string, mixed> $cookies @return array{consent: array<string, bool>, ids: array<string, string>} */
    public static function visitor(array $cookies): array
    {
        $read = fn (string $name) => isset($cookies[$name]) && is_string($cookies[$name]) ? mb_substr(sanitize_text_field(wp_unslash($cookies[$name])), 0, 500) : '';
        $json = fn (string $name) => isset($cookies[$name]) && is_string($cookies[$name]) ? (array) json_decode(wp_unslash($cookies[$name]), true) : [];

        $saved = $json('_tf_consent');
        $consent = array_filter(['marketing' => $saved['m'] ?? null, 'analytics' => $saved['a'] ?? null], 'is_bool');
        if (($consent['marketing'] ?? null) === false) {
            return ['consent' => $consent, 'ids' => []];
        }

        $visit = $json('_tf_attr');
        $clicks = array_map(fn ($v) => is_string($v) ? mb_substr(sanitize_text_field($v), 0, 500) : '', (array) ($visit['ids'] ?? []));
        $ids = [
            'fbp' => $read('_fbp'),
            'fbc' => $read('_fbc') ?: (! empty($clicks['fbclid']) && is_numeric($visit['t'] ?? null) ? 'fb.1.'.(int) $visit['t'].'.'.$clicks['fbclid'] : ''),
            'ttp' => $read('_ttp'),
            'ttclid' => ($clicks['ttclid'] ?? '') ?: $read('ttclid'),
            'gclid' => $clicks['gclid'] ?? '', 'gbraid' => $clicks['gbraid'] ?? '', 'wbraid' => $clicks['wbraid'] ?? '',
            'sc_click_id' => $clicks['ScCid'] ?? '',
            'sc_cookie1' => $read('_scid'),
        ];

        return ['consent' => $consent, 'ids' => array_filter($ids, fn ($v) => $v !== '')];
    }

    public static function queue(int $orderId): void
    {
        $order = wc_get_order($orderId);
        // Only orders placed on the website while this plugin was active, and each one once.
        if (! $order || ! is_array($order->get_meta(self::META)) || $order->get_meta(self::STATUS)) {
            return;
        }
        if (($order->get_meta(self::META)['consent']['marketing'] ?? null) === false) {
            $order->update_meta_data(self::STATUS, 'declined');
            $order->delete_meta_data(self::META);
            $order->save_meta_data();

            return;
        }
        $order->update_meta_data(self::STATUS, 'queued');
        $order->save_meta_data();
        // In the background, so TrackFlow can never slow the checkout down.
        as_enqueue_async_action('trackflow_send_order', [$orderId, 0], 'trackflow');
    }

    /** @return array<string, mixed> */
    public static function payload(WC_Order $order): array
    {
        $visitor = (array) $order->get_meta(self::META);
        $time = ($order->get_date_paid() ?? $order->get_date_created())?->getTimestamp() ?? time();
        $contents = [];
        foreach ($order->get_items() as $item) {
            // IDs only: a product's name can say something about the buyer.
            $contents[] = ['id' => (string) ($item->get_variation_id() ?: $item->get_product_id()), 'quantity' => (int) $item->get_quantity(), 'item_price' => (float) $order->get_item_total($item, true)];
        }

        return array_filter([
            'event_name' => 'Purchase',
            'event_id' => (string) $order->get_id(),
            'event_time' => $time > time() - 6 * DAY_IN_SECONDS && $time <= time() ? $time : time(),
            'event_source_url' => wc_get_checkout_url(),
            'action_source' => 'website',
            'user_data' => array_filter([
                'email' => $order->get_billing_email(), 'phone' => $order->get_billing_phone(),
                'first_name' => $order->get_billing_first_name(), 'last_name' => $order->get_billing_last_name(),
                'city' => $order->get_billing_city(), 'zip' => $order->get_billing_postcode(), 'country' => $order->get_billing_country(),
                'external_id' => $order->get_customer_id() ? (string) $order->get_customer_id() : '',
                'client_ip_address' => $order->get_customer_ip_address(), 'client_user_agent' => $order->get_customer_user_agent(),
            ] + ($visitor['ids'] ?? [])),
            'custom_data' => [
                'value' => (float) $order->get_total(), 'currency' => $order->get_currency(), 'order_id' => (string) $order->get_id(),
                'content_type' => 'product', 'content_ids' => array_column($contents, 'id'), 'contents' => $contents, 'num_items' => (int) $order->get_item_count(),
            ],
            'consent' => $visitor['consent'] ?? [],
        ]);
    }

    public static function send(int $orderId, int $attempt = 0): void
    {
        $order = wc_get_order($orderId);
        if (! $order || $order->get_meta(self::STATUS) !== 'queued') {
            return;
        }
        $response = self::request('POST', '/api/v1/events', self::payload($order));
        $status = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        $answer = is_wp_error($response) ? [] : (array) json_decode(wp_remote_retrieve_body($response), true);

        if ($status >= 200 && $status < 300) {
            // accepted, duplicate, or ignored with a reason
            self::finish($order, (string) ($answer['status'] ?? 'accepted'));
        } elseif (($status === 0 || $status === 429 || $status >= 500) && isset(self::RETRY[$attempt])) {
            as_schedule_single_action(time() + self::RETRY[$attempt], 'trackflow_send_order', [$orderId, $attempt + 1], 'trackflow');
        } else {
            self::finish($order, 'failed');
            wc_get_logger()->error("Order {$orderId} was not sent. ".($status ? "TrackFlow answered HTTP {$status}." : 'TrackFlow could not be reached.'), ['source' => 'trackflow']);
        }
    }

    private static function finish(WC_Order $order, string $status): void
    {
        $order->update_meta_data(self::STATUS, sanitize_key($status));
        $order->delete_meta_data(self::META);
        $order->save_meta_data();
    }

    /** @param array<string, mixed>|null $body @return array<string, mixed>|WP_Error */
    private static function request(string $method, string $path, ?array $body = null): array|WP_Error
    {
        return wp_remote_request(self::settings()['url'].$path, [
            'method' => $method, 'timeout' => 10, 'redirection' => 0,
            'headers' => ['Authorization' => 'Bearer '.self::secret(), 'Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'body' => $body === null ? null : wp_json_encode($body),
        ]);
    }

    // ---- Settings page

    /** @param mixed $input @return array<string, mixed> */
    public static function sanitize($input): array
    {
        $input = (array) $input;
        $old = self::settings();
        $url = untrailingslashit(esc_url_raw(trim((string) ($input['url'] ?? '')), ['https', 'http']));
        $local = in_array(wp_parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1'], true);
        if ($url && ! $local && ! str_starts_with($url, 'https://')) {
            add_settings_error(self::OPTION, 'url', __('The TrackFlow address must start with https://, because it receives your secret key.', 'trackflow'));
            $url = $old['url'];
        }
        $site = sanitize_text_field((string) ($input['site_id'] ?? ''));
        if ($site && ! wp_is_uuid($site)) {
            add_settings_error(self::OPTION, 'site_id', __('Copy the public ID from the website’s Keys tab in TrackFlow.', 'trackflow'));
            $site = $old['site_id'];
        }
        $secret = trim((string) ($input['secret'] ?? ''));
        if ($secret !== '') {
            update_option(self::SECRET, sanitize_text_field($secret), false);
        } elseif (! empty($input['forget_secret'])) {
            delete_option(self::SECRET);
        }

        return [
            'url' => $url, 'site_id' => $site,
            'exclude' => sanitize_textarea_field((string) ($input['exclude'] ?? '')),
            'skip_staff' => ! empty($input['skip_staff']), 'purchases' => ! empty($input['purchases']),
        ];
    }

    public static function check(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('', '', 403);
        }
        check_admin_referer('trackflow_check');
        $response = self::request('GET', '/api/v1/stats?from='.gmdate('Y-m-d').'&to='.gmdate('Y-m-d'));
        $status = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        wp_safe_redirect(add_query_arg(['page' => 'trackflow', 'trackflow_check' => $status], admin_url('options-general.php')));
        exit;
    }

    public static function page(): void
    {
        $s = self::settings();
        $name = fn (string $key) => self::OPTION."[{$key}]";
        $status = isset($_GET['trackflow_check']) ? (int) $_GET['trackflow_check'] : null;
        ?>
        <div class="wrap">
            <h1>TrackFlow</h1>
            <?php if ($status !== null) { ?>
                <div class="notice notice-<?php echo $status === 200 ? 'success' : 'error'; ?>"><p><?php echo esc_html(match (true) {
                    $status === 200 => __('Connected. The secret key works.', 'trackflow'),
                    $status === 0 => __('TrackFlow could not be reached. Check the address.', 'trackflow'),
                    in_array($status, [401, 403], true) => __('TrackFlow refused the secret key.', 'trackflow'),
                    /* translators: %d: HTTP status code */
                    default => sprintf(__('TrackFlow answered HTTP %d.', 'trackflow'), $status),
                }); ?></p></div>
            <?php } ?>
            <form method="post" action="options.php">
                <?php settings_fields('trackflow'); ?>
                <table class="form-table" role="presentation">
                    <tr><th scope="row"><label for="tf-url"><?php esc_html_e('TrackFlow address', 'trackflow'); ?></label></th><td><input id="tf-url" class="regular-text" type="url" name="<?php echo esc_attr($name('url')); ?>" value="<?php echo esc_attr($s['url']); ?>" placeholder="https://track.example.com"></td></tr>
                    <tr><th scope="row"><label for="tf-site"><?php esc_html_e('Public ID', 'trackflow'); ?></label></th><td><input id="tf-site" class="regular-text code" name="<?php echo esc_attr($name('site_id')); ?>" value="<?php echo esc_attr($s['site_id']); ?>"></td></tr>
                    <tr><th scope="row"><label for="tf-exclude"><?php esc_html_e('Pages without the snippet', 'trackflow'); ?></label></th><td><textarea id="tf-exclude" class="large-text code" rows="4" name="<?php echo esc_attr($name('exclude')); ?>"><?php echo esc_textarea($s['exclude']); ?></textarea><p class="description"><?php esc_html_e('One path per line, such as /my-account or /reports/*.', 'trackflow'); ?></p></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Staff', 'trackflow'); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr($name('skip_staff')); ?>" value="1" <?php checked($s['skip_staff']); ?>> <?php esc_html_e('Do not track people who can edit posts', 'trackflow'); ?></label></td></tr>
                    <tr><th scope="row"><?php esc_html_e('WooCommerce', 'trackflow'); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr($name('purchases')); ?>" value="1" <?php checked($s['purchases']); ?>> <?php esc_html_e('Send purchases from this server', 'trackflow'); ?></label><p class="description"><?php esc_html_e('Sent once, when the order becomes Processing or Completed. The order ID is the event ID. Do not also send Purchase from the browser with another ID.', 'trackflow'); ?></p></td></tr>
                    <tr><th scope="row"><label for="tf-secret"><?php esc_html_e('Secret key', 'trackflow'); ?></label></th><td>
                        <?php if (defined('TRACKFLOW_SECRET_KEY')) { ?>
                            <p><?php esc_html_e('Set in wp-config.php.', 'trackflow'); ?></p>
                        <?php } else { ?>
                            <input id="tf-secret" class="regular-text" type="password" autocomplete="new-password" name="<?php echo esc_attr($name('secret')); ?>" placeholder="<?php echo esc_attr(self::secret() ? __('Saved. Leave blank to keep it.', 'trackflow') : ''); ?>">
                            <?php if (self::secret()) { ?><p><label><input type="checkbox" name="<?php echo esc_attr($name('forget_secret')); ?>" value="1"> <?php esc_html_e('Delete the saved key', 'trackflow'); ?></label></p><?php } ?>
                            <p class="description"><?php esc_html_e('Only needed for purchases. Safer: define TRACKFLOW_SECRET_KEY in wp-config.php.', 'trackflow'); ?></p>
                        <?php } ?>
                    </td></tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <?php if ($s['url'] && self::secret()) { ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="trackflow_check"><?php wp_nonce_field('trackflow_check');
                submit_button(__('Check the connection', 'trackflow'), 'secondary', 'submit', false); ?></form>
            <?php } ?>
        </div>
        <?php
    }
}

TrackFlow_Plugin::boot();
