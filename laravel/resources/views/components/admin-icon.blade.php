@props(['name'])
<svg {{ $attributes->merge(['viewBox' => '0 0 24 24', 'fill' => 'none', 'stroke' => 'currentColor', 'stroke-width' => '1.8', 'stroke-linecap' => 'round', 'stroke-linejoin' => 'round', 'aria-hidden' => 'true']) }}>
    @switch($name)
        @case('plus')<path d="M12 5v14M5 12h14" />@break
        @case('close')<path d="m6 6 12 12M18 6 6 18" />@break
        @case('chevron')<path d="m7 10 5 5 5-5" />@break
        @case('edit')<path d="m15 5 4 4M4 20l5-1L20 8a2.8 2.8 0 0 0-4-4L5 15z" />@break
        @case('pdf')<path d="M6 3h9l4 4v14H6zM15 3v5h4M9 13h7M9 17h4" />@break
        @case('print')<path d="M7 8V3h10v5M7 17H4V9h16v8h-3M7 14h10v7H7zM17 11h.01" />@break
        @case('mail')<rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" />@break
        @case('eye')<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z" /><circle cx="12" cy="12" r="3" />@break
        @case('maximize')<path d="M8 3H5a2 2 0 0 0-2 2v3M16 3h3a2 2 0 0 1 2 2v3M21 16v3a2 2 0 0 1-2 2h-3M8 21H5a2 2 0 0 1-2-2v-3" />@break
        @case('back')<path d="m10 5-7 7 7 7M3 12h18" />@break
        @case('menu')<path d="M4 7h16M4 12h16M4 17h16" />@break
        @case('search')<circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" />@break
        @case('dashboard')<path d="M3 12 12 3l9 9M5 10v10h14V10" />@break
        @case('customers')<circle cx="12" cy="8" r="4" /><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7" />@break
        @case('sales')<path d="M3 17 9 11l4 4 8-8M15 7h6v6" />@break
        @case('subscriptions')<path d="M20 7a8 8 0 0 0-14-2L4 7m0 0V3m0 4h4M4 17a8 8 0 0 0 14 2l2-2m0 0v4m0-4h-4" />@break
        @case('expenses')<rect x="4" y="3" width="16" height="18" rx="2" /><path d="M8 8h8M8 12h8M8 16h4" />@break
        @case('contracts')<path d="M6 3h9l4 4v14H6zM15 3v5h4M9 13h7M9 17h5" />@break
        @case('projects')<path d="M5 3v18M5 4h14l-3 5 3 5H5" />@break
        @case('tasks')<circle cx="12" cy="12" r="9" /><path d="m8 12 3 3 5-6" />@break
        @case('support')<path d="M4 12a8 8 0 0 1 16 0v6h-4v-6h4M4 12v6h4v-6H4M8 20h8" />@break
        @case('leads')<path d="M12 2v4M12 18v4M2 12h4M18 12h4M5 5l3 3M16 16l3 3M19 5l-3 3M8 16l-3 3" /><circle cx="12" cy="12" r="3" />@break
        @case('estimate')<path d="M6 3h12v18H6zM9 8h6M9 12h6M9 16h3" />@break
        @case('knowledge')<path d="M4 5a2 2 0 0 1 2-2h14v17H6a2 2 0 0 0-2 2V5zM4 18a2 2 0 0 1 2-2h14M8 7h8M8 11h6" />@break
        @case('utilities')<path d="M4 7h16M4 12h16M4 17h16M8 5v4M16 10v4M10 15v4" />@break
        @case('reports')<path d="M3 20V4M3 20h18M7 16v-5M12 16V7M17 16v-9" />@break
        @case('settings')<circle cx="12" cy="12" r="3" /><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />@break
        @case('notifications')<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />@break
        @case('activity')<circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" />@break
    @endswitch
</svg>
