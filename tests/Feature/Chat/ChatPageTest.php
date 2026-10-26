<?php

namespace Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ChatPageTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_page_needs_login_and_the_chat_permission(): void
    {
        $this->get('/chat')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/chat')->assertForbidden();
    }

    public function test_a_chat_user_gets_the_page(): void
    {
        $user = $this->userWithPermissions(['chat.view', 'chat.send']);

        $this->actingAs($user)->get('/chat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('chat/index'));
    }

    public function test_people_search_only_lists_other_chat_users_without_emails(): void
    {
        $me = $this->userWithPermissions(['chat.view', 'chat.send']);
        $me->update(['name' => 'Sara Me']);

        $colleague = $this->userWithPermissions(['chat.view']);
        $colleague->update(['name' => 'Sara Bekele']);

        $noChat = User::factory()->create(['name' => 'Sara Nochat']);

        $rows = $this->actingAs($me)->getJson('/chat/people?q=sara')->assertOk()->json('data');

        $this->assertCount(1, $rows);
        $this->assertSame(['id', 'name'], array_keys($rows[0]));
        $this->assertSame($colleague->id, $rows[0]['id']);
        $this->assertNotContains($noChat->id, array_column($rows, 'id'));
    }

    public function test_short_search_terms_return_nothing_and_users_without_chat_are_refused(): void
    {
        $me = $this->userWithPermissions(['chat.view']);

        $this->actingAs($me)->getJson('/chat/people?q=s')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs(User::factory()->create())->getJson('/chat/people?q=sara')->assertForbidden();
    }
}
