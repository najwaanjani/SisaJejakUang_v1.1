<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class PageController extends Controller
{
    public function guide(): Response
    {
        return Inertia::render('Admin/Guide');
    }

    public function settings(): Response
    {
        return Inertia::render('Admin/Settings');
    }
}
