<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        // Start from the logged-in user, so we only ever load THEIR businesses.
        // This is our first (simple) authorization rule.
        $businesses = Auth::user()->businesses()->latest()->get();

        return view('dashboard.index', ['businesses' => $businesses]);
    }
}