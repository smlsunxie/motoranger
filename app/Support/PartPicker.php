<?php

namespace App\Support;

use App\Enums\RepairItemType;
use App\Models\Part;
use App\Models\RepairOrderItem;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Support\Str;

/**
 * 「挑選維修項目」:依分類(輪胎、機油…)展開零件清單,勾選後一次加入維修項目 Repeater。
 * 放在與 Repeater 同一層的 schema 中使用。
 */
class PartPicker
{
    public const RECENT = '__recent';

    /**
     * @param  string  $repeater  維修項目 Repeater 的欄位名稱
     * @param  string  $photosKey  Repeater 項目內照片欄位名稱(需給空陣列)
     */
    public static function make(string $repeater = 'items', string $photosKey = 'item_photos'): Actions
    {
        return Actions::make([
            Action::make('pickParts')
                ->label('挑選維修項目')
                ->icon('heroicon-o-squares-plus')
                ->modalHeading('挑選維修項目')
                ->modalDescription('點分類展開零件,可跨分類複選,按「加入」帶入維修項目。')
                ->modalSubmitActionLabel('加入')
                ->modalWidth(Width::FourExtraLarge)
                ->stickyModalFooter()
                ->schema([
                    ToggleButtons::make('category')
                        ->label('分類')
                        ->options(fn () => [self::RECENT => '常用'] + collect(Part::allTags())->mapWithKeys(fn ($t) => [$t => $t])->all())
                        ->default(self::RECENT)
                        ->inline()
                        ->live(),
                    CheckboxList::make('part_ids')
                        ->label('零件')
                        ->options(fn (Get $get) => self::partOptions($get('category'), $get('part_ids') ?? []))
                        ->searchable()
                        ->searchPrompt('搜尋此分類…')
                        ->noSearchResultsMessage('此分類沒有符合的零件')
                        ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                        ->required()
                        ->live(),
                ])
                ->action(function (array $data, Get $get, Set $set) use ($repeater, $photosKey) {
                    // 移除還沒填的空白列,再依勾選順序附加
                    $items = collect($get($repeater) ?? [])
                        ->filter(fn ($item) => filled($item['name'] ?? null) || filled($item['part_id'] ?? null))
                        ->all();

                    $parts = Part::whereIn('id', $data['part_ids'] ?? [])->get()->keyBy('id');

                    foreach ($data['part_ids'] ?? [] as $id) {
                        if (! $part = $parts->get($id)) {
                            continue;
                        }

                        $items[(string) Str::uuid()] = [
                            'part_id' => $part->id,
                            'type' => RepairItemType::Part->value,
                            'name' => $part->name,
                            'qty' => 1,
                            'price' => $part->price,
                            'cost' => $part->cost,
                            $photosKey => [],
                        ];
                    }

                    $set($repeater, $items);
                }),
        ])->key('partPicker');
    }

    /**
     * 分類下的零件(使用次數多的在前);已勾選的一併保留,才能跨分類複選。
     *
     * @return array<int, string>
     */
    protected static function partOptions(?string $category, array $selected): array
    {
        $query = Part::query()->withCount('repairOrderItems');

        if ($category === self::RECENT || blank($category)) {
            // 近一年最常用的零件
            $ids = RepairOrderItem::query()
                ->whereNotNull('part_id')
                ->where('created_at', '>=', now()->subYear())
                ->groupBy('part_id')
                ->orderByRaw('count(*) desc')
                ->limit(60)
                ->pluck('part_id');
            $query->whereIn('id', $ids);
        } else {
            $query->whereJsonContains('tags', $category);
        }

        $parts = $query->orderByDesc('repair_order_items_count')->orderBy('name')->get();

        if ($missing = array_diff($selected, $parts->pluck('id')->all())) {
            $parts = Part::whereIn('id', $missing)->get()->concat($parts);
        }

        return $parts->mapWithKeys(fn (Part $p) => [$p->id => "{$p->name}　$ ".number_format($p->price)])->all();
    }
}
