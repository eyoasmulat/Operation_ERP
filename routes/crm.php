
<?php

use App\Http\Controllers\Crm\ActivityController;
use App\Http\Controllers\Crm\ActivityTableController;
use App\Http\Controllers\Crm\ContactController;
use App\Http\Controllers\Crm\ContactTableController;
use App\Http\Controllers\Crm\CustomerController;
use App\Http\Controllers\Crm\CustomerTableController;
use App\Http\Controllers\Crm\CustomFieldDefinitionController;
use App\Http\Controllers\Crm\LeadController;
use App\Http\Controllers\Crm\LeadSourceController;
use App\Http\Controllers\Crm\LeadTableController;
use App\Http\Controllers\Crm\OpportunityBoardController;
use App\Http\Controllers\Crm\OpportunityController;
use App\Http\Controllers\Crm\OpportunityTableController;
use App\Http\Controllers\Crm\OrganizationController;
use App\Http\Controllers\Crm\OrganizationTableController;
use App\Http\Controllers\Crm\PipelineStageController;
use App\Http\Controllers\Crm\ReportController;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])
    ->prefix('crm')
    ->name('crm.')
    ->group(function (): void {

        // LEADS

        Route::get('leads/data', LeadTableController::class)
            ->can('viewAny', Lead::class)
            ->name('leads.data');

        Route::get('leads/{lead}/convert', fn () =>
            redirect()->route('crm.leads.show', request()->route('lead'))
        )->name('leads.convert.form');

        Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])
            ->name('leads.convert');

        Route::patch('leads/{lead}/status', [LeadController::class, 'updateStatus'])
            ->name('leads.status');

        // LEAD SOURCES
        // Keep these routes before the leads resource routes.

        Route::prefix('leads/resources')
            ->name('leads.resources.')
            ->group(function (): void {

                Route::get('/', [LeadSourceController::class, 'index'])
                    ->name('index');

                Route::post('/', [LeadSourceController::class, 'store'])
                    ->name('store');

                Route::put('/{leadSource}', [LeadSourceController::class, 'update'])
                    ->whereNumber('leadSource')
                    ->name('update');

                Route::patch('/{leadSource}/status', [LeadSourceController::class, 'toggleStatus'])
                    ->whereNumber('leadSource')
                    ->name('status');
            });

        Route::resource('leads', LeadController::class);


        // ORGANIZATIONS

        Route::get('organizations/data', OrganizationTableController::class)
            ->can('viewAny', Organization::class)
            ->name('organizations.data');

        Route::resource('organizations', OrganizationController::class);


        // CONTACTS

        Route::get('contacts/data', ContactTableController::class)
            ->can('viewAny', Contact::class)
            ->name('contacts.data');

        Route::resource('contacts', ContactController::class);


        // CUSTOMERS

        Route::get('customers/data', CustomerTableController::class)
            ->can('viewAny', Customer::class)
            ->name('customers.data');

        Route::post('customers/{customer}/documents', [CustomerController::class, 'storeDocument'])
            ->name('customers.documents.store');

        Route::get('customers/{customer}/documents/{document}', [CustomerController::class, 'downloadDocument'])
            ->name('customers.documents.download');

        Route::post('customers/{customer}/services', [CustomerController::class, 'storeService'])
            ->name('customers.services.store');

        Route::post('customers/{customer}/projects', [CustomerController::class, 'storeProject'])
            ->name('customers.projects.store');

        Route::resource('customers', CustomerController::class);


        // OPPORTUNITIES

        Route::get('opportunities/data', OpportunityTableController::class)
            ->can('viewAny', Opportunity::class)
            ->name('opportunities.data');

        Route::get('opportunities/board', [OpportunityBoardController::class, 'index'])
            ->can('viewAny', Opportunity::class)
            ->name('opportunities.board');

        Route::post('opportunities/board/{opportunity}/move', [OpportunityBoardController::class, 'move'])
            ->can('changeStage', 'opportunity')
            ->name('opportunities.board.move');

        Route::post('opportunities/{opportunity}/transition', [OpportunityController::class, 'transition'])
            ->name('opportunities.transition');

        Route::resource('opportunities', OpportunityController::class);


        // ACTIVITIES

        Route::post('activities/{activity}/complete', [ActivityController::class, 'complete'])
            ->name('activities.complete');

        Route::get('activities/data', ActivityTableController::class)
            ->can('viewAny', Activity::class)
            ->name('activities.data');

        Route::resource('activities', ActivityController::class);


        // SETTINGS - PIPELINE STAGES

        Route::get('settings/pipeline-stages', [PipelineStageController::class, 'index'])
            ->name('pipeline-stages.index');

        Route::post('settings/pipeline-stages', [PipelineStageController::class, 'store'])
            ->name('pipeline-stages.store');

        Route::patch('settings/pipeline-stages/reorder', [PipelineStageController::class, 'reorder'])
            ->name('pipeline-stages.reorder');

        Route::patch('settings/pipeline-stages/{pipelineStage}', [PipelineStageController::class, 'update'])
            ->name('pipeline-stages.update');

        Route::patch('settings/pipeline-stage-transitions', [PipelineStageController::class, 'storeTransition'])
            ->name('pipeline-stage-transitions.update');


        // SETTINGS - CUSTOM FIELDS

        Route::get('settings/custom-fields', [CustomFieldDefinitionController::class, 'index'])
            ->name('custom-fields.index');

        Route::post('settings/custom-fields', [CustomFieldDefinitionController::class, 'store'])
            ->name('custom-fields.store');


        // REPORTS

        Route::get('reports', ReportController::class)
            ->name('reports.index');
    });
