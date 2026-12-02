<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class OwnerDashboardController extends Controller
{
    public function index(): View
    {
        return view('owner.dashboard');
    }
}