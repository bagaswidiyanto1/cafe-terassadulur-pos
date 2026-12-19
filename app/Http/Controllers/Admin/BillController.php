<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;

class BillController extends Controller
{
    public function index()
    {
        $bills = Order::where('payment_status', 'unpaid')
            ->with(['items'])
            ->orderBy('created_at')
            ->get();

        return view('admin.bills.index', [
            'bills' => $bills,
            'totalOpen' => $bills->sum('total'),
        ]);
    }
}
