<?php

namespace App\Http\Resources\Api\V1;

use App\Models\AlertRule;
use App\Models\AlertSchedule;
use App\Support\Units;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AlertSchedule
 */
class AlertScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $units = Units::for($request->user())->system;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type->value,
            'days' => (object) $this->days,
            'send_tornado_warnings' => $this->send_tornado_warnings,
            'alerts' => $this->alertRules->map(fn (AlertRule $rule): string => $rule->displayName($units))->values()->all(),
        ];
    }
}
