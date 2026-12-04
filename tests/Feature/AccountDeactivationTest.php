<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountDeactivationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_deactivate_their_account_without_losing_history_and_an_admin_can_reactivate_it(): void
    {
        config(['session.driver' => 'database']);
        $staff = User::factory()->create(['username' => 'deactivating-staff']);
        $admin = User::factory()->create(['role' => 'admin']);
        $movement = DB::table('inventory_transactions')->insertGetId([
            'type' => 'out', 'reference' => 'PAST-ISSUE', 'actor_id' => $staff->id,
            'posted_on' => '2026-12-03', 'requester' => 'Ward',
        ]);
        $pastActivity = DB::table('activity_logs')->insertGetId([
            'actor_id' => $staff->id, 'action' => 'stock_out', 'subject' => 'inventory_transactions',
            'subject_id' => $movement, 'created_at' => now(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'other-staff-session', 'user_id' => $staff->id, 'payload' => '', 'last_activity' => time(),
        ]);

        $credentials = ['username' => $staff->username, 'password' => 'password'];
        $this->post('/login', $credentials)->assertRedirect('/');
        $this->assertAuthenticatedAs($staff);
        $sessionId = session()->getId();
        $csrfToken = session()->token();
        $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => $staff->id]);
        $this->withCookie(config('session.cookie'), $sessionId);
        $this->get('/account')->assertOk()->assertSee('Deactivate my account')
            ->assertSee('action="'.url('/account/deactivate').'"', false)
            ->assertSee('data-confirm="Deactivate your account and sign out?"', false);

        $this->post('/account/deactivate', ['current_password' => 'password', 'user_id' => $admin->id])
            ->assertRedirect('/login')->assertSessionHas('status', 'Your account has been deactivated.');
        $this->assertGuest();
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertNotSame($csrfToken, session()->token());
        $this->assertDatabaseMissing('sessions', ['user_id' => $staff->id]);
        $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'active' => false]);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'active' => true]);
        $this->assertDatabaseHas('inventory_transactions', ['id' => $movement, 'actor_id' => $staff->id]);
        $this->assertDatabaseHas('activity_logs', ['id' => $pastActivity, 'actor_id' => $staff->id]);
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $staff->id, 'action' => 'account_deactivated', 'subject' => 'users', 'subject_id' => $staff->id,
        ]);
        $this->get('/account')->assertRedirect('/login');
        $this->post('/login', $credentials)->assertSessionHasErrors('username');

        $this->actingAs($admin)->post('/users/'.$staff->id, [
            'name' => $staff->name, 'username' => $staff->username, 'email' => $staff->email,
            'role' => 'staff', 'active' => '1',
        ])->assertRedirect('/users');
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'active' => true]);
    }

    public function test_deactivation_requires_the_current_password(): void
    {
        $staff = User::factory()->create();
        $this->post('/account/deactivate', ['current_password' => 'password'])->assertRedirect('/login');
        $this->actingAs($staff)->from('/account')->post('/account/deactivate', [])
            ->assertRedirect('/account')->assertSessionHasErrors('current_password');
        $this->post('/account/deactivate', ['current_password' => 'incorrect'])
            ->assertSessionHasErrors('current_password');
        $this->assertAuthenticatedAs($staff);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'active' => true]);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'account_deactivated']);
    }

    public function test_only_another_active_administrator_allows_an_administrator_to_deactivate(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'admin', 'active' => false]);
        User::factory()->create();
        $this->actingAs($admin)->get('/account')->assertOk()->assertSee('Deactivate my account');
        $this->from('/account')->post('/account/deactivate', ['current_password' => 'password'])
            ->assertRedirect('/account')->assertSessionHasErrors('current_password');
        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'active' => true]);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'account_deactivated']);

        $remaining = User::factory()->create(['role' => 'admin']);
        $this->post('/account/deactivate', ['current_password' => 'password'])
            ->assertRedirect('/login')->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'active' => false]);
        $this->assertDatabaseHas('users', ['id' => $remaining->id, 'active' => true]);
    }
}
