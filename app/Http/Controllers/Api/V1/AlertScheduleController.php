<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Schedules\DeleteAlertSchedule;
use App\Actions\Schedules\SaveAlertSchedule;
use App\Exceptions\ScheduleInUse;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AlertScheduleResource;
use App\Models\AlertSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The app's schedules. SaveAlertSchedule validates, so the dashboard and the app refuse the same input.
 */
class AlertScheduleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return AlertScheduleResource::collection($request->user()->alertSchedules()->with('alertRules')->orderBy('name')->orderBy('id')->get());
    }

    public function store(Request $request, SaveAlertSchedule $save): JsonResponse
    {
        return (new AlertScheduleResource($save($request->user(), $request->all())))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $id, SaveAlertSchedule $save): AlertScheduleResource
    {
        return new AlertScheduleResource($save($request->user(), $request->all(), $this->find($request, $id)));
    }

    public function destroy(Request $request, int $id, DeleteAlertSchedule $delete): Response|JsonResponse
    {
        try {
            $delete($request->user(), $this->find($request, $id));
        } catch (ScheduleInUse $e) {
            return response()->json([
                'error' => 'schedule_in_use',
                'message' => 'This schedule is used by alerts. Change those alerts first.',
                'alerts' => $e->alertNames,
            ], 409);
        }

        return response()->noContent();
    }

    private function find(Request $request, int $id): AlertSchedule
    {
        return $request->user()->alertSchedules()->find($id) ?? abort(404);
    }
}
