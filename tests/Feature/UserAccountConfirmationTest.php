<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserAccountConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_edit_form_has_one_accessible_dialog_and_saves_through_the_existing_audited_action(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['username' => 'demo-staff']);
        $data = [
            'name' => 'Updated Staff', 'username' => $staff->username, 'email' => $staff->email,
            'role' => 'staff', 'active' => '1',
        ];
        $this->actingAs($staff)->post('/users/'.$staff->id, $data)->assertForbidden();

        $response = $this->actingAs($admin)->get('/users/edit/'.$staff->id)->assertOk()
            ->assertSee('data-confirm="Save these changes to the user account?"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('aria-labelledby="confirmation-title" aria-describedby="confirmation-message"', false)
            ->assertSee('type="button" data-confirmation-cancel autofocus', false);
        $this->assertSame(1, substr_count($response->getContent(), 'data-confirmation-dialog'));

        $this->post('/users/'.$staff->id, $data)->assertRedirect('/users')->assertSessionHas('status', 'User saved.');
        $this->get('/users')->assertOk()->assertSee('User saved.');
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'name' => 'Updated Staff', 'role' => 'staff']);
        $this->assertDatabaseHas('activity_logs', ['actor_id' => $admin->id, 'action' => 'user_updated', 'subject_id' => $staff->id]);
    }
}
