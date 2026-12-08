<?php

use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\ContractDirectoryController;
use App\Http\Controllers\Admin\ContractTypeController;
use App\Http\Controllers\Admin\CreditNoteDirectoryController;
use App\Http\Controllers\Admin\CreditNoteRefundController;
use App\Http\Controllers\Admin\CurrencyController;
use App\Http\Controllers\Admin\CustomerAddressController;
use App\Http\Controllers\Admin\CustomerContactController;
use App\Http\Controllers\Admin\CustomerCustomFieldController;
use App\Http\Controllers\Admin\CustomerDirectoryController;
use App\Http\Controllers\Admin\CustomerGroupController;
use App\Http\Controllers\Admin\CustomerProfileController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\EstimateDirectoryController;
use App\Http\Controllers\Admin\EstimateRequestDirectoryController;
use App\Http\Controllers\Admin\EstimateRequestFormController;
use App\Http\Controllers\Admin\EstimateRequestStatusController;
use App\Http\Controllers\Admin\ExpenseCategoryController;
use App\Http\Controllers\Admin\ExpenseDirectoryController;
use App\Http\Controllers\Admin\GoalDirectoryController;
use App\Http\Controllers\Admin\InvoiceDirectoryController;
use App\Http\Controllers\Admin\InvoiceDraftController;
use App\Http\Controllers\Admin\KnowledgeBaseArticleController;
use App\Http\Controllers\Admin\KnowledgeBaseGroupController;
use App\Http\Controllers\Admin\LeadConversionController;
use App\Http\Controllers\Admin\LeadDirectoryController;
use App\Http\Controllers\Admin\LeadRecordController;
use App\Http\Controllers\Admin\LeadSetupController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PaymentDirectoryController;
use App\Http\Controllers\Admin\PaymentModeController;
use App\Http\Controllers\Admin\ProjectDirectoryController;
use App\Http\Controllers\Admin\ProjectDiscussionController;
use App\Http\Controllers\Admin\ProjectRecordController;
use App\Http\Controllers\Admin\ProposalDirectoryController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\TaskDirectoryController;
use App\Http\Controllers\Admin\TaxController;
use App\Http\Controllers\Admin\TicketDirectoryController;
use App\Http\Controllers\Admin\TicketSetupController;
use App\Http\Controllers\Auth\ClientAuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\StaffAuthenticatedSessionController;
use App\Http\Controllers\Auth\StaffTwoFactorController;
use App\Http\Controllers\ClientAnnouncementController;
use App\Http\Controllers\ClientAreaController;
use App\Http\Controllers\ClientContractController;
use App\Http\Controllers\ClientInvoiceController;
use App\Http\Controllers\ClientProjectController;
use App\Http\Controllers\ClientSalesDocumentController;
use App\Http\Controllers\ClientTicketController;
use App\Http\Controllers\KnowledgeBaseController;
use App\Http\Controllers\MigrationStatusController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('migration');
});

Route::get('/migration/status', MigrationStatusController::class)
    ->name('migration.status');

Route::controller(ClientSalesDocumentController::class)
    ->name('public.sales.')
    ->group(function (): void {
        Route::get('/estimate/{estimateId}/{hash}', 'publicEstimate')
            ->whereNumber('estimateId')->name('estimates.show');
        Route::get('/proposal/{proposalId}/{hash}', 'publicProposal')
            ->whereNumber('proposalId')->name('proposals.show');
    });

Route::controller(KnowledgeBaseController::class)
    ->prefix('knowledge-base')
    ->name('knowledge-base.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/search', 'search')->name('search');
        Route::get('/article/{slug}', 'article')->name('article');
        Route::get('/category/{slug}', 'category')->name('category');
        Route::post('/add_kb_answer', 'vote')->middleware('legacy.writes')->name('vote');
    });

Route::controller(ClientAuthenticatedSessionController::class)->group(function (): void {
    Route::get('/login', 'create')->name('login');
    Route::get('/authentication/login', 'create')->name('client.login');
    Route::redirect('/clients/login', '/authentication/login');
    Route::post('/authentication/login', 'store')
        ->middleware('throttle:legacy-login')
        ->name('client.login.store');
    Route::post('/logout', 'destroy')->middleware('auth:client')->name('client.logout');
});

Route::controller(PasswordResetController::class)->group(function (): void {
    Route::redirect('/forgot_password', '/authentication/forgot_password');
    Route::redirect('/clients/forgot_password', '/authentication/forgot_password');
    Route::post('/forgot_password', 'sendClient')->middleware(['throttle:password-reset', 'legacy.writes']);
    Route::post('/clients/forgot_password', 'sendClient')->middleware(['throttle:password-reset', 'legacy.writes']);
    Route::get('/authentication/forgot_password', 'clientForgot')->name('client.password.request');
    Route::post('/authentication/forgot_password', 'sendClient')
        ->middleware(['throttle:password-reset', 'legacy.writes'])
        ->name('client.password.email');
    Route::get('/authentication/reset_password/{staff}/{userid}/{token}', 'clientReset')
        ->whereNumber(['staff', 'userid'])
        ->name('client.password.reset');
    Route::post('/authentication/reset_password/{staff}/{userid}/{token}', 'updateClient')
        ->whereNumber(['staff', 'userid'])
        ->middleware(['throttle:password-reset', 'legacy.writes'])
        ->name('client.password.update');

    Route::get('/admin/authentication/forgot_password', 'staffForgot')->name('staff.password.request');
    Route::post('/admin/authentication/forgot_password', 'sendStaff')
        ->middleware(['throttle:password-reset', 'legacy.writes'])
        ->name('staff.password.email');
    Route::get('/admin/authentication/reset_password/{staff}/{userid}/{token}', 'staffReset')
        ->whereNumber(['staff', 'userid'])
        ->name('staff.password.reset');
    Route::post('/admin/authentication/reset_password/{staff}/{userid}/{token}', 'updateStaff')
        ->whereNumber(['staff', 'userid'])
        ->middleware(['throttle:password-reset', 'legacy.writes'])
        ->name('staff.password.update');

    Route::get('/authentication/set_password/{staff}/{userid}/{token}', 'setPassword')
        ->whereNumber(['staff', 'userid'])
        ->name('password.set');
    Route::post('/authentication/set_password/{staff}/{userid}/{token}', 'updateSetPassword')
        ->whereNumber(['staff', 'userid'])
        ->middleware(['throttle:password-reset', 'legacy.writes'])
        ->name('password.set.update');
    Route::get('/admin/authentication/set_password/{staff}/{userid}/{token}', 'setPassword')
        ->whereNumber(['staff', 'userid']);
    Route::post('/admin/authentication/set_password/{staff}/{userid}/{token}', 'updateSetPassword')
        ->whereNumber(['staff', 'userid'])
        ->middleware(['throttle:password-reset', 'legacy.writes']);
});

Route::controller(StaffAuthenticatedSessionController::class)
    ->prefix('admin')
    ->group(function (): void {
        Route::get('/authentication', 'create')->name('staff.login');
        Route::post('/authentication', 'store')
            ->middleware('throttle:legacy-login')
            ->name('staff.login.store');
        Route::post('/logout', 'destroy')->middleware('auth:staff')->name('staff.logout');
    });

Route::controller(StaffTwoFactorController::class)
    ->prefix('admin/authentication/two_factor')
    ->group(function (): void {
        Route::get('/{type?}', 'create')->whereIn('type', ['email', 'app'])->name('staff.two-factor.create');
        Route::post('/{type?}', 'store')
            ->whereIn('type', ['email', 'app'])
            ->middleware(['throttle:two-factor', 'legacy.writes'])
            ->name('staff.two-factor.store');
    });

Route::get('/client-area', ClientAreaController::class)
    ->middleware('auth:client')
    ->name('client.dashboard');

Route::controller(ClientContractController::class)
    ->middleware('auth:client')
    ->prefix('clients')
    ->name('client.contracts.')
    ->group(function (): void {
        Route::get('/contracts', 'index')->name('index');
        Route::get('/contract/{contract}', 'show')->name('show');
        Route::get('/contract/{contract}/attachments/{attachment}/download', 'downloadAttachment')
            ->whereNumber('attachment')->name('attachments.download');
    });

Route::controller(ClientSalesDocumentController::class)
    ->middleware('auth:client')
    ->prefix('clients')
    ->name('client.sales.')
    ->group(function (): void {
        Route::get('/estimates/{status?}', 'estimates')->whereNumber('status')->name('estimates.index');
        Route::get('/estimate/{estimate}/pdf', 'estimatePdf')->name('estimates.pdf');
        Route::get('/estimate/{estimate}', 'estimate')->name('estimates.show');
        Route::get('/proposals/{status?}', 'proposals')->whereNumber('status')->name('proposals.index');
        Route::get('/proposal/{proposal}/pdf', 'proposalPdf')->name('proposals.pdf');
        Route::get('/proposal/{proposal}', 'proposal')->name('proposals.show');
    });

Route::controller(ClientProjectController::class)
    ->middleware('auth:client')
    ->prefix('clients')
    ->name('client.projects.')
    ->group(function (): void {
        Route::get('/projects/{status?}', 'index')->whereNumber('status')->name('index');
        Route::get('/project/{project}', 'show')->name('show');
        Route::get('/project/{project}/milestones', 'milestones')->name('milestones.index');
        Route::get('/project/{project}/tasks', 'tasks')->name('tasks.index');
        Route::get('/project/{project}/tasks/{task}', 'task')->whereNumber('task')->name('tasks.show');
        Route::get('/project/{project}/invoices', 'invoices')->name('invoices.index');
        Route::get('/project/{project}/estimates', 'estimates')->name('estimates.index');
        Route::get('/project/{project}/contracts', 'contracts')->name('contracts.index');
        Route::get('/project/{project}/proposals', 'proposals')->name('proposals.index');
        Route::get('/project/{project}/tickets', 'tickets')->name('tickets.index');
        Route::get('/project/{project}/activity', 'activity')->name('activity.index');
        Route::get('/project/{project}/discussions', 'discussions')->name('discussions.index');
        Route::get('/project/{project}/discussions/{discussion}', 'discussion')
            ->whereNumber('discussion')->name('discussions.show');
        Route::get('/project/{project}/files', 'files')->name('files.index');
        Route::get('/project/{project}/files/{file}/download', 'downloadFile')
            ->whereNumber('file')->name('files.download');
    });

Route::controller(ClientInvoiceController::class)
    ->middleware('auth:client')
    ->prefix('clients')
    ->name('client.invoices.')
    ->group(function (): void {
        Route::get('/invoices/{status?}', 'index')->whereNumber('status')->name('index');
        Route::get('/invoice/{invoice}', 'show')->name('show');
        Route::get('/invoice/{invoice}/pdf', 'pdf')->name('pdf');
        Route::get('/invoice/{invoice}/attachments/{attachment}/download', 'downloadAttachment')
            ->whereNumber('attachment')->name('attachments.download');
    });

Route::controller(ClientTicketController::class)
    ->middleware('auth:client')
    ->prefix('clients')
    ->name('client.tickets.')
    ->group(function (): void {
        Route::get('/tickets/{status?}', 'index')->whereNumber('status')->name('index');
        Route::get('/open_ticket', 'create')->name('create');
        Route::post('/open_ticket', 'store')
            ->middleware(['legacy.writes', 'throttle:10,1'])->block()->name('store');
        Route::get('/ticket/{ticket}', 'show')->name('show');
        Route::post('/ticket/{ticket}/replies', 'storeReply')
            ->middleware(['legacy.writes', 'throttle:20,1'])->block()->name('replies.store');
        Route::get('/ticket/{ticket}/attachments/{attachment}/download', 'downloadAttachment')
            ->name('attachments.download');
    });

Route::controller(ClientAnnouncementController::class)
    ->middleware('auth:client')
    ->prefix('clients')
    ->name('client.announcements.')
    ->group(function (): void {
        Route::get('/announcements', 'index')->name('index');
        Route::get('/announcement/{announcement}', 'show')->name('show');
        Route::post('/dismiss_announcement/{announcement}', 'dismiss')
            ->middleware('legacy.writes')->name('dismiss');
    });

Route::get('/admin', DashboardController::class)
    ->middleware('auth:staff')
    ->name('staff.dashboard');

Route::controller(EstimateRequestDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/estimate_request')
    ->name('staff.estimate-requests.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/view/{estimateRequest}', 'show')->name('show');
        Route::get('/view/{estimateRequest}/attachments/{file}/download', 'downloadAttachment')
            ->whereNumber('file')->name('attachments.download');
        Route::post('/view/{estimateRequest}/status', 'updateStatus')
            ->middleware('legacy.writes')->name('status.update');
        Route::post('/view/{estimateRequest}/assigned', 'updateAssigned')
            ->middleware('legacy.writes')->name('assigned.update');
        Route::post('/view/{estimateRequest}/tags', 'updateTags')
            ->middleware('legacy.writes')->name('tags.update');
        Route::delete('/view/{estimateRequest}', 'destroy')
            ->middleware('legacy.writes')->name('destroy');
    });

Route::controller(EstimateRequestStatusController::class)
    ->middleware('auth:staff')
    ->prefix('admin/estimate_request')
    ->name('staff.estimate-requests.statuses.')
    ->group(function (): void {
        Route::get('/statuses', 'index')->name('index');
        Route::post('/status', 'save')->middleware('legacy.writes')->name('save');
        Route::delete('/delete_status/{status}', 'destroy')->middleware('legacy.writes')->name('destroy');
    });

Route::controller(EstimateRequestFormController::class)
    ->middleware('auth:staff')
    ->prefix('admin/estimate_request')
    ->name('staff.estimate-requests.forms.')
    ->group(function (): void {
        Route::get('/forms', 'index')->name('index');
        Route::get('/form/new', 'create')->name('create');
        Route::post('/form', 'store')->middleware('legacy.writes')->name('store');
        Route::get('/form/{form}/preview', 'preview')->name('preview');
        Route::post('/form/{form}/preview/validate', 'validatePreview')->middleware('throttle:10,1')->name('preview.validate');
        Route::get('/form/{form}', 'show')->name('show');
        Route::put('/form/{form}', 'update')->middleware('legacy.writes')->name('update');
        Route::post('/form/{form}/fields', 'updateFields')->middleware('legacy.writes')->name('fields.update');
        Route::delete('/form/{form}', 'destroy')->middleware('legacy.writes')->name('destroy');
    });

Route::middleware('auth:staff')
    ->prefix('admin/goals')
    ->name('staff.goals.')
    ->controller(GoalDirectoryController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/goal', 'create')->name('create');
        Route::post('/goal', 'store')->middleware('legacy.writes')->name('store');
        Route::get('/goal/{goal}/edit', 'edit')->whereNumber('goal')->name('edit');
        Route::get('/goal/{goal}', 'show')->whereNumber('goal')->name('show');
        Route::post('/goal/{goal}', 'update')->middleware('legacy.writes')->whereNumber('goal')->name('update');
        Route::delete('/delete/{goal}', 'destroy')->middleware('legacy.writes')->whereNumber('goal')->name('destroy');
    });

Route::controller(ContractDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/contracts')
    ->name('staff.contracts.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/contract/{contract}', 'show')->name('show');
        Route::get('/contract/{contract}/attachments/{file}/download', 'downloadAttachment')
            ->whereNumber('file')->name('attachments.download');
        Route::post('/contract/{contract}/attachments', 'storeAttachment')
            ->middleware('legacy.writes')->name('attachments.store');
        Route::delete('/contract/{contract}/attachments/{file}', 'destroyAttachment')
            ->whereNumber('file')->middleware('legacy.writes')->name('attachments.destroy');
        Route::post('/contract/{contract}/notes', 'storeNote')->middleware('legacy.writes')->name('notes.store');
        Route::put('/contract/{contract}/notes/{note}', 'updateNote')->whereNumber('note')
            ->middleware('legacy.writes')->name('notes.update');
        Route::delete('/contract/{contract}/notes/{note}', 'destroyNote')->whereNumber('note')
            ->middleware('legacy.writes')->name('notes.destroy');
    });

Route::controller(LeadDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/leads')
    ->name('staff.leads.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/index/{lead}', 'show')->name('show');
        Route::get('/index/{lead}/attachments/{file}/download', 'downloadAttachment')
            ->whereNumber('file')->name('attachments.download');
        Route::post('/index/{lead}/attachments', 'storeAttachment')
            ->middleware('legacy.writes')->name('attachments.store');
        Route::delete('/index/{lead}/attachments/{file}', 'destroyAttachment')
            ->whereNumber('file')->middleware('legacy.writes')->name('attachments.destroy');
        Route::post('/index/{lead}/notes', 'storeNote')->middleware('legacy.writes')->name('notes.store');
        Route::put('/index/{lead}/notes/{note}', 'updateNote')->whereNumber('note')
            ->middleware('legacy.writes')->name('notes.update');
        Route::delete('/index/{lead}/notes/{note}', 'destroyNote')->whereNumber('note')
            ->middleware('legacy.writes')->name('notes.destroy');
        Route::post('/index/{lead}/reminders', 'storeReminder')->middleware('legacy.writes')->name('reminders.store');
        Route::put('/index/{lead}/reminders/{reminder}', 'updateReminder')->whereNumber('reminder')
            ->middleware('legacy.writes')->name('reminders.update');
        Route::delete('/index/{lead}/reminders/{reminder}', 'destroyReminder')->whereNumber('reminder')
            ->middleware('legacy.writes')->name('reminders.destroy');
    });

Route::controller(LeadRecordController::class)
    ->middleware('auth:staff')
    ->prefix('admin/leads')
    ->name('staff.leads.')
    ->group(function (): void {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('legacy.writes')->name('store');
        Route::get('/index/{lead}/edit', 'edit')->name('edit');
        Route::put('/index/{lead}', 'update')->middleware('legacy.writes')->name('update');
    });

Route::controller(LeadConversionController::class)
    ->middleware('auth:staff')
    ->prefix('admin/leads')
    ->name('staff.leads.')
    ->group(function (): void {
        Route::get('/index/{lead}/convert', 'create')->name('convert.create');
        Route::post('/index/{lead}/convert', 'store')->middleware('legacy.writes')->name('convert.store');
    });

Route::controller(CustomerDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/clients')
    ->name('staff.customers.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/client/{customer}', 'show')->name('show');
    });

Route::controller(CustomerProfileController::class)
    ->middleware('auth:staff')
    ->prefix('admin/clients')
    ->name('staff.customers.')
    ->group(function (): void {
        Route::get('/client', 'create')->name('create');
        Route::post('/client', 'store')->middleware('legacy.writes')->name('store');
        Route::post('/client/{customer}', 'update')->middleware('legacy.writes')->name('update');
    });

Route::controller(CustomerContactController::class)
    ->middleware('auth:staff')
    ->prefix('admin/clients/client/{customer}/contacts')
    ->name('staff.customers.contacts.')
    ->group(function (): void {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('legacy.writes')->name('store');
        Route::get('/{contact}/edit', 'edit')->name('edit');
        Route::put('/{contact}', 'update')->middleware('legacy.writes')->name('update');
    });

Route::controller(CustomerAddressController::class)
    ->middleware('auth:staff')
    ->prefix('admin/clients/client/{customer}/addresses')
    ->name('staff.customers.addresses.')
    ->group(function (): void {
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/', 'update')->middleware('legacy.writes')->name('update');
    });

Route::controller(CustomerCustomFieldController::class)
    ->middleware('auth:staff')
    ->prefix('admin/clients/client/{customer}/custom-fields')
    ->name('staff.customers.custom-fields.')
    ->group(function (): void {
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/', 'update')->middleware('legacy.writes')->name('update');
    });

Route::controller(ProjectDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/projects')
    ->name('staff.projects.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/view/{project}', 'show')->name('show');
        Route::get('/view/{project}/files', 'files')->name('files.index');
        Route::post('/view/{project}/files', 'storeFile')->middleware('legacy.writes')->name('files.store');
        Route::delete('/view/{project}/files/{file}', 'destroyFile')->whereNumber('file')->middleware('legacy.writes')->name('files.destroy');
        Route::get('/view/{project}/files/{file}/download', 'downloadFile')->whereNumber('file')->name('files.download');
        Route::post('/view/{project}/notes', 'storeNote')->middleware('legacy.writes')->name('notes.store');
        Route::put('/view/{project}/notes/{note}', 'updateNote')->whereNumber('note')->middleware('legacy.writes')->name('notes.update');
        Route::delete('/view/{project}/notes/{note}', 'destroyNote')->whereNumber('note')->middleware('legacy.writes')->name('notes.destroy');
    });

Route::controller(ProjectRecordController::class)
    ->middleware('auth:staff')
    ->prefix('admin/projects')
    ->name('staff.projects.records.')
    ->group(function (): void {
        Route::get('/project', 'create')->name('create');
        Route::post('/project', 'store')->middleware('legacy.writes')->name('store');
    });

Route::controller(ProjectDiscussionController::class)
    ->middleware('auth:staff')
    ->prefix('admin/projects/view/{project}/discussions')
    ->name('staff.projects.discussions.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/{discussion}', 'show')->whereNumber('discussion')->name('show');
        Route::post('/', 'store')->middleware('legacy.writes')->name('store');
        Route::post('/{discussion}/comments', 'storeComment')->whereNumber('discussion')
            ->middleware('legacy.writes')->name('comments.store');
    });

Route::controller(InvoiceDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/invoices')
    ->name('staff.invoices.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/list_invoices/{invoice}', 'show')->name('show');
        Route::get('/pdf/{invoice}', 'pdf')->name('pdf');
        Route::get('/print/{invoice}', 'printable')->name('print');
        Route::get('/attachments/{invoice}/{attachment}', 'downloadAttachment')->whereNumber('attachment')->name('attachments.download');
        Route::post('/attachments/{invoice}', 'storeAttachment')->middleware('legacy.writes')->name('attachments.store');
        Route::delete('/attachments/{invoice}/{attachment}', 'destroyAttachment')->whereNumber('attachment')->middleware('legacy.writes')->name('attachments.destroy');
        Route::post('/add_note/{invoice}', 'storeNote')->middleware('legacy.writes')->name('notes.store');
        Route::put('/notes/{invoice}/{note}', 'updateNote')->middleware('legacy.writes')->name('notes.update');
        Route::delete('/notes/{invoice}/{note}', 'destroyNote')->middleware('legacy.writes')->name('notes.destroy');
    });

Route::controller(InvoiceDraftController::class)
    ->middleware('auth:staff')
    ->prefix('admin/invoices')
    ->name('staff.invoices.')
    ->group(function (): void {
        Route::get('/invoice', 'create')->name('create');
        Route::post('/invoice', 'store')->middleware('legacy.writes')->block()->name('store');
        Route::get('/invoice/{invoice}', 'edit')->name('edit');
        Route::put('/invoice/{invoice}', 'update')->middleware('legacy.writes')->block()->name('update');
    });

Route::controller(ExpenseDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/expenses')
    ->name('staff.expenses.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/list_expenses', 'index')->name('list');
        Route::get('/list_expenses/{expense}', 'show')->name('show');
        Route::get('/expense', 'create')->name('create');
        Route::post('/expense', 'store')->middleware('legacy.writes')->block()->name('store');
        Route::get('/expense/{expense}', 'edit')->name('edit');
        Route::put('/expense/{expense}', 'update')->middleware('legacy.writes')->block()->name('update');
        Route::get('/receipt/{attachment}', 'download')->name('receipt');
        Route::post('/list_expenses/{expense}/receipt', 'storeReceipt')->middleware('legacy.writes')->name('receipt.store');
        Route::delete('/list_expenses/{expense}/receipt', 'destroyReceipt')->middleware('legacy.writes')->name('receipt.destroy');
        Route::post('/copy/{expense}', 'copy')->middleware('legacy.writes')->name('copy');
    });

Route::controller(EstimateDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/estimates')
    ->name('staff.estimates.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/list_estimates/{estimate}', 'show')->name('show');
        Route::get('/pdf/{estimate}', 'pdf')->name('pdf');
        Route::get('/attachments/{estimate}/{attachment}', 'downloadAttachment')
            ->whereNumber('attachment')->name('attachments.download');
    });

Route::controller(CreditNoteDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/credit_notes')
    ->name('staff.credit-notes.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/list_credit_notes/{creditNote}', 'show')->name('show');
        Route::post('/{creditNote}/apply', 'applyCredit')->middleware('legacy.writes')->block()->name('apply');
    });

Route::controller(CreditNoteRefundController::class)
    ->middleware(['auth:staff', 'legacy.writes'])
    ->prefix('admin/credit_notes')
    ->name('staff.credit-notes.refunds.')
    ->group(function (): void {
        Route::post('/{creditNote}/refunds', 'store')->name('store');
        Route::put('/{creditNote}/refunds/{refund}', 'update')->name('update');
        Route::delete('/{creditNote}/refunds/{refund}', 'destroy')->name('destroy');
    });

Route::controller(ProposalDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/proposals')
    ->name('staff.proposals.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/list_proposals/{proposal}', 'show')->name('show');
    });

Route::controller(PaymentDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/payments')
    ->name('staff.payments.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/payment/{payment}', 'show')->name('show');
        Route::get('/record/{invoice}', 'create')->middleware('legacy.writes')->block()->name('create');
        Route::post('/record/{invoice}', 'store')->middleware('legacy.writes')->block()->name('store');
        Route::put('/payment/{payment}', 'update')->middleware('legacy.writes')->name('update');
        Route::delete('/payment/{payment}', 'destroy')->middleware('legacy.writes')->name('destroy');
        Route::get('/pdf/{payment}', 'pdf')->name('pdf');
        Route::get('/batch', 'batch')->middleware('legacy.writes')->block()->name('batch');
        Route::post('/batch', 'storeBatch')->middleware('legacy.writes')->block()->name('batch.store');
    });

Route::controller(TaskDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/tasks')
    ->name('staff.tasks.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/task/{task}', 'show')->name('show');
        Route::post('/task/{task}/status', 'updateStatus')->middleware('legacy.writes')->name('status.update');
        Route::post('/task/{task}/comments', 'storeComment')->middleware('legacy.writes')->name('comments.store');
        Route::post('/task/{task}/checklist', 'storeChecklistItem')->middleware('legacy.writes')->name('checklist.store');
        Route::post('/task/{task}/checklist/{item}/toggle', 'toggleChecklistItem')->whereNumber('item')->middleware('legacy.writes')->name('checklist.toggle');
    });

Route::controller(TicketDirectoryController::class)
    ->middleware('auth:staff')
    ->prefix('admin/tickets')
    ->name('staff.tickets.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/add', 'create')->name('create');
        Route::post('/add', 'store')->middleware('legacy.writes')->block()->name('store');
        Route::get('/ticket/{ticket}', 'show')->name('show');
        Route::post('/ticket/{ticket}/replies', 'storeReply')->middleware('legacy.writes')->block()->name('replies.store');
        Route::delete('/ticket/{ticket}/attachments/{attachment}', 'destroyAttachment')
            ->middleware('legacy.writes')->block()->name('attachments.destroy');
        Route::post('/ticket/{ticket}/status', 'updateStatus')->middleware('legacy.writes')->name('status.update');
        Route::post('/ticket/{ticket}/custom-fields', 'updateCustomFields')->middleware('legacy.writes')->name('custom-fields.update');
        Route::post('/ticket/{ticket}/notes', 'storeNote')->middleware('legacy.writes')->name('notes.store');
        Route::put('/ticket/{ticket}/notes/{note}', 'updateNote')->middleware('legacy.writes')->name('notes.update');
        Route::delete('/ticket/{ticket}/notes/{note}', 'destroyNote')->middleware('legacy.writes')->name('notes.destroy');
        Route::get('/{status}/{userid?}', 'index')->whereNumber(['status', 'userid'])->name('filtered');
    });

Route::get('/download/file/ticket/{attachment}', [TicketDirectoryController::class, 'download'])
    ->middleware('auth:staff')
    ->name('staff.tickets.attachments.download');

Route::middleware(['auth:staff', 'staff.admin'])
    ->prefix('admin')
    ->name('staff.')
    ->group(function (): void {
        Route::get('/currencies', [CurrencyController::class, 'index'])->name('currencies.index');
        Route::get('/currencies/get_currency_symbol/{currency}', [CurrencyController::class, 'symbol'])
            ->name('currencies.symbol');
        Route::post('/currencies/manage', [CurrencyController::class, 'manage'])
            ->middleware('legacy.writes')
            ->name('currencies.manage');
        Route::post('/currencies/make_base_currency/{currency}', [CurrencyController::class, 'makeBase'])
            ->middleware('legacy.writes')
            ->name('currencies.make-base');
        Route::delete('/currencies/delete/{currency}', [CurrencyController::class, 'destroy'])
            ->middleware('legacy.writes')
            ->name('currencies.destroy');

        Route::get('/taxes', [TaxController::class, 'index'])->name('taxes.index');
        Route::post('/taxes/tax_name_exists', [TaxController::class, 'nameExists'])
            ->name('taxes.name-exists');
        Route::post('/taxes/manage', [TaxController::class, 'manage'])
            ->middleware('legacy.writes')
            ->name('taxes.manage');
        Route::delete('/taxes/delete/{tax}', [TaxController::class, 'destroy'])
            ->middleware('legacy.writes')
            ->name('taxes.destroy');

        Route::get('/contracts/types', [ContractTypeController::class, 'index'])
            ->name('contract-types.index');
        Route::post('/contracts/type', [ContractTypeController::class, 'manage'])
            ->middleware('legacy.writes')
            ->name('contract-types.manage');
        Route::delete('/contracts/delete_contract_type/{contractType}', [ContractTypeController::class, 'destroy'])
            ->middleware('legacy.writes')
            ->name('contract-types.destroy');

        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments/email_exists', [DepartmentController::class, 'emailExists'])
            ->name('departments.email-exists');
        Route::post('/departments/folders', [DepartmentController::class, 'folders'])
            ->name('departments.folders');
        Route::post('/departments/test_imap_connection', [DepartmentController::class, 'testConnection'])
            ->name('departments.test-connection');
        Route::post('/departments/department', [DepartmentController::class, 'manage'])
            ->middleware('legacy.writes')
            ->name('departments.manage');
        Route::delete('/departments/delete/{department}', [DepartmentController::class, 'destroy'])
            ->middleware('legacy.writes')
            ->name('departments.destroy');

        Route::get('/paymentmodes', [PaymentModeController::class, 'index'])->name('payment-modes.index');
        Route::post('/paymentmodes/manage', [PaymentModeController::class, 'manage'])
            ->middleware('legacy.writes')
            ->name('payment-modes.manage');
        Route::post('/paymentmodes/change_payment_mode_status/{paymentMode}', [PaymentModeController::class, 'setActive'])
            ->middleware('legacy.writes')
            ->name('payment-modes.set-active');
        Route::delete('/paymentmodes/delete/{paymentMode}', [PaymentModeController::class, 'destroy'])
            ->middleware('legacy.writes')
            ->name('payment-modes.destroy');

        Route::get('/expenses/categories', [ExpenseCategoryController::class, 'index'])
            ->name('expense-categories.index');
        Route::delete('/expenses/delete_category/{expenseCategory}', [ExpenseCategoryController::class, 'destroy'])
            ->middleware('legacy.writes')
            ->name('expense-categories.destroy');

        Route::get('/tickets/priorities', [TicketSetupController::class, 'priorities'])->name('ticket-priorities.index');
        Route::post('/tickets/priority', [TicketSetupController::class, 'managePriority'])
            ->middleware('legacy.writes')->name('ticket-priorities.manage');
        Route::delete('/tickets/delete_priority/{ticketPriority}', [TicketSetupController::class, 'destroyPriority'])
            ->middleware('legacy.writes')->name('ticket-priorities.destroy');

        Route::get('/tickets/statuses', [TicketSetupController::class, 'statuses'])->name('ticket-statuses.index');
        Route::post('/tickets/status', [TicketSetupController::class, 'manageStatus'])
            ->middleware('legacy.writes')->name('ticket-statuses.manage');
        Route::delete('/tickets/delete_ticket_status/{ticketStatus}', [TicketSetupController::class, 'destroyStatus'])
            ->middleware('legacy.writes')->name('ticket-statuses.destroy');

        Route::get('/tickets/services', [TicketSetupController::class, 'services'])->name('ticket-services.index');
        Route::delete('/tickets/delete_service/{ticketService}', [TicketSetupController::class, 'destroyService'])
            ->middleware('legacy.writes')->name('ticket-services.destroy');

        Route::get('/tickets/predefined_replies', [TicketSetupController::class, 'predefinedReplies'])
            ->name('predefined-replies.index');
        Route::delete('/tickets/delete_predefined_reply/{predefinedReply}', [TicketSetupController::class, 'destroyPredefinedReply'])
            ->middleware('legacy.writes')->name('predefined-replies.destroy');

        Route::get('/leads/sources', [LeadSetupController::class, 'sources'])->name('lead-sources.index');
        Route::delete('/leads/delete_source/{leadSource}', [LeadSetupController::class, 'destroySource'])
            ->middleware('legacy.writes')->name('lead-sources.destroy');
        Route::get('/leads/statuses', [LeadSetupController::class, 'statuses'])->name('lead-statuses.index');
        Route::delete('/leads/delete_status/{leadStatus}', [LeadSetupController::class, 'destroyStatus'])
            ->middleware('legacy.writes')->name('lead-statuses.destroy');

        Route::get('/clients/groups', [CustomerGroupController::class, 'index'])->name('customer-groups.index');
        Route::delete('/clients/delete_group/{customerGroup}', [CustomerGroupController::class, 'destroy'])
            ->middleware('legacy.writes')->name('customer-groups.destroy');
    });

Route::post('/admin/expenses/category', [ExpenseCategoryController::class, 'manage'])
    ->middleware(['auth:staff', 'legacy.writes'])
    ->name('staff.expense-categories.manage');

Route::post('/admin/tickets/service', [TicketSetupController::class, 'manageService'])
    ->middleware(['auth:staff', 'legacy.writes'])
    ->name('staff.ticket-services.manage');

Route::post('/admin/leads/source', [LeadSetupController::class, 'manageSource'])
    ->middleware(['auth:staff', 'legacy.writes'])
    ->name('staff.lead-sources.manage');
Route::post('/admin/leads/status', [LeadSetupController::class, 'manageStatus'])
    ->middleware(['auth:staff', 'legacy.writes'])
    ->name('staff.lead-statuses.manage');

Route::post('/admin/clients/group', [CustomerGroupController::class, 'manage'])
    ->middleware(['auth:staff', 'legacy.writes'])
    ->name('staff.customer-groups.manage');

Route::controller(RoleController::class)
    ->middleware('auth:staff')
    ->prefix('admin/roles')
    ->name('staff.roles.')
    ->group(function (): void {
        Route::get('/', 'index')->middleware('staff.can:view,roles')->name('index');
        Route::get('/role', 'create')->middleware('staff.can:view,roles')->name('create');
        Route::post('/role', 'store')->middleware('legacy.writes')->name('store');
        Route::get('/role/{role}', 'edit')->middleware('staff.can:view,roles')->name('edit');
        Route::post('/role/{role}', 'update')->middleware('legacy.writes')->name('update');
        Route::delete('/delete/{role}', 'destroy')
            ->middleware(['staff.can:delete,roles', 'legacy.writes'])->name('destroy');
    });

Route::controller(NotificationController::class)
    ->middleware('auth:staff')
    ->prefix('admin')
    ->name('staff.notifications.')
    ->group(function (): void {
        Route::get('/notifications', 'index')->name('index');
        Route::post('/notifications/{notification}/read', 'read')
            ->middleware('legacy.writes')->whereNumber('notification')->name('read');
        Route::post('/misc/set_notifications_read', 'seen')->middleware('legacy.writes')->name('seen');
        Route::post('/misc/set_notification_read_inline/{notification}', 'readInline')
            ->middleware('legacy.writes')->whereNumber('notification')->name('read-inline');
        Route::post('/misc/set_desktop_notification_read/{notification}', 'read')
            ->middleware('legacy.writes')->whereNumber('notification')->name('read-desktop');
        Route::post('/misc/mark_all_notifications_as_read_inline', 'readAll')
            ->middleware('legacy.writes')->name('read-all');
    });

Route::controller(AnnouncementController::class)
    ->middleware('auth:staff')
    ->prefix('admin/announcements')
    ->name('staff.announcements.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/view/{announcement}', 'show')->name('show');
        Route::get('/announcement', 'create')->middleware('staff.admin')->name('create');
        Route::post('/announcement', 'store')->middleware(['staff.admin', 'legacy.writes'])->name('store');
        Route::get('/announcement/{announcement}', 'edit')->middleware('staff.admin')->name('edit');
        Route::post('/announcement/{announcement}', 'update')->middleware(['staff.admin', 'legacy.writes'])->name('update');
        Route::delete('/delete/{announcement}', 'destroy')->middleware(['staff.admin', 'legacy.writes'])->name('destroy');
    });

Route::post('/admin/misc/dismiss_announcement/{announcement}', [AnnouncementController::class, 'dismiss'])
    ->middleware(['auth:staff', 'legacy.writes'])->name('staff.announcements.dismiss');

Route::controller(KnowledgeBaseGroupController::class)
    ->middleware(['auth:staff', 'staff.can:view,knowledge_base'])
    ->prefix('admin/knowledge_base')
    ->name('staff.knowledge-base.groups.')
    ->group(function (): void {
        Route::get('/manage_groups', 'index')->name('index');
        Route::post('/group', 'store')->middleware('legacy.writes')->name('store');
        Route::post('/group/{knowledgeBaseGroup}', 'update')->middleware('legacy.writes')->name('update');
        Route::delete('/delete_group/{knowledgeBaseGroup}', 'destroy')->middleware(['staff.can:delete,knowledge_base', 'legacy.writes'])->name('destroy');
        Route::post('/change_group_status/{knowledgeBaseGroup}', 'status')->middleware(['staff.can:edit,knowledge_base', 'legacy.writes'])->name('status');
        Route::post('/update_groups_order', 'reorder')->middleware(['staff.can:edit,knowledge_base', 'legacy.writes'])->name('reorder');
        Route::post('/change_group_color/{knowledgeBaseGroup}', 'color')->middleware(['staff.can:edit,knowledge_base', 'legacy.writes'])->name('color');
    });

Route::controller(KnowledgeBaseArticleController::class)
    ->middleware(['auth:staff', 'staff.can:view,knowledge_base'])
    ->prefix('admin/knowledge_base')
    ->name('staff.knowledge-base.articles.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/article', 'create')->middleware('staff.can:create,knowledge_base')->name('create');
        Route::post('/article', 'store')->middleware(['staff.can:create,knowledge_base', 'legacy.writes'])->name('store');
        Route::get('/article/{knowledgeBaseArticle}', 'edit')->middleware('staff.can:edit,knowledge_base')->name('edit');
        Route::post('/article/{knowledgeBaseArticle}', 'update')->middleware(['staff.can:edit,knowledge_base', 'legacy.writes'])->name('update');
        Route::get('/view/{slug}', 'show')->name('show');
        Route::post('/add_kb_answer', 'vote')->middleware('legacy.writes')->name('vote');
        Route::post('/change_article_status/{knowledgeBaseArticle}', 'status')->middleware(['staff.can:edit,knowledge_base', 'legacy.writes'])->name('status');
        Route::post('/update_kan_ban', 'reorder')->middleware(['staff.can:edit,knowledge_base', 'legacy.writes'])->name('reorder');
        Route::delete('/delete_article/{knowledgeBaseArticle}', 'destroy')->middleware(['staff.can:delete,knowledge_base', 'legacy.writes'])->name('destroy');
        Route::get('/get_article_by_id_ajax/{knowledgeBaseArticle}', 'json')->name('json');
    });

Route::middleware('auth:staff')->prefix('admin/tickets')->name('staff.predefined-replies.')->group(function (): void {
    Route::get('/predefined_reply/{predefinedReply?}', [TicketSetupController::class, 'predefinedReply'])->name('edit');
    Route::post('/predefined_reply/{predefinedReply?}', [TicketSetupController::class, 'managePredefinedReply'])
        ->middleware('legacy.writes')->name('manage');
    Route::get('/get_predefined_reply_ajax/{predefinedReply}', [TicketSetupController::class, 'predefinedReplyJson'])
        ->name('json');
});
