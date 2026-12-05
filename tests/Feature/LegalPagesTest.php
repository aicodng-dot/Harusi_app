<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_public_documents_render_in_both_languages_without_unconfirmed_operator_data(): void
    {
        config(['app.support_email' => null, 'legal.privacy_email' => null, 'legal.operator' => null]);

        foreach (['en', 'sw'] as $language) {
            foreach (['privacy', 'terms'] as $document) {
                $this->get(route($document, ['lang' => $language]))
                    ->assertOk()
                    ->assertSee('<html lang="'.$language.'">', false)
                    ->assertSee(__($document.'.title', [], $language))
                    ->assertDontSee('class="legal-notice"', false)
                    ->assertDontSee('id="legal-contact"', false)
                    ->assertDontSee('href="#legal-contact"', false)
                    ->assertDontSee('href="mailto:', false);
            }
        }
    }

    public function test_configured_legal_details_and_localized_disclosures_render(): void
    {
        config([
            'app.support_email' => 'support@example.test',
            'legal.operator' => 'Example Events Ltd',
            'legal.address' => 'PO Box 1, Dar es Salaam',
            'legal.privacy_email' => 'privacy@example.test',
            'legal.effective_date' => '2026-12-01',
            'legal.hosting_locations' => 'Tanzania',
            'legal.retention.sw' => 'Kumbukumbu za mfano huhifadhiwa kwa siku 90.',
            'legal.commercial_terms.en' => 'The example plan can be cancelled online.',
        ]);

        $this->get(route('privacy', ['lang' => 'sw']))
            ->assertOk()
            ->assertSee('id="legal-contact"', false)
            ->assertSee('href="#legal-contact"', false)
            ->assertSee('Example Events Ltd')
            ->assertSee('PO Box 1, Dar es Salaam')
            ->assertSee('href="mailto:privacy@example.test"', false)
            ->assertSee('datetime="2026-12-01"', false)
            ->assertSee('Kumbukumbu za mfano huhifadhiwa kwa siku 90.')
            ->assertSee('pdpc.go.tz/sw/feedback-faqs/', false);

        $this->get(route('terms', ['lang' => 'en']))
            ->assertOk()
            ->assertSee('href="mailto:support@example.test"', false)
            ->assertSee('The example plan can be cancelled online.')
            ->assertSee('href="'.route('privacy', ['lang' => 'en']).'"', false);
    }
}