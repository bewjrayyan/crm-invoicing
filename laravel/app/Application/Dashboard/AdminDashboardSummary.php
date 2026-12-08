<?php

namespace App\Application\Dashboard;

use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AdminDashboardSummary
{
    /**
     * @return array{stats: array<int, array{label: string, value: int, total: int, color: string}>, invoiceStatuses: array<int, array{label: string, count: int, color: string}>, todos: array<int, object>, projects: array<int, object>}
     */
    public function for(Staff $staff): array
    {
        $summary = ['stats' => [], 'invoiceStatuses' => [], 'todos' => [], 'projects' => []];
        $database = DB::connection('legacy');
        $schema = Schema::connection('legacy');

        if ($schema->hasTable('todos')) {
            $summary['todos'] = $database->table('todos')->where('staffid', $staff->getKey())
                ->where('finished', 0)->orderByDesc('dateadded')->limit(5)->get()->all();
        }

        if (! $staff->isAdministrator()) {
            return $summary;
        }

        if ($schema->hasTable('invoices')) {
            $invoices = $database->table('invoices');
            $total = (clone $invoices)->whereNotIn('status', [5, 6])->count();
            $awaiting = (clone $invoices)->whereNotIn('status', [2, 5, 6])->count();
            $summary['stats'][] = ['label' => 'Invoices awaiting payment', 'value' => $awaiting, 'total' => $total, 'color' => '#e3343f'];
            foreach ([6 => ['Draft', '#9aa4b2'], 1 => ['Unpaid', '#e3343f'], 3 => ['Partially Paid', '#f59e0b'], 4 => ['Overdue', '#d97706'], 2 => ['Paid', '#16a34a']] as $status => [$label, $color]) {
                $summary['invoiceStatuses'][] = ['label' => $label, 'count' => (clone $invoices)->where('status', $status)->count(), 'color' => $color];
            }
        }

        if ($schema->hasTable('leads')) {
            $leads = $database->table('leads')->where('junk', 0);
            $summary['stats'][] = ['label' => 'Converted leads', 'value' => (clone $leads)->where('status', 1)->count(), 'total' => (clone $leads)->count(), 'color' => '#344054'];
        }

        if ($schema->hasTable('projects')) {
            $projects = $database->table('projects');
            $summary['stats'][] = ['label' => 'Projects in progress', 'value' => (clone $projects)->where('status', 2)->count(), 'total' => (clone $projects)->count(), 'color' => '#2563eb'];
            $summary['projects'] = (clone $projects)->select('id', 'name', 'status', 'start_date')->orderByDesc('project_created')->limit(5)->get()->all();
        }

        if ($schema->hasTable('tasks')) {
            $tasks = $database->table('tasks');
            $summary['stats'][] = ['label' => 'Tasks not finished', 'value' => (clone $tasks)->where('status', '!=', 5)->count(), 'total' => (clone $tasks)->count(), 'color' => '#344054'];
        }

        return $summary;
    }
}
