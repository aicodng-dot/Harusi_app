<?php

namespace App\Support;

/**
 * Customer event types (Workflow 02). New events use CREATABLE; events created
 * earlier as "other" keep displaying and editing normally.
 */
final class EventTypes
{
    public const CREATABLE = ['wedding', 'send_off', 'kitchen_party', 'corporate', 'anniversary'];

    /** Every value an existing customer event may hold. */
    public const KNOWN = [...self::CREATABLE, 'other'];

    /** Category artwork shared with the website (public/assets/reference_ui/04_Choose_Event_Type). */
    private const COVERS = [
        'wedding' => 'Wedding',
        'send_off' => 'Send_Off',
        'kitchen_party' => 'Kitchen_Party',
        'other' => 'Other_Celebration',
    ];

    private function __construct() {}

    public static function isCreatable(mixed $type): bool
    {
        return is_string($type) && in_array($type, self::CREATABLE, true);
    }

    public static function isKnown(mixed $type): bool
    {
        return is_string($type) && in_array($type, self::KNOWN, true);
    }

    /** Public path of the category photo, or null when the type is shown with its icon. */
    public static function cover(?string $type): ?string
    {
        $name = self::COVERS[$type ?? ''] ?? null;

        return $name === null ? null : 'assets/reference_ui/04_Choose_Event_Type/04_Choose_Event_Type_'.$name.'.webp';
    }

    /**
     * The invitation family whose wording, default template and design category apply.
     * Corporate events and anniversaries use the general celebration family until
     * their own invitation wording exists.
     */
    public static function invitationFamily(?string $type): string
    {
        return match ($type) {
            'wedding', 'send_off', 'kitchen_party', 'other' => $type,
            'corporate', 'anniversary' => 'other',
            default => 'wedding',
        };
    }
}
