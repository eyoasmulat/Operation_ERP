<?php

namespace Tests\Feature\Chat;

use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ChatRecordSearchTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function chatUser(): User
    {
        return $this->userWithPermissions(['chat.view', 'chat.send', 'projects.view', 'tasks.view', 'tickets.view']);
    }

    private function restricted(User $owner, string $name): Project
    {
        return Project::factory()->create([
            'name' => $name,
            'organizational_unit_id' => OrganizationalUnit::factory()->create()->id,
            'owner_user_id' => $owner->id,
            'visibility' => Project::VISIBILITY_RESTRICTED,
            'archived_at' => null,
        ]);
    }

    public function test_the_picker_only_offers_records_the_person_can_see(): void
    {
        $alice = $this->chatUser();
        $other = $this->chatUser();
        $mine = $this->restricted($alice, 'Alpha Visible');
        $this->restricted($other, 'Alpha Hidden');

        $titles = collect($this->actingAs($alice)->getJson('/chat/records?type=project&q=alpha')->assertOk()->json('data'))
            ->pluck('title')->all();

        $this->assertSame(['Alpha Visible'], $titles);
        $this->assertSame($mine->id, $this->actingAs($alice)->getJson('/chat/records?type=project&q=alpha')->json('data.0.id'));
    }

    public function test_the_search_can_be_empty_and_still_respects_access(): void
    {
        $alice = $this->chatUser();
        $other = $this->chatUser();
        $this->restricted($other, 'Not For Alice');

        $this->actingAs($alice)->getJson('/chat/records?type=project')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_unknown_types_are_rejected(): void
    {
        $alice = $this->chatUser();

        $this->actingAs($alice)->getJson('/chat/records?type=user&q=a')->assertUnprocessable();
        $this->actingAs($alice)->getJson('/chat/records')->assertUnprocessable();
    }

    public function test_people_without_chat_and_guests_are_refused(): void
    {
        $noChat = $this->userWithPermissions(['projects.view']);

        $this->actingAs($noChat)->getJson('/chat/records?type=project')->assertForbidden();
        auth()->logout();
        $this->getJson('/chat/records?type=project')->assertUnauthorized();
    }
}
