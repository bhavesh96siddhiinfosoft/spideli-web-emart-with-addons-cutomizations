<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\VendorUsers;
use Illuminate\Support\Facades\Auth;
use Session;

class DiveinVendorController extends Controller
{
    public function __construct()
    {
        self::requireLocation();
    }

    public function index()
    {
        return view('dinein.index');
    }

    public function dyiningvendor()
    {
        $id = (string)request()->query('id', '');
        // F106: an inactive store's page is not shown
        if (\App\Services\StoreAvailability::inactive($id)) {
            return response()->view('vendor.unavailable', [], 404);
        }
        // the id goes to the page as JSON (it was echoed raw from $_GET: a crafted link could run script)
        return view('dinein.dyiningvendor', ['storeId' => $id]);
    }
}