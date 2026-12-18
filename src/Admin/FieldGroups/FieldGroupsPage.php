<?php

declare(strict_types=1);

namespace CtrlField\Admin\FieldGroups;

use CtrlField\Admin\MetaBox\MetaBoxServiceProvider;
use CtrlField\Builder\OptionsPage;
use CtrlField\Fields\Field;
use CtrlField\Fields\Renderers\MessageRenderer;
use CtrlField\Registry\FieldRegistry;
use CtrlField\Schema\JsonGroup;

/**
 * CtrlField → Field Groups: create and edit field groups without code.
 *
 * Groups are saved as JSON (see FieldGroupRepository). Groups defined in PHP
 * are listed read-only. Every save is validated by JsonGroup::normalize().
 */
final class FieldGroupsPage
{
    public const SLUG       = 'ctrlfield-field-groups';
    private const CAP       = 'manage_options';
    private const ERRORS_TX = 'ctrlfield_field_group_errors_';
    private const ARG       = 'group';

    private string $hook = '';

    public function __construct(private readonly FieldGroupRepository $repo) {}

    public function registerMenu(): void
    {
        $hook = add_submenu_page(
            'ctrlfield',
            __('Field Groups', 'ctrlfield'),
            __('Field Groups', 'ctrlfield'),
            self::CAP,
            self::SLUG,
            [$this, 'render'],
            1,
        );
        $this->hook = is_string($hook) ? $hook : '';
    }

    public function enqueueAssets(string $hook): void
    {
        // Every CtrlField page (Inspector, Post Types, Map, License, ACF import…)
        // gets the stylesheet, so its buttons and links wear the plugin's colour.
        if (str_contains($hook, 'ctrlfield')) {
            wp_enqueue_style('ctrlfield-admin', CTRLFIELD_URL . 'assets/admin/ctrlfield.css', [], MetaBoxServiceProvider::assetVersion('ctrlfield.css'));
        }
        if ($this->hook === '' || $hook !== $this->hook) {
            return;
        }

        wp_enqueue_style('ctrlfield-admin', CTRLFIELD_URL . 'assets/admin/ctrlfield.css', [], MetaBoxServiceProvider::assetVersion('ctrlfield.css'));
        wp_enqueue_script('ctrlfield-admin', CTRLFIELD_URL . 'assets/admin/ctrlfield.js', [], MetaBoxServiceProvider::assetVersion('ctrlfield.js'), true);
    }

    // -------------------------------------------------------------------------
    // Rendering
    // -------------------------------------------------------------------------

    public function render(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You do not have permission to access this page.', 'ctrlfield'));
        }

        $action = isset($_GET['action']) ? sanitize_key((string) $_GET['action']) : '';
        $key    = isset($_GET[self::ARG]) ? sanitize_key((string) $_GET[self::ARG]) : '';

        echo '<div class="wrap">';

        if ($action === 'new') {
            $this->renderForm(null);
        } elseif ($action === 'edit' && ($group = $this->repo->get($key)) !== null) {
            $this->renderForm($group);
        } elseif ($action === 'code' && ($group = $this->repo->get($key)) !== null) {
            $this->renderCode($group);
        } elseif ($action === 'usage') {
            $this->renderUsage($key);
        } else {
            $this->renderList();
        }

        echo '</div>';
    }

    private function renderList(): void
    {
        $groups   = $this->repo->all();
        $shadowed = FieldGroupsServiceProvider::shadowed();
        $fromJson = FieldGroupsServiceProvider::registered();
        $inCode   = array_filter(
            FieldRegistry::all(),
            static fn ($g, $k) => ! in_array($k, $fromJson, true) && ! $g->isBlock(),
            ARRAY_FILTER_USE_BOTH
        );
        ?>
        <h1 class="wp-heading-inline"><?php esc_html_e('Field Groups', 'ctrlfield'); ?></h1>
        <a href="<?php echo esc_url($this->url(['action' => 'new'])); ?>" class="page-title-action"><?php esc_html_e('Add New Field Group', 'ctrlfield'); ?></a>
        <?php if (has_action('admin_post_ctrlfield_acf_import')): // Pro importer is running ?>
            <a href="<?php echo esc_url(add_query_arg(['page' => 'ctrlfield-acf-import'], admin_url('admin.php'))); ?>" class="page-title-action"><?php esc_html_e('Import from ACF', 'ctrlfield'); ?></a>
        <?php elseif (defined('CTRLFIELD_PRO_VERSION') && $this->hasAcfGroups()): // Pro build without a valid license ?>
            <a href="<?php echo esc_url(add_query_arg(['page' => 'ctrlfield-pro-license'], admin_url('admin.php'))); ?>" class="page-title-action" title="<?php esc_attr_e('Importing ACF field groups and their values is a CtrlField Pro feature.', 'ctrlfield'); ?>"><?php esc_html_e('Import from ACF (Pro)', 'ctrlfield'); ?></a>
        <?php endif; ?>
        <hr class="wp-header-end">
        <p class="description">
            <?php if ($this->repo->canWriteFiles()): ?>
                <?php printf(
                    /* translators: %s: folder path */
                    esc_html__('Groups are saved as JSON files in %s, so they can be committed to git and deployed with the theme.', 'ctrlfield'),
                    '<code>' . esc_html($this->relativePath($this->repo->directory())) . '</code>'
                ); ?>
            <?php else: ?>
                <?php printf(
                    /* translators: %s: folder path */
                    esc_html__('Groups are saved in the database. To keep them as files you can commit to git, create the folder %s and make it writable.', 'ctrlfield'),
                    '<code>' . esc_html($this->relativePath($this->repo->directory())) . '</code>'
                ); ?>
            <?php endif; ?>
        </p>
        <?php $this->renderNotice(); ?>

        <table class="wp-list-table widefat fixed striped" style="margin-top:16px">
            <thead>
                <tr>
                    <th style="width:35%"><?php esc_html_e('Title', 'ctrlfield'); ?></th>
                    <th><?php esc_html_e('Key', 'ctrlfield'); ?></th>
                    <th><?php esc_html_e('Location', 'ctrlfield'); ?></th>
                    <th style="width:80px"><?php esc_html_e('Fields', 'ctrlfield'); ?></th>
                    <th><?php esc_html_e('Saved in', 'ctrlfield'); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if ($groups === []): ?>
                <tr><td colspan="5"><?php esc_html_e('No field groups yet. Click "Add New Field Group" to create your first one.', 'ctrlfield'); ?></td></tr>
            <?php endif; ?>
            <?php foreach ($groups as $key => $group):
                $editUrl = $this->url(['action' => 'edit', self::ARG => $key]);
                ?>
                <tr>
                    <td>
                        <strong><a class="row-title" href="<?php echo esc_url($editUrl); ?>"><?php echo esc_html($group['title'] !== '' ? $group['title'] : $key); ?></a></strong>
                        <?php if (! $group['active']): ?>
                            — <span class="post-state"><?php esc_html_e('Inactive', 'ctrlfield'); ?></span>
                        <?php endif; ?>
                        <?php if ($group['_errors'] !== []): ?>
                            <p class="description" style="color:#b32d2e"><?php echo esc_html(__('Not loaded:', 'ctrlfield') . ' ' . implode(' ', $group['_errors'])); ?></p>
                        <?php elseif (in_array($key, $shadowed, true)): ?>
                            <p class="description" style="color:#b32d2e"><?php esc_html_e('Not active: a field group with this key is already defined in code, which takes precedence.', 'ctrlfield'); ?></p>
                        <?php endif; ?>
                        <div class="row-actions">
                            <span><a href="<?php echo esc_url($editUrl); ?>"><?php esc_html_e('Edit', 'ctrlfield'); ?></a> | </span>
                            <span><a href="<?php echo esc_url($this->url(['action' => 'usage', self::ARG => $key])); ?>"><?php esc_html_e('Template code', 'ctrlfield'); ?></a> | </span>
                            <span><a href="<?php echo esc_url($this->url(['action' => 'code', self::ARG => $key])); ?>"><?php esc_html_e('Export PHP', 'ctrlfield'); ?></a> | </span>
                            <span class="trash"><a href="<?php echo esc_url($this->deleteUrl($key)); ?>" onclick="return confirm('<?php echo esc_js(__('Delete this field group? The values already saved in posts stay in the database and come back if you recreate the fields with the same keys.', 'ctrlfield')); ?>');"><?php esc_html_e('Delete', 'ctrlfield'); ?></a></span>
                        </div>
                    </td>
                    <td><code><?php echo esc_html($key); ?></code></td>
                    <td><?php echo ! empty($group['library'])
                        ? '<span class="ctrlf-badge ctrlf-badge--json">' . esc_html__('Library', 'ctrlfield') . '</span> <span class="description">' . esc_html__('reused with Clone', 'ctrlfield') . '</span>'
                        : esc_html($this->locationSummary($group['location'])); ?></td>
                    <td><?php echo esc_html((string) count($group['fields'])); ?></td>
                    <td><?php echo $group['_source'] === FieldGroupRepository::SOURCE_FILE
                        ? '<code>' . esc_html($key . FieldGroupRepository::EXTENSION) . '</code>'
                        : esc_html__('Database', 'ctrlfield'); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($inCode !== []): ?>
            <h2 style="margin-top:32px"><?php esc_html_e('Defined in code', 'ctrlfield'); ?></h2>
            <p class="description"><?php esc_html_e('These groups come from PHP schema files or the theme. Edit them in code.', 'ctrlfield'); ?></p>
            <table class="wp-list-table widefat fixed striped" style="margin-top:8px">
                <thead>
                    <tr>
                        <th style="width:35%"><?php esc_html_e('Title', 'ctrlfield'); ?></th>
                        <th><?php esc_html_e('Key', 'ctrlfield'); ?></th>
                        <th><?php esc_html_e('Location', 'ctrlfield'); ?></th>
                        <th style="width:80px"><?php esc_html_e('Fields', 'ctrlfield'); ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($inCode as $key => $g):
                    $rules = array_values(array_map(static fn ($c) => ['key' => $c['key'], 'operator' => $c['operator'], 'value' => is_scalar($c['value']) ? (string) $c['value'] : '…'], $g->getAndConditions()));
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html($g->getTitle() !== '' ? $g->getTitle() : $key); ?></strong>
                            <div class="row-actions"><span><a href="<?php echo esc_url($this->url(['action' => 'usage', self::ARG => $key])); ?>"><?php esc_html_e('Template code', 'ctrlfield'); ?></a></span></div>
                        </td>
                        <td><code><?php echo esc_html($key); ?></code></td>
                        <td><?php echo esc_html($this->locationSummary($rules)); ?></td>
                        <td><?php echo esc_html((string) count($g->getFields())); ?></td>
                        <td><span class="post-state"><?php esc_html_e('Defined in code', 'ctrlfield'); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php
    }

    /** @param array<string, mixed>|null $group */
    private function renderForm(?array $group): void
    {
        $isNew  = $group === null;
        $flash  = $this->takeErrors();
        $errors = $flash['errors'] ?? [];
        // "+ New field group for Projects" (Post Types): title and location filled in.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- prefills a new form
        $for    = $isNew && isset($_GET['for_post_type']) ? sanitize_key(wp_unslash((string) $_GET['for_post_type'])) : '';
        $forObj = $for !== '' ? get_post_type_object($for) : null;
        $values = $flash['input'] ?? $group ?? [
            'key' => $for !== '' ? str_replace('-', '_', $for) . '_fields' : '',
            'title' => $forObj !== null ? (string) $forObj->labels->singular_name : '',
            'active' => true, 'position' => 'normal', 'style' => 'default',
            'labelPlacement' => 'top', 'fields' => [],
            'location' => [['key' => 'post_type', 'operator' => '==', 'value' => $for !== '' ? $for : 'post']],
        ];
        unset($values['_source'], $values['_errors']);
        if ($group !== null && $group['_errors'] !== [] && $errors === []) {
            $errors = $group['_errors'];
        }

        $usedTypes = [];
        array_walk_recursive($values, static function ($value, $name) use (&$usedTypes): void {
            if ($name === 'type' && is_string($value)) {
                $usedTypes[] = $value;
            }
        });

        $config = [
            'group'           => $values,
            'types'           => $this->typesConfig(),
            'locationChoices' => $this->locationChoices(),
            'returnFormats'   => $this->returnFormats(),
            'i18n'            => [
                'confirmRemove'       => __('Remove this field?', 'ctrlfield'),
                'confirmRemoveLayout' => __('Remove this layout and its fields?', 'ctrlfield'),
            ],
        ];
        ?>
        <h1><?php echo $isNew
            ? esc_html__('Add New Field Group', 'ctrlfield')
            // translators: %s: field group title.
            : esc_html(sprintf(__('Edit Field Group: %s', 'ctrlfield'), $group['title'])); ?></h1>
        <p><a href="<?php echo esc_url($this->url()); ?>">&larr; <?php esc_html_e('All field groups', 'ctrlfield'); ?></a></p>

        <?php if ($errors !== []): ?>
            <div class="notice notice-error"><p><strong><?php esc_html_e('The field group was not saved:', 'ctrlfield'); ?></strong></p>
                <ul style="list-style:disc;margin-left:20px"><?php foreach ($errors as $e): ?><li><?php echo esc_html($e); ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>
        <?php $this->renderNotice(); ?>

        <div id="ctrlfield-group-editor" x-data="ctrlFieldGroupEditor" data-config="<?php echo esc_attr(\CtrlField\Admin\Js::json($config)); ?>">
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" @submit="serialize()">
            <input type="hidden" name="action" value="ctrlfield_save_field_group">
            <input type="hidden" name="previous_key" value="<?php echo esc_attr($isNew ? '' : $group['key']); ?>">
            <input type="hidden" name="group_json" :value="payload">
            <?php wp_nonce_field('ctrlfield_save_field_group'); ?>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="cf-title"><?php esc_html_e('Title', 'ctrlfield'); ?></label></th>
                    <td><input id="cf-title" type="text" class="regular-text" x-model="group.title" @input="titleChanged()" required></td>
                </tr>
                <tr>
                    <th scope="row"><label for="cf-key"><?php esc_html_e('Key', 'ctrlfield'); ?></label></th>
                    <td>
                        <input id="cf-key" type="text" class="regular-text code" x-model="group.key" @input="keyTouched = true" pattern="[a-z][a-z0-9_]*" required>
                        <p class="description"><?php esc_html_e('Lowercase letters, numbers and underscores. Also the JSON file name.', 'ctrlfield'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Active', 'ctrlfield'); ?></th>
                    <td><label><input type="checkbox" x-model="group.active"> <?php esc_html_e('Show this group in the editor', 'ctrlfield'); ?></label></td>
                </tr>
            </table>

            <h2><?php esc_html_e('Fields', 'ctrlfield'); ?></h2>
            <p x-show="path.length > 0" style="font-size:14px">
                <a href="#" @click.prevent="goTo(0)"><?php esc_html_e('Fields', 'ctrlfield'); ?></a>
                <template x-for="crumb in breadcrumb" :key="crumb.depth">
                    <span> &rsaquo; <a href="#" @click.prevent="goTo(crumb.depth)" x-text="crumb.label"></a></span>
                </template>
                <span class="description"> — <?php esc_html_e('sub-fields', 'ctrlfield'); ?></span>
            </p>

            <div class="ctrlfield-ge-list" style="max-width:960px">
                <p x-show="currentFields.length === 0" class="description"><?php esc_html_e('No fields yet. Click "Add Field".', 'ctrlfield'); ?></p>
                <div class="ctrlf-rows" x-ctrlf-sort="currentFields">
                <template x-for="(field, index) in currentFields" :key="field._uid">
                    <div class="postbox ctrlf-ge-field" data-ctrlf-item>
                        <div class="ctrlf-ge-field__head" @click="field._open = !field._open">
                            <button type="button" class="ctrlf-row__handle" x-ctrlf-handle @click.stop aria-label="<?php esc_attr_e('Drag to reorder (or use the arrow keys)', 'ctrlfield'); ?>" title="<?php esc_attr_e('Drag to reorder (or use the arrow keys)', 'ctrlfield'); ?>"><?php echo \CtrlField\Fields\Renderers\AbstractRenderer::dragHandleIcon(); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?></button>
                            <span class="ctrlf-row__index" x-text="index + 1"></span>
                            <strong style="flex:1" x-text="field.label || field.key || '<?php echo esc_js(__('(no label)', 'ctrlfield')); ?>'"></strong>
                            <code x-text="field.key"></code>
                            <span style="width:140px" x-text="typeLabel(field.type)"></span>
                            <span @click.stop>
                                <button type="button" class="button-link button-link-delete" @click="removeField(index)"><?php esc_html_e('Remove', 'ctrlfield'); ?></button>
                            </span>
                        </div>
                        <div x-show="field._open" x-collapse style="border-top:1px solid #dcdcde;padding:0 12px 12px">
                            <table class="form-table" role="presentation">
                                <tr>
                                    <th scope="row"><?php esc_html_e('Field type', 'ctrlfield'); ?></th>
                                    <td>
                                        <select x-model="field.type">
                                            <?php foreach ($this->typeCategories() as $category => $types): ?>
                                                <optgroup label="<?php echo esc_attr($category); ?>">
                                                    <?php foreach ($types as $type):
                                                        $t = $config['types'][$type];
                                                        // A type this build does not have is only listed for a group that already uses it.
                                                        if (! $t['available'] && ! in_array($type, $usedTypes, true)) {
                                                            continue;
                                                        } ?>
                                                        <option value="<?php echo esc_attr($type); ?>" <?php disabled(! $t['available']); ?>><?php echo esc_html($t['label']); ?></option>
                                                    <?php endforeach; ?>
                                                </optgroup>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php esc_html_e('Label', 'ctrlfield'); ?></th>
                                    <td><input type="text" class="regular-text" x-model="field.label" @input="labelChanged(field)"></td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php esc_html_e('Key', 'ctrlfield'); ?></th>
                                    <td>
                                        <input type="text" class="regular-text code" x-model="field.key" @input="field._keyTouched = true" pattern="[a-z][a-z0-9_]*">
                                        <p class="description"><?php esc_html_e('Used in templates: ctrlfield_get(\'key\'). Changing it later hides the values already saved under the old key.', 'ctrlfield'); ?></p>
                                    </td>
                                </tr>
                                <?php $this->settingRows(); ?>
                            </table>
                        </div>
                    </div>
                </template>
                </div>
                <p><button type="button" class="button" @click="addField()">+ <?php esc_html_e('Add Field', 'ctrlfield'); ?></button></p>
            </div>

            <h2><?php esc_html_e('Location', 'ctrlfield'); ?></h2>
            <fieldset class="ctrlf-fg-where">
                <label><input type="radio" :value="false" :checked="!group.library" @change="group.library = false; if (!group.location.length) addRule()">
                    <?php esc_html_e('Show this group where all of these rules match', 'ctrlfield'); ?></label>
                <?php if (Field::hasProFactory('clone') || ! empty($values['library'])): // only Clone fields use library groups ?>
                <label><input type="radio" :value="true" :checked="group.library" @change="group.library = true">
                    <?php esc_html_e('Nowhere on its own — a library group, reused in other groups with a Clone field', 'ctrlfield'); ?></label>
                <?php endif; ?>
            </fieldset>
            <div x-show="!group.library">
            <table class="widefat" style="max-width:960px;margin-top:8px">
                <tbody>
                <template x-for="(rule, index) in group.location" :key="index">
                    <tr>
                        <td>
                            <select x-model="rule.key" @change="rule.value = ''">
                                <?php foreach ($this->locationParams() as $param => $label): ?>
                                    <option value="<?php echo esc_attr($param); ?>"><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <select x-model="rule.operator">
                                <option value="=="><?php esc_html_e('is equal to', 'ctrlfield'); ?></option>
                                <option value="!="><?php esc_html_e('is not equal to', 'ctrlfield'); ?></option>
                            </select>
                        </td>
                        <td>
                            <template x-if="choicesFor(rule.key)">
                                <select x-model="rule.value">
                                    <option value=""><?php esc_html_e('— Select —', 'ctrlfield'); ?></option>
                                    <template x-for="(label, value) in choicesFor(rule.key)" :key="value">
                                        <option :value="value" x-text="label" :selected="value === rule.value"></option>
                                    </template>
                                </select>
                            </template>
                            <template x-if="!choicesFor(rule.key)">
                                <input type="text" x-model="rule.value" placeholder="<?php esc_attr_e('Value', 'ctrlfield'); ?>">
                            </template>
                        </td>
                        <td style="width:80px"><button type="button" class="button-link button-link-delete" @click="removeRule(index)"><?php esc_html_e('Remove', 'ctrlfield'); ?></button></td>
                    </tr>
                </template>
                </tbody>
            </table>
            <p><button type="button" class="button" @click="addRule()">+ <?php esc_html_e('Add rule', 'ctrlfield'); ?></button></p>
            </div>
            <div x-show="group.locationAny.length > 0" class="notice notice-info inline" style="max-width:930px">
                <p>
                    <?php esc_html_e('Also shown when any of these rules matches (imported from ACF; kept as is, edit them in PHP):', 'ctrlfield'); ?>
                    <template x-for="(rule, i) in group.locationAny" :key="i">
                        <code style="margin-left:6px" x-text="rule.key + ' ' + rule.operator + ' ' + rule.value"></code>
                    </template>
                </p>
            </div>

            <h2><?php esc_html_e('Settings', 'ctrlfield'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Position', 'ctrlfield'); ?></th>
                    <td><select x-model="group.position">
                        <option value="normal"><?php esc_html_e('Normal (below the content)', 'ctrlfield'); ?></option>
                        <option value="side"><?php esc_html_e('Side', 'ctrlfield'); ?></option>
                        <option value="after_title"><?php esc_html_e('High (after the title)', 'ctrlfield'); ?></option>
                    </select></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Style', 'ctrlfield'); ?></th>
                    <td><select x-model="group.style">
                        <option value="default"><?php esc_html_e('Standard (box)', 'ctrlfield'); ?></option>
                        <option value="seamless"><?php esc_html_e('Seamless (no box)', 'ctrlfield'); ?></option>
                    </select></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Label placement', 'ctrlfield'); ?></th>
                    <td><select x-model="group.labelPlacement">
                        <option value="top"><?php esc_html_e('Above fields', 'ctrlfield'); ?></option>
                        <option value="left"><?php esc_html_e('Beside fields', 'ctrlfield'); ?></option>
                    </select></td>
                </tr>
            </table>

            <?php submit_button($isNew ? __('Create Field Group', 'ctrlfield') : __('Save Changes', 'ctrlfield')); ?>
        </form>
        </div>
        <?php
    }

    /** The per-type setting rows of a field (shown only when the type supports them). */
    private function settingRows(): void
    {
        $postTypes  = $this->postTypeChoices();
        $taxonomies = $this->taxonomyChoices();
        $roles      = wp_roles()->get_names();

        $row = static function (string $setting, string $label, string $input, string $help = ''): void {
            printf(
                '<tr x-show="has(field, \'%1$s\')"><th scope="row">%2$s</th><td>%3$s%4$s</td></tr>',
                esc_attr($setting),
                esc_html($label),
                $input, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Assembled from esc_attr()/esc_html() parts above.
                $help !== '' ? '<p class="description">' . esc_html($help) . '</p>' : ''
            );
        };
        $check = static fn (string $model, string $text): string =>
            '<label><input type="checkbox" x-model="field.' . esc_attr($model) . '"> ' . esc_html($text) . '</label>';
        $text = static fn (string $model, string $type = 'text'): string =>
            '<input type="' . esc_attr($type) . '" class="regular-text" x-model="field.' . esc_attr($model) . '">';
        $select = static function (string $model, array $choices, bool $multiple = false): string {
            $html = '<select x-model="field.' . esc_attr($model) . '"' . ($multiple ? ' multiple size="5"' : '') . '>';
            if (! $multiple) {
                $html .= '<option value="">' . esc_html__('— Select —', 'ctrlfield') . '</option>';
            }
            foreach ($choices as $value => $label) {
                $html .= '<option value="' . esc_attr((string) $value) . '">' . esc_html((string) $label) . '</option>';
            }
            return $html . '</select>';
        };

        $row('instructions', __('Instructions', 'ctrlfield'), '<textarea class="large-text" rows="2" x-model="field.instructions"></textarea>', __('Shown to editors below the label.', 'ctrlfield'));
        $row('required', __('Required', 'ctrlfield'), $check('required', __('The post cannot be saved without a value', 'ctrlfield')));
        $row('options', __('Choices', 'ctrlfield'), '<textarea class="large-text code" rows="5" x-model="field._optionsText"></textarea>', __('One per line. Use "value : Label" to show a different text than the stored value.', 'ctrlfield'));
        $row('allowNull', __('Allow empty', 'ctrlfield'), $check('allowNull', __('No choice selected is allowed', 'ctrlfield')));
        $row('default', __('Default value', 'ctrlfield'), $text('default'));
        $row('placeholder', __('Placeholder', 'ctrlfield'), $text('placeholder'));
        $row('prepend', __('Before the input', 'ctrlfield'), $text('prepend'), __('Fixed text shown before the field, e.g. "R$" or "https://". Not stored.', 'ctrlfield'));
        $row('append', __('After the input', 'ctrlfield'), $text('append'), __('Fixed text shown after the field, e.g. "%" or "px". Not stored.', 'ctrlfield'));
        $row('maxLength', __('Character limit', 'ctrlfield'), $text('maxLength', 'number'), __('Shows a counter and stops at the limit. Empty: no limit.', 'ctrlfield'));
        $row('rows', __('Rows', 'ctrlfield'), $text('rows', 'number'), __('Visible lines. Empty: 5.', 'ctrlfield'));
        $row('min', __('Minimum', 'ctrlfield'), $text('min', 'number'));
        $row('max', __('Maximum', 'ctrlfield'), $text('max', 'number'));
        $row('step', __('Step', 'ctrlfield'), $text('step', 'number'));
        $row('message', __('Message', 'ctrlfield'), $text('message'), __('Text shown next to the checkbox.', 'ctrlfield'));
        $row('closed', __('Start closed', 'ctrlfield'), $check('closed', __('The section is collapsed until opened', 'ctrlfield')), __('An accordion runs until the next accordion or an "Accordion end".', 'ctrlfield'));
        $toolbars = [];
        foreach (array_keys(\CtrlField\Admin\MetaBox\WysiwygEditorSettings::toolbars()) as $name) {
            $toolbars[$name] = ucfirst($name);
        }
        $row('toolbar', __('Toolbar', 'ctrlfield'), $select('toolbar', $toolbars), __('Empty: Full (the theme\'s editor toolbar).', 'ctrlfield'));
        $row('noMedia', __('Media', 'ctrlfield'), $check('noMedia', __('Hide the "Add Media" button', 'ctrlfield')));
        $row('content', __('Message', 'ctrlfield'), '<textarea class="large-text" rows="3" x-model="field.content"></textarea>');
        $row('format', __('Display format', 'ctrlfield'), $text('format'), __('PHP date format, e.g. d/m/Y. Empty: the site\'s format.', 'ctrlfield'));
        $row('postType', __('Post types', 'ctrlfield'), $select('postType', $postTypes, true), __('Empty: all post types.', 'ctrlfield'));
        $row('relatedPostType', __('Post type', 'ctrlfield'), $select('relatedPostType', $postTypes));
        $row('taxonomy', __('Taxonomy', 'ctrlfield'), $select('taxonomy', $taxonomies));
        $row('taxonomies', __('Taxonomies', 'ctrlfield'), $select('taxonomies', $taxonomies, true), __('Terms of these taxonomies can be linked (one tab each).', 'ctrlfield'));
        $row('noAnchors', __('Anchors', 'ctrlfield'), $check('noAnchors', __('Hide the "Anchors" tab (links to #ids on the page)', 'ctrlfield')));
        $row('defaultStyles', __('Default styles', 'ctrlfield'), $text('defaultStyles'), __('Style of a new link by position, comma separated: "primary, outline" — the 1st button primary, the 2nd outline.', 'ctrlfield'));
        $row('icons', __('Icons', 'ctrlfield'), $check('icons', __('Offer an icon (and its side) per link', 'ctrlfield')), __('Off: the site default (a theme can turn it on for every link field).', 'ctrlfield'));
        $row('styles', __('Button styles', 'ctrlfield'), '<textarea class="large-text code" rows="3" x-model="field._stylesText"></textarea>', __('One per line, "value : Label". Empty: no style choice.', 'ctrlfield'));
        $sizes = [];
        foreach (array_merge(get_intermediate_image_sizes(), ['full']) as $size) {
            $sizes[$size] = ucwords(str_replace(['_', '-'], ' ', $size));
        }
        $row('previewSize', __('Preview size', 'ctrlfield'), $select('previewSize', $sizes), __('Image size shown in the editor. Empty: Medium.', 'ctrlfield'));
        $iconLibs = array_map(static fn (array $set): string => $set['label'], \CtrlField\Data\IconLibrary::svgSets())
            + ['dashicons' => __('WordPress (Dashicons)', 'ctrlfield')];
        $row('library', __('Icon library', 'ctrlfield'), $select('library', $iconLibs), __('Empty: all libraries, with an "All" tab.', 'ctrlfield'));
        $row('layout', __('Layout', 'ctrlfield'), $select('layout', [
            'row' => __('Row — labels on the left', 'ctrlfield'), 'table' => __('Table — one column per field', 'ctrlfield'),
        ]), __('Empty: Block — labels above, widths put fields side by side.', 'ctrlfield'));
        $row('placement', __('Tab placement', 'ctrlfield'), $select('placement', ['left' => __('Left — a vertical list', 'ctrlfield')]),
            __('Empty: Top. The first tab of a set decides.', 'ctrlfield'));
        $row('accordionStyle', __('Accordion style', 'ctrlfield'), $select('accordionStyle', [
            'horizontal' => __('Horizontal — panels side by side', 'ctrlfield'), 'side' => __('Side — titles on the left', 'ctrlfield'),
        ]), __('Empty: Stacked. Consecutive accordions follow the first one; horizontal and side keep one open at a time.', 'ctrlfield'));
        $row('themePalette', __('Palette', 'ctrlfield'), $check('themePalette', __("Offer the theme's colours (theme.json)", 'ctrlfield')));
        $row('enableAlpha', __('Transparency', 'ctrlfield'), $check('enableAlpha', __('Allow transparent colours', 'ctrlfield')));
        $row('horizontal', __('Direction', 'ctrlfield'), $check('horizontal', __('Side by side (instead of one per line)', 'ctrlfield')));
        $row('cards', __('Cards', 'ctrlfield'), $check('cards', __('A framed box per choice', 'ctrlfield')), __('Good for a few short options.', 'ctrlfield'));
        $row('toggleAll', __('Select all', 'ctrlfield'), $check('toggleAll', __('Show a "Select all" choice', 'ctrlfield')));
        $row('searchable', __('Search', 'ctrlfield'), $check('searchable', __('Always show the search box', 'ctrlfield')), __('Lists with 8 or more options get it anyway.', 'ctrlfield'));
        $row('appearance', __('Appearance', 'ctrlfield'), $select('appearance', [
            'select' => __('Dropdown', 'ctrlfield'), 'checkbox' => __('Checkboxes', 'ctrlfield'), 'radio' => __('Radio buttons', 'ctrlfield'),
        ]));
        $row('roles', __('Roles', 'ctrlfield'), $select('roles', $roles, true), __('Empty: all users.', 'ctrlfield'));
        $row('multiple', __('Multiple', 'ctrlfield'), $check('multiple', __('Allow more than one', 'ctrlfield')));
        $row('returnFormat', __('Return format', 'ctrlfield'),
            '<template x-if="returnFormats(field)"><select x-model="field.returnFormat"><option value="">' . esc_html__('Default', 'ctrlfield') . '</option>'
            . '<template x-for="(label, value) in returnFormats(field)" :key="value"><option :value="value" x-text="label" :selected="value === field.returnFormat"></option></template></select></template>'
            . '<template x-if="!returnFormats(field)"><input type="text" class="regular-text" x-model="field.returnFormat" placeholder="d/m/Y"></template>',
            __('What templates receive. For dates: a PHP date format.', 'ctrlfield'));
        $row('bidirectional', __('Bidirectional', 'ctrlfield'), $check('bidirectional', __('Also link back from the related posts', 'ctrlfield')));
        $row('buttonLabel', __('Button label', 'ctrlfield'), $text('buttonLabel'), __('Text of the "Add" button. Empty: the default.', 'ctrlfield'));
        $row('minItems', __('Minimum items', 'ctrlfield'), $text('minItems', 'number'));
        $row('maxItems', __('Maximum items', 'ctrlfield'), $text('maxItems', 'number'));
        $row('language', __('Language', 'ctrlfield'), $select('language', [
            'html' => 'HTML', 'css' => 'CSS', 'javascript' => 'JavaScript', 'php' => 'PHP', 'json' => 'JSON',
        ]));
        $row('layouts', __('Layouts', 'ctrlfield'), $this->layoutsEditor(), __('Each layout is one kind of section, with its own fields. Editors pick them with "+ Add".', 'ctrlfield'));
        // Only library groups (no location rules) can be cloned.
        $groupChoices = [];
        foreach (FieldRegistry::all() as $gk => $g) {
            if (JsonGroup::isLibrary($g)) {
                $groupChoices[$gk] = ($g->getTitle() !== '' ? $g->getTitle() : $gk) . ' (' . $gk . ')';
            }
        }
        foreach ($this->repo->all() as $gk => $g) {
            if (! empty($g['library']) && ! isset($groupChoices[$gk])) {
                $groupChoices[$gk] = ($g['title'] !== '' ? $g['title'] : $gk) . ' (' . $gk . ')';
            }
        }
        $row('cloneFrom', __('Clone from', 'ctrlfield'), $groupChoices !== []
            ? $select('cloneFrom', $groupChoices)
            : '<p class="description">' . esc_html__('No library group yet: create a field group with Location "Nowhere on its own — a library group".', 'ctrlfield') . '</p>',
            __('A library group: its fields are inserted here.', 'ctrlfield'));
        $row('clonePrefix', __('Key prefix', 'ctrlfield'), $text('clonePrefix'), __('Prepended to every cloned key. Empty: this field\'s key.', 'ctrlfield'));
        $row('cloneDisplay', __('Display', 'ctrlfield'), $select('cloneDisplay', [
            'seamless' => __('Seamless (the fields appear inline)', 'ctrlfield'),
            'group'    => __('Group (inside a labelled box)', 'ctrlfield'),
        ]));
        $row('fields', __('Sub-fields', 'ctrlfield'), '<button type="button" class="button" @click="enter(index)">'
            . esc_html__('Edit sub-fields', 'ctrlfield') . ' (<span x-text="field.fields.length"></span>)</button>');
        $row('width', __('Width', 'ctrlfield'),
            '<input type="number" class="small-text" min="10" max="100" step="any" list="ctrlf-widths" x-model="field.width"> %'
            . '<datalist id="ctrlf-widths"><option value="25"><option value="33.33"><option value="50"><option value="66.66"><option value="75"></datalist>',
            __('Share of the row, 10–100. Fields whose widths add up to 100 sit side by side. Empty: full width.', 'ctrlfield'));
        $row('adminColumn', __('Admin column', 'ctrlfield'), $check('adminColumn', __('Show as a column in the post list', 'ctrlfield')));
        $row('showInRest', __('REST API', 'ctrlfield'), $check('showInRest', __('Include in the REST API', 'ctrlfield')));
        $row('visibleWhen', __('Show only when', 'ctrlfield'),
            '<select x-model="field._cond.field"><option value="">' . esc_html__('— Always show —', 'ctrlfield') . '</option>'
            . '<template x-for="s in siblings(field)" :key="s._uid"><option :value="s.key" x-text="s.label || s.key" :selected="s.key === field._cond.field"></option></template></select> '
            . '<select x-model="field._cond.operator" x-show="field._cond.field">'
            . '<option value="==">' . esc_html__('is equal to', 'ctrlfield') . '</option>'
            . '<option value="!=">' . esc_html__('is not equal to', 'ctrlfield') . '</option>'
            . '<option value="contains">' . esc_html__('contains', 'ctrlfield') . '</option>'
            . '<option value="empty">' . esc_html__('is empty', 'ctrlfield') . '</option>'
            . '<option value="not_empty">' . esc_html__('is not empty', 'ctrlfield') . '</option>'
            . '<option value=">">' . esc_html__('is greater than', 'ctrlfield') . '</option>'
            . '<option value="<">' . esc_html__('is less than', 'ctrlfield') . '</option>'
            . '</select> '
            . '<input type="text" x-model="field._cond.value" x-show="field._cond.field && ![\'empty\', \'not_empty\'].includes(field._cond.operator)" placeholder="' . esc_attr__('Value', 'ctrlfield') . '">',
            __('Another field of this group decides whether this one is shown.', 'ctrlfield'));
    }

    /**
     * "Template code": how to print this group's fields in a theme, in PHP,
     * Blade, Twig (Timber) or ACF functions.
     */
    private function renderUsage(string $key): void
    {
        $group = FieldRegistry::has($key) ? FieldRegistry::get($key) : null;
        if ($group === null && ($stored = $this->repo->get($key)) !== null && $stored['_errors'] === []) {
            $group = JsonGroup::build($stored);
        }
        if ($group === null) {
            echo '<p>' . esc_html__('Field group not found.', 'ctrlfield') . '</p>';
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab choice, checked against a fixed list below
        $dialect  = isset($_GET['dialect']) ? sanitize_key((string) $_GET['dialect']) : 'php';
        $dialect  = in_array($dialect, TemplateSnippets::DIALECTS, true) ? $dialect : 'php';
        $dialects = [
            'php'   => __('PHP', 'ctrlfield'),
            'blade' => __('Blade', 'ctrlfield'),
            'twig'  => __('Twig (Timber)', 'ctrlfield'),
            'acf'   => __('ACF functions', 'ctrlfield'),
        ];
        $notes = [
            'php'   => __('ctrlfield_get() returns the value as stored, with the field\'s return format applied. Every value is escaped for where it is printed.', 'ctrlfield'),
            'blade' => __('{{ }} escapes; {!! !!} is used only for HTML that is already safe (rich text through wp_kses_post, WordPress image tags).', 'ctrlfield'),
            'twig'  => __('Timber does not escape by default, so the code escapes explicitly (|e). function() calls any WordPress function.', 'ctrlfield'),
            'acf'   => __('For themes migrated from ACF: get_field() and have_rows() work with CtrlField, without ACF installed.', 'ctrlfield'),
        ];
        $code = TemplateSnippets::generate($group, $dialect);
        ?>
        <h1><?php
        /* translators: %s: field group title or key. */
        echo esc_html(sprintf(__('Template code: %s', 'ctrlfield'), $group->getTitle() !== '' ? $group->getTitle() : $key)); ?></h1>
        <p><a href="<?php echo esc_url($this->url()); ?>">&larr; <?php esc_html_e('All field groups', 'ctrlfield'); ?></a></p>
        <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Template language', 'ctrlfield'); ?>">
            <?php foreach ($dialects as $d => $label): ?>
                <a href="<?php echo esc_url($this->url(['action' => 'usage', self::ARG => $key, 'dialect' => $d])); ?>"
                   class="nav-tab<?php echo $d === $dialect ? ' nav-tab-active' : ''; ?>"<?php echo $d === $dialect ? ' aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </nav>
        <p class="description" style="margin-top:12px"><?php echo esc_html($notes[$dialect]); ?></p>
        <p>
            <button type="button" class="button" id="ctrlf-copy-code"
                    data-done="<?php esc_attr_e('Copied', 'ctrlfield'); ?>"
                    onclick="var t=document.getElementById('ctrlf-template-code'),b=this;navigator.clipboard.writeText(t.value).then(function(){b.textContent=b.dataset.done;});"><?php esc_html_e('Copy', 'ctrlfield'); ?></button>
        </p>
        <textarea id="ctrlf-template-code" class="large-text code" rows="<?php echo esc_attr((string) min(40, max(8, substr_count($code, "\n") + 2))); ?>" readonly onclick="this.select()"><?php echo esc_textarea($code); ?></textarea>
        <?php
    }

    /** Flexible content: the list of layouts (label, key, limit) and their fields. */
    private function layoutsEditor(): string
    {
        $label  = esc_attr__('Label', 'ctrlfield');
        $key    = esc_attr__('Key', 'ctrlfield');
        $max    = esc_attr__('Max', 'ctrlfield');
        $edit   = esc_html__('Edit fields', 'ctrlfield');
        $remove = esc_html__('Remove', 'ctrlfield');
        $up     = esc_attr__('Move up', 'ctrlfield');
        $down   = esc_attr__('Move down', 'ctrlfield');
        $add    = esc_html__('Add layout', 'ctrlfield');
        $none   = esc_html__('No layouts yet.', 'ctrlfield');

        return "<div class=\"ctrlf-ge-layouts\">
    <p class=\"description\" x-show=\"!(field.layouts ?? []).length\">{$none}</p>
    <template x-for=\"(layout, l) in field.layouts ?? []\" :key=\"layout._uid\">
        <div class=\"ctrlf-ge-layout\">
            <input type=\"text\" class=\"regular-text\" placeholder=\"{$label}\" aria-label=\"{$label}\" x-model=\"layout.label\" @input=\"layoutLabelChanged(layout)\">
            <input type=\"text\" class=\"code\" placeholder=\"{$key}\" aria-label=\"{$key}\" x-model=\"layout.key\" @input=\"layout._keyTouched = true\" pattern=\"[A-Za-z][A-Za-z0-9_]*\">
            <input type=\"number\" min=\"0\" class=\"small-text\" placeholder=\"{$max}\" aria-label=\"{$max}\" title=\"{$max}\" x-model=\"layout.max\">
            <button type=\"button\" class=\"button\" @click=\"enterLayout(index, l)\">{$edit} (<span x-text=\"layout.fields.length\"></span>)</button>
            <button type=\"button\" class=\"button-link\" @click=\"moveLayout(field, l, -1)\" aria-label=\"{$up}\" title=\"{$up}\">&uarr;</button>
            <button type=\"button\" class=\"button-link\" @click=\"moveLayout(field, l, 1)\" aria-label=\"{$down}\" title=\"{$down}\">&darr;</button>
            <button type=\"button\" class=\"button-link button-link-delete\" @click=\"removeLayout(field, l)\">{$remove}</button>
        </div>
    </template>
    <p><button type=\"button\" class=\"button\" @click=\"addLayout(field)\">+ {$add}</button></p>
</div>";
    }

    /** @param array<string, mixed> $group */
    private function renderCode(array $group): void
    {
        $key     = (string) $group['key'];
        $writer  = new PhpFileWriter();
        $problem = $writer->problem();
        $path    = $writer->path($key);
        $exists  = $writer->exists($key);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display of an action's result
        $error   = isset($_GET['php_error']) ? sanitize_key(wp_unslash((string) $_GET['php_error'])) : '';
        $saved   = isset($_GET['php_saved']);
        // phpcs:enable
        ?>
        <h1><?php
        /* translators: %s: field group title. */
        echo esc_html(sprintf(__('Export PHP: %s', 'ctrlfield'), $group['title'])); ?></h1>
        <p><a href="<?php echo esc_url($this->url()); ?>">&larr; <?php esc_html_e('All field groups', 'ctrlfield'); ?></a></p>
        <?php
        if ($saved) {
            $text = sprintf(
                /* translators: %s: file path */
                __('Saved as %s. Groups defined in code take precedence, so this JSON group is no longer used — delete it when you are done.', 'ctrlfield'),
                $path !== null ? $this->relativePath($path) : $key . '.php'
            );
            echo MessageRenderer::box('success', esc_html($text)); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped
        } elseif ($error !== '' && $error !== PhpFileWriter::ERR_EXISTS) {
            echo MessageRenderer::box('error', esc_html($this->phpProblemText($error))); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped
        }
        ?>
        <div class="ctrlf-php-export" x-data="{ copied: false }">
            <div class="ctrlf-php-export__bar">
                <strong><?php echo esc_html($key . '.php'); ?></strong>
                <button type="button" class="button button-small" @click="navigator.clipboard.writeText($root.querySelector('code').textContent); copied = true; setTimeout(() => copied = false, 1500)">
                    <span x-text="copied ? <?php echo esc_attr(\CtrlField\Admin\Js::json(__('Copied', 'ctrlfield'))); ?> : <?php echo esc_attr(\CtrlField\Admin\Js::json(__('Copy', 'ctrlfield'))); ?>"><?php esc_html_e('Copy', 'ctrlfield'); ?></span>
                </button>
            </div>
            <pre><code><?php echo esc_html(JsonGroup::toPhp($group)); ?></code></pre>
        </div>

        <div class="ctrlf-php-save">
            <h2><?php esc_html_e('Save as PHP file', 'ctrlfield'); ?></h2>
            <?php if ($problem !== null): ?>
                <?php echo MessageRenderer::box('info', esc_html($this->phpProblemText($problem))); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped ?>
            <?php else: ?>
                <p class="description"><?php echo esc_html(sprintf(
                    /* translators: %s: schema folder */
                    __('Writes the code above into the schema folder (%s), which is loaded before JSON groups: the file takes over this group. Values already saved in posts stay, since the keys are the same.', 'ctrlfield'),
                    $this->relativePath((string) $writer->directory())
                )); ?></p>
                <?php if ($exists): ?>
                    <?php
                    $text = sprintf(
                        /* translators: %s: file path */
                        __('%s already exists. Saving replaces it — changes made to that file by hand are lost.', 'ctrlfield'),
                        $this->relativePath((string) $path)
                    );
                    echo MessageRenderer::box('warning', esc_html($text)); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped
                    ?>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                    <?php if ($exists): ?>onsubmit="return confirm(<?php echo esc_attr(\CtrlField\Admin\Js::json(__('Replace the existing file?', 'ctrlfield'))); ?>)"<?php endif; ?>>
                    <input type="hidden" name="action" value="ctrlfield_save_field_group_php">
                    <input type="hidden" name="<?php echo esc_attr(self::ARG); ?>" value="<?php echo esc_attr($key); ?>">
                    <?php if ($exists): ?><input type="hidden" name="overwrite" value="1"><?php endif; ?>
                    <?php wp_nonce_field('ctrlfield_save_field_group_php_' . $key); ?>
                    <p><label><input type="checkbox" name="remove_json" value="1" checked> <?php esc_html_e('Then delete this JSON group (the file replaces it)', 'ctrlfield'); ?></label></p>
                    <p><button type="submit" class="button button-primary"><?php echo esc_html($exists ? __('Replace PHP file', 'ctrlfield') : __('Save as PHP file', 'ctrlfield')); ?></button></p>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    private function phpProblemText(string $code): string
    {
        return match ($code) {
            PhpFileWriter::ERR_DISABLED     => __('File changes are turned off on this site (DISALLOW_FILE_MODS). Copy the code into your schema folder instead.', 'ctrlfield'),
            PhpFileWriter::ERR_NO_FOLDER    => __('No schema folder is set up. Define CTRLFIELD_SCHEMA_PATH in wp-config.php (or add a folder with the ctrlfield/schema_paths filter) to save groups as PHP files.', 'ctrlfield'),
            PhpFileWriter::ERR_NOT_WRITABLE => __('The schema folder is not writable by WordPress. Copy the code into it instead.', 'ctrlfield'),
            PhpFileWriter::ERR_INVALID      => __('The generated code could not be checked, so it was not written.', 'ctrlfield'),
            PhpFileWriter::ERR_NOT_ALLOWED  => __('Writing PHP files from the admin is turned off here (DISALLOW_FILE_EDIT, or a network site without super admin rights). Copy the code into your schema folder instead.', 'ctrlfield'),
            PhpFileWriter::ERR_NOT_OURS     => __('A file with this name already exists and was not saved from here, so it was left untouched. Rename the group key, or move the file.', 'ctrlfield'),
            default                         => __('The file could not be written.', 'ctrlfield'),
        };
    }

    // -------------------------------------------------------------------------
    // Handlers
    // -------------------------------------------------------------------------

    public function handleSave(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You do not have permission to do this.', 'ctrlfield'), 403);
        }
        check_admin_referer('ctrlfield_save_field_group');

        $raw         = json_decode(wp_unslash((string) ($_POST['group_json'] ?? '')), true);
        $previousKey = sanitize_key(wp_unslash((string) ($_POST['previous_key'] ?? '')));
        $previousKey = $previousKey !== '' ? $previousKey : null;

        [$group, $errors] = JsonGroup::normalize(is_array($raw) ? $raw : []);
        $key = (string) $group['key'];

        // Clone fields must point at an existing library group (registered, or saved here as one).
        if ($errors === []) {
            $saved  = $this->repo->all();
            $errors = array_values(JsonGroup::cloneProblems($group, static function (string $source) use ($saved): ?\CtrlField\Builder\FieldGroup {
                if (isset($saved[$source]) && ! empty($saved[$source]['library'])) {
                    return \CtrlField\Builder\FieldGroup::make($source); // a library group made here
                }
                return FieldRegistry::has($source) ? FieldRegistry::get($source) : null;
            }));
        }

        if ($errors === [] && $key !== $previousKey) {
            if ($this->repo->get($key) !== null) {
                // translators: %s: the duplicate field group key.
                $errors[] = sprintf(__('Another field group already uses the key "%s".', 'ctrlfield'), $key);
            } elseif (FieldRegistry::has($key) && ! in_array($key, FieldGroupsServiceProvider::registered(), true)) {
                // translators: %s: the duplicate field group key.
                $errors[] = sprintf(__('A field group defined in code already uses the key "%s".', 'ctrlfield'), $key);
            }
        }

        if ($errors !== []) {
            set_transient(self::ERRORS_TX . get_current_user_id(), [
                'errors' => $errors,
                'input'  => is_array($raw) ? $raw : $group,
            ], 300);
            $args = $previousKey !== null ? ['action' => 'edit', self::ARG => $previousKey] : ['action' => 'new'];
            wp_safe_redirect($this->url($args));
            exit;
        }

        $where = $this->repo->save($group, $previousKey);
        wp_safe_redirect($this->url([
            'action'  => 'edit',
            self::ARG => $key,
            'saved'   => $where,
        ]));
        exit;
    }

    public function handleSavePhp(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You do not have permission to do this.', 'ctrlfield'), 403);
        }
        $key = sanitize_key(wp_unslash((string) ($_POST[self::ARG] ?? '')));
        check_admin_referer('ctrlfield_save_field_group_php_' . $key);

        $group = $this->repo->get($key);
        if ($group === null) {
            wp_safe_redirect($this->url());
            exit;
        }

        try {
            $path = (new PhpFileWriter())->write($key, JsonGroup::toPhp($group), ! empty($_POST['overwrite']));
        } catch (\RuntimeException $e) {
            wp_safe_redirect($this->url(['action' => 'code', self::ARG => $key, 'php_error' => $e->getMessage()]));
            exit;
        }

        if (! empty($_POST['remove_json'])) {
            $this->repo->delete($key);
            wp_safe_redirect($this->url(['php_moved' => $key]));
            exit;
        }
        wp_safe_redirect($this->url(['action' => 'code', self::ARG => $key, 'php_saved' => 1]));
        exit;
    }

    public function handleDelete(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You do not have permission to do this.', 'ctrlfield'), 403);
        }

        $key = sanitize_key(wp_unslash((string) ($_GET[self::ARG] ?? '')));
        check_admin_referer('ctrlfield_delete_field_group_' . $key);

        $this->repo->delete($key);
        wp_safe_redirect($this->url(['deleted' => 1]));
        exit;
    }

    // -------------------------------------------------------------------------
    // Choices
    // -------------------------------------------------------------------------

    /** @return array<string, array{label: string, settings: list<string>, pro: bool, available: bool}> */
    private function typesConfig(): array
    {
        $labels = $this->typeLabels();
        $out    = [];
        foreach (JsonGroup::TYPES as $type => [, , $pro]) {
            $out[$type] = [
                'label'     => $labels[$type] ?? $type,
                'settings'  => JsonGroup::settingsFor($type),
                'pro'       => $pro,
                'available' => ! $pro || Field::hasProFactory($type),
            ];
        }

        return $out;
    }

    /** @return array<string, array<string, string>> type => [format => label]; dates take a free format */
    private function returnFormats(): array
    {
        $id     = __('ID', 'ctrlfield');
        $url    = __('URL', 'ctrlfield');
        $arr    = __('Array', 'ctrlfield');
        $obj    = __('Object', 'ctrlfield');
        $choice = ['value' => __('Value', 'ctrlfield'), 'label' => __('Label', 'ctrlfield'), 'array' => __('Value and label', 'ctrlfield')];

        return [
            'image'         => ['array' => $arr, 'url' => $url, 'id' => $id],
            'file'          => ['array' => $arr, 'url' => $url, 'id' => $id],
            'gallery'       => ['array' => $arr, 'url' => $url, 'id' => $id],
            'select'        => $choice,
            'radio'         => $choice,
            'checkbox'      => $choice,
            'button_group'  => $choice,
            'link'          => ['array' => $arr, 'url' => $url],
            'post_object'   => ['object' => $obj, 'id' => $id],
            'relationship'  => ['object' => $obj, 'id' => $id],
            'taxonomy_term' => ['id' => $id, 'object' => $obj],
            'user'          => ['array' => $arr, 'object' => $obj, 'id' => $id],
        ];
    }

    /** @return array<string, string> */
    private function typeLabels(): array
    {
        return [
            'text' => __('Text', 'ctrlfield'), 'textarea' => __('Text Area', 'ctrlfield'), 'number' => __('Number', 'ctrlfield'),
            'email' => __('Email', 'ctrlfield'), 'url' => __('URL', 'ctrlfield'), 'password' => __('Password', 'ctrlfield'),
            'wysiwyg' => __('WYSIWYG Editor', 'ctrlfield'), 'range' => __('Range', 'ctrlfield'),
            'select' => __('Select', 'ctrlfield'), 'radio' => __('Radio Buttons', 'ctrlfield'), 'checkbox' => __('Checkboxes', 'ctrlfield'),
            'button_group' => __('Button Group', 'ctrlfield'), 'true_false' => __('True / False', 'ctrlfield'),
            'date' => __('Date', 'ctrlfield'), 'datetime' => __('Date and Time', 'ctrlfield'), 'time' => __('Time', 'ctrlfield'),
            'color' => __('Color', 'ctrlfield'), 'image' => __('Image', 'ctrlfield'), 'file' => __('File', 'ctrlfield'),
            'link' => __('Link', 'ctrlfield'), 'oembed' => __('oEmbed', 'ctrlfield'), 'page_link' => __('Page Link', 'ctrlfield'),
            'post_object' => __('Post Object', 'ctrlfield'), 'relationship' => __('Relationship', 'ctrlfield'),
            'taxonomy_term' => __('Taxonomy', 'ctrlfield'), 'user' => __('User', 'ctrlfield'), 'map' => __('Map', 'ctrlfield'),
            'icon' => __('Icon', 'ctrlfield'), 'code' => __('Code', 'ctrlfield'), 'group' => __('Group', 'ctrlfield'),
            'tab' => __('Tab', 'ctrlfield'), 'message' => __('Message', 'ctrlfield'), 'separator' => __('Separator', 'ctrlfield'),
            'repeater' => __('Repeater', 'ctrlfield'), 'gallery' => __('Gallery', 'ctrlfield'),
            'flexible_content' => __('Flexible Content', 'ctrlfield'), 'clone' => __('Clone', 'ctrlfield'),
            'accordion' => __('Accordion', 'ctrlfield'), 'accordion_end' => __('Accordion end', 'ctrlfield'),
        ];
    }

    /** @return array<string, list<string>> */
    private function typeCategories(): array
    {
        return [
            __('Basic', 'ctrlfield')      => ['text', 'textarea', 'number', 'range', 'email', 'url', 'password'],
            __('Content', 'ctrlfield')    => ['image', 'file', 'wysiwyg', 'oembed', 'gallery'],
            __('Choice', 'ctrlfield')     => ['select', 'checkbox', 'radio', 'button_group', 'true_false'],
            __('Relational', 'ctrlfield') => ['link', 'post_object', 'page_link', 'relationship', 'taxonomy_term', 'user'],
            __('Advanced', 'ctrlfield')   => ['date', 'datetime', 'time', 'color', 'map', 'icon', 'code'],
            __('Layout', 'ctrlfield')     => ['group', 'repeater', 'flexible_content', 'clone', 'tab', 'accordion', 'accordion_end', 'message', 'separator'],
        ];
    }

    /** @return array<string, string> */
    private function locationParams(): array
    {
        return [
            'post_type'         => __('Post type', 'ctrlfield'),
            'page_template'     => __('Page template', 'ctrlfield'),
            'page_type'         => __('Page type', 'ctrlfield'),
            'post_parent'       => __('Parent (post ID)', 'ctrlfield'),
            'post_status'       => __('Post status', 'ctrlfield'),
            'post_format'       => __('Post format', 'ctrlfield'),
            'post_term'         => __('Post term (taxonomy:slug)', 'ctrlfield'),
            'post'              => __('Post (ID)', 'ctrlfield'),
            'taxonomy'          => __('Taxonomy term screen', 'ctrlfield'),
            'options_page'      => __('Options page', 'ctrlfield'),
            'context'           => __('Other screen', 'ctrlfield'),
            'user_role'         => __('Edited user role', 'ctrlfield'),
            'current_user_role' => __('Current user role', 'ctrlfield'),
            'current_user_can'  => __('Current user capability', 'ctrlfield'),
        ];
    }

    /** @return array<string, array<string, string>> param => [value => label] */
    private function locationChoices(): array
    {
        $templates = ['default' => __('Default template', 'ctrlfield')];
        foreach (wp_get_theme()->get_page_templates(null, 'page') as $file => $name) {
            $templates[$file] = $name;
        }
        if (function_exists('get_block_templates')) {
            foreach (get_block_templates(['post_type' => 'page']) as $tpl) {
                $templates[$tpl->slug] = $tpl->title !== '' ? $tpl->title : $tpl->slug;
            }
        }

        $formats = ['standard' => __('Standard', 'ctrlfield')] + get_post_format_strings();

        $options = [];
        foreach (OptionsPage::all() as $key => $page) {
            $options[$key] = $page->getTitle();
        }

        $roles = wp_roles()->get_names();

        $statuses = [];
        foreach (get_post_stati(['internal' => false], 'objects') as $name => $obj) {
            $statuses[$name] = (string) $obj->label;
        }

        return array_filter([
            'post_type'         => $this->postTypeChoices(),
            'page_template'     => $templates,
            'page_type'         => [
                'front_page' => __('Front page', 'ctrlfield'), 'posts_page' => __('Posts page', 'ctrlfield'),
                'top_level'  => __('Top level (no parent)', 'ctrlfield'), 'parent' => __('Parent (has children)', 'ctrlfield'),
                'child'      => __('Child (has parent)', 'ctrlfield'),
            ],
            'post_status'       => $statuses,
            'post_format'       => $formats,
            'taxonomy'          => $this->taxonomyChoices(),
            'options_page'      => $options,
            'context'           => [
                'user_profile' => __('User profile', 'ctrlfield'), 'comment' => __('Comment', 'ctrlfield'),
                'nav_menu_item' => __('Menu item', 'ctrlfield'), 'dashboard_widget' => __('Dashboard widget', 'ctrlfield'),
            ],
            'user_role'         => $roles,
            'current_user_role' => $roles,
        ]);
    }

    /** @return array<string, string> */
    private function postTypeChoices(): array
    {
        $out = [];
        foreach (get_post_types(['show_ui' => true], 'objects') as $name => $pt) {
            if (! in_array($name, ['wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_font_family', 'wp_global_styles'], true)) {
                $out[$name] = (string) $pt->labels->singular_name;
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    private function taxonomyChoices(): array
    {
        $out = [];
        foreach (get_taxonomies(['show_ui' => true], 'objects') as $tax) {
            $out[(string) $tax->name] = (string) $tax->labels->singular_name;
        }

        return $out;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** @param list<array{key: string, operator: string, value: string}> $rules */
    private function locationSummary(array $rules): string
    {
        $params = $this->locationParams();
        $parts  = [];
        foreach ($rules as $r) {
            $parts[] = ($params[$r['key']] ?? $r['key']) . ' ' . ($r['operator'] === '!=' ? '≠' : '=') . ' ' . $r['value'];
        }

        return $parts === [] ? '—' : implode(' · ', $parts);
    }

    /** ACF field groups in the database (ACF active or not) or in acf-json folders. */
    private function hasAcfGroups(): bool
    {
        global $wpdb;
        $inDb = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'acf-field-group' AND post_status <> 'trash'");

        return $inDb > 0
            || (glob(get_stylesheet_directory() . '/acf-json/group_*.json') ?: []) !== []
            || (glob(get_template_directory() . '/acf-json/group_*.json') ?: []) !== [];
    }

    private function relativePath(string $path): string
    {
        return str_starts_with($path, ABSPATH) ? substr($path, strlen(ABSPATH)) : $path;
    }

    private function renderNotice(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display of an action's result
        $text = match (true) {
            isset($_GET['saved'])     => $_GET['saved'] === FieldGroupRepository::SOURCE_OPTION
                ? __('Field group saved in the database (the JSON folder is not writable).', 'ctrlfield')
                : __('Field group saved.', 'ctrlfield'),
            isset($_GET['php_moved']) => sprintf(
                /* translators: %s: file name */
                __('Saved as %s in the schema folder; the JSON group was deleted. The group is now defined in code.', 'ctrlfield'),
                sanitize_key(wp_unslash((string) $_GET['php_moved'])) . '.php'
            ),
            isset($_GET['deleted'])   => __('Field group deleted.', 'ctrlfield'),
            isset($_GET['model'])     => sprintf(
                /* translators: %s: post type key */
                __('Content model created: the post type "%s", its taxonomies and this field group. Add the fields below and save.', 'ctrlfield'),
                sanitize_key(wp_unslash((string) $_GET['model']))
            ),
            default                   => '',
        };
        // phpcs:enable
        if ($text === '') {
            return;
        }
        // The plugin's own message (a WP .notice would be moved above the page title).
        echo MessageRenderer::dismissible('success', esc_html($text)); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped
    }

    /** @return array{errors?: list<string>, input?: array<string, mixed>} */
    private function takeErrors(): array
    {
        $tx   = self::ERRORS_TX . get_current_user_id();
        $data = get_transient($tx);
        delete_transient($tx);

        return is_array($data) ? $data : [];
    }

    /** @param array<string, string|int> $args */
    private function url(array $args = []): string
    {
        return add_query_arg(array_merge(['page' => self::SLUG], $args), admin_url('admin.php'));
    }

    private function deleteUrl(string $key): string
    {
        return wp_nonce_url(
            add_query_arg(['action' => 'ctrlfield_delete_field_group', self::ARG => $key], admin_url('admin-post.php')),
            'ctrlfield_delete_field_group_' . $key
        );
    }
}
