<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

final class StaffCapabilityRegistry
{
    /**
     * @return array<string, array{name: string, capabilities: array<string, array{name: string, not_applicable?: bool}>, help?: array<string, string>}>
     */
    public function all(): array
    {
        $viewOwn = $this->capability('View own');
        $view = $this->capability('View (global)');
        $create = $this->capability('Create');
        $edit = $this->capability('Edit');
        $delete = $this->capability('Delete');
        $all = compact('viewOwn', 'view', 'create', 'edit', 'delete');
        $all = [
            'view_own' => $all['viewOwn'],
            'view' => $all['view'],
            'create' => $all['create'],
            'edit' => $all['edit'],
            'delete' => $all['delete'],
        ];
        $withoutViewOwn = array_diff_key($all, ['view_own' => true]);
        $notApplicableViewOwn = $all;
        $notApplicableViewOwn['view_own']['not_applicable'] = true;

        $permissions = [
            'bulk_pdf_exporter' => $this->feature('Bulk PDF exporter', ['view' => $view]),
            'contracts' => $this->feature('Contracts', $all + ['view_all_templates' => $this->capability('View all templates')]),
            'credit_notes' => $this->feature('Credit notes', $all),
            'customers' => $this->feature('Customers', $notApplicableViewOwn, ['view_own' => 'Customer access is based on assigned administrators.']),
            'email_templates' => $this->feature('Email templates', ['view' => $view, 'edit' => $edit]),
            'estimates' => $this->feature('Estimates', $all),
            'expenses' => $this->feature('Expenses', $all),
            'invoices' => $this->feature('Invoices', $all),
            'items' => $this->feature('Items', $withoutViewOwn),
            'knowledge_base' => $this->feature('Knowledge base', $withoutViewOwn),
            'payments' => $this->feature('Payments', $notApplicableViewOwn, ['view_own' => 'Payment access is inherited from invoice access.']),
            'projects' => $this->feature('Projects', $notApplicableViewOwn + [
                'create_milestones' => $this->capability('Create timesheets'),
                'edit_milestones' => $this->capability('Edit milestones'),
                'delete_milestones' => $this->capability('Delete milestones'),
            ], [
                'view' => 'Global view permits access to all projects.',
                'view_own' => 'Own project access is based on assignment.',
            ]),
            'proposals' => $this->feature('Proposals', $all + ['view_all_templates' => $this->capability('View all templates')]),
            'reports' => $this->feature('Reports', ['view' => $view, 'view-timesheets' => $this->capability('View timesheet report')]),
            'roles' => $this->feature('Roles', $withoutViewOwn),
            'settings' => $this->feature('Settings', ['view' => $view, 'edit' => $edit]),
            'staff' => $this->feature('Staff', $withoutViewOwn),
            'subscriptions' => $this->feature('Subscriptions', $all),
            'tasks' => $this->feature('Tasks', $notApplicableViewOwn + [
                'edit_timesheet' => $this->capability('Edit timesheets'),
                'edit_own_timesheet' => $this->capability('Edit own timesheets'),
                'delete_timesheet' => $this->capability('Delete timesheets'),
                'delete_own_timesheet' => $this->capability('Delete own timesheets'),
            ], [
                'view' => 'Global view permits access to all tasks.',
                'view_own' => 'Own task access is based on assignment.',
            ]),
            'checklist_templates' => $this->feature('Checklist templates', ['create' => $create, 'delete' => $delete]),
            'estimate_request' => $this->feature('Estimate requests', $all),
            'leads' => $this->feature('Leads', ['view' => $view, 'delete' => $delete], ['view' => 'Global view permits access to all leads.']),
        ];

        $modulePermissions = [
            'goals' => $this->feature('Goals', $withoutViewOwn),
            'surveys' => $this->feature('Surveys', $withoutViewOwn),
            'einvoice' => $this->feature('e-Invoice', ['bulk_export' => $this->capability('Bulk export')]),
        ];

        foreach ($this->activeModules() as $module) {
            if (isset($modulePermissions[$module])) {
                $key = $module === 'einvoice' ? 'einvoice_module' : $module;
                $permissions[$key] = $modulePermissions[$module];
            }
        }

        return $permissions;
    }

    /** @param array<string, mixed> $submitted
     * @return array<string, array<int, string>>
     */
    public function normalize(array $submitted): array
    {
        $available = $this->all();
        $normalized = [];

        foreach ($submitted as $feature => $capabilities) {
            if (! is_string($feature) || ! isset($available[$feature]) || ! is_array($capabilities)) {
                continue;
            }

            $allowed = $available[$feature]['capabilities'];
            foreach (array_unique($capabilities) as $capability) {
                if (is_string($capability)
                    && isset($allowed[$capability])
                    && ! ($allowed[$capability]['not_applicable'] ?? false)) {
                    $normalized[$feature][] = $capability;
                }
            }
        }

        return $normalized;
    }

    /** @return array<int, string> */
    private function activeModules(): array
    {
        try {
            return DB::connection('legacy')->table('modules')->where('active', 1)->pluck('module_name')->all();
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array{name: string, not_applicable?: bool} */
    private function capability(string $name): array
    {
        return ['name' => $name];
    }

    /**
     * @param  array<string, array{name: string, not_applicable?: bool}>  $capabilities
     * @param  array<string, string>  $help
     * @return array{name: string, capabilities: array<string, array{name: string, not_applicable?: bool}>, help?: array<string, string>}
     */
    private function feature(string $name, array $capabilities, array $help = []): array
    {
        $feature = compact('name', 'capabilities');
        if ($help !== []) {
            $feature['help'] = $help;
        }

        return $feature;
    }
}
