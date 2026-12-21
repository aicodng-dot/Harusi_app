<?php

namespace App\Services\Invitations\Cards;

use App\Models\Event;
use App\Services\Events\EventNextAction;
use App\Services\Invitations\InvitationFonts;
use App\Services\Invitations\InvitationPhotoStore;
use App\Services\Invitations\InvitationStudio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Workflow 04 Invitation Card workspace, shared by the website and the Android app:
 * the template library (filled with the event's details), the saved design, the
 * unfinished draft, photo and artwork uploads, and Save with the next recommended step.
 *
 * Callers authorize the account, workspace and event first (event.view to read,
 * event.update + an active event to write). Every upload id in a document is checked
 * against this event's private store before anything is written.
 */
class CardDesigns
{
    public function __construct(
        private InvitationStudio $studio,
        private InvitationPhotoStore $photos,
    ) {}

    /** Gallery and editor data: every template with a ready-to-edit document for this event. */
    public function library(object $event, string $language, ?string $preferred = null): array
    {
        $templates = [];
        foreach (CardTemplates::all() as $template) {
            $templates[] = CardTemplates::summary($template, $language) + [
                'preferred' => $template['id'] === $preferred,
                'document' => CardDocument::fromTemplate($template, $event),
            ];
        }
        if ($preferred !== null) {
            // The design the customer picked when they joined comes first.
            usort($templates, fn (array $a, array $b) => (int) $b['preferred'] <=> (int) $a['preferred']);
        }

        return [
            'version' => CardTemplates::version(),
            'categories' => CardTemplates::CATEGORIES,
            'templates' => $templates,
            'fonts' => self::fonts(),
            'asset_base' => asset(CardTemplates::ASSET_DIRECTORY),
        ];
    }

    /** Font files and line metrics for both editors (same files the GD renderer uses). */
    public static function fonts(): array
    {
        $fonts = [];
        foreach (InvitationFonts::FONTS as $key => $font) {
            $files = [];
            foreach (CardDocument::WEIGHTS as $weight) {
                $file = $font[$weight];
                $files[$weight] = ['file' => $file, 'url' => asset(InvitationFonts::DIRECTORY.'/'.$file.'.ttf')] + CardText::metrics($file);
            }
            $fonts[] = ['key' => $key, 'label' => $font['label'], 'kind' => $font['kind'], 'files' => $files];
        }

        return $fonts;
    }

    /**
     * What the Invitation Card activity opens: the unfinished draft, the saved design, or
     * the gallery. A design saved before Workflow 04 is reported as legacy (it keeps working
     * for cards and sharing until the customer saves one of the new designs).
     */
    public function state(object $event, string $language): array
    {
        $design = $this->studio->design($event, $language);
        $draft = DB::table('invitation_design_drafts')->useWritePdo()->where('event_id', $event->id)->first();
        $draftDoc = null;
        if ($draft !== null) {
            [$draftDoc] = CardDocument::validate(json_decode((string) $draft->document, true));
        }
        $saved = $design['saved'] && $design['layered'] ? $design['doc'] : null;

        return [
            'saved' => $saved === null ? null : ['document' => $saved, 'version' => $design['version'], 'updated_at' => $design['updated_at']],
            'version' => $design['version'],
            'legacy' => $design['saved'] && ! $design['layered'],
            'draft' => $draftDoc === null ? null : [
                'document' => $draftDoc,
                'revision' => (int) $draft->revision,
                'base_version' => (int) $draft->base_version,
                'updated_at' => $draft->updated_at,
                'stale' => (int) $draft->base_version !== $design['version'],
            ],
            'open' => $draftDoc !== null ? 'draft' : ($saved !== null ? 'saved' : 'gallery'),
            'guests' => DB::table('guests')->where('event_id', $event->id)->where('status', '!=', 'cancelled')->count(),
        ];
    }

    /**
     * Stores the unfinished draft. $expectedRevision is the draft revision this client last
     * saw (null when it started a new draft); a mismatch means the other platform changed it.
     *
     * @return array{status: string, revision?: int, errors?: list<string>, draft?: ?array}
     */
    public function saveDraft(object $event, int $userId, mixed $input, int $baseVersion, ?int $expectedRevision, bool $force = false): array
    {
        [$doc, $errors] = $this->check($event, $input);
        if ($doc === null || $errors !== []) {
            return ['status' => 'invalid', 'errors' => $errors];
        }

        return DB::transaction(function () use ($event, $userId, $doc, $baseVersion, $expectedRevision, $force): array {
            $row = DB::table('invitation_design_drafts')->useWritePdo()->where('event_id', $event->id)->lockForUpdate()->first();
            $current = $row === null ? 0 : (int) $row->revision;
            if (! $force && $row !== null && $expectedRevision !== $current) {
                [$theirs] = CardDocument::validate(json_decode((string) $row->document, true));

                return ['status' => 'conflict', 'draft' => ['document' => $theirs, 'revision' => $current, 'base_version' => (int) $row->base_version, 'updated_at' => $row->updated_at]];
            }
            $values = [
                'workspace_id' => $event->workspace_id,
                'template_key' => $doc['template'],
                'document' => json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'base_version' => max(0, $baseVersion),
                'revision' => $current + 1,
                'updated_by' => $userId,
                'updated_at' => now(),
            ];
            if ($row === null) {
                DB::table('invitation_design_drafts')->insert($values + ['event_id' => $event->id, 'created_at' => now()]);
            } else {
                DB::table('invitation_design_drafts')->where('id', $row->id)->update($values);
            }

            return ['status' => 'saved', 'revision' => $current + 1];
        });
    }

    public function discardDraft(object $event): void
    {
        DB::table('invitation_design_drafts')->where('event_id', $event->id)->delete();
    }

    /**
     * Save Invitation: the document becomes the event's card design (a new version) and
     * the draft is cleared. Shared cards keep the previous version until this succeeds.
     *
     * @return array{status: string, version?: int, errors?: list<string>, warnings?: list<string>, saved?: ?array}
     */
    public function save(object $event, int $userId, mixed $input, ?int $expectedVersion): array
    {
        [$doc, $errors] = $this->check($event, $input);
        if ($doc === null || $errors !== []) {
            return ['status' => 'invalid', 'errors' => $errors];
        }
        $version = $this->studio->save($event, $userId, $doc, $expectedVersion);
        if ($version === null) {
            $current = $this->studio->design($event, $doc['lang']);

            return ['status' => 'conflict', 'saved' => $current['layered'] ? ['document' => $current['doc'], 'version' => $current['version']] : null];
        }
        $this->discardDraft($event);

        return ['status' => 'saved', 'version' => $version, 'warnings' => $this->warnings($doc)];
    }

    /** Checks the customer should see before personalising or sharing (never blocking). */
    public function warnings(array $doc): array
    {
        $warnings = [];
        foreach ($doc['els'] as $element) {
            if ($element['type'] === 'qr') {
                // A typical scanner link; the real token length is fixed.
                $payload = route('scanner.verify-token', ['token' => str_repeat('a', 64)]);
                if (CardRenderer::qrModulePixels($element, $payload) < CardRenderer::QR_MODULE_MIN) {
                    $warnings[] = 'qr_small';
                }
            }
        }
        if (CardDocument::sampleTexts($doc) !== []) {
            $warnings[] = 'sample_text';
        }

        return $warnings;
    }

    /** @return array{id: string, width: int, height: int} */
    public function storePhoto(UploadedFile $file, int $eventId): array
    {
        $id = $this->photos->store($file, $eventId);
        [$width, $height] = getimagesize((string) $this->photos->path($eventId, $id)) ?: [0, 0];

        return ['id' => $id, 'width' => $width, 'height' => $height];
    }

    /**
     * Upload your own design: the artwork keeps its proportions (longest side up to
     * 4096 px) and opens in the same editor with the guest elements and QR area.
     *
     * @return array{id: string, width: int, height: int, document: array}
     */
    public function storeArtwork(UploadedFile $file, int $eventId, string $language): array
    {
        $id = $this->photos->store($file, $eventId, InvitationPhotoStore::ARTWORK_SIDE);
        [$width, $height] = getimagesize((string) $this->photos->path($eventId, $id)) ?: [0, 0];
        if ($width < 300 || $height < 300) {
            $this->photos->delete($eventId, $id);
            throw new InvalidArgumentException('dimensions');
        }

        return ['id' => $id, 'width' => $width, 'height' => $height, 'document' => CardDocument::forUpload($id, $width, $height, $language)];
    }

    /** The shared next recommended activity after saving (EventNextAction). */
    public function next(object $event, string $language): array
    {
        $row = DB::table('events')->useWritePdo()->where('id', $event->id)->first(['id', 'invitation_template', 'status']);
        $next = app(EventNextAction::class)->forEvent($row);
        $key = $next['action'];
        $count = match ($key) {
            'continue_sending' => $next['counts']['remaining'],
            'share_new_guests' => $next['counts']['new_guests'],
            default => $next['counts']['guests'],
        };

        return [
            'action' => $key,
            'activity' => $next['activity'],
            'title' => __('customer_events.next.'.$key.'.title', [], $language),
            'body' => trans_choice('customer_events.next.'.$key.'.body', max(1, $count), ['count' => number_format($count)], $language),
            'button' => __('customer_events.next.'.$key.'.action', [], $language),
            'url' => EventNextAction::url((int) $row->id, $next),
            'closed' => $row->status !== Event::STATUS_ACTIVE,
        ];
    }

    /**
     * Validates a document and confirms every private upload it uses belongs to this event
     * (and that uploaded artwork really has the document's size).
     *
     * @return array{0: ?array, 1: list<string>}
     */
    private function check(object $event, mixed $input): array
    {
        [$doc, $errors] = CardDocument::validate($input);
        if ($doc === null) {
            return [null, $errors];
        }
        foreach (CardDocument::uploadIds($doc) as $id) {
            if ($this->photos->path((int) $event->id, $id) === null) {
                $errors[] = 'upload';
            }
        }
        if ($doc['template'] === CardDocument::UPLOAD && ($path = $this->photos->path((int) $event->id, $doc['bg']['src']['id'] ?? null)) !== null) {
            [$width, $height] = getimagesize($path) ?: [0, 0];
            if ($width !== $doc['w'] || $height !== $doc['h']) {
                $errors[] = 'size';
            }
        }

        return [$doc, array_values(array_unique($errors))];
    }
}
