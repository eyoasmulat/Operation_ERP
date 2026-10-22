<?php

use App\Http\Controllers\Crm\ActivityController;
use App\Http\Controllers\Crm\ActivityTableController;
use App\Http\Controllers\Crm\AuditLogController;
use App\Http\Controllers\Crm\ContactController;
use App\Http\Controllers\Crm\ContactTableController;
use App\Http\Controllers\Crm\CustomerController;
use App\Http\Controllers\Crm\CustomerTableController;
use App\Http\Controllers\Crm\CustomFieldDefinitionController;
use App\Http\Controllers\Crm\LeadController;
use App\Http\Controllers\Crm\LeadTableController;
use App\Http\Controllers\Crm\OpportunityController;
use App\Http\Controllers\Crm\OpportunityBoardController;
use App\Http\Controllers\Crm\OpportunityTableController;
use App\Http\Controllers\Crm\OrganizationController;
use App\Http\Controllers\Crm\OrganizationTableController;
use App\Http\Controllers\Crm\TicketController;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Crm\TicketTableController;
use App\Models\CrmTicket;
use App\Http\Controllers\Crm\ReportController;


Route::middleware('auth')->prefix('crm')->name('crm.')->group(function (): void {
    Route::get('leads/data', LeadTableController::class)->can('viewAny', Lead::class)->name('leads.data');
    Route::get('leads/{lead}/convert', fn () => redirect()->route('crm.leads.show', request()->route('lead')))
        ->name('leads.convert.form');
    Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->name('leads.convert');
    Route::patch('leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status');
    Route::resource('leads', LeadController::class);

    Route::get('organizations/data', OrganizationTableController::class)->can('viewAny', Organization::class)->name('organizations.data');
    Route::resource('organizations', OrganizationController::class);

    Route::get('contacts/data', ContactTableController::class)->can('viewAny', Contact::class)->name('contacts.data');
    Route::resource('contacts', ContactController::class);

    Route::get('customers/data', CustomerTableController::class)->can('viewAny', Customer::class)->name('customers.data');
    Route::post('customers/{customer}/documents', [CustomerController::class, 'storeDocument'])->name('customers.documents.store');
    Route::get('customers/{customer}/documents/{document}', [CustomerController::class, 'downloadDocument'])->name('customers.documents.download');
    Route::post('customers/{customer}/services', [CustomerController::class, 'storeService'])->name('customers.services.store');
    Route::post('customers/{customer}/projects', [CustomerController::class, 'storeProject'])->name('customers.projects.store');
    Route::resource('customers', CustomerController::class);

    Route::get('opportunities/data', OpportunityTableController::class)->can('viewAny', Opportunity::class)->name('opportunities.data');
    Route::post('opportunities/{opportunity}/transition', [OpportunityController::class, 'transition'])->name('opportunities.transition');
    Route::get('opportunities/board', [OpportunityBoardController::class, 'index'])->can('viewAny', Opportunity::class)->name('opportunities.board');
    Route::resource('opportunities', OpportunityController::class);

    Route::post('activities/{activity}/complete', [ActivityController::class, 'complete'])->name('activities.complete');
    Route::get('activities/data', ActivityTableController::class)->can('viewAny', Activity::class)->name('activities.data');
    Route::resource('activities', ActivityController::class);

    Route::post('tickets/{ticket}/comments', [TicketController::class, 'comment'])->name('tickets.comments.store');
    Route::patch('tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
        Route::get('tickets/data', TicketTableController::class)->can('viewAny', CrmTicket::class)->name('tickets.data');
    Route::resource('tickets', TicketController::class)->except(['edit', 'update', 'destroy']);

    
    Route::patch('tickets/{ticket}/status', [TicketController::class, 'updateStatus'])->name('tickets.status');
    Route::post('tickets/{ticket}/comments', [TicketController::class, 'comment'])->name('tickets.comments.store');
   
    

    Route::get('settings/custom-fields', [CustomFieldDefinitionController::class, 'index'])->name('custom-fields.index');
    Route::post('settings/custom-fields', [CustomFieldDefinitionController::class, 'store'])->name('custom-fields.store');
    Route::get('settings/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');


    Route::get('reports', ReportController::class)->name('reports.index');
});
