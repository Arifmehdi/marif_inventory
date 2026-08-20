<?php

namespace App\Http\Controllers;

use Inertia\Inertia;

abstract class Controller
{
    /**
     * Queue a toast for the next Inertia response.
     *
     * The front end listens for Inertia's `flash` event and shows anything
     * under the `toast` key via Sonner, so this is the one place that shape
     * needs to be known.
     */
    protected function toast(string $message, string $type = 'success'): void
    {
        Inertia::flash('toast', [
            'type' => $type,
            'message' => $message,
        ]);
    }
}
