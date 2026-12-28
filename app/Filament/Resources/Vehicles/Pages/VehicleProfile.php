<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Enums\RepairItemType;
use App\Enums\RepairOrderStatus;
use App\Filament\Resources\RepairOrders\RepairOrderResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Customer;
use App\Models\Part;
use App\Support\PartPicker;
use App\Support\PhotoUpload;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Auth;

/**
 * 車輛維修檔案頁:車輛資訊 + 每次維修紀錄。
 * Header action 可建立新維修紀錄或重拍車輛圖。
 */
class VehicleProfile extends Page
{
    use InteractsWithRecord;

    protected static string $resource = VehicleResource::class;

    protected string $view = 'filament.resources.vehicles.pages.vehicle-profile';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return trim("{$this->record->plate_no} 維修檔案");
    }

    /** 該車所有維修紀錄(新到舊) */
    public function getOrders()
    {
        return $this->record->repairOrders()
            ->with(['items', 'user', 'store', 'photos'])
            ->latest('date')
            ->latest('id')
            ->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createOrder')
                ->label('建立維修紀錄')
                ->icon('heroicon-o-plus')
                ->modalHeading('建立維修紀錄')
                ->modalSubmitActionLabel('建立')
                ->extraModalFooterActions(fn (Action $action): array => [
                    $action->makeModalSubmitAction('createPaid', arguments: ['paid' => true])
                        ->label('建立並已收款')
                        ->color('success'),
                ])
                ->stickyModalFooter()
                ->schema([
                    Select::make('status')
                        ->label('狀態')
                        ->options(RepairOrderStatus::class)
                        ->default(RepairOrderStatus::Quote)
                        ->required(),
                    DatePicker::make('date')
                        ->label('進廠日期')
                        ->default(today())
                        ->required(),
                    TextInput::make('mileage')
                        ->label('進廠里程 (km)')
                        ->numeric()
                        ->default(fn () => $this->record->mileage),
                    Repeater::make('items')
                        ->label('維修項目')
                        ->addActionLabel('新增項目')
                        ->defaultItems(0)
                        ->columns(12)
                        ->schema([
                            Select::make('part_id')
                                ->label('零件')
                                ->helperText('找不到零件?輸入名稱後點「建立」即可新增。')
                                ->options(fn () => Part::orderBy('name')->pluck('name', 'id'))
                                ->searchable()
                                ->live()
                                ->afterStateUpdated(function (Set $set, $state) {
                                    if ($part = Part::find($state)) {
                                        $set('name', $part->name);
                                        $set('price', $part->price);
                                        $set('cost', $part->cost);
                                        $set('type', RepairItemType::Part->value);
                                    }
                                })
                                ->createOptionForm([
                                    TextInput::make('name')->label('零件名稱')->required(),
                                    TextInput::make('price')->label('售價')->numeric()->default(0),
                                    TextInput::make('cost')->label('成本')->numeric()->default(0),
                                ])
                                ->createOptionUsing(fn (array $data) => Part::create([
                                    'name' => $data['name'],
                                    'price' => (int) ($data['price'] ?? 0),
                                    'cost' => (int) ($data['cost'] ?? 0),
                                    'store_id' => Auth::user()?->store_id,
                                ])->getKey())
                                ->columnSpan(3),
                            Select::make('type')
                                ->label('類型')
                                ->options(RepairItemType::class)
                                ->default(RepairItemType::Part)
                                ->required()
                                ->columnSpan(2),
                            TextInput::make('name')->label('項目名稱')->required()->columnSpan(3),
                            TextInput::make('qty')->label('數量')->numeric()->default(1)->minValue(1)->columnSpan(2),
                            TextInput::make('price')->label('單價')->numeric()->default(0)->columnSpan(2),
                            PhotoUpload::make('photos')->label('項目照片')->columnSpanFull(),
                        ]),
                    PartPicker::make('items', 'photos'),
                    Textarea::make('note')->label('維修描述 / 客戶反映')->rows(2),
                    PhotoUpload::make('photos')->label('現場照片'),
                ])
                ->action(function (array $data, array $arguments) {
                    $order = $this->record->repairOrders()->create([
                        'store_id' => Auth::user()?->store_id,
                        'customer_id' => $this->record->customer_id,
                        'user_id' => Auth::id(),
                        'status' => $data['status'],
                        'date' => $data['date'],
                        'mileage' => (int) ($data['mileage'] ?? 0),
                        'note' => $data['note'] ?? null,
                    ]);

                    foreach (array_values($data['items'] ?? []) as $i => $item) {
                        if (blank($item['name'] ?? null)) {
                            continue;
                        }

                        $type = $item['type'] ?? RepairItemType::Part->value;
                        $type = $type instanceof RepairItemType ? $type->value : $type;
                        $partId = $item['part_id'] ?? null;

                        // 零件類型且未挑既有零件 → 依名稱自動建立 / 沿用零件
                        if (blank($partId) && $type === RepairItemType::Part->value) {
                            $partId = Part::firstOrCreate(
                                ['name' => $item['name']],
                                [
                                    'price' => (int) ($item['price'] ?? 0),
                                    'cost' => (int) ($item['cost'] ?? 0),
                                    'store_id' => Auth::user()?->store_id,
                                ],
                            )->getKey();
                        }

                        $orderItem = $order->items()->create([
                            'part_id' => $partId,
                            'type' => $type,
                            'name' => $item['name'],
                            'qty' => (int) ($item['qty'] ?? 1),
                            'price' => (int) ($item['price'] ?? 0),
                            'cost' => (int) ($item['cost'] ?? 0),
                            'sort' => $i,
                        ]);

                        foreach ($item['photos'] ?? [] as $path) {
                            $orderItem->photos()->create(['path' => $path, 'user_id' => Auth::id()]);
                        }
                    }

                    foreach ($data['photos'] ?? [] as $path) {
                        $order->photos()->create(['path' => $path, 'user_id' => Auth::id()]);
                    }

                    if ((int) ($data['mileage'] ?? 0) > (int) $this->record->mileage) {
                        $this->record->update(['mileage' => (int) $data['mileage']]);
                    }

                    $title = "維修單 {$order->order_no} 已建立";

                    if ($arguments['paid'] ?? false) {
                        $payment = $order->collectBalance();
                        $title .= $payment ? ',已收款 $ '.number_format($payment->amount) : '(金額為 0,未登記收款)';
                    }

                    Notification::make()->title($title)->success()->send();

                    return redirect(RepairOrderResource::getUrl('view', ['record' => $order]));
                }),

            $this->rephotoAction(),

            Action::make('editVehicle')
                ->label('編輯車輛')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->url(fn () => VehicleResource::getUrl('edit', ['record' => $this->record])),
        ];
    }

    /** 有實際車主(非空、非舊系統預設客戶) */
    public function hasRealOwner(): bool
    {
        return $this->record->customer && ! $this->record->customer->isPlaceholder();
    }

    /** 登錄 / 更換車主:搜尋既有客戶,找不到可直接新增 */
    public function setOwnerAction(): Action
    {
        $label = fn (?Customer $c) => $c ? trim("{$c->name} {$c->mobile}") : null;

        return Action::make('setOwner')
            ->label(fn () => $this->hasRealOwner() ? '更換車主' : '登錄車主')
            ->icon('heroicon-o-user-plus')
            ->size('sm')
            ->modalHeading(fn () => $this->hasRealOwner() ? '更換車主' : '登錄車主')
            ->modalSubmitActionLabel('儲存')
            ->schema([
                Select::make('customer_id')
                    ->label('車主')
                    ->helperText('輸入姓名或手機搜尋既有客戶;找不到請按右側「+」新增。')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Customer::query()
                        ->where('name', '!=', Customer::PLACEHOLDER_NAME)
                        ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%"))
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (Customer $c) => [$c->id => $label($c)])
                        ->all())
                    ->getOptionLabelUsing(fn ($value) => $label(Customer::find($value)))
                    ->createOptionForm([
                        TextInput::make('name')->label('姓名')->required(),
                        TextInput::make('mobile')->label('手機'),
                        TextInput::make('phone')->label('電話'),
                        TextInput::make('address')->label('地址'),
                    ])
                    ->createOptionUsing(fn (array $data) => Customer::create($data)->getKey())
                    ->required(),
            ])
            ->action(function (array $data) {
                $old = $this->record->customer;
                $newId = (int) $data['customer_id'];

                // 原本無車主(或舊系統預設客戶)→ 這台車過去的維修單一併歸給新車主;
                // 一般「更換車主」(過戶)則保留舊單在原車主名下
                if (! $old || $old->isPlaceholder()) {
                    $this->record->repairOrders()
                        ->where(fn ($q) => $q->whereNull('customer_id')->orWhere('customer_id', $old?->id))
                        ->update(['customer_id' => $newId]);
                }

                $this->record->update(['customer_id' => $newId]);
                $this->record->load('customer');

                Notification::make()->title('已更新車主')->success()->send();
            });
    }

    /** 編輯目前車主的聯絡資料 */
    public function editOwnerAction(): Action
    {
        return Action::make('editOwner')
            ->label('編輯')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->size('sm')
            ->visible(fn () => $this->hasRealOwner())
            ->modalHeading('編輯車主資料')
            ->modalSubmitActionLabel('儲存')
            ->fillForm(fn () => $this->record->customer?->only(['name', 'mobile', 'phone', 'email', 'address']) ?? [])
            ->schema([
                TextInput::make('name')->label('姓名')->required(),
                TextInput::make('mobile')->label('手機'),
                TextInput::make('phone')->label('電話'),
                TextInput::make('email')->label('Email')->email(),
                TextInput::make('address')->label('地址'),
            ])
            ->action(function (array $data) {
                $this->record->customer->update($data);

                Notification::make()->title('已更新車主資料')->success()->send();
            });
    }

    /** 重拍 / 補拍車輛照片(header 按鈕與「點圖片」皆會觸發此 action) */
    public function rephotoAction(): Action
    {
        return Action::make('rephoto')
            ->label('重拍車輛圖')
            ->icon('heroicon-o-camera')
            ->color('info')
            ->modalHeading('重拍 / 補拍車輛照片')
            ->modalSubmitActionLabel('儲存照片')
            ->schema([
                PhotoUpload::make('photos', 'vehicle-photos')->hiddenLabel()->required(),
            ])
            ->action(function (array $data) {
                foreach ($data['photos'] ?? [] as $path) {
                    $this->record->photos()->create(['path' => $path, 'user_id' => Auth::id()]);
                }

                Notification::make()->title('已更新車輛照片')->success()->send();
            });
    }
}
