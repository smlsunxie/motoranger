<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\RepairOrderStatus;
use App\Enums\UserRole;
use App\Filament\Resources\RepairOrders\Pages\ListRepairOrders;
use App\Filament\Resources\RepairOrders\Pages\ViewRepairOrder;
use App\Filament\Resources\Vehicles\Pages\VehicleProfile;
use App\Models\Payment;
use App\Models\RepairOrder;
use App\Models\User;
use App\Models\Vehicle;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MarkPaidTest extends TestCase
{
    use RefreshDatabase;

    protected Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->vehicle = Vehicle::create(['plate_no' => 'PAY-001']);
    }

    public function test_view_page_marks_remaining_balance_as_paid(): void
    {
        $order = RepairOrder::create(['vehicle_id' => $this->vehicle->id, 'date' => today()]);
        $order->items()->create(['name' => '機油', 'qty' => 1, 'price' => 300]);
        $order->payments()->create(['amount' => 100, 'paid_at' => today()]);

        Livewire::test(ViewRepairOrder::class, ['record' => $order->id])
            ->assertActionVisible('markPaid')
            ->callAction('markPaid', data: ['method' => 'transfer'])
            ->assertHasNoActionErrors();

        $payment = $order->payments()->latest('id')->first();
        $this->assertSame(200, (int) $payment->amount);
        $this->assertSame(PaymentMethod::Transfer, $payment->method);
        $this->assertSame(0, $order->refresh()->balance);

        // 收清後不再顯示按鈕,也不會重複收款
        Livewire::test(ViewRepairOrder::class, ['record' => $order->id])
            ->assertActionHidden('markPaid');
        $this->assertNull($order->collectBalance());
        $this->assertSame(2, $order->payments()->count());
    }

    public function test_create_modal_can_create_as_paid(): void
    {
        $data = [
            'status' => 'quote',
            'date' => today()->toDateString(),
            'items' => [['type' => 'labor', 'name' => '檢查', 'qty' => 2, 'price' => 150]],
        ];

        // 「建立並已收款」按鈕會帶 paid 參數送出彈窗
        Livewire::test(VehicleProfile::class, ['record' => $this->vehicle->id])
            ->mountAction('createOrder')
            ->assertMountedActionModalSee('建立並已收款')
            ->setActionData($data)
            ->call('callMountedAction', ['paid' => true])
            ->assertHasNoActionErrors();

        $order = RepairOrder::sole();
        $this->assertSame(300, (int) $order->paid_amount);
        $this->assertSame(RepairOrderStatus::Completed, $order->status);
        $this->assertSame(PaymentMethod::Cash, $order->payments()->sole()->method);

        // 一般「建立」不會登記收款
        Livewire::test(VehicleProfile::class, ['record' => $this->vehicle->id])
            ->callAction('createOrder', data: $data)
            ->assertHasNoActionErrors();

        $this->assertSame(0, (int) RepairOrder::latest('id')->first()->paid_amount);
        $this->assertSame(RepairOrderStatus::Quote, RepairOrder::latest('id')->first()->status);
    }

    protected function unpaidOrder(int $price, string $status = 'completed'): RepairOrder
    {
        $order = RepairOrder::create(['vehicle_id' => $this->vehicle->id, 'date' => today(), 'status' => $status]);
        $order->items()->create(['name' => '工資', 'type' => 'labor', 'qty' => 1, 'price' => $price]);

        return $order->refresh();
    }

    public function test_list_row_action_marks_paid(): void
    {
        $order = $this->unpaidOrder(300);
        $other = $this->unpaidOrder(500);

        Livewire::test(ListRepairOrders::class)
            ->callAction(TestAction::make('markPaid')->table($order), data: ['method' => 'cash'])
            ->assertHasNoActionErrors()
            ->assertActionHidden(TestAction::make('markPaid')->table($order))
            ->assertActionVisible(TestAction::make('markPaid')->table($other));

        $this->assertSame(0, $order->refresh()->balance);
        $this->assertSame(500, $other->refresh()->balance);
    }

    public function test_list_bulk_action_marks_only_collectable_selected_orders(): void
    {
        $a = $this->unpaidOrder(300);
        $b = $this->unpaidOrder(500);
        $paid = $this->unpaidOrder(200);
        $paid->collectBalance();
        $cancelled = $this->unpaidOrder(400, 'cancelled');
        $unselected = $this->unpaidOrder(700);

        Livewire::test(ListRepairOrders::class)
            ->selectTableRecords([$a, $b, $paid, $cancelled])
            ->mountAction(TestAction::make('markPaidBulk')->table()->bulk())
            ->assertMountedActionModalSee('將 2 筆未收維修單,共 $ 800')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(0, $a->refresh()->balance);
        $this->assertSame(0, $b->refresh()->balance);
        $this->assertSame(1, $paid->payments()->count());
        $this->assertSame(0, $cancelled->payments()->count());
        $this->assertSame(700, $unselected->refresh()->balance);
    }

    public function test_list_bulk_action_refuses_more_than_limit(): void
    {
        $orders = collect(range(1, 101))->map(fn () => $this->unpaidOrder(100));

        Livewire::test(ListRepairOrders::class)
            ->selectTableRecords($orders)
            ->callAction(TestAction::make('markPaidBulk')->table()->bulk());

        $this->assertSame(0, Payment::count());
    }

    public function test_collecting_balance_completes_only_unfinished_orders(): void
    {
        foreach (['quote', 'approved', 'in_progress'] as $status) {
            $order = $this->unpaidOrder(100, $status);
            $order->collectBalance();

            $this->assertSame(RepairOrderStatus::Completed, $order->fresh()->status);
            $this->assertNotNull($order->fresh()->completed_at);
            $this->assertSame(0, $order->fresh()->balance);
        }

        // 已交車不倒退;金額 0 未收款則不改狀態
        $delivered = $this->unpaidOrder(100, 'delivered');
        $delivered->collectBalance();
        $this->assertSame(RepairOrderStatus::Delivered, $delivered->fresh()->status);

        $empty = $this->unpaidOrder(0, 'quote');
        $empty->collectBalance();
        $this->assertSame(RepairOrderStatus::Quote, $empty->fresh()->status);
    }
}
