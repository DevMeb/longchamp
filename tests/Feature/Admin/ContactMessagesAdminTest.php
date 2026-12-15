<?php

namespace Tests\Feature\Admin;

use App\Contact\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ContactMessagesAdminTest extends TestCase
{
    use RefreshDatabase;

    private function message(string $name, string $date): ContactMessage
    {
        $m = ContactMessage::create(['name' => $name, 'email' => 'x@example.com', 'message' => "Message de $name"]);
        $m->forceFill(['created_at' => $date])->save();

        return $m;
    }

    public function test_index_lists_latest_first(): void
    {
        $this->message('Ancien', '2026-01-01 10:00:00');
        $this->message('Récent', '2026-06-01 10:00:00');

        $this->actingAs(User::factory()->create())
            ->get(route('admin.messages.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Messages/Index')
                ->where('messages.data.0.name', 'Récent')
                ->where('messages.data.1.name', 'Ancien'));
    }

    public function test_show_and_destroy(): void
    {
        $m = $this->message('Jeanne', '2026-06-01 10:00:00');
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.messages.show', $m))
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Messages/Show')->where('message.message', 'Message de Jeanne'));

        $this->actingAs($user)->delete(route('admin.messages.destroy', $m))
            ->assertRedirect(route('admin.messages.index'));
        $this->assertModelMissing($m);
    }

    public function test_admin_root_redirects_to_messages(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertRedirect(route('admin.messages.index'));
    }
}
