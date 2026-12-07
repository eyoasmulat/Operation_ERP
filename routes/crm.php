<?php

use App\Http\Controllers\Crm\ActivityController;
use App\Http\Controllers\Crm\ActivityExportController;
use App\Http\Controllers\Crm\ActivityTableController;
use App\Http\Controllers\Crm\CampaignController;
use App\Http\Controllers\Crm\CampaignExportController;
use App\Http\Controllers\Crm\CampaignLeadExportController;
use App\Http\Controllers\Crm\CampaignLeadTableController;
use App\Http\Controllers\Crm\CampaignTableController;
use App\Http\Controllers\Crm\ContactController;
use App\Http\Controllers\Crm\ContactExportController;
use App\Http\Controllers\Crm\ContactTableController;
use App\Http\Controllers\Crm\CrmTicketExportController;
use App\Http\Controllers\Crm\CrmTicketTableController;
use App\Http\Controllers\Crm\CustomerController;
use App\Http\Controllers\Crm\CustomerExportController;
use App\Http\Controllers\Crm\CustomerTableController;
use App\Http\Controllers\Crm\CustomFieldDefinitionController;
use App\Http\Controllers\Crm\FollowUpRuleController;
use App\Http\Controllers\Crm\LeadAssignmentAgentExportController;
use App\Http\Controllers\Crm\LeadAssignmentAgentTableController;
use App\Http\Controllers\Crm\LeadAssignmentController;
use App\Http\Controllers\Crm\LeadAssignmentHistoryExportController;
use App\Http\Controllers\Crm\LeadAssignmentHistoryTableController;
use App\Http\Controllers\Crm\LeadAssignmentUnassignedExportController;
use App\Http\Controllers\Crm\LeadAssignmentUnassignedTableController;
use App\Http\Controllers\Crm\LeadBulkActionController;
use App\Http\Controllers\Crm\LeadController;
use App\Http\Controllers\Crm\LeadDuplicateCheckController;
use App\Http\Controllers\Crm\LeadExportController;
use App\Http\Controllers\Crm\LeadImportController;
use App\Http\Controllers\Crm\LeadTableController;
use App\Http\Controllers\Crm\OpportunityBoardController;
use App\Http\Controllers\Crm\OpportunityController;
use App\Http\Controllers\Crm\OpportunityExportController;
use App\Http\Controllers\Crm\OpportunityTableController;
use App\Http\Controllers\Crm\OrganizationController;
use App\Http\Controllers\Crm\OrganizationExportController;
use App\Http\Controllers\Crm\OrganizationTableController;
use App\Http\Controllers\Crm\PipelineStageController;
use App\Http\Controllers\Crm\ProductController;
use App\Http\Controllers\Crm\ProductExportController;
use App\Http\Controllers\Crm\ProductTableController;
use App\Http\Controllers\Crm\ReportController;
use App\Http\Controllers\Crm\SchoolChecklistTemplateController;
use App\Http\Controllers\Crm\SchoolController;
use App\Http\Controllers\Crm\SchoolDashboardController;
use App\Http\Controllers\Crm\SchoolExportController;
use App\Http\Controllers\Crm\SchoolKycController;
use App\Http\Controllers\Crm\SchoolKycTableController;
use App\Http\Controllers\Crm\SchoolStageCategoryTableController;
use App\Http\Controllers\Crm\SchoolStageTaskTableController;
use App\Http\Controllers\Crm\SchoolTableController;
use App\Http\Controllers\Crm\SegmentController;
use App\Http\Controllers\Crm\SegmentExportController;
use App\Http\Controllers\Crm\SegmentTableController;
use App\Http\Controllers\Crm\TicketController as CrmTicketController;
use App\Http\Controllers\Settings\LookupController;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\CrmSchool;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('crm')->name('crm.')->group(function (): void {
    Route::get('leads/data', LeadTableController::class)->can('viewAny', Lead::class)->name('leads.data');
    Route::get('leads/export', [LeadExportController::class, 'export'])->can('viewAny', Lead::class)->name('leads.export');
    Route::get('leads/export/download/{filename}', [LeadExportController::class, 'download'])->can('viewAny', Lead::class)->name('leads.export.download');
    Route::get('leads/assignment', [LeadAssignmentController::class, 'index'])->name('leads.assignment.index');
    Route::get('leads/assignment/agents/data', LeadAssignmentAgentTableController::class)->name('leads.assignment.agents.data');
    Route::get('leads/assignment/agents/export', [LeadAssignmentAgentExportController::class, 'export'])->name('leads.assignment.agents.export');
    Route::get('leads/assignment/agents/export/download/{filename}', [LeadAssignmentAgentExportController::class, 'download'])->name('leads.assignment.agents.export.download');
    Route::get('leads/assignment/unassigned/data', LeadAssignmentUnassignedTableController::class)->name('leads.assignment.unassigned.data');
    Route::get('leads/assignment/unassigned/export', [LeadAssignmentUnassignedExportController::class, 'export'])->name('leads.assignment.unassigned.export');
    Route::get('leads/assignment/unassigned/export/download/{filename}', [LeadAssignmentUnassignedExportController::class, 'download'])->name('leads.assignment.unassigned.export.download');
    Route::get('leads/assignment/history/data', LeadAssignmentHistoryTableController::class)->name('leads.assignment.history.data');
    Route::get('leads/assignment/history/export', [LeadAssignmentHistoryExportController::class, 'export'])->name('leads.assignment.history.export');
    Route::get('leads/assignment/history/export/download/{filename}', [LeadAssignmentHistoryExportController::class, 'download'])->name('leads.assignment.history.export.download');
    Route::patch('leads/assignment/capacities/{user}', [LeadAssignmentController::class, 'updateCapacity'])->name('leads.assignment.capacities.update');
    Route::post('leads/assignment/settings', [LeadAssignmentController::class, 'updateSettings'])->name('leads.assignment.settings.update');
    Route::post('leads/assignment/run', [LeadAssignmentController::class, 'runBatch'])->name('leads.assignment.run');
    Route::post('leads/{lead}/reassign', [LeadAssignmentController::class, 'reassign'])->name('leads.reassign');
    Route::get('leads/check-duplicates', [LeadDuplicateCheckController::class, 'search'])->can('viewAny', Lead::class)->name('leads.check-duplicates');
    Route::get('leads/nurture', [LeadController::class, 'nurture'])->name('leads.nurture');
    Route::post('leads/bulk-assign', [LeadBulkActionController::class, 'bulkAssign'])->name('leads.bulk-assign');
    Route::post('leads/bulk-status', [LeadBulkActionController::class, 'bulkStatus'])->name('leads.bulk-status');
    Route::get('leads/{lead}/convert', fn () => redirect()->route('crm.leads.show', request()->route('lead')))
        ->name('leads.convert.form');
    Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->name('leads.convert');
    Route::post('leads/{lead}/merge', [LeadController::class, 'merge'])->name('leads.merge');
    Route::post('leads/{lead}/badge', [LeadController::class, 'updateBadge'])->name('leads.badge');
    Route::patch('leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status');
    Route::get('leads/sources', fn (Request $request) => app(LookupController::class)->index($request, 'lead_sources'))->name('leads.sources');
    Route::get('leads/statuses', fn (Request $request) => app(LookupController::class)->index($request, 'lead_statuses'))->name('leads.statuses');

    // Must precede the leads resource so "leads/import" is not captured as a lead id.
    Route::prefix('leads/import')->name('leads.import.')->middleware('can:crm_leads.import')->group(function (): void {
        Route::get('/', [LeadImportController::class, 'index'])->name('index');
        Route::get('/template', [LeadImportController::class, 'template'])->name('template');
        Route::post('/preview', [LeadImportController::class, 'preview'])->name('preview');
        Route::post('/{batch}/commit', [LeadImportController::class, 'commit'])
            ->whereNumber('batch')
            ->name('commit');
        Route::get('/{batch}/report/{type}', [LeadImportController::class, 'report'])
            ->whereNumber('batch')
            ->whereIn('type', ['errors', 'skipped'])
            ->name('report');
    });

    Route::resource('leads', LeadController::class);

    Route::get('organizations/data', OrganizationTableController::class)->can('viewAny', Organization::class)->name('organizations.data');
    Route::get('organizations/export', OrganizationExportController::class)->can('viewAny', Organization::class)->name('organizations.export');
    Route::get('organizations/export/download/{filename}', [OrganizationExportController::class, 'download'])->can('viewAny', Organization::class)->name('organizations.export.download');
    Route::post('organizations/{organization}/merge', [OrganizationController::class, 'merge'])->name('organizations.merge');
    Route::get('organizations/types', fn (Request $request) => app(LookupController::class)->index($request, 'organization_types'))->name('organizations.types');
    Route::get('organizations/industries', fn (Request $request) => app(LookupController::class)->index($request, 'industries'))->name('organizations.industries');
    Route::resource('organizations', OrganizationController::class);

    Route::get('contacts/data', ContactTableController::class)->can('viewAny', Contact::class)->name('contacts.data');
    Route::get('contacts/export', ContactExportController::class)->can('viewAny', Contact::class)->name('contacts.export');
    Route::get('contacts/export/download/{filename}', [ContactExportController::class, 'download'])->can('viewAny', Contact::class)->name('contacts.export.download');
    Route::post('contacts/{contact}/merge', [ContactController::class, 'merge'])->name('contacts.merge');
    Route::resource('contacts', ContactController::class);

    Route::get('customers/data', CustomerTableController::class)->can('viewAny', Customer::class)->name('customers.data');
    Route::get('customers/export', CustomerExportController::class)->can('viewAny', Customer::class)->name('customers.export');
    Route::get('customers/export/download/{filename}', [CustomerExportController::class, 'download'])->can('viewAny', Customer::class)->name('customers.export.download');
    Route::post('customers/{customer}/documents', [CustomerController::class, 'storeDocument'])->name('customers.documents.store');
    Route::get('customers/{customer}/documents/{document}', [CustomerController::class, 'downloadDocument'])->name('customers.documents.download');
    Route::post('customers/{customer}/services', [CustomerController::class, 'storeService'])->name('customers.services.store');
    Route::post('customers/{customer}/projects', [CustomerController::class, 'storeProject'])->name('customers.projects.store');
    Route::get('customers/statuses', fn (Request $request) => app(LookupController::class)->index($request, 'customer_account_statuses'))->name('customers.statuses');
    Route::get('customers/document-categories', fn (Request $request) => app(LookupController::class)->index($request, 'document_categories'))->name('customers.document-categories');
    Route::get('customers/{customer}/{section}', [CustomerController::class, 'show'])
        ->whereIn('section', ['overview', 'commercial', 'documents', 'tickets'])
        ->name('customers.show.section');
    Route::resource('customers', CustomerController::class);

    Route::get('opportunities/data', OpportunityTableController::class)->can('viewAny', Opportunity::class)->name('opportunities.data');
    Route::get('opportunities/export', OpportunityExportController::class)->can('viewAny', Opportunity::class)->name('opportunities.export');
    Route::get('opportunities/export/download/{filename}', [OpportunityExportController::class, 'download'])->can('viewAny', Opportunity::class)->name('opportunities.export.download');
    Route::post('opportunities/{opportunity}/transition', [OpportunityController::class, 'transition'])->name('opportunities.transition');
    Route::post('opportunities/{opportunity}/quotes', [OpportunityController::class, 'syncQuotes'])->name('opportunities.quotes.sync');
    Route::get('opportunities/board', [OpportunityBoardController::class, 'index'])->can('viewAny', Opportunity::class)->name('opportunities.board');
    Route::post('opportunities/board/{opportunity}/move', [OpportunityBoardController::class, 'move'])->can('changeStage', 'opportunity')->name('opportunities.board.move');
    Route::get('opportunities/stages', [PipelineStageController::class, 'index'])->name('opportunities.stages');
    Route::get('opportunities/lost-reasons', fn (Request $request) => app(LookupController::class)->index($request, 'closed_lost_reasons'))->name('opportunities.lost-reasons');
    Route::resource('opportunities', OpportunityController::class);

    Route::post('activities/{activity}/complete', [ActivityController::class, 'complete'])->name('activities.complete');
    Route::post('activities/{activity}/cancel', [ActivityController::class, 'cancel'])->name('activities.cancel');
    Route::get('activities/data', ActivityTableController::class)->can('viewAny', Activity::class)->name('activities.data');
    Route::get('activities/export', ActivityExportController::class)->can('viewAny', Activity::class)->name('activities.export');
    Route::get('activities/export/download/{filename}', [ActivityExportController::class, 'download'])->can('viewAny', Activity::class)->name('activities.export.download');
    Route::get('activities/types', fn (Request $request) => app(LookupController::class)->index($request, 'activity_types'))->name('activities.types');
    Route::get('activities/statuses', fn (Request $request) => app(LookupController::class)->index($request, 'activity_statuses'))->name('activities.statuses');
    Route::resource('activities', ActivityController::class);

    Route::get('settings/custom-fields', [CustomFieldDefinitionController::class, 'index'])->name('custom-fields.index');
    Route::post('settings/custom-fields', [CustomFieldDefinitionController::class, 'store'])->name('custom-fields.store');
    Route::patch('settings/custom-fields/reorder', [CustomFieldDefinitionController::class, 'reorder'])->name('custom-fields.reorder');
    Route::put('settings/custom-fields/{customField}', [CustomFieldDefinitionController::class, 'update'])->name('custom-fields.update');
    Route::patch('settings/custom-fields/{customField}/toggle', [CustomFieldDefinitionController::class, 'toggle'])->name('custom-fields.toggle');
    Route::delete('settings/custom-fields/{customField}', [CustomFieldDefinitionController::class, 'destroy'])->name('custom-fields.destroy');

    Route::get('settings/pipeline-stages', [PipelineStageController::class, 'index'])->name('pipeline-stages.index');
    Route::post('settings/pipeline-stages', [PipelineStageController::class, 'store'])->name('pipeline-stages.store');
    Route::patch('settings/pipeline-stages/reorder', [PipelineStageController::class, 'reorder'])->name('pipeline-stages.reorder');
    Route::patch('settings/pipeline-stages/{pipelineStage}', [PipelineStageController::class, 'update'])->name('pipeline-stages.update');
    Route::patch('settings/pipeline-stage-transitions', [PipelineStageController::class, 'storeTransition'])->name('pipeline-stage-transitions.update');

    Route::get('settings/follow-ups', [FollowUpRuleController::class, 'index'])->name('follow-ups.index');
    Route::post('settings/follow-ups', [FollowUpRuleController::class, 'store'])->name('follow-ups.store');
    Route::put('settings/follow-ups/{followUpRule}', [FollowUpRuleController::class, 'update'])->name('follow-ups.update');
    Route::patch('settings/follow-ups/{followUpRule}/toggle', [FollowUpRuleController::class, 'toggle'])->name('follow-ups.toggle');
    Route::delete('settings/follow-ups/{followUpRule}', [FollowUpRuleController::class, 'destroy'])->name('follow-ups.destroy');

    Route::get('settings/lookups/{type?}', fn (?string $type = null) => redirect()->route('settings.lookups.index', ['type' => $type]))->name('settings.lookups');

    Route::get('products/types', fn (Request $request) => app(LookupController::class)->index($request, 'product_types'))->name('products.types');
    Route::get('products/tiers', fn (Request $request) => app(LookupController::class)->index($request, 'product_tiers'))->name('products.tiers');
    Route::get('products/data', ProductTableController::class)->name('products.data');
    Route::get('products/export', [ProductExportController::class, 'export'])->name('products.export');
    Route::get('products/export/download/{filename}', [ProductExportController::class, 'download'])->name('products.export.download');
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::post('products', [ProductController::class, 'store'])->name('products.store');
    Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::patch('products/{product}/toggle', [ProductController::class, 'toggle'])->name('products.toggle');
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    Route::get('products/{product}/plans', [ProductController::class, 'plans'])->name('products.plans.index');
    Route::post('products/{product}/plans', [ProductController::class, 'storePlan'])->name('products.plans.store');
    Route::put('products/{product}/plans/{plan}', [ProductController::class, 'updatePlan'])->name('products.plans.update');
    Route::delete('products/{product}/plans/{plan}', [ProductController::class, 'destroyPlan'])->name('products.plans.destroy');

    Route::get('reports', ReportController::class)->name('reports.index');

    // Marketing Campaigns & Audience Segments
    Route::get('campaigns/types', fn (Request $request) => app(LookupController::class)->index($request, 'campaign_types'))->name('campaigns.types');
    Route::get('campaigns/statuses', fn (Request $request) => app(LookupController::class)->index($request, 'campaign_statuses'))->name('campaigns.statuses');
    Route::get('campaigns/data', CampaignTableController::class)->name('campaigns.data');
    Route::get('campaigns/export', [CampaignExportController::class, 'export'])->name('campaigns.export');
    Route::get('campaigns/export/download/{filename}', [CampaignExportController::class, 'download'])->name('campaigns.export.download');
    Route::post('campaigns/{campaign}/attach-lead', [CampaignController::class, 'attachLead'])->name('campaigns.attach-lead');
    Route::post('campaigns/{campaign}/review-handoff', [CampaignController::class, 'reviewHandoff'])->name('campaigns.review-handoff');
    Route::get('campaigns/{campaign}/leads/data', CampaignLeadTableController::class)->name('campaigns.leads.data');
    Route::get('campaigns/{campaign}/leads/export', [CampaignLeadExportController::class, 'export'])->name('campaigns.leads.export');
    Route::get('campaigns/{campaign}/leads', [CampaignController::class, 'leads'])->name('campaigns.leads');
    Route::resource('campaigns', CampaignController::class);

    Route::get('segments/data', SegmentTableController::class)->name('segments.data');
    Route::get('segments/export', [SegmentExportController::class, 'export'])->name('segments.export');
    Route::get('segments/export/download/{filename}', [SegmentExportController::class, 'download'])->name('segments.export.download');
    Route::resource('segments', SegmentController::class)->except(['create', 'edit']);

    // CRM Support & Operational Tickets (bridged via crm_ticket_meta)
    Route::get('tickets/data', CrmTicketTableController::class)->name('tickets.data');
    Route::get('tickets/export', [CrmTicketExportController::class, 'export'])->name('tickets.export');
    Route::get('tickets/export/download/{filename}', [CrmTicketExportController::class, 'download'])->name('tickets.export.download');
    Route::post('tickets/{ticket}/first-response', [CrmTicketController::class, 'firstResponse'])->name('tickets.first-response');
    Route::post('tickets/{ticket}/comments', [CrmTicketController::class, 'addComment'])->name('tickets.comments');
    Route::patch('tickets/{ticket}/status', [CrmTicketController::class, 'updateStatus'])->name('tickets.status');
    Route::resource('tickets', CrmTicketController::class)->except(['destroy', 'edit', 'update'])->names('tickets');

    // CRM Schools Onboarding, KYC, Multi-Campus Branches & Dynamic Implementation Checklist
    Route::get('schools/dashboard', SchoolDashboardController::class)->can('viewAny', CrmSchool::class)->name('schools.dashboard');
    Route::get('schools/data', SchoolTableController::class)->can('viewAny', CrmSchool::class)->name('schools.data');
    Route::get('schools/export', SchoolExportController::class)->can('viewAny', CrmSchool::class)->name('schools.export');
    Route::get('schools/types', fn (Request $request) => app(LookupController::class)->index($request, 'school_types'))->name('schools.types');
    Route::get('schools/document-types', fn (Request $request) => app(LookupController::class)->index($request, 'school_document_types'))->name('schools.document-types');
    Route::get('schools/stage-categories', [SchoolChecklistTemplateController::class, 'stageCategories'])->can('viewAny', CrmSchool::class)->name('schools.stage-categories.index');
    Route::get('schools/stage-categories/data', SchoolStageCategoryTableController::class)->can('viewAny', CrmSchool::class)->name('schools.stage-categories.data');
    Route::get('schools/stage-tasks', [SchoolChecklistTemplateController::class, 'stageTasks'])->can('viewAny', CrmSchool::class)->name('schools.stage-tasks.index');
    Route::get('schools/stage-tasks/data', SchoolStageTaskTableController::class)->can('viewAny', CrmSchool::class)->name('schools.stage-tasks.data');
    Route::get('schools/checklist-templates', [SchoolChecklistTemplateController::class, 'index'])->can('viewAny', CrmSchool::class)->name('schools.checklist-templates.index');
    Route::post('schools/checklist-templates/stages', [SchoolChecklistTemplateController::class, 'storeStage'])->name('schools.checklist-templates.stages.store');
    Route::match(['put', 'patch'], 'schools/checklist-templates/stages/{stage}', [SchoolChecklistTemplateController::class, 'updateStage'])->name('schools.checklist-templates.stages.update');
    Route::post('schools/checklist-templates/stages/{stage}/toggle', [SchoolChecklistTemplateController::class, 'toggleStage'])->name('schools.checklist-templates.stages.toggle');
    Route::post('schools/checklist-templates/items', [SchoolChecklistTemplateController::class, 'storeTemplate'])->name('schools.checklist-templates.items.store');
    Route::post('schools/checklist-templates/stages/{stage}/items', [SchoolChecklistTemplateController::class, 'storeTemplate'])->name('schools.checklist-templates.stage-items.store');
    Route::match(['put', 'patch'], 'schools/checklist-templates/items/{template}', [SchoolChecklistTemplateController::class, 'updateTemplate'])->name('schools.checklist-templates.items.update');
    Route::post('schools/checklist-templates/items/{template}/toggle', [SchoolChecklistTemplateController::class, 'toggleTemplate'])->name('schools.checklist-templates.items.toggle');
    Route::delete('schools/checklist-templates/items/{template}', [SchoolChecklistTemplateController::class, 'destroyTemplate'])->name('schools.checklist-templates.items.destroy');
    Route::post('schools/checklist-templates/sync', [SchoolChecklistTemplateController::class, 'sync'])->name('schools.checklist-templates.sync');
    Route::post('schools/document-requirements', [SchoolChecklistTemplateController::class, 'storeDocumentRequirement'])->name('schools.document-requirements.store');
    Route::post('schools/document-requirements/{lookup}/toggle', [SchoolChecklistTemplateController::class, 'toggleDocumentRequirement'])->name('schools.document-requirements.toggle');
    Route::get('schools/kyc', [SchoolKycController::class, 'index'])->can('viewAny', CrmSchool::class)->name('schools.kyc.index');
    Route::get('schools/kyc/data', SchoolKycTableController::class)->can('viewAny', CrmSchool::class)->name('schools.kyc.data');
    Route::post('schools/{school}/kyc/send', [SchoolKycController::class, 'send'])->name('schools.kyc.send');
    Route::post('schools/{school}/kyc/submit', [SchoolKycController::class, 'submit'])->name('schools.kyc.submit');
    Route::post('schools/{school}/kyc/verify', [SchoolKycController::class, 'verify'])->name('schools.kyc.verify');
    Route::post('schools/{school}/checklist', [SchoolController::class, 'checklistStore'])->name('schools.checklist.store');
    Route::patch('schools/{school}/checklist/{item}', [SchoolController::class, 'checklistUpdate'])->name('schools.checklist.update');
    Route::post('schools/{school}/checklist/{item}/toggle', [SchoolController::class, 'checklistToggle'])->name('schools.checklist.toggle');
    Route::post('schools/{school}/branches', [SchoolController::class, 'branchStore'])->name('schools.branches.store');
    Route::put('schools/{school}/branches/{branch}', [SchoolController::class, 'branchUpdate'])->name('schools.branches.update');
    Route::delete('schools/{school}/branches/{branch}', [SchoolController::class, 'branchDestroy'])->name('schools.branches.destroy');
    Route::post('schools/{school}/documents', [SchoolController::class, 'documentStore'])->name('schools.documents.store');
    Route::get('schools/{school}/documents/{document}/download', [SchoolController::class, 'documentDownload'])->name('schools.documents.download');
    Route::delete('schools/{school}/documents/{document}', [SchoolController::class, 'documentDestroy'])->name('schools.documents.destroy');
    Route::get('schools/{school}/{section}', [SchoolController::class, 'show'])
        ->whereIn('section', ['overview', 'checklist', 'branches', 'documents', 'tickets', 'activities'])
        ->name('schools.show.section');
    Route::resource('schools', SchoolController::class);
});
