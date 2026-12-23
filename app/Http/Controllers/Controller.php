<?php

namespace App\Http\Controllers;

use Inertia\Inertia;

abstract class Controller
{
    protected function toast(string $message, string $type = 'success'): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => __($message)]);
    }

    /** Shows a new secret once. Flash data is kept out of browser history. */
    protected function reveal(string $label, string $value): void
    {
        Inertia::flash('secret', ['label' => __($label), 'value' => $value]);
    }
}
