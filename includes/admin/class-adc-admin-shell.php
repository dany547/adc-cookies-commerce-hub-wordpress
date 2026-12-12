<?php
/**
 * The one Adcelerum Commerce Hub admin page + tab router.
 *
 * Menu slug stays `adc-marketing` (admin.php?page=adc-marketing, screen id
 * toplevel_page_adc-marketing). Tabs are collected from the `adc_admin_tabs`
 * filter (array of class names implementing ADC_Admin_Tab_Interface).
 * Save: admin-post.php?action=adc_save_tab&tab=<slug>, nonce action
 * `adc_save_tab_<slug>` (field `_adc_nonce`), notices in a 60 s per-user
 * transient `adc_notices_{user_id}`.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin shell: menu, two-level tab navigation, save handler, assets.
 */
final class ADC_Admin_Shell implements ADC_Module_Interface
{
    /**
     * Admin menu / page slug (URL: admin.php?page=adc-marketing).
     */
    public const PAGE_SLUG = 'adc-marketing';

    /**
     * Notices transient time-to-live (seconds).
     */
    private const NOTICES_TTL = 60;

    /**
     * Known tab classes (chunks create them; class_exists keeps C1 safe alone).
     *
     * @var string[]
     */
    private const DEFAULT_TABS = array(
        // Landing tab: operational statistics only (added by the analytics chunk).
        'ADC_Admin_Tab_Dashboard',
        // Read-only index of every settings area (state + link per tab).
        'ADC_Admin_Tab_Settings',
        'ADC_Admin_Tab_Banner',
        'ADC_Admin_Tab_Cookies',
        // Unified Google Tag Manager tab (web container + optional server).
        'ADC_Admin_Tab_Gtm',
        'ADC_Admin_Tab_Events',
        'ADC_Admin_Tab_Custom_Events',
        'ADC_Admin_Tab_Meta',
        'ADC_Admin_Tab_Ga4',
        // 'ADC_Admin_Tab_Sgtm' merged into ADC_Admin_Tab_Gtm; the class stays
        // booted as a legacy delegate (test-button wiring + delegation).
        'ADC_Admin_Tab_Tiktok',
        // Read-only overview matrix of the integrations (Meta / GA4 / TikTok).
        'ADC_Admin_Tab_Platforms',
        'ADC_Admin_Tab_Matching',
        'ADC_Admin_Tab_Marketing',
        // Catalog module: feed tab (WooCommerce gate; feed engine comes in later stages).
        'ADC_Admin_Tab_Feeds',
        'ADC_Admin_Tab_Logs',
        // Read-only tracking/consent conflict report (manual rescan action).
        'ADC_Admin_Tab_Conflicts',
    );

    /**
     * Two-level navigation: nav order => tab slugs owned by the group.
     *
     * Grouping is by slug (the ADC_Admin_Tab_Interface::group() value is kept for
     * backwards compatibility only, it no longer drives the nav). A slug that is
     * not listed here — or a tab class that has not been built yet — is skipped or
     * collected in the "Altele" group, so the nav never renders an empty pill.
     *
     * @var array<string, string[]>
     */
    private const NAV_GROUPS = array(
        'dashboard'    => array('dashboard', 'settings'),
        'consent'      => array('banner', 'cookies', 'marketing'),
        'measurement'  => array('analytics', 'events', 'custom-events', 'matching'),
        // GTM travels with the platforms it configures: grouping follows
        // operator intent (which destination is set up), not implementation.
        'integrations' => array('platforms', 'gtm', 'meta', 'ga4', 'tiktok'),
        'catalog'      => array('feeds'),
        'offers'       => array('offers'),
        'logs'         => array('logs', 'conflicts'),
    );

    /**
     * Catch-all group for tabs that no NAV_GROUPS entry claims.
     */
    private const OTHERS_KEY = 'others';

    /**
     * Tabs that render a "Testează conexiunea" button and therefore need the
     * shared assets/js/admin-integration-test.js handler. `gtm` hosts the legacy
     * sGTM test button; `sgtm` is kept for filter-registered installations.
     */
    private const INTEGRATION_TABS = array('meta', 'ga4', 'tiktok', 'gtm', 'sgtm');

    /**
     * In-page navigation (DESIGN-v3 §4): canonical top tab => existing tab slugs
     * shown as its subtabs, in display order.
     *
     * The WP left menu keeps following NAV_GROUPS (tests/admin-menu-test.php);
     * this map only drives the tab row inside the page. Slugs and deep links
     * (admin.php?page=adc-marketing&tab=<slug>) are unchanged: a top tab links
     * to its first available slug. A slug claimed by no entry (third-party tab
     * from the `adc_admin_tabs` filter) lands in the "Altele" top tab; a
     * canonical tab with no available slug is not rendered (no empty tab).
     * "Componente" (dev gallery) is added here once it exists.
     *
     * @var array<string, string[]>
     */
    public const CANONICAL_TABS = array(
        'overview' => array('dashboard'),
        'consent'  => array('marketing'),
        'cookies'  => array('banner'),
        'tracking' => array('events', 'custom-events', 'platforms', 'gtm', 'meta', 'ga4', 'tiktok', 'matching'),
        'feeds'    => array('feeds'),
        'offers'   => array('offers'),
        'reports'  => array('analytics'),
        'tools'    => array('cookies', 'conflicts', 'logs'),
        'settings' => array('settings'),
    );

    /**
     * Per-admin theme preference (user_meta), values in THEMES.
     */
    public const THEME_META_KEY = 'adc_hub_admin_theme';

    /**
     * Nonce action shared by the admin-post (no-JS) and AJAX theme save.
     */
    public const THEME_NONCE = 'adc_hub_set_theme';

    /**
     * Allowed admin themes; the first one is the default.
     *
     * @var string[]
     */
    private const THEMES = array('light', 'dark');

    /**
     * Cached tab instances (slug => instance).
     *
     * @var array<string, ADC_Admin_Tab_Interface>|null
     */
    private static ?array $tabs = null;

    /**
     * Boot the module.
     */
    public static function boot(): void
    {
        add_action('admin_menu', array(self::class, 'register_menu'), 5);
        add_filter('parent_file', array(self::class, 'highlight_parent'));
        add_filter('submenu_file', array(self::class, 'highlight_submenu'));
        add_action('admin_head', array(self::class, 'render_menu_icon_styles'));
        add_action('admin_post_adc_save_tab', array(self::class, 'handle_save'));
        // Light/Dark theme toggle: AJAX (instant) + admin-post fallback without JS.
        add_action('admin_post_adc_hub_set_theme', array(self::class, 'handle_theme_save'));
        add_action('wp_ajax_adc_hub_set_theme', array(self::class, 'handle_theme_save'));
        add_action('admin_enqueue_scripts', array(self::class, 'enqueue_assets'));
        add_action('in_footer', array(self::class, 'render_help_modal'), 99);
        // Plugins → Installed Plugins: "Setări" + "Pro Support" in the plugin row.
        add_filter('plugin_action_links_' . self::plugin_basename(), array(self::class, 'plugin_action_links'));
        add_filter('admin_footer_text', array(self::class, 'footer_text'));
        add_filter('update_footer', array(self::class, 'footer_version'), 99);
        ADC_Admin_Promo::boot();
    }

    /**
     * Print the single shared help <dialog> in the admin footer (every tab's
     * info-icon buttons target it; assets/js/admin-help.js fills its content).
     */
    public static function render_help_modal(): void
    {
        if (!is_admin() || !current_user_can('manage_options')) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (null === $screen || 'toplevel_page_' . self::PAGE_SLUG !== $screen->id) {
            return;
        }

        ADC_Admin_Help::render_shared_dialog();
    }

    /**
     * True when the current admin screen is the plugin page.
     */
    private static function is_plugin_screen(): bool
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        return null !== $screen && 'toplevel_page_' . self::PAGE_SLUG === $screen->id;
    }

    /**
     * Replace "Thank you for creating with WordPress" with a discreet plugin
     * line, on the plugin page only.
     *
     * @param mixed $text Core footer text.
     * @return mixed
     */
    public static function footer_text(mixed $text): mixed
    {
        return self::is_plugin_screen() ? esc_html(self::plugin_title()) : $text;
    }

    /**
     * Hide the WordPress version in the footer, on the plugin page only.
     *
     * @param mixed $text Core footer version text.
     * @return mixed
     */
    public static function footer_version(mixed $text): mixed
    {
        return self::is_plugin_screen() ? '' : $text;
    }

    /**
     * Register the top-level menu (below WooCommerce, cap manage_options) and
     * one submenu per navigation group.
     *
     * The first submenu reuses the page slug, so WordPress does not add its
     * automatic duplicate entry and get_admin_page_title() returns the plugin
     * name on every tab. The other submenus are plain links to the first tab of
     * their group (admin.php?page=adc-marketing&tab=<slug>, no callback, so no
     * extra page is registered); highlight_submenu() marks the right one.
     *
     * The icon is the plugin SVG (assets/svg/icon.svg); render_menu_icon_styles()
     * gives it the box WordPress only computes for dashicon fonts.
     */
    public static function register_menu(): void
    {
        $title = self::plugin_title();

        add_menu_page(
            $title,
            $title,
            'manage_options',
            self::PAGE_SLUG,
            array(self::class, 'render_page'),
            self::asset_url('svg/icon.svg'),
            56
        );

        foreach (self::menu_entries() as $entry) {
            add_submenu_page(
                self::PAGE_SLUG,
                $title,
                $entry['label'],
                'manage_options',
                $entry['slug'],
                self::PAGE_SLUG === $entry['slug'] ? array(self::class, 'render_page') : ''
            );
        }
    }

    /**
     * Plugin display name used in the WP menu, the page title and the header.
     *
     * @return string
     */
    public static function plugin_title(): string
    {
        return __('Adcelerum Commerce Hub', 'adc-marketing');
    }

    /**
     * Every navigation group with its Romanian label and tab slugs, in nav order.
     *
     * Used by the read-only Setări index so the two lists can never drift.
     *
     * @return array<string, array{label: string, tabs: string[]}>
     */
    public static function nav_groups(): array
    {
        $out = array();

        foreach (self::navigation(self::tabs()) as $key => $group) {
            $out[(string) $key] = array(
                'label' => self::group_label((string) $key),
                'tabs'  => array_map(
                    static fn (ADC_Admin_Tab_Interface $tab): string => $tab->slug(),
                    $group['tabs']
                ),
            );
        }

        return $out;
    }

    /**
     * Left-menu submenu entries, one per navigation group, in nav order.
     *
     * The group that owns the landing tab (the first one) links to the page slug
     * itself; every other group links to its first available tab.
     *
     * @return array<int, array{key: string, label: string, slug: string, tabs: string[]}>
     */
    public static function menu_entries(): array
    {
        $entries = array();
        $first   = true;

        foreach (self::navigation(self::tabs()) as $key => $group) {
            $slugs = array_map(
                static fn (ADC_Admin_Tab_Interface $tab): string => $tab->slug(),
                $group['tabs']
            );

            $entries[] = array(
                'key'   => (string) $key,
                'label' => self::group_label((string) $key),
                'slug'  => $first ? self::PAGE_SLUG : self::submenu_slug($slugs[0]),
                'tabs'  => $slugs,
            );
            $first = false;
        }

        return $entries;
    }

    /**
     * Submenu slug (= link) for a group whose first tab is $tab_slug.
     *
     * @param string $tab_slug First tab of the group.
     * @return string
     */
    private static function submenu_slug(string $tab_slug): string
    {
        return 'admin.php?page=' . self::PAGE_SLUG . '&tab=' . $tab_slug;
    }

    /**
     * Keep the plugin menu open on every tab (`parent_file` filter).
     *
     * @param mixed $parent_file Current parent file.
     * @return mixed
     */
    public static function highlight_parent($parent_file)
    {
        return self::is_plugin_page() ? self::PAGE_SLUG : $parent_file;
    }

    /**
     * Mark the submenu of the open tab's group as current (`submenu_file` filter).
     *
     * @param mixed $submenu_file Current submenu file.
     * @return mixed
     */
    public static function highlight_submenu($submenu_file)
    {
        if (!self::is_plugin_page()) {
            return $submenu_file;
        }

        return self::submenu_for_tab(self::requested_tab(self::tabs()));
    }

    /**
     * Submenu slug that owns one tab (falls back to the page slug).
     *
     * @param string $tab_slug Tab slug.
     * @return string
     */
    public static function submenu_for_tab(string $tab_slug): string
    {
        foreach (self::menu_entries() as $entry) {
            if (in_array($tab_slug, $entry['tabs'], true)) {
                return $entry['slug'];
            }
        }

        return self::PAGE_SLUG;
    }

    /**
     * Whether the current admin request is the plugin page.
     *
     * @return bool
     */
    private static function is_plugin_page(): bool
    {
        global $plugin_page;

        return is_string($plugin_page) && self::PAGE_SLUG === $plugin_page;
    }

    /**
     * Size the SVG menu icon on every admin screen (static CSS, no interpolation).
     *
     * It cannot live in admin-shell.css because that stylesheet is enqueued on the
     * plugin page only, while the admin menu is rendered on every screen.
     */
    public static function render_menu_icon_styles(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $selector = '#toplevel_page_' . self::PAGE_SLUG . ' .wp-menu-image';
        $css      = $selector . '{float:left;width:36px;height:34px;margin:0;text-align:center;display:flex;align-items:center;justify-content:center;}'
            . $selector . ' img{width:20px;height:auto;padding:0;}';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from class constants, no dynamic data.
        echo '<style id="adc-admin-menu-icon">' . $css . '</style>';
    }

    /**
     * Render the whole admin page (DESIGN-v3 §4):
     * topbar → canonical tab row → H1 + intro → subtabs → tab content.
     *
     * `.adc-hub` carries the v3 tokens and `data-theme`; `.adc-admin-shell`
     * stays on the same root for the legacy admin-*.css. A tab that has not
     * been migrated yet renders inside `.adc-hub-legacy`, which restores the
     * legacy tokens (admin-shell.css), so old bodies keep working in both
     * themes. A migrated tab opts in with a duck-typed `uses_hub_ui(): bool`.
     */
    public static function render_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Nu aveți permisiunea necesară.', 'adc-marketing'), '', array('response' => 403));
        }

        $tabs    = self::tabs();
        $slug    = self::requested_tab($tabs);
        $tab     = $tabs[$slug] ?? null;
        $notices = self::pull_notices();
        $nav     = self::canonical_navigation($tabs);
        $active  = self::canonical_key_for($nav, $slug);
        $zone    = null !== $tab && self::uses_hub_ui($tab) ? 'adc-hub-content' : 'adc-hub-legacy';

        ?>
        <div class="wrap adc-admin-shell adc-hub" data-theme="<?php echo esc_attr(self::admin_theme()); ?>" lang="ro-RO">
            <div class="adc-hub__frame">
                <?php self::render_topbar(); ?>

                <?php if (!empty($nav)) : ?>
                    <?php self::render_top_tabs($nav, $active); ?>
                <?php endif; ?>

                <?php if (null !== $tab) : ?>
                    <?php self::render_hub_head($tab); ?>
                    <?php if ('' !== $active && count($nav[$active]['tabs']) > 1) : ?>
                        <?php self::render_subtabs($nav[$active], $slug); ?>
                    <?php endif; ?>
                    <?php if (interface_exists('ADC_Admin_Tab_Subnav_Interface') && $tab instanceof ADC_Admin_Tab_Subnav_Interface) : ?>
                        <?php $tab->render_subnav(); ?>
                    <?php endif; ?>
                <?php else : ?>
                    <div class="adc-hub-head">
                        <div class="adc-hub-head__text">
                            <h1 class="adc-hub-head__title"><?php echo esc_html(self::plugin_title()); ?></h1>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="<?php echo esc_attr($zone); ?>">
                    <div class="adc-admin-shell-inner">
                        <?php // WordPress moves admin notices right after this marker. ?>
                        <hr class="wp-header-end">
                        <?php ADC_Admin_Promo::render(); ?>

                        <?php if (empty($tabs)) : ?>
                            <div class="notice notice-info"><p>
                                <?php esc_html_e('Niciun tab de administrare nu este disponibil momentan.', 'adc-marketing'); ?>
                            </p></div>
                        <?php endif; ?>

                        <?php foreach ($notices as $notice) : ?>
                            <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible">
                                <p><?php echo wp_kses_post($notice['message']); ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if (null !== $tab) : ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="adc_save_tab" />
                            <input type="hidden" name="tab" value="<?php echo esc_attr($tab->slug()); ?>" />
                            <?php wp_nonce_field('adc_save_tab_' . $tab->slug(), '_adc_nonce'); ?>

                            <div class="adc-admin-shell-inner">
                                <div class="adc-admin-tab-content">
                                    <?php $tab->render(); ?>
                                </div>
                            </div>

                            <?php
                            // Read-only tabs opt out with shows_save_button() (the Dashboard has no settings).
                            if (self::shows_save_button($tab)) {
                                ?>
                                <div class="adc-admin-save-bar">
                                    <?php submit_button(__('Salvează setările', 'adc-marketing')); ?>
                                </div>
                                <?php
                            }
                            ?>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Topbar: real logo (navy text in Light, white in Dark — two static files,
     * never a CSS filter), Luminos/Întunecat segmented control and the plugin
     * version read from ADC_MARKETING_VERSION.
     *
     * The toggle is a real form (admin-post, works without JS); admin-shell.js
     * switches `data-theme` instantly and saves through admin-ajax instead.
     */
    private static function render_topbar(): void
    {
        $version = defined('ADC_MARKETING_VERSION') ? (string) ADC_MARKETING_VERSION : '';
        $theme   = self::admin_theme();
        $title   = self::plugin_title();
        $options = array(
            'light' => __('Luminos', 'adc-marketing'),
            'dark'  => __('Întunecat', 'adc-marketing'),
        );
        ?>
        <header class="adc-topbar">
            <div class="adc-topbar__brand">
                <img class="adc-topbar__logo adc-topbar__logo--light"
                     src="<?php echo esc_url(self::asset_url('svg/adcelerum-commerce-hub-dark.svg')); ?>"
                     alt="<?php echo esc_attr($title); ?>" width="131" height="32">
                <img class="adc-topbar__logo adc-topbar__logo--dark"
                     src="<?php echo esc_url(self::asset_url('svg/adcelerum-commerce-hub-white.svg')); ?>"
                     alt="<?php echo esc_attr($title); ?>" width="131" height="32">
            </div>

            <div class="adc-topbar__tools">
                <form class="adc-hub-theme" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                      data-adc-theme-form data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>">
                    <input type="hidden" name="action" value="adc_hub_set_theme" />
                    <?php wp_nonce_field(self::THEME_NONCE, '_adc_theme_nonce'); ?>
                    <div class="adc-segmented" role="group" aria-label="<?php esc_attr_e('Temă interfață', 'adc-marketing'); ?>">
                        <?php foreach ($options as $value => $label) : ?>
                            <button type="submit" name="theme" value="<?php echo esc_attr($value); ?>"
                                    class="adc-segmented__option"
                                    aria-pressed="<?php echo $value === $theme ? 'true' : 'false'; ?>"><?php echo esc_html($label); ?></button>
                        <?php endforeach; ?>
                    </div>
                    <p class="adc-topbar__status" role="status" aria-live="polite" data-adc-theme-status></p>
                </form>

                <?php if ('' !== $version) : ?>
                    <p class="adc-topbar__meta"><?php
                        /* translators: %s: installed plugin version, e.g. 2.7.1. */
                        echo esc_html(sprintf(__('Versiunea %s', 'adc-marketing'), $version));
                    ?></p>
                <?php endif; ?>
            </div>
        </header>
        <?php
    }

    /**
     * Page head: the single visible H1 (tab label), optional state label and
     * the one-sentence intro from page_intro().
     *
     * @param ADC_Admin_Tab_Interface $tab Current tab.
     */
    private static function render_hub_head(ADC_Admin_Tab_Interface $tab): void
    {
        $status = method_exists($tab, 'page_status') ? $tab->page_status() : null;
        $labels = method_exists($tab, 'page_status_labels') ? (array) $tab->page_status_labels() : array();
        $intro  = self::page_intro($tab->slug());
        ?>
        <div class="adc-hub-head">
            <div class="adc-hub-head__text">
                <div class="adc-hub-head__titlerow">
                    <h1 class="adc-hub-head__title"><?php echo esc_html($tab->label()); ?></h1>
                    <?php if (is_bool($status)) : ?>
                        <span class="adc-state adc-state--<?php echo $status ? 'on' : 'off'; ?>"><?php
                            echo esc_html($status
                                ? (string) ($labels[0] ?? __('Activ', 'adc-marketing'))
                                : (string) ($labels[1] ?? __('Inactiv', 'adc-marketing')));
                        ?></span>
                    <?php endif; ?>
                </div>
                <?php if ('' !== $intro) : ?>
                    <p class="adc-hub-head__intro"><?php echo esc_html($intro); ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Canonical top tab row. Plain links + aria-current (no tablist role: there
     * is no arrow-key behaviour, DESIGN-v3 §10).
     *
     * @param array<string, array{tabs: ADC_Admin_Tab_Interface[]}> $nav    Canonical navigation.
     * @param string                                                 $active Active canonical key.
     */
    private static function render_top_tabs(array $nav, string $active): void
    {
        ?>
        <nav class="adc-tabs" aria-label="<?php
        /* translators: %s: plugin name. */
        echo esc_attr(sprintf(__('Navigare %s', 'adc-marketing'), self::plugin_title()));
        ?>">
            <ul class="adc-tabs__list" role="list">
                <?php foreach ($nav as $key => $group) : ?>
                    <li class="adc-tabs__item">
                        <a class="adc-tabs__link" href="<?php echo esc_url(self::tab_url($group['tabs'][0]->slug())); ?>"
                           <?php echo $key === $active ? 'aria-current="page"' : ''; ?>><?php echo esc_html(self::canonical_label((string) $key)); ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <?php
    }

    /**
     * Subtabs of the active canonical tab (existing tab slugs, unchanged URLs).
     *
     * @param array{tabs: ADC_Admin_Tab_Interface[]} $group      Active canonical group.
     * @param string                                  $activeSlug Open tab slug.
     */
    private static function render_subtabs(array $group, string $activeSlug): void
    {
        ?>
        <nav class="adc-tabs adc-tabs--sub" aria-label="<?php esc_attr_e('Secțiuni', 'adc-marketing'); ?>">
            <ul class="adc-tabs__list" role="list">
                <?php foreach ($group['tabs'] as $sub) : ?>
                    <li class="adc-tabs__item">
                        <a class="adc-tabs__link" href="<?php echo esc_url(self::tab_url($sub->slug())); ?>"
                           <?php echo $sub->slug() === $activeSlug ? 'aria-current="page"' : ''; ?>><?php echo esc_html($sub->label()); ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <?php
    }

    /**
     * Group the available tabs by CANONICAL_TABS (unclaimed slugs → "others").
     *
     * @param array<string, ADC_Admin_Tab_Interface> $tabs All tabs (already ordered).
     * @return array<string, array{tabs: ADC_Admin_Tab_Interface[]}>
     */
    public static function canonical_navigation(array $tabs): array
    {
        $groups = array();
        $placed = array();

        foreach (self::CANONICAL_TABS as $key => $slugs) {
            $items = array();
            foreach ($slugs as $slug) {
                if (isset($tabs[$slug]) && !isset($placed[$slug])) {
                    $items[]       = $tabs[$slug];
                    $placed[$slug] = true;
                }
            }
            if (!empty($items)) {
                $groups[$key] = array('tabs' => $items);
            }
        }

        $others = array_values(array_filter(
            $tabs,
            static fn (ADC_Admin_Tab_Interface $tab): bool => !isset($placed[$tab->slug()])
        ));
        if (!empty($others)) {
            $groups[self::OTHERS_KEY] = array('tabs' => $others);
        }

        return $groups;
    }

    /**
     * Canonical key that owns one tab slug ('' when none).
     *
     * @param array<string, array{tabs: ADC_Admin_Tab_Interface[]}> $nav  Canonical navigation.
     * @param string                                                 $slug Tab slug.
     * @return string
     */
    private static function canonical_key_for(array $nav, string $slug): string
    {
        foreach ($nav as $key => $group) {
            foreach ($group['tabs'] as $tab) {
                if ($tab->slug() === $slug) {
                    return (string) $key;
                }
            }
        }

        return '';
    }

    /**
     * Romanian label of a canonical top tab (literals keep the extractor working).
     *
     * @param string $key CANONICAL_TABS key.
     * @return string
     */
    public static function canonical_label(string $key): string
    {
        return match ($key) {
            'overview' => __('Prezentare', 'adc-marketing'),
            'consent'  => __('Consimțământ', 'adc-marketing'),
            'cookies'  => __('Cookies', 'adc-marketing'),
            'tracking' => __('Tracking', 'adc-marketing'),
            'feeds'    => __('Feeduri', 'adc-marketing'),
            'offers'   => __('Oferte', 'adc-marketing'),
            'reports'  => __('Rapoarte', 'adc-marketing'),
            'tools'    => __('Instrumente', 'adc-marketing'),
            'settings' => __('Setări', 'adc-marketing'),
            default    => __('Altele', 'adc-marketing'),
        };
    }

    /**
     * Whether a tab renders with the v3 components (opt-in, duck-typed).
     *
     * @param ADC_Admin_Tab_Interface $tab Tab.
     * @return bool
     */
    private static function uses_hub_ui(ADC_Admin_Tab_Interface $tab): bool
    {
        return method_exists($tab, 'uses_hub_ui') && true === $tab->uses_hub_ui();
    }

    /**
     * Current admin's theme ('light' default, 'dark').
     *
     * @return string
     */
    public static function admin_theme(): string
    {
        $value = get_user_meta(get_current_user_id(), self::THEME_META_KEY, true);

        return is_string($value) && in_array($value, self::THEMES, true) ? $value : self::THEMES[0];
    }

    /**
     * Persist the admin theme (admin-post fallback and wp_ajax handler).
     *
     * Capability + nonce checked; only the theme value is stored (user_meta,
     * per admin). AJAX answers JSON; the no-JS form redirects back.
     */
    public static function handle_theme_save(): void
    {
        $ajax = function_exists('wp_doing_ajax') && wp_doing_ajax();

        if (!current_user_can('manage_options')) {
            self::theme_error($ajax, __('Nu aveți permisiunea necesară.', 'adc-marketing'), 403);
            return;
        }

        $post  = isset($_POST) && is_array($_POST) ? wp_unslash($_POST) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
        $nonce = isset($post['_adc_theme_nonce']) && is_string($post['_adc_theme_nonce']) ? sanitize_text_field($post['_adc_theme_nonce']) : '';
        if (!wp_verify_nonce($nonce, self::THEME_NONCE)) {
            self::theme_error($ajax, __('Securitatea formularului nu a putut fi verificată. Reîncărcați pagina și încercați din nou.', 'adc-marketing'), 403);
            return;
        }

        $theme = isset($post['theme']) && is_string($post['theme']) ? sanitize_key($post['theme']) : '';
        if (!in_array($theme, self::THEMES, true)) {
            self::theme_error($ajax, __('Tema aleasă nu este validă.', 'adc-marketing'), 400);
            return;
        }

        update_user_meta(get_current_user_id(), self::THEME_META_KEY, $theme);

        if ($ajax) {
            wp_send_json_success(array('theme' => $theme));
            return;
        }

        $back = wp_get_referer();
        wp_safe_redirect(is_string($back) && '' !== $back ? $back : admin_url('admin.php?page=' . self::PAGE_SLUG));
        exit;
    }

    /**
     * Theme save failure: JSON for AJAX, wp_die() otherwise.
     *
     * @param bool   $ajax    AJAX request.
     * @param string $message Romanian message.
     * @param int    $status  HTTP status.
     */
    private static function theme_error(bool $ajax, string $message, int $status): void
    {
        if ($ajax) {
            wp_send_json_error(array('message' => $message), $status);
            return;
        }

        wp_die(esc_html($message), '', array('response' => $status));
    }

    /**
     * Save handler for every tab (admin-post.php?action=adc_save_tab).
     */
    public static function handle_save(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Nu aveți permisiunea necesară.', 'adc-marketing'), '', array('response' => 403));
        }

        $post = isset($_POST) && is_array($_POST) ? wp_unslash($_POST) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $slug = isset($post['tab']) ? sanitize_key((string) $post['tab']) : '';

        $nonce = isset($post['_adc_nonce']) ? sanitize_text_field((string) $post['_adc_nonce']) : '';
        if ('' === $slug || !wp_verify_nonce($nonce, 'adc_save_tab_' . $slug)) {
            wp_die(esc_html__('Securitatea formularului nu a putut fi verificată. Reîncărcați pagina și încercați din nou.', 'adc-marketing'), '', array('response' => 403));
        }

        $tabs = self::tabs();
        if (!isset($tabs[$slug])) {
            wp_die(esc_html__('Tab necunoscut.', 'adc-marketing'), '', array('response' => 400));
        }

        $notices = $tabs[$slug]->save($post);
        if (!is_array($notices)) {
            $notices = array();
        }

        self::store_notices($notices);

        // Optional local view of the tab (e.g. Offers): preserve it after a save.
        $view = isset($post['_adc_view']) ? sanitize_key((string) $post['_adc_view']) : '';
        $target = array(
            'page' => self::PAGE_SLUG,
            'tab'  => $slug,
        );
        if ('' !== $view) {
            $target['view'] = $view;
        }

        wp_safe_redirect(add_query_arg(
            $target,
            admin_url('admin.php')
        ));
        exit;
    }

    /**
     * Enqueue shell assets on the plugin page only.
     *
     * @param string $hook_suffix Current admin page hook.
     */
    public static function enqueue_assets(string $hook_suffix): void
    {
        if ('toplevel_page_' . self::PAGE_SLUG !== $hook_suffix || !current_user_can('manage_options')) {
            return;
        }

        $version = defined('ADC_MARKETING_VERSION') ? (string) ADC_MARKETING_VERSION : null;

        // Tab-scoped assets: the tab-level stylesheets below are loaded only on
        // the tab that renders them, so every other tab downloads the global
        // shell only.
        $current_tab = self::requested_tab(self::tabs());

        wp_enqueue_style(
            'adc-admin-shell',
            self::asset_url('css/admin-shell.css'),
            array(),
            self::asset_version('css/admin-shell.css', $version)
        );

        // DESIGN-v3 tokens + components, scoped to the .adc-hub root. Loaded after
        // admin-shell.css so the v3 values win on the root while .adc-hub-legacy
        // restores the legacy ones for tab bodies not migrated yet.
        wp_enqueue_style(
            'adc-hub-tokens',
            self::asset_url('css/adc-hub-tokens.css'),
            array('adc-admin-shell'),
            self::asset_version('css/adc-hub-tokens.css', $version)
        );
        wp_enqueue_style(
            'adc-hub-components',
            self::asset_url('css/adc-hub-components.css'),
            array('adc-hub-tokens'),
            self::asset_version('css/adc-hub-components.css', $version)
        );

        // Info-icon + modal help component (ADC_Admin_Help) — all tabs depend on it.
        wp_enqueue_style(
            'adc-admin-help',
            self::asset_url('css/admin-help.css'),
            array('adc-admin-shell'),
            self::asset_version('css/admin-help.css', $version)
        );

        // Unified GTM tab (3-step schema + two settings cards). The Platforms
        // matrix has its own stylesheet and does not reuse these rules.
        if ('gtm' === $current_tab) {
            wp_enqueue_style(
                'adc-admin-gtm',
                self::asset_url('css/admin-gtm.css'),
                array('adc-admin-shell'),
                self::asset_version('css/admin-gtm.css', $version)
            );
        }

        // Platforms overview matrix (read-only).
        if ('platforms' === $current_tab) {
            wp_enqueue_style(
                'adc-admin-platforms',
                self::asset_url('css/admin-platforms.css'),
                array('adc-admin-shell'),
                self::asset_version('css/admin-platforms.css', $version)
            );
        }

        // Conflicts report + Setari index (read-only tables and badges).
        if (in_array($current_tab, array('conflicts', 'settings'), true)) {
            wp_enqueue_style(
                'adc-admin-conflicts',
                self::asset_url('css/admin-conflicts.css'),
                array('adc-admin-shell'),
                self::asset_version('css/admin-conflicts.css', $version)
            );
        }

        // Catalog ▸ Feeduri card: loaded only when that tab is open.
        if ('feeds' === $current_tab) {
            wp_enqueue_style(
                'adc-admin-feeds',
                self::asset_url('css/admin-feeds.css'),
                array('adc-admin-shell'),
                self::asset_version('css/admin-feeds.css', $version)
            );
            // Feed list + "Feed nou" wizard (REST adc/v1/feeds); mounts on [data-adc-feeds].
            wp_enqueue_script(
                'adc-admin-feeds',
                self::asset_url('js/admin-feeds.js'),
                array(),
                self::asset_version('js/admin-feeds.js', $version),
                array(
                    'in_footer' => true,
                    'strategy'  => 'defer',
                )
            );
        }

        wp_enqueue_script(
            'adc-admin-help',
            self::asset_url('js/admin-help.js'),
            array(),
            self::asset_version('js/admin-help.js', $version),
            array(
                'in_footer' => true,
                'strategy'  => 'defer',
            )
        );

        $help_config = ADC_Admin_Help::script_config();
        if ('' !== $help_config) {
            wp_add_inline_script('adc-admin-help', 'window.adcAdminHelp = ' . $help_config . ';', 'before');
        }

        // Shared "Testează conexiunea" handler (Meta / GA4 / TikTok / sGTM): only the
        // tabs that render a test button need it. Where it is needed it stays a
        // dependency of the shell, so it prints before the tabs' `after` bind calls.
        $shell_deps = array();
        if (in_array($current_tab, self::INTEGRATION_TABS, true)) {
            wp_register_script(
                'adc-admin-integration-test',
                self::asset_url('js/admin-integration-test.js'),
                array(),
                self::asset_version('js/admin-integration-test.js', $version),
                array(
                    'in_footer' => true,
                    'strategy'  => 'defer',
                )
            );
            $shell_deps[] = 'adc-admin-integration-test';
        }

        wp_enqueue_script(
            'adc-admin-shell',
            self::asset_url('js/admin-shell.js'),
            $shell_deps,
            self::asset_version('js/admin-shell.js', $version),
            array(
                'in_footer' => true,
                'strategy'  => 'defer',
            )
        );
        wp_localize_script('adc-admin-shell', 'adcAdminShellI18n', array(
            'mask'    => __('••••• (salvat)', 'adc-marketing'),
            'copy'    => __('Copiază', 'adc-marketing'),
            'copied'  => __('Copiat!', 'adc-marketing'),
            'cancel'  => __('Renunță', 'adc-marketing'),
            'replace' => __('Înlocuiește', 'adc-marketing'),
            'themeError' => __('Tema nu a fost salvată. Se aplică doar până reîncarci pagina.', 'adc-marketing'),
            'retry'      => __('Reîncearcă', 'adc-marketing'),
        ));
    }

    /**
     * Slugs of the registered tabs, in display order (sorted by order(), label).
     *
     * Consumers (e.g. the Dashboard status panel) can link to configuration
     * tabs without hard-coding slugs: the list always includes whatever the
     * `adc_admin_tabs` filter registered, so it stays correct when tabs are
     * added, merged or removed (e.g. `gtm` replaced `sgtm` as the unified GTM
     * tab slug).
     *
     * @return array<int, string>
     */
    public static function registered_tab_slugs(): array
    {
        return array_values(array_keys(self::tabs()));
    }

    /**
     * Slug of the tab rendered on this request (falls back to the first tab,
     * the same value requested_tab() gives the page renderer).
     *
     * Tab classes use it to gate their own stylesheets/scripts so an open tab
     * only loads the assets it renders.
     */
    public static function current_tab_slug(): string
    {
        return self::requested_tab(self::tabs());
    }

    /**
     * All available tabs, keyed by slug, sorted by order().
     *
     * @return array<string, ADC_Admin_Tab_Interface>
     */
    public static function tabs(): array
    {
        if (null !== self::$tabs) {
            return self::$tabs;
        }

        $classes = apply_filters('adc_admin_tabs', self::DEFAULT_TABS);
        $classes = is_array($classes) ? $classes : self::DEFAULT_TABS;

        $instances = array();
        foreach (array_unique($classes) as $class) {
            if (!is_string($class) || !class_exists($class)) {
                continue; // Tab class not implemented yet (parallel chunks) — skip quietly.
            }
            if (!is_subclass_of($class, ADC_Admin_Tab_Interface::class)) {
                continue;
            }

            $instance = new $class();
            if (!$instance instanceof ADC_Admin_Tab_Interface) {
                continue;
            }

            $slug          = sanitize_key($instance->slug());
            $instances[$slug] = $instance;
        }

        uasort(
            $instances,
            static function (ADC_Admin_Tab_Interface $a, ADC_Admin_Tab_Interface $b): int {
                return [$a->order(), $a->label()] <=> [$b->order(), $b->label()];
            }
        );

        self::$tabs = $instances;

        return self::$tabs;
    }

    /**
     * Legacy tab page head (pre-v3 markup, kept for external callers; the shell
     * itself now prints render_hub_head()). Title, optional status, intro.
     *
     * A tab can expose `page_status(): ?bool` (null = no status shown) and
     * `page_status_labels(): array{0: string, 1: string}` (on, off).
     *
     * @param ADC_Admin_Tab_Interface $tab Current tab.
     */
    public static function render_page_head(ADC_Admin_Tab_Interface $tab): void
    {
        $status = method_exists($tab, 'page_status') ? $tab->page_status() : null;
        $labels = method_exists($tab, 'page_status_labels') ? (array) $tab->page_status_labels() : array();
        $intro  = self::page_intro($tab->slug());
        ?>
        <div class="adc-page-head">
            <h2 class="adc-page-head__title">
                <?php echo esc_html($tab->label()); ?>
                <?php
                if (is_bool($status)) {
                    echo ADC_Admin_Help::status($status, $labels[0] ?? null, $labels[1] ?? null); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- status() escapes.
                }
                ?>
            </h2>
            <?php if ('' !== $intro) : ?>
                <p class="adc-page-head__intro"><?php echo esc_html($intro); ?></p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * One-sentence page intro per tab slug (literals keep the extractor working).
     *
     * @param string $slug Tab slug.
     * @return string
     */
    public static function page_intro(string $slug): string
    {
        return match ($slug) {
            'dashboard' => __('Cifrele magazinului și starea colectării datelor, pe intervalul ales.', 'adc-marketing'),
            'settings'  => __('Toate zonele de setări ale pluginului, cu starea fiecăreia dintr-o privire.', 'adc-marketing'),
            'banner'    => __('Ce vede vizitatorul la prima vizită: textele bannerului, aspectul și categoriile de cookie-uri.', 'adc-marketing'),
            'cookies'   => __('Găsește cookie-urile folosite pe site, apoi confirmă categoria și scopul fiecăruia.', 'adc-marketing'),
            'marketing' => __('Textul bifei de marketing din checkout, exportul contactelor și verificarea condițiilor GDPR.', 'adc-marketing'),
            'analytics' => __('Ce date colectează modulul de analiză, cât timp le păstrează și ce rămâne blocat.', 'adc-marketing'),
            'gtm'       => __('Containerul web Google Tag Manager și, opțional, containerul server, configurate din același loc.', 'adc-marketing'),
            'events'    => __('Alege ce acțiuni ale vizitatorilor se măsoară și cum se calculează datele trimise platformelor.', 'adc-marketing'),
            'custom-events' => __('Definește evenimente proprii (click-uri, formulare, scroll) fără cod și trimite-le în dataLayer și pe server.', 'adc-marketing'),
            'matching'  => __('Trimite platformelor e-mailul și telefonul clienților doar ca hash, ca să atribuie mai multe comenzi campaniilor.', 'adc-marketing'),
            'platforms' => __('Starea fiecărei platforme dintr-o privire: ce se încarcă în browser, ce pleacă de pe server și ce trebuie verificat.', 'adc-marketing'),
            'feeds'     => __('Feedurile de produse pentru Google Shopping, Meta și TikTok, construite din catalogul WooCommerce.', 'adc-marketing'),
            'offers'    => __('Configurează reducerile la cantitate, campaniile de discount și pachetele de produse.', 'adc-marketing'),
            'meta'      => __('Trimite către Meta (Facebook și Instagram) evenimentele magazinului, pentru optimizarea reclamelor și publicuri.', 'adc-marketing'),
            'ga4'       => __('Trimite evenimentele de pe server către Google Analytics 4, mai fiabil decât o etichetă din browser.', 'adc-marketing'),
            'tiktok'    => __('Trimite către TikTok evenimentele magazinului, pentru optimizarea reclamelor și publicuri.', 'adc-marketing'),
            'logs'      => __('Ce a trimis pluginul către platforme, ce a eșuat și ce consimțământ a stat la baza fiecărei trimiteri.', 'adc-marketing'),
            'conflicts' => __('Verifică dacă alte pluginuri sau tema încarcă aceleași etichete de tracking.', 'adc-marketing'),
            default     => '',
        };
    }

    /**
     * Build the navigation groups from the tabs that actually exist.
     *
     * @param array<string, ADC_Admin_Tab_Interface> $tabs All tabs (already ordered).
     * @return array<string, array{tabs: ADC_Admin_Tab_Interface[]}>
     */
    private static function navigation(array $tabs): array
    {
        $groups = array();
        $placed = array();

        foreach (self::NAV_GROUPS as $key => $slugs) {
            $items = array();
            foreach ($slugs as $slug) {
                if (!isset($tabs[$slug])) {
                    continue; // Tab class not built yet — the group simply loses that pill.
                }
                $items[] = $tabs[$slug];
                $placed[$slug] = true;
            }

            if (!empty($items)) {
                $groups[$key] = array('tabs' => $items);
            }
        }

        $others = array_values(array_filter(
            $tabs,
            static fn (ADC_Admin_Tab_Interface $tab): bool => !isset($placed[$tab->slug()])
        ));

        if (!empty($others)) {
            $groups[self::OTHERS_KEY] = array('tabs' => $others);
        }

        return $groups;
    }

    /**
     * Romanian group label (literals keep the translation extractor working).
     *
     * @param string $key Group key from NAV_GROUPS.
     * @return string
     */
    private static function group_label(string $key): string
    {
        return match ($key) {
            'dashboard'    => __('Prezentare generală', 'adc-marketing'),
            'consent'      => __('Consimțământ', 'adc-marketing'),
            'measurement'  => __('Măsurare', 'adc-marketing'),
            'integrations' => __('Platforme', 'adc-marketing'),
            'catalog'      => __('Catalog', 'adc-marketing'),
            'offers'       => __('Oferte', 'adc-marketing'),
            'logs'         => __('Jurnale', 'adc-marketing'),
            default        => __('Altele', 'adc-marketing'),
        };
    }

    /**
     * URL of one tab (admin.php?page=adc-marketing&tab=<slug>).
     *
     * @param string $slug Tab slug.
     * @return string
     */
    private static function tab_url(string $slug): string
    {
        return add_query_arg(array('tab' => $slug), admin_url('admin.php?page=' . self::PAGE_SLUG));
    }

    /**
     * External support/contact page (Adcelerum), opened in a new tab.
     *
     * @return string
     */
    public static function support_url(): string
    {
        return class_exists('ADC_Admin_Tab_Settings')
            ? ADC_Admin_Tab_Settings::SUPPORT_URL
            : 'https://adcelerum.ro/contact/';
    }

    /**
     * Plugin basename used for the plugin-row filters (`adc-marketing/adc-marketing.php`).
     *
     * @return string
     */
    private static function plugin_basename(): string
    {
        if (defined('ADC_MARKETING_PLUGIN_BASENAME')) {
            return (string) constant('ADC_MARKETING_PLUGIN_BASENAME');
        }

        return 'adc-marketing/adc-marketing.php';
    }

    /**
     * Plugins → Installed Plugins: prepend "Setări" and a bold "Pro Support".
     *
     * WordPress' own links (Dezactivează, …) keep their place after ours.
     * Both entries are plain links; "Setări" opens the settings index tab and
     * "Pro Support" opens the Adcelerum contact page in a new tab.
     *
     * @param string[] $links Existing action links.
     * @return string[]
     */
    public static function plugin_action_links(array $links): array
    {
        if (!current_user_can('manage_options')) {
            return $links;
        }

        $own = array(
            'adc-settings' => '<a href="' . esc_url(admin_url('admin.php?page=' . self::PAGE_SLUG . '&tab=settings')) . '">'
                . esc_html__('Setări', 'adc-marketing') . '</a>',
            'adc-support'  => '<a href="' . esc_url(self::support_url()) . '" target="_blank" rel="noopener" style="font-weight:600">'
                . esc_html__('Pro Support', 'adc-marketing') . '</a>',
        );

        return array_merge($own, $links);
    }

    /**
     * Whether the shell should print the sticky save bar for one tab.
     *
     * @param ADC_Admin_Tab_Interface $tab Current tab.
     * @return bool
     */
    private static function shows_save_button(ADC_Admin_Tab_Interface $tab): bool
    {
        return !method_exists($tab, 'shows_save_button') || $tab->shows_save_button();
    }

    /**
     * Validate the requested ?tab= against known tabs; fall back to the
     * lowest-order tab (the 'dashboard' statistics tab, order 5).
     *
     * @param array<string, ADC_Admin_Tab_Interface> $tabs Known tabs.
     * @return string
     */
    private static function requested_tab(array $tabs): string
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation state.
        $requested = isset($_GET['tab']) ? sanitize_key((string) wp_unslash($_GET['tab'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ('' !== $requested && isset($tabs[$requested])) {
            return $requested;
        }

        $first = reset($tabs);
        return $first instanceof ADC_Admin_Tab_Interface ? $first->slug() : '';
    }

    /**
     * Store tab notices in a 60 s per-user transient.
     *
     * @param array $notices Notices from ADC_Admin_Tab_Interface::save().
     */
    private static function store_notices(array $notices): void
    {
        $clean = array();
        foreach ($notices as $notice) {
            if (!is_array($notice) || !isset($notice['message'])) {
                continue;
            }

            $type = isset($notice['type']) ? (string) $notice['type'] : 'success';
            if (!in_array($type, array('success', 'error', 'warning', 'info'), true)) {
                $type = 'success';
            }

            $clean[] = array(
                'type'    => $type,
                'message' => (string) $notice['message'],
            );
        }

        set_transient('adc_notices_' . get_current_user_id(), $clean, self::NOTICES_TTL);
    }

    /**
     * Fetch and clear pending notices.
     *
     * @return array<int, array{type: string, message: string}>
     */
    private static function pull_notices(): array
    {
        $key      = 'adc_notices_' . get_current_user_id();
        $notices  = get_transient($key);
        delete_transient($key);

        return is_array($notices) ? $notices : array();
    }

    /**
     * Plugin asset URL helper (constant-free for uninstall/CLI contexts).
     *
     * @param string $relative Path relative to the plugin root.
     * @return string
     */
    private static function asset_url(string $relative): string
    {
        if (defined('ADC_MARKETING_PLUGIN_URL')) {
            return rtrim(ADC_MARKETING_PLUGIN_URL, '/') . '/assets/' . $relative;
        }

        return plugin_dir_url(dirname(__DIR__, 2) . '/adc-marketing.php') . 'assets/' . $relative;
    }

    /** Content-aware cache key for a plugin asset, with plugin-version fallback. */
    public static function asset_version(string $relative, ?string $fallback): ?string
    {
        $root = defined('ADC_MARKETING_PLUGIN_DIR') ? ADC_MARKETING_PLUGIN_DIR : dirname(__DIR__, 2) . '/';
        // Callers pass either 'css/x.css' or 'assets/css/x.css'; both are accepted.
        $relative = ltrim($relative, '/');
        if (!str_starts_with($relative, 'assets/')) {
            $relative = 'assets/' . $relative;
        }
        $path = rtrim((string) $root, '/\\') . '/' . $relative;
        $mtime = is_file($path) ? filemtime($path) : false;

        return false !== $mtime ? (string) $mtime : $fallback;
    }
}
