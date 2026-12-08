<?php

namespace App\Application\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class TicketCustomFields
{
    private const TYPES = [
        'input', 'number', 'date_picker', 'date_picker_time', 'textarea',
        'colorpicker', 'select', 'multiselect', 'checkbox', 'link',
    ];

    /** @return Collection<int, object> */
    public function visible(bool $staff = false, bool $administrator = false): Collection
    {
        return DB::connection('legacy')->table('customfields')
            ->where('fieldto', 'tickets')->where('active', 1)
            ->when(! $staff, fn ($query) => $query->where('show_on_client_portal', 1))
            ->when(! $administrator, fn ($query) => $query->where('only_admin', 0))
            ->orderBy('field_order')->orderBy('id')->get(['id', 'name', 'type']);
    }

    /** @param Collection<int, object> $fields
     * @return Collection<int, object>
     */
    public function valuesFor(int $ticketId, Collection $fields): Collection
    {
        if ($fields->isEmpty()) {
            return collect();
        }
        $values = DB::connection('legacy')->table('customfieldsvalues')
            ->where('relid', $ticketId)->where('fieldto', 'tickets')
            ->whereIn('fieldid', $fields->pluck('id'))->pluck('value', 'fieldid');

        return $fields->filter(fn (object $field): bool => trim((string) ($values[$field->id] ?? '')) !== '')
            ->map(function (object $field) use ($values): object {
                $html = str_ireplace(['<br>', '<br/>', '<br />'], "\n", (string) $values[$field->id]);
                $url = null;
                if ($field->type === 'link' && preg_match('/<a\s+[^>]*href=["\']([^"\']+)["\']/i', $html, $match)) {
                    $candidate = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (filter_var($candidate, FILTER_VALIDATE_URL)
                        && in_array(strtolower((string) parse_url($candidate, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                        $url = $candidate;
                    }
                }

                return (object) [
                    'name' => $field->name,
                    'value' => html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'url' => $url,
                ];
            })->values();
    }

    /** @return Collection<int, object> */
    public function editable(bool $lock = false): Collection
    {
        $query = DB::connection('legacy')->table('customfields')
            ->where('fieldto', 'tickets')->where('active', 1)
            ->where('show_on_client_portal', 1)->where('only_admin', 0)
            ->orderBy('field_order')->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $fields = $query->get([
            'id', 'name', 'type', 'options', 'required', 'default_value',
            'disalow_client_to_edit', 'field_order',
        ]);

        foreach ($fields as $field) {
            abort_if((int) $field->required === 1 && (int) $field->disalow_client_to_edit === 1,
                503, 'A required ticket custom field cannot be edited by customers.');
            if ((int) $field->disalow_client_to_edit === 1) {
                continue;
            }
            abort_unless(in_array($field->type, self::TYPES, true), 503, 'Unsupported customer ticket custom field type.');
            if (in_array($field->type, ['select', 'multiselect', 'checkbox'], true)) {
                abort_if($this->options($field) === [], 503, 'A ticket custom field has no choices.');
            }
        }

        return $fields->filter(fn (object $field) => (int) $field->disalow_client_to_edit !== 1)->values();
    }

    /** @return Collection<int, object> */
    public function editableForStaff(bool $administrator, bool $lock = false): Collection
    {
        $query = DB::connection('legacy')->table('customfields')
            ->where('fieldto', 'tickets')->where('active', 1)
            ->when(! $administrator, fn ($query) => $query->where('only_admin', 0))
            ->orderBy('field_order')->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $fields = $query->get([
            'id', 'name', 'type', 'options', 'required', 'default_value',
            'disalow_client_to_edit', 'only_admin', 'field_order',
        ]);
        foreach ($fields as $field) {
            abort_unless(in_array($field->type, self::TYPES, true), 503, 'Unsupported staff ticket custom field type.');
            if (in_array($field->type, ['select', 'multiselect', 'checkbox'], true)) {
                abort_if($this->options($field) === [], 503, 'A ticket custom field has no choices.');
            }
        }

        return $fields;
    }

    /** @param Collection<int, object> $fields
     * @return array<int, string>
     */
    public function rawValuesFor(int $ticketId, Collection $fields): array
    {
        if ($fields->isEmpty()) {
            return [];
        }

        return DB::connection('legacy')->table('customfieldsvalues')
            ->where('relid', $ticketId)->where('fieldto', 'tickets')
            ->whereIn('fieldid', $fields->pluck('id'))->pluck('value', 'fieldid')
            ->mapWithKeys(fn ($value, $id) => [(int) $id => (string) $value])->all();
    }

    /** @return list<string> */
    public function options(object $field): array
    {
        return array_values(array_unique(array_filter(
            array_map('trim', explode(',', (string) $field->options)),
            fn (string $value): bool => $value !== '',
        )));
    }

    /** @param Collection<int, object> $fields */
    public function fingerprint(Collection $fields): string
    {
        return hash('sha256', json_encode($fields->map(fn (object $field): array => [
            (int) $field->id, $field->type, $field->options, (int) $field->required,
            (int) $field->disalow_client_to_edit, (int) ($field->only_admin ?? 0),
        ])->all(), JSON_THROW_ON_ERROR));
    }

    /**
     * @param  Collection<int, object>  $fields
     * @return array<int, string>
     */
    public function validate(Request $request, Collection $fields): array
    {
        $submitted = $request->input('custom_fields', []);
        if (! is_array($submitted) || array_diff(array_keys($submitted), ['tickets']) !== []) {
            throw ValidationException::withMessages(['custom_fields' => 'Invalid ticket custom fields.']);
        }
        $values = $submitted['tickets'] ?? [];
        if (! is_array($values)) {
            throw ValidationException::withMessages(['custom_fields.tickets' => 'Invalid ticket custom fields.']);
        }
        $allowedIds = $fields->pluck('id')->map(fn ($id): string => (string) $id)->all();
        foreach (array_keys($values) as $id) {
            if (! in_array((string) $id, $allowedIds, true)) {
                throw ValidationException::withMessages(['custom_fields.tickets' => 'Unknown or unavailable ticket custom field.']);
            }
        }

        $rules = ['custom_fields' => ['sometimes', 'array'], 'custom_fields.tickets' => ['sometimes', 'array']];
        foreach ($fields as $field) {
            $key = 'custom_fields.tickets.'.$field->id;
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
        $submittedValues = $validated['custom_fields']['tickets'] ?? [];
        $result = [];
        foreach ($fields as $field) {
            $value = $submittedValues[$field->id] ?? null;
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            if (in_array($field->type, ['checkbox', 'multiselect'], true)) {
                $value = implode(', ', $value);
            } elseif ($field->type === 'date_picker_time') {
                $value = str_replace('T', ' ', $value).':00';
            } elseif ($field->type === 'textarea') {
                $value = nl2br(e(trim($value)));
            } elseif ($field->type === 'link') {
                $url = $value['url'] ?? '';
                if ($url === '') {
                    continue;
                }
                $title = trim($value['title'] ?? '') ?: $url;
                $value = '<a href="'.e($url).'" target="_blank" rel="noopener noreferrer">'.e($title).'</a>';
            } else {
                $value = trim($value);
            }
            if ($value !== '') {
                $result[(int) $field->id] = $value;
            }
        }

        return $result;
    }

    /** @param array<int, string> $values */
    public function store(int $ticketId, array $values): void
    {
        foreach ($values as $fieldId => $value) {
            DB::connection('legacy')->table('customfieldsvalues')->insert([
                'relid' => $ticketId,
                'fieldid' => $fieldId,
                'fieldto' => 'tickets',
                'value' => $value,
            ]);
        }
    }

    /** @param Collection<int, object> $fields
     * @param  array<int, string>  $values
     */
    public function replaceForStaff(int $ticketId, Collection $fields, array $values): bool
    {
        $changed = false;
        foreach ($fields as $field) {
            $query = DB::connection('legacy')->table('customfieldsvalues')
                ->where('relid', $ticketId)->where('fieldto', 'tickets')->where('fieldid', $field->id);
            $rows = $query->lockForUpdate()->get(['id', 'value']);
            if ($rows->count() > 1) {
                throw ValidationException::withMessages(['custom_fields' => 'Duplicate ticket custom field values require repair.']);
            }
            $value = $values[(int) $field->id] ?? null;
            if ($value === null) {
                if ($rows->isNotEmpty()) {
                    $query->delete();
                    $changed = true;
                }
            } elseif ($rows->isEmpty()) {
                DB::connection('legacy')->table('customfieldsvalues')->insert([
                    'relid' => $ticketId, 'fieldid' => $field->id, 'fieldto' => 'tickets', 'value' => $value,
                ]);
                $changed = true;
            } elseif ($rows->first()->value !== $value) {
                $query->update(['value' => $value]);
                $changed = true;
            }
        }

        return $changed;
    }
}
