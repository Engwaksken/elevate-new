<?php

namespace Tests\Feature;

use App\Models\AdministrationEntry;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\AssetStocktake;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Office administration registers, stock movements and asset verification. */
class AdministrationAndStockTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;
    private User $stores;
    private User $storesTwo;
    private User $asha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 10:00:00');
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
        Storage::fake('local');
        Role::where('slug', 'asset-stores-officer')->sole()->permissions()->syncWithoutDetaching(Permission::whereIn('slug', ['assets.view', 'assets.manage'])->pluck('id'));
        $this->lead = $this->staff('Lead Operations', 'operations-lead');
        $this->stores = $this->staff('Sam Stores', 'asset-stores-officer');
        $this->storesTwo = $this->staff('Tess Stores', 'asset-stores-officer');
        $this->asha = $this->staff('Asha Staff');
    }

    private function staff(string $name, ?string $role = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->sole());
        }

        return $user;
    }

    private function entry(string $register, array $over = []): AdministrationEntry
    {
        return AdministrationEntry::create($over + ['register' => $register, 'title' => 'Entry', 'status' => config("administration.registers.{$register}.statuses")[0]]);
    }

    private function item(array $over = []): StockItem
    {
        $this->actingAs($this->stores)->post(route('admin.stock.store'), $over + ['name' => 'A4 paper', 'category' => 'Stationery', 'unit' => 'reams', 'reorder_level' => 5, 'opening' => 20])->assertSessionHasNoErrors();

        return StockItem::latest('id')->first();
    }

    private function move(StockItem $item, array $data)
    {
        return $this->post(route('admin.stock.move', $item), $data + ['moved_on' => today()->toDateString()]);
    }

    public function test_every_register_is_complete_opens_saves_exports_and_is_on_the_menu(): void
    {
        $listed = collect(config('administration.sections'))->flatMap(fn ($s) => array_column($s[2], 1))->filter()->unique();
        $this->assertEqualsCanonicalizing(array_keys(config('administration.registers')), $listed->values()->all());

        $this->actingAs($this->lead);
        foreach (config('administration.registers') as $key => $d) {
            foreach ($d['steps'] ?? [] as $from => [, $to, $stamp]) {
                $this->assertContains($from, $d['statuses'], $key);
                $this->assertContains($to, $d['statuses'], $key);
                $this->assertTrue($stamp === null || $stamp === '@date' || isset($d['fields'][$stamp]), $key);
            }
            $this->assertSame([], array_diff($d['done'], $d['statuses']), $key);
            $this->get(route('admin.administration.registers.index', $key))->assertOk()->assertSee($d['new']);
            $data = collect($d['fields'])->map(fn ($f) => match ($f[1]) {
                'number' => '12.5', 'date' => '2026-12-10', 'datetime' => '2026-12-10T09:30', 'time' => '09:30', 'select' => $f[2][0], default => "About {$key}",
            })->all();
            $this->post(route('admin.administration.registers.store', $key), ['title' => "Title {$key}", 'status' => $d['statuses'][0], 'category' => $d['categories'][1][0] ?? null, 'entry_date' => '2026-12-10', 'due_date' => '2026-12-20', 'amount' => 5000, 'data' => $data,
                'responsible_user_id' => $this->asha->id, 'file' => [UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf'), UploadedFile::fake()->create('second.pdf', 5, 'application/pdf')]])->assertSessionHasNoErrors()->assertRedirect();
            $entry = AdministrationEntry::where('register', $key)->sole();
            $this->assertEquals($data, $entry->data, $key);
            $this->get(route('admin.administration.registers.show', $entry))->assertOk()->assertSee("Title {$key}")->assertSee('proof.pdf');
            $this->get(route('admin.administration.registers.file', $entry))->assertOk();
            $this->get(route('admin.administration.registers.file', [$entry, 'more' => $entry->furtherFiles()->sole()->id]))->assertOk();
            $this->get(route('admin.administration.registers.index', [$key, 'search' => 'title', 'status' => 'attention']))->assertOk();
            $this->get(route('admin.administration.registers.index', [$key, 'export' => 'csv']))->assertOk();
        }
        $page = $this->get(route('admin.administration.dashboard'))->assertOk();
        foreach (config('administration.sections') as [$label, , $items]) {
            $page->assertSee($label);
            foreach ($items as $name => $item) {
                if (! isset($item[4])) {
                    $page->assertSee($name);
                }
            }
        }
        $this->get(route('admin.administration.reports'))->assertOk()->assertSee('Utility bills and payments');
    }

    public function test_only_administration_people_open_the_registers_and_incidents_need_manage(): void
    {
        $viewer = $this->staff('Vera Viewer');
        $role = Role::create(['slug' => 'front-desk', 'name' => 'Front desk']);
        $role->permissions()->attach(Permission::where('slug', 'administration.view')->sole());
        $viewer->roles()->attach($role);
        $incident = $this->entry('security_incidents', ['title' => 'Laptop stolen']);
        $visitor = $this->entry('visitors');

        $this->actingAs($this->asha)->get(route('admin.administration.registers.index', 'visitors'))->assertForbidden();
        $this->get(route('admin.administration.registers.show', $visitor))->assertForbidden();
        $this->get(route('admin.administration.reports'))->assertForbidden();
        $this->get(route('admin.administration.maintenance'))->assertForbidden();
        $this->get(route('admin.stock.index'))->assertForbidden();

        $this->actingAs($viewer)->get(route('admin.administration.registers.index', 'visitors'))->assertOk()->assertDontSee('Sign in a visitor');
        $this->post(route('admin.administration.registers.store', 'visitors'), ['title' => 'X'])->assertForbidden();
        $this->post(route('admin.administration.registers.step', $visitor), ['from' => 'Signed in'])->assertForbidden();
        $this->delete(route('admin.administration.registers.destroy', $visitor))->assertForbidden();
        $this->get(route('admin.administration.registers.show', $incident))->assertForbidden();
        $this->get(route('admin.administration.registers.index', 'security_incidents'))->assertForbidden();
        $this->get(route('admin.administration.reports'))->assertOk()->assertDontSee('Security incidents');
        $this->get(route('admin.administration.registers.index', 'nonsense'))->assertNotFound();
    }

    public function test_quick_steps_stamp_the_time_need_an_amount_and_schedule_the_next_one_once(): void
    {
        $this->actingAs($this->lead);
        $visitor = $this->entry('visitors', ['data' => ['badge' => '7']]);
        $this->post(route('admin.administration.registers.step', $visitor), ['from' => 'Signed in']);
        $this->assertSame(['Signed out', ['badge' => '7', 'time_out' => '10:00']], [$visitor->refresh()->status, $visitor->data]);
        $this->post(route('admin.administration.registers.step', $visitor), ['from' => 'Signed in'])->assertStatus(409);

        $bill = $this->entry('utility_bills', ['due_date' => '2026-12-31', 'repeat_months' => 1]);
        $this->post(route('admin.administration.registers.step', $bill), ['from' => 'To pay'])->assertSessionHas('error');
        $this->assertSame('To pay', $bill->refresh()->status);
        $bill->update(['amount' => 90000]);
        $this->post(route('admin.administration.registers.step', $bill), ['from' => 'To pay'])->assertSessionHas('success');
        $next = AdministrationEntry::where('register', 'utility_bills')->whereKeyNot($bill->id)->sole();
        $this->assertSame(['To pay', '2027-01-31', null, 1], [$next->status, $next->due_date->toDateString(), $next->amount, $next->repeat_months]);
        $this->assertSame('2026-12-16', $bill->refresh()->data['paid_on']);

        // Opened again and closed again: no second copy.
        $bill->update(['status' => 'To pay']);
        $this->post(route('admin.administration.registers.step', $bill), ['from' => 'To pay']);
        $this->assertSame(2, AdministrationEntry::where('register', 'utility_bills')->count());

        $this->post(route('admin.administration.registers.store', 'utility_bills'), ['title' => 'Bill', 'category' => 'Water', 'status' => 'Paid'])->assertSessionHasErrors('amount');
        $this->post(route('admin.administration.registers.store', 'preventive_maintenance'), ['title' => 'Generator', 'category' => 'Generator', 'status' => 'Scheduled', 'repeat_months' => 3])->assertSessionHasErrors('due_date');
    }

    public function test_the_responsible_person_or_the_lead_is_reminded_once(): void
    {
        $officer = $this->staff('Olive Officer', 'operations-officer');
        $this->entry('service_providers', ['title' => 'Guard contract', 'due_date' => '2026-12-28', 'responsible_user_id' => $officer->id]);
        $this->entry('buildings', ['title' => 'Gulu lease', 'due_date' => '2026-12-20', 'responsible_user_id' => $this->asha->id]); // cannot open it
        $this->entry('buildings', ['title' => 'Far away', 'due_date' => '2027-05-01']);
        $this->entry('buildings', ['title' => 'Closed office', 'due_date' => '2026-12-20', 'status' => 'Closed']);
        $this->artisan('operations:send-reminders')->assertSuccessful();
        $this->artisan('operations:send-reminders')->assertSuccessful();
        $sent = UserNotification::where('type', 'administration_due')->get();
        $this->assertEqualsCanonicalizing([$officer->id, $this->lead->id], $sent->pluck('user_id')->all());
        $this->assertStringContainsString('Guard contract', $sent->firstWhere('user_id', $officer->id)->title);
    }

    public function test_maintenance_history_adds_up_every_source(): void
    {
        $asset = Asset::create(['asset_code' => 'A-1', 'description' => 'Laptop']);
        AssetMaintenance::create(['asset_id' => $asset->id, 'reported_date' => '2026-11-01', 'completed_date' => '2026-11-03', 'status' => 'completed', 'cost' => 40000, 'currency' => 'UGX', 'resolution' => 'New battery']);
        $this->entry('building_repairs', ['title' => 'Roof leak', 'status' => 'Completed', 'entry_date' => '2026-12-01', 'amount' => 60000]);
        $this->entry('building_repairs', ['title' => 'Not finished', 'amount' => 999999]);
        $this->entry('preventive_maintenance', ['title' => 'Old service', 'status' => 'Done', 'entry_date' => '2025-12-01', 'amount' => 70000]);
        $this->actingAs($this->lead)->get(route('admin.administration.maintenance'))->assertOk()->assertSee('New battery')->assertSee('Roof leak')->assertSee('UGX 100,000.00')->assertDontSee('Not finished')->assertDontSee('Old service');
        $this->get(route('admin.administration.maintenance', ['view' => 'spending', 'source' => 'Building repairs']))->assertOk()->assertSee('December')->assertDontSee('November');
        $this->get(route('admin.administration.maintenance', ['export' => 'csv']))->assertOk();
    }

    public function test_stock_is_received_issued_transferred_counted_and_reversed(): void
    {
        $gulu = Branch::create(['name' => 'Gulu', 'code' => 'GL', 'is_active' => true]);
        $item = $this->item();
        $this->assertSame('STK-0001', $item->code);
        $this->assertSame(20.0, $item->total());

        $this->move($item, ['type' => 'issued', 'quantity' => 21, 'issued_to_user_id' => $this->asha->id])->assertSessionHasErrors('quantity');
        $this->move($item, ['type' => 'issued', 'quantity' => 2])->assertSessionHasErrors('issued_to_user_id');
        $this->move($item, ['type' => 'issued', 'quantity' => -2, 'issued_to_user_id' => $this->asha->id])->assertSessionHasErrors('quantity');
        $this->move($item, ['type' => 'transfer', 'quantity' => 8, 'to_branch_id' => $gulu->id])->assertSessionHasNoErrors();
        $this->assertSame([12.0, 8.0, 20.0], [$item->balanceAt(null), $item->balanceAt($gulu->id), $item->total()]);
        // Gulu holds 8, whatever the other stores hold.
        $this->move($item, ['type' => 'issued', 'quantity' => 9, 'branch_id' => $gulu->id, 'issued_to_user_id' => $this->asha->id])->assertSessionHasErrors('quantity');
        $this->move($item, ['type' => 'transfer', 'quantity' => 1])->assertSessionHasErrors('to_branch_id');

        $this->move($item, ['type' => 'counted', 'quantity' => 10])->assertSessionHasErrors('note');
        $this->move($item, ['type' => 'counted', 'quantity' => 10, 'note' => 'Two wet'])->assertSessionHasNoErrors();
        $this->assertSame(10.0, $item->balanceAt(null));

        $this->move($item, ['type' => 'received', 'quantity' => 5, 'unit_cost' => 18000]);
        $received = StockMovement::where('type', 'received')->sole();
        $this->post(route('admin.stock.reverse', $received), ['note' => 'Wrong item'])->assertSessionHasNoErrors();
        $this->post(route('admin.stock.reverse', $received), ['note' => 'Again'])->assertStatus(422);
        $this->assertSame(10.0, $item->balanceAt(null));
        $this->post(route('admin.stock.reverse', StockMovement::where('type', 'transfer')->first()), ['note' => 'No'])->assertStatus(422);

        $this->get(route('admin.stock.show', $item))->assertOk()->assertSee('Two wet')->assertSee('Gulu')->assertSee('Reversed');
        $this->get(route('admin.stock.index', ['branch' => $gulu->id]))->assertOk()->assertSee('In this store');
        $this->get(route('admin.stock.index', ['export' => 'csv', 'branch' => 'main']))->assertOk();
        $this->get(route('admin.stock.movements', ['type' => 'transfer', 'search' => 'paper']))->assertOk()->assertSee('A4 paper');
        $this->get(route('admin.stock.movements', ['export' => 'csv']))->assertOk();
    }

    public function test_low_stock_is_reported_once_and_a_held_item_is_not_retired(): void
    {
        $item = $this->item();
        $issue = fn ($n) => $this->move($item, ['type' => 'issued', 'quantity' => $n, 'issued_to_user_id' => $this->asha->id])->assertSessionHasNoErrors();
        $issue(14);
        $this->assertSame(0, UserNotification::where('type', 'stock_low')->count());
        $issue(1);
        $issue(1);
        $this->assertSame(1, UserNotification::where('type', 'stock_low')->where('user_id', $this->lead->id)->count());
        $this->get(route('admin.stock.index', ['level' => 'low']))->assertOk()->assertSee('A4 paper');
        $save = ['name' => 'A4 paper', 'category' => 'Stationery', 'unit' => 'reams', 'is_active' => 0];
        $this->put(route('admin.stock.update', $item), $save)->assertSessionHasErrors('is_active');
        $this->actingAs($this->lead)->get(route('admin.stock.show', $item))->assertOk();
        $this->actingAs($this->asha);
        $this->move($item, ['type' => 'received', 'quantity' => 1])->assertForbidden();
    }

    public function test_an_asset_check_changes_the_register_only_when_somebody_else_approves(): void
    {
        $laptop = Asset::create(['asset_code' => 'A-1', 'description' => 'Laptop', 'location' => 'Head office', 'condition' => 'good', 'status' => 'assigned']);
        $chair = Asset::create(['asset_code' => 'A-2', 'description' => 'Chair', 'location' => 'Head office', 'condition' => 'good']);
        $found = Asset::create(['asset_code' => 'A-3', 'description' => 'Camera', 'location' => 'Head office', 'status' => 'lost']);
        Asset::create(['asset_code' => 'A-4', 'description' => 'Sold', 'location' => 'Head office', 'status' => 'disposed']);
        Asset::create(['asset_code' => 'A-5', 'description' => 'Elsewhere', 'location' => 'Gulu']);

        $this->actingAs($this->stores)->post(route('admin.assets.verification.store'), ['name' => 'Year end', 'stocktake_date' => '2026-12-16', 'location' => 'Head office', 'conducted_by' => $this->asha->id])->assertSessionHasNoErrors();
        $check = AssetStocktake::sole();
        $this->assertSame(3, $check->items()->count());
        $this->assertSame(1, UserNotification::where('type', 'asset_verification')->where('user_id', $this->asha->id)->count());

        // The checker has no asset permission, only this check.
        $this->actingAs($this->asha)->get(route('admin.assets.verification.show', $check))->assertOk()->assertSee('Save this page');
        $this->get(route('admin.assets.index'))->assertForbidden();
        $row = fn (Asset $a) => $check->items()->where('asset_id', $a->id)->value('id');
        $this->post(route('admin.assets.verification.record', $check), ['items' => [$row($laptop) => ['result' => 'found', 'condition' => 'poor', 'location' => 'Room 4'], $row($chair) => ['result' => 'missing'], $row($found) => ['result' => '']]])->assertSessionHas('success');
        $this->post(route('admin.assets.verification.submit', $check))->assertSessionHas('error');
        $this->post(route('admin.assets.verification.record', $check), ['items' => [$row($found) => ['result' => 'found', 'condition' => 'good', 'location' => 'Head office']]]);
        $this->post(route('admin.assets.verification.submit', $check))->assertSessionHas('success');
        $this->assertSame('good', $laptop->refresh()->condition);
        $this->post(route('admin.assets.verification.decide', $check), ['decision' => 'approve'])->assertForbidden();
        $this->post(route('admin.assets.verification.record', $check), ['items' => [$row($chair) => ['result' => 'found']]])->assertForbidden();

        $this->actingAs($this->storesTwo)->post(route('admin.assets.verification.decide', $check), ['decision' => 'return'])->assertSessionHasErrors('reason');
        $this->post(route('admin.assets.verification.decide', $check), ['decision' => 'return', 'reason' => 'Look in the store'])->assertSessionHas('success');
        // Tess now records a row, so Tess may no longer approve.
        $this->post(route('admin.assets.verification.record', $check), ['items' => [$row($chair) => ['result' => 'missing', 'note' => 'Searched the store']]]);
        $this->post(route('admin.assets.verification.submit', $check));
        $this->post(route('admin.assets.verification.decide', $check), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->stores)->get(route('admin.assets.verification.show', [$check, 'result' => 'changed']))->assertOk()->assertSee('A-1')->assertSee('Was Head office')->assertDontSee('A-3');
        $this->post(route('admin.assets.verification.decide', $check), ['decision' => 'approve'])->assertSessionHas('success');

        $this->assertSame(['assigned', 'poor', 'Room 4'], [$laptop->refresh()->status, $laptop->condition, $laptop->location]);
        $this->assertSame('lost', $chair->refresh()->status);
        $this->assertSame('available', $found->refresh()->status);
        $this->post(route('admin.assets.verification.decide', $check), ['decision' => 'approve'])->assertForbidden();
        $this->get(route('admin.assets.verification.show', [$check, 'export' => 'csv']))->assertOk();
        $this->get(route('admin.assets.verification.index'))->assertOk()->assertSee('3 of 3');
    }
}
