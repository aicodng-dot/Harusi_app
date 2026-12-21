<?php

namespace App\Services\Invitations\Cards;

use App\Services\Invitations\InvitationDesign;
use App\Services\Invitations\InvitationFonts;
use App\Services\Invitations\InvitationWording;
use Carbon\Carbon;
use Throwable;

/**
 * The one layered invitation-design document (schema 2) shared by the website editor,
 * the native Android editor and the GD renderer.
 *
 *   {schema: 2, template: "<id>"|"upload", w, h, lang, bg: {src, tint, tintA},
 *    els: [element...], parked: [...]}
 *
 * Coordinates are original card pixels; w/h never change for a template. Elements are
 * drawn in array order, except guest elements (guest name, pass, entries, code) and the
 * QR code, which are always drawn last so nothing can cover the QR code.
 *
 *   text   x y w h rot role text font weight size color align lh ls upper min sample edited bg bgA
 *   photo  x y w h rot src zoom fx fy shape radius fade[l,t,r,b] gray
 *   shape  x y w h rot shape fill stroke strokeW radius
 *   qr     x y w h(=w)            (exactly one; cannot be removed, rotated or shrunk below QR_MIN)
 *
 * Text layout (wrap, auto-fit, baseline) is defined once in CardText and mirrored by the
 * JavaScript and Java editors.
 */
class CardDocument
{
    public const SCHEMA = 2;

    public const UPLOAD = 'upload';

    public const MAX_ELEMENTS = 60;

    public const MAX_TEXT = 500;

    public const MAX_PARKED = 20;

    /** Semantic roles mapped between templates when the customer changes design. */
    public const ROLES = [
        'heading', 'subheading', 'host', 'invite', 'titles', 'occasion', 'guest_name', 'names', 'bride', 'groom', 'honoree', 'amp',
        'date', 'weekday', 'day', 'month', 'year', 'time', 'venue', 'church', 'reception', 'dress', 'colors_label',
        'contact_label', 'contacts', 'rsvp', 'note', 'quote', 'label', 'pass', 'entries', 'code', 'custom',
    ];

    /** Roles filled per guest at card time; their text is a pattern with these tokens. */
    public const GUEST_ROLES = ['guest_name' => '{guest}', 'pass' => '{pass}', 'entries' => '{entries}', 'code' => '{code}'];

    /** Roles that never move between designs (design captions and free text). */
    public const UNMAPPED_ROLES = ['label', 'custom'];

    public const SHAPES = ['rect', 'rounded', 'circle', 'oval', 'arch'];

    public const DECOR_SHAPES = ['circle', 'rect'];

    public const WEIGHTS = ['regular', 'bold', 'italic'];

    /** Smallest QR side in card pixels; also at least 10% of the card's shorter side. */
    public static function qrMin(int $width, int $height): int
    {
        return (int) min(round(min($width, $height) * 0.9), max(130, round(min($width, $height) * 0.1)));
    }

    // ----- Creation ------------------------------------------------------------------

    /** A ready-to-edit document for a template, filled with the event's own details. */
    public static function fromTemplate(array $template, object $event): array
    {
        $lang = $template['lang'] ?? 'sw';
        $tokens = self::tokens($event, $lang);
        $elements = [];
        foreach ($template['elements'] as $element) {
            $elements[] = self::fill($element, $tokens);
        }

        return [
            'schema' => self::SCHEMA,
            'template' => $template['id'],
            'w' => (int) $template['width'],
            'h' => (int) $template['height'],
            'lang' => $lang,
            'bg' => ['src' => ['t' => 'tpl'], 'tint' => null, 'tintA' => 0],
            'els' => $elements,
            'parked' => [],
        ];
    }

    /** A document for the customer's own uploaded artwork: the artwork plus guest elements and the QR area. */
    public static function forUpload(string $artworkId, int $width, int $height, string $lang): array
    {
        $short = min($width, $height);
        $qr = max(self::qrMin($width, $height), (int) round($short * 0.2));
        $margin = (int) round($short * 0.04);
        $size = max(18, round($short * 0.035));

        return [
            'schema' => self::SCHEMA,
            'template' => self::UPLOAD,
            'w' => $width,
            'h' => $height,
            'lang' => $lang,
            'bg' => ['src' => ['t' => 'up', 'id' => $artworkId], 'tint' => null, 'tintA' => 0],
            'els' => [
                self::text('guest_name', 'guest_name', '{guest}', $margin, $height - $margin - $qr, $width - 3 * $margin - $qr, $size * 1.9,
                    'montserrat', 'bold', $size, '#1f2328', 'left', ['bg' => '#ffffff', 'bgA' => 0.85]),
                self::text('pass', 'pass', '{pass}', $width - $margin - $qr, $height - $margin - $qr - $size * 1.7, $qr, $size * 1.5,
                    'montserrat', 'bold', $size * 0.8, '#1f2328', 'center', ['upper' => true, 'bg' => '#ffffff', 'bgA' => 0.85]),
                ['id' => 'qr', 'type' => 'qr', 'x' => $width - $margin - $qr, 'y' => $height - $margin - $qr, 'w' => $qr, 'h' => $qr, 'rot' => 0],
            ],
            'parked' => [],
        ];
    }

    private static function text(string $id, string $role, string $text, float $x, float $y, float $w, float $h, string $font, string $weight, float $size, string $color, string $align, array $extra = []): array
    {
        return array_merge([
            'id' => $id, 'type' => 'text', 'x' => round($x, 1), 'y' => round($y, 1), 'w' => round($w, 1), 'h' => round($h, 1), 'rot' => 0,
            'role' => $role, 'text' => $text, 'font' => $font, 'weight' => $weight, 'size' => round($size, 1), 'color' => $color,
            'align' => $align, 'lh' => 1.2, 'ls' => 0, 'upper' => false, 'min' => round($size * 0.6, 1), 'sample' => false, 'edited' => false,
            'bg' => null, 'bgA' => 0,
        ], $extra);
    }

    /** Template element -> document element with event tokens resolved. */
    private static function fill(array $element, array $tokens): array
    {
        unset($element['fallback_note']);
        if ($element['type'] !== 'text') {
            return $element;
        }
        $pattern = (string) $element['text'];
        $fallback = $element['fallback'] ?? null;
        unset($element['fallback']);
        $element['edited'] = false;
        $element['sample'] = (bool) ($element['sample'] ?? false);
        if (isset(self::GUEST_ROLES[$element['role']])) {
            return $element;
        }
        $missing = false;
        $text = preg_replace_callback('/\{([a-z_]+)\}/', function (array $m) use ($tokens, &$missing): string {
            $value = $tokens[$m[1]] ?? '';
            if ($value === '') {
                $missing = true;
            }

            return $value;
        }, $pattern);
        if ($missing && $fallback !== null) {
            $element['text'] = $fallback;
            $element['sample'] = true;
        } else {
            $element['text'] = trim(preg_replace('/[ \t]{2,}/', ' ', (string) $text));
        }

        return $element;
    }

    /**
     * The person a one-person event is for, read from its title: "Send-off ya Rehema",
     * "Rehema's Kitchen Party" and "Rehema Send-Off" all give Rehema. A title that only names
     * the occasion gives nothing, so the design keeps its marked sample wording instead.
     */
    public static function honoree(string $title): string
    {
        $title = trim($title);
        $occasion = 'send[\s-]?off|kitchen|party|harusi|wedding|sherehe|hafla|birthday|kuzaliwa|gala|shower|graduation|mahafali|engagement|uchumba|mchango|kumuaga|celebration|ceremony|night|usiku';
        if (! preg_match('/\b(?:'.$occasion.')\b/iu', $title)) {
            return $title;
        }
        if (preg_match('/\A(.+?)[\'’]s\s/u', $title, $match) && ! preg_match('/\b(?:'.$occasion.')\b/iu', $match[1])) {
            return trim($match[1]);
        }
        if (preg_match('/\A.*\b(?:'.$occasion.')\b.*?\s(?:ya|wa|of|for|kwa)\s+(.+)\z/iu', $title, $match)) {
            $rest = trim($match[1]);
            // "Sherehe ya Kumuaga Zuri": look again when the rest still names the occasion.
            return preg_match('/\b(?:'.$occasion.')\b/iu', $rest) ? self::honoree($rest) : $rest;
        }

        return trim((string) preg_replace(['/\b(?:'.$occasion.')\b/iu', '/\b(?:19|20)\d\d\b/', '/(?:\A|\s)[\s\-–—:,]+(?=\s|\z)/u'], ' ', $title));
    }

    /**
     * The two names in a title such as "Neema & Baraka" or "Harusi ya Neema na Baraka", in the
     * order written, for events whose bride and groom were not entered separately.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function couple(string $title): ?array
    {
        $names = preg_split('/\s*[&+]\s*|\s+(?:na|and|weds)\s+/iu', self::honoree($title));

        return is_array($names) && count($names) === 2 && $names[0] !== '' && $names[1] !== '' ? $names : null;
    }

    /** Event facts as template tokens, in the card's language. */
    public static function tokens(object $event, string $lang): array
    {
        $bride = trim((string) ($event->bride_name ?? ''));
        $groom = trim((string) ($event->groom_name ?? ''));
        $name = trim((string) ($event->event_name ?? ''));
        if ($bride === '' && $groom === '' && ($couple = self::couple($name)) !== null) {
            [$bride, $groom] = $couple;
        }
        $first = fn (string $value) => $value === '' ? '' : (preg_split('/\s+/u', $value)[0] ?? $value);
        $honoree = $bride !== '' ? $bride : ($groom !== '' ? $groom : self::honoree($name));
        $tokens = [
            'names' => InvitationDesign::eventNames($event),
            'bride' => $bride,
            'groom' => $groom,
            'bride_first' => $first($bride),
            'groom_first' => $first($groom),
            'honoree' => $honoree,
            'honoree_first' => $first($honoree),
            'event' => $name,
            'venue' => trim((string) ($event->venue_name ?? '')),
            'phone' => trim((string) ($event->support_phone ?? '')),
        ];
        foreach (['weekday', 'day', 'd', 'month', 'mon', 'mm', 'year', 'time', 'clock'] as $key) {
            $tokens[$key] = '';
        }
        // A calendar strip around the event: wd_a..wd_g and nd_a..nd_g are the weekday and day
        // number from three days before (a) to three days after (g); d is the event itself.
        foreach (range('a', 'g') as $letter) {
            $tokens['wd_'.$letter] = $tokens['nd_'.$letter] = '';
        }
        try {
            if (! empty($event->event_date)) {
                $date = Carbon::parse((string) $event->event_date);
                $parts = InvitationWording::dateParts($date, $lang);
                $tokens['weekday'] = $parts['weekday'];
                $tokens['day'] = $date->format('d');
                $tokens['d'] = (string) $date->day;
                $tokens['month'] = $parts['month'];
                $tokens['mon'] = mb_substr($parts['month'], 0, 3);
                $tokens['mm'] = $date->format('m');
                $tokens['year'] = (string) $date->year;
                foreach (range('a', 'g') as $i => $letter) {
                    $near = $date->copy()->addDays($i - 3);
                    $tokens['wd_'.$letter] = mb_substr(InvitationWording::dateParts($near, $lang)['weekday'], 0, 3);
                    $tokens['nd_'.$letter] = (string) $near->day;
                }
            }
        } catch (Throwable) {
            // An unreadable date simply leaves the template's sample wording in place.
        }
        if (! empty($event->event_time) && ($time = InvitationWording::time((string) $event->event_time, $lang)) !== null) {
            $tokens['time'] = $time;
            $tokens['clock'] = preg_replace('/\ASaa\s+/u', '', $time);
        }

        return $tokens;
    }

    // ----- Changing design ---------------------------------------------------------------

    /**
     * Moves a document onto another template: the new design's own layout and size, with
     * the customer's edited wording and uploaded photos carried over by semantic role.
     * Anything that has no place in the new design is parked (never silently dropped).
     */
    public static function switchTemplate(array $doc, array $template, object $event): array
    {
        $next = self::fromTemplate($template, $event);
        $edited = [];
        $parked = $doc['parked'] ?? [];
        $photos = [];
        foreach ($doc['els'] as $element) {
            if ($element['type'] === 'text') {
                $role = $element['role'];
                if (isset(self::GUEST_ROLES[$role])) {
                    continue;
                }
                if (in_array($role, self::UNMAPPED_ROLES, true)) {
                    if ($role === 'custom' || ! empty($element['edited'])) {
                        $parked[] = ['role' => $role, 'text' => $element['text']];
                    }

                    continue;
                }
                if (! empty($element['edited'])) {
                    $edited[$role][] = $element['text'];
                }
            } elseif ($element['type'] === 'photo' && ($element['src']['t'] ?? null) === 'up') {
                $photos[] = $element['src'];
            }
        }
        foreach ($next['els'] as $i => $element) {
            if ($element['type'] === 'text' && ! empty($edited[$element['role']])) {
                $next['els'][$i]['text'] = array_shift($edited[$element['role']]);
                $next['els'][$i]['edited'] = true;
                $next['els'][$i]['sample'] = false;
            } elseif ($element['type'] === 'photo' && $photos !== []) {
                $next['els'][$i]['src'] = array_shift($photos);
                $next['els'][$i]['zoom'] = 1;
                $next['els'][$i]['fx'] = 0.5;
                $next['els'][$i]['fy'] = 0.5;
            }
        }
        foreach ($edited as $role => $texts) {
            foreach ($texts as $text) {
                $parked[] = ['role' => $role, 'text' => $text];
            }
        }
        foreach ($photos as $src) {
            $parked[] = ['role' => 'photo', 'src' => $src];
        }
        $next['parked'] = array_slice($parked, -self::MAX_PARKED);

        return $next;
    }

    // ----- Validation ----------------------------------------------------------------------

    /**
     * Whitelists and clamps an untrusted document. Returns [document, errors]; the
     * document is null when it cannot be used at all.
     *
     * @return array{0: ?array, 1: list<string>}
     */
    public static function validate(mixed $input): array
    {
        if (! is_array($input) || ($input['schema'] ?? null) !== self::SCHEMA) {
            return [null, ['schema']];
        }
        $errors = [];
        $templateId = $input['template'] ?? null;
        $template = is_string($templateId) ? CardTemplates::get($templateId) : null;
        if ($template === null && $templateId !== self::UPLOAD) {
            return [null, ['template']];
        }
        if ($template !== null) {
            $width = (int) $template['width'];
            $height = (int) $template['height'];
            if ((int) ($input['w'] ?? 0) !== $width || (int) ($input['h'] ?? 0) !== $height) {
                $errors[] = 'size';
            }
        } else {
            $width = filter_var($input['w'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 300, 'max_range' => 6000]]);
            $height = filter_var($input['h'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 300, 'max_range' => 6000]]);
            if ($width === false || $height === false) {
                return [null, ['size']];
            }
        }

        $bg = is_array($input['bg'] ?? null) ? $input['bg'] : [];
        $bgSrc = self::source($bg['src'] ?? null, $template);
        if ($bgSrc === null || ($template === null && $bgSrc['t'] !== 'up')) {
            $errors[] = 'bg.src';
            $bgSrc = $template === null ? null : ['t' => 'tpl'];
        }
        $doc = [
            'schema' => self::SCHEMA,
            'template' => $template['id'] ?? self::UPLOAD,
            'w' => $width,
            'h' => $height,
            'lang' => InvitationWording::language($input['lang'] ?? null, $template['lang'] ?? 'sw'),
            'bg' => ['src' => $bgSrc, 'tint' => self::color($bg['tint'] ?? null), 'tintA' => self::num($bg['tintA'] ?? 0, 0, 0.6, 0)],
            'els' => [],
            'parked' => [],
        ];
        if ($bgSrc === null) {
            return [null, $errors];
        }

        $elements = $input['els'] ?? null;
        if (! is_array($elements) || ! array_is_list($elements) || count($elements) > self::MAX_ELEMENTS) {
            return [null, array_merge($errors, ['els'])];
        }
        $ids = [];
        $qrCount = 0;
        foreach ($elements as $i => $raw) {
            $element = is_array($raw) ? self::element($raw, $width, $height, $template) : null;
            if ($element === null) {
                $errors[] = 'els.'.$i;

                continue;
            }
            if (isset($ids[$element['id']])) {
                $errors[] = 'els.'.$i.'.id';

                continue;
            }
            $ids[$element['id']] = true;
            $qrCount += $element['type'] === 'qr' ? 1 : 0;
            $doc['els'][] = $element;
        }
        if ($qrCount !== 1) {
            $errors[] = 'qr';
        }

        foreach (array_slice(is_array($input['parked'] ?? null) ? array_values($input['parked']) : [], 0, self::MAX_PARKED) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $role = in_array($item['role'] ?? null, self::ROLES, true) || ($item['role'] ?? null) === 'photo' ? $item['role'] : 'custom';
            if ($role === 'photo') {
                $src = self::source($item['src'] ?? null, null);
                if ($src !== null) {
                    $doc['parked'][] = ['role' => 'photo', 'src' => $src];
                }
            } elseif (($text = self::cleanText($item['text'] ?? null)) !== null && $text !== '') {
                $doc['parked'][] = ['role' => $role, 'text' => $text];
            }
        }

        return [$doc, $errors];
    }

    private static function element(array $raw, int $width, int $height, ?array $template): ?array
    {
        $type = $raw['type'] ?? null;
        $id = $raw['id'] ?? null;
        if (! is_string($id) || preg_match('/\A[a-z0-9_]{1,32}\z/', $id) !== 1 || ! in_array($type, ['text', 'photo', 'shape', 'qr'], true)) {
            return null;
        }
        $span = max($width, $height);
        $base = [
            'id' => $id,
            'type' => $type,
            'x' => self::num($raw['x'] ?? null, -$span, 2 * $span),
            'y' => self::num($raw['y'] ?? null, -$span, 2 * $span),
            'w' => self::num($raw['w'] ?? null, 4, 3 * $span),
            'h' => self::num($raw['h'] ?? null, 4, 3 * $span),
            'rot' => self::num($raw['rot'] ?? 0, -180, 180, 0),
        ];
        if (in_array(null, $base, true)) {
            return null;
        }

        return match ($type) {
            'text' => self::textElement($base, $raw),
            'photo' => self::photoElement($base, $raw, $template),
            'shape' => self::shapeElement($base, $raw),
            'qr' => self::qrElement($base, $width, $height),
        };
    }

    private static function textElement(array $base, array $raw): ?array
    {
        $text = self::cleanText($raw['text'] ?? null);
        $role = in_array($raw['role'] ?? null, self::ROLES, true) ? $raw['role'] : 'custom';
        $size = self::num($raw['size'] ?? null, 6, 800);
        if ($text === null || $size === null || ! InvitationFonts::isValid($raw['font'] ?? null)) {
            return null;
        }
        if (isset(self::GUEST_ROLES[$role]) && ! str_contains($text, self::GUEST_ROLES[$role])) {
            return null;
        }
        // Guest tokens only mean something in guest elements.
        if (! isset(self::GUEST_ROLES[$role])) {
            $text = str_replace(array_values(self::GUEST_ROLES), '', $text);
        }

        return $base + [
            'role' => $role,
            'text' => $text,
            'font' => $raw['font'],
            'weight' => in_array($raw['weight'] ?? null, self::WEIGHTS, true) ? $raw['weight'] : 'regular',
            'size' => $size,
            'color' => self::color($raw['color'] ?? null) ?? '#222222',
            'align' => in_array($raw['align'] ?? null, ['left', 'center', 'right'], true) ? $raw['align'] : 'center',
            'lh' => self::num($raw['lh'] ?? 1.2, 0.6, 3, 1.2),
            'ls' => self::num($raw['ls'] ?? 0, -0.1, 1, 0),
            'upper' => (bool) ($raw['upper'] ?? false),
            'min' => min($size, self::num($raw['min'] ?? $size * 0.6, 6, 800, $size * 0.6)),
            'sample' => (bool) ($raw['sample'] ?? false),
            'edited' => (bool) ($raw['edited'] ?? false),
            'bg' => self::color($raw['bg'] ?? null),
            'bgA' => self::num($raw['bgA'] ?? 0, 0, 1, 0),
        ];
    }

    private static function photoElement(array $base, array $raw, ?array $template): array
    {
        $fade = is_array($raw['fade'] ?? null) ? array_values($raw['fade']) : [];

        return $base + [
            'src' => ($raw['src'] ?? null) === null ? null : self::source($raw['src'], $template),
            'zoom' => self::num($raw['zoom'] ?? 1, 1, 8, 1),
            'fx' => self::num($raw['fx'] ?? 0.5, 0, 1, 0.5),
            'fy' => self::num($raw['fy'] ?? 0.5, 0, 1, 0.5),
            'shape' => in_array($raw['shape'] ?? null, self::SHAPES, true) ? $raw['shape'] : 'rect',
            'radius' => self::num($raw['radius'] ?? 0, 0, 0.5, 0),
            'fade' => [self::num($fade[0] ?? 0, 0, 0.5, 0), self::num($fade[1] ?? 0, 0, 0.5, 0), self::num($fade[2] ?? 0, 0, 0.5, 0), self::num($fade[3] ?? 0, 0, 0.5, 0)],
            'gray' => (bool) ($raw['gray'] ?? false),
        ];
    }

    private static function shapeElement(array $base, array $raw): array
    {
        return $base + [
            'shape' => in_array($raw['shape'] ?? null, self::DECOR_SHAPES, true) ? $raw['shape'] : 'rect',
            'fill' => self::color($raw['fill'] ?? null),
            'stroke' => self::color($raw['stroke'] ?? null),
            'strokeW' => self::num($raw['strokeW'] ?? 0, 0, 60, 0),
            'radius' => self::num($raw['radius'] ?? 0, 0, 0.5, 0),
        ];
    }

    /** The QR code keeps a square, readable size fully inside the card and is never rotated. */
    private static function qrElement(array $base, int $width, int $height): array
    {
        $side = max(self::qrMin($width, $height), min($base['w'], $base['h'], $width, $height));
        $side = round(min($side, $width, $height), 1);
        $base['w'] = $side;
        $base['h'] = $side;
        $base['x'] = round(max(0, min($width - $side, $base['x'])), 1);
        $base['y'] = round(max(0, min($height - $side, $base['y'])), 1);
        $base['rot'] = 0;

        return $base;
    }

    /** Image source: the template's own sample photo/background, or a private upload of this event. */
    private static function source(mixed $src, ?array $template): ?array
    {
        if (! is_array($src)) {
            return null;
        }
        if (($src['t'] ?? null) === 'up' && is_string($src['id'] ?? null) && preg_match('/\A[a-f0-9]{32}\z/', $src['id']) === 1) {
            return ['t' => 'up', 'id' => $src['id']];
        }
        if (($src['t'] ?? null) === 'tpl' && $template !== null) {
            if (! array_key_exists('f', $src)) {
                return ['t' => 'tpl'];
            }
            if (is_string($src['f']) && CardTemplates::assetPath($template['id'], $src['f']) !== null) {
                return ['t' => 'tpl', 'f' => $src['f']];
            }
        }

        return null;
    }

    private static function cleanText(mixed $text): ?string
    {
        if (! is_string($text) || mb_strlen($text) > self::MAX_TEXT || ! mb_check_encoding($text, 'UTF-8')) {
            return null;
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $text);
        $lines = explode("\n", (string) $text);

        return implode("\n", array_slice($lines, 0, 16));
    }

    private static function num(mixed $value, float $min, float $max, ?float $default = null): ?float
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            return $default;
        }
        $value = (float) $value;
        if (! is_finite($value)) {
            return $default;
        }

        return round(max($min, min($max, $value)), 3);
    }

    private static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $value) === 1 ? strtolower($value) : null;
    }

    // ----- Helpers -----------------------------------------------------------------------

    /** Private upload ids the document references (each must exist for this event). */
    public static function uploadIds(array $doc): array
    {
        $ids = [];
        if (($doc['bg']['src']['t'] ?? null) === 'up') {
            $ids[] = $doc['bg']['src']['id'];
        }
        foreach ($doc['els'] as $element) {
            if ($element['type'] === 'photo' && ($element['src']['t'] ?? null) === 'up') {
                $ids[] = $element['src']['id'];
            }
        }
        foreach ($doc['parked'] as $item) {
            if (($item['src']['t'] ?? null) === 'up') {
                $ids[] = $item['src']['id'];
            }
        }

        return array_values(array_unique($ids));
    }

    public static function isLayered(mixed $doc): bool
    {
        return is_array($doc) && ($doc['schema'] ?? null) === self::SCHEMA;
    }

    /** Text elements still showing the template's sample wording (names, families, phone numbers). */
    public static function sampleTexts(array $doc): array
    {
        return array_values(array_map(fn (array $el) => $el['id'], array_filter($doc['els'],
            fn (array $el) => $el['type'] === 'text' && ! empty($el['sample']) && empty($el['edited']))));
    }

    public static function fingerprint(array $doc): string
    {
        return hash('sha256', json_encode([$doc, CardTemplates::version(), CardRenderer::VERSION], JSON_UNESCAPED_UNICODE));
    }
}
