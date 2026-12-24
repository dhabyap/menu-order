@php($next = \App\Support\OrderStatus::NEXT[$order->status] ?? null)
@php($chat = app(\App\Services\WhatsAppLinkService::class)->customerUrl($order))
<div class="order-buttons">
    @if($next)<button class="button button-primary button-small" type="button" data-order-status="{{ $next['status'] }}" data-id="{{ $order->id }}" aria-label="{{ $next['action'] }} pesanan {{ $order->code }}">{{ $next['action'] }}</button>@endif
    @if($chat)<a class="button button-soft button-small" href="{{ $chat }}" target="_blank" rel="noopener" aria-label="Chat WhatsApp {{ $order->customer_name }}">Chat</a>@endif
    <button class="button button-soft button-small" type="button" data-order-detail data-id="{{ $order->id }}" aria-label="Detail pesanan {{ $order->code }}">Detail</button>
</div>
