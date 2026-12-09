<!DOCTYPE html>
{{-- Carpool (OF3 a): the end of a booking's payment (as the Real Estate estimate's result page). --}}
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ trans('lang.cp_book_title') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f5f6f8;
            font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #222; padding: 16px; box-sizing: border-box; }
        .box { background: #fff; border-radius: 12px; padding: 32px 28px; max-width: 420px; width: 100%; text-align: center; box-shadow: 0 4px 20px rgba(0,0,0,.06); }
        .icon { width: 56px; height: 56px; border-radius: 50%; margin: 0 auto 16px; display: flex; align-items: center; justify-content: center; font-size: 30px; color: #fff; }
        .ok { background: #2e9e7f; } .ko { background: #c94040; }
        h1 { font-size: 20px; margin: 0 0 10px; }
        p { margin: 0 0 8px; color: #555; line-height: 1.5; }
        a { display: inline-block; margin: 14px 8px 0; color: #2a7d6c; }
    </style>
</head>
<body>
    <div class="box">
        <div class="icon {{ $ok ? 'ok' : 'ko' }}">{{ $ok ? '✓' : '!' }}</div>
        <h1>{{ $ok ? ($title ?? trans('lang.cp_booked_title')) : trans('lang.cp_not_booked_title') }}</h1>
        <p id="cp_message">{{ $message }}</p>
        @if (!empty($code))<p style="font-size:28px;font-weight:700;letter-spacing:6px;color:#222;margin:12px 0 4px" id="cp_code">{{ $code }}</p><p class="small">{{ trans('lang.cp_parcel_code_help') }}</p>@endif
        <a href="{{ route('carpool.my-trips') }}">{{ trans('lang.cp_my_trips') }}</a>
        <a href="{{ url('/') }}">{{ trans('lang.provider_sub_home') }}</a>
    </div>
</body>
</html>
