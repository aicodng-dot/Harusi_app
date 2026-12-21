<?php

namespace App\Services\Invitations\Cards;

use App\Services\Invitations\InvitationFonts;

/**
 * The text layout rules every renderer follows (GD here, Canvas in the website editor,
 * android.graphics.Canvas in the app), so wrapping and positions match on all three:
 *
 *  1. text = upper ? uppercase(text) : text
 *  2. greedy word wrap at the box width; "\n" starts a new line; a single word wider
 *     than the box stays whole (it shrinks in step 3 instead of being cut)
 *  3. auto-fit: while lines * size * lh > box height (or a line is wider than the box)
 *     and size > min, size -= max(0.5, size * 0.05), then wrap again
 *  4. the block is centred vertically in the box; line i's baseline is
 *     top + i*size*lh + (size*lh - (asc+desc)*size)/2 + asc*size
 *     with asc/desc from public/assets/invitation/fonts/metrics.json
 *  5. each line is aligned left/centre/right inside the box width
 * Nothing is ever clipped: text that still does not fit at `min` overflows and the
 * editors flag it.
 */
class CardText
{
    /** @var array<string, array{asc: float, desc: float}>|null */
    private static ?array $metrics = null;

    /** @var array<string, float> */
    private static array $advances = [];

    public static function file(string $font, string $weight): string
    {
        $entry = InvitationFonts::FONTS[$font] ?? InvitationFonts::FONTS['playfair'];

        return $entry[$weight] ?? $entry['regular'];
    }

    /** @return array{asc: float, desc: float} */
    public static function metrics(string $file): array
    {
        if (self::$metrics === null) {
            self::$metrics = json_decode((string) file_get_contents(public_path(InvitationFonts::DIRECTORY.'/metrics.json')), true) ?: [];
        }

        return self::$metrics[$file] ?? ['asc' => 0.9, 'desc' => 0.25];
    }

    public static function display(array $element): string
    {
        return ! empty($element['upper']) ? mb_strtoupper($element['text']) : $element['text'];
    }

    /** Advance width (pixels) of a string, letter spacing included. */
    public static function width(string $text, string $path, float $size, float $ls = 0.0): float
    {
        if ($text === '') {
            return 0.0;
        }
        if ($ls == 0.0) {
            return self::advance($text, $path) * $size;
        }
        $width = 0.0;
        $chars = mb_str_split($text);
        foreach ($chars as $char) {
            $width += self::advance($char, $path) * $size;
        }

        return $width + $ls * $size * (count($chars) - 1);
    }

    /**
     * Advance of a string per pixel of font size. Measured large, because GD rounds every
     * letter to whole pixels and small sizes would wrap differently from the editors.
     */
    public static function advance(string $char, string $path): float
    {
        $key = $path.'|'.$char;
        if (! isset(self::$advances[$key])) {
            if (count(self::$advances) > 20000) {
                self::$advances = [];
            }
            $with = imagettfbbox(225, 0, $path, 'H'.$char.'H'); // 225 pt = 300 px at 96 dpi.
            $without = imagettfbbox(225, 0, $path, 'HH');
            self::$advances[$key] = (($with[2] - $with[0]) - ($without[2] - $without[0])) / 300;
        }

        return self::$advances[$key];
    }

    /** @return list<string> */
    public static function wrap(string $text, callable $measure, float $maxWidth): array
    {
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            $words = preg_split('/ +/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($words === []) {
                $lines[] = '';

                continue;
            }
            $line = '';
            foreach ($words as $word) {
                $candidate = $line === '' ? $word : $line.' '.$word;
                if ($line !== '' && $measure($candidate) > $maxWidth) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $candidate;
                }
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * @return array{size: float, lines: list<string>, widths: list<float>, lineHeight: float,
     *               top: float, baseline0: float, overflow: bool, path: string}
     */
    public static function layout(array $element): array
    {
        $file = self::file($element['font'], $element['weight']);
        $path = InvitationFonts::path($element['font'], $element['weight']);
        $metrics = self::metrics($file);
        $text = self::display($element);
        $size = (float) $element['size'];
        $min = min($size, (float) $element['min']);
        $ls = (float) $element['ls'];
        while (true) {
            $measure = fn (string $line) => self::width($line, $path, $size, $ls);
            $lines = self::wrap($text, $measure, (float) $element['w']);
            $widths = array_map($measure, $lines);
            $fits = count($lines) * $size * $element['lh'] <= $element['h'] + 0.5 && max($widths ?: [0]) <= $element['w'] + 0.5;
            if ($fits || $size <= $min) {
                break;
            }
            $size = max($min, $size - max(0.5, $size * 0.05));
        }
        $lineHeight = $size * $element['lh'];
        $top = $element['y'] + ($element['h'] - count($lines) * $lineHeight) / 2;
        $baseline0 = $top + ($lineHeight - ($metrics['asc'] + $metrics['desc']) * $size) / 2 + $metrics['asc'] * $size;

        return ['size' => $size, 'lines' => $lines, 'widths' => $widths, 'lineHeight' => $lineHeight, 'top' => $top,
            'baseline0' => $baseline0, 'overflow' => ! $fits, 'path' => $path];
    }
}
