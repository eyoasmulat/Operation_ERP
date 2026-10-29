<?php

namespace Database\Factories;

use App\Models\BusinessDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @extends Factory<BusinessDocument>
 */
class BusinessDocumentFactory extends Factory
{
    protected $model = BusinessDocument::class;

    public function definition(): array
    {
        $path = config('documents.upload.directory').'/'.Str::uuid().'.pdf';
        Storage::disk(config('documents.upload.disk'))->put($path, '%PDF-1.4 test');

        return [
            'document_number' => 'TST-DOC-'.fake()->unique()->numerify('######'),
            'title' => fake()->sentence(3),
            'document_type' => 'other',
            'category' => 'General',
            'status' => 'draft',
            'confidentiality' => 'internal',
            'owner_id' => User::factory(),
            'uploaded_by' => fn (array $attrs) => $attrs['owner_id'],
            'current_version' => 1,
            'path' => $path,
            'original_name' => 'file.pdf',
            'mime_type' => 'application/pdf',
            'size' => 13,
            'checksum' => hash('sha256', '%PDF-1.4 test'),
        ];
    }
}
