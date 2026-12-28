<?php

namespace App\Filament\Resources\RepairOrders\Pages;

use App\Filament\Resources\RepairOrders\Actions\MarkPaidAction;
use App\Filament\Resources\RepairOrders\RepairOrderResource;
use App\Models\RepairOrder;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewRepairOrder extends ViewRecord
{
    protected static string $resource = RepairOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            MarkPaidAction::make()
                // 重新載入,讓金額與下方收款記錄同步更新
                ->after(fn (RepairOrder $record) => $this->redirect(RepairOrderResource::getUrl('view', ['record' => $record]))),
            Action::make('print')
                ->label('列印維修單')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn (RepairOrder $record) => route('repair-orders.quote', $record))
                ->openUrlInNewTab(),
            EditAction::make()->label('編輯'),
        ];
    }
}
