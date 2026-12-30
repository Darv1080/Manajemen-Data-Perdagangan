<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = AuditLog::with('user:id,name,email,role')->orderByDesc('created_at')->orderByDesc('id');

        if ($request->filled('action')) {
            $query->where('action', 'like', '%'.trim($request->string('action')->toString()).'%');
        }

        $logs = $query->paginate(25)->withQueryString();
        $actionGroups = AuditLog::distinct()->orderBy('action')->pluck('action');

        return view('audit-logs.index', compact('logs', 'actionGroups'));
    }
}
