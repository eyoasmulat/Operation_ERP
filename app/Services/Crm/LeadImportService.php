<?php

namespace App\Services\Crm;

use App\Enums\CrmEntityType;
use App\Enums\CustomFieldType;
use App\Models\Campaign;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Models\LeadSource;
use App\Models\User;
use App\Services\Finance\SpreadsheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Parse, validate and stage CSV/XLSX lead imports.
 *
 * new_person + create only: every row becomes a brand new lead through LeadIntakeService,
 * so entry-mode resolution, custom fields, audit and assignment stay in one place.
 */
class LeadImportService
{
    public const MAX_ROWS = 5000;

    public const STATUS_CREATED = 'created';

    public const STATUS_DUPLICATE = 'duplicate';

    public const STATUS_ERROR = 'error';

    /**
     * Columns the importer understands, in template order.
     *
     * @var list<string>
     */
    public const CORE_COLUMNS = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'company_name',
        'title',
        'notes',
        'source',
        'campaign',
        'owner',
        'assigned_to',
        'budget_min',
        'budget_max',
    ];

    /**
     * @var list<string>
     */
    public const REQUIRED_COLUMNS = ['first_name', 'last_name'];

    private const DISK = 'local';

    /** @var Collection<string, int>|null */
    private ?Collection $sourceLookups = null;

    /** @var Collection<string, int>|null */
    private ?Collection $campaignLookups = null;

    /** @var Collection<string, int>|null */
    private ?Collection $userLookups = null;

    /** @var array<string, true>|null Lowercased user names shared by more than one active user. */
    private ?array $ambiguousUserNames = null;

    /** @var Collection<string, CustomFieldDefinition>|null */
    private ?Collection $customFieldDefinitions = null;

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly NumberSequenceService $numbers,
        private readonly CustomFieldService $customFields,
        private readonly LeadDuplicateDetectionService $duplicates,
        private readonly LeadIntakeService $intake,
    ) {}

    /**
     * CSV template: core columns followed by every active lead custom field key.
     * Lookups and custom fields are left blank in the sample row so nobody copies a value
     * that does not exist in this install.
     */
    public function template(): StreamedResponse
    {
        $headers = array_merge(self::CORE_COLUMNS, $this->customFieldDefinitions()->keys()->all());

        $sample = [
            'first_name' => 'Amina',
            'last_name' => 'Tesfaye',
            'email' => 'amina.tesfaye@example.com',
            'phone' => '+251911000222',
            'company_name' => 'Blue Nile Trading',
            'title' => 'Procurement Manager',
            'notes' => 'Imported from legacy system',
            'source' => '',
            'campaign' => '',
            'owner' => '',
            'assigned_to' => '',
            'budget_min' => '10000',
            'budget_max' => '50000',
        ];

        return response()->streamDownload(function () use ($headers, $sample): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers, ',', '"', '\\');
            fputcsv($handle, array_map(
                static fn (string $column): string => (string) ($sample[$column] ?? ''),
                $headers,
            ), ',', '"', '\\');
            fclose($handle);
        }, 'lead-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Parse, validate and stage an upload. Writes nothing to the leads tables.
     *
     * @throws ValidationException
     */
    public function previewUpload(UploadedFile $file, User $actor): LeadImportBatch
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'csv');

        if (! in_array($ext, ['csv', 'txt', 'xlsx'], true)) {
            throw ValidationException::withMessages([
                'file' => 'Please upload a .csv or .xlsx spreadsheet file.',
            ]);
        }

        $rows = $this->reader->readUploadedFile($file);

        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => 'The file contains '.count($rows).' data rows; the maximum is '.self::MAX_ROWS.' rows per import.',
            ]);
        }

        $this->warmDuplicateLookups($rows);

        $columns = array_keys($rows[0]);
        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, $columns));

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'file' => 'Missing required column(s): '.implode(', ', $missing).'.',
            ]);
        }

        $ignoredColumns = array_values(array_diff(
            $columns,
            self::CORE_COLUMNS,
            $this->customFieldDefinitions()->keys()->all(),
        ));

        $seen = [];
        $errors = [];
        $duplicates = [];
        $warnings = [];
        $valid = 0;

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2; // row 1 is the header
            $result = $this->prepareRow($row, $rowNumber, $seen);

            if ($result['status'] === self::STATUS_CREATED) {
                $valid++;
            } elseif ($result['status'] === self::STATUS_DUPLICATE) {
                $duplicates[] = ['row' => $rowNumber, 'reason' => $result['duplicate_reason']];
            } else {
                $errors[] = ['row' => $rowNumber, 'messages' => $result['errors']];
            }

            foreach ($result['warnings'] as $warning) {
                $warnings[] = ['row' => $rowNumber, 'message' => $warning];
            }
        }

        $batchNumber = $this->numbers->next('lead_import');
        $stored = $file->storeAs('imports/leads/'.$batchNumber, "source.{$ext}", self::DISK);

        if ($stored === false) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file could not be stored. Please try again.',
            ]);
        }

        return LeadImportBatch::query()->create([
            'batch_number' => $batchNumber,
            'original_filename' => $file->getClientOriginalName() ?: "leads.{$ext}",
            'file_path' => $stored,
            'status' => LeadImportBatch::STATUS_PREVIEWED,
            'total_rows' => count($rows),
            'valid_rows' => $valid,
            'error_rows' => count($errors),
            'duplicate_rows' => count($duplicates),
            'payload_json' => [
                'errors' => array_slice($errors, 0, 100),
                'duplicates' => array_slice($duplicates, 0, 100),
                'warnings' => array_slice($warnings, 0, 100),
                'ignored_columns' => $ignoredColumns,
                'truncated' => [
                    'errors' => count($errors) > 100,
                    'duplicates' => count($duplicates) > 100,
                    'warnings' => count($warnings) > 100,
                ],
            ],
            'created_by' => $actor->getKey(),
        ]);
    }

    /**
     * Preflight the shared duplicate index for a whole file so row validation runs
     * against an in-memory map instead of four queries per row.
     *
     * @param  list<array<string, string>>  $rows
     */
    public function warmDuplicateLookups(array $rows): void
    {
        $emails = [];
        $phones = [];

        foreach ($rows as $row) {
            $email = trim((string) ($row['email'] ?? ''));
            $phone = trim((string) ($row['phone'] ?? ''));

            if ($email !== '') {
                $emails[] = $email;
            }

            if ($phone !== '') {
                $phones[] = $phone;
            }
        }

        $this->duplicates->warm($emails, $phones);
    }

    /**
     * Validate one spreadsheet row without writing anything.
     *
     * @param  array<string, string>  $row
     * @param  array<string, int>  $seen  normalized email/phone key => row number, for within-file duplicates
     * @return array{row: int, status: string, errors: list<string>, warnings: list<string>, duplicate_reason: ?string, payload: array<string, mixed>}
     */
    public function prepareRow(array $row, int $rowNumber, array &$seen): array
    {
        $errors = [];
        $warnings = [];

        $firstName = trim((string) ($row['first_name'] ?? ''));
        $lastName = trim((string) ($row['last_name'] ?? ''));
        $email = trim((string) ($row['email'] ?? ''));
        $phone = trim((string) ($row['phone'] ?? ''));

        if ($firstName === '') {
            $errors[] = 'first_name is required.';
        } elseif (mb_strlen($firstName) > 255) {
            $errors[] = 'first_name may not be greater than 255 characters.';
        }

        if ($lastName === '') {
            $errors[] = 'last_name is required.';
        } elseif (mb_strlen($lastName) > 255) {
            $errors[] = 'last_name may not be greater than 255 characters.';
        }

        if ($email === '' && $phone === '') {
            $errors[] = 'At least one of email or phone is required.';
        }

        if ($email !== '' && mb_strlen($email) <= 255 && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "email '{$email}' is not a valid email address.";
        }

        if (mb_strlen($email) > 255) {
            $errors[] = 'email may not be greater than 255 characters.';
        }

        if (mb_strlen($phone) > 50) {
            $errors[] = 'phone may not be greater than 50 characters.';
        }

        $budgetMin = $this->parseAmount((string) ($row['budget_min'] ?? ''), 'budget_min', $errors);
        $budgetMax = $this->parseAmount((string) ($row['budget_max'] ?? ''), 'budget_max', $errors);

        if ($budgetMin !== null && $budgetMax !== null && $budgetMax < $budgetMin) {
            $errors[] = 'budget_max must be greater than or equal to budget_min.';
        }

        $sourceId = $this->resolveLookup((string) ($row['source'] ?? ''), $this->sourceLookups(), 'source', $warnings);
        $campaignId = $this->resolveLookup((string) ($row['campaign'] ?? ''), $this->campaignLookups(), 'campaign', $warnings);
        $userLookups = $this->userLookups();
        $ambiguousUsers = $this->ambiguousUserNames ?? [];
        $ownerId = $this->resolveLookup((string) ($row['owner'] ?? ''), $userLookups, 'owner', $warnings, $ambiguousUsers, 'the importer keeps ownership');
        $assigneeId = $this->resolveLookup((string) ($row['assigned_to'] ?? ''), $userLookups, 'assigned_to', $warnings, $ambiguousUsers);

        $customFields = $this->buildCustomFields($row, $errors);

        if ($errors !== []) {
            return $this->result($rowNumber, self::STATUS_ERROR, $errors, $warnings, null, []);
        }

        try {
            $this->customFields->validateSubmission(CrmEntityType::Lead, $customFields);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $errors[] = (string) $message;
                }
            }
        }

        if ($errors !== []) {
            return $this->result($rowNumber, self::STATUS_ERROR, $errors, $warnings, null, []);
        }

        $duplicateReason = $this->findDuplicate($email, $phone, $rowNumber, $seen);

        if ($duplicateReason !== null) {
            return $this->result($rowNumber, self::STATUS_DUPLICATE, [], $warnings, $duplicateReason, []);
        }

        $payload = array_filter([
            'entry_mode' => 'new_person',
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email !== '' ? $email : null,
            'phone' => $phone !== '' ? $phone : null,
            'company_name' => $this->nullableTrim((string) ($row['company_name'] ?? '')),
            'title' => $this->nullableTrim((string) ($row['title'] ?? '')),
            'notes' => $this->nullableTrim((string) ($row['notes'] ?? '')),
            'source_id' => $sourceId,
            'campaign_id' => $campaignId,
            'owner_id' => $ownerId,
            'assigned_to_id' => $assigneeId,
            'budget_min' => $budgetMin,
            'budget_max' => $budgetMax,
        ], static fn (mixed $value): bool => $value !== null);

        if ($customFields !== []) {
            $payload['custom_fields'] = $customFields;
        }

        return $this->result($rowNumber, self::STATUS_CREATED, [], $warnings, null, $payload);
    }

    /**
     * Create the lead for an already-validated row.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createRow(array $payload, User $actor): Lead
    {
        return $this->intake->create($payload, $actor, notifyAssignee: false, scheduleFollowUps: false);
    }

    /**
     * Re-read a stored upload so the queued commit sees the same file the preview validated.
     *
     * @return list<array<string, string>>
     */
    public function readRows(LeadImportBatch $batch): array
    {
        return $this->reader->readPath($this->sourcePath($batch), $this->sourceExtension($batch));
    }

    /**
     * Absolute path of the stored upload for a batch.
     */
    public function sourcePath(LeadImportBatch $batch): string
    {
        return Storage::disk(self::DISK)->path($batch->file_path);
    }

    public function sourceExtension(LeadImportBatch $batch): string
    {
        return strtolower(pathinfo($batch->file_path, PATHINFO_EXTENSION) ?: 'csv');
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function buildCustomFields(array $row, array &$errors): array
    {
        $values = [];

        foreach ($this->customFieldDefinitions() as $key => $definition) {
            $raw = trim((string) ($row[$key] ?? ''));

            if ($raw === '') {
                continue;
            }

            $converted = match ($definition->field_type) {
                CustomFieldType::Date => $this->parseDateCell($raw, $definition, $errors),
                CustomFieldType::Boolean => $this->parseBooleanCell($raw, $definition, $errors),
                CustomFieldType::Number => $this->parseNumberCell($raw, $definition, $errors),
                CustomFieldType::MultiSelect => $this->parseMultiSelectCell($raw, $definition, $errors),
                default => $raw,
            };

            if ($converted !== null) {
                $values[$key] = $converted;
            }
        }

        return $values;
    }

    private function parseDateCell(string $raw, CustomFieldDefinition $definition, array &$errors): ?string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);

        if ($parsed === false || $parsed->format('Y-m-d') !== $raw) {
            $errors[] = "custom_fields.{$definition->key}: The {$definition->name} must be a date in YYYY-MM-DD format.";

            return null;
        }

        return $raw;
    }

    private function parseBooleanCell(string $raw, CustomFieldDefinition $definition, array &$errors): ?bool
    {
        $map = ['true' => true, '1' => true, 'yes' => true, 'y' => true, 'false' => false, '0' => false, 'no' => false, 'n' => false];
        $normalized = strtolower($raw);

        if (! array_key_exists($normalized, $map)) {
            $errors[] = "custom_fields.{$definition->key}: The {$definition->name} must be one of yes/no/true/false.";

            return null;
        }

        return $map[$normalized];
    }

    private function parseNumberCell(string $raw, CustomFieldDefinition $definition, array &$errors): ?string
    {
        $clean = str_replace([',', ' '], '', $raw);

        if (! is_numeric($clean)) {
            $errors[] = "custom_fields.{$definition->key}: The {$definition->name} must be a number.";

            return null;
        }

        return $clean;
    }

    /**
     * CSV cells are labels, so resolve each comma-separated value to its option id.
     *
     * @return list<int>|null
     */
    private function parseMultiSelectCell(string $raw, CustomFieldDefinition $definition, array &$errors): ?array
    {
        $ids = [];

        foreach (array_filter(array_map('trim', explode(',', $raw)), static fn (string $part): bool => $part !== '') as $part) {
            $option = $definition->options->first(
                static fn ($candidate): bool => (string) $candidate->value === $part || (string) $candidate->id === $part,
            );

            if (! $option) {
                $errors[] = "custom_fields.{$definition->key}: \"{$part}\" is not a valid option for {$definition->name}.";

                return null;
            }

            if (! $option->is_active) {
                $errors[] = "custom_fields.{$definition->key}: \"{$part}\" is an inactive option for {$definition->name}.";

                return null;
            }

            $ids[] = (int) $option->id;
        }

        if ($ids === []) {
            return null;
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, int>  $seen
     */
    private function findDuplicate(string $email, string $phone, int $rowNumber, array &$seen): ?string
    {
        $keys = [];

        if ($email !== '') {
            $keys[] = ['email:'.strtolower($email), "email '{$email}'"];
        }

        $digits = preg_replace('/\D+/', '', $phone);
        if (is_string($digits) && strlen($digits) >= 6) {
            $keys[] = ['phone:'.$digits, "phone '{$phone}'"];
        }

        foreach ($keys as [$key, $label]) {
            if (isset($seen[$key])) {
                return "Matches row {$seen[$key]} of this file ({$label}).";
            }
        }

        $matches = $this->duplicates->exactMatches($email, $phone);

        if ($matches !== []) {
            return collect($matches)->pluck('message')->implode(' ');
        }

        foreach ($keys as [$key]) {
            $seen[$key] = $rowNumber;
        }

        return null;
    }

    /**
     * @param  Collection<string, int>  $lookups
     */
    /**
     * @param  Collection<string, int>  $lookups
     * @param  array<string, true>  $ambiguous  keys that exist but match several records
     * @param  string  $unmatchedNote  what happens when no unique match is found
     */
    private function resolveLookup(string $raw, Collection $lookups, string $column, array &$warnings, array $ambiguous = [], string $unmatchedNote = 'left blank'): ?int
    {
        $raw = trim($raw);

        if ($raw === '') {
            return null;
        }

        $key = strtolower($raw);

        if (isset($ambiguous[$key])) {
            $warnings[] = "{$column} '{$raw}' matches more than one user — {$unmatchedNote}. Use their email address instead.";

            return null;
        }

        $id = $lookups->get($key);

        if ($id === null) {
            $warnings[] = "Unknown {$column} '{$raw}' — {$unmatchedNote}.";

            return null;
        }

        return (int) $id;
    }

    private function parseAmount(string $raw, string $column, array &$errors): ?float
    {
        $clean = str_replace([',', ' '], '', trim($raw));

        if ($clean === '') {
            return null;
        }

        if (! is_numeric($clean)) {
            $errors[] = "{$column} must be a number.";

            return null;
        }

        $value = (float) $clean;

        if ($value < 0) {
            $errors[] = "{$column} may not be negative.";

            return null;
        }

        return $value;
    }

    private function nullableTrim(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  list<string>  $errors
     * @param  list<string>  $warnings
     * @param  array<string, mixed>  $payload
     * @return array{row: int, status: string, errors: list<string>, warnings: list<string>, duplicate_reason: ?string, payload: array<string, mixed>}
     */
    private function result(int $row, string $status, array $errors, array $warnings, ?string $duplicateReason, array $payload): array
    {
        return [
            'row' => $row,
            'status' => $status,
            'errors' => $errors,
            'warnings' => $warnings,
            'duplicate_reason' => $duplicateReason,
            'payload' => $payload,
        ];
    }

    /**
     * @return Collection<string, CustomFieldDefinition>
     */
    private function customFieldDefinitions(): Collection
    {
        if ($this->customFieldDefinitions === null) {
            $this->customFieldDefinitions = CustomFieldDefinition::query()
                ->where('entity_type', CrmEntityType::Lead)
                ->where('is_active', true)
                ->with('options')
                ->get()
                ->keyBy('key');
        }

        return $this->customFieldDefinitions;
    }

    /**
     * @return Collection<string, int>
     */
    private function sourceLookups(): Collection
    {
        if ($this->sourceLookups === null) {
            $this->sourceLookups = LeadSource::query()
                ->get(['id', 'name'])
                ->filter(static fn (LeadSource $source): bool => $source->name !== '')
                ->keyBy(static fn (LeadSource $source): string => strtolower((string) $source->name))
                ->map(static fn (LeadSource $source): int => (int) $source->id);
        }

        return $this->sourceLookups;
    }

    /**
     * @return Collection<string, int>
     */
    private function campaignLookups(): Collection
    {
        if ($this->campaignLookups === null) {
            $this->campaignLookups = Campaign::query()
                ->get(['id', 'code', 'name'])
                ->flatMap(static function (Campaign $campaign): array {
                    $keys = [];
                    if ($campaign->code !== null && $campaign->code !== '') {
                        $keys[strtolower((string) $campaign->code)] = (int) $campaign->id;
                    }
                    if ($campaign->name !== null && $campaign->name !== '') {
                        $keys[strtolower((string) $campaign->name)] = (int) $campaign->id;
                    }

                    return $keys;
                });
        }

        return $this->campaignLookups;
    }

    /**
     * @return Collection<string, int>
     */
    /**
     * Active users keyed by email and by name (case-insensitive), so a spreadsheet can
     * name an owner either way. A name shared by several users is deliberately not
     * mapped: guessing would silently assign the wrong person.
     *
     * @return Collection<string, int>
     */
    private function userLookups(): Collection
    {
        if ($this->userLookups === null) {
            $emails = [];
            $names = [];
            $this->ambiguousUserNames = [];

            $users = User::query()
                ->whereNull('deactivated_at')
                ->get(['id', 'email', 'name']);

            foreach ($users as $user) {
                $id = (int) $user->id;
                $email = strtolower(trim((string) $user->email));

                if ($email !== '') {
                    $emails[$email] = $id;
                }

                $name = strtolower(trim((string) $user->name));

                if ($name === '') {
                    continue;
                }

                if (isset($names[$name]) && $names[$name] !== $id) {
                    unset($names[$name]);
                    $this->ambiguousUserNames[$name] = true;
                } elseif (! isset($names[$name]) && ! isset($this->ambiguousUserNames[$name])) {
                    $names[$name] = $id;
                }
            }

            $this->userLookups = new Collection($emails + $names);
        }

        return $this->userLookups;
    }
}
