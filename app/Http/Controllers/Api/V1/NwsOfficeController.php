<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\IssuingOffice;
use Illuminate\Http\JsonResponse;

class NwsOfficeController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => IssuingOffice::options()]);
    }
}
