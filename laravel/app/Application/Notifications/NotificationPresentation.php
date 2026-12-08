<?php

namespace App\Application\Notifications;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use ValueError;

final class NotificationPresentation
{
    /** @return array{message: string, url: string|null, details_unavailable: bool} */
    public function forNotification(object $notification): array
    {
        $arguments = $this->arguments($notification->additional_data);
        $key = 'notifications.'.$notification->description;
        $known = Lang::has($key, 'en');
        $template = $known ? Lang::get($key, [], 'en') : (string) $notification->description;
        $template = html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $template)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $message = $template;
        $unavailable = $arguments === null;

        if ($known) {
            try {
                $message = vsprintf($template, $arguments ?? []);
            } catch (ValueError) {
                $unavailable = true;
                $message = preg_replace('/%(?:\d+\$)?[-+0-9.]*[a-z]/i', '…', $template);
            }
        } elseif (str_starts_with($template, 'not_')) {
            $message = Str::headline(substr($template, 4));
            if ($arguments !== null && $arguments !== []) {
                $message .= ': '.implode(' · ', $arguments);
            }
        }

        return [
            'message' => $message,
            'url' => $this->url((string) $notification->link),
            'details_unavailable' => $unavailable,
        ];
    }

    public function url(string $link): ?string
    {
        $routes = [
            '#taskid=' => 'staff.tasks.show',
            '#leadid=' => 'staff.leads.show',
            'tasks/task/' => 'staff.tasks.show',
            'leads/index/' => 'staff.leads.show',
            'projects/view/' => 'staff.projects.show',
            'contracts/contract/' => 'staff.contracts.show',
            'invoices/list_invoices/' => 'staff.invoices.show',
            'estimates/list_estimates/' => 'staff.estimates.show',
            'proposals/list_proposals/' => 'staff.proposals.show',
            'credit_notes/list_credit_notes/' => 'staff.credit-notes.show',
            'payments/payment/' => 'staff.payments.show',
            'tickets/ticket/' => 'staff.tickets.show',
            'clients/client/' => 'staff.customers.show',
            'estimate_request/view/' => 'staff.estimate-requests.show',
            'goals/goal/' => 'staff.goals.show',
        ];
        foreach ($routes as $prefix => $route) {
            if (preg_match('~^'.preg_quote($prefix, '~').'([1-9][0-9]{0,9})$~D', $link, $matches) === 1) {
                return route($route, $matches[1]);
            }
        }
        if (preg_match('~^projects/view/([1-9][0-9]{0,9})\?group=project_discussions&discussion_id=([1-9][0-9]{0,9})$~D', $link, $matches) === 1) {
            return route('staff.projects.discussions.show', [$matches[1], $matches[2]]);
        }

        return null;
    }

    /**
     * Read only a bounded flat serialized array of scalar arguments. Object,
     * reference and nested-array tokens are rejected without deserialization.
     *
     * @return list<string>|null
     */
    private function arguments(?string $serialized): ?array
    {
        if ($serialized === null || $serialized === '') {
            return [];
        }
        if (strlen($serialized) > 16384 || preg_match('/\Aa:([0-9]{1,2}):\{/', $serialized, $header) !== 1 || (int) $header[1] > 30) {
            return null;
        }
        $offset = strlen($header[0]);
        $arguments = [];
        for ($position = 0; $position < (int) $header[1]; $position++) {
            if (! in_array(substr($serialized, $offset, 2), ['i:', 's:'], true) || $this->scalar($serialized, $offset) === null) {
                return null;
            }
            $value = $this->scalar($serialized, $offset);
            if ($value === null) {
                return null;
            }
            $arguments[] = preg_replace_callback('/<lang>([a-zA-Z0-9_]+)<\/lang>/', function (array $matches): string {
                $key = 'notifications.'.$matches[1];

                return Lang::has($key, 'en') ? Lang::get($key, [], 'en') : Str::headline($matches[1]);
            }, $value);
        }

        return substr($serialized, $offset) === '}' ? $arguments : null;
    }

    private function scalar(string $serialized, int &$offset): ?string
    {
        if (preg_match('/\Gs:([0-9]{1,5}):"/', $serialized, $match, 0, $offset) === 1) {
            $length = (int) $match[1];
            $start = $offset + strlen($match[0]);
            if ($length > 10000 || substr($serialized, $start + $length, 2) !== '";') {
                return null;
            }
            $offset = $start + $length + 2;

            return substr($serialized, $start, $length);
        }
        if (preg_match('/\G(?:i:(-?[0-9]+);|d:(-?[0-9]+(?:\.[0-9]+)?(?:[Ee][+-]?[0-9]+)?);|b:([01]);|N;)/', $serialized, $match, PREG_UNMATCHED_AS_NULL, $offset) === 1) {
            $offset += strlen($match[0]);

            return $match[1] ?? $match[2] ?? (isset($match[3]) && $match[3] === '1' ? '1' : '');
        }

        return null;
    }
}
