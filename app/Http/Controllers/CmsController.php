<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class CmsController extends Controller
{
    public function __construct()
    {
        self::requireLocation();
    }

    public function index($slug)
    {
        return view('cms.index', ['slug' => $slug]);
    }

    /** F51: ?for=driver|store|provider shows that app's text (empty = the Customers one). */
    private static function legalFor()
    {
        $for = (string)request()->query('for', 'customer');
        return in_array($for, ['customer', 'driver', 'store', 'provider'], true) ? $for : 'customer';
    }

    public function privacypolicy()
    {
        return view('static.privacypolicy', ['legalFor' => self::legalFor()]);
    }

    public function termsofuse()
    {
        return view('static.termsofuse', ['legalFor' => self::legalFor()]);
    }

    public function deliveryofsupport()
    {
        return view('static.deliveryofsupport');
    }
}