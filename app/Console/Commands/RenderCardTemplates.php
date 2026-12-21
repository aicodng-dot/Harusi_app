<?php

namespace App\Console\Commands;

use App\Services\Invitations\Cards\CardDocument;
use App\Services\Invitations\Cards\CardRenderer;
use App\Services\Invitations\Cards\CardTemplates;
use Illuminate\Console\Command;

/**
 * Renders every built-in template's ready-to-edit document to PNG (original pixel size)
 * for visual verification against the supplied designs. With --event-free the event has
 * no details, so each element shows the template's own sample wording; otherwise a sample
 * event's details are filled in, exactly as a customer would see on first opening.
 * --gallery writes the pictures shown in the design gallery, from the template's own sample wording.
 */
class RenderCardTemplates extends Command
{
    protected $signature = 'invitation:render-templates {out? : Output folder for the PNG checks} {--id=* : Only these template ids} {--event-free : Use sample wording only} {--scale=1} {--gallery : Write the gallery pictures (thumb.webp, preview.webp) of each template instead}';

    protected $description = 'Render the 27 built-in invitation templates for visual verification';

    public function handle(CardRenderer $renderer): int
    {
        $gallery = (bool) $this->option('gallery');
        $out = rtrim((string) $this->argument('out'), '/\\');
        if (! $gallery && $out === '') {
            $this->error('Give an output folder, or use --gallery.');

            return self::FAILURE;
        }
        if (! $gallery && ! is_dir($out) && ! mkdir($out, 0775, true) && ! is_dir($out)) {
            $this->error('Cannot create '.$out);

            return self::FAILURE;
        }
        $event = $gallery || $this->option('event-free')
            ? (object) ['event_name' => '', 'bride_name' => '', 'groom_name' => '', 'venue_name' => '', 'event_date' => null, 'event_time' => null, 'support_phone' => '']
            : (object) ['event_name' => 'Amina & Juma', 'bride_name' => 'Amina Sefu', 'groom_name' => 'Juma Lema', 'venue_name' => 'Mlimani City Hall',
                'event_date' => '2026-08-08', 'event_time' => '16:00:00', 'support_phone' => '0712 345 678', 'event_type' => 'wedding'];
        $ids = $this->option('id') ?: array_keys(CardTemplates::all());
        foreach ($ids as $id) {
            $template = CardTemplates::get($id);
            if ($template === null) {
                $this->warn('Unknown template '.$id);

                continue;
            }
            $doc = CardDocument::fromTemplate($template, $event);
            [$valid, $errors] = CardDocument::validate($doc);
            if ($valid === null || $errors !== []) {
                $this->error($id.': invalid document '.implode(',', $errors));

                continue;
            }
            $started = microtime(true);
            $image = $renderer->render($valid, fn (array $src) => $src['t'] === 'tpl'
                ? CardTemplates::assetPath($id, $src['f'] ?? 'background.jpg') : null, null, (float) $this->option('scale'));
            if ($gallery) {
                $folder = public_path(CardTemplates::ASSET_DIRECTORY.'/'.$id);
                $thumb = imagescale($image, (int) round(min(imagesx($image), 480 * min(1.0, imagesx($image) / imagesy($image) * 1.2))), -1, IMG_BICUBIC);
                imagewebp($thumb, $folder.'/thumb.webp', 80);
                imagewebp($image, $folder.'/preview.webp', 84);
            } else {
                imagepng($image, $out.'/'.$id.'.png', 6);
            }
            $this->line(sprintf('%-20s %4dx%-4d %5.2fs %s', $id, imagesx($image), imagesy($image), microtime(true) - $started, implode(' ', $renderer->warnings())));
        }

        return self::SUCCESS;
    }
}
