<?php
/**
 * Plugin Name: Design Cart Google Map
 * Description: Tworzenie i wyswietlanie map Google z wieloma lokalizacjami oraz nowoczesnym panelem administracyjnym.
 * Version: 1.0.0
 * Author: Design Cart
 * Text Domain: dc-gmap
 */

if (! defined('ABSPATH')) {
    exit;
}

final class DC_GMap_Plugin
{
    private const POST_TYPE = 'dc_gmap_map';
    private const NONCE_ACTION_SAVE = 'dc_gmap_save_map';
    private const NONCE_ACTION_DELETE = 'dc_gmap_delete_map';

    /**
     * @var array<int, array<string, mixed>>
     */
    private static array $pending_maps = [];
    private static string $frontend_api_key = '';
    private static bool $footer_hook_registered = false;

    public function __construct()
    {
        add_action('init', [$this, 'register_post_type']);
        add_action('admin_menu', [$this, 'register_admin_pages']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_post_dc_gmap_save_map', [$this, 'handle_save_map']);
        add_action('admin_post_dc_gmap_delete_map', [$this, 'handle_delete_map']);
        add_shortcode('dc_gmap', [$this, 'render_shortcode']);
    }

    public function register_post_type(): void
    {
        register_post_type(
            self::POST_TYPE,
            [
                'labels' => [
                    'name' => __('Maps', 'dc-gmap'),
                    'singular_name' => __('Map', 'dc-gmap'),
                ],
                'public' => false,
                'show_ui' => false,
                'supports' => ['title'],
            ]
        );
    }

    public function register_admin_pages(): void
    {
        add_menu_page(
            __('Google Maps', 'dc-gmap'),
            __('Google Maps', 'dc-gmap'),
            'manage_options',
            'dc-gmap',
            [$this, 'render_list_page'],
            'dashicons-location-alt',
            58
        );

        add_submenu_page(
            'dc-gmap',
            __('Lista map', 'dc-gmap'),
            __('Lista map', 'dc-gmap'),
            'manage_options',
            'dc-gmap',
            [$this, 'render_list_page']
        );

        add_submenu_page(
            'dc-gmap',
            __('Dodaj mape', 'dc-gmap'),
            __('Dodaj mape', 'dc-gmap'),
            'manage_options',
            'dc-gmap-edit',
            [$this, 'render_edit_page']
        );
    }

    public function enqueue_admin_assets(string $hook): void
    {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : '';
        if (! in_array($page, ['dc-gmap', 'dc-gmap-edit'], true)) {
            return;
        }

        wp_enqueue_style(
            'dc-gmap-admin',
            plugin_dir_url(__FILE__) . 'assets/admin.css',
            [],
            '1.0.0'
        );

        wp_enqueue_script(
            'dc-gmap-admin',
            plugin_dir_url(__FILE__) . 'assets/admin.js',
            ['jquery'],
            '1.0.0',
            true
        );

        wp_localize_script(
            'dc-gmap-admin',
            'dcGmapAdmin',
            [
                'mediaTitle' => __('Wybierz obrazek pineski', 'dc-gmap'),
                'mediaButton' => __('Uzyj obrazka', 'dc-gmap'),
                'removeLabel' => __('Usun lokalizacje', 'dc-gmap'),
                'confirmDelete' => __('Czy na pewno usunac mape?', 'dc-gmap'),
                'copiedNotice' => __('Shortcode skopiowany.', 'dc-gmap'),
            ]
        );

        wp_enqueue_media();
    }

    public function render_list_page(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Brak uprawnien.', 'dc-gmap'));
        }

        $maps = get_posts(
            [
                'post_type' => self::POST_TYPE,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'date',
                'order' => 'DESC',
            ]
        );
        ?>
        <div class="wrap dc-gmap-admin-wrap">
            <div class="dc-gmap-header">
                <h1><?php esc_html_e('Design Cart Google Map', 'dc-gmap'); ?></h1>
                <a class="button button-primary dc-gmap-add-btn" href="<?php echo esc_url(admin_url('admin.php?page=dc-gmap-edit')); ?>">
                    <?php esc_html_e('Dodaj mape', 'dc-gmap'); ?>
                </a>
            </div>

            <?php if (isset($_GET['dc_gmap_notice']) && $_GET['dc_gmap_notice'] === 'saved') : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Mapa zostala zapisana.', 'dc-gmap'); ?></p></div>
            <?php endif; ?>
            <?php if (isset($_GET['dc_gmap_notice']) && $_GET['dc_gmap_notice'] === 'deleted') : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Mapa zostala usunieta.', 'dc-gmap'); ?></p></div>
            <?php endif; ?>
            <div class="dc-gmap-table-card">
                <table class="wp-list-table widefat fixed striped dc-gmap-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Nazwa mapy', 'dc-gmap'); ?></th>
                            <th><?php esc_html_e('Shortcode', 'dc-gmap'); ?></th>
                            <th><?php esc_html_e('Data utworzenia', 'dc-gmap'); ?></th>
                            <th class="dc-gmap-actions-column"><?php esc_html_e('Akcje', 'dc-gmap'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($maps)) : ?>
                        <tr>
                            <td colspan="4"><?php esc_html_e('Brak map. Dodaj pierwsza mape.', 'dc-gmap'); ?></td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($maps as $map) : ?>
                            <?php
                            $edit_url = admin_url('admin.php?page=dc-gmap-edit&map_id=' . absint($map->ID));
                            $delete_url = wp_nonce_url(
                                admin_url('admin-post.php?action=dc_gmap_delete_map&map_id=' . absint($map->ID)),
                                self::NONCE_ACTION_DELETE . '_' . $map->ID
                            );
                            ?>
                            <tr>
                                <td><?php echo esc_html($map->post_title); ?></td>
                                <td><code>[dc_gmap id="<?php echo esc_attr((string) $map->ID); ?>"]</code></td>
                                <td><?php echo esc_html(get_the_date('Y-m-d H:i', $map)); ?></td>
                                <td class="dc-gmap-actions">
                                    <a class="button button-small dc-gmap-icon-btn" href="<?php echo esc_url($edit_url); ?>" title="<?php esc_attr_e('Edytuj', 'dc-gmap'); ?>">
                                        <span class="dashicons dashicons-edit"></span>
                                        <span class="screen-reader-text"><?php esc_html_e('Edytuj', 'dc-gmap'); ?></span>
                                    </a>
                                    <button type="button" class="button button-small dc-gmap-icon-btn dc-gmap-copy-shortcode" data-shortcode='[dc_gmap id="<?php echo esc_attr((string) $map->ID); ?>"]' title="<?php esc_attr_e('Kopiuj shortcode', 'dc-gmap'); ?>">
                                        <span class="dashicons dashicons-admin-page dc-gmap-copy-icon"></span>
                                        <span class="screen-reader-text"><?php esc_html_e('Kopiuj shortcode', 'dc-gmap'); ?></span>
                                    </button>
                                    <a class="button button-small dc-gmap-icon-btn dc-gmap-delete-btn" href="<?php echo esc_url($delete_url); ?>" title="<?php esc_attr_e('Usun', 'dc-gmap'); ?>">
                                        <span class="dashicons dashicons-trash"></span>
                                        <span class="screen-reader-text"><?php esc_html_e('Usun', 'dc-gmap'); ?></span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    public function render_edit_page(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Brak uprawnien.', 'dc-gmap'));
        }

        $map_id = isset($_GET['map_id']) ? absint($_GET['map_id']) : 0;
        $map_post = $map_id ? get_post($map_id) : null;
        $is_edit = $map_post instanceof WP_Post && $map_post->post_type === self::POST_TYPE;

        $map_title = $is_edit ? $map_post->post_title : '';
        $api_key = $is_edit ? (string) get_post_meta($map_id, '_dc_gmap_api_key', true) : '';
        $pin_image = $is_edit ? (string) get_post_meta($map_id, '_dc_gmap_pin_image', true) : '';
        $zoom = $is_edit ? (int) get_post_meta($map_id, '_dc_gmap_zoom', true) : 12;
        $style = $is_edit ? (string) get_post_meta($map_id, '_dc_gmap_style', true) : '';
        $locations = $is_edit ? $this->get_locations($map_id) : [];

        if (! is_array($locations) || empty($locations)) {
            $locations = [
                [
                    'name' => '',
                    'address' => '',
                    'lat' => '',
                    'lng' => '',
                ],
            ];
        }
        ?>
        <div class="wrap dc-gmap-admin-wrap">
            <h1><?php echo esc_html($is_edit ? __('Edytuj mape', 'dc-gmap') : __('Dodaj mape', 'dc-gmap')); ?></h1>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="dc-gmap-form">
                <?php wp_nonce_field(self::NONCE_ACTION_SAVE, 'dc_gmap_nonce'); ?>
                <input type="hidden" name="action" value="dc_gmap_save_map">
                <input type="hidden" name="map_id" value="<?php echo esc_attr((string) $map_id); ?>">

                <div class="dc-gmap-tabs">
                    <button type="button" class="dc-gmap-tab active" data-tab="dc-gmap-tab-general"><?php esc_html_e('Ogolne', 'dc-gmap'); ?></button>
                    <button type="button" class="dc-gmap-tab" data-tab="dc-gmap-tab-locations"><?php esc_html_e('Lokalizacje', 'dc-gmap'); ?></button>
                    <button type="button" class="dc-gmap-tab" data-tab="dc-gmap-tab-style"><?php esc_html_e('Styl', 'dc-gmap'); ?></button>
                </div>

                <div class="dc-gmap-tab-content active" id="dc-gmap-tab-general">
                    <table class="form-table" role="presentation">
                        <tbody>
                        <tr>
                            <th scope="row"><label for="dc_gmap_title"><?php esc_html_e('Nazwa mapy', 'dc-gmap'); ?></label></th>
                            <td><input name="dc_gmap_title" type="text" id="dc_gmap_title" class="regular-text" required value="<?php echo esc_attr($map_title); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dc_gmap_api_key"><?php esc_html_e('Google API Key', 'dc-gmap'); ?></label></th>
                            <td><input name="dc_gmap_api_key" type="text" id="dc_gmap_api_key" class="regular-text" value="<?php echo esc_attr($api_key); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dc_gmap_pin_image"><?php esc_html_e('Obrazek pineski', 'dc-gmap'); ?></label></th>
                            <td>
                                <input name="dc_gmap_pin_image" type="text" id="dc_gmap_pin_image" class="regular-text" value="<?php echo esc_attr($pin_image); ?>">
                                <button type="button" class="button dc-gmap-media-btn"><?php esc_html_e('Wybierz obrazek', 'dc-gmap'); ?></button>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dc_gmap_zoom"><?php esc_html_e('Domyslny zoom', 'dc-gmap'); ?></label></th>
                            <td><input name="dc_gmap_zoom" type="number" id="dc_gmap_zoom" min="1" max="20" value="<?php echo esc_attr((string) $zoom); ?>"></td>
                        </tr>
                        </tbody>
                    </table>
                </div>

                <div class="dc-gmap-tab-content" id="dc-gmap-tab-locations" hidden>
                    <div class="dc-gmap-locations-header">
                        <button type="button" class="button button-secondary" id="dc-gmap-add-location"><?php esc_html_e('Dodaj lokalizacje', 'dc-gmap'); ?></button>
                        <p class="description dc-gmap-latlng-tip">
                            <?php esc_html_e('Szerokosc i dlugosc geograficzna mozesz pobrac po adresie na stronie:', 'dc-gmap'); ?>
                            <a href="https://www.latlong.net/" target="_blank" rel="noopener noreferrer">latlong.net</a>
                        </p>
                    </div>

                    <div id="dc-gmap-location-rows">
                        <?php foreach ($locations as $index => $location) : ?>
                            <div class="dc-gmap-location-row">
                                <input type="text" name="dc_gmap_locations[<?php echo esc_attr((string) $index); ?>][name]" placeholder="<?php esc_attr_e('Nazwa lokalizacji', 'dc-gmap'); ?>" value="<?php echo esc_attr((string) ($location['name'] ?? '')); ?>">
                                <textarea name="dc_gmap_locations[<?php echo esc_attr((string) $index); ?>][address]" placeholder="<?php esc_attr_e('Adres', 'dc-gmap'); ?>" rows="2"><?php echo esc_textarea((string) ($location['address'] ?? '')); ?></textarea>
                                <input type="text" name="dc_gmap_locations[<?php echo esc_attr((string) $index); ?>][lat]" placeholder="<?php esc_attr_e('Szerokosc geograficzna', 'dc-gmap'); ?>" value="<?php echo esc_attr((string) ($location['lat'] ?? '')); ?>">
                                <input type="text" name="dc_gmap_locations[<?php echo esc_attr((string) $index); ?>][lng]" placeholder="<?php esc_attr_e('Dlugosc geograficzna', 'dc-gmap'); ?>" value="<?php echo esc_attr((string) ($location['lng'] ?? '')); ?>">
                                <button type="button" class="button-link-delete dc-gmap-remove-location" title="<?php esc_attr_e('Usun lokalizacje', 'dc-gmap'); ?>">
                                    <span class="dashicons dashicons-trash"></span>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="dc-gmap-tab-content" id="dc-gmap-tab-style" hidden>
                    <p>
                        <?php esc_html_e('Wklej JSON stylu mapy ze strony:', 'dc-gmap'); ?>
                        <a href="https://snazzymaps.com/" target="_blank" rel="noopener noreferrer">snazzymaps.com</a>
                    </p>
                    <textarea name="dc_gmap_style" rows="12" class="large-text code"><?php echo esc_textarea($style); ?></textarea>
                </div>

                <p class="submit">
                    <button type="submit" class="button button-primary"><?php esc_html_e('Zapisz mape', 'dc-gmap'); ?></button>
                </p>
            </form>
        </div>
        <?php
    }

    public function handle_save_map(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Brak uprawnien.', 'dc-gmap'));
        }

        check_admin_referer(self::NONCE_ACTION_SAVE, 'dc_gmap_nonce');

        $map_id = isset($_POST['map_id']) ? absint($_POST['map_id']) : 0;
        $title = isset($_POST['dc_gmap_title']) ? sanitize_text_field(wp_unslash((string) $_POST['dc_gmap_title'])) : '';
        $api_key = isset($_POST['dc_gmap_api_key']) ? sanitize_text_field(wp_unslash((string) $_POST['dc_gmap_api_key'])) : '';
        $pin_image = isset($_POST['dc_gmap_pin_image']) ? esc_url_raw(wp_unslash((string) $_POST['dc_gmap_pin_image'])) : '';
        $zoom = isset($_POST['dc_gmap_zoom']) ? (int) $_POST['dc_gmap_zoom'] : 12;
        $zoom = max(1, min(20, $zoom));
        $style = isset($_POST['dc_gmap_style']) ? wp_kses_post(wp_unslash((string) $_POST['dc_gmap_style'])) : '';

        $locations_input = isset($_POST['dc_gmap_locations']) && is_array($_POST['dc_gmap_locations']) ? $_POST['dc_gmap_locations'] : [];
        $locations = [];

        foreach ($locations_input as $location) {
            if (! is_array($location)) {
                continue;
            }

            $name = sanitize_text_field(wp_unslash((string) ($location['name'] ?? '')));
            $address = (string) wp_unslash((string) ($location['address'] ?? ''));
            $lat = sanitize_text_field(wp_unslash((string) ($location['lat'] ?? '')));
            $lng = sanitize_text_field(wp_unslash((string) ($location['lng'] ?? '')));

            if ($name === '' && $address === '' && $lat === '' && $lng === '') {
                continue;
            }

            $locations[] = [
                'name' => $name,
                'address' => $address,
                'lat' => $lat,
                'lng' => $lng,
            ];
        }

        if ($map_id > 0 && get_post_type($map_id) === self::POST_TYPE) {
            wp_update_post(
                [
                    'ID' => $map_id,
                    'post_title' => $title,
                ]
            );
        } else {
            $map_id = wp_insert_post(
                [
                    'post_type' => self::POST_TYPE,
                    'post_title' => $title,
                    'post_status' => 'publish',
                ]
            );
        }

        if (! is_wp_error($map_id) && $map_id > 0) {
            update_post_meta($map_id, '_dc_gmap_api_key', $api_key);
            update_post_meta($map_id, '_dc_gmap_pin_image', $pin_image);
            update_post_meta($map_id, '_dc_gmap_zoom', $zoom);
            update_post_meta($map_id, '_dc_gmap_style', $style);
            update_post_meta($map_id, '_dc_gmap_locations', $locations);
        }

        wp_safe_redirect(admin_url('admin.php?page=dc-gmap&dc_gmap_notice=saved'));
        exit;
    }

    public function handle_delete_map(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Brak uprawnien.', 'dc-gmap'));
        }

        $map_id = isset($_GET['map_id']) ? absint($_GET['map_id']) : 0;
        if ($map_id < 1 || get_post_type($map_id) !== self::POST_TYPE) {
            wp_safe_redirect(admin_url('admin.php?page=dc-gmap'));
            exit;
        }

        check_admin_referer(self::NONCE_ACTION_DELETE . '_' . $map_id);
        wp_delete_post($map_id, true);

        wp_safe_redirect(admin_url('admin.php?page=dc-gmap&dc_gmap_notice=deleted'));
        exit;
    }

    public function render_shortcode(array $atts): string
    {
        $atts = shortcode_atts(
            [
                'id' => 0,
                'height' => '420px',
            ],
            $atts,
            'dc_gmap'
        );

        $map_id = absint((string) $atts['id']);
        if ($map_id < 1 || get_post_type($map_id) !== self::POST_TYPE) {
            return '';
        }

        $api_key = (string) get_post_meta($map_id, '_dc_gmap_api_key', true);
        $pin_image = (string) get_post_meta($map_id, '_dc_gmap_pin_image', true);
        $zoom = (int) get_post_meta($map_id, '_dc_gmap_zoom', true);
        $zoom = $zoom > 0 ? $zoom : 12;
        $style = (string) get_post_meta($map_id, '_dc_gmap_style', true);
        $locations = $this->get_locations($map_id);

        if (self::$frontend_api_key === '' && $api_key !== '') {
            self::$frontend_api_key = $api_key;
        }

        wp_enqueue_style(
            'dc-gmap-frontend',
            plugin_dir_url(__FILE__) . 'assets/frontend.css',
            [],
            '1.0.0'
        );
        wp_enqueue_script(
            'dc-gmap-frontend',
            plugin_dir_url(__FILE__) . 'assets/frontend.js',
            [],
            '1.0.0',
            true
        );

        if ($api_key !== '' && ! wp_script_is('dc-gmap-google-maps', 'enqueued')) {
            wp_enqueue_script(
                'dc-gmap-google-maps',
                'https://maps.googleapis.com/maps/api/js?key=' . rawurlencode($api_key) . '&callback=dcGmapInitAll',
                [],
                null,
                true
            );
        }

        self::$pending_maps[] = [
            'mapId' => $map_id,
            'elementId' => 'dc-gmap-canvas-' . $map_id . '-' . wp_generate_uuid4(),
            'locations' => $locations,
            'pinImage' => $pin_image,
            'zoom' => $zoom,
            'style' => $style,
        ];

        if (! self::$footer_hook_registered) {
            add_action('wp_footer', [self::class, 'print_pending_map_configs'], 99);
            self::$footer_hook_registered = true;
        }

        $element_id = self::$pending_maps[array_key_last(self::$pending_maps)]['elementId'];
        $height = sanitize_text_field((string) $atts['height']);
        if ($height === '') {
            $height = '420px';
        }

        return '<div class="dc-gmap-map-wrap"><div id="' . esc_attr($element_id) . '" class="dc-gmap-canvas" style="height:' . esc_attr($height) . ';"></div></div>';
    }

    public static function print_pending_map_configs(): void
    {
        if (empty(self::$pending_maps)) {
            return;
        }

        foreach (self::$pending_maps as $map_config) {
            echo '<script>window.DCGMapFrontend=window.DCGMapFrontend||{register:function(){}};window.DCGMapFrontend.register(' . wp_json_encode($map_config) . ');</script>';
        }

        self::$pending_maps = [];
    }

    /**
     * @return array<int, array{name:string,address:string,lat:string,lng:string}>
     */
    private function get_locations(int $map_id): array
    {
        $raw = get_post_meta($map_id, '_dc_gmap_locations', true);
        $locations = [];

        if (is_array($raw)) {
            $locations = $raw;
        } elseif (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $locations = $decoded;
            }
        }

        if (! is_array($locations)) {
            return [];
        }

        $normalized = [];
        foreach ($locations as $location) {
            if (! is_array($location)) {
                continue;
            }
            $normalized[] = [
                'name' => (string) ($location['name'] ?? ''),
                'address' => (string) ($location['address'] ?? ''),
                'lat' => (string) ($location['lat'] ?? ''),
                'lng' => (string) ($location['lng'] ?? ''),
            ];
        }

        return $normalized;
    }
}

new DC_GMap_Plugin();
