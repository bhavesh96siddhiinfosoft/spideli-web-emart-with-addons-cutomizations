<!DOCTYPE html>
{{-- F78: Kratos Pay payment page (App\Http\Controllers\KratosPayController). The customer chooses a bank card (Kratos Pay's
     card page) or Orange Money / MTN MoMo (with their number; they confirm on their phone). The methods are the ones the
     admin switched on in settings/kratos_settings.providers. --}}
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ trans('lang.kratos_pay_title') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f5f6f8;
            font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #222; padding: 16px; box-sizing: border-box; }
        .box { background: #fff; border-radius: 12px; padding: 28px 24px; max-width: 440px; width: 100%; box-shadow: 0 4px 20px rgba(0,0,0,.06); }
        h1 { font-size: 20px; margin: 0 0 4px; text-align: center; }
        .amount { font-size: 26px; font-weight: 700; text-align: center; margin: 6px 0 18px; }
        .label { display: block; font-weight: 600; margin-bottom: 8px; }
        .opt { display: flex; align-items: center; gap: 10px; border: 1px solid #cfd4da; border-radius: 8px; padding: 12px; margin-bottom: 8px; cursor: pointer; }
        .opt input { margin: 0; }
        input[type=tel] { width: 100%; box-sizing: border-box; padding: 12px; font-size: 15px; border: 1px solid #cfd4da; border-radius: 8px; }
        input[type=tel]:focus { outline: 2px solid #4fbfa8; border-color: #4fbfa8; }
        .hint { font-size: 13px; color: #777; margin: 6px 0 16px; }
        #phoneBox { display: none; margin-top: 14px; }
        button { width: 100%; margin-top: 10px; padding: 13px; font-size: 16px; font-weight: 600; border: 0; border-radius: 8px; background: #4fbfa8; color: #fff; cursor: pointer; }
        button[disabled] { opacity: .55; cursor: default; }
        .msg { padding: 10px 12px; border-radius: 8px; margin-bottom: 14px; font-size: 14px; line-height: 1.4; background: #fdecec; color: #a12020; }
        .back { display: block; text-align: center; margin-top: 16px; color: #2a7d6c; font-size: 14px; }
    </style>
</head>
<body>
<div class="box">
    <h1>{{ trans('lang.kratos_pay_title') }}</h1>
    <div class="amount">{{ number_format($amount, 0, ',', ' ') }} F CFA</div>
    @if($error)
        <div class="msg">{{ $error }}</div>
    @endif
    <form method="POST" action="{{ route('kratos.pay.submit') }}" id="kratosForm" autocomplete="off">
        @csrf
        <span class="label">{{ trans('lang.kratos_how') }}</span>
        @foreach($providers as $i => $provider)
            <label class="opt">
                <input type="radio" name="provider" value="{{ $provider }}" @if(old('provider', $i === 0 ? $provider : '') === $provider) checked @endif>
                <span>{{ trans('lang.kratos_' . $provider) }}</span>
            </label>
        @endforeach
        <div id="phoneBox">
            <label class="label" for="phone">{{ trans('lang.kratos_phone') }}</label>
            <input type="tel" id="phone" name="phone" inputmode="numeric" maxlength="16" value="{{ old('phone') }}" placeholder="6XXXXXXXX">
            <div class="hint">{{ trans('lang.kratos_phone_hint') }}</div>
        </div>
        <button type="submit" id="payBtn">{{ trans('lang.kratos_pay_button') }}</button>
    </form>
    <a class="back" href="{{ route('kratos.cancel') }}">{{ trans('lang.kratos_cancel') }}</a>
</div>
<script>
    (function () {
        var form = document.getElementById('kratosForm');
        var phoneBox = document.getElementById('phoneBox');
        var phone = document.getElementById('phone');
        function sync() {
            var chosen = form.querySelector('input[name=provider]:checked');
            var mobile = !!chosen && chosen.value !== 'mastercard';
            phoneBox.style.display = mobile ? 'block' : 'none';
            phone.required = mobile;
        }
        form.addEventListener('change', sync);
        form.addEventListener('submit', function () { document.getElementById('payBtn').disabled = true; });
        sync();
    })();
</script>
</body>
</html>
