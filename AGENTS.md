<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application. Composer declares PHP ^8.3 and Laravel ^13.17; verify the actual runtime and installed package versions before relying on version-specific APIs.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `.claude/skills/**`. Read and follow the relevant `SKILL.md` before working in that domain; see the CRM skill-activation table below.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>

---

# CRM implementation instructions (Operation ERP)

These rules apply to all work in the CRM domain, including `app/Models`, `app/Services/Crm`, `app/Http/Controllers/Crm`, CRM policies, requests, jobs, events, notifications, migrations, seeders, tests, and CRM frontend pages/components. They supplement—not replace—the Laravel Boost and framework rules above.

## 1. Mission and working method

The CRM is an integrated module of Operation ERP, not a separate application. Implement the approved CRM scope incrementally: identity foundation → Leads → Opportunities and pipeline → activities and follow-ups → campaigns and attribution → customer management/support → analytics and integrations.

Before changing code:
1. Read this file and the relevant installed skill instructions under `.claude/skills/`.
2. Inspect the actual implementation, migrations, models, services, routes, policies, frontend pages, and nearby tests. Do not assume a feature is absent because it is absent from a previous review.
3. Inspect the real host schema before writing or changing foreign keys. Check users, products, projects, primary-key types, database engine/version, soft deletes, and existing authorization conventions.
4. Search for an existing service or workflow before adding another. Extend or correct the existing implementation; do not create parallel models, controllers, services, tables, or UI flows for the same business concept.
5. Make the smallest complete change that preserves existing behavior and data. Explain any necessary deviation from the established architecture.

Do not claim tests, migrations, browser behavior, or production readiness are verified unless they were actually run against the relevant environment. Report blockers and unverified areas explicitly.

## 2. Skill activation — required by task type

The project already contains these skills. “Activate” means read the corresponding `SKILL.md` before doing work in that domain and follow its instructions; do not invent skills or install additional dependencies just to satisfy this rule.

| Work being performed | Required skill |
|---|---|
| Any Laravel backend work: models, migrations, services, controllers, requests, policies, jobs, events, queries, security | `.claude/skills/laravel-best-practices/SKILL.md` |
| Any test creation, modification, or review | `.claude/skills/testing-best-practices/SKILL.md` |
| Inertia React pages, forms, navigation, client-side state, deferred props | `.claude/skills/inertia-react-development/SKILL.md` |
| Tailwind layout, responsive UI, tables, forms, cards, styling | `.claude/skills/tailwindcss-development/SKILL.md` |
| Deployment to Laravel Cloud or Cloud infrastructure | `.claude/skills/deploying-to-cloud/SKILL.md` |
| Explicit request to infer/document project-wide conventions | `.claude/skills/infer-conventions/SKILL.md` (only when explicitly requested; do not run a broad convention sweep for ordinary feature work) |

For Laravel work, read only the relevant rule files indexed by `laravel-best-practices`. For tests, read the applicable `testing-best-practices` rule files as well. Check sibling code first: project conventions take precedence over generic examples. Verify APIs against installed versions; do not assume Laravel or Inertia documentation for another major version applies.

## 3. Current technology constraints

Use the versions declared by the repository, not remembered versions or assumptions:
- PHP constraint: `^8.3` (confirm the actual CLI/runtime version with `php -v`).
- Laravel framework constraint: `^13.17` (confirm installed version with Composer when needed).
- Inertia Laravel: `^3.5`; React adapter: `^3.9.1`.
- React: `^19`; Tailwind CSS: `^4`; Vite: `^8`.
- PHPUnit: `^12.5`; Pint: `^1.27`.
- Spatie Activity Log: `5.0`; Spatie Permission: `^8.3`.
- Yajra DataTables: `13`.

Do not add, remove, or upgrade dependencies without explicit approval. Do not introduce a repository pattern, new base folders, new frontend state library, or alternative UI framework unless the existing architecture demonstrably requires it and the user approves.

## 4. CRM domain model — preserve these boundaries

### Organization
A company, institution, or other business entity. It can exist as a prospect without a Customer account and can have many Contacts. An Organization may have at most one organizational Customer account.

### Contact
An individual person. A Contact may have zero or one Organization (employer) and may independently become an individual Customer. A Contact's employer must not determine or rewrite their Customer identity. Do not make email or phone globally unique: shared inboxes and phone numbers are legitimate.

### Customer
A formal account, not a synonym for Organization or Contact. Exactly one identity must be set:
- Organizational Customer: `organization_id` set and `contact_id` NULL.
- Individual Customer: `contact_id` set and `organization_id` NULL.

Enforce the XOR invariant at both application and database level. Enforce at most one Customer per Organization and at most one individual Customer per Contact using unique constraints. Protect these rules against concurrent requests; validation alone is insufficient.

### Lead
An unqualified or qualifying prospect. A Lead can exist before a Contact or Organization is resolved. Preserve original submitted prospect details and source even after linking it to resolved records. Do not equate Lead with Contact, Customer, or Opportunity. Do not delete a Lead on conversion.

### Opportunity
A distinct potential commercial transaction. It may originate from a Lead, relate to an existing Customer, or be associated with a prospect Organization before a Customer account exists. It has its own amount and currency. `opportunities.amount` is independent of opportunity line-item totals and must not be silently overwritten by them.

### Core relationships
- Organization has many Contacts; Contact belongs to zero or one Organization.
- Organization has zero or one organizational Customer.
- Contact has zero or one individual Customer.
- Lead may generate multiple Opportunities.
- Customer and Organization may each be associated with multiple Opportunities, subject to the approved consistency rules.
- Contact may be the primary Contact for multiple Opportunities.
- Opportunity belongs to one current pipeline stage and has append-only stage history.
- Customer can have documents, services, tickets, activities, and host Project associations.

Do not collapse these entities into a generic `clients` table or infer Customer creation from an Organization/Contact record. Preserve the individual-versus-organization distinction in all selectors, forms, reports, and conversions.

## 5. Host-owned entities — never duplicate them

The host application owns authentication/users, products, and projects. CRM must reference the actual host tables/models using matching primary-key and foreign-key types. CRM migrations and seeders must never create, alter, drop, or seed host users, products, projects, roles, or permissions.

Before adding host references, inspect the actual migrations and schema. Do not guess table names, key types, nullability, soft-delete behavior, or model namespaces. Keep historical commercial snapshots (such as product name and price on quoted/contracted rows) so catalog changes do not rewrite historical records. Follow the approved host hard-delete/deactivation policy; use restrictive references for records with business history.

## 6. Transactional and concurrency-critical workflows

The following workflows must be implemented in domain services (or the established equivalent), not as scattered controller writes:

- Customer creation, including inline Organization/Contact creation.
- Lead conversion.
- Opportunity stage transitions and close/reopen operations.
- Duplicate record merges.
- Assignment/reassignment when multiple related records must change together.
- Campaign attribution writes when they update multiple related records.

For each workflow:
1. Authorize the operation.
2. Validate input and current business state.
3. Begin a database transaction.
4. Lock/recheck records where concurrent requests could invalidate the decision.
5. Apply all related writes.
6. Write audit/history records in the same transaction.
7. Commit before dispatching external side effects; use after-commit dispatch or the established outbox pattern.
8. Handle unique-constraint races explicitly and return a meaningful validation/conflict response.

A check-before-transaction is not sufficient for uniqueness, conversion, or stage-transition safety. Add database constraints as the final integrity boundary.

### Lead conversion
Lock and revalidate the Lead; resolve/create Contact and Organization; create a Customer only when the selected conversion outcome requires it; create an Opportunity only when explicitly requested/configured; preserve source, campaign attribution, owner/assignment and activity history; record conversion outcome/timestamp; audit atomically. Repeated or concurrent conversion must not create duplicate Customers or Opportunities.

### Opportunity stage transitions
Validate allowed transitions and stage-specific required fields. Closed Won requires the approved close-date data. Closed Lost requires a close date and a valid loss reason. Update current stage, close fields, stage history, and audit in one transaction. Do not save `lost_reason` separately before the transition succeeds. Lock/recheck to prevent concurrent transitions.

### Duplicate merge
Never auto-merge solely on a shared email or phone. Present candidate evidence and require an authorized human decision. Merge in a transaction, reassign only compatible relationships, preserve activity/campaign/Opportunity history, retain merge provenance, and archive rather than destroy the losing record. Detect identity conflicts before applying changes.

## 7. Lead operations

Support the full lifecycle: capture → assignment → first response → qualification/nurture → conversion or disqualification.

Track first response separately from last contact:
- First response timestamp is set once and never overwritten by later interactions.
- Last contact timestamp/channel update on qualifying interactions.
- Record the employee who actually performed the interaction; distinguish creator, owner, assignee, and performer.
- Automated reminders and system-generated events do not count as human first response.
- Define qualifying response channels/events explicitly and test them.

Lead scoring should be configurable, explainable, and bounded (recommended 0–100). Store score breakdown/history and distinguish calculated scores from manual overrides; require a reason for overrides. Scoring supports prioritization; it must not silently qualify or reject a Lead.

Lead assignment should support the agreed manual and automated strategies (round-robin, workload-based, eligibility/availability, active-lead caps, matching criteria, fallback). Use host employee/user and permission conventions, not hard-coded property-agent roles. Persist assignment history so reassignment does not corrupt historical performance reports.

Normalize email/phone for duplicate candidate searches, but preserve original display values. Use human review for uncertain matches.

## 8. Activities, follow-ups, automation

Reuse the existing generic Activity and `FollowUpReminderService` architecture. Do not create a parallel BNB-style activity/follow-up subsystem.

Preserve distinct semantics for activity creator, responsible/assigned employee, actual performer, and related CRM records. Use the approved `activity_links` relationship design: each link row must point to exactly one permitted target, with database checks/constraints and duplicate-link prevention. Validate that target entities exist and are accessible.

Follow-up automation must be idempotent and retry-safe. Use stable idempotency keys/unique constraints, atomic claiming, execution history, retry/failure state, and recovery for abandoned claims. Add escalation thresholds and manager notifications without replacing the existing reminder reliability. Dispatch notifications after commit. Prevent repeated escalation spam.

## 9. Marketing and campaign requirements

A Lead Source is not a Campaign:
- Source records the acquisition channel/origin (for example, web form, referral, inbound call, import).
- Campaign represents a specific marketing initiative (for example, a product launch, event, email campaign, or paid advertising campaign).

The current CRM foundation has Lead Sources; do not pretend that this alone provides campaign management. Campaign functionality requires an explicit schema and workflows for campaign identity, type/channel, objective, owner, dates, status, budget/spend, target audience, Lead membership/touches, and attribution history.

Preserve original source/first-touch and later campaign interactions. Record conversion campaign where applicable. Never overwrite attribution history when a Lead's current source/campaign changes. For the first release, report first-touch and last-touch separately unless a formally approved model says otherwise. Do not implement multi-touch revenue allocation without an approved allocation policy.

Marketing needs more than Lead counts. Prioritize:
- Campaign spend, Leads, qualified Leads, Opportunities, wins, attributed revenue.
- Cost per Lead (spend / attributed Leads).
- Cost per Qualified Lead (spend / attributed qualified Leads).
- Lead-to-Opportunity and Opportunity win conversion.
- Source/channel/campaign comparison over time.
- Audience segmentation and saved segments.
- Lead nurturing and sales handoff acceptance/rejection.
- Sales response time and downstream quality of marketing-generated Leads.

Define denominators, time windows, currency treatment, attribution rules, and zero-denominator behavior before implementing each metric. Never double-count one Opportunity's revenue across campaigns. Do not claim ROI if spend, revenue, or attribution data is incomplete.

External integrations (Meta, Google, LinkedIn, email platforms, WhatsApp, etc.) are later phases unless explicitly prioritized. Build clean integration boundaries; do not add credentials or provider-specific coupling to core CRM workflows.

## 10. Reporting and employee performance

Separate three dimensions:
- Assignment: volume, eligibility, workload, historical ownership, acceptance.
- Activity: calls, meetings, follow-ups, first-response time, overdue work, engagement.
- Outcomes: qualified Leads, Opportunities created, won/lost outcomes, win rate, revenue, sales-cycle duration.

Do not calculate historical employee performance from current Lead ownership alone. Use assignment/event history and clearly defined cohorts and conversion windows. Reassignment must not rewrite past responsibility.

Reports and exports must apply the same record-level authorization as normal lists. Avoid N+1 queries, unbounded exports, inconsistent date/timezone filters, and database-specific SQL unless the production engine is explicitly fixed and the query is tested there. Multi-currency aggregation must follow an approved exchange-rate/date policy; never sum unlike currencies as if they were one currency.

## 11. Authorization, privacy, and data safety

Reuse host roles/permissions and employee scope. Do not modify role/permission seeders or invent new role names without approval. Add narrowly scoped permissions only through the established permission system and document required seeding changes.

Enforce authorization at every entry point: controller, service, route binding, search/picker, related-record selector, dashboard, report, export, job, and document download. Hiding a button is not authorization. A broad module permission does not automatically grant access to every record or related document.

Store uploaded customer documents privately. Persist metadata and storage keys, not publicly guessable paths. Authorize every download and use safe generated filenames. Validate file type/size and avoid exposing internal comments or restricted fields through customer-facing surfaces.

Never commit `.env`, API keys, credentials, tokens, production data, or private customer documents. Do not include `.git` history or secrets in handoff archives. If credentials are found in a shared archive, flag them and recommend rotation; do not print secret values.

## 12. Database and migration rules

Follow the approved CRM database design specification supplied for this project. Treat its identity rules, FK restrictions, history requirements, and verification scenarios as acceptance criteria. If the specification is not available in the working repository/context, locate it or ask for it; do not silently replace it with an assumed schema.

Required safeguards include:
- Customer identity XOR CHECK constraint plus unique identity FKs.
- FK key types matching actual host tables.
- Restrictive deletion for referenced business history.
- Activity link exactly-one-target constraint and unique target links.
- Opportunity probability range 0–100.
- Closed-lost reason/date validation.
- Stage history and audit consistency.
- Idempotent automation uniqueness.
- Typed custom-field storage and one value per field/entity.
- Opportunity amount independent of line-item totals.
- Product name/price snapshots for historical commercial rows.
- Currency-aware reporting rules.

Test constraints directly against the actual production database engine/version. SQLite tests alone do not prove that CHECK constraints, FK types, locking, or concurrency behave correctly on MySQL/MariaDB/PostgreSQL. Do not use cascade deletes for core customer/sales history. Seeders must be idempotent, non-destructive, and must not seed host-owned entities.

## 13. UI and interaction expectations

Follow existing Inertia React page/layout/component conventions. Use the installed Inertia v3 APIs and verify version-specific behavior. Keep forms validated server-side; provide useful field-level errors, loading states, empty states, and success/failure feedback. Use accessible labels, keyboard interaction, responsive tables, and mobile-safe actions.

CRM interfaces must communicate entity identity clearly: distinguish person, Organization, Lead, individual Customer, and organizational Customer in labels, badges, selectors, and create/conversion flows. Avoid ambiguous generic “Client” labels where they obscure the underlying entity.

Do not overload pages with every possible metric. Give sales users action-oriented work queues; give marketing users campaign/funnel analysis; give managers team and pipeline visibility. Preserve existing design tokens and UI patterns rather than inventing a second visual system.

## 14. Testing and completion checklist

For every meaningful behavior change, add/update focused PHPUnit tests. Read the testing skill and nearby tests first. Cover happy paths, validation failures, authorization failures, transaction rollback, duplicate submissions, race-sensitive invariants where feasible, and relevant history preservation.

At minimum, CRM verification must cover the supplied database-design scenarios (DB-001 through DB-035) and applicable business workflows:
- Multiple Contacts per Organization and independent Contacts.
- Customer XOR, uniqueness, individual employed by Organization.
- Prospect Organization Opportunities without Customer; consistency validation.
- Probability and closed-lost constraints.
- Atomic stage/history/audit updates.
- Activity link cardinality and uniqueness.
- Automation idempotency and retry recovery.
- Customer/document deletion and download authorization.
- Host user deactivation and reassignment/history policy.
- Inline Organization rollback if Customer creation fails.
- Host schema compatibility and migration rollback.
- Concurrent Customer creation and Lead conversion.
- Product snapshots and Opportunity amount independence.
- Typed custom fields and unique values.
- Multi-currency policy.
- Assignment/response/scoring/duplicate merge behavior.
- Campaign attribution history and no double-counted revenue.
- Historical employee reporting after reassignment.
- Report/export authorization and query performance.

Before finishing:
1. Run the narrowest relevant PHPUnit tests.
2. Run `vendor/bin/pint --dirty --format agent` if PHP files changed.
3. Run `npm run types` and/or `npm run build` when frontend changes warrant it.
4. Inspect the final diff for accidental host-schema changes, secrets, unrelated formatting, and duplicated logic.
5. State exactly what was changed, commands/tests run, pass/fail results, and remaining risks. Never say “complete” if key tests or engine verification were not run.

## 15. Explicit non-goals unless requested

Do not automatically add a customer portal, external marketing integrations, multi-touch revenue allocation, marketing email sending, WhatsApp automation, multi-pipeline architecture, advanced forecasting, or new finance/commission workflows. Keep the CRM scope aligned with the approved requirements and ask before expanding it.

