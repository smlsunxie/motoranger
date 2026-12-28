<?php

namespace App\Filament\Resources\RepairOrders\Actions;

use App\Enums\PaymentMethod;
use App\Models\RepairOrder;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** 「確認已收款」:將未收餘額一次收清(單筆 / 批次共用) */
class MarkPaidAction
{
    /** 批次上限,避免誤按「全選」把所有舊單一次收清 */
    public const BULK_LIMIT = 100;

    public static function make(): Action
    {
        return static::configure(Action::make('markPaid'))
            ->visible(fn (RepairOrder $record) => $record->isCollectable())
            ->modalDescription(fn (RepairOrder $record) => '將未收金額 $ '.number_format($record->balance).' 登記為今日已收款,未完工的會改為「已完工」。')
            ->action(function (RepairOrder $record, array $data) {
                $payment = $record->collectBalance(static::method($data));

                $payment
                    ? Notification::make()->title('已收款 $ '.number_format($payment->amount))->success()->send()
                    : Notification::make()->title('此維修單已無未收金額')->warning()->send();
            });
    }

    public static function bulk(): BulkAction
    {
        return static::configure(BulkAction::make('markPaidBulk'))
            ->modalDescription(function (BulkAction $action): string {
                $query = static::collectable($action);
                $count = $query->count();

                return $count > self::BULK_LIMIT
                    ? static::limitMessage($count)
                    : "將 {$count} 筆未收維修單,共 $ ".number_format($query->sum('total') - $query->sum('paid_amount')).' 登記為今日已收款,未完工的會改為「已完工」;已收清或已取消的會略過。';
            })
            ->action(function (BulkAction $action, array $data) {
                $query = static::collectable($action);

                if (($count = $query->count()) > self::BULK_LIMIT) {
                    Notification::make()->title(static::limitMessage($count))->danger()->send();

                    return;
                }

                $payments = DB::transaction(fn () => $query->get()
                    ->map(fn (RepairOrder $order) => $order->collectBalance(static::method($data)))
                    ->filter());

                $payments->isEmpty()
                    ? Notification::make()->title('所選維修單皆無未收金額')->warning()->send()
                    : Notification::make()->title("已收款 {$payments->count()} 筆,共 $ ".number_format($payments->sum('amount')))->success()->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * @template T of Action
     *
     * @param  T  $action
     * @return T
     */
    protected static function configure(Action $action): Action
    {
        return $action
            ->label('確認已收款')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('確認已收款')
            ->modalSubmitActionLabel('確認已收款')
            ->schema([
                Select::make('method')
                    ->label('方式')
                    ->options(PaymentMethod::class)
                    ->default(PaymentMethod::Cash)
                    ->required(),
            ]);
    }

    /** 所選維修單中可收款者 */
    protected static function collectable(BulkAction $action): Builder
    {
        return RepairOrder::query()
            ->collectable()
            ->whereIn('id', $action->getSelectedRecordsQuery()->reorder()->select('repair_orders.id'));
    }

    protected static function limitMessage(int $count): string
    {
        return "所選有 {$count} 筆未收,一次最多 ".self::BULK_LIMIT.' 筆,請減少選取。';
    }

    protected static function method(array $data): PaymentMethod
    {
        return $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']);
    }
}
