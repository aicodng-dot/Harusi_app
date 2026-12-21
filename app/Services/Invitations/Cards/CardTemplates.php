<?php

namespace App\Services\Invitations\Cards;

/**
 * Workflow 04 template library: the 27 supplied invitation designs prepared as layered,
 * editable templates. Each definition (resources/invitation-templates/<id>.json) keeps the
 * design's exact original pixel size; its clean background artwork, sample photographs and
 * thumbnails live in public/assets/invitation/templates/<id>/. Element coordinates are in
 * original card pixels, the one coordinate system shared by the website, Android and the
 * GD renderer.
 */
class CardTemplates
{
    public const ASSET_DIRECTORY = 'assets/invitation/templates';

    /** Gallery filters (the workflow 04 reference: All / Wedding / Send-off / Other). */
    public const CATEGORIES = ['wedding', 'send_off', 'other'];

    /** @var array<string, array>|null */
    private static ?array $cache = null;

    /** @return array<string, array> id => definition, in gallery order */
    public static function all(): array
    {
        if (self::$cache === null) {
            $templates = [];
            foreach (glob(resource_path('invitation-templates/*.json')) ?: [] as $file) {
                $definition = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
                $templates[$definition['id']] = $definition;
            }
            uasort($templates, fn (array $a, array $b) => [$a['order'], $a['id']] <=> [$b['order'], $b['id']]);
            self::$cache = $templates;
        }

        return self::$cache;
    }

    public static function isValid(mixed $id): bool
    {
        return is_string($id) && array_key_exists($id, self::all());
    }

    public static function get(string $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    public static function assetPath(string $id, string $file): ?string
    {
        if (! self::isValid($id) || preg_match('/\A[a-z0-9_-]{1,40}\.(jpg|webp|png)\z/', $file) !== 1) {
            return null;
        }
        $path = public_path(self::ASSET_DIRECTORY.'/'.$id.'/'.$file);

        return is_file($path) ? $path : null;
    }

    public static function assetUrl(string $id, string $file): string
    {
        return asset(self::ASSET_DIRECTORY.'/'.$id.'/'.$file).'?v='.self::version();
    }

    /** Changes whenever any definition changes, so clients can cache assets safely. */
    public static function version(): string
    {
        static $version = null;
        if ($version === null) {
            $hash = hash_init('sha256');
            foreach (glob(resource_path('invitation-templates/*.json')) ?: [] as $file) {
                hash_update($hash, (string) filemtime($file).basename($file).filesize($file));
            }
            $version = substr(hash_final($hash), 0, 10);
        }

        return $version;
    }

    /** Gallery entry without the element list (names in the customer's language). */
    public static function summary(array $template, string $language): array
    {
        return [
            'id' => $template['id'],
            'name' => $template['name'][$language] ?? $template['name']['en'],
            'category' => $template['category'],
            'width' => $template['width'],
            'height' => $template['height'],
            'thumb' => self::assetUrl($template['id'], 'thumb.webp'),
            'preview' => self::assetUrl($template['id'], 'preview.webp'),
            'background' => self::assetUrl($template['id'], 'background.jpg'),
            'color' => $template['color'] ?? '#f4f1ea',
        ];
    }

    /** Test seam: forget the parsed definitions. */
    public static function flush(): void
    {
        self::$cache = null;
    }
}
