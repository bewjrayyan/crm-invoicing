<?php

namespace App\Http\Controllers\Admin;

use App\Application\EstimateRequests\NormalizeFormSubmission;
use App\Http\Controllers\Controller;
use App\Infrastructure\Legacy\LegacyActivityLogger;
use App\Models\EstimateRequestForm;
use App\Models\EstimateRequestStatus;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

final class EstimateRequestFormController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);
        $forms = EstimateRequestForm::query()->orderByDesc('dateadded')->orderByDesc('id')
            ->paginate(25);
        $counts = DB::connection('legacy')->table('estimate_requests')
            ->whereIn('from_form_id', $forms->getCollection()->modelKeys())
            ->selectRaw('from_form_id, COUNT(*) AS total')->groupBy('from_form_id')
            ->pluck('total', 'from_form_id');
        $statuses = EstimateRequestStatus::query()->pluck('name', 'id');

        $writesEnabled = $this->writesEnabled();

        return view('admin.estimate-requests.forms', compact('forms', 'counts', 'statuses', 'writesEnabled'));
    }

    public function create(Request $request): View
    {
        $this->authorizeAdmin($request);
        abort_unless($this->writesEnabled(), 503);
        $statuses = EstimateRequestStatus::query()->orderBy('statusorder')->orderBy('id')->get(['id', 'name']);
        $staffMembers = Staff::query()->where('active', 1)->where('is_not_staff', 0)
            ->orderBy('firstname')->get(['staffid', 'firstname', 'lastname']);

        return view('admin.estimate-requests.create-form', compact('statuses', 'staffMembers'));
    }

    public function store(Request $request, LegacyActivityLogger $activity): RedirectResponse
    {
        $staff = $this->authorizeAdmin($request);
        abort_unless(config('legacy.estimate_requests.form_writes_enabled'), 503);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'status' => ['required', 'integer', Rule::exists('legacy.estimate_request_status', 'id')],
            'responsible' => ['nullable', 'integer', Rule::exists('legacy.staff', 'staffid')->where('active', 1)->where('is_not_staff', 0)],
            'submit_btn_name' => ['required', 'string', 'max:100'],
            'success_submit_msg' => ['nullable', 'string', 'max:10000'],
        ]);
        $name = trim($data['name']);
        $button = trim($data['submit_btn_name']);
        if ($name === '' || $button === '') {
            throw ValidationException::withMessages(['name' => 'Form and button names cannot be blank.']);
        }
        $id = DB::connection('legacy')->transaction(function () use ($data, $name, $button, $staff, $activity): int {
            abort_unless(EstimateRequestStatus::query()->whereKey($data['status'])->exists(), 422);
            do {
                $key = bin2hex(random_bytes(16));
            } while (EstimateRequestForm::query()->where('form_key', $key)->exists());
            $formId = DB::connection('legacy')->table('estimate_request_forms')->insertGetId([
                'form_key' => $key, 'type' => '', 'name' => $name,
                'form_data' => json_encode([[
                    'type' => 'text', 'subtype' => 'email', 'required' => true,
                    'label' => 'Email', 'className' => 'form-control', 'name' => 'email',
                ]], JSON_THROW_ON_ERROR),
                'recaptcha' => 0, 'status' => (int) $data['status'],
                'submit_btn_name' => $button, 'submit_btn_text_color' => '#ffffff',
                'submit_btn_bg_color' => '#84c529',
                'success_submit_msg' => nl2br($data['success_submit_msg'] ?? ''),
                'submit_action' => 0, 'submit_redirect_url' => '', 'language' => '',
                'dateadded' => now()->toDateTimeString(), 'notify_type' => null,
                'notify_ids' => serialize([]), 'responsible' => (int) ($data['responsible'] ?? 0),
                'notify_request_submitted' => 0,
            ]);
            $activity->record('New Estimate Request Form Added ['.$name.']', $staff);

            return $formId;
        });

        return to_route('staff.estimate-requests.forms.show', $id)->with('status', 'Estimate request form created on the Laravel clone. Public intake remains disabled.');
    }

    public function show(Request $request, EstimateRequestForm $form): View
    {
        $this->authorizeAdmin($request);
        $decoded = json_decode((string) $form->form_data, true);
        $fields = [];
        foreach (is_array($decoded) ? $decoded : [] as $index => $field) {
            if (! is_array($field)) {
                continue;
            }
            $fields[] = [
                'index' => $index,
                'name' => (string) ($field['name'] ?? ''),
                'label' => strip_tags((string) ($field['label'] ?? $field['name'] ?? '')),
                'type' => (string) ($field['type'] ?? ''),
                'required' => (bool) ($field['required'] ?? false),
                'placeholder' => (string) ($field['placeholder'] ?? ''),
                'options' => collect($field['values'] ?? [])->filter(fn (mixed $option): bool => is_array($option))
                    ->map(fn (array $option): string => (string) ($option['value'] ?? '').'|'.(string) ($option['label'] ?? ''))
                    ->implode("\n"),
            ];
        }
        $count = DB::connection('legacy')->table('estimate_requests')->where('from_form_id', $form->getKey())->count();
        $defaultStatus = EstimateRequestStatus::query()->find($form->status);
        $statuses = EstimateRequestStatus::query()->orderBy('statusorder')->orderBy('id')->get(['id', 'name']);
        $staffMembers = Staff::query()->where('active', 1)->where('is_not_staff', 0)
            ->orderBy('firstname')->get(['staffid', 'firstname', 'lastname']);
        $roles = DB::connection('legacy')->table('roles')->orderBy('name')->get(['roleid', 'name']);
        $notifyIds = @unserialize((string) $form->notify_ids, ['allowed_classes' => false]);
        $notifyIds = is_array($notifyIds) ? array_values(array_filter($notifyIds, 'is_numeric')) : [];
        $successMessage = preg_replace('~<br\s*/?>~i', "\n", (string) $form->success_submit_msg);
        $writesEnabled = config('legacy.estimate_requests.form_writes_enabled')
            && config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');

        return view('admin.estimate-requests.form', compact(
            'form', 'fields', 'count', 'defaultStatus', 'statuses', 'staffMembers', 'roles', 'notifyIds', 'successMessage', 'writesEnabled',
        ));
    }

    public function preview(Request $request, EstimateRequestForm $form): View
    {
        $this->authorizeAdmin($request);
        $decoded = json_decode((string) $form->form_data, true);
        $fields = [];
        foreach (is_array($decoded) ? $decoded : [] as $field) {
            if (! is_array($field)) {
                continue;
            }
            $type = (string) ($field['type'] ?? '');
            $choices = [];
            foreach (is_array($field['values'] ?? null) ? $field['values'] : [] as $choice) {
                if (is_array($choice)) {
                    $choices[] = [
                        'value' => (string) ($choice['value'] ?? ''),
                        'label' => strip_tags((string) ($choice['label'] ?? $choice['value'] ?? '')),
                    ];
                }
            }
            $fields[] = [
                'type' => $type,
                'name' => (string) ($field['name'] ?? ''),
                'input_type' => in_array($type, ['date', 'datetime-local', 'number'], true) ? $type
                    : (($type === 'email' || ($field['subtype'] ?? null) === 'email') ? 'email' : 'text'),
                'label' => trim(strip_tags((string) ($field['label'] ?? $field['name'] ?? 'Untitled field'))),
                'placeholder' => (string) ($field['placeholder'] ?? ''),
                'required' => ! empty($field['required']),
                'choices' => $choices,
            ];
        }

        return view('admin.estimate-requests.preview-form', compact('form', 'fields'));
    }

    public function validatePreview(Request $request, EstimateRequestForm $form, NormalizeFormSubmission $normalizer): RedirectResponse
    {
        $this->authorizeAdmin($request);
        try {
            $normalizer->handle((string) $form->form_data, $request->except('_token'));
        } catch (UnexpectedValueException $exception) {
            abort(503, $exception->getMessage());
        }

        return to_route('staff.estimate-requests.forms.preview', $form)
            ->with('status', 'Sample values passed validation. No request was saved or sent.');
    }

    public function update(Request $request, EstimateRequestForm $form): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(config('legacy.estimate_requests.form_writes_enabled'), 503);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'status' => ['required', 'integer', Rule::exists('legacy.estimate_request_status', 'id')],
            'responsible' => ['nullable', 'integer', Rule::exists('legacy.staff', 'staffid')->where('active', 1)->where('is_not_staff', 0)],
            'recaptcha' => ['required', 'boolean'],
            'submit_btn_name' => ['required', 'string', 'max:100'],
            'submit_btn_text_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'submit_btn_bg_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'success_submit_msg' => ['nullable', 'string', 'max:10000'],
            'submit_action' => ['required', 'integer', Rule::in([0, 1])],
            'submit_redirect_url' => ['nullable', 'required_if:submit_action,1', 'url:http,https', 'max:2000'],
            'language' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z_-]+$/'],
            'notify_request_submitted' => ['required', 'boolean'],
            'notify_type' => ['nullable', Rule::in(['specific_staff', 'roles', 'assigned'])],
            'notify_ids_staff' => ['array', 'max:100'],
            'notify_ids_staff.*' => ['integer', 'min:1'],
            'notify_ids_roles' => ['array', 'max:100'],
            'notify_ids_roles.*' => ['integer', 'min:1'],
        ]);
        $data['name'] = trim($data['name']);
        $data['submit_btn_name'] = trim($data['submit_btn_name']);
        if ($data['name'] === '' || $data['submit_btn_name'] === '') {
            throw ValidationException::withMessages(['name' => 'Form and button names cannot be blank.']);
        }
        $notify = (bool) $data['notify_request_submitted'];
        $notifyType = $notify ? ($data['notify_type'] ?? null) : null;
        if ($notify && ! in_array($notifyType, ['specific_staff', 'roles', 'assigned'], true)) {
            throw ValidationException::withMessages(['notify_type' => 'Choose who receives staff notifications.']);
        }
        $notifyIds = $notify && $notifyType !== 'assigned'
            ? array_values(array_unique(array_map('intval', $notifyType === 'roles'
                ? ($data['notify_ids_roles'] ?? []) : ($data['notify_ids_staff'] ?? [])))) : [];
        if ($notifyType === 'assigned' && empty($data['responsible'])) {
            throw ValidationException::withMessages(['responsible' => 'Select a responsible staff member for assigned notifications.']);
        }
        if ($notify && $notifyType !== 'assigned' && $notifyIds === []) {
            throw ValidationException::withMessages(['notify_ids' => 'Select at least one notification recipient.']);
        }
        if ($notifyIds !== []) {
            $table = $notifyType === 'roles' ? 'roles' : 'staff';
            $key = $notifyType === 'roles' ? 'roleid' : 'staffid';
            $query = DB::connection('legacy')->table($table)->whereIn($key, $notifyIds);
            if ($notifyType === 'specific_staff') {
                $query->where('active', 1)->where('is_not_staff', 0);
            }
            if ($query->count() !== count($notifyIds)) {
                throw ValidationException::withMessages(['notify_ids' => 'One or more notification recipients are unavailable.']);
            }
        }
        DB::connection('legacy')->transaction(function () use ($form, $data, $notify, $notifyType, $notifyIds): void {
            $locked = EstimateRequestForm::query()->whereKey($form->getKey())->lockForUpdate()->firstOrFail();
            abort_unless(EstimateRequestStatus::query()->whereKey($data['status'])->exists(), 422);
            $locked->name = $data['name'];
            $locked->status = (int) $data['status'];
            $locked->responsible = (int) ($data['responsible'] ?? 0);
            $locked->recaptcha = (int) $data['recaptcha'];
            $locked->submit_btn_name = $data['submit_btn_name'];
            $locked->submit_btn_text_color = $data['submit_btn_text_color'];
            $locked->submit_btn_bg_color = $data['submit_btn_bg_color'];
            $locked->success_submit_msg = nl2br($data['success_submit_msg'] ?? '');
            $locked->submit_action = (int) $data['submit_action'];
            $locked->submit_redirect_url = $data['submit_action'] == 1 ? $data['submit_redirect_url'] : '';
            $locked->language = $data['language'] ?? '';
            $locked->notify_request_submitted = (int) $notify;
            $locked->notify_type = $notifyType;
            $locked->notify_ids = serialize($notifyIds);
            if ($locked->isDirty()) {
                $locked->save();
            }
        });

        return to_route('staff.estimate-requests.forms.show', $form)->with('status', 'Form settings saved on the Laravel clone. Public intake remains disabled.');
    }

    public function destroy(Request $request, EstimateRequestForm $form, LegacyActivityLogger $activity): RedirectResponse
    {
        $staff = $this->authorizeAdmin($request);
        abort_unless(config('legacy.estimate_requests.form_writes_enabled'), 503);
        $request->validate(['confirm_form_name' => ['required', 'string', Rule::in([$form->name])]]);
        DB::connection('legacy')->transaction(function () use ($form, $staff, $activity, $request): void {
            $locked = EstimateRequestForm::query()->whereKey($form->getKey())->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals((string) $locked->name, (string) $request->input('confirm_form_name')), 409);
            DB::connection('legacy')->table('estimate_requests')->where('from_form_id', $locked->getKey())
                ->update(['from_form_id' => 0]);
            $locked->delete();
            $activity->record('Estimate Request Form Deleted ['.$locked->getKey().']', $staff);
        });

        return to_route('staff.estimate-requests.forms.index')->with('status', 'Form deleted. Historical requests remain available without a form link.');
    }

    public function updateFields(Request $request, EstimateRequestForm $form): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(config('legacy.estimate_requests.form_writes_enabled'), 503);
        $data = $request->validate([
            'action' => ['required', Rule::in(['add', 'update', 'delete', 'up', 'down'])],
            'index' => ['nullable', 'integer', 'min:0'],
            'type' => ['nullable', Rule::in(['email', 'text', 'number', 'textarea', 'date', 'datetime-local', 'select', 'checkbox-group', 'radio-group', 'file', 'header', 'paragraph'])],
            'label' => ['nullable', 'string', 'max:191'],
            'name' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z][A-Za-z0-9_-]*$/'],
            'placeholder' => ['nullable', 'string', 'max:191'],
            'required' => ['nullable', 'boolean'],
            'option_lines' => ['nullable', 'string', 'max:5000'],
        ]);
        DB::connection('legacy')->transaction(function () use ($form, $data): void {
            $locked = EstimateRequestForm::query()->whereKey($form->getKey())->lockForUpdate()->firstOrFail();
            $fields = json_decode((string) $locked->form_data, true);
            if (! is_array($fields) || ! array_is_list($fields) || count($fields) > 100) {
                throw ValidationException::withMessages(['action' => 'The stored field definition is not a supported list.']);
            }
            $action = $data['action'];
            if ($action === 'add') {
                if (count($fields) >= 100) {
                    throw ValidationException::withMessages(['action' => 'A form can contain at most 100 fields.']);
                }
                $type = $data['type'] ?? null;
                if (! $type) {
                    throw ValidationException::withMessages(['type' => 'Choose a field type.']);
                }
                $label = $this->plainLabel($data['label'] ?? '');
                $name = in_array($type, ['header', 'paragraph'], true) ? null
                    : ($type === 'email' ? 'email' : ($type === 'file' ? 'file-input' : ($data['name'] ?? '')));
                if ($name === '') {
                    $name = str_replace('-group', '', $type).'-'.bin2hex(random_bytes(5));
                }
                if ($name !== null && collect($fields)->contains(fn (mixed $field): bool => is_array($field) && ($field['name'] ?? null) === $name)) {
                    throw ValidationException::withMessages(['name' => 'Field name already exists.']);
                }
                $field = ['type' => $type === 'email' ? 'text' : $type, 'label' => $label];
                if ($name !== null) {
                    $field['name'] = $name;
                    $field['className'] = 'form-control';
                }
                if ($type === 'email') {
                    $field['subtype'] = 'email';
                    $field['required'] = true;
                } elseif ($type === 'header') {
                    $field['subtype'] = 'h3';
                } elseif ($type === 'paragraph') {
                    $field['subtype'] = 'p';
                } elseif ($type === 'text') {
                    $field['subtype'] = 'text';
                } elseif (! in_array($type, ['header', 'paragraph'], true) && ! empty($data['required'])) {
                    $field['required'] = true;
                }
                if (! empty($data['placeholder']) && $name !== null) {
                    $field['placeholder'] = $data['placeholder'];
                }
                if (in_array($type, ['select', 'checkbox-group', 'radio-group'], true)) {
                    $field['values'] = $this->options($data['option_lines'] ?? '');
                }
                $fields[] = $field;
            } else {
                $index = $data['index'] ?? null;
                if ($index === null || ! isset($fields[$index]) || ! is_array($fields[$index])) {
                    throw ValidationException::withMessages(['index' => 'Select an existing field.']);
                }
                $field = $fields[$index];
                $isEmail = ($field['name'] ?? null) === 'email';
                if ($action === 'delete') {
                    if ($isEmail) {
                        throw ValidationException::withMessages(['action' => 'The required email field cannot be removed.']);
                    }
                    array_splice($fields, $index, 1);
                } elseif ($action === 'up' || $action === 'down') {
                    $target = $index + ($action === 'up' ? -1 : 1);
                    if ($target < 0 || $target >= count($fields)) {
                        throw ValidationException::withMessages(['index' => 'Field is already at the edge.']);
                    }
                    [$fields[$target], $fields[$index]] = [$fields[$index], $fields[$target]];
                } else {
                    $field['label'] = $this->plainLabel($data['label'] ?? '');
                    if (! in_array($field['type'] ?? '', ['header', 'paragraph'], true)) {
                        $field['placeholder'] = $data['placeholder'] ?? '';
                        if ($isEmail) {
                            $field['required'] = true;
                            $field['subtype'] = 'email';
                        } elseif (! empty($data['required'])) {
                            $field['required'] = true;
                        } else {
                            unset($field['required']);
                        }
                        if (in_array($field['type'] ?? '', ['select', 'checkbox-group', 'radio-group'], true)) {
                            $field['values'] = $this->options($data['option_lines'] ?? '', $field['values'] ?? []);
                        }
                    }
                    $fields[$index] = $field;
                }
            }
            $email = collect($fields)->filter(fn (mixed $field): bool => is_array($field)
                && ($field['name'] ?? null) === 'email'
                && (($field['type'] ?? null) === 'email' || ($field['subtype'] ?? null) === 'email')
                && ! empty($field['required']));
            if ($email->count() !== 1) {
                throw ValidationException::withMessages(['action' => 'The form must retain exactly one required email field.']);
            }
            $encoded = json_encode(array_values($fields), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if (strlen($encoded) > 65535) {
                throw ValidationException::withMessages(['action' => 'Form fields exceed the 64 KB editor limit.']);
            }
            $locked->form_data = $encoded;
            if ($locked->isDirty('form_data')) {
                $locked->save();
            }
        });

        return to_route('staff.estimate-requests.forms.show', $form)->with('status', 'Form fields updated on the Laravel clone. Public intake remains disabled.');
    }

    private function plainLabel(string $value): string
    {
        $label = trim($value);
        if ($label === '' || strip_tags($label) !== $label) {
            throw ValidationException::withMessages(['label' => 'Use a non-empty plain-text label.']);
        }

        return $label;
    }

    private function options(string $lines, array $existing = []): array
    {
        $result = [];
        $existingByValue = [];
        foreach ($existing as $option) {
            if (is_array($option) && isset($option['value'])) {
                $existingByValue[(string) $option['value']] = $option;
            }
        }
        foreach (preg_split('/\r\n|\r|\n/', trim($lines)) as $line) {
            if ($line === '') {
                continue;
            }
            [$value, $label] = array_pad(explode('|', $line, 2), 2, '');
            $value = trim($value);
            $label = trim($label);
            if ($value === '' || $label === '' || strlen($value) > 100 || mb_strlen($label) > 191
                || strip_tags($value) !== $value || strip_tags($label) !== $label) {
                throw ValidationException::withMessages(['option_lines' => 'Each option must be plain text in value|label format.']);
            }
            $result[] = array_replace($existingByValue[$value] ?? [], ['value' => $value, 'label' => $label]);
        }
        if ($result === [] || count($result) > 50 || count(array_unique(array_column($result, 'value'))) !== count($result)) {
            throw ValidationException::withMessages(['option_lines' => 'Provide 1–50 unique options in value|label format.']);
        }

        return $result;
    }

    private function authorizeAdmin(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        abort_unless($staff->isAdministrator(), 403);

        return $staff;
    }

    private function writesEnabled(): bool
    {
        return (bool) config('legacy.estimate_requests.form_writes_enabled')
            && (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only');
    }
}
