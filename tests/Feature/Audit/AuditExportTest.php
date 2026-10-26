<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AuditExportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_export_needs_its_own_permission(): void
    {
        $viewer = $this->userWithPermissions(['audit_logs.view', 'audit_logs.view_sensitive']);

        $this->actingAs($viewer)->get(route('audit.export'))->assertForbidden();
    }

    public function test_export_streams_filtered_csv_with_a_verifiable_footer_and_no_values(): void
    {
        $exporter = $this->userWithPermissions(['audit_logs.view', 'audit_logs.export']);
        activity('task')->event('task.status_changed')->causedBy($exporter)->log('=HYPERLINK("http://evil")');
        activity('task')->event('task.status_changed')->causedBy($exporter)
            ->tap(fn ($a) => $a->attribute_changes = collect(['old' => ['title' => 'SECRET-OLD'], 'attributes' => ['title' => 'SECRET-NEW']]))->log('changed');

        $content = $this->actingAs($exporter)->get(route('audit.export', ['module' => 'task']))->assertOk()->streamedContent();

        $this->assertStringContainsString('id,created_at_utc,actor', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content, 'Formula-looking cells must be neutralised.');
        $this->assertStringContainsString('title', $content);
        $this->assertStringNotContainsString('SECRET-OLD', $content);
        $this->assertStringNotContainsString('SECRET-NEW', $content);

        [$body, $footer] = explode('# generated_by:', $content, 2);
        $this->assertStringContainsString('# row_count: 2', '# generated_by:'.$footer);
        preg_match('/# sha256_of_content_above: ([0-9a-f]{64})/', $footer, $match);
        $this->assertSame(hash('sha256', $body), $match[1]);

        $this->assertTrue(AuditLog::query()->where('event', 'audit.exported')->where('causer_id', $exporter->id)->exists());
    }

    public function test_export_refuses_more_than_the_configured_cap(): void
    {
        config(['audit.export.max_rows' => 1]);
        $exporter = $this->userWithPermissions(['audit_logs.view', 'audit_logs.export']);
        activity('task')->event('task.status_changed')->log('a');
        activity('task')->event('task.status_changed')->log('b');

        $this->actingAs($exporter)->from(route('audit.index'))->get(route('audit.export', ['module' => 'task']))
            ->assertSessionHasErrors('export');

        $this->assertFalse(AuditLog::query()->where('event', 'audit.exported')->exists());
    }

    public function test_export_never_includes_entries_the_viewer_may_not_see(): void
    {
        $exporter = $this->userWithPermissions(['audit_logs.view', 'audit_logs.export']);
        activity('role')->event('role.created')->log('security entry');

        $content = $this->actingAs($exporter)->get(route('audit.export'))->streamedContent();

        $this->assertStringNotContainsString('security entry', $content);
    }
}
