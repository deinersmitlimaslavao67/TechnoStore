<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\TrashService;

/**
 * Controlador administrativo de papelera y restauración de entidades.
 */
class TrashController
{
    public function __construct(private TrashService $trash)
    {
    }

    public function listDeleted(Request $request): void
    {
        Response::json(['data' => $this->trash->listDeleted($request->input('tipo'))]);
    }

    public function restore(Request $request): void
    {
        $this->trash->restore($request->input('tipo'), (int) $request->input('id', '0'));
        Response::json();
    }
}
