<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupplierDeliveryScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_supplier_can_be_saved_with_a_missing_or_blank_delivery_schedule(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/catalog/suppliers/edit')->assertOk()
            ->assertSee('Optional — leave blank if there’s no fixed schedule or you don’t know it.');

        foreach ([
            ['name' => 'Missing schedule'],
            ['name' => 'Blank schedule', 'delivery_schedule' => ''],
        ] as $supplier) {
            $this->post('/catalog/suppliers', $supplier + ['active' => '1'])
                ->assertSessionHasNoErrors()->assertRedirect('/catalog/suppliers');
            $this->assertDatabaseHas('suppliers', ['name' => $supplier['name'], 'delivery_schedule' => null]);
        }

        $id = DB::table('suppliers')->where('name', 'Blank schedule')->sole()->id;
        $this->get('/catalog/suppliers/edit/'.$id)->assertOk()
            ->assertSee('name="delivery_schedule" value=""', false)
            ->assertSee('placeholder="Not specified"', false);
        $this->get('/catalog/suppliers')->assertOk()->assertSee('Not specified');
        $this->get('/reports/suppliers')->assertOk()->assertSee('Not specified');
    }

    public function test_a_provided_schedule_is_saved_and_shown_on_supplier_screens(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $supplier = ['name' => 'Scheduled supplier', 'active' => '1'];
        $schedule = 'Tuesdays and Fridays, 9 AM to noon';
        $this->post('/catalog/suppliers', $supplier + ['delivery_schedule' => $schedule])
            ->assertSessionHasNoErrors()->assertRedirect('/catalog/suppliers');
        $this->assertDatabaseHas('suppliers', ['name' => $supplier['name'], 'delivery_schedule' => $schedule]);

        $id = DB::table('suppliers')->where('name', $supplier['name'])->sole()->id;
        $this->post('/catalog/suppliers/'.$id, $supplier)
            ->assertSessionHasNoErrors()->assertRedirect('/catalog/suppliers');
        $this->assertDatabaseHas('suppliers', ['id' => $id, 'delivery_schedule' => $schedule]);
        $this->get('/catalog/suppliers/edit/'.$id)->assertOk()
            ->assertSee('name="delivery_schedule" value="'.$schedule.'"', false);
        $this->get('/catalog/suppliers')->assertOk()->assertSee($schedule);
        $this->get('/reports/suppliers')->assertOk()->assertSee($schedule);
    }
}
