<?php

declare(strict_types=1);

namespace CtrlField\Core\Pipeline\Stages;

use CtrlField\Core\Pipeline\Contracts\StageInterface;
use CtrlField\Core\Pipeline\PipelineContext;
use CtrlField\Core\Pipeline\Traits\BuildsFieldMap;
use CtrlField\Data\FlexRows;
use CtrlField\Fields\Contracts\FieldSanitizerInterface;
use CtrlField\Fields\Contracts\FlexibleContentInterface;
use CtrlField\Fields\Contracts\NestedFieldInterface;
use CtrlField\Fields\FieldDefinition;
use CtrlField\Fields\Types\UserField;
use CtrlField\Enums\FieldType;
use CtrlField\Fields\Sanitizers\ColorSanitizer;
use CtrlField\Fields\Sanitizers\DateSanitizer;
use CtrlField\Fields\Sanitizers\DateTimeSanitizer;
use CtrlField\Fields\Sanitizers\LinkSanitizer;
use CtrlField\Fields\Sanitizers\OembedSanitizer;
use CtrlField\Fields\Sanitizers\RangeSanitizer;
use CtrlField\Fields\Sanitizers\TimeSanitizer;
use CtrlField\Storage\Contracts\StorageAdapterInterface;

class SanitizationStage implements StageInterface
{
    use BuildsFieldMap;

    public const NAME = 'sanitization';

    public function __construct(
        private readonly StorageAdapterInterface $adapter
    ) {}

    public function handle(PipelineContext $context): void
    {
        $fieldMap  = self::buildFieldMap($context->fieldGroups);
        $sanitized = [];
        $indexed   = [];

        foreach ($context->fields as $key => $value) {
            $definition = $fieldMap[$key] ?? null;
            $type       = $definition?->getType() ?? FieldType::TEXT;

            // Pro fields provide their own sanitizer via FieldSanitizerInterface.
            if ($definition instanceof FieldSanitizerInterface) {
                $sanitized[$key] = $definition->sanitizeForStorage($value);
            } else {
                $sanitized[$key] = self::sanitize($value, $type, $definition);
            }

            if ($definition?->isIndex() === true) {
                $indexed[$key] = $sanitized[$key];
            }
        }

        // Preserve hidden fields (visible_when): merge existing stored data first,
        // then overwrite with the current sanitized payload.
        // Fields absent from the current payload are untouched (never silently deleted).
        $existing = $this->adapter->load($context->postId) ?? [];

        $context->fields        = array_merge($existing, $sanitized);
        $context->indexedFields = $indexed;
    }

    /**
     * Entry point for external callers (e.g. CsvImporter) that need to sanitize
     * a single value outside of the full pipeline.
     */
    public static function sanitizeField(mixed $value, FieldDefinition $definition): mixed
    {
        if ($definition instanceof FieldSanitizerInterface) {
            return $definition->sanitizeForStorage($value);
        }

        return self::sanitize($value, $definition->getType(), $definition);
    }

    private static function sanitize(mixed $value, FieldType $type, ?FieldDefinition $definition = null): mixed
    {
        return match ($type) {
            FieldType::TEXT     => self::sanitizeText((string) $value),
            // Stored as typed (like ACF): stripping tags or whitespace would change the password.
            FieldType::PASSWORD => is_scalar($value) ? str_replace("\0", '', (string) $value) : '',
            FieldType::TEXTAREA => self::sanitizeTextarea((string) $value),
            FieldType::EMAIL    => self::sanitizeEmail((string) $value),
            FieldType::URL      => self::sanitizeUrl((string) $value),
            FieldType::WYSIWYG  => self::sanitizeHtml((string) $value),
            FieldType::NUMBER   => $value,
            FieldType::IMAGE,
            FieldType::FILE     => (int) $value,
            FieldType::SELECT,
            FieldType::RADIO    => self::sanitizeText((string) $value),
            FieldType::CHECKBOX => is_array($value)
                ? array_map(static fn(mixed $v) => self::sanitizeText((string) $v), $value)
                : [],
            FieldType::GROUP    => self::sanitizeGroup($value, $definition),
            FieldType::REPEATER => self::sanitizeRepeater($value, $definition),
            FieldType::FLEXIBLE_CONTENT => self::sanitizeFlexible($value, $definition),
            FieldType::POST_OBJECT,
            FieldType::PAGE_LINK,
            FieldType::TAXONOMY_TERM,
            FieldType::RELATIONSHIP,
            FieldType::GALLERY,
            FieldType::MAP,
            FieldType::CLONE    => is_array($value) ? $value : [],
            FieldType::COMPUTED   => $value, // passthrough — value set by ComputedFieldsStage
            // "false", "no", "off", "0" and "" are false — (bool) "false" is true in PHP.
            FieldType::TRUE_FALSE => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
            FieldType::DATE     => (new DateSanitizer())->sanitize($value),
            FieldType::TIME     => (new TimeSanitizer())->sanitize($value),
            FieldType::DATETIME => (new DateTimeSanitizer())->sanitize($value),
            FieldType::COLOR    => (new ColorSanitizer())->sanitize($value),
            FieldType::LINK     => LinkSanitizer::forField($definition)->sanitizeValue($value),
            FieldType::RANGE    => (new RangeSanitizer())->sanitize($value),
            FieldType::OEMBED   => (new OembedSanitizer())->sanitize($value),
            // C-3: Button Group — single string value
            FieldType::BUTTON_GROUP => self::sanitizeText((string) $value),
            // C-4: User — single int or array of ints
            FieldType::USER => self::sanitizeUsers($value, $definition),
            // C-5: Icon — string like "dashicons-admin-home"
            // Icon = CSS class names only; anything else could break out of class="…".
            // "dashicons-…", "lucide:…", or class names (older values).
            FieldType::ICON => \CtrlField\Data\IconLibrary::isValid($value) || preg_match('/^[a-z0-9_-]+(?: [a-z0-9_-]+)*$/i', trim((string) $value)) ? trim((string) $value) : '',
            // C-6: Code — strip all tags; stored as text, escaped on output
            FieldType::CODE => function_exists('sanitize_textarea_field')
                ? sanitize_textarea_field((string) $value)
                : wp_strip_all_tags((string) $value),
            // C-1 / C-2: UI-only fields — never appear in payload, passthrough
            FieldType::TAB,
            FieldType::ACCORDION,
            FieldType::ACCORDION_END,
            FieldType::MESSAGE,
            FieldType::SEPARATOR => $value,
        };
    }

    /**
     * Sanitizes a GROUP value by iterating each sub-field according to its schema type.
     * Unknown keys (not in schema) are stripped.
     *
     * @param  array<string, mixed> $subMap
     * @return array<string, mixed>
     */
    private static function sanitizeGroup(mixed $value, ?FieldDefinition $definition): array
    {
        if (! is_array($value)) {
            return [];
        }

        if (! ($definition instanceof NestedFieldInterface)) {
            // No schema available — fall back to text-sanitizing all string leaves.
            return self::sanitizeFallback($value);
        }

        $subMap    = self::buildSubMap($definition->getFields());
        $sanitized = [];

        foreach ($value as $key => $subValue) {
            $subDef = $subMap[$key] ?? null;
            if ($subDef === null) {
                continue; // strip unknown keys
            }

            if ($subDef instanceof FieldSanitizerInterface) {
                $sanitized[$key] = $subDef->sanitizeForStorage($subValue);
            } else {
                $sanitized[$key] = self::sanitize($subValue, $subDef->getType(), $subDef);
            }
        }

        return $sanitized;
    }

    /**
     * Sanitizes a REPEATER value by sanitizing each row as a group.
     *
     * @return list<array<string, mixed>>
     */
    private static function sanitizeRepeater(mixed $value, ?FieldDefinition $definition): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(
            array_map(
                static fn(mixed $row) => self::sanitizeGroup($row, $definition),
                $value
            )
        );
    }

    /**
     * Sanitizes FLEXIBLE_CONTENT rows: each sub-field by the type its layout
     * declares; keys a layout does not declare are dropped.
     *
     * @return list<array<string, mixed>>
     */
    private static function sanitizeFlexible(mixed $value, ?FieldDefinition $definition): array
    {
        if (! is_array($value)) {
            return [];
        }

        $rows = [];
        foreach ($value as $row) {
            if (! is_array($row)) {
                continue;
            }
            $layout = is_string($row['_layout'] ?? null) ? $row['_layout'] : '';
            $clean  = ['_layout' => $layout];
            if (is_string($row['_instance_id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $row['_instance_id'])) {
                $clean['_instance_id'] = $row['_instance_id'];
            }
            if (FlexRows::isHidden($row)) {
                $clean[FlexRows::HIDDEN] = true; // hidden on the site, values kept
            }

            $fields = $definition instanceof FlexibleContentInterface ? $definition->getLayoutFields($layout) : [];
            foreach ($fields as $key => $subDef) {
                if (! array_key_exists($key, $row)) {
                    continue;
                }
                if ($row[$key] === null) {
                    $clean[$key] = null; // not filled in: stays as stored
                    continue;
                }
                $clean[$key] = $subDef instanceof FieldSanitizerInterface
                    ? $subDef->sanitizeForStorage($row[$key])
                    : self::sanitize($row[$key], $subDef->getType(), $subDef);
            }
            $rows[] = $clean;
        }

        return $rows;
    }

    /**
     * Fallback for nested arrays without schema: text-sanitize every string leaf.
     *
     * @param  array<mixed, mixed> $arr
     * @return array<mixed, mixed>
     */
    private static function sanitizeFallback(array $arr): array
    {
        $out = [];
        foreach ($arr as $k => $v) {
            $out[$k] = is_array($v)
                ? self::sanitizeFallback($v)
                : self::sanitizeText((string) $v);
        }
        return $out;
    }

    /**
     * @param  array<int, \CtrlField\Fields\FieldDefinition> $fields
     * @return array<string, \CtrlField\Fields\FieldDefinition>
     */
    private static function buildSubMap(array $fields): array
    {
        $map = [];
        foreach ($fields as $field) {
            $map[$field->getKey()] = $field;
        }
        return $map;
    }

    /** Like text, but keeps line breaks (sanitize_text_field() collapses them). */
    private static function sanitizeTextarea(string $value): string
    {
        if (function_exists('sanitize_textarea_field')) {
            return sanitize_textarea_field($value);
        }
        return htmlspecialchars(wp_strip_all_tags(trim($value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Keeps only users that exist and, when the field restricts roles, have one
     * of them (the picker only offers those; a crafted request could send any id).
     *
     * @return int|list<int>
     */
    private static function sanitizeUsers(mixed $value, ?FieldDefinition $definition): int|array
    {
        $roles = $definition instanceof UserField ? $definition->getRoles() : [];
        $valid = static function (int $id) use ($roles): bool {
            if ($id <= 0) {
                return false;
            }
            if (! function_exists('get_userdata')) {
                return true;
            }
            $user = get_userdata($id);
            return $user !== false && ($roles === [] || array_intersect($roles, (array) $user->roles) !== []);
        };

        if (is_array($value)) {
            return array_values(array_filter(array_map('intval', $value), $valid));
        }

        $id = (int) $value;
        return $valid($id) ? $id : 0;
    }

    private static function sanitizeText(string $value): string
    {
        if (function_exists('sanitize_text_field')) {
            return sanitize_text_field($value);
        }
        return htmlspecialchars(wp_strip_all_tags(trim($value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function sanitizeEmail(string $value): string
    {
        if (function_exists('sanitize_email')) {
            return sanitize_email($value);
        }
        $filtered = filter_var(trim($value), FILTER_SANITIZE_EMAIL);
        return is_string($filtered) ? $filtered : '';
    }

    private static function sanitizeUrl(string $value): string
    {
        if (function_exists('esc_url_raw')) {
            return esc_url_raw($value);
        }
        $filtered = filter_var(trim($value), FILTER_SANITIZE_URL);
        return is_string($filtered) ? $filtered : '';
    }

    private static function sanitizeHtml(string $value): string
    {
        if (function_exists('wp_kses_post')) {
            return wp_kses_post($value);
        }
        return strip_tags($value, ['p', 'br', 'strong', 'em', 'ul', 'ol', 'li', 'a', 'h1', 'h2', 'h3', 'h4']); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- keeps the allowed tags; fallback without wp_kses
    }
}
