<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseOrderAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_approval_allows_only_the_requester_to_create_purchase_order_drafts_without_expiry(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 09:10:00', 'UTC'));
        $staff = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $id = $this->submit($staff);
        $draft = $this->draft();

        $this->get('/orders/create')->assertForbidden();
        $this->post('/orders', $draft)->assertForbidden();
        $this->get('/permissions')->assertDontSee('href="'.url('/orders/create').'"', false);
        $this->approve($admin, $id);
        $this->assertDatabaseHas('permission_grants', [
            'request_id' => $id, 'user_id' => $staff->id, 'permission' => 'create-purchase-orders',
            'approved_by' => $admin->id, 'approved_at' => '2026-12-02 09:10:00',
            'expires_at' => null, 'duration_hours' => null, 'decision_note' => 'Draft preparation approved.',
        ]);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'role' => 'staff']);

        $this->travel(60)->days();
        $this->actingAs($staff)->get('/permissions')->assertOk()->assertSee('Access active')
            ->assertSee('href="'.url('/orders/create').'"', false);
        $this->get('/orders/create')->assertOk();
        $this->post('/orders', $draft + ['status' => 'ordered'])->assertSessionHasNoErrors()->assertRedirect('/orders/create');
        $order = DB::table('purchase_orders')->sole();
        $this->assertEquals($staff->id, $order->actor_id);
        $this->assertSame('draft', $order->status);
        $this->get('/orders/create')->assertOk()->assertSee($order->reference);
        $this->assertDatabaseCount('inventory_transactions', 0);
        $this->assertDatabaseCount('stock_batches', 0);

        $this->get('/orders')->assertForbidden();
        $this->get("/orders/$order->id")->assertForbidden();
        $this->post("/orders/$order->id/status", ['status' => 'ordered'])->assertForbidden();
        $this->get("/orders/$order->id/receive")->assertForbidden();
        $this->post("/orders/$order->id/receive", [])->assertForbidden();
        $this->get('/users')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/orders/create')->assertForbidden();
        $this->post('/orders', $draft)->assertForbidden();
        $this->actingAs($admin)->get("/orders/$order->id")->assertOk()->assertSee($order->reference);
    }

    public function test_rejection_grants_no_purchase_order_access(): void
    {
        $staff = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $id = $this->submit($staff);

        $this->actingAs($admin)->post("/permissions/$id/decision", [
            'status' => 'rejected', 'decision_note' => 'Purchase orders are handled by another team.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('permission_grants', 0);
        $this->assertDatabaseHas('permission_requests', ['id' => $id, 'status' => 'rejected', 'reviewer_id' => $admin->id]);
        $this->actingAs($staff)->get('/orders/create')->assertForbidden();
        $this->post('/orders', $this->draft())->assertForbidden();
    }

    public function test_revocation_removes_access_and_preserves_the_request_grant_and_drafts(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 09:10:00', 'UTC'));
        $staff = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Original Approver']);
        $revoker = User::factory()->create(['role' => 'admin', 'name' => 'Revoking Admin']);
        $id = $this->submit($staff);
        $this->approve($admin, $id);
        $originalRequest = DB::table('permission_requests')->find($id);
        $draft = $this->draft();
        $this->actingAs($staff)->post('/orders', $draft)->assertRedirect('/orders/create');
        $this->post("/permissions/$id/revoke", ['reason' => 'Work completed.'])->assertForbidden();

        $this->travel(1)->hour();
        $this->actingAs($revoker)->get('/permissions')->assertOk()->assertSee('Revoke access')
            ->assertSee("data-confirm=\"Revoke this user's access to create purchase orders?\"", false);
        $this->post("/permissions/$id/revoke", ['reason' => ' '])->assertSessionHasErrors('reason');
        $this->post("/permissions/$id/revoke", ['reason' => 'Work completed.'])->assertSessionHasNoErrors();
        $this->post("/permissions/$id/revoke", ['reason' => 'Second reason.'])->assertSessionHasErrors('reason');
        $this->get('/permissions')->assertOk()->assertDontSee('Revoke access');
        $this->assertEquals($originalRequest, DB::table('permission_requests')->find($id));
        $this->assertDatabaseHas('permission_grants', [
            'request_id' => $id, 'approved_by' => $admin->id, 'revoked_by' => $revoker->id,
            'revoked_at' => '2026-12-02 10:10:00', 'revocation_reason' => 'Work completed.', 'expires_at' => null,
        ]);
        $audit = DB::table('activity_logs')->where('action', 'permission_grant_revoked')->sole();
        $this->assertEquals($revoker->id, $audit->actor_id);
        $this->assertEquals($id, $audit->subject_id);
        $this->assertSame('Work completed.', json_decode($audit->details, true, flags: JSON_THROW_ON_ERROR)['reason']);

        $this->actingAs($staff)->get('/orders/create')->assertForbidden();
        $this->post('/orders', $draft)->assertForbidden();
        $this->get('/permissions')->assertOk()->assertSee('Approved')->assertSee('Revoked')->assertSee('Original Approver')
            ->assertSee('Draft preparation approved.')->assertSee('Revoking Admin')->assertSee('Work completed.')
            ->assertDontSee('href="'.url('/orders/create').'"', false);
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'role' => 'staff']);
    }

    public function test_a_second_approval_can_restore_access_after_the_first_grant_is_revoked(): void
    {
        $staff = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $first = $this->submit($staff);
        $second = $this->submit($staff);
        $this->approve($admin, $first);
        $this->post("/permissions/$second/decision", ['status' => 'approved'])->assertSessionHasErrors('status');
        $this->assertDatabaseCount('permission_grants', 1);
        $this->post("/permissions/$first/revoke", ['reason' => 'Close the first grant.'])->assertSessionHasNoErrors();
        $this->approve($admin, $second);
        $this->assertDatabaseCount('permission_grants', 2);
        $this->actingAs($staff)->get('/orders/create')->assertOk();
    }

    private function submit(User $staff): int
    {
        $this->actingAs($staff)->post('/permissions', [
            'request_type' => 'Create Purchase Orders', 'details' => 'Prepare restocking drafts.',
        ])->assertSessionHasNoErrors()->assertRedirect('/permissions');

        return DB::table('permission_requests')->where('requester_id', $staff->id)->max('id');
    }

    private function approve(User $admin, int $id): void
    {
        $this->actingAs($admin)->post("/permissions/$id/decision", [
            'status' => 'approved', 'decision_note' => 'Draft preparation approved.',
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function draft(): array
    {
        $supplier = DB::table('suppliers')->insertGetId(['name' => 'Order Test Supplier']);
        $category = DB::table('categories')->insertGetId(['name' => 'Order Test Category', 'category_code' => 'OT']);
        $item = DB::table('items')->insertGetId([
            'code' => 'ORDER-TEST', 'name' => 'Order Test Item', 'category_id' => $category, 'unit' => 'piece',
            'expiry_tracked' => false,
        ]);

        return ['supplier_id' => $supplier, 'lines' => [['item_id' => $item, 'quantity' => 2]]];
    }
}
