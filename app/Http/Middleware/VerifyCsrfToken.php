<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        // #92: MyCoolPay posts its payment notices here (checked by IP and MD5 signature instead).
        'mycoolpay/callback/*',
        // #92: PVit posts its payment notices here (checked by IP, then confirmed with PVit's status API).
        'mypvit/callback/*',
        // #92: Sebpay posts its signed payment notices here (X-SebPay-Signature checked).
        'sebpay/*/callback/*',
        // F78: Wave and Kratos Pay post their signed events here (Wave-Signature / X-Signature checked).
        'wave/webhook',
        'kratos/webhook',
    ];
}