<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PermissionRequestsTest extends TestCase
{
    use RefreshDatabase;

    private const REQUEST_TYPE = 'Create Purchase Orders';

    public function test_staff_can_submit_a_purchase_order_creation_request(): void
    {
        $staff = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->record($other, 'Other staff request details');
        $details = 'I need to prepare draft purchase orders for restocking.';

        $this->actingAs($staff)->get('/permissions')->assertOk()
            ->assertSee('<select name="request_type" required', false)
            ->assertSee('value="'.self::REQUEST_TYPE.'"', false)
            ->assertDontSee('value="Additional system permission"', false)
            ->assertDontSee('name="duration_hours"', false)
            ->assertSee('Explain why you need to create purchase orders.')
            ->assertViewHas('requestTypes', [self::REQUEST_TYPE])
            ->assertDontSee('Other staff request details');
        $this->post('/permissions', ['request_type' => 'Email change', 'details' => $details])
            ->assertSessionHasErrors('request_type');
        $this->post('/permissions', ['request_type' => 'Additional system permission', 'details' => $details])
            ->assertSessionHasErrors('request_type');
        $this->post('/permissions', ['details' => $details])
            ->assertSessionHasErrors('request_type');
        $this->post('/permissions', ['request_type' => self::REQUEST_TYPE, 'details' => ' '])
            ->assertSessionHasErrors('details');
        $this->post('/permissions', [
            'request_type' => self::REQUEST_TYPE, 'details' => $details,
            'permission' => 'admin', 'duration_hours' => 48,
            'status' => 'approved', 'requester_id' => $other->id, 'reviewer_id' => $admin->id,
        ])->assertSessionHasNoErrors()->assertRedirect('/permissions')
            ->assertSessionHas('status', 'Request submitted. Status is Pending.');
        $this->assertDatabaseHas('permission_requests', [
            'requester_id' => $staff->id, 'request_type' => self::REQUEST_TYPE, 'status' => 'pending',
            'permission' => 'create-purchase-orders', 'duration_hours' => null, 'reviewer_id' => null, 'decided_at' => null,
        ]);
        $this->assertDatabaseCount('permission_requests', 2);
        $this->get('/permissions')->assertOk()->assertSee('Request submitted. Status is Pending.')
            ->assertSee($details)->assertDontSee('Other staff request details');

        $this->actingAs($admin)->get('/permissions')->assertOk()
            ->assertSee($details)->assertSee('Other staff request details')
            ->assertSee('data-confirm="Approve this request and grant access to create purchase orders?"', false)
            ->assertSee('data-confirm="Reject this permission request?"', false);
        $this->post('/permissions', ['request_type' => self::REQUEST_TYPE, 'details' => 'Admin submission'])
            ->assertForbidden();

        $id = DB::table('permission_requests')->where('requester_id', $staff->id)->sole()->id;
        $this->post("/permissions/$id/decision", ['status' => 'approved', 'role' => 'admin'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('permission_requests', ['id' => $id, 'status' => 'approved', 'reviewer_id' => $admin->id]);
        $this->assertNotNull(DB::table('permission_requests')->where('id', $id)->value('decided_at'));
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'role' => 'staff']);
    }

    public function test_submissions_are_unavailable_until_request_types_are_configured(): void
    {
        config(['permission_requests.types' => []]);
        $staff = User::factory()->create();
        $this->record($staff, 'Historical request details');
        $this->actingAs($staff)->get('/permissions')->assertOk()
            ->assertSee('Request types have not been configured.')
            ->assertSee('Historical request details')
            ->assertDontSee('value="Legacy free-text type"', false);
        $this->post('/permissions', ['request_type' => 'Legacy free-text type', 'details' => 'New details'])
            ->assertSessionHasErrors('request_type');
        $this->assertDatabaseCount('permission_requests', 1);
    }

    public function test_administrators_can_approve_or_reject_with_reviewer_and_timestamp_kept_in_history(): void
    {
        $staff = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $approved = $this->record($staff, 'First request details');
        $rejected = $this->record($staff, 'Second request details');

        $this->actingAs($admin)->post("/permissions/$approved/decision", ['status' => 'approved'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->post("/permissions/$rejected/decision", ['status' => 'rejected', 'decision_note' => '   '])
            ->assertSessionHasErrors('decision_note');
        $this->assertDatabaseHas('permission_requests', ['id' => $rejected, 'status' => 'pending', 'reviewer_id' => null]);
        $this->post("/permissions/$rejected/decision", ['status' => 'rejected', 'decision_note' => 'More information is needed.'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->post("/permissions/$approved/decision", ['status' => 'rejected', 'decision_note' => 'Second decision'])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('permission_requests', ['id' => $approved, 'reviewer_id' => $admin->id, 'status' => 'approved']);
        $this->assertDatabaseHas('permission_requests', [
            'id' => $rejected, 'reviewer_id' => $admin->id, 'status' => 'rejected', 'decision_note' => 'More information is needed.',
        ]);
        $this->assertSame(2, DB::table('permission_requests')->whereNotNull('decided_at')->count());
        $this->assertDatabaseCount('permission_requests', 2);
        $this->get('/permissions')->assertOk()->assertSee('First request details')->assertSee('Second request details');
        $this->actingAs($staff)->get('/permissions?status=rejected')->assertOk()
            ->assertSee('Second request details')->assertSee('More information is needed.')->assertSee($admin->name)
            ->assertDontSee('First request details');
    }

    public function test_staff_and_requesters_cannot_approve_requests(): void
    {
        $staff = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $own = $this->record($admin, 'Legacy request by administrator');
        $other = $this->record($staff, 'Staff request');

        $this->actingAs($staff)->post("/permissions/$other/decision", ['status' => 'approved'])->assertForbidden();
        $this->post("/permissions/$other/decision", ['status' => 'rejected', 'decision_note' => 'Not allowed'])->assertForbidden();
        $this->actingAs($admin)->post("/permissions/$own/decision", ['status' => 'approved'])->assertForbidden();
        $this->assertSame(2, DB::table('permission_requests')->where('status', 'pending')->count());
        $this->assertSame(0, DB::table('permission_requests')->whereNotNull('reviewer_id')->count());
    }

    public function test_staff_empty_history_and_filtered_results_have_distinct_messages(): void
    {
        $staff = User::factory()->create();
        $this->record(User::factory()->create(), 'Another staff request');
        $this->actingAs($staff)->get('/permissions')->assertOk()
            ->assertSee('You haven’t submitted any requests yet.')->assertDontSee('No matching requests');
        $this->record($staff, 'My request details');
        $this->get('/permissions?status=rejected')->assertOk()
            ->assertSee('No matching requests')->assertDontSee('You haven’t submitted any requests yet.');
        $this->get('/permissions?q=unrelated')->assertOk()
            ->assertSee('No matching requests')->assertDontSee('My request details');
    }

    private function record(User $requester, string $details): int
    {
        return DB::table('permission_requests')->insertGetId([
            'requester_id' => $requester->id, 'request_type' => 'Legacy free-text type',
            'details' => $details, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
