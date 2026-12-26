<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>การจองกับ {{ $site }}</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", "Noto Sans Thai", sans-serif; background: #f6f6f4; color: #1d1d1b; }
        main { max-width: 440px; margin: 48px auto; padding: 28px; background: #fff; border: 1px solid #e3e3df; border-radius: 16px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        p { line-height: 1.6; margin: 8px 0; }
        .muted { color: #6b6b66; font-size: 14px; }
        .box { margin: 20px 0; padding: 14px 16px; border-radius: 12px; background: #f6f6f4; }
        button { width: 100%; padding: 12px; border: 0; border-radius: 10px; background: #b42318; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .done { color: #166534; font-weight: 600; }
        .warn { color: #92400e; }
    </style>
</head>
<body>
<main>
    <h1>การจองกับ {{ $site }}</h1>
    <p class="muted">คุณ {{ $booking->customer_name }}</p>
    <div class="box">
        <p><strong>{{ $booking->service_name }}</strong></p>
        <p>{{ $when }}</p>
    </div>

    @if ($booking->status === 'cancelled')
        <p class="done">ยกเลิกการจองแล้ว</p>
        <p class="muted">ถ้าต้องการจองใหม่ กลับไปเลือกเวลาบนเว็บไซต์ได้เลย</p>
    @elseif ($booking->canBeCancelled())
        <form method="post" action="{{ url('/bookings/cancel/'.$token) }}">
            @csrf
            <button type="submit">ยกเลิกการจอง</button>
        </form>
    @else
        <p class="warn">การจองนี้ยกเลิกทางลิงก์ไม่ได้แล้ว กรุณาติดต่อ {{ $site }} โดยตรง</p>
    @endif
</main>
</body>
</html>
