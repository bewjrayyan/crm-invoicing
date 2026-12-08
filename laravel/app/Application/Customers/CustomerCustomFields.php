<?php

namespace App\Application\Customers;

use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CustomerCustomFields
{
    private const TYPES = [
        'input', 'number', 'date_picker', 'date_picker_time', 'textarea',
        'colorpicker', 'select', 'multiselect', 'checkbox', 'link',
    ];

    public function __construct(private LegacyActivityLogger $activity) {}

    /** @return Collection<int, object> */
    public function fields(Staff $staff, bool $editable = false, string $fieldTo = 'customers'): Collection
    {
        $this->assertFieldTo($fieldTo);
        $fields = DB::connection('legacy')->table('customfields')
            ->where('fieldto', $fieldTo)->where('active', 1)
            ->when(! $staff->isAdministrator(), fn ($query) => $query->where('only_admin', 0))
            ->orderBy('field_order')->orderBy('id')
            ->get(['id', 'name', 'type', 'options', 'required', 'default_value', 'only_admin']);

        if ($editable) {
            foreach ($fields as $field) {
                abort_unless(in_array($field->type, self::TYPES, true), 503, 'Unsupported custom field type.');
                if (in_array($field->type, ['select', 'multiselect', 'checkbox'], true)) {
                    abort_if($this->options($field) === [], 503, 'A custom field has no choices.');
                }
            }
        }

        return $fields;
    }

    /** @param Collection<int, object> $fields
     * @return array<int, string>
     */
    public function values(int $relId, Collection $fields, string $fieldTo = 'customers'): array
    {
        $this->assertFieldTo($fieldTo);
        if ($fields->isEmpty()) {
            return [];
        }

        return DB::connection('legacy')->table('customfieldsvalues')
            ->where('relid', $relId)->where('fieldto', $fieldTo)
            ->whereIn('fieldid', $fields->pluck('id'))
            ->pluck('value', 'fieldid')->mapWithKeys(fn ($value, $id) => [(int) $id => (string) $value])->all();
    }

    /** @return list<string> */
    public function options(object $field): array
    {
        return array_values(array_unique(array_filter(
            array_map('trim', explode(',', (string) $field->options)),
            fn (string $option): bool => $option !== '',
        )));
    }

    public function plainText(?string $value): string
    {
        $withBreaks = preg_replace('~<br\s*/?>\r?\n?~i', "\n", (string) $value) ?? (string) $value;

        return trim(html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** @return array{url: string, title: string} */
    public function linkValue(?string $value): array
    {
        $html = (string) $value;
        if (preg_match('/<a\s+[^>]*href=["\']([^"\']+)["\']/i', $html, $match) !== 1) {
            return ['url' => '', 'title' => $this->plainText($html)];
        }
        $url = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return ['url' => filter_var($url, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) ? $url : '',
            'title' => $this->plainText($html)];
    }

    /** @param Collection<int, object> $fields
     * @return array<int, string>
     */
    public function validate(Request $request, Collection $fields, string $fieldTo = 'customers'): array
    {
        $this->assertFieldTo($fieldTo);
        $submitted = $request->input('custom_fields', []);
        if (! is_array($submitted) || array_diff(array_keys($submitted), [$fieldTo]) !== []) {
            throw ValidationException::withMessages(['custom_fields' => 'Invalid custom fields.']);
        }
        $values = $submitted[$fieldTo] ?? [];
        if (! is_array($values)) {
            throw ValidationException::withMessages(['custom_fields.'.$fieldTo => 'Invalid custom fields.']);
        }
        $allowed = $fields->pluck('id')->map(fn ($id): string => (string) $id)->all();
        foreach (array_keys($values) as $id) {
            if (! in_array((string) $id, $allowed, true)) {
                throw ValidationException::withMessages(['custom_fields.'.$fieldTo => 'Unknown or unavailable custom field.']);
            }
        }

        $rules = ['custom_fields' => ['sometimes', 'array'], 'custom_fields.'.$fieldTo => ['sometimes', 'array']];
        foreach ($fields as $field) {
            $key = 'custom_fields.'.$fieldTo.'.'.$field->id;
            $required = (int) $field->required === 1 ? 'required' : 'nullable';
            $rules[$key] = match ($field->type) {
                'select' => [$required, 'string', Rule::in($this->options($field))],
                'checkbox', 'multiselect' => [$required, 'array', 'max:30'],
                'number' => [$required, 'string', 'max:100', 'regex:/^-?\d+(?:\.\d+)?$/'],
                'date_picker' => [$required, 'date_format:Y-m-d'],
                'date_picker_time' => [$required, 'date_format:Y-m-d\TH:i'],
                'colorpicker' => [$required, 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'link' => [$required, 'array'],
                default => [$required, 'string', 'max:10000'],
            };
            if (in_array($field->type, ['checkbox', 'multiselect'], true)) {
                $rules[$key.'.*'] = ['string', 'distinct', Rule::in($this->options($field))];
            }
            if ($field->type === 'link') {
                $rules[$key.'.url'] = [(int) $field->required === 1 ? 'required' : 'nullable', 'url:http,https', 'max:2000'];
                $rules[$key.'.title'] = ['nullable', 'string', 'max:255'];
            }
        }

        $validated = $request->validate($rules);
        $input = $validated['custom_fields'][$fieldTo] ?? [];
        $result = [];
        foreach ($fields as $field) {
            $value = $input[$field->id] ?? null;
            $result[(int) $field->id] = match ($field->type) {
                'checkbox', 'multiselect' => implode(', ', $value ?? []),
                'date_picker_time' => $value ? str_replace('T', ' ', $value).':00' : '',
                'textarea' => $value ? nl2br(e(trim($value))) : '',
                'link' => $this->storedLink($value ?? []),
                default => trim((string) ($value ?? '')),
            };
        }

        return $result;
    }

    /** @param Collection<int, object> $fields
     * @param  array<int, string>  $values
     */
    public function save(Customer $customer, Staff $staff, Collection $fields, array $values): void
    {
        DB::connection('legacy')->transaction(function () use ($customer, $staff, $fields, $values): void {
            Customer::query()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();
            $current = $this->fields($staff, editable: true);
            abort_unless($this->fingerprint($current) === $this->fingerprint($fields), 409,
                'Customer custom fields changed while the form was open. Reload and try again.');

            $changed = $this->writeValues((int) $customer->getKey(), 'customers', $values);

            if ($changed) {
                $this->activity->record('Customer Info Updated [ID: '.$customer->getKey().']', $staff);
            }
        });
    }

    /** Called inside the contact write transaction after the contact has been saved.
     * @param  Collection<int, object>  $fields
     * @param  array<int, string>  $values
     */
    public function saveForContact(int $contactId, Staff $staff, Collection $fields, array $values): bool
    {
        return $this->saveForRelation($contactId, $staff, $fields, $values, 'contacts');
    }

    /** @param Collection<int, object> $fields
     * @param  array<int, string>  $values
     */
    public function saveForLead(int $leadId, Staff $staff, Collection $fields, array $values): bool
    {
        return $this->saveForRelation($leadId, $staff, $fields, $values, 'leads');
    }

    /** @param Collection<int, object> $fields
     * @param  array<int, string>  $values
     */
    public function saveForExpense(int $expenseId, Staff $staff, Collection $fields, array $values): bool
    {
        return $this->saveForRelation($expenseId, $staff, $fields, $values, 'expenses');
    }

    /** @param Collection<int, object> $fields
     * @param  array<int, string>  $values
     */
    private function saveForRelation(int $relId, Staff $staff, Collection $fields, array $values, string $fieldTo): bool
    {
        abort_unless(DB::connection('legacy')->transactionLevel() > 0, 500);
        $current = $this->fields($staff, editable: true, fieldTo: $fieldTo);
        abort_unless($this->fingerprint($current) === $this->fingerprint($fields), 409,
            'Custom fields changed while the form was open. Reload and try again.');

        return $this->writeValues($relId, $fieldTo, $values);
    }

    /** @param array<int, string> $values */
    private function writeValues(int $relId, string $fieldTo, array $values): bool
    {
        $changed = false;
        foreach ($values as $fieldId => $value) {
            $query = DB::connection('legacy')->table('customfieldsvalues')
                ->where('relid', $relId)->where('fieldto', $fieldTo)->where('fieldid', $fieldId);
            $existing = $query->first(['id', 'value']);
            if ($existing && $existing->value !== $value) {
                $query->update(['value' => $value]);
                $changed = true;
            } elseif (! $existing && $value !== '') {
                DB::connection('legacy')->table('customfieldsvalues')->insert([
                    'relid' => $relId, 'fieldid' => $fieldId,
                    'fieldto' => $fieldTo, 'value' => $value,
                ]);
                $changed = true;
            }
        }

        return $changed;
    }

    private function assertFieldTo(string $fieldTo): void
    {
        abort_unless(in_array($fieldTo, ['customers', 'contacts', 'leads', 'expenses'], true), 500);
    }

    /** @param array<string, string> $link */
    private function storedLink(array $link): string
    {
        $url = trim($link['url'] ?? '');
        if ($url === '') {
            return '';
        }
        $title = trim($link['title'] ?? '') ?: $url;

        return '<a href="'.e($url).'" target="_blank" rel="noopener noreferrer">'.e($title).'</a>';
    }

    /** @param Collection<int, object> $fields */
    private function fingerprint(Collection $fields): string
    {
        return hash('sha256', json_encode($fields->map(fn ($field) => [
            $field->id, $field->type, $field->options, $field->required, $field->only_admin,
        ])->all(), JSON_THROW_ON_ERROR));
    }
}
