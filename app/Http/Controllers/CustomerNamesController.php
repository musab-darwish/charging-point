<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\JsonResponse;

class CustomerNamesController extends Controller
{
    /**
     * The names work can be recorded for, and nothing else about them: with
     * these the voice reading tells a name from the words around it.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([Customer::walkIn()->name, ...Customer::query()->pickable()->orderBy('name')->pluck('name')]);
    }
}
