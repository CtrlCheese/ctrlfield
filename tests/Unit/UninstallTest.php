<?php

declare(strict_types=1);

namespace CtrlField\Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class UninstallTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_content_is_kept_by_default(): void
    {
        $this->assertSame([], $this->uninstall([])->log);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_content_is_deleted_when_the_site_chose_it(): void
    {
        $db = $this->uninstall(['ctrlfield_delete_data' => 1, 'ctrlfield_ui_field_groups' => ['hero' => []]]);

        $this->assertContains('delete wp_postmeta _ctrlfield_data', $db->log);
        $this->assertContains('DROP TABLE IF EXISTS `wp_ctrlf_events`', $db->log);
        $this->assertArrayNotHasKey('ctrlfield_ui_field_groups', $GLOBALS['_wp_options']);
    }

    /** @param array<string, mixed> $options */
    private function uninstall(array $options): object
    {
        $GLOBALS['_wp_options'] = $options;
        $GLOBALS['wpdb']        = new class {
            public string $prefix = 'wp_';
            public string $postmeta = 'wp_postmeta';
            public string $termmeta = 'wp_termmeta';
            public string $usermeta = 'wp_usermeta';
            public string $commentmeta = 'wp_commentmeta';
            public string $options = 'wp_options';
            /** @var list<string> */
            public array $log = [];

            /** @param array<string, string> $where */
            public function delete(string $table, array $where): void
            {
                $this->log[] = "delete {$table} {$where['meta_key']}";
            }

            public function prepare(string $sql, string ...$args): string
            {
                return $sql;
            }

            public function esc_like(string $text): string
            {
                return $text;
            }

            public function query(string $sql): void
            {
                $this->log[] = $sql;
            }

            /** @return list<string> */
            public function get_col(string $sql): array
            {
                return ['wp_ctrlf_events'];
            }
        };
        if (! function_exists('wp_clear_scheduled_hook')) {
            eval('function wp_clear_scheduled_hook(string $hook): void {}');
        }
        if (! function_exists('delete_option')) {
            eval('function delete_option(string $name): bool { unset($GLOBALS["_wp_options"][$name]); return true; }');
        }
        define('WP_UNINSTALL_PLUGIN', 'ctrlfield/ctrlfield.php');
        require __DIR__ . '/../../uninstall.php';

        return $GLOBALS['wpdb'];
    }
}
