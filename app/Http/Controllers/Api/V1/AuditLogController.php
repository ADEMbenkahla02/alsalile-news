<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isEditorInChief(), 403);
        $logs = AuditLog::with('actor')->latest()->paginate(50);

        return response()->json($logs);
    }

    public function show(Request $request, AuditLog $auditLog): JsonResponse
    {
        abort_unless($request->user()?->isEditorInChief(), 403);

        return response()->json(['data' => $auditLog->load('actor')]);
    }
}
