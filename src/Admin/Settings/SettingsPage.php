<?php

declare(strict_types=1);

namespace CtrlField\Admin\Settings;

use CtrlField\Compat\Acf\AcfServiceProvider;

/** CtrlField → Settings: the switches that apply to the whole site. */
final class SettingsPage
{
    public const SLUG = 'ctrlfield-settings';

    /** Read by uninstall.php: content is only deleted when this is on. */
    public const DELETE_DATA_OPTION = 'ctrlfield_delete_data';

    private const ACTION = 'ctrlfield_save_settings';

    public function boot(): void
    {
        add_action('admin_menu', [$this, 'register'], 20);
        add_action('admin_post_' . self::ACTION, [$this, 'save']);
    }

    public function register(): void
    {
        add_submenu_page(
            'ctrlfield',
            __('CtrlField Settings', 'ctrlfield'),
            __('Settings', 'ctrlfield'),
            'manage_options',
            self::SLUG,
            [$this, 'render'],
        );
    }

    public function render(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'ctrlfield'));
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('CtrlField Settings', 'ctrlfield'); ?></h1>
            <?php if (isset($_GET['saved'])): // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Settings saved.', 'ctrlfield'); ?></p></div>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
                <?php wp_nonce_field(self::ACTION); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('ACF template functions', 'ctrlfield'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="acf_compat" value="1" <?php checked(AcfServiceProvider::isEnabled()); ?> <?php disabled(defined('CTRLFIELD_ACF_COMPAT')); ?>>
                                <?php esc_html_e('Provide get_field(), have_rows() and the other ACF functions', 'ctrlfield'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('For themes written for Advanced Custom Fields. Has no effect while ACF itself is active.', 'ctrlfield'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('When the plugin is deleted', 'ctrlfield'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="delete_data" value="1" <?php checked((bool) get_option(self::DELETE_DATA_OPTION, false)); ?>>
                                <?php esc_html_e('Also delete all field values, field groups and post type definitions', 'ctrlfield'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Off: everything stays in the database and is there again when you reinstall CtrlField. On: it is deleted for good.', 'ctrlfield'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public function save(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'ctrlfield'));
        }
        check_admin_referer(self::ACTION);

        update_option(self::DELETE_DATA_OPTION, empty($_POST['delete_data']) ? 0 : 1, false);
        if (! defined('CTRLFIELD_ACF_COMPAT')) {
            update_option(AcfServiceProvider::OPTION, empty($_POST['acf_compat']) ? 0 : 1, true);
        }

        wp_safe_redirect(add_query_arg(['page' => self::SLUG, 'saved' => 1], admin_url('admin.php')));
        exit;
    }
}
