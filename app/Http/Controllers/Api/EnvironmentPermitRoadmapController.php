<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class EnvironmentPermitRoadmapController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('IzinYolHaritasi');
    }
}
