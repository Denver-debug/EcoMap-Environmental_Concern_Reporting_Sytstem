<?php

namespace App\Http\Controllers;

use App\Models\EnvironmentalConcern;
use Illuminate\Support\Facades\Gate;

abstract class Controller
{
    /**
     * Respond 404 for reports outside the user's jurisdiction, so other
     * tenants cannot learn that a record exists. Action-level checks that
     * follow use 403.
     */
    protected function ensureVisible(EnvironmentalConcern $concern): void
    {
        abort_unless(Gate::allows('view', $concern), 404);
    }
}
