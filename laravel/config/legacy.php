<?php

return [
    'enabled' => env('LEGACY_ENABLED', true),
    'path' => env('LEGACY_PATH', dirname(base_path())),
    'url' => env('LEGACY_URL', 'http://localhost/mediacreative-laravel-migration'),
    'encryption_key' => env('LEGACY_ENCRYPTION_KEY'),

    'authentication' => [
        'client_login' => '/authentication/login',
        'staff_login' => '/admin/authentication',
    ],

    'database' => [
        'connection' => 'legacy',
        'read_only' => env('LEGACY_DB_READ_ONLY', true),
        'writes_enabled' => env('LEGACY_WRITES_ENABLED', false),
    ],
    'goals' => [
        'record_writes_enabled' => env('GOAL_RECORD_WRITES_ENABLED', false),
        'notification_delivery_enabled' => env('GOALS_NOTIFICATION_DELIVERY_ENABLED', false),
    ],
    'customers' => [
        'contact_writes_enabled' => env('CUSTOMER_CONTACT_WRITES_ENABLED', false),
        'address_writes_enabled' => env('CUSTOMER_ADDRESS_WRITES_ENABLED', false),
        'address_propagation_enabled' => env('CUSTOMER_ADDRESS_PROPAGATION_ENABLED', false),
        'custom_field_writes_enabled' => env('CUSTOMER_CUSTOM_FIELD_WRITES_ENABLED', false),
    ],
    'sales' => [
        'invoice_drafts_enabled' => env('SALES_INVOICE_DRAFT_WRITES_ENABLED', false),
        'invoice_issue_enabled' => env('SALES_INVOICE_ISSUE_WRITES_ENABLED', false),
        'refunds_enabled' => env('SALES_REFUND_WRITES_ENABLED', false),
        'invoice_notes_enabled' => env('SALES_INVOICE_NOTE_WRITES_ENABLED', false),
        'invoice_attachments_enabled' => env('SALES_INVOICE_ATTACHMENT_WRITES_ENABLED', false),
        'payments_enabled' => env('SALES_PAYMENT_WRITES_ENABLED', false),
        'credits_enabled' => env('SALES_CREDIT_WRITES_ENABLED', false),
    ],
    'expenses' => [
        'record_writes_enabled' => env('EXPENSE_RECORD_WRITES_ENABLED', false),
        'copy_enabled' => env('EXPENSE_COPY_WRITES_ENABLED', false),
        'receipt_writes_enabled' => env('EXPENSE_RECEIPT_WRITES_ENABLED', false),
    ],
    'support' => [
        'ticket_replies_enabled' => env('SUPPORT_TICKET_REPLY_WRITES_ENABLED', false),
        'client_ticket_replies_enabled' => env('SUPPORT_CLIENT_TICKET_REPLY_WRITES_ENABLED', false),
        'client_ticket_creation_enabled' => env('SUPPORT_CLIENT_TICKET_CREATE_WRITES_ENABLED', false),
        'ticket_creation_enabled' => env('SUPPORT_TICKET_CREATE_WRITES_ENABLED', false),
        'staff_ticket_custom_fields_enabled' => env('SUPPORT_STAFF_TICKET_CUSTOM_FIELD_WRITES_ENABLED', false),
        'ticket_attachments_enabled' => env('SUPPORT_TICKET_ATTACHMENT_WRITES_ENABLED', false),
    ],
    'estimate_requests' => [
        'staff_writes_enabled' => env('ESTIMATE_REQUEST_STAFF_WRITES_ENABLED', false),
        'form_writes_enabled' => env('ESTIMATE_REQUEST_FORM_WRITES_ENABLED', false),
    ],
    'tasks' => [
        'activity_writes_enabled' => env('TASK_ACTIVITY_WRITES_ENABLED', false),
    ],
    'projects' => [
        'record_writes_enabled' => env('PROJECT_RECORD_WRITES_ENABLED', false),
        'notes_writes_enabled' => env('PROJECT_NOTE_WRITES_ENABLED', false),
        'discussions_writes_enabled' => env('PROJECT_DISCUSSION_WRITES_ENABLED', false),
        'file_writes_enabled' => env('PROJECT_FILE_WRITES_ENABLED', false),
    ],
    'contracts' => [
        'notes_writes_enabled' => env('CONTRACT_NOTE_WRITES_ENABLED', false),
        'attachment_writes_enabled' => env('CONTRACT_ATTACHMENT_WRITES_ENABLED', false),
    ],
    'leads' => [
        'record_writes_enabled' => env('LEAD_RECORD_WRITES_ENABLED', false),
        'conversion_writes_enabled' => env('LEAD_CONVERSION_WRITES_ENABLED', false),
        'notes_writes_enabled' => env('LEAD_NOTE_WRITES_ENABLED', false),
        'reminder_writes_enabled' => env('LEAD_REMINDER_WRITES_ENABLED', false),
        'attachment_writes_enabled' => env('LEAD_ATTACHMENT_WRITES_ENABLED', false),
    ],
];
