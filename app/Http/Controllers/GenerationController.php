<?php

namespace App\Http\Controllers;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Generate', [
            'sizes' => array_map(fn (GenerationSize $size): string => $size->value, GenerationSize::cases()),
            'qualities' => array_map(fn (GenerationQuality $quality): string => $quality->value, GenerationQuality::cases()),
            'maximumReferenceImages' => 4,
        ]);
    }
}
