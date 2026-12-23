<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The same thing was recorded moments ago, maybe from another phone. Nothing
 * is saved: the page asks (resources/js/behaviors/stay.js), and a yes sends
 * the form again with confirm_repeat.
 */
class PossibleRepeat extends Exception
{
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->hasHeader('X-Stay')
            ? new JsonResponse(['repeat' => $this->getMessage()], 409)
            : back()->withInput()->with('error', $this->getMessage());
    }

    /**
     * Asked and answered: this is not a mistake to log.
     */
    public function report(): bool
    {
        return true;
    }
}
