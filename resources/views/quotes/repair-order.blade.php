<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>維修單 {{ $order->order_no }}</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        font-family: "PingFang TC", "Microsoft JhengHei", "Noto Sans TC", sans-serif;
        font-size: 13px; color: #111; padding: 24px; max-width: 800px; margin: 0 auto;
    }
    .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111; padding-bottom: 12px; }
    .header h1 { font-size: 22px; letter-spacing: 4px; }
    .store-info { font-size: 12px; color: #444; margin-top: 4px; line-height: 1.6; }
    .meta { text-align: right; font-size: 12px; line-height: 1.8; }
    .meta .order-no { font-size: 14px; font-weight: bold; }
    .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 24px; margin: 14px 0; font-size: 13px; }
    .info-grid span.label { color: #666; margin-right: 6px; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: 1px solid #999; padding: 6px 8px; }
    th { background: #f0f0f0; font-weight: 600; text-align: left; }
    td.num, th.num { text-align: right; }
    .totals { margin-top: 10px; display: flex; justify-content: flex-end; }
    .totals table { width: 260px; }
    .totals td { border: none; padding: 3px 8px; }
    .totals .grand td { font-size: 16px; font-weight: bold; border-top: 1px solid #111; }
    .footer { margin-top: 28px; display: flex; justify-content: space-between; align-items: flex-end; }
    .sign { display: flex; gap: 48px; }
    .sign div { border-top: 1px solid #111; padding-top: 6px; width: 140px; text-align: center; }
    .qr { text-align: center; font-size: 11px; color: #666; }
    .note-box { margin-top: 12px; font-size: 12px; color: #444; }
    .print-btn {
        position: fixed; top: 16px; right: 16px; padding: 10px 20px; font-size: 14px;
        background: #f59e0b; color: #fff; border: none; border-radius: 8px; cursor: pointer;
    }
    .photos, .notes { margin-top: 28px; }
    .photos h2, .notes h2 { font-size: 15px; border-left: 4px solid #f59e0b; padding-left: 8px; margin-bottom: 10px; }
    .photo-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 10px; }
    .photo-grid img { width: 100%; border-radius: 6px; }
    .photo-grid figcaption { font-size: 11px; color: #666; margin-top: 2px; }
    .note { border: 1px solid #e5e5e5; border-radius: 8px; padding: 8px 10px; margin-bottom: 8px; }
    .note-meta { font-size: 11px; color: #888; margin-bottom: 2px; }
    .notes textarea { width: 100%; border: 1px solid #ccc; border-radius: 8px; padding: 8px; font: inherit; }
    .notes button { margin-top: 8px; padding: 8px 24px; background: #f59e0b; color: #fff; border: none; border-radius: 8px; cursor: pointer; }
    .flash { background: #ecfdf5; color: #047857; padding: 8px 12px; border-radius: 8px; margin-bottom: 10px; }
    .error { color: #dc2626; font-size: 12px; margin-top: 4px; }
    .items .col-no { width: 36px; }
    .items .col-type { width: 60px; }
    .items .col-qty { width: 60px; }
    .items .col-price { width: 90px; }
    .items .col-subtotal { width: 100px; }
    /* 手機螢幕(不影響列印):隱藏序號與類型欄,類型改列在項目名稱下方,讓項目欄更寬 */
    @media screen and (max-width: 600px) {
        body { padding: 16px; }
        .print-btn { position: static; display: block; margin: 0 0 12px auto; }
        .header { flex-direction: column; gap: 8px; }
        .header h1 { font-size: 20px; letter-spacing: 2px; }
        .meta { text-align: left; }
        .info-grid { gap: 4px 12px; }
        .items th, .items td { padding: 6px; }
        .items .col-no, .items .col-type { display: none; }
        .items .col-name { overflow-wrap: anywhere; }
        .items td.col-name::after { content: attr(data-type); display: block; font-size: 11px; color: #666; }
        .items .col-qty { width: 40px; }
        .items .col-price, .items .col-subtotal { width: 64px; }
        .footer { flex-direction: column; align-items: stretch; gap: 24px; margin-top: 64px; }
        .sign { gap: 24px; }
        .sign div { flex: 1; width: auto; }
    }
    @media print { .print-btn, .notes, .photos { display: none; } body { padding: 0; } }
</style>
</head>
<body>
<button class="print-btn" onclick="window.print()">🖨 列印</button>

<div class="header">
    <div>
        <h1>{{ $order->store?->name ?? 'Motoranger' }} 維修單</h1>
        <div class="store-info">
            @if($order->store?->address) 地址:{{ $order->store->address }}<br> @endif
            @if($order->store?->phone) 電話:{{ $order->store->phone }} @endif
            @if($order->store?->tax_id) 統編:{{ $order->store->tax_id }} @endif
        </div>
    </div>
    <div class="meta">
        <div class="order-no">單號:{{ $order->order_no }}</div>
        <div>日期:{{ $order->date->format('Y-m-d') }}</div>
        <div>狀態:{{ $order->status->getLabel() }}</div>
    </div>
</div>

<div class="info-grid">
    <div><span class="label">客戶</span>{{ $order->customer?->name ?? '—' }}</div>
    <div><span class="label">聯絡電話</span>{{ $order->customer?->mobile ?? $order->customer?->phone ?? '—' }}</div>
    <div><span class="label">車牌</span>{{ $order->vehicle->plate_no }}</div>
    <div><span class="label">車輛</span>{{ trim(($order->vehicle->brand?->name ?? '').' '.$order->vehicle->model) }}</div>
    <div><span class="label">進廠里程</span>{{ number_format($order->mileage) }} km</div>
    <div><span class="label">承辦技師</span>{{ $order->user?->name }}</div>
</div>

<table class="items">
    <thead>
        <tr>
            <th class="col-no">#</th>
            <th class="col-name">項目</th>
            <th class="col-type">類型</th>
            <th class="num col-qty">數量</th>
            <th class="num col-price">單價</th>
            <th class="num col-subtotal">小計</th>
        </tr>
    </thead>
    <tbody>
        @foreach($order->items as $i => $item)
        <tr>
            <td class="col-no">{{ $i + 1 }}</td>
            <td class="col-name" data-type="{{ $item->type->getLabel() }}">{{ $item->name }}</td>
            <td class="col-type">{{ $item->type->getLabel() }}</td>
            <td class="num">{{ $item->qty }}</td>
            <td class="num">{{ number_format($item->price) }}</td>
            <td class="num">{{ number_format($item->subtotal) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

<div class="totals">
    <table>
        <tr><td>小計</td><td class="num">$ {{ number_format($order->subtotal) }}</td></tr>
        @if($order->discount > 0)
        <tr><td>折扣</td><td class="num">- $ {{ number_format($order->discount) }}</td></tr>
        @endif
        <tr class="grand"><td>合計</td><td class="num">$ {{ number_format($order->total) }}</td></tr>
        @if($order->paid_amount > 0)
        <tr><td>已收</td><td class="num">$ {{ number_format($order->paid_amount) }}</td></tr>
        <tr><td>未收</td><td class="num">$ {{ number_format($order->balance) }}</td></tr>
        @endif
    </table>
</div>

@if($order->note)
<div class="note-box"><strong>備注:</strong>{{ $order->note }}</div>
@endif

<div class="footer">
    <div class="sign">
        <div>客戶簽名</div>
        <div>經手人</div>
    </div>
    @if($qrcode)
    <div class="qr">
        {!! $qrcode !!}
        <div>掃碼查看維修單</div>
    </div>
    @endif
</div>

@if($public ?? false)
    @if($order->photos->isNotEmpty())
    <div class="photos">
        <h2>維修照片</h2>
        <div class="photo-grid">
            @foreach($order->photos as $photo)
            <figure>
                <img src="{{ $photo->url }}" alt="{{ $photo->caption }}">
                @if($photo->caption)<figcaption>{{ $photo->caption }}</figcaption>@endif
            </figure>
            @endforeach
        </div>
    </div>
    @endif

    <div class="notes">
        <h2>留言備注</h2>
        @if(session('note_saved'))
        <div class="flash">✓ 已收到您的備注,謝謝!</div>
        @endif
        @foreach($order->notes as $note)
        <div class="note">
            <div class="note-meta">{{ $note->author_name }} · {{ $note->created_at->format('Y-m-d H:i') }}</div>
            <div>{{ $note->content }}</div>
        </div>
        @endforeach
        <form method="post" action="{{ $noteAction }}">
            @csrf
            <textarea name="content" rows="3" maxlength="1000" required
                placeholder="有任何問題或需求,歡迎留言給我們"></textarea>
            @error('content')<div class="error">{{ $message }}</div>@enderror
            <button type="submit">送出備注</button>
        </form>
    </div>
@endif

</body>
</html>
