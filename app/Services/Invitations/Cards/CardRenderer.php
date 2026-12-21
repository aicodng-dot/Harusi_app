<?php

namespace App\Services\Invitations\Cards;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use GdImage;

/**
 * GD renderer for layered (schema 2) invitation designs. Output keeps the design's own
 * pixel size (times $scale for previews), so a 1241 x 934 card is exported at
 * 1241 x 934. The website and Android editors draw the same document with the same
 * rules (see CardText for text), so what the customer edits is what guests receive.
 *
 * base()  everything that does not depend on the guest (cacheable per design)
 * guest() guest name, pass, entries, manual code and the QR code, always drawn on top
 */
class CardRenderer
{
    public const VERSION = 2;

    /** Quiet zone around the QR modules, in modules (ISO/IEC 18004 asks for 4). */
    public const QR_QUIET = 4;

    /** Quiet zone for small codes: bigger modules read better than a wider margin (measured). */
    private const QR_QUIET_SMALL = 2;

    /** Card pixels per QR module below which phones start to struggle. */
    public const QR_MODULE_MIN = 2.5;

    /** @var list<string> */
    private array $warnings = [];

    /** @var array<string, GdImage> */
    private array $images = [];

    /** @return list<string> */
    public function warnings(): array
    {
        return array_values(array_unique($this->warnings));
    }

    /**
     * @param  callable(array): ?string  $resolve  absolute file for an image source
     * @param  array{name: string, pass: string, entries: string, code: string, qr_payload: string}|null  $guest
     */
    public function render(array $doc, callable $resolve, ?array $guest = null, float $scale = 1.0, array $options = []): GdImage
    {
        $image = $this->base($doc, $resolve, $scale, $options);
        $this->guest($image, $doc, $guest, $scale);

        return $image;
    }

    public function base(array $doc, callable $resolve, float $scale = 1.0, array $options = []): GdImage
    {
        $this->warnings = [];
        $width = max(1, (int) round($doc['w'] * $scale));
        $height = max(1, (int) round($doc['h'] * $scale));
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, true);
        imagefilledrectangle($image, 0, 0, $width, $height, $this->color($image, $options['color'] ?? '#f4f1ea'));

        $background = $this->load($resolve($doc['bg']['src']));
        if ($background !== null) {
            // A replaced background covers the card and is cropped evenly, never stretched.
            $k = max($width / imagesx($background), $height / imagesy($background));
            $vw = min(imagesx($background), (int) round($width / $k));
            $vh = min(imagesy($background), (int) round($height / $k));
            imagecopyresampled($image, $background, 0, 0, intdiv(imagesx($background) - $vw, 2), intdiv(imagesy($background) - $vh, 2), $width, $height, $vw, $vh);
        } else {
            $this->warnings[] = 'background_missing';
        }
        if ($doc['bg']['tint'] !== null && $doc['bg']['tintA'] > 0) {
            imagefilledrectangle($image, 0, 0, $width, $height, $this->color($image, $doc['bg']['tint'], $doc['bg']['tintA']));
        }

        foreach ($doc['els'] as $element) {
            if ($element['type'] === 'qr' || ($element['type'] === 'text' && isset(CardDocument::GUEST_ROLES[$element['role']]))) {
                continue;
            }
            match ($element['type']) {
                'text' => $this->text($image, $element, $element['text'], $scale),
                'photo' => $this->photo($image, $element, $resolve, $scale, (bool) ($options['placeholders'] ?? false)),
                'shape' => $this->shape($image, $element, $scale),
            };
        }

        return $image;
    }

    /** Guest-specific elements; with no guest, safe samples and a non-scannable sample QR. */
    public function guest(GdImage $image, array $doc, ?array $guest, float $scale = 1.0): void
    {
        $values = self::guestValues($doc['lang'], $guest);
        foreach ($doc['els'] as $element) {
            if ($element['type'] === 'text' && isset(CardDocument::GUEST_ROLES[$element['role']])) {
                $this->text($image, $element, strtr($element['text'], $values), $scale);
            }
        }
        foreach ($doc['els'] as $element) {
            if ($element['type'] === 'qr') {
                $guest === null ? $this->sampleQr($image, $element, $scale) : $this->qr($image, $element, $guest['qr_payload'], $scale);
            }
        }
    }

    /** Token values for guest elements (samples when no guest is chosen). */
    public static function guestValues(string $lang, ?array $guest): array
    {
        return [
            '{guest}' => $guest['name'] ?? ($lang === 'en' ? 'Guest Name' : 'Jina la Mgeni'),
            '{pass}' => $guest['pass'] ?? 'Single',
            '{entries}' => (string) ($guest['entries'] ?? '1'),
            '{code}' => $guest['code'] ?? 'DEMO',
        ];
    }

    // ----- Text ------------------------------------------------------------------------

    private function text(GdImage $image, array $element, string $text, float $s): void
    {
        $element['text'] = $text;
        if (trim($text) === '') {
            return;
        }
        $layout = CardText::layout($element);
        if ($layout['overflow']) {
            $this->warnings[] = 'text_overflow:'.$element['id'];
        }
        if ($element['rot'] == 0.0) {
            $this->textOnto($image, $element, $layout, $s, 0.0, 0.0);

            return;
        }
        // Rotated: draw on a transparent square layer around the element centre, then rotate it.
        $cx = $element['x'] + $element['w'] / 2;
        $cy = $element['y'] + $element['h'] / 2;
        $half = sqrt($element['w'] ** 2 + max($element['h'], count($layout['lines']) * $layout['lineHeight']) ** 2) / 2 + 4;
        $side = (int) ceil(2 * $half * $s);
        $layer = $this->layer($side, $side);
        $this->textOnto($layer, $element, $layout, $s, $half - $cx, $half - $cy);
        $this->composite($image, $layer, $cx * $s, $cy * $s, $element['rot']);
    }

    /** Draws a laid-out text element; ($ox, $oy) shifts card coordinates into the target. */
    private function textOnto(GdImage $target, array $element, array $layout, float $s, float $ox, float $oy): void
    {
        if ($element['bg'] !== null && $element['bgA'] > 0) {
            $this->roundedRect($target, ($element['x'] + $ox) * $s, ($element['y'] + $oy) * $s, $element['w'] * $s, $element['h'] * $s,
                min($element['w'], $element['h']) * 0.2 * $s, $element['bg'], $element['bgA']);
        }
        $size = $layout['size'];
        $px = $size * $s;
        foreach ($layout['lines'] as $i => $line) {
            if ($line === '') {
                continue;
            }
            $lineWidth = $layout['widths'][$i];
            $x = match ($element['align']) {
                'left' => $element['x'],
                'right' => $element['x'] + $element['w'] - $lineWidth,
                default => $element['x'] + ($element['w'] - $lineWidth) / 2,
            };
            $baseline = ($layout['baseline0'] + $i * $layout['lineHeight'] + $oy) * $s;
            if ($element['ls'] == 0.0) {
                $this->letters($target, $px, ($x + $ox) * $s, $baseline, $element['color'], $layout['path'], $line);

                continue;
            }
            $cursor = $x;
            foreach (mb_str_split($line) as $char) {
                if ($char !== ' ') {
                    $this->letters($target, $px, ($cursor + $ox) * $s, $baseline, $element['color'], $layout['path'], $char);
                }
                $cursor += CardText::advance($char, $layout['path']) * $size + $element['ls'] * $size;
            }
        }
    }

    /**
     * Draws letters at an exact (sub-pixel) position. GD snaps every letter to whole pixels,
     * which shifts small text by several pixels along a line, so small text is drawn larger
     * on its own layer and reduced: the spacing then matches the editors.
     */
    private function letters(GdImage $target, float $px, float $x, float $baseline, string $hex, string $path, string $text): void
    {
        $f = $px < 40 ? 4 : ($px < 100 ? 2 : 1);
        $pt = $px * 0.75 * $f; // 96 dpi: pixels * 72/96 = points.
        if ($f === 1) {
            imagettftext($target, $pt, 0, (int) round($x), (int) round($baseline), $this->color($target, $hex), $path, $text);

            return;
        }
        $box = imagettfbbox($pt, 0, $path, $text);
        $left = (int) floor($x + min($box[0], $box[6]) / $f) - 2;
        $top = (int) floor($baseline + min($box[5], $box[7]) / $f) - 2;
        $w = (int) ceil($x + max($box[2], $box[4]) / $f) + 2 - $left;
        $h = (int) ceil($baseline + max($box[1], $box[3]) / $f) + 2 - $top;
        $layer = imagecreatetruecolor($w * $f, $h * $f);
        imagealphablending($layer, false);
        // Transparent in the text colour, so the reduced edges do not darken.
        imagefilledrectangle($layer, 0, 0, $w * $f, $h * $f, $this->color($layer, $hex, 0.0));
        imagealphablending($layer, true);
        imagettftext($layer, $pt, 0, (int) round(($x - $left) * $f), (int) round(($baseline - $top) * $f), $this->color($layer, $hex), $path, $text);
        imagecopyresampled($target, $layer, $left, $top, 0, 0, $w, $h, $w * $f, $h * $f);
    }

    // ----- Photos ------------------------------------------------------------------------

    private function photo(GdImage $image, array $element, callable $resolve, float $s, bool $placeholders): void
    {
        $source = $element['src'] === null ? null : $this->load($resolve($element['src']));
        $dw = max(1, (int) round($element['w'] * $s));
        $dh = max(1, (int) round($element['h'] * $s));
        $layer = $this->layer($dw, $dh);
        if ($source === null) {
            if (! $placeholders) {
                return;
            }
            imagefilledrectangle($layer, 0, 0, $dw, $dh, $this->color($layer, '#e9e4da'));
        } else {
            $iw = imagesx($source);
            $ih = $source === null ? 1 : imagesy($source);
            $k = max($dw / $iw, $dh / $ih) * max(1.0, (float) $element['zoom']);
            $vw = $dw / $k;
            $vh = $dh / $k;
            $sx = max(0.0, min($iw - $vw, $element['fx'] * $iw - $vw / 2));
            $sy = max(0.0, min($ih - $vh, $element['fy'] * $ih - $vh / 2));
            imagealphablending($layer, true);
            imagecopyresampled($layer, $source, 0, 0, (int) round($sx), (int) round($sy), $dw, $dh, (int) round($vw), (int) round($vh));
            imagealphablending($layer, false);
            if ($element['gray']) {
                imagefilter($layer, IMG_FILTER_GRAYSCALE);
            }
        }
        $this->mask($layer, $element['shape'], (float) $element['radius'], $element['fade']);
        $this->composite($image, $layer, ($element['x'] + $element['w'] / 2) * $s, ($element['y'] + $element['h'] / 2) * $s, $element['rot']);
    }

    /**
     * Shape + feathered-edge alpha, the same definition the editors use:
     * alpha = shape coverage (1px anti-aliased edge) * smoothstep fade from each side.
     */
    private function mask(GdImage $layer, string $shape, float $radius, array $fade): void
    {
        $w = imagesx($layer);
        $h = imagesy($layer);
        [$fl, $ft, $fr, $fb] = [$fade[0] * $w, $fade[1] * $h, $fade[2] * $w, $fade[3] * $h];
        if ($shape === 'rect' && $fl <= 0 && $ft <= 0 && $fr <= 0 && $fb <= 0) {
            return;
        }
        imagealphablending($layer, false);
        imagesavealpha($layer, true);
        $clear = imagecolorallocatealpha($layer, 0, 0, 0, 127);
        $smooth = fn (float $t) => $t <= 0 ? 0.0 : ($t >= 1 ? 1.0 : $t * $t * (3 - 2 * $t));
        $r = $shape === 'rounded' ? $radius * min($w, $h) : 0.0;
        for ($y = 0; $y < $h; $y++) {
            $py = $y + 0.5;
            $fadeY = min($ft > 0 ? $smooth($py / $ft) : 1.0, $fb > 0 ? $smooth(($h - $py) / $fb) : 1.0);
            [$left, $right] = self::span($shape, $w, $h, $py, $r);
            if ($right <= $left || $fadeY <= 0) {
                imagefilledrectangle($layer, 0, $y, $w - 1, $y, $clear);

                continue;
            }
            $from = max(0, (int) floor($left));
            $to = min($w - 1, (int) ceil($right) - 1);
            if ($from > 0) {
                imagefilledrectangle($layer, 0, $y, $from - 1, $y, $clear);
            }
            if ($to < $w - 1) {
                imagefilledrectangle($layer, $to + 1, $y, $w - 1, $y, $clear);
            }
            // Pixels that need partial alpha: anti-aliased shape edges, side fades, or the whole row in a vertical fade.
            $solidFrom = $fadeY < 1 ? $w : (int) ceil(max($left + 1, $fl));
            $solidTo = $fadeY < 1 ? -1 : (int) floor(min($right - 1, $w - $fr)) - 1;
            for ($x = $from; $x <= $to; $x++) {
                if ($x >= $solidFrom && $x <= $solidTo) {
                    $x = $solidTo;

                    continue;
                }
                $px = $x + 0.5;
                $coverage = max(0.0, min(1.0, $px - $left + 0.5, $right - $px + 0.5));
                $alpha = $coverage * $fadeY * min($fl > 0 ? $smooth($px / $fl) : 1.0, $fr > 0 ? $smooth(($w - $px) / $fr) : 1.0);
                $rgb = imagecolorat($layer, $x, $y);
                $existing = (($rgb >> 24) & 0x7F) / 127;
                $a = (1 - $existing) * $alpha;
                imagesetpixel($layer, $x, $y, ($rgb & 0xFFFFFF) | ((int) round(127 - $a * 127) << 24));
            }
        }
    }

    /** Horizontal extent [left, right] of a shape at row y (pixels, fractional). */
    public static function span(string $shape, float $w, float $h, float $y, float $r): array
    {
        switch ($shape) {
            case 'circle':
                $d = min($w, $h);
                $cx = $w / 2;
                $cy = $h / 2;
                $dy = $y - $cy;
                $rad = $d / 2;
                if (abs($dy) >= $rad) {
                    return [0, 0];
                }
                $dx = sqrt($rad * $rad - $dy * $dy);

                return [$cx - $dx, $cx + $dx];
            case 'oval':
                $dy = ($y - $h / 2) / ($h / 2);
                if (abs($dy) >= 1) {
                    return [0, 0];
                }
                $dx = $w / 2 * sqrt(1 - $dy * $dy);

                return [$w / 2 - $dx, $w / 2 + $dx];
            case 'arch':
                $rad = $w / 2;
                if ($y >= $rad) {
                    return [0, $w];
                }
                $dy = $rad - $y;
                $dx = sqrt(max(0, $rad * $rad - $dy * $dy));

                return [$rad - $dx, $rad + $dx];
            case 'rounded':
                if ($r <= 0) {
                    return [0, $w];
                }
                $dy = $y < $r ? $r - $y : ($y > $h - $r ? $y - ($h - $r) : 0);
                if ($dy <= 0) {
                    return [0, $w];
                }
                $dx = $r - sqrt(max(0, $r * $r - $dy * $dy));

                return [$dx, $w - $dx];
            default:
                return [0, $w];
        }
    }

    // ----- Shapes --------------------------------------------------------------------------

    private function shape(GdImage $image, array $element, float $s): void
    {
        $ss = 4; // supersampled for smooth edges
        $w = max(1, (int) round($element['w'] * $s * $ss));
        $h = max(1, (int) round($element['h'] * $s * $ss));
        $big = $this->layer($w, $h);
        $stroke = $element['stroke'] !== null && $element['strokeW'] > 0 ? $element['strokeW'] * $s * $ss : 0;
        if ($element['shape'] === 'circle') {
            if ($stroke > 0) {
                imagefilledellipse($big, intdiv($w, 2), intdiv($h, 2), $w, $h, $this->color($big, $element['stroke']));
            }
            if ($element['fill'] !== null) {
                imagefilledellipse($big, intdiv($w, 2), intdiv($h, 2), max(1, (int) ($w - 2 * $stroke)), max(1, (int) ($h - 2 * $stroke)), $this->color($big, $element['fill']));
            }
        } else {
            $radius = $element['radius'] * min($w, $h);
            if ($stroke > 0) {
                $this->roundedRect($big, 0, 0, $w, $h, $radius, $element['stroke'], 1.0);
            }
            if ($element['fill'] !== null) {
                $this->roundedRect($big, $stroke, $stroke, $w - 2 * $stroke, $h - 2 * $stroke, max(0, $radius - $stroke), $element['fill'], 1.0);
            }
        }
        $small = $this->layer(max(1, (int) round($w / $ss)), max(1, (int) round($h / $ss)));
        imagecopyresampled($small, $big, 0, 0, 0, 0, imagesx($small), imagesy($small), $w, $h);
        $this->composite($image, $small, ($element['x'] + $element['w'] / 2) * $s, ($element['y'] + $element['h'] / 2) * $s, $element['rot']);
    }

    // ----- QR ------------------------------------------------------------------------------

    /** Real QR modules on a white tile, quiet zone of 4 modules, never distorted or covered. */
    private function qr(GdImage $image, array $element, string $payload, float $s): void
    {
        $matrix = Encoder::encode($payload, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $modules = $matrix->getWidth();
        $side = (int) floor($element['w'] * $s);
        $module = self::modulePixels($side, $modules);
        if ($module < self::QR_MODULE_MIN) {
            $this->warnings[] = 'qr_small';
        }
        $x = (int) round($element['x'] * $s);
        $y = (int) round($element['y'] * $s);
        imagealphablending($image, true);
        imagefilledrectangle($image, $x, $y, $x + $side - 1, $y + $side - 1, imagecolorallocate($image, 255, 255, 255));
        // Drawn large and reduced to fill the box exactly: whole-pixel modules would leave up to a
        // third of a small box unused, and the code would then be too fine for phone cameras.
        $k = 16;
        $large = imagecreatetruecolor($modules * $k, $modules * $k);
        imagefill($large, 0, 0, imagecolorallocate($large, 255, 255, 255));
        $dark = imagecolorallocate($large, 17, 17, 17);
        for ($row = 0; $row < $modules; $row++) {
            for ($col = 0; $col < $modules; $col++) {
                if ($matrix->get($col, $row) === 1) {
                    imagefilledrectangle($large, $col * $k, $row * $k, ($col + 1) * $k - 1, ($row + 1) * $k - 1, $dark);
                }
            }
        }
        $inner = max($modules, (int) floor($module * $modules));
        $offset = intdiv($side - $inner, 2);
        imagecopyresampled($image, $large, $x + $offset, $y + $offset, 0, 0, $inner, $inner, $modules * $k, $modules * $k);
        imagedestroy($large);
    }

    private static function modulePixels(int $side, int $modules): float
    {
        $module = $side / ($modules + 2 * self::QR_QUIET);

        return $module >= 3 ? $module : $side / ($modules + 2 * self::QR_QUIET_SMALL);
    }

    /** Module size the real QR will get for a payload (for the readability check before sharing). */
    public static function qrModulePixels(array $element, string $payload): float
    {
        $modules = Encoder::encode($payload, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix()->getWidth();

        return self::modulePixels((int) floor($element['w']), $modules);
    }

    /**
     * Preview placeholder: QR-like finder marks and a fixed module field with no format or
     * timing information, so it can never be scanned. Pattern shared with both editors:
     * 25 x 25 grid, module (r, c) dark when (r * 7 + c * 13 + r * c) % 5 < 2.
     */
    private function sampleQr(GdImage $image, array $element, float $s): void
    {
        $side = $element['w'] * $s;
        $x = $element['x'] * $s;
        $y = $element['y'] * $s;
        imagealphablending($image, true);
        imagefilledrectangle($image, (int) round($x), (int) round($y), (int) round($x + $side) - 1, (int) round($y + $side) - 1, imagecolorallocate($image, 255, 255, 255));
        $m = $side / 33; // 25 modules + quiet zone of 4 on each side
        $ox = $x + 4 * $m;
        $oy = $y + 4 * $m;
        $dark = imagecolorallocate($image, 17, 17, 17);
        $box = function (float $c, float $r, float $n, int $color) use ($ox, $oy, $m, $image): void {
            imagefilledrectangle($image, (int) round($ox + $c * $m), (int) round($oy + $r * $m), (int) round($ox + ($c + $n) * $m) - 1, (int) round($oy + ($r + $n) * $m) - 1, $color);
        };
        $white = imagecolorallocate($image, 255, 255, 255);
        for ($r = 0; $r < 25; $r++) {
            for ($c = 0; $c < 25; $c++) {
                $finder = ($r < 8 && $c < 8) || ($r < 8 && $c > 16) || ($r > 16 && $c < 8);
                if (! $finder && ($r * 7 + $c * 13 + $r * $c) % 5 < 2) {
                    $box($c, $r, 1, $dark);
                }
            }
        }
        foreach ([[0, 0], [18, 0], [0, 18]] as [$c, $r]) {
            $box($c, $r, 7, $dark);
            $box($c + 1, $r + 1, 5, $white);
            $box($c + 2, $r + 2, 3, $dark);
        }
    }

    // ----- Helpers -------------------------------------------------------------------------

    private function load(?string $path): ?GdImage
    {
        if ($path === null || ! is_file($path)) {
            return null;
        }
        if (! isset($this->images[$path])) {
            $image = @imagecreatefromstring((string) file_get_contents($path));
            if (! $image instanceof GdImage) {
                return null;
            }
            if (! imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }
            $this->images[$path] = $image;
        }

        return $this->images[$path];
    }

    private function layer(int $w, int $h): GdImage
    {
        $layer = imagecreatetruecolor($w, $h);
        imagealphablending($layer, false);
        imagesavealpha($layer, true);
        imagefilledrectangle($layer, 0, 0, $w, $h, imagecolorallocatealpha($layer, 0, 0, 0, 127));
        imagealphablending($layer, true);

        return $layer;
    }

    /** Pastes a layer centred at (cx, cy), rotated clockwise by $rot degrees. */
    private function composite(GdImage $image, GdImage $layer, float $cx, float $cy, float $rot): void
    {
        if ($rot != 0.0) {
            imagealphablending($layer, false);
            $rotated = imagerotate($layer, -$rot, imagecolorallocatealpha($layer, 0, 0, 0, 127));
            if ($rotated instanceof GdImage) {
                imagesavealpha($rotated, true);
                $layer = $rotated;
            }
        }
        imagealphablending($image, true);
        imagecopy($image, $layer, (int) round($cx - imagesx($layer) / 2), (int) round($cy - imagesy($layer) / 2), 0, 0, imagesx($layer), imagesy($layer));
    }

    private function roundedRect(GdImage $image, float $x, float $y, float $w, float $h, float $r, string $hex, float $opacity): void
    {
        $color = $this->color($image, $hex, $opacity);
        $r = max(0, min($r, $w / 2, $h / 2));
        $x2 = $x + $w;
        $y2 = $y + $h;
        if ($r < 1) {
            imagefilledrectangle($image, (int) round($x), (int) round($y), (int) round($x2) - 1, (int) round($y2) - 1, $color);

            return;
        }
        // Row spans so semi-transparent fills are not painted twice where parts overlap.
        for ($row = (int) round($y); $row < (int) round($y2); $row++) {
            [$left, $right] = self::span('rounded', $w, $h, $row + 0.5 - $y, $r);
            imagefilledrectangle($image, (int) round($x + $left), $row, (int) round($x + $right) - 1, $row, $color);
        }
    }

    private function color(GdImage $image, string $hex, float $opacity = 1.0): int
    {
        $hex = ltrim($hex, '#');

        return imagecolorallocatealpha($image, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)),
            (int) round(127 - max(0, min(1, $opacity)) * 127));
    }
}
