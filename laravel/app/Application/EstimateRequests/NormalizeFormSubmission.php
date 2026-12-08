<?php

namespace App\Application\EstimateRequests;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

final class NormalizeFormSubmission
{
    /**
     * Validate configured fields and return the legacy submission shape.
     * This does not persist requests or dispatch legacy mail, notifications, uploads or hooks.
     *
     * @param  array<string, mixed>  $input
     * @return array{email: string, submission: list<array{name: string, label: string, value: string}>}
     */
    public function handle(string $formData, array $input): array
    {
        $fields = json_decode($formData, true);
        if (! is_array($fields) || ! array_is_list($fields) || count($fields) > 100) {
            throw new UnexpectedValueException('Unsupported estimate request form definition.');
        }

        $rules = [];
        $choices = [];
        $names = [];
        $emailCount = 0;
        foreach ($fields as $field) {
            if (! is_array($field)) {
                throw new UnexpectedValueException('Unsupported estimate request form field.');
            }
            $type = (string) ($field['type'] ?? '');
            if (in_array($type, ['header', 'paragraph'], true)) {
                continue;
            }
            if (! in_array($type, ['text', 'email', 'number', 'textarea', 'date', 'datetime-local', 'select', 'checkbox-group', 'radio-group'], true)) {
                throw new UnexpectedValueException('Estimate request form has an unsupported field type.');
            }
            $name = (string) ($field['name'] ?? '');
            if (! preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,99}$/D', $name) || isset($names[$name])) {
                throw new UnexpectedValueException('Estimate request form has an invalid or duplicate field key.');
            }
            $names[$name] = true;
            $required = ! empty($field['required']);
            $isEmail = $name === 'email' && ($type === 'email' || ($field['subtype'] ?? null) === 'email');
            if ($isEmail) {
                $emailCount++;
                if (! $required) {
                    throw new UnexpectedValueException('Estimate request form email field must be required.');
                }
            }
            if ($name === 'email' && ! $isEmail) {
                throw new UnexpectedValueException('Estimate request form email field is invalid.');
            }
            $presence = $required ? 'required' : 'nullable';
            if (in_array($type, ['select', 'radio-group', 'checkbox-group'], true)) {
                $options = $field['values'] ?? null;
                if (! is_array($options) || $options === [] || count($options) > 50) {
                    throw new UnexpectedValueException('Estimate request choice field has invalid options.');
                }
                $choices[$name] = [];
                foreach ($options as $option) {
                    if (! is_array($option) || ! isset($option['value'], $option['label'])
                        || ! is_scalar($option['value']) || ! is_scalar($option['label'])) {
                        throw new UnexpectedValueException('Estimate request choice field has invalid options.');
                    }
                    $value = (string) $option['value'];
                    if ($value === '' || isset($choices[$name][$value])) {
                        throw new UnexpectedValueException('Estimate request choice field has duplicate options.');
                    }
                    $choices[$name][$value] = strip_tags((string) $option['label']);
                }
                $rules[$name] = $type === 'checkbox-group'
                    ? [$presence, 'array', 'max:50']
                    : [$presence, 'string', Rule::in(array_keys($choices[$name]))];
                if ($type === 'checkbox-group') {
                    $rules[$name.'.*'] = ['string', 'distinct', Rule::in(array_keys($choices[$name]))];
                }

                continue;
            }
            $rules[$name] = match (true) {
                $isEmail || $type === 'email' || ($field['subtype'] ?? null) === 'email' => [$presence, 'email:rfc', 'max:191'],
                $type === 'date' => [$presence, 'date_format:Y-m-d'],
                $type === 'datetime-local' => [$presence, 'date_format:Y-m-d\TH:i'],
                $type === 'number' => [$presence, 'regex:/^-?\d+(?:\.\d+)?$/D', 'max:100'],
                default => [$presence, 'string', 'max:10000'],
            };
        }
        if ($emailCount !== 1) {
            throw new UnexpectedValueException('Estimate request form must contain exactly one required email field.');
        }

        $validated = Validator::make($input, $rules)->validate();
        $submission = [];
        foreach ($fields as $field) {
            if (in_array($field['type'] ?? '', ['header', 'paragraph'], true)) {
                continue;
            }
            $name = $field['name'] ?? null;
            if (! is_string($name)) {
                continue;
            }
            $value = $validated[$name] ?? '';
            if (($field['type'] ?? null) === 'checkbox-group') {
                $value = implode("\n", array_map(fn (string $selected): string => $choices[$name][$selected], $value ?: []));
            } elseif (in_array($field['type'] ?? '', ['select', 'radio-group'], true)) {
                $value = $value === '' ? '' : $choices[$name][$value];
            }
            $submission[] = [
                'name' => $name,
                'label' => strip_tags((string) ($field['label'] ?? $name)),
                'value' => (string) $value,
            ];
        }

        return ['email' => (string) $validated['email'], 'submission' => $submission];
    }
}
