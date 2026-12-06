<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ComponentType;
use App\Enums\GradingMode;
use App\Http\Controllers\Controller;
use App\Models\GradingSystem;
use App\Models\RegulatoryBody;
use Inertia\Inertia;
use Inertia\Response;

class AcademicSetupController extends Controller
{
    public function __invoke(): Response
    {
        $bodies = RegulatoryBody::query()
            ->with(['programs' => function ($query): void {
                $query->with([
                    'gradingSystem:id,name,scale_max',
                    'assessmentComponents' => function ($componentQuery): void {
                        $componentQuery->orderBy('sort_order')->orderBy('id');
                    },
                ])->orderBy('name');
            }])
            ->orderBy('code')
            ->get();

        $gradingSystems = GradingSystem::query()
            ->with('bands')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return Inertia::render('admin/AcademicSetup', [
            'bodies' => $bodies,
            'gradingSystems' => $gradingSystems,
            'gradingModes' => array_map(
                static fn (GradingMode $mode): array => [
                    'value' => $mode->value,
                    'label' => $mode->label(),
                ],
                GradingMode::cases(),
            ),
            'componentTypes' => array_map(
                static fn (ComponentType $type): array => [
                    'value' => $type->value,
                    'label' => ucfirst($type->value),
                ],
                ComponentType::cases(),
            ),
        ]);
    }
}
