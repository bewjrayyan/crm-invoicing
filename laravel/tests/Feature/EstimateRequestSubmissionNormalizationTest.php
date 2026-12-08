<?php

namespace Tests\Feature;

use App\Application\EstimateRequests\NormalizeFormSubmission;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use UnexpectedValueException;

final class EstimateRequestSubmissionNormalizationTest extends TestCase
{
    public function test_it_normalizes_legacy_fields_and_choice_labels_without_persisting(): void
    {
        $fields = json_encode([
            ['type' => 'header', 'label' => 'Request details'],
            ['type' => 'text', 'subtype' => 'email', 'name' => 'email', 'label' => 'Email', 'required' => true],
            ['type' => 'textarea', 'name' => 'details', 'label' => '<b>Details</b>'],
            ['type' => 'select', 'name' => 'service', 'label' => 'Service', 'required' => true, 'values' => [
                ['value' => 'print', 'label' => 'Print'], ['value' => 'web', 'label' => 'Web'],
            ]],
            ['type' => 'checkbox-group', 'name' => 'extras', 'label' => 'Extras', 'values' => [
                ['value' => 'design', 'label' => 'Design'], ['value' => 'delivery', 'label' => 'Delivery'],
            ]],
        ], JSON_THROW_ON_ERROR);

        $normalized = app(NormalizeFormSubmission::class)->handle($fields, [
            'email' => 'person@example.test', 'details' => "Line one\nLine two",
            'service' => 'print', 'extras' => ['design', 'delivery'], 'admin' => 'injected',
        ]);

        $this->assertSame('person@example.test', $normalized['email']);
        $this->assertSame([
            ['name' => 'email', 'label' => 'Email', 'value' => 'person@example.test'],
            ['name' => 'details', 'label' => 'Details', 'value' => "Line one\nLine two"],
            ['name' => 'service', 'label' => 'Service', 'value' => 'Print'],
            ['name' => 'extras', 'label' => 'Extras', 'value' => "Design\nDelivery"],
        ], $normalized['submission']);
    }

    public function test_it_rejects_invalid_email_or_unknown_choices(): void
    {
        $fields = json_encode([
            ['type' => 'email', 'name' => 'email', 'required' => true],
            ['type' => 'radio-group', 'name' => 'service', 'required' => true,
                'values' => [['value' => 'print', 'label' => 'Print']]],
        ], JSON_THROW_ON_ERROR);

        foreach ([
            ['email' => 'not-an-email', 'service' => 'print'],
            ['email' => 'person@example.test', 'service' => 'hacked'],
        ] as $input) {
            try {
                app(NormalizeFormSubmission::class)->handle($fields, $input);
                $this->fail('Invalid public submission was accepted.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_it_fails_closed_for_file_fields_and_missing_email_definition(): void
    {
        foreach ([
            [['type' => 'file', 'name' => 'file-input']],
            [['type' => 'text', 'name' => 'details', 'required' => true]],
        ] as $fields) {
            try {
                app(NormalizeFormSubmission::class)->handle(json_encode($fields, JSON_THROW_ON_ERROR), []);
                $this->fail('Unsupported form definition was accepted.');
            } catch (UnexpectedValueException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
